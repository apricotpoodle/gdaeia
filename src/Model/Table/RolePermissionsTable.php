<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\RolePermission;
use App\Service\Security\PermissionResolver;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use InvalidArgumentException;

/**
 * Attributions de permissions et de périmètres aux rôles.
 *
 * @method \Cake\Datasource\EntityInterface saveOrFail(\Cake\Datasource\EntityInterface $entity)
 */
class RolePermissionsTable extends AppTable
{
    /** Initialise les associations des attributions. */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('role_permissions');
        $this->setPrimaryKey(RolePermission::FIELD_ID);
        $this->belongsTo('Roles', ['foreignKey' => RolePermission::FIELD_ROLE_ID]);
        $this->belongsTo('Permissions', ['foreignKey' => RolePermission::FIELD_PERMISSION_ID]);
    }

    /** Valide le rôle, la permission et le périmètre. */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->integer(RolePermission::FIELD_ROLE_ID)->notEmptyString(RolePermission::FIELD_ROLE_ID)
            ->integer(RolePermission::FIELD_PERMISSION_ID)->notEmptyString(RolePermission::FIELD_PERMISSION_ID)
            ->inList(RolePermission::FIELD_SCOPE_TYPE, PermissionResolver::SCOPE_TYPES);
    }

    /** Vérifie l’unicité et les références des attributions. */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique([
            RolePermission::FIELD_ROLE_ID,
            RolePermission::FIELD_PERMISSION_ID,
            RolePermission::FIELD_SCOPE_TYPE,
        ]));
        $rules->add($rules->existsIn([RolePermission::FIELD_ROLE_ID], 'Roles'));
        $rules->add($rules->existsIn([RolePermission::FIELD_PERMISSION_ID], 'Permissions'));

        return $rules;
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery<\App\Model\Entity\RolePermission> $query Requête.
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\RolePermission> Requête filtrée.
     */
    public function findForRolePermission(SelectQuery $query, int $roleId, string $code): SelectQuery
    {
        return $query
            ->contain(['Permissions'])
            ->where([
                'RolePermissions.role_id' => $roleId,
                'Permissions.code' => $code,
            ]);
    }

    /** Remplace toutes les attributions du rôle cible par celles du rôle modèle. */
    public function copyScopesFromRole(int $targetRoleId, int $sourceRoleId): void
    {
        $this->getConnection()->transactional(function () use ($targetRoleId, $sourceRoleId): void {
            $roles = $this->getAssociation('Roles')->getTarget();
            if (
                $targetRoleId === $sourceRoleId
                || !$roles->exists(['id' => $targetRoleId])
                || !$roles->exists(['id' => $sourceRoleId])
            ) {
                throw new InvalidArgumentException(__('Le rôle cible ou le rôle modèle est invalide.'));
            }

            /** @var list<array{permission_id: int|string, scope_type: string}> $sourceAssignments */
            $sourceAssignments = $this->find()
                ->select(['permission_id', 'scope_type'])
                ->where(['role_id' => $sourceRoleId])
                ->orderByAsc('permission_id')
                ->orderByAsc('scope_type')
                ->enableHydration(false)
                ->all()
                ->toList();

            if ($sourceAssignments !== []) {
                $permissionIds = array_values(array_unique(array_map(
                    static fn(array $assignment): int => (int)$assignment['permission_id'],
                    $sourceAssignments,
                )));
                $scopeTypes = array_values(array_unique(array_map(
                    static fn(array $assignment): string => $assignment['scope_type'],
                    $sourceAssignments,
                )));
                $permissionScopes = TableRegistry::getTableLocator()->get('PermissionScopes');
                $admissibleAssignments = $permissionScopes->find()
                    ->select(['permission_id', 'scope_type'])
                    ->where([
                        'permission_id IN' => $permissionIds,
                        'scope_type IN' => $scopeTypes,
                    ])
                    ->enableHydration(false)
                    ->all()
                    ->toList();
                $admissibleKeys = [];
                foreach ($admissibleAssignments as $assignment) {
                    $key = (int)$assignment['permission_id'] . ':' . $assignment['scope_type'];
                    $admissibleKeys[$key] = true;
                }

                foreach ($sourceAssignments as $assignment) {
                    $key = (int)$assignment['permission_id'] . ':' . $assignment['scope_type'];
                    if (!isset($admissibleKeys[$key])) {
                        throw new InvalidArgumentException(__('Le rôle modèle contient un périmètre non admissible.'));
                    }
                }
            }

            $this->deleteAll(['role_id' => $targetRoleId]);
            foreach ($sourceAssignments as $assignment) {
                /** @var \App\Model\Entity\RolePermission $rolePermission */
                $rolePermission = $this->newEntity([
                    'role_id' => $targetRoleId,
                    'permission_id' => (int)$assignment['permission_id'],
                    'scope_type' => $assignment['scope_type'],
                ]);
                $this->saveOrFail($rolePermission);
            }
        });
    }
}
