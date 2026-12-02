<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\HttpStatusCode;
use App\Model\Entity\ValidationCommentTemplate;
use App\Model\Entity\WorkflowSetting;
use App\Model\Table\ValidationCommentTemplatesTable;
use App\Service\ApplicationformDuplicationSettings;
use App\Service\DataGrid\TabulatorAdapter;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Response;

/** API du paramétrage global et des commentaires prédéfinis du workflow. */
/**
 * @property \App\Model\Table\WorkflowSettingsTable $WorkflowSettings
 */
class WorkflowSettingsController extends AppController
{
    /** @return void */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setClassName('Json');
    }

    /** Lit ou met à jour le délai global de validation, en heures. */
    public function defaultDueHours(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        /** @var \App\Model\Table\WorkflowSettingsTable $settings */
        $settings = $this->fetchTable('WorkflowSettings');
        $this->Authorization->authorize(
            $settings->newEmptyEntity(),
            $this->request->is('get') ? 'index' : 'manage',
        );
        /** @var \App\Model\Entity\WorkflowSetting|null $setting */
        $setting = $settings->find()->where(['name' => 'validation.default_due_hours'])->first();
        if ($this->request->is('get')) {
            $this->set('data', ['default_due_hours' => (int)($setting?->get(WorkflowSetting::FIELD_VALUE) ?? 72)]);
            $this->viewBuilder()->setOption('serialize', ['data']);

            return null;
        }

        $data = $this->authorizedRequestData('WorkflowSettings');
        $hours = $this->positiveInteger($data['default_due_hours'] ?? null, 'default_due_hours');
        $setting ??= $settings->newEntity(['name' => 'validation.default_due_hours']);
        $setting->set('value', (string)$hours);
        if (!$settings->save($setting)) {
            return $this->validationErrorResponse($setting, 'WorkflowSettings');
        }

        return $this->jsonSuccess(['default_due_hours' => $hours]);
    }

    /** Lit ou met à jour le délai de détection des cycles bloqués, en jours ouvrés. */
    public function blockedAfterBusinessDays(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $settings = $this->fetchTable('WorkflowSettings');
        $this->Authorization->authorize(
            $settings->newEmptyEntity(),
            $this->request->is('get') ? 'index' : 'manage',
        );
        $name = 'validation.blocked_after_business_days';
        $setting = $settings->find()->where(['name' => $name])->first();
        if ($this->request->is('get')) {
            $this->set('data', [
                'blocked_after_business_days' => (int)($setting?->get(WorkflowSetting::FIELD_VALUE) ?? 3),
            ]);
            $this->viewBuilder()->setOption('serialize', ['data']);

            return null;
        }
        $data = $this->authorizedRequestData('WorkflowSettings');
        $days = $this->positiveInteger($data['blocked_after_business_days'] ?? null, 'blocked_after_business_days');
        $setting ??= $settings->newEntity(['name' => $name]);
        $setting->set('value', (string)$days);
        if (!$settings->save($setting)) {
            return $this->validationErrorResponse($setting, 'WorkflowSettings');
        }

        return $this->jsonSuccess(['blocked_after_business_days' => $days]);
    }

    /** Lit ou met à jour l'obligation de commentaire par décision. */
    public function commentRequirements(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        /** @var \App\Model\Table\WorkflowSettingsTable $settings */
        $settings = $this->fetchTable('WorkflowSettings');
        $this->Authorization->authorize(
            $settings->newEmptyEntity(),
            $this->request->is('get') ? 'index' : 'manage',
        );
        $defaults = [
            'accepter' => false,
            'refuser' => true,
        ];
        $names = [
            'accepter' => 'validation.comment_required.accept',
            'refuser' => 'validation.comment_required.reject',
        ];
        $requirements = [];
        foreach ($names as $decision => $name) {
            $setting = $settings->find()->where(['name' => $name])->first();
            $requirements[$decision] = $setting === null
                ? $defaults[$decision]
                : $this->parseBoolean($setting->get(WorkflowSetting::FIELD_VALUE), $defaults[$decision]);
        }

        if ($this->request->is('get')) {
            return $this->jsonSuccess(['comment_requirements' => $requirements]);
        }

        $requestData = $this->request->getData();
        $data = $this->authorizedRequestData('WorkflowSettings', $requestData);
        $submittedFields = array_values(array_intersect(array_keys($requestData), array_keys($names)));
        if ($submittedFields === []) {
            return $this->jsonError(
                __('Au moins une obligation de commentaire doit être fournie.'),
                [],
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
        foreach ($submittedFields as $field) {
            if (!array_key_exists($field, $data)) {
                return $this->jsonError(
                    __('Vous n’êtes pas autorisé à modifier ce réglage.'),
                    [],
                    HttpStatusCode::HTTP_FORBIDDEN,
                );
            }
        }
        $requirements = [
            'accepter' => array_key_exists('accepter', $data)
                ? $this->parseBoolean($data['accepter'], $requirements['accepter'])
                : $requirements['accepter'],
            'refuser' => array_key_exists('refuser', $data)
                ? $this->parseBoolean($data['refuser'], $requirements['refuser'])
                : $requirements['refuser'],
        ];
        foreach ($names as $decision => $name) {
            if (!array_key_exists($decision, $data)) {
                continue;
            }
            $setting = $settings->find()->where(['name' => $name])->first()
                ?? $settings->newEntity(['name' => $name]);
            $setting->set('value', $requirements[$decision] ? '1' : '0');
            if (!$settings->save($setting)) {
                return $this->validationErrorResponse($setting, 'WorkflowSettings');
            }
        }

        return $this->jsonSuccess(['comment_requirements' => $requirements]);
    }

    /** Lit ou met à jour le coefficient de conversion k/mois. */
    public function kCoefficient(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $settings = $this->fetchTable('WorkflowSettings');
        $this->Authorization->authorize(
            $settings->newEmptyEntity(),
            $this->request->is('get') ? 'index' : 'manageKCoefficient',
        );
        $name = 'salary.k_coefficient';
        $setting = $settings->find()->where(['name' => $name])->first();
        $coefficient = (float)($setting?->get(WorkflowSetting::FIELD_VALUE) ?? 17.46);
        if ($this->request->is('get')) {
            return $this->jsonSuccess(['k_coefficient' => $coefficient]);
        }

        $value = str_replace(',', '.', trim((string)$this->request->getData('k_coefficient')));
        if (!is_numeric($value) || (float)$value <= 0) {
            return $this->jsonError(
                __('Le coefficient k doit être un nombre strictement positif.'),
                [],
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
        $setting ??= $settings->newEntity(['name' => $name]);
        $setting->set('value', number_format((float)$value, 4, '.', ''));
        if (!$settings->save($setting)) {
            return $this->validationErrorResponse($setting, 'WorkflowSettings');
        }

        return $this->jsonSuccess(['k_coefficient' => (float)$value]);
    }

    /** Lit ou met à jour les champs métier réinitialisés à la duplication. */
    public function duplicateResetFields(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $settings = $this->fetchTable('WorkflowSettings');
        $this->Authorization->authorize(
            $settings->newEmptyEntity(),
            $this->request->is('get') ? 'indexDuplicateResetFields' : 'manageDuplicateResetFields',
        );
        $setting = $settings->find()
            ->where(['name' => ApplicationformDuplicationSettings::SETTING_NAME])
            ->first();
        $storedValue = $setting?->get(WorkflowSetting::FIELD_VALUE);
        $fields = ApplicationformDuplicationSettings::resolveResetFields(
            is_string($storedValue) ? $storedValue : null,
        );
        if ($this->request->is('get')) {
            return $this->jsonSuccess([
                'fields' => $fields,
                'options' => ApplicationformDuplicationSettings::fieldOptions(),
            ]);
        }

        $submittedFields = $this->request->getData('fields');
        $errors = ApplicationformDuplicationSettings::validateResetFields($submittedFields);
        if ($errors !== []) {
            return $this->jsonError(
                __('Impossible d’enregistrer cette sélection.'),
                $errors,
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        /** @var array<string> $submittedFields */
        $setting ??= $settings->newEntity(['name' => ApplicationformDuplicationSettings::SETTING_NAME]);
        $fields = array_values(array_unique($submittedFields));
        $setting->set(
            WorkflowSetting::FIELD_VALUE,
            ApplicationformDuplicationSettings::serializeResetFields($fields),
        );
        if (!$settings->save($setting)) {
            return $this->validationErrorResponse($setting, 'WorkflowSettings');
        }

        return $this->jsonSuccess(['fields' => $fields]);
    }

    /** Retourne le catalogue de commentaires sous le contrat distant Tabulator. */
    public function commentTemplates(): void
    {
        $this->request->allowMethod(['get']);
        /** @var \App\Model\Table\ValidationCommentTemplatesTable $table */
        $table = $this->fetchTable('ValidationCommentTemplates');
        $this->Authorization->authorize($table->newEmptyEntity(), 'index');
        $adapter = new TabulatorAdapter();
        $query = $adapter->adaptRequest($this->request, $table->find());
        $data = $this->paginate($query, [
            'limit' => (int)($this->request->getQuery('size') ?? 20),
            'page' => (int)($this->request->getQuery('page') ?? 1),
            'sortableFields' => ['decision', 'label', 'content', 'position', 'active'],
        ]);
        $output = $adapter->adaptResponse($data, $this->createGridRightsFormatter());
        $this->set($output);
        $this->viewBuilder()->setOption('serialize', array_keys($output));
    }

    /** Crée un commentaire prédéfini. */
    public function createCommentTemplate(): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Table\ValidationCommentTemplatesTable $table */
        $table = $this->fetchTable('ValidationCommentTemplates');
        $template = $table->newEmptyEntity();
        $this->Authorization->authorize($template, 'add');

        return $this->saveCommentTemplate($table->patchEntity($template, $this->authorizedRequestData(
            'ValidationCommentTemplates',
        ), [
            'fields' => ['decision', 'label', 'content', 'position', 'active'],
        ]), $table);
    }

    /** Modifie un commentaire prédéfini. */
    public function updateCommentTemplate(string $id): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Table\ValidationCommentTemplatesTable $table */
        $table = $this->fetchTable('ValidationCommentTemplates');
        $template = $table->get($this->positiveInteger($id, 'id'));
        $this->Authorization->authorize($template, 'edit');

        return $this->saveCommentTemplate($table->patchEntity($template, $this->authorizedRequestData(
            'ValidationCommentTemplates',
        ), [
            'fields' => ['decision', 'label', 'content', 'position', 'active'],
        ]), $table);
    }

    /** Supprime un commentaire prédéfini. */
    public function deleteCommentTemplate(string $id): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Table\ValidationCommentTemplatesTable $table */
        $table = $this->fetchTable('ValidationCommentTemplates');
        $template = $table->get($this->positiveInteger($id, 'id'));
        $this->Authorization->authorize($template, 'delete');
        if (!$table->delete($template)) {
            return $this->jsonError(__('Impossible de supprimer le commentaire prédéfini.'));
        }

        return $this->jsonSuccess(['id' => (int)$id]);
    }

    /**
     * @param \App\Model\Entity\ValidationCommentTemplate $template Commentaire à enregistrer.
     * @param \App\Model\Table\ValidationCommentTemplatesTable $table Table de persistance.
     * @return \Cake\Http\Response Réponse JSON normalisée.
     */
    private function saveCommentTemplate(
        ValidationCommentTemplate $template,
        ValidationCommentTemplatesTable $table,
    ): Response {
        if (!$table->save($template)) {
            return $this->validationErrorResponse($template, 'ValidationCommentTemplates');
        }

        return $this->jsonSuccess(['template' => $template]);
    }

    /** @param mixed $value Valeur à contrôler. @param string $field Nom du champ. @return int Entier positif. */
    private function positiveInteger(mixed $value, string $field): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < 1) {
            throw new BadRequestException(__('Le champ « {0} » doit être un entier positif.', $field));
        }

        return (int)$value;
    }

    /** Convertit une valeur JSON/formulaire en booléen avec une valeur de repli. */
    private function parseBoolean(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (bool)$value;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }

        return $default;
    }

    /** @param array<string, mixed> $data Données de succès. @return \Cake\Http\Response Réponse JSON. */
    private function jsonSuccess(array $data): Response
    {
        return $this->response->withType('application/json')
            ->withStringBody((string)json_encode(['success' => true] + $data));
    }

    /** @param array<string, mixed> $errors Erreurs détaillées. @param int $status Code HTTP. @return \Cake\Http\Response Réponse JSON. */
    private function jsonError(
        string $message,
        array $errors = [],
        int $status = HttpStatusCode::HTTP_BAD_REQUEST,
    ): Response {
        return $this->response->withType('application/json')->withStatus($status)
            ->withStringBody((string)json_encode([
                'success' => false,
                'message' => $message,
                'errors' => $errors,
            ], JSON_UNESCAPED_UNICODE));
    }
}
