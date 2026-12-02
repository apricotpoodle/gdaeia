<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\HttpStatusCode;
use App\Model\Entity\User;
use App\Service\Security\PermissionResolver;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use RuntimeException;

/**
 * API de configuration des rôles validateurs par sous-arbre de départements.
 *
 * @property \App\Model\Table\ValidationsequencesTable $Validationsequences
 */
class ValidationsequencesController extends AppController
{
    /** @return void */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setClassName('Json');
    }

    /** Retourne l'arbre des départements sélectionnables. */
    public function departmentsTree(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Validationsequences->newEmptyEntity(), 'index');
        $departments = $this->fetchTable('Departments')
            ->find('threaded')
            ->where(['Departments.deleted IS' => null])
            ->where($this->readDepartmentConditions())
            ->orderBy(['Departments.lft' => 'ASC'])
            ->all();
        $this->set('data', $departments);
        $this->viewBuilder()->setOption('serialize', ['data']);
    }

    /** Retourne les rôles validateurs administrables. */
    public function roles(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Validationsequences->newEmptyEntity(), 'index');
        $roles = $this->fetchTable('Roles')->find('visibleTo', user: $this->getOperator())
            ->orderByAsc('Roles.name')->all();
        $this->set('data', $roles);
        $this->viewBuilder()->setOption('serialize', ['data']);
    }

    /** Retourne les rôles présents sur tous les départements sélectionnés. */
    public function assignedRoles(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Validationsequences->newEmptyEntity(), 'index');
        $rawDepartmentIds = $this->request->getQuery('department_ids');
        if (!is_array($rawDepartmentIds) || $rawDepartmentIds === []) {
            $this->set('data', []);
            $this->viewBuilder()->setOption('serialize', ['data']);

            return;
        }
        $departmentIds = $this->resolveDepartmentIds($rawDepartmentIds, false);

        $sequences = $this->Validationsequences->find()
            ->select([
                'role_id',
                'sequence' => 'MIN(Validationsequences.sequence)',
                'sequence_max' => 'MAX(Validationsequences.sequence)',
                'reminder_delay_hours' => 'MIN(Validationsequences.reminder_delay_hours)',
            ])
            ->innerJoinWith('Roles')
            ->contain(['Roles'])
            ->where([
                'Validationsequences.department_id IN' => $departmentIds,
                'Validationsequences.deleted IS' => null,
            ])
            ->groupBy(['Validationsequences.role_id'])
            ->having(['COUNT(DISTINCT Validationsequences.department_id) =' => count($departmentIds)])
            ->orderByAsc('Roles.name')
            ->all()
            ->toList();
        /** @var list<\App\Model\Entity\Validationsequence> $sequences */

        $data = array_map(static function ($sequence): array {
            return [
                'id' => (int)$sequence->role_id,
                'code' => (string)$sequence->role->code,
                'name' => (string)$sequence->role->name,
                'sequence' => (int)$sequence->sequence === (int)$sequence->sequence_max
                    ? (int)$sequence->sequence : null,
                'reminder_delay_hours' => $sequence->reminder_delay_hours === null
                    ? null : (int)$sequence->reminder_delay_hours,
            ];
        }, $sequences);
        $this->set('data', $data);
        $this->viewBuilder()->setOption('serialize', ['data']);
    }

    /** Affecte un rôle à la racine et à tous les descendants sélectionnés. */
    public function assignRole(): Response
    {
        $this->request->allowMethod(['post']);
        $this->authorizeManagement('add');
        $rawData = $this->request->getData();
        $rawData['sequence'] ??= 1;
        $data = $this->authorizedRequestData('Validationsequences', $rawData);
        $departmentIds = $this->resolveDepartmentIds($data['department_ids'] ?? null);
        $this->authorizeManagement('add', $departmentIds);
        $roleId = $this->positiveInteger($data['role_id'] ?? null, 'role_id');
        $sequence = $this->positiveInteger($data['sequence'] ?? null, 'sequence');
        $operator = $this->getOperator();
        $role = $this->fetchTable('Roles')->find('visibleTo', user: $operator)
            ->where(['Roles.id' => $roleId])
            ->first();
        if ($role === null) {
            throw new NotFoundException(__('Le rôle validateur est introuvable ou inactif.'));
        }

        /** @var \App\Model\Entity\Validationsequence|null $invalidSequence */
        $invalidSequence = null;
        try {
            $created = $this->Validationsequences->getConnection()->transactional(
                function () use ($departmentIds, $roleId, $sequence, &$invalidSequence): int {
                    $existing = $this->Validationsequences->find()
                    ->where(['department_id IN' => $departmentIds, 'role_id' => $roleId])
                    ->all()->indexBy('department_id')->toArray();
                    /** @var array<int, \App\Model\Entity\Validationsequence> $existing */
                    $created = 0;
                    foreach ($departmentIds as $departmentId) {
                        if (isset($existing[$departmentId])) {
                            if ($existing[$departmentId]->deleted !== null) {
                                $existing[$departmentId]->patch([
                                'deleted' => null,
                                'sequence' => $sequence,
                                'name' => '',
                                ]);
                                if (!$this->Validationsequences->save($existing[$departmentId])) {
                                    $invalidSequence = $existing[$departmentId];
                                    throw new RuntimeException(__(
                                        'Impossible de réactiver la séquence de validation.',
                                    ));
                                }
                                $created++;
                            }
                            continue;
                        }
                        $entity = $this->Validationsequences->newEntity([
                        'department_id' => $departmentId,
                        'role_id' => $roleId,
                        'sequence' => $sequence,
                        'name' => '',
                        ]);
                        if (!$this->Validationsequences->save($entity)) {
                            $invalidSequence = $entity;
                            throw new RuntimeException(__('Impossible d’enregistrer la séquence de validation.'));
                        }
                        $created++;
                    }
                    $this->assertContiguousSequences($departmentIds);

                    return $created;
                },
            );
        } catch (BadRequestException $exception) {
            return $this->jsonError($exception->getMessage());
        } catch (RuntimeException $exception) {
            if ($invalidSequence !== null) {
                return $this->validationErrorResponse($invalidSequence, 'Validationsequences');
            }

            return $this->jsonError($exception->getMessage());
        }

        return $this->jsonSuccess(['associations_created' => $created]);
    }

    /** Retire un rôle de tous les départements sélectionnés. */
    public function unassignRole(): Response
    {
        $this->request->allowMethod(['post']);
        $this->authorizeManagement('delete');
        $data = $this->authorizedRequestData('Validationsequences');
        $departmentIds = $this->resolveDepartmentIds($data['department_ids'] ?? null);
        $this->authorizeManagement('delete', $departmentIds);
        $roleId = $this->positiveInteger($data['role_id'] ?? null, 'role_id');
        try {
            $deleted = $this->Validationsequences->getConnection()->transactional(
                function () use ($departmentIds, $roleId): int {
                    $deleted = $this->Validationsequences->updateAll([
                    'deleted' => DateTime::now(),
                    ], [
                        'department_id IN' => $departmentIds,
                        'role_id' => $roleId,
                        'deleted IS' => null,
                    ]);
                    $this->assertContiguousSequences($departmentIds);

                    return $deleted;
                },
            );
        } catch (BadRequestException $exception) {
            return $this->jsonError($exception->getMessage());
        }

        return $this->jsonSuccess(['associations_deleted' => $deleted]);
    }

    /** Définit manuellement le numéro de séquence pour la sélection. */
    public function updateSequence(): Response
    {
        $this->request->allowMethod(['post']);
        $this->authorizeManagement('edit');
        $data = $this->authorizedRequestData('Validationsequences');
        $departmentIds = $this->resolveDepartmentIds($data['department_ids'] ?? null);
        $this->authorizeManagement('edit', $departmentIds);
        $roleId = $this->positiveInteger($data['role_id'] ?? null, 'role_id');
        $sequence = $this->positiveInteger($data['sequence'] ?? null, 'sequence');
        try {
            $updated = $this->Validationsequences->getConnection()->transactional(
                function () use ($departmentIds, $roleId, $sequence): int {
                    $updated = $this->Validationsequences->updateAll(['sequence' => $sequence], [
                    'department_id IN' => $departmentIds,
                    'role_id' => $roleId,
                    'deleted IS' => null,
                    ]);
                    $this->assertContiguousSequences($departmentIds);

                    return $updated;
                },
            );
        } catch (BadRequestException $exception) {
            return $this->jsonError($exception->getMessage());
        }

        return $this->jsonSuccess(['associations_updated' => $updated]);
    }

    /** Définit le délai d'échéance d'une séquence, ou le repli global si nul. */
    public function updateDelay(): Response
    {
        $this->request->allowMethod(['post']);
        $this->authorizeManagement('edit');
        $data = $this->authorizedRequestData('Validationsequences');
        $departmentIds = $this->resolveDepartmentIds($data['department_ids'] ?? null);
        $this->authorizeManagement('edit', $departmentIds);
        $roleId = $this->positiveInteger($data['role_id'] ?? null, 'role_id');
        $rawDelay = $data['reminder_delay_hours'] ?? null;
        $delay = $rawDelay === null || $rawDelay === ''
            ? null : $this->positiveInteger($rawDelay, 'reminder_delay_hours');
        $updated = $this->Validationsequences->updateAll(['reminder_delay_hours' => $delay], [
            'department_id IN' => $departmentIds,
            'role_id' => $roleId,
            'deleted IS' => null,
        ]);
        if ($updated !== count($departmentIds)) {
            return $this->jsonError(
                __('Le rôle validateur n’est pas associé à tous les départements sélectionnés.'),
                [],
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return $this->jsonSuccess(['associations_updated' => $updated]);
    }

    /** @param list<int> $departmentIds Cibles concrètes, après les filtres départementaux existants. */
    private function authorizeManagement(string $action, array $departmentIds = []): void
    {
        foreach ($departmentIds === [] ? [null] : $departmentIds as $departmentId) {
            $sequence = $this->Validationsequences->newEmptyEntity();
            $sequence->set('department_id', $departmentId);
            $this->Authorization->authorize($sequence, $action);
        }
    }

    /** @param array<int> $departmentIds @return void */
    private function assertContiguousSequences(array $departmentIds): void
    {
        if (!$this->Validationsequences->hasContiguousSequencesForDepartments($departmentIds)) {
            throw new BadRequestException(__(
                'Chaque département doit disposer d’une séquence continue, commençant à 1.',
            ));
        }
    }

    /**
     * @param mixed $rawDepartmentIds Départements explicitement sélectionnés.
     * @param bool $expandDescendants Étend uniquement les opérations de gestion historiques.
     * @return list<int>
     */
    private function resolveDepartmentIds(mixed $rawDepartmentIds, bool $expandDescendants = true): array
    {
        $selectedIds = $this->positiveIntegerList($rawDepartmentIds, 'department_ids');
        /** @var \App\Model\Table\DepartmentsTable $departments */
        $departments = $this->fetchTable('Departments');
        $visibleQuery = $expandDescendants
            ? $departments->find('visibleTo', user: $this->getOperator())
            : $departments->find()->where(['Departments.deleted IS' => null])
                ->where($this->readDepartmentConditions());
        $visibleDepartments = $visibleQuery->select(['id', 'lft', 'rght'])->all()->toList();
        /** @var list<\App\Model\Entity\Department> $visibleDepartments */
        $selectedDepartments = array_filter(
            $visibleDepartments,
            static fn($department): bool => in_array((int)$department->id, $selectedIds, true),
        );
        if (count($selectedDepartments) !== count($selectedIds)) {
            throw new ForbiddenException(__('Au moins un département ciblé est hors de votre périmètre.'));
        }

        if (!$expandDescendants) {
            return $selectedIds;
        }

        $departmentIds = [];
        foreach ($visibleDepartments as $department) {
            foreach ($selectedDepartments as $selectedDepartment) {
                if ($department->lft >= $selectedDepartment->lft && $department->rght <= $selectedDepartment->rght) {
                    $departmentIds[] = (int)$department->id;
                    break;
                }
            }
        }

        return array_values(array_unique($departmentIds));
    }

    /**
     * Limite les lectures aux départements directs, indépendamment de departments.read.
     *
     * @return array<array-key, mixed>
     */
    private function readDepartmentConditions(): array
    {
        $user = $this->getOperator();
        $permissions = new PermissionResolver();
        if ($permissions->allows($user, 'validationsequences.read', PermissionResolver::SCOPE_ALL)) {
            return [];
        }
        if (!$permissions->allows($user, 'validationsequences.read', PermissionResolver::SCOPE_ASSIGNED)) {
            return ['1 = 0'];
        }
        $departmentIds = $this->fetchTable('UserDepartments')->find()
            ->select(['department_id'])->where(['user_id' => $user->get('id')]);

        return ['Departments.id IN' => $departmentIds];
    }

    /**
     * @param mixed $values
     * @param string $field
     * @return list<int>
     */
    private function positiveIntegerList(mixed $values, string $field): array
    {
        if (!is_array($values) || $values === []) {
            throw new BadRequestException(__('Le champ « {0} » doit être une liste non vide d’identifiants.', $field));
        }

        return array_values(array_unique(array_map(
            fn($value): int => $this->positiveInteger($value, $field),
            $values,
        )));
    }

    /** @param mixed $value @param string $field @return int */
    private function positiveInteger(mixed $value, string $field): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value < 1) {
            throw new BadRequestException(__('Le champ « {0} » doit être un entier positif.', $field));
        }

        return (int)$value;
    }

    /** @return \App\Model\Entity\User */
    private function getOperator(): User
    {
        $user = $this->request->getAttribute('identity')?->getOriginalData();
        if (!$user instanceof User) {
            throw new ForbiddenException(__('Opérateur invalide.'));
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $data
     * @return \Cake\Http\Response
     */
    private function jsonSuccess(array $data): Response
    {
        return $this->response
            ->withType('application/json')
            ->withStringBody((string)json_encode(['success' => true] + $data));
    }

    /**
     * @param array<string, mixed> $errors
     * @return \Cake\Http\Response
     */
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
