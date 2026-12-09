<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integration\Service;

use AddApplicationformAssistantPermissions;
use App\Model\Entity\User;
use App\Service\Security\FieldAuthorizationService;
use App\Service\Security\PermissionResolver;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Migrations\Db\Adapter\MysqlAdapter;

/** Vérifie l’activation des capacités sur les matrices de champs vierges et personnalisées. */
final class AssistantPermissionsMigrationTest extends TestCase
{
    protected array $fixtures = [
        'app.Roles', 'app.Permissions', 'app.PermissionScopes', 'app.Role1Permissions', 'app.FieldAuthorizations',
    ];

    public function testLaReprisePreserveLesChampsEditablesEnLAbsenceDeMatrice(): void
    {
        $db = ConnectionManager::get('test');
        $db->insert('roles', ['id' => 2, 'code' => 'DEMANDEUR', 'name' => 'Demandeur', 'sort' => 'Demandeur']);
        $user = new User(['id' => 157, 'role_id' => 2]);
        $acl = new FieldAuthorizationService();
        $this->assertSame([], $acl->getFieldSchema($user, 'Applicationforms'));
        require_once CONFIG . 'Migrations/20261209100000_AddApplicationformAssistantPermissions.php';
        $migration = new AddApplicationformAssistantPermissions();
        $migration->setAdapter(new MysqlAdapter(['connection' => $db, 'database' => 'daetf2_test']));
        $migration->up();

        $data = ['jobtitle' => 'Technicienne', 'department_id' => 2, 'contracttype_id' => 1, 'assistant_id' => 158];
        $this->assertSame($data, $acl->filterAuthorizedRequestData($user, 'Applicationforms', $data));
        $this->assertSame([], $acl->getFieldSchema($user, 'Applicationforms'));
        $resolver = new PermissionResolver();
        foreach (['applicationforms.read_as_assistant', 'applicationforms.update_as_assistant'] as $code) {
            $this->assertTrue($resolver->allows($user, $code, 'unscoped'));
        }
    }

    public function testLaRepriseAccordeLesDroitsDediesEtLeChampAssistantAuDemandeur(): void
    {
        $db = ConnectionManager::get('test');
        $db->insert('roles', ['id' => 2, 'code' => 'DEMANDEUR', 'name' => 'Demandeur', 'sort' => 'Demandeur']);
        $db->delete('permissions', [
            'resource' => 'applicationforms', 'action IN' => ['read_as_assistant', 'update_as_assistant'],
        ]);
        foreach (['assistant_id', 'jobtitle'] as $field) {
            $db->insert('field_authorizations', [
                'role_id' => 2, 'resource' => 'Applicationforms', 'target_type' => 'field',
                'target' => $field, 'access_level' => 'VIEW',
            ]);
        }
        require_once CONFIG . 'Migrations/20261209100000_AddApplicationformAssistantPermissions.php';
        $adapter = new MysqlAdapter(['connection' => $db, 'database' => 'daetf2_test', 'dryrun' => true]);
        $migration = new AddApplicationformAssistantPermissions();
        $migration->setAdapter($adapter);
        $migration->up();
        $user = new User(['id' => 157, 'role_id' => 2]);
        $acl = new FieldAuthorizationService();
        $this->assertSame('VIEW', $acl->getFieldSchema($user, 'Applicationforms')['assistant_id']);
        $adapter->setOptions(['dryrun' => false]);
        $migration->up();
        $migration->up();

        $resolver = new PermissionResolver();
        foreach (['applicationforms.read_as_assistant', 'applicationforms.update_as_assistant'] as $code) {
            $this->assertTrue($resolver->allows($user, $code, 'unscoped'));
        }
        foreach (['users.read', 'applicationforms.read', 'applicationforms.update'] as $code) {
            $this->assertFalse($resolver->allows($user, $code, 'assigned'));
        }
        $schema = $acl->getFieldSchema($user, 'Applicationforms');
        $this->assertSame('EDIT', $schema['assistant_id']);
        $this->assertSame('VIEW', $schema['jobtitle']);
    }
}
