<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use AddApplicationformAssistantPermissions;
use App\Http\HttpStatusCode;
use App\Model\Entity\User;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Migrations\Db\Adapter\MysqlAdapter;
use PHPUnit\Framework\Attributes\DataProvider;

/** Exerce les droits des assistantes sur les routes Web et API de la DAE. */
final class ApplicationformAssistantsTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Applicationforms', 'app.Departments', 'app.Users', 'app.ApplicationformAssistantRoles', 'app.UserDepartments',
        'app.Permissions', 'app.PermissionScopes', 'app.RolePermissions', 'app.FieldAuthorizations',
        'app.Contracttypes', 'app.Hiringreasons', 'app.Budgetfeatures', 'app.Professionalcategories',
        'app.Worktimes', 'app.Periods', 'app.Yesnos', 'app.ValidationWorkflowRuns',
        'app.Validationsequences', 'app.Applicationvalidationsteps', 'app.Validations', 'app.Validationstatuses',
        'app.DepartmentManagers', 'app.Comments',
    ];

    private const DRAFT = [
        'department_id' => 2,
        'assistant_id' => 158,
        'jobtitle' => 'Poste du service B',
        'contracttype_id' => 1,
        'hiringreason_id' => 1,
        'professionalcategory_id' => 1,
        'worktime_id' => 1,
        'period_id' => 1,
        'grossremuneration' => '2500.00',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $db = ConnectionManager::get('test');
        $db->update('departments', ['name' => 'Service A', 'deleted' => null], ['id' => 1]);
        $db->update('departments', ['name' => 'Service B'], ['id' => 2]);
        foreach ([157 => 'Assistante A', 158 => 'Assistante B', 167 => 'Aurore', 180 => 'Zoé'] as $id => $name) {
            $db->insert('users', [
                'id' => $id, 'username' => 'demandeur-' . $id, 'role_id' => 2, 'issuperuser' => 0,
                'firstname' => $name, 'lastname' => 'Test', 'password' => 'fixture',
                'email' => 'demandeur-' . $id . '@example.test',
            ]);
            $db->insert('user_departments', ['user_id' => $id, 'department_id' => 2]);
        }
        $db->insert('user_departments', ['user_id' => 157, 'department_id' => 1]);
        $db->update('applicationforms', [
            'department_id' => 2, 'user_id' => 157, 'assistant_id' => 158, 'deleted' => null,
        ], ['id' => 1]);
        foreach (array_keys(self::DRAFT) as $field) {
            $db->insert('field_authorizations', [
                'role_id' => 2, 'resource' => 'Applicationforms', 'target_type' => 'field',
                'target' => $field, 'access_level' => 'EDIT',
            ]);
        }
        $this->enableCsrfToken();
        $this->loginAs(157);
    }

    public function testLesOptionsDuServiceNeDonnentPasAccesAuxFichesUtilisateurs(): void
    {
        $this->get('/api/applicationforms/assistants-for-department.json?department_id=2');
        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([157, 158, 167, 180], array_column($body['data'], 'id'));
        $this->get('/applicationforms/edit/1');
        $this->assertResponseOk();
        $this->assertResponseContains('Aurore Test');
        $this->assertResponseContains('Zoé Test');
        $this->get('/users/view/167');
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    /** @return array<string, array{?string}> */
    public static function droitsSansSelection(): array
    {
        return ['lecture seule' => ['VIEW'], 'masqué' => ['NONE'], 'règle absente' => [null]];
    }

    #[DataProvider('droitsSansSelection')]
    public function testLeFormulaireRespecteLaVisibiliteDeLAffectationEnregistree(?string $access): void
    {
        $this->setAssistantAccess($access);
        ConnectionManager::get('test')->delete('user_departments', ['user_id' => 158, 'department_id' => 2]);
        $this->get('/applicationforms/edit/1');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Aurore Test');
        $this->assertResponseNotContains('name="assistant_id"');
        $this->assertResponseNotContains('data-assistants-url');
        if ($access === 'VIEW') {
            $this->assertResponseContains('Assistante B Test');
        } else {
            $this->assertResponseNotContains('Assistante B Test');
            $this->assertResponseNotContains('value="158"');
        }
        $this->get('/applicationforms/add');
        $this->assertResponseOk();
        $this->assertResponseNotContains('name="assistant_id"');
        $this->assertResponseNotContains('data-assistants-url');
    }

    #[DataProvider('droitsSansSelection')]
    public function testLApiReserveLesOptionsAuChampEditableEnCreationEtEnEdition(?string $access): void
    {
        $this->setAssistantAccess($access);
        foreach (['', '&applicationform_id=1'] as $context) {
            $this->get('/api/applicationforms/assistants-for-department.json?department_id=2' . $context);
            $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        }
    }

    private function setAssistantAccess(?string $access): void
    {
        $db = ConnectionManager::get('test');
        $conditions = [
            'role_id' => 2, 'resource' => 'Applicationforms', 'target_type' => 'field', 'target' => 'assistant_id',
        ];
        if ($access === null) {
            $db->delete('field_authorizations', $conditions);
        } else {
            $db->update('field_authorizations', ['access_level' => $access], $conditions);
        }
    }

    public function testLaLectureGlobaleDesDepartementsNEtendPasLesServicesDeSaisie(): void
    {
        $this->loginAs(158);
        ConnectionManager::get('test')->insert('role_permissions', [
            'role_id' => 2, 'permission_id' => 1, 'scope_type' => 'all',
        ]);
        $this->get('/api/applicationforms/get-form-schema.json');
        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([2], array_column($body['departments'], 'value'));
        $this->get('/api/applicationforms/assistants-for-department.json?department_id=1');
        $this->assertResponseCode(HttpStatusCode::HTTP_NOT_FOUND);
    }

    /** @return array<string, array{bool}> */
    public static function interfaces(): array
    {
        return ['formulaire Web' => [false], 'API JSON' => [true]];
    }

    #[DataProvider('interfaces')]
    public function testLaCreatricePeutDesignerPuisChangerLAssistante(bool $api): void
    {
        $this->post($api ? '/api/applicationforms/add.json' : '/applicationforms/add', self::DRAFT);
        $forms = $this->getTableLocator()->get('Applicationforms');
        $created = $forms->find()->where(['jobtitle' => self::DRAFT['jobtitle']])->first();
        $this->assertNotNull($created, 'La DAE avec une collègue éligible doit être enregistrée.');
        $this->assertSame(157, (int)$created->get('user_id'));
        $this->assertSame(158, (int)$created->get('assistant_id'));
        $id = $created->get('id');
        $this->post($api ? "/api/applicationforms/edit/{$id}.json" : "/applicationforms/edit/{$id}", [
            'assistant_id' => 167,
        ]);
        $this->assertSame(167, (int)$forms->get($id)->get('assistant_id'));
    }

    public function testLaMigrationDUneMatriceVidePermetLaCreationCompleteAvecUneAssistante(): void
    {
        $db = ConnectionManager::get('test');
        $matrix = ['role_id' => User::ROLE_DEMANDEUR, 'resource' => 'Applicationforms', 'target_type' => 'field'];
        $db->delete('field_authorizations', $matrix);
        $db->delete('permissions', [
            'resource' => 'applicationforms', 'action IN' => ['read_as_assistant', 'update_as_assistant'],
        ]);
        require_once CONFIG . 'Migrations/20261209100000_AddApplicationformAssistantPermissions.php';
        $migration = new AddApplicationformAssistantPermissions();
        $migration->setAdapter(new MysqlAdapter(['connection' => $db, 'database' => 'daetf2_test']));
        $migration->up();

        $draft = array_replace(self::DRAFT, [
            'jobtitle' => 'Technicienne de laboratoire', 'grossremuneration' => '2456.7800',
        ]);
        $this->post('/api/applicationforms/add.json', $draft);

        $this->assertResponseOk();
        $response = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($response['success']);
        $created = $this->getTableLocator()->get('Applicationforms')->get($response['id']);
        $this->assertSame(157, $created->get('user_id'));
        $this->assertSame($draft, $created->extract(array_keys($draft)));
        $this->assertFalse($this->getTableLocator()->get('FieldAuthorizations')->exists($matrix));
    }

    public function testLeTransfertParLAssistanteRevoqueSesDroitsEtConserveCeuxDeLaCreatrice(): void
    {
        $this->loginAs(158);
        $this->get('/applicationforms/view/1');
        $this->assertResponseOk();
        $this->post('/api/applicationforms/edit/1.json', ['assistant_id' => 167]);
        $this->assertResponseOk();
        $this->assertVisibleIds([]);
        $this->get('/applicationforms/view/1');
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->post('/api/applicationforms/edit/1.json', ['jobtitle' => 'Ancienne assistante']);
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->loginAs(157);
        $this->get('/applicationforms/edit/1');
        $this->assertResponseOk();
        $this->loginAs(167);
        $this->assertVisibleIds([1]);
        $this->post('/applicationforms/edit/1', ['jobtitle' => 'Transmission']);
        $this->assertRedirect(['controller' => 'Applicationforms', 'action' => 'index']);
        $this->assertSame('Transmission', $this->getTableLocator()->get('Applicationforms')->get(1)->get('jobtitle'));
    }

    public function testUnTransfertInvalideLaisseLeSelecteurAccessibleALAssistanteDesignee(): void
    {
        $this->loginAs(158);
        $this->post('/applicationforms/edit/1', ['assistant_id' => 167, 'jobtitle' => '']);
        $this->assertResponseOk();
        $this->assertSame(158, $this->getTableLocator()->get('Applicationforms')->get(1)->assistant_id);
        $this->assertResponseContains('name="assistant_id"');
        $this->assertResponseContains('data-can-edit="true"');
    }

    public function testUneDemandeuseDuMemeServiceNeVoitQueSesDaeDesignees(): void
    {
        $this->loginAs(167);
        $this->assertVisibleIds([]);
        $this->get('/applicationforms/view/1');
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->loginAs(158);
        $this->assertVisibleIds([1]);
    }

    public function testUneEditriceSansDroitDeCreationPeutRechargerLesOptionsDeSonBrouillon(): void
    {
        ConnectionManager::get('test')->delete('role_permissions', ['role_id' => 2, 'permission_id' => 4]);
        $this->get('/applicationforms/edit/1');
        $this->assertResponseOk();
        $this->assertResponseContains('assistants-for-department.json?applicationform_id=1');
        $this->get('/api/applicationforms/assistants-for-department.json?applicationform_id=1&department_id=2');
        $this->assertResponseOk();
        $this->assertResponseContains('Aurore Test');
        $this->loginAs(167);
        $this->get('/api/applicationforms/assistants-for-department.json?applicationform_id=1&department_id=2');
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    /** @return array<string, array{bool}> */
    public static function pertesEligibilite(): array
    {
        return ['compte désactivé' => [true], 'rattachement retiré' => [false]];
    }

    #[DataProvider('pertesEligibilite')]
    public function testLaPerteDEligibiliteRevoqueLaFicheLaListeEtLEdition(bool $deactivate): void
    {
        $this->loginAs(158);
        $this->assertVisibleIds([1]);
        $db = ConnectionManager::get('test');
        if ($deactivate) {
            $db->update('users', ['deleted' => '2026-12-01'], ['id' => 158]);
        } else {
            $db->delete('user_departments', ['user_id' => 158, 'department_id' => 2]);
        }
        $this->assertVisibleIds([]);
        $this->get('/applicationforms/view/1');
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->post('/api/applicationforms/edit/1.json', ['jobtitle' => 'Ancienne affectation']);
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->loginAs(157);
        $this->get('/api/applicationforms/assistants-for-department.json?department_id=2');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Assistante B');
    }

    /** @return array<string, array{string}> */
    public static function etatsDuCycle(): array
    {
        return ['en cours' => ['en_attente'], 'terminé' => ['acceptee']];
    }

    #[DataProvider('etatsDuCycle')]
    public function testUnCycleConserveLaLectureEtVerrouilleLeTransfertEtLEdition(string $state): void
    {
        ConnectionManager::get('test')->insert('validation_workflow_runs', [
            'applicationform_id' => 1, 'started_by_user_id' => 157,
            'started_at' => '2026-12-08 10:00:00', 'state' => $state,
            'created' => '2026-12-08 10:00:00', 'modified' => '2026-12-08 10:00:00',
        ]);
        $this->loginAs(158);
        $this->get('/applicationforms/view/1');
        $this->assertResponseOk();
        $this->post('/api/applicationforms/edit/1.json', ['jobtitle' => 'Modification en cycle']);
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->session(['Auth' => new User(['id' => 1, 'role_id' => 1, 'issuperuser' => true])]);
        $this->post('/api/applicationforms/edit/1.json', ['assistant_id' => 167]);
        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"assistant_id"');
    }

    public function testLeDroitDeLectureSeulNePermetPasDeModifierLeBrouillon(): void
    {
        $permissions = $this->getTableLocator()->get('Permissions');
        $update = $permissions->find()->where(['code' => 'applicationforms.update_as_assistant'])->first();
        $this->assertNotNull($update, 'La capacité de modification doit être administrable.');
        ConnectionManager::get('test')->delete('role_permissions', ['role_id' => 2, 'permission_id' => $update->get('id')]);
        $this->loginAs(158);
        $this->get('/applicationforms/view/1');
        $this->assertResponseOk();
        $this->post('/api/applicationforms/edit/1.json', ['jobtitle' => 'Lecture seule']);
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    #[DataProvider('interfaces')]
    public function testLeServiceSoumisEstControleMemeSansAssistante(bool $api): void
    {
        $this->loginAs(158);
        $data = array_replace(self::DRAFT, ['department_id' => 1, 'assistant_id' => null]);
        $this->post($api ? '/api/applicationforms/add.json' : '/applicationforms/add', $data);
        $this->assertFalse($this->getTableLocator()->get('Applicationforms')->exists(['jobtitle' => $data['jobtitle']]));
        if ($api) {
            $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertResponseContains('"field":"department_id"');
        } else {
            $this->assertResponseOk();
        }
    }

    #[DataProvider('interfaces')]
    public function testUnServiceDesactiveEstRefuseMemeAuSuperadministrateur(bool $api): void
    {
        ConnectionManager::get('test')->update('departments', ['deleted' => '2026-12-08'], ['id' => 2]);
        $forms = $this->getTableLocator()->get('Applicationforms');
        $data = array_replace(self::DRAFT, ['assistant_id' => null]);
        foreach ([false, true] as $superuser) {
            if ($superuser) {
                $this->session(['Auth' => new User(['id' => 1, 'role_id' => 1, 'issuperuser' => true])]);
            }
            $this->get('/api/applicationforms/assistants-for-department.json?department_id=2');
            $this->assertResponseCode(HttpStatusCode::HTTP_NOT_FOUND);
            $this->post($api ? '/api/applicationforms/add.json' : '/applicationforms/add', $data);
            $this->assertFalse($forms->exists(['jobtitle' => $data['jobtitle']]));
            $this->assertResponseCode($api ? HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY : HttpStatusCode::HTTP_OK);
            $this->post($api ? '/api/applicationforms/edit/1.json' : '/applicationforms/edit/1', [
                'department_id' => 2, 'jobtitle' => 'Modification avec un service désactivé',
            ]);
            $this->assertResponseCode($api ? HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY : HttpStatusCode::HTTP_OK);
            $this->assertNotSame('Modification avec un service désactivé', $forms->get(1)->get('jobtitle'));
        }
    }

    public function testLAssociationExplicitePermetALAssistanteBDeSaisirPourLeServiceA(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'role_id' => 1, 'issuperuser' => true])]);
        $this->post('/api/users/assign-bulk-departments.json', ['user_id' => 158, 'department_ids' => [1]]);
        $this->assertResponseOk();
        $this->loginAs(158);
        $data = array_replace(self::DRAFT, ['department_id' => 1, 'assistant_id' => 157]);
        $this->post('/api/applicationforms/add.json', $data);
        $this->assertResponseOk();
        $this->assertTrue($this->getTableLocator()->get('Applicationforms')->exists([
            'user_id' => 158, 'department_id' => 1, 'assistant_id' => 157,
        ]));
    }

    private function loginAs(int $id): void
    {
        $this->session(['Auth' => new User(['id' => $id, 'role_id' => User::ROLE_DEMANDEUR, 'issuperuser' => false])]);
    }

    /** @param list<int> $expected */
    private function assertVisibleIds(array $expected): void
    {
        $this->get('/api/applicationforms.json');
        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($expected, array_column($body['data'], 'id'));
    }
}
