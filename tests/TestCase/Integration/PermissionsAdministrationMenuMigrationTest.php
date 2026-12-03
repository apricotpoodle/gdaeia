<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integration;

use AddPermissionsAdministrationMenu;
use Cake\TestSuite\TestCase;

final class PermissionsAdministrationMenuMigrationTest extends TestCase
{
    protected array $fixtures = [
        'app.Roles',
        'app.Departments',
        'app.Permissions',
        'app.Menus',
        'app.RoleMenus',
    ];

    public function testLaMigrationAjouteLeLienSousAdministrationEtReprendLesRolesDeMenus(): void
    {
        $menus = $this->getTableLocator()->get('Menus');
        $sourceMenu = $menus->saveOrFail($menus->newEntity([
            'name' => 'Menus source',
            'url' => '/menus',
            'active' => true,
            'disabled' => false,
            'dividor_before' => false,
        ]));
        $roleMenus = $this->getTableLocator()->get('RoleMenus');
        $roleMenus->saveOrFail($roleMenus->newEntity([
            'role_id' => 1,
            'menu_id' => $sourceMenu->get('id'),
            'department_id' => null,
        ]));

        require_once ROOT . DS . 'config' . DS . 'Migrations' . DS
            . '20261203120000_AddPermissionsAdministrationMenu.php';
        $migration = new AddPermissionsAdministrationMenu();
        $migration->up();
        $migration->up();

        $permissionMenu = $menus->find()->where(['url' => '/permissions'])->firstOrFail();
        $parent = $menus->get($permissionMenu->get('parent_id'));
        self::assertSame('Administration', $parent->get('name'));
        self::assertSame(3, (int)$permissionMenu->get('required_permission_id'));
        self::assertSame(1, $menus->find()->where(['url' => '/permissions'])->count());
        self::assertSame(
            [1],
            $roleMenus->find()->where(['menu_id' => $permissionMenu->get('id')])
                ->all()->extract('role_id')->toList(),
        );
    }
}
