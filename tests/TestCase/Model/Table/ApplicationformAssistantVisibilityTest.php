<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\User;
use App\Service\Security\PermissionResolver;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/** Vérifie la séparation des périmètres de lecture dans la requête ORM. */
final class ApplicationformAssistantVisibilityTest extends TestCase
{
    protected array $fixtures = [
        'app.Applicationforms', 'app.Users', 'app.ApplicationformAssistantRoles', 'app.Departments', 'app.UserDepartments',
        'app.Permissions', 'app.PermissionScopes', 'app.RolePermissions',
        'app.Contracttypes', 'app.Hiringreasons', 'app.Budgetfeatures', 'app.Professionalcategories',
        'app.Worktimes', 'app.Periods', 'app.Yesnos',
    ];

    public function testLaLectureDuneDaeDesigneeEstIndependanteDuPerimetreGenerique(): void
    {
        $db = ConnectionManager::get('test');
        $db->update('users', ['role_id' => 2], ['id' => 2]);
        $db->insert('user_departments', ['user_id' => 2, 'department_id' => 2]);
        $db->update('applicationforms', ['assistant_id' => 2, 'department_id' => 2, 'deleted' => null], ['id' => 1]);
        $forms = $this->getTableLocator()->get('Applicationforms');
        $assistant = new User(['id' => 2, 'role_id' => User::ROLE_DEMANDEUR]);
        $form = $forms->get(1);
        $permissions = new PermissionResolver();
        $this->assertFalse($permissions->allowsApplicationform($assistant, 'applicationforms.read', $form));
        $this->assertFalse($permissions->allowsApplicationform($assistant, 'applicationforms.update', $form));
        $this->assertSame([1], $forms->find('visibleTo', user: $assistant)->all()->extract('id')->toList());

        $read = $this->getTableLocator()->get('Permissions')->find()
            ->where(['code' => 'applicationforms.read_as_assistant'])->firstOrFail();
        $db->delete('role_permissions', ['role_id' => 2, 'permission_id' => $read->get('id')]);
        $this->assertSame(0, $forms->find('visibleTo', user: $assistant)->count());
    }
}
