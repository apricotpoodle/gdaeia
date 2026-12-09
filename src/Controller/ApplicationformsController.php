<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpStatusCode;
use App\Model\Entity\Applicationform;
use App\Model\Entity\FieldAuthorization;
use App\Model\Entity\Period;
use App\Model\Entity\User;
use App\Service\ApplicationformZeroWorkingDaysNotifier;
use App\Service\Pdf\ApplicationformPdfService;
use App\Service\Security\FieldAuthorizationService;
use App\Service\Workflow\ApplicationformValidationWorkflow;
use Authorization\Exception\ForbiddenException;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Exception;

/**
 * Class ApplicationformsController (Web)
 *
 * Gère l'affichage des vues HTML et l'action de suppression hybride.
 *
 * @property \App\Model\Table\ApplicationformsTable $Applicationforms
 */
class ApplicationformsController extends AppController
{
    private const MAX_BULK_PDF_APPLICATIONFORMS = 50;

    /** @inheritDoc */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
    }

    /**
     * Action Index (GET / ou /applicationforms)
     */
    public function index(): void
    {
        $this->Authorization->authorize($this->Applicationforms->newEmptyEntity(), 'index');
        $this->set('archivePage', false);
    }

    /** Affiche les DAE archivées avec les mêmes droits de lecture que la liste. */
    public function archives(): void
    {
        $this->Authorization->authorize($this->Applicationforms->newEmptyEntity(), 'index');
        $this->set('archivePage', true);
        $this->render('index');
    }

    /** Affiche les cycles de validation dont une étape dépasse le délai ouvré. */
    public function blockedValidations(): void
    {
        $subject = $this->Applicationforms->newEmptyEntity();
        $this->Authorization->authorize($subject, 'viewBlockedValidations');
    }

    /**
     * Action View (GET /applicationforms/view/{id})
     */
    public function view(string $id): void
    {
        $applicationform = $this->Applicationforms->get($id, contain: [
            'Departments' => [
                'ParentDepartments', // 👈 Pour le fil d'Ariane
                'Managers', // 👈 Pour le chef de service
            ],
            'Users',
            'Assistants',
            'Contracttypes',
            'Hiringreasons',
            'Budgetfeatures',
            'Professionalcategories',
            'Worktimes',
            'Periods',
            'Yesnos',
            'Comments' => ['Users'],
            'ValidationWorkflowRuns',
        ]);

        $this->Authorization->authorize($applicationform, 'view');

        // 💡 Récupération de l'arborescence complète via le TreeBehavior
        $departmentPath = [];
        if ($applicationform->get(Applicationform::FIELD_DEPARTMENT_ID)) {
            $departmentPath = $this->fetchTable('Departments')
                ->find('path', for: $applicationform->get(Applicationform::FIELD_DEPARTMENT_ID))
                ->all()
                ->toArray();
        }

        $this->set(compact('applicationform', 'departmentPath'));
    }

    /**
     * Produit le PDF sécurisé d'une DAE (GET /applicationforms/viewpdf/{id}).
     *
     * @param string $id Identifiant de la demande.
     * @return \Cake\Http\Response Réponse PDF inline.
     */
    public function viewpdf(string $id): Response
    {
        $applicationform = $this->Applicationforms->get($id, contain: [
            'Departments', 'Contracttypes', 'Hiringreasons', 'Budgetfeatures',
            'Professionalcategories', 'Worktimes', 'Periods',
        ]);
        $this->Authorization->authorize($applicationform, 'viewpdf');
        $identity = $this->request->getAttribute('identity');
        $content = (new ApplicationformPdfService())->generate($applicationform, $identity);

        return $this->response
            ->withType('application/pdf')
            ->withHeader(
                'Content-Disposition',
                sprintf('inline; filename="dae-%s.pdf"', $applicationform->get(Applicationform::FIELD_ID)),
            )
            ->withStringBody($content);
    }

    /**
     * Produit un PDF unique à partir d'une liste ordonnée de DAE autorisées.
     *
     * @return \Cake\Http\Response Réponse PDF inline ou page d'erreur française.
     */
    public function viewpdfBulk(): Response
    {
        $ids = $this->parseBulkPdfIds($this->request->getQuery('ids'));
        if ($ids instanceof Response) {
            return $ids;
        }

        /** @var list<\App\Model\Entity\Applicationform> $applicationforms */
        $applicationforms = [];
        foreach ($ids as $id) {
            $applicationform = $this->Applicationforms->find()
                ->contain([
                    'Departments', 'Contracttypes', 'Hiringreasons', 'Budgetfeatures',
                    'Professionalcategories', 'Worktimes', 'Periods',
                ])
                ->where(['Applicationforms.id' => $id])
                ->first();
            if ($applicationform === null) {
                return $this->pdfBulkErrorResponse(
                    HttpStatusCode::HTTP_NOT_FOUND,
                    __('Une demande de la sélection est introuvable.'),
                );
            }

            try {
                $this->Authorization->authorize($applicationform, 'viewpdf');
            } catch (ForbiddenException) {
                return $this->pdfBulkErrorResponse(
                    HttpStatusCode::HTTP_FORBIDDEN,
                    __('Vous ne pouvez pas exporter toutes les demandes sélectionnées.'),
                );
            }
            $applicationforms[] = $applicationform;
        }

        /** @var \Authorization\IdentityInterface $identity */
        $identity = $this->request->getAttribute('identity');
        $content = (new ApplicationformPdfService())->generateMerged($applicationforms, $identity);

        return $this->response
            ->withType('application/pdf')
            ->withHeader('Content-Disposition', 'inline; filename="dae-selectionnee.pdf"')
            ->withStringBody($content);
    }

    /**
     * Valide la liste d'identifiants reçue par la route PDF groupée.
     *
     * @param mixed $value Valeur brute du paramètre `ids[]`.
     * @return \Cake\Http\Response|list<int> Identifiants valides ou page d'erreur.
     */
    private function parseBulkPdfIds(mixed $value): array|Response
    {
        if ($value === null || $value === []) {
            return $this->pdfBulkErrorResponse(
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
                __('Sélectionnez au moins une demande.'),
            );
        }
        if (!is_array($value) || !array_is_list($value)) {
            return $this->pdfBulkErrorResponse(
                HttpStatusCode::HTTP_BAD_REQUEST,
                __('La liste des identifiants est mal formée.'),
            );
        }
        if (count($value) > self::MAX_BULK_PDF_APPLICATIONFORMS) {
            return $this->pdfBulkErrorResponse(
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
                __('La sélection ne peut pas contenir plus de {0} demandes.', self::MAX_BULK_PDF_APPLICATIONFORMS),
            );
        }

        $invalidIdMessage = __('Identifiant de demande invalide.');
        $ids = [];
        foreach ($value as $rawId) {
            if (!is_string($rawId) && !is_int($rawId)) {
                return $this->pdfBulkErrorResponse(HttpStatusCode::HTTP_BAD_REQUEST, $invalidIdMessage);
            }
            $rawId = (string)$rawId;
            if (!preg_match('/^[1-9][0-9]*$/D', $rawId)) {
                return $this->pdfBulkErrorResponse(HttpStatusCode::HTTP_BAD_REQUEST, $invalidIdMessage);
            }

            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($id)) {
                return $this->pdfBulkErrorResponse(HttpStatusCode::HTTP_BAD_REQUEST, $invalidIdMessage);
            }
            if (in_array($id, $ids, true)) {
                return $this->pdfBulkErrorResponse(
                    HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
                    __('La sélection contient plusieurs fois la même demande.'),
                );
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /** Rend une page d'erreur destinée à l'onglet du PDF groupé. */
    private function pdfBulkErrorResponse(int $status, string $message): Response
    {
        $this->set('errorMessage', $message);

        return $this->render('pdf_bulk_error')->withStatus($status);
    }

    /**
     * Action Add (GET /applicationforms/add)
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $applicationform = $this->Applicationforms->newEmptyEntity();
        $this->Authorization->authorize($applicationform, 'add');
        /** @var \Authorization\IdentityInterface $identity */
        $identity = $this->request->getAttribute('identity');
        $canLoadCgrConfig = true;
        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        if ($this->request->is('post')) {
            $data = $this->authorizedRequestData('Applicationforms');
            if ($currentUser->hasRole(User::ROLE_DEMANDEUR)) {
                $reservedFields = [
                    'hr_description', 'control_management_validation', 'final_argument',
                    'budgetfeature_id', 'yesno_id', 'qualification',
                ];
                foreach ($reservedFields as $reservedField) {
                    unset($data[$reservedField]);
                }
            }
            $applicationform = $this->Applicationforms->patchEntity(
                $applicationform,
                $data,
            );

            // Attribution de l'utilisateur créateur
            $applicationform->set(Applicationform::FIELD_USER_ID, $currentUser->get(User::FIELD_ID));
            $this->Applicationforms->validateOperatorDepartment($applicationform, $currentUser, $data);

            if ($this->Applicationforms->save($applicationform)) {
                (new ApplicationformZeroWorkingDaysNotifier())->notify($applicationform);
                $this->Flash->success(__('La demande de recrutement a été créée avec succès.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->flashValidationErrors($applicationform, 'Applicationforms');
        }

        // Récupération des données de référence et de sécurité (ADR 0042 / 0046)
        $fieldSchema = $this->fieldAuthorizationSchema('Applicationforms');

        // Listes de références filtrées par le périmètre (visibleTo)
        $contracttypes = $this->Applicationforms->Contracttypes
            ->find('visibleTo', user: $currentUser)->find('list')->toArray();
        $hiringreasons = $this->Applicationforms->Hiringreasons
            ->find('visibleTo', user: $currentUser)->find('list')->toArray();
        $professionalcategories = $this->Applicationforms->Professionalcategories
            ->find('visibleTo', user: $currentUser)->find('list')->toArray();
        $worktimes = $this->Applicationforms->Worktimes
            ->find('visibleTo', user: $currentUser)->find('list')->toArray();
        $periods = $this->Applicationforms->Periods
            ->find('visibleTo', user: $currentUser)
            ->where(['Periods.code !=' => Period::CODE_EUR_PER_HOUR])
            ->find('list')->toArray();
        $budgetfeatures = $this->Applicationforms->Budgetfeatures
            ->find('visibleTo', user: $currentUser)->find('list')->toArray();
        $yesnos = $this->Applicationforms->Yesnos
            ->find('visibleTo', user: $currentUser)->find('list')->toArray();
        /** @var array<int, string> $collaborators */
        $collaborators = $this->Applicationforms->Users
            ->find('visibleTo', user: $currentUser)
            ->find('list', keyField: 'id', valueField: 'display_name')->toArray();
        $assistantField = $this->assistantFieldFor($applicationform, $currentUser, $fieldSchema);
        $departmentManagers = [];

        $this->set(compact(
            'applicationform',
            'canLoadCgrConfig',
            'fieldSchema',
            'contracttypes',
            'hiringreasons',
            'professionalcategories',
            'worktimes',
            'periods',
            'budgetfeatures',
            'yesnos',
            'collaborators',
            'assistantField',
            'departmentManagers',
        ));

        return null;
    }

    /**
     * Action Edit (GET/POST /applicationforms/edit/{id})
     *
     * @param string $id Identifiant de la demande.
     * @return \Cake\Http\Response|null Redirection ou rendu HTML.
     */
    public function edit(string $id): ?Response
    {
        /** @var \Authorization\IdentityInterface $identity */
        $identity = $this->request->getAttribute('identity');
        $canLoadCgrConfig = $identity->can('add', $this->Applicationforms->newEmptyEntity());
        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        // 3. Traitement de la soumission POST / PUT / PATCH
        if ($this->request->is(['post', 'put', 'patch'])) {
            [$applicationform, $saved] = $this->Applicationforms->updateForOperator(
                $id,
                $this->authorizedRequestData('Applicationforms'),
                $currentUser,
                fn(Applicationform $form) => $this->Authorization->authorize($form, 'edit'),
                contain: ['Comments', 'Departments' => ['Managers']],
            );
            if ($saved) {
                (new ApplicationformZeroWorkingDaysNotifier())->notify($applicationform);
                $this->Flash->success(__(
                    'La demande de recrutement #{0} a été mise à jour avec succès.',
                    $applicationform->id,
                ));

                return $this->redirect(['action' => 'index']);
            }

            $this->flashValidationErrors($applicationform, 'Applicationforms');
            $persistedForm = $this->Applicationforms->get($id, contain: ['Assistants']);
        } else {
            $applicationform = $this->Applicationforms->get($id, contain: [
                'Comments', 'Departments' => ['Managers'], 'Assistants',
            ]);
            $persistedForm = $applicationform;
        }
        $this->Authorization->authorize($persistedForm, 'edit');

        // 4. Chargement des listes pour le rendu du formulaire
        $fieldSchema = $this->fieldAuthorizationSchema('Applicationforms');
        $assistantField = $this->assistantFieldFor($applicationform, $currentUser, $fieldSchema, $persistedForm);
        $circuitLocked = $this->Applicationforms->isCircuitLocked($applicationform);
        if ($circuitLocked) {
            $fieldSchema[Applicationform::FIELD_CONTRACTTYPE_ID] = 'VIEW';
            $fieldSchema[Applicationform::FIELD_DEPARTMENT_ID] = 'VIEW';
        }
        // Récupération des départements autorisés sous forme d'arbre
        // $departments = $this->Applicationforms->Departments
        //     ->find('treeVisibleTo', user: $currentUser)
        //     ->toArray();
        $contracttypes = $this->Applicationforms->Contracttypes->getVisibleList($currentUser);
        $hiringreasons = $this->Applicationforms->Hiringreasons->getVisibleList($currentUser);
        $professionalcategories = $this->Applicationforms->Professionalcategories->getVisibleList($currentUser);
        $worktimes = $this->Applicationforms->Worktimes->getVisibleList($currentUser);
        $periods = $this->Applicationforms->Periods->getVisibleList($currentUser);
        $periodId = (int)$applicationform->get(Applicationform::FIELD_PERIOD_ID);
        $period = $this->Applicationforms->Periods->find()
            ->select([Period::FIELD_ID, Period::FIELD_CODE])
            ->where([Period::FIELD_ID => $periodId])
            ->first();
        if (
            $period instanceof Period
            && strtoupper(trim((string)$period->get(Period::FIELD_CODE))) === Period::CODE_EUR_PER_HOUR
        ) {
            $periods[$periodId] = __('€/heure — historique, choisir une unité prise en charge pour modifier');
        }
        $budgetfeatures = $this->Applicationforms->Budgetfeatures->getVisibleList($currentUser);
        $yesnos = $this->Applicationforms->Yesnos->getVisibleList($currentUser);

        // Les collaborateurs gardent leur périmètre général ; les assistantes
        // sont filtrées par le département de la demande.
        /** @var array<int, string> $collaborators */
        $collaborators = $this->Applicationforms->Users
            ->find('visibleTo', user: $currentUser)
            ->find('list', keyField: 'id', valueField: 'display_name')
            ->toArray();
        $departmentManagers = $applicationform->get('department')?->get('managers') ?? [];

        $this->set(compact(
            'applicationform',
            'persistedForm',
            'canLoadCgrConfig',
            'fieldSchema',
            // 'departments',
            'contracttypes',
            'hiringreasons',
            'professionalcategories',
            'worktimes',
            'periods',
            'budgetfeatures',
            'yesnos',
            'collaborators',
            'assistantField',
            'departmentManagers',
            'circuitLocked',
        ));

        return null;
    }

    /**
     * Présente le champ selon son ACL et les droits sur la DAE enregistrée.
     *
     * @param array<string, string> $fieldSchema Matrice de champs avant les restrictions du workflow.
     * @return array{access: string, displayName?: ?string, options?: array<int|string, string>, defaultId?: int, selectedId?: ?int}
     */
    private function assistantFieldFor(
        Applicationform $applicationform,
        User $operator,
        array $fieldSchema,
        ?Applicationform $persistedForm = null,
    ): array {
        $access = FieldAuthorizationService::fieldAccessLevel($fieldSchema, Applicationform::FIELD_ASSISTANT_ID);
        if (!in_array($access, [FieldAuthorization::ACCESS_LEVEL_EDIT, FieldAuthorization::ACCESS_LEVEL_VIEW], true)) {
            return ['access' => FieldAuthorization::ACCESS_LEVEL_NONE];
        }
        if (!$this->Authorization->can($persistedForm ?? $applicationform, 'selectAssistant')) {
            return [
                'access' => FieldAuthorization::ACCESS_LEVEL_VIEW,
                'displayName' => $persistedForm?->assistant?->display_name,
            ];
        }

        $departmentId = (int)$applicationform->get(Applicationform::FIELD_DEPARTMENT_ID);
        $options = $departmentId > 0 ? ($this->Applicationforms->assistantOptions($departmentId, $operator) ?? []) : [];

        $submittedData = $this->request->getData();
        $assistantWasSubmitted = $this->request->is(['post', 'put', 'patch'])
            && array_key_exists(Applicationform::FIELD_ASSISTANT_ID, $submittedData);
        $assistantId = $applicationform->get(Applicationform::FIELD_ASSISTANT_ID);
        $operatorId = (int)$operator->get(User::FIELD_ID);
        $selectedId = $assistantId !== null && isset($options[(int)$assistantId]) ? (int)$assistantId : null;
        if ($selectedId === null && !$assistantWasSubmitted && isset($options[$operatorId])) {
            $selectedId = $operatorId;
        }

        return [
            'access' => FieldAuthorization::ACCESS_LEVEL_EDIT,
            'options' => $options,
            'selectedId' => $selectedId,
            'defaultId' => $operatorId,
        ];
    }

    /**
     * Action Delete Hybride (POST/DELETE /applicationforms/delete/{id})
     *
     * @param string|null $id Identifiant de la demande.
     * @return \Cake\Http\Response|null Redirection ou payload JSON.
     */
    public function delete(?string $id = null): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);

        $applicationform = $this->Applicationforms->get($id);
        $this->Authorization->authorize($applicationform, 'delete');

        $success = false;
        try {
            if ((new ApplicationformValidationWorkflow())->deleteApplicationform($applicationform)) {
                $message = __('La demande de recrutement #{0} a été supprimée avec succès.', $id);
                $success = true;
            } else {
                throw new Exception(__("L'ORM a refusé la suppression de l'enregistrement."));
            }
        } catch (Exception $e) {
            $message = $e->getMessage();
        }

        if ($this->request->is('ajax') || $this->request->accepts('application/json')) {
            return $this->response
                ->withType('application/json')
                ->withStatus($success ? HttpStatusCode::HTTP_OK : HttpStatusCode::HTTP_BAD_REQUEST)
                ->withStringBody((string)json_encode([
                    'success' => $success,
                    'message' => $message,
                ]));
        }

        if ($success) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }

        return $this->redirect(['action' => 'index']);
    }
}
