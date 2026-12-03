<?php
declare(strict_types=1);

use App\Model\Entity\Menu;
use App\Model\Entity\Permission;
use Cake\ORM\TableRegistry;
use Migrations\BaseMigration;

/** Ajoute l’entrée d’administration des permissions au menu général. */
final class AddPermissionsAdministrationMenu extends BaseMigration
{
    private const PARENT_NAME = 'Administration';

    private const MENU_NAME = 'Permissions';

    private const MENU_URL = '/permissions';

    public function up(): void
    {
        $menus = TableRegistry::getTableLocator()->get('Menus');
        $permissions = TableRegistry::getTableLocator()->get('Permissions');
        $permission = $permissions->find()->where([
            Permission::FIELD_RESOURCE => 'menus',
            Permission::FIELD_ACTION => 'manage',
        ])->first();
        if ($permission === null) {
            throw new \RuntimeException('La permission menus.manage est introuvable.');
        }

        $parent = $menus->find()->where([
            Menu::FIELD_NAME => self::PARENT_NAME,
            Menu::FIELD_PARENT_ID . ' IS' => null,
        ])->first();
        if ($parent === null) {
            $parent = $menus->saveOrFail($menus->newEntity([
                Menu::FIELD_NAME => self::PARENT_NAME,
                Menu::FIELD_URL => null,
                Menu::FIELD_ACTIVE => true,
                Menu::FIELD_DISABLED => false,
                Menu::FIELD_DIVIDOR_BEFORE => false,
            ]));
        }

        $permissionMenu = $menus->find()->where([Menu::FIELD_URL => self::MENU_URL])->first();
        if ($permissionMenu === null) {
            $permissionMenu = $menus->newEntity([]);
        }
        $permissionMenu->set(Menu::FIELD_PARENT_ID, $parent->get(Menu::FIELD_ID));
        $permissionMenu->set(Menu::FIELD_NAME, self::MENU_NAME);
        $permissionMenu->set(Menu::FIELD_URL, self::MENU_URL);
        $permissionMenu->set(Menu::FIELD_ACTIVE, true);
        $permissionMenu->set(Menu::FIELD_DISABLED, false);
        $permissionMenu->set(Menu::FIELD_DIVIDOR_BEFORE, false);
        $permissionMenu->set(
            Menu::FIELD_REQUIRED_PERMISSION_ID,
            $permission->get(Permission::FIELD_ID),
            ['guard' => false],
        );
        $permissionMenu = $menus->saveOrFail($permissionMenu);

        $sourceMenu = $menus->find()->where([Menu::FIELD_URL => '/menus'])->first();
        if ($sourceMenu === null) {
            return;
        }

        $roleMenus = TableRegistry::getTableLocator()->get('RoleMenus');
        foreach ($roleMenus->find()->where([
            'menu_id' => $sourceMenu->get(Menu::FIELD_ID),
        ]) as $sourceAssignment) {
            $criteria = [
                'role_id' => $sourceAssignment->get('role_id'),
                'menu_id' => $permissionMenu->get(Menu::FIELD_ID),
            ];
            $departmentId = $sourceAssignment->get('department_id');
            $criteria[$departmentId === null ? 'department_id IS' : 'department_id'] = $departmentId;
            if ($roleMenus->exists($criteria)) {
                continue;
            }

            $roleMenus->saveOrFail($roleMenus->newEntity([
                'role_id' => $sourceAssignment->get('role_id'),
                'menu_id' => $permissionMenu->get(Menu::FIELD_ID),
                'department_id' => $departmentId,
            ]));
        }
    }

    public function down(): void
    {
        $menus = TableRegistry::getTableLocator()->get('Menus');
        $permissionMenu = $menus->find()->where([Menu::FIELD_URL => self::MENU_URL])->first();
        if ($permissionMenu !== null) {
            $roleMenus = TableRegistry::getTableLocator()->get('RoleMenus');
            $roleMenus->deleteAll(['menu_id' => $permissionMenu->get(Menu::FIELD_ID)]);
            $menus->deleteOrFail($permissionMenu);
        }

        $parent = $menus->find()->where([
            Menu::FIELD_NAME => self::PARENT_NAME,
            Menu::FIELD_PARENT_ID . ' IS' => null,
        ])->first();
        if ($parent !== null && $menus->find()->where([
            Menu::FIELD_PARENT_ID => $parent->get(Menu::FIELD_ID),
        ])->count() === 0) {
            $menus->deleteOrFail($parent);
        }
    }
}
