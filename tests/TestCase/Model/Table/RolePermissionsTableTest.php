<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use RuntimeException;

/** Vérifie les opérations atomiques sur les attributions de rôles. */
final class RolePermissionsTableTest extends TestCase
{
    protected array $fixtures = [
        'app.Roles',
        'app.Permissions',
        'app.PermissionScopes',
        'app.Role1Permissions',
    ];

    public function testUneEcritureEchoueeRestaureToutesLesAttributionsDuRoleCible(): void
    {
        $connection = ConnectionManager::get('test');
        foreach ([2, 3] as $id) {
            $connection->insert('roles', [
                'id' => $id,
                'code' => 'copie-' . $id,
                'name' => 'Rôle ' . $id,
                'sort' => (string)$id,
            ]);
        }
        $assignments = [
            ['id' => 100, 'role_id' => 2, 'permission_id' => 4, 'scope_type' => 'self'],
            ['id' => 101, 'role_id' => 2, 'permission_id' => 5, 'scope_type' => 'assigned'],
            ['id' => 102, 'role_id' => 3, 'permission_id' => 21, 'scope_type' => 'unscoped'],
            ['id' => 103, 'role_id' => 3, 'permission_id' => 4, 'scope_type' => 'self'],
        ];
        foreach ($assignments as $assignment) {
            $connection->insert('role_permissions', $assignment);
        }

        $table = $this->getTableLocator()->get('RolePermissions');
        $targetBefore = $this->lignesRole(3);
        $saveCount = 0;
        $table->getEventManager()->on('Model.beforeSave', static function ($event, $entity) use (&$saveCount): void {
            if ((int)$entity->get('role_id') === 3) {
                $saveCount++;
                if ($saveCount === 2) {
                    throw new RuntimeException('Échec simulé de la copie.');
                }
            }
        });

        try {
            $table->copyScopesFromRole(3, 2);
            self::fail('La sauvegarde simulée devait échouer.');
        } catch (RuntimeException $exception) {
            self::assertSame('Échec simulé de la copie.', $exception->getMessage());
        }

        self::assertSame($targetBefore, $this->lignesRole(3));
    }

    public function testUnRoleModeleInexistantNeVidePasLeRoleCible(): void
    {
        $connection = ConnectionManager::get('test');
        foreach ([2, 3] as $id) {
            $connection->insert('roles', [
                'id' => $id,
                'code' => 'copie-' . $id,
                'name' => 'Rôle ' . $id,
                'sort' => (string)$id,
            ]);
        }
        $connection->insert('role_permissions', [
            'id' => 100,
            'role_id' => 3,
            'permission_id' => 4,
            'scope_type' => 'self',
        ]);

        $table = $this->getTableLocator()->get('RolePermissions');
        $targetBefore = $this->lignesRole(3);
        try {
            $table->copyScopesFromRole(3, 4);
            self::fail('Un rôle modèle inexistant doit être refusé.');
        } catch (InvalidArgumentException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }

        self::assertSame($targetBefore, $this->lignesRole(3));
    }

    /** @return list<array{permission_id: int, scope_type: string}> */
    private function lignesRole(int $roleId): array
    {
        return $this->getTableLocator()->get('RolePermissions')->find()
            ->select(['permission_id', 'scope_type'])
            ->where(['role_id' => $roleId])
            ->orderByAsc('permission_id')
            ->orderByAsc('scope_type')
            ->enableHydration(false)
            ->all()
            ->toList();
    }
}
