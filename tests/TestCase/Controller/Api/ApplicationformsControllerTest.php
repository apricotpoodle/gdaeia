<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api;

use App\Http\HttpStatusCode;
use App\Model\Entity\Period;
use App\Model\Entity\User;
use App\Service\ApplicationformArchivalService;
use App\Service\Workflow\ApplicationformValidationWorkflow;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\Mailer\Mailer;
use Cake\Mailer\TransportFactory;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * @link \App\Controller\Api\ApplicationformsController
 */
class ApplicationformsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $previousMailerConfig = null;

    private bool $capturePrepared = false;

    private const WORKFLOW_TEST_ID = 900_001;

    protected array $fixtures = [
        'app.FieldDefinitions',
        'app.Applicationforms',
        'app.CgrStrategies',
        'app.Departments',
        'app.CgrCodes',
        'app.DepartmentCgrCodes',
        'app.Users',
        'app.Contracttypes',
        'app.Hiringreasons',
        'app.Budgetfeatures',
        'app.Professionalcategories',
        'app.Worktimes',
        'app.Periods',
        'app.Yesnos',
        'app.UserDepartments',
        'app.DepartmentManagers',
        'app.Permissions',
        'app.PermissionScopes',
        'app.Role1Permissions',
        'app.Roles',
        'app.Validationsequences',
        'app.Validationstatuses',
        'app.ValidationWorkflowRuns',
        'app.Applicationvalidationsteps',
        'app.Validations',
        'app.NotificationDeliveries',
        'app.Comments',
        'app.WorkflowSettings',
        'app.ValidationCommentTemplates',
    ];

    public function testLApiDesDemandesSignaleUnePerteDeSessionEnJson(): void
    {
        $this->get('/api/applicationforms.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNAUTHORIZED);
        $this->assertHeaderContains('Content-Type', 'application/json');
        $this->assertResponseContains('Votre session a expiré. Veuillez vous reconnecter.');
    }

    public function testLApiDesDemandesRetourneDuJsonPourUnOperateurConnecte(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Type', 'application/json');
    }

    public function testLEndpointConfigurationCgrRetourneLaConfigurationDuDepartementVisible(): void
    {
        $this->seedAssistantOptions();
        $this->seedUniqueCgrCode();
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_DEMANDEUR,
        ])]);

        $this->get('/api/applicationforms/getCgrConfig/2.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([
            'strategy' => 'UNIQUE',
            'schema' => ['ANALYTIQUE'],
            'options' => [
                'ANALYTIQUE' => [[
                    'code' => 'AAN02',
                    'label' => 'AAN02 - Développement Éditorial',
                ]],
            ],
        ], $body);
    }

    public function testLEndpointConfigurationCgrRefuseUnIdentifiantInvalide(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_ADMIN,
        ])]);

        $this->get('/api/applicationforms/getCgrConfig/invalide.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testLEndpointConfigurationCgrRefuseUnDepartementHorsPerimetre(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_ADMIN,
        ])]);

        $this->get('/api/applicationforms/getCgrConfig/3.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_NOT_FOUND);
    }

    public function testLEndpointConfigurationCgrExigeLeDroitDeCreerUneDae(): void
    {
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_1_VALIDEUR_POLE,
        ])]);

        $this->get('/api/applicationforms/getCgrConfig/2.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    public function testLEndpointAssistantesFiltreLesOptionsParDepartement(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_ADMIN,
        ])]);

        $this->get('/api/applicationforms/assistants-for-department.json?department_id=2');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([
            'success' => true,
            'data' => [['id' => 3, 'display_name' => 'Assistante 3']],
        ], $body);
    }

    public function testLEndpointAssistantesRefuseUnDepartementHorsPerimetre(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_DEMANDEUR])]);

        $this->get('/api/applicationforms/assistants-for-department.json?department_id=3');

        $this->assertResponseCode(HttpStatusCode::HTTP_NOT_FOUND);
    }

    public function testLEndpointAssistantesRefuseUnIdentifiantInvalideAvec422(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/assistants-for-department.json?department_id=invalide');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testLEndpointAssistantesExigeLeDroitDeCreerUneDae(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_1_VALIDEUR_POLE,
        ])]);

        $this->get('/api/applicationforms/assistants-for-department.json?department_id=2');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    public function testLaCreationApiRefuseUneAssistanteHorsDepartement(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/add.json', [
            'department_id' => 2,
            'assistant_id' => 4,
            'jobtitle' => 'Poste avec assistante hors département',
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"assistant_id"');
    }

    public function testLaCreationApiRefuseLaPeriodeHorairePourUneNouvelleDae(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('departments', ['deleted' => null], ['id' => 1]);
        $connection->update('periods', [
            'code' => Period::CODE_EUR_PER_HOUR,
            'deleted' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/add.json', [
            'department_id' => 1,
            'contracttype_id' => 1,
            'hiringreason_id' => 1,
            'jobtitle' => 'Nouvelle demande',
            'professionalcategory_id' => 1,
            'worktime_id' => 1,
            'grossremuneration' => '25.00',
            'period_id' => 1,
            'begin_at' => '2026-11-09',
            'end_at' => '2026-11-10',
            'working_days' => 2,
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"period_id"');
    }

    public function testLeSchemaApiNeProposePasLaPeriodeHoraire(): void
    {
        ConnectionManager::get('test')->update('periods', [
            'code' => Period::CODE_EUR_PER_HOUR,
            'deleted' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/get-form-schema.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey(1, $body['periods']);
    }

    public function testLEditionApiPreserveUneAncienneRemunerationHoraireSansLaModifier(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('periods', [
            'code' => Period::CODE_EUR_PER_HOUR,
            'deleted' => null,
        ], ['id' => 1]);
        $connection->update('applicationforms', [
            'period_id' => 1,
            'grossremuneration' => '25.0000',
            'salary_base' => '25.0000',
            'deleted' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', ['jobtitle' => 'Poste modifié']);

        $this->assertResponseOk();
        $saved = $connection->execute('SELECT period_id, grossremuneration, salary_base FROM applicationforms WHERE id = 1')
            ->fetch('assoc');
        $this->assertSame(1, (int)$saved['period_id']);
        $this->assertSame('25.0000', $saved['grossremuneration']);
        $this->assertSame('25.0000', $saved['salary_base']);
    }

    public function testLEditionApiRefuseLaModificationDuMontantHistoriqueEnPeriodeHoraire(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('periods', [
            'code' => Period::CODE_EUR_PER_HOUR,
            'deleted' => null,
        ], ['id' => 1]);
        $connection->update('applicationforms', [
            'period_id' => 1,
            'grossremuneration' => '25.0000',
            'salary_base' => '25.0000',
            'deleted' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', ['grossremuneration' => '30.0000']);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"grossremuneration"');
    }

    public function testLaCreationAvecZeroEnvoieUnCourrielAuxDestinatairesDuService(): void
    {
        $this->prepareCapturedEmails();
        $connection = ConnectionManager::get('test');
        $connection->update('departments', ['deleted' => null], ['id' => 1]);
        $connection->update('users', ['email' => 'auteur@example.test', 'deleted' => null], ['id' => 1]);
        $connection->update('users', ['email' => 'responsable@example.test', 'deleted' => null], ['id' => 2]);
        $connection->insert('department_managers', ['department_id' => 1, 'user_id' => 2]);
        $connection->insert('user_departments', [
            'id' => 2,
            'user_id' => 2,
            'department_id' => 1,
            'created' => '2026-11-25 10:00:00',
            'modified' => '2026-11-25 10:00:00',
        ]);
        $connection->insert('users', [
            'id' => 3,
            'username' => 'admin-notification',
            'email' => 'admin@example.test',
            'password' => 'test',
            'firstname' => 'Admin',
            'lastname' => 'Notification',
            'issuperuser' => 0,
            'role_id' => User::ROLE_ADMIN,
            'deleted' => null,
            'created' => '2026-11-25 10:00:00',
            'modified' => '2026-11-25 10:00:00',
        ]);
        $connection->insert('user_departments', [
            'id' => 3,
            'user_id' => 3,
            'department_id' => 1,
            'created' => '2026-11-25 10:00:00',
            'modified' => '2026-11-25 10:00:00',
        ]);
        $connection->insert('users', [
            'id' => 4,
            'username' => 'ancien-responsable',
            'email' => 'ancien-responsable@example.test',
            'password' => 'test',
            'firstname' => 'Ancien',
            'lastname' => 'Responsable',
            'issuperuser' => 0,
            'role_id' => User::ROLE_ADMIN,
            'deleted' => null,
            'created' => '2026-11-25 10:00:00',
            'modified' => '2026-11-25 10:00:00',
        ]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/add.json', [
            'department_id' => 1,
            'contracttype_id' => 1,
            'hiringreason_id' => 1,
            'jobtitle' => 'Demande de week-end',
            'professionalcategory_id' => 1,
            'worktime_id' => 1,
            'grossremuneration' => '25.00',
            'period_id' => 1,
            'begin_at' => '2026-11-07',
            'end_at' => '2026-11-08',
            'working_days' => 0,
            'manager_id' => 4,
        ]);

        $this->assertResponseOk();
        $createdApplicationform = $connection->execute(
            'SELECT manager_id FROM applicationforms ORDER BY id DESC LIMIT 1',
        )->fetch('assoc');
        $this->assertIsArray($createdApplicationform);
        $this->assertNull($createdApplicationform['manager_id']);
        $this->assertEqualsCanonicalizing([
            'auteur@example.test',
            'responsable@example.test',
            'admin@example.test',
        ], ApplicationformNotificationCaptureTransport::$recipients);
    }

    public function testUneCreationRejeteeAvecZeroNEnvoiePasDeCourriel(): void
    {
        $this->prepareCapturedEmails();
        ConnectionManager::get('test')->update('departments', ['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/add.json', [
            'department_id' => 1,
            'contracttype_id' => 1,
            'hiringreason_id' => 1,
            'jobtitle' => 'Demande invalide',
            'professionalcategory_id' => 1,
            'worktime_id' => 1,
            'grossremuneration' => '25.00',
            'period_id' => 1,
            'begin_at' => '2026-11-09',
            'end_at' => '2026-11-13',
            'working_days' => 0,
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSame([], ApplicationformNotificationCaptureTransport::$recipients);
    }

    private function prepareCapturedEmails(): void
    {
        $this->capturePrepared = true;
        $config = Mailer::getConfig('default');
        $this->previousMailerConfig = is_array($config) ? $config : null;
        Mailer::drop('default');
        TransportFactory::setConfig('applicationform-capture', [
            'className' => ApplicationformNotificationCaptureTransport::class,
        ]);
        Mailer::setConfig('default', [
            'transport' => 'applicationform-capture',
            'from' => 'notifications@example.test',
        ]);
        ApplicationformNotificationCaptureTransport::$recipients = [];
    }

    protected function tearDown(): void
    {
        if ($this->capturePrepared) {
            Mailer::drop('default');
            if ($this->previousMailerConfig !== null) {
                Mailer::setConfig('default', $this->previousMailerConfig);
            }
            TransportFactory::drop('applicationform-capture');
        }
        parent::tearDown();
    }

    public function testLEndpointResponsablesRetourneLesAssociationsDirectesDuDepartementVisible(): void
    {
        $this->seedAssistantOptions();
        $this->seedDepartmentManager(1, 2);
        $this->seedDepartmentManager(2, 3);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/managers-for-department.json?department_id=2');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['success' => true, 'data' => ['Assistante 3']], $body);
    }

    public function testLEndpointResponsablesRetourneUneListeVideSansAssociation(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/managers-for-department.json?department_id=2');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['success' => true, 'data' => []], $body);
    }

    public function testLEndpointResponsablesRefuseUnDepartementHorsPerimetre(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_DEMANDEUR])]);

        $this->get('/api/applicationforms/managers-for-department.json?department_id=3');

        $this->assertResponseCode(HttpStatusCode::HTTP_NOT_FOUND);
    }

    public function testLEndpointResponsablesRetourne404PourUnDepartementAbsent(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/managers-for-department.json?department_id=999');

        $this->assertResponseCode(HttpStatusCode::HTTP_NOT_FOUND);
    }

    public function testLEndpointResponsablesRetourne422PourUnIdentifiantInvalide(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/managers-for-department.json?department_id=invalide');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testLEndpointResponsablesExigeLeDroitDeCreerUneDae(): void
    {
        $this->seedAssistantOptions();
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_1_VALIDEUR_POLE,
        ])]);

        $this->get('/api/applicationforms/managers-for-department.json?department_id=2');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    public function testLEditionApiRefuseUneAssistanteNonDemandeuse(): void
    {
        ConnectionManager::get('test')->update('departments', ['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', ['assistant_id' => 2]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"assistant_id"');
    }

    public function testLEditionApiRefuseUneAssistanteDunDepartementHorsPerimetre(): void
    {
        $this->seedAssistantOptions();
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', [
            'deleted' => null,
            'user_id' => 2,
            'department_id' => 2,
        ], ['id' => 1]);
        $this->session(['Auth' => new User([
            'id' => 2,
            'issuperuser' => false,
            'role_id' => User::ROLE_ADMIN,
        ])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', [
            'department_id' => 3,
            'assistant_id' => 4,
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"department_id"');
        $applicationform = TableRegistry::getTableLocator()->get('Applicationforms')->get(1);
        $this->assertSame(2, (int)$applicationform->get('department_id'));
    }

    public function testLApiDesDemandesExposeLesReferentielsNecessairesAuxColonnes(): void
    {
        ConnectionManager::get('test')->update('applicationforms', ['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $row = $body['data'][0] ?? [];

        $this->assertArrayHasKey('budgetfeature', $row);
        $this->assertArrayHasKey('period', $row);
        $this->assertArrayHasKey('final_argument', $row);
        $this->assertArrayHasKey('working_days', $row);
        $this->assertArrayHasKey('begin_at', $row);
        $this->assertArrayHasKey('end_at', $row);
    }

    public function testLApiInclutUneDemandeSansCaracteristiqueBudgetaire(): void
    {
        ConnectionManager::get('test')->update('applicationforms', [
            'budgetfeature_id' => null,
            'deleted' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertContains(1, array_column($body['data'], 'id'));
    }

    public function testLApiCalculeLeSalaireDeBaseManquantPourLaGrille(): void
    {
        ConnectionManager::get('test')->update('periods', ['code' => Period::CODE_EUR_PER_MONTH], ['id' => 1]);
        ConnectionManager::get('test')->update('applicationforms', [
            'deleted' => null,
            'grossremuneration' => '2450.75',
            'period_id' => 1,
            'salary_base' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2450.7500', $body['data'][0]['salary_base']);
    }

    public function testLApiEstimeLesJoursJournaliersManquantsPourLaGrille(): void
    {
        ConnectionManager::get('test')->update('periods', ['code' => Period::CODE_EUR_PER_DAY], ['id' => 1]);
        ConnectionManager::get('test')->update('applicationforms', [
            'deleted' => null,
            'grossremuneration' => '100.00',
            'period_id' => 1,
            'working_days' => null,
            'begin_at' => '2026-10-01',
            'end_at' => '2026-10-10',
            'salary_base' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('700.0000', $body['data'][0]['salary_base']);
    }

    public function testLApiRecalculeLaRemunerationJournaliereVide(): void
    {
        ConnectionManager::get('test')->update('periods', ['code' => Period::CODE_EUR_PER_DAY], ['id' => 1]);
        ConnectionManager::get('test')->update('applicationforms', [
            'deleted' => null,
            'grossremuneration' => '2.00',
            'period_id' => 1,
            'working_days' => 2,
            'salary_base' => null,
        ], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('4.0000', $body['data'][0]['salary_base']);
    }

    public function testLApiFiltreEtTrieLesDemandesSurLeStatutDeValidation(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['deleted' => null], ['id' => 1]);
        foreach ([2, 3, 4, 5] as $id) {
            $connection->insert('applicationforms', [
                'id' => $id,
                'department_id' => 1,
                'user_id' => 1,
                'cgr' => 'CGR ' . $id,
                'contracttype_id' => 1,
                'hiringreason_id' => 1,
                'reasonforreplacement' => 'Remplacement',
                'budgetfeature_id' => 1,
                'jobtitle' => 'Poste ' . $id,
                'professionalcategory_id' => 1,
                'worktime_id' => 1,
                'workingtimedistribution' => 'Temps plein',
                'grossremuneration' => 1.5,
                'period_id' => 1,
                'qualification' => 'Qualification',
                'begin_at' => '2026-07-03',
                'end_at' => '2026-07-03',
                'applicantname' => 'Demandeur ' . $id,
                'yesno_id' => 1,
                'deleted' => null,
                'created' => '2026-07-03 09:00:0' . $id,
                'modified' => '2026-07-03 09:00:0' . $id,
            ]);
        }
        $states = [2 => 'en_attente', 3 => 'acceptee', 4 => 'refusee', 5 => 'annulee'];
        foreach ($states as $applicationformId => $state) {
            $connection->insert('validation_workflow_runs', [
                'id' => 910_000 + $applicationformId,
                'applicationform_id' => $applicationformId,
                'started_by_user_id' => 1,
                'state' => $state,
                'started_at' => '2026-10-01 09:00:00',
                'finished_at' => $state === 'en_attente' ? null : '2026-10-02 09:00:00',
                'created' => '2026-10-01 09:00:00',
                'modified' => '2026-10-02 09:00:00',
            ]);
        }
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $expectedIdsByFilter = [
            '' => [1, 2, 3, 4, 5],
            '1' => [1],
            '2' => [2],
            '4' => [3],
            '5' => [4],
            '6' => [5],
        ];
        foreach ($expectedIdsByFilter as $value => $expectedIds) {
            $query = http_build_query([
                'filters' => [[
                    'field' => 'validation_status',
                    'type' => '=',
                    'value' => $value,
                ]],
            ]);
            $this->get('/api/applicationforms.json?' . $query);

            $this->assertResponseOk();
            $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame($expectedIds, array_column($body['data'], 'id'), 'Filtre ' . ($value ?: 'Toutes'));
        }

        $query = http_build_query([
            'sorters' => [[
                'field' => 'validation_status',
                'dir' => 'desc',
            ]],
        ]);
        $this->get('/api/applicationforms.json?' . $query);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([4, 3, 2, 1, 5], array_column($body['data'], 'id'));

        $query = http_build_query([
            'sorters' => [[
                'field' => 'validation_status',
                'dir' => 'asc',
            ]],
        ]);
        $this->get('/api/applicationforms.json?' . $query);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([1, 5, 2, 3, 4], array_column($body['data'], 'id'));
    }

    public function testLeCompteurEtLeFiltreNeRetiennentQueLesDemandesVotablesParLIdentite(): void
    {
        $this->configureVisibilityWorkflow();
        $connection = ConnectionManager::get('test');
        $connection->update('applicationvalidationsteps', ['sequence_number' => 1], [
            'id' => self::WORKFLOW_TEST_ID + 1,
        ]);
        $this->copyApplicationform(2, 1);
        $this->insertPendingWorkflow(900_010, 2, 900_010, 3, 2, 1);
        $this->copyApplicationform(3, 2);
        $this->insertPendingWorkflow(900_011, 3, 900_011, 2, 1, 1);
        $this->copyApplicationform(4, 1);
        $this->insertPendingWorkflow(900_012, 4, 900_012, 2, 1, 1, 'acceptee');
        $this->session(['Auth' => new User(['id' => 2, 'role_id' => 2, 'issuperuser' => false])]);

        $this->get('/api/applicationforms.json?pending_validation=1&user_id=1');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([1], array_map('intval', array_column($body['data'], 'id')));

        $this->get('/api/applicationforms/pending-validation-count.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $body['count']);

        $applicationform = TableRegistry::getTableLocator()->get('Applicationforms')->get(1);
        $actor = TableRegistry::getTableLocator()->get('Users')->get(2);
        (new ApplicationformValidationWorkflow())->vote(
            $applicationform,
            $actor,
            self::WORKFLOW_TEST_ID,
            true,
            '',
            false,
        );

        $this->get('/api/applicationforms/pending-validation-count.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(0, $body['count']);
    }

    public function testLeCompteurInclutLesEtapesAccessiblesParSuppleance(): void
    {
        $this->configureVisibilityWorkflow();
        ConnectionManager::get('test')->update('applicationvalidationsteps', ['state' => 'a_venir'], [
            'applicationform_id' => 1,
        ]);
        $this->session(['Auth' => new User(['id' => 1, 'role_id' => 1, 'issuperuser' => false])]);

        $this->get('/api/applicationforms/pending-validation-count.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $body['count']);
    }

    public function testLaPermissionDeSuppleanceSansPermissionDeVoteNeCompteAucuneDemande(): void
    {
        $this->configureVisibilityWorkflow();
        ConnectionManager::get('test')->update('applicationvalidationsteps', ['state' => 'a_venir'], [
            'applicationform_id' => 1,
        ]);

        $this->withoutWorkflowPermission('applicationforms.vote', function (): void {
            $this->session(['Auth' => new User(['id' => 1, 'role_id' => 1, 'issuperuser' => false])]);

            $this->get('/api/applicationforms/pending-validation-count.json');

            $this->assertResponseOk();
            $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(0, $body['count']);
        });
    }

    public function testUnValidateurSansEtapeVotableObtientUnCompteurNul(): void
    {
        $this->configureVisibilityWorkflow();
        $this->grantPermissionForRole(3, 'applicationforms', 'read', 'assigned');
        $this->grantPermissionForRole(3, 'applicationforms', 'vote', 'unscoped');
        ConnectionManager::get('test')->update('applicationvalidationsteps', ['role_id' => 1], [
            'id' => self::WORKFLOW_TEST_ID + 1,
        ]);
        $this->session(['Auth' => new User(['id' => 3, 'role_id' => 3, 'issuperuser' => false])]);

        $this->get('/api/applicationforms/pending-validation-count.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(0, $body['count']);

        $this->get('/api/applicationforms.json?pending_validation=1');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $body['data']);
    }

    private function copyApplicationform(int $id, int $departmentId): void
    {
        $connection = ConnectionManager::get('test');
        $applicationform = $connection->execute('SELECT * FROM applicationforms WHERE id = 1')->fetch('assoc');
        $this->assertIsArray($applicationform);
        $applicationform['id'] = $id;
        $applicationform['department_id'] = $departmentId;
        $connection->insert('applicationforms', $applicationform);
    }

    private function insertPendingWorkflow(
        int $runId,
        int $applicationformId,
        int $stepId,
        int $roleId,
        int $sequenceId,
        int $sequenceNumber,
        string $runState = 'en_attente',
    ): void {
        $connection = ConnectionManager::get('test');
        $now = '2026-09-18 10:00:00';
        $connection->insert('validation_workflow_runs', [
            'id' => $runId,
            'applicationform_id' => $applicationformId,
            'started_by_user_id' => 1,
            'state' => $runState,
            'started_at' => $now,
            'finished_at' => $runState === 'en_attente' ? null : $now,
            'created' => $now,
            'modified' => $now,
        ]);
        $connection->insert('applicationvalidationsteps', [
            'id' => $stepId,
            'applicationform_id' => $applicationformId,
            'validation_workflow_run_id' => $runId,
            'validationsequence_id' => $sequenceId,
            'role_id' => $roleId,
            'sequence_number' => $sequenceNumber,
            'state' => 'en_attente',
            'reminder_count' => 0,
        ]);
    }

    public function testLeStatutEtLeDroitDeLancementSuiventLeCycleCourant(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['deleted' => null], ['id' => 1]);
        $applicationform = $connection->execute(
            'SELECT * FROM applicationforms WHERE id = 1',
        )->fetch('assoc');
        $this->assertIsArray($applicationform);

        foreach ([10 => 'annulee', 26 => 'en_attente', 27 => 'acceptee', 32 => 'refusee'] as $id => $state) {
            $applicationform['id'] = $id;
            $connection->insert('applicationforms', $applicationform);
            $connection->insert('validation_workflow_runs', [
                'id' => 930_000 + $id,
                'applicationform_id' => $id,
                'started_by_user_id' => 1,
                'state' => $state,
                'started_at' => '2026-10-01 09:00:00',
                'finished_at' => $state === 'en_attente' ? null : '2026-10-02 09:00:00',
                'created' => '2026-10-01 09:00:00',
                'modified' => '2026-10-02 09:00:00',
            ]);
        }

        $applicationform['id'] = 23;
        $connection->insert('applicationforms', $applicationform);
        $connection->insert('validationstatuses', [
            'id' => 5,
            'code' => 'refusee-test',
            'name' => 'Refusée test',
            'deleted' => null,
            'created' => '2026-10-01 09:00:00',
            'modified' => '2026-10-01 09:00:00',
        ]);
        $legacyStep = $connection->execute(
            'SELECT * FROM applicationvalidationsteps WHERE id = 1',
        )->fetch('assoc');
        $this->assertIsArray($legacyStep);
        $legacyStep['id'] = 930_023;
        $legacyStep['applicationform_id'] = 23;
        $legacyStep['validation_workflow_run_id'] = null;
        $legacyStep['sequence_number'] = null;
        $legacyStep['state'] = null;
        $legacyStep['deleted'] = null;
        $connection->insert('applicationvalidationsteps', $legacyStep);

        $legacyVote = $connection->execute(
            'SELECT * FROM validations WHERE id = 1',
        )->fetch('assoc');
        $this->assertIsArray($legacyVote);
        $legacyVote['id'] = 930_023;
        $legacyVote['applicationform_id'] = 23;
        $legacyVote['applicationvalidationstep_id'] = 930_023;
        $legacyVote['validationstatus_id'] = 5;
        $legacyVote['deleted'] = null;
        $connection->insert('validations', $legacyVote);

        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $rows = array_column($body['data'], null, 'id');
        $expectedStatuses = [10 => 6, 23 => 1, 26 => 2, 27 => 4, 32 => 5];
        foreach ($expectedStatuses as $id => $status) {
            $this->assertArrayHasKey($id, $rows);
            $this->assertSame($status, (int)$rows[$id]['validation_status']);
            $this->assertSame(
                $id === 23,
                $rows[$id]['grid_rights']['actions']['launchValidation'],
            );
        }
    }

    public function testLApiRefuseUnePlageDeDatesInverseeAvecUneErreurJson(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $query = http_build_query([
            'filters' => [[
                'field' => 'begin_at',
                'type' => '=',
                'value' => ['start' => '2024-10-01', 'end' => '2023-01-01'],
            ]],
        ]);

        $this->get('/api/applicationforms.json?' . $query);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertHeaderContains('Content-Type', 'application/json');
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([
            'success' => false,
            'message' => 'La date de début doit être antérieure ou égale à la date de fin.',
            'details' => [],
            'errors' => ['La date de début doit être antérieure ou égale à la date de fin.'],
        ], $body);
    }

    public function testUnOperateurSansDepartementNeVoitAucuneDemande(): void
    {
        $this->grantPermissionForRole(User::ROLE_DEMANDEUR, 'applicationforms', 'read', 'self');
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/"data"\\s*:\\s*\\[\\]/');
    }

    public function testLeLienDeCreationEstRenduParLaCommandeDeDomaine(): void
    {
        $this->grantPermissionForRole(User::ROLE_DEMANDEUR, 'applicationforms', 'read', 'self');
        $this->grantPermissionForRole(User::ROLE_DEMANDEUR, 'applicationforms', 'create', 'self');
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);

        $this->get('/');

        $this->assertResponseOk();
        $this->assertResponseContains('Nouvelle demande');
    }

    public function testLeFormulaireWebAfficheLeChampInvalideDeLaDemande(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/applicationforms/edit/1', ['jobtitle' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Champ « Intitulé du poste » :');
    }

    public function testLApiPresenteLesErreursDeValidationDeLaDemande(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', ['jobtitle' => '']);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('Champ « Intitulé du poste » :');
        $this->assertResponseContains('"field":"jobtitle","label":"Intitulé du poste","reason":');
    }

    public function testLEditionIgnoreLeChampHistoriqueManagerId(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['manager_id' => 2], ['id' => 1]);

        $this->post('/api/applicationforms/edit/1.json', [
            'assistant_id' => '0',
            'manager_id' => '0',
            'jobtitle' => 'Poste conservé',
        ]);

        $this->assertResponseOk();
        $this->assertSame(2, (int)$connection->execute(
            'SELECT manager_id FROM applicationforms WHERE id = 1',
        )->fetchColumn(0));
    }

    public function testLaCreationApiRetourneLesErreursExploitablesParLeFormulaire(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/add.json', ['jobtitle' => '']);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('"message":"Champ «');
        $this->assertResponseContains('"field":"jobtitle","label":"Intitulé du poste","reason":');
    }

    public function testLApiCalculeLeSalaireDeBaseAvecUneVirgule(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/calculate-salary.json', [
            'period_code' => Period::CODE_EUR_PER_DAY,
            'grossremuneration' => '125,50',
            'working_days' => 4,
        ]);

        $this->assertResponseOk();
        $this->assertSame([
            'success' => true,
            'message' => 'Salaire de base calculé.',
            'salary_base' => '502.0000',
        ], json_decode((string)$this->_response->getBody(), true));
    }

    public function testLApiLaisseLeSalaireJournalierVideSansNombreDeJours(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/calculate-salary.json', [
            'period_code' => Period::CODE_EUR_PER_DAY,
            'grossremuneration' => '125,50',
        ]);

        $this->assertResponseOk();
        $this->assertSame([
            'success' => true,
            'message' => 'Salaire de base calculé.',
            'salary_base' => null,
        ], json_decode((string)$this->_response->getBody(), true));
    }

    public function testLEditionApiRefuseUnNombreDeJoursSuperieurALaPeriode(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', [
            'begin_at' => '2026-10-05',
            'end_at' => '2026-10-07',
            'working_days' => 4,
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('Le nombre de jours travaillés ne peut pas dépasser la durée de la période.');
    }

    public function testLEditionApiAccepteUnNombreDeJoursDansLaPeriode(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/edit/1.json', [
            'begin_at' => '2026-10-05',
            'end_at' => '2026-10-07',
            'working_days' => 3,
        ]);

        $this->assertResponseOk();
    }

    public function testUnAdministrateurArchiveToutTypeDeDaeVisible(): void
    {
        ConnectionManager::get('test')->update('contracttypes', ['code' => 'cdi'], ['id' => 1]);
        ConnectionManager::get('test')->update('applicationforms', ['archived' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => false, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/archive.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $archived = ConnectionManager::get('test')->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertNotNull($archived);
    }

    public function testUnSuperuserRestaureUneDaeEtRetireSonHorodatage(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['archived' => '2026-01-01 10:00:00', 'deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/restore.json');

        $this->assertResponseOk();
        $payload = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('La demande a été restaurée.', $payload['message']);
        $archived = $connection->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertFalse($archived);
    }

    public function testLArchivageRefuseUneDaeDontLeCycleEstActif(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['archived' => null, 'deleted' => null], ['id' => 1]);
        $runs = TableRegistry::getTableLocator()->get('ValidationWorkflowRuns');
        $run = $runs->newEntity([
            'applicationform_id' => 1,
            'started_by_user_id' => 1,
            'state' => 'en_attente',
            'started_at' => new DateTime('2026-01-01 10:00:00'),
        ]);
        $runs->saveOrFail($run);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/archive.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $archived = $connection->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertFalse($archived);
    }

    public function testLeServiceReverifieLeCycleActifDansSaTransaction(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['archived' => null, 'deleted' => null], ['id' => 1]);
        $runs = TableRegistry::getTableLocator()->get('ValidationWorkflowRuns');
        $runs->saveOrFail($runs->newEntity([
            'applicationform_id' => 1,
            'started_by_user_id' => 1,
            'state' => 'en_attente',
            'started_at' => new DateTime('2026-01-01 10:00:00'),
        ]));

        try {
            (new ApplicationformArchivalService())->archive([1]);
            self::fail('Le service doit refuser un cycle actif même si la Policy est contournée.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Un cycle de validation actif empêche l’archivage.', $exception->getMessage());
        }

        $archived = $connection->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertFalse($archived);
    }

    public function testArchivageEtRestaurationGroupeesSontReversibles(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['archived' => null, 'deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/archive-bulk.json', ['ids' => [1]]);

        $this->assertResponseOk();
        $payload = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('La demande a été archivée.', $payload['message']);
        $archived = $connection->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertNotFalse($archived);

        $this->post('/api/applicationforms/restore-bulk.json', ['ids' => [1]]);

        $this->assertResponseOk();
        $payload = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('La demande a été restaurée.', $payload['message']);
        $archived = $connection->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertFalse($archived);
    }

    public function testLaListeExclutLesArchivesParDefautEtPeutLesInclureDansLaRecherche(): void
    {
        ConnectionManager::get('test')->update(
            'applicationforms',
            ['archived' => '2026-01-01 10:00:00', 'deleted' => null],
            ['id' => 1],
        );
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/api/applicationforms.json');

        $this->assertResponseOk();
        $defaultList = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $defaultList['data']);

        $this->get('/api/applicationforms.json?include_archived=1');

        $this->assertResponseOk();
        $allList = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([1], array_map('intval', array_column($allList['data'], 'id')));

        $this->get('/api/applicationforms.json?archived_only=1');

        $this->assertResponseOk();
        $archives = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([1], array_map('intval', array_column($archives['data'], 'id')));
    }

    public function testLaPageArchivesReutiliseLaLectureHabituelle(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/applicationforms/archives');

        $this->assertResponseOk();
        $this->assertResponseContains('Archives des demandes');
    }

    public function testArchivageGroupeRefuseUnIdentifiantHorsPerimetre(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['archived' => null, 'deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_DEMANDEUR])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/archive-bulk.json', ['ids' => [1]]);

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $archived = $connection->execute(
            'SELECT archived FROM applicationforms WHERE id = 1',
        )->fetchColumn(0);
        $this->assertFalse($archived);
    }

    /** Vérifie qu'une duplication crée une DAE brouillon sans réutiliser la source. */
    public function testLaDuplicationCreeUneNouvelleDaePourLeDemandeurCourant(): void
    {
        $this->activateDuplicationReferences();
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/duplicate.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $details = json_decode((string)$this->_response->getBody(), true)['details'];
        $this->assertNotSame(1, $details['id']);

        $connection = ConnectionManager::get('test');
        $copy = $connection->execute(
            'SELECT user_id, jobtitle, deleted, archived FROM applicationforms WHERE id = ' . (int)$details['id'],
        )->fetch('assoc');
        $source = $connection->execute('SELECT jobtitle FROM applicationforms WHERE id = 1')->fetch('assoc');
        $this->assertSame('1', (string)$copy['user_id']);
        $this->assertSame($source['jobtitle'], $copy['jobtitle']);
        $this->assertNull($copy['deleted']);
        $this->assertNull($copy['archived']);
    }

    /** Vérifie que l'API refuse la duplication d'une DAE hors périmètre. */
    public function testLaDuplicationEstRefuseeHorsDuPerimetreVisible(): void
    {
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/duplicate.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    public function testLaDuplicationRetourneLesChampsACorriger(): void
    {
        $this->activateDuplicationReferences();
        ConnectionManager::get('test')->update('applicationforms', ['jobtitle' => ''], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/duplicate.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('"field":"jobtitle"');
        $this->assertResponseContains('La duplication est bloqu\u00e9e');
    }

    private function activateDuplicationReferences(): void
    {
        $connection = ConnectionManager::get('test');
        foreach (['departments', 'contracttypes', 'professionalcategories', 'periods'] as $table) {
            $connection->update($table, ['deleted' => null], ['id' => 1]);
        }
    }

    /** Vérifie que le créateur peut lancer un cycle configuré. */
    public function testLeCreateurPeutLancerLeCycleDeValidation(): void
    {
        $this->configureStartableWorkflow();
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/start.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $this->assertResponseContains('"message":"Le cycle de validation est lanc');
        $this->assertSame(1, (int)ConnectionManager::get('test')->execute(
            "SELECT COUNT(*) FROM validation_workflow_runs WHERE applicationform_id = 1 AND state = 'en_attente'",
        )->fetchColumn(0));
    }

    /** Vérifie qu'un administrateur ayant accès au département peut lancer le cycle. */
    public function testUnAdministrateurVisiblePeutLancerLeCycleDeValidation(): void
    {
        $this->configureStartableWorkflow();
        $connection = ConnectionManager::get('test');
        $connection->update('users', ['role_id' => User::ROLE_ADMIN], ['id' => 2]);
        $connection->insert('user_departments', [
            'id' => 2,
            'user_id' => 2,
            'department_id' => 1,
            'created' => '2026-09-18 10:00:00',
            'modified' => '2026-09-18 10:00:00',
        ]);
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/start.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
    }

    /** Vérifie que l'API refuse le lancement à un opérateur hors de son périmètre. */
    public function testLeLancementEstRefuseAUnOperateurHorsDuPerimetreVisible(): void
    {
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/start.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    /** Vérifie le contrat JSON des préconditions qui empêchent le lancement. */
    public function testLeLancementRetourneLesErreursDePreconditionAuFormatApi(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/start.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertHeaderContains('Content-Type', 'application/json');
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('"errors":["Aucune s');
    }

    /** Vérifie que le validateur peut enregistrer son acceptation par l'API. */
    public function testUnValidateurPeutAccepterLEtapeQuiLuiEstAssignee(): void
    {
        $this->prepareCapturedEmails();
        $this->configureVotableWorkflow();
        $stepId = $this->startVotableWorkflow();
        $connection = ConnectionManager::get('test');
        $connection->insert('users', [
            'id' => 4,
            'username' => 'ancien-responsable',
            'email' => 'ancien-responsable@example.test',
            'password' => 'test',
            'firstname' => 'Ancien',
            'lastname' => 'Responsable',
            'issuperuser' => 0,
            'role_id' => User::ROLE_ADMIN,
            'deleted' => null,
            'created' => '2026-11-25 10:00:00',
            'modified' => '2026-11-25 10:00:00',
        ]);
        $connection->update('applicationforms', ['manager_id' => 4], ['id' => 1]);

        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->enableCsrfToken();
        $this->post('/api/applicationforms/1/validation/vote.json', [
            'step_id' => $stepId,
            'decision' => 'accepter',
            'comment' => 'Accord.',
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $this->assertResponseContains('"final":true');
        $this->assertResponseContains('"run_id":');
        $this->assertNotContains('ancien-responsable@example.test', ApplicationformNotificationCaptureTransport::$recipients);
    }

    /** Vérifie qu'un Admin peut outrepasser une étape et obtient un commentaire d'audit. */
    public function testUnAdministrateurPeutOutrepasserUneEtapeAvecUnCommentaireAutomatique(): void
    {
        $this->configureVotableWorkflow();
        $stepId = $this->startVotableWorkflow();

        $this->session(['Auth' => new User([
            'id' => 1,
            'email' => 'admin@example.test',
            'issuperuser' => true,
            'role_id' => User::ROLE_ADMIN,
        ])]);
        $this->enableCsrfToken();
        $this->post('/api/applicationforms/1/validation/vote.json', [
            'step_id' => $stepId,
            'decision' => 'accepter',
            'comment' => '',
            'override' => true,
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $validation = ConnectionManager::get('test')->execute(
            'SELECT role_id, is_proxy, obs FROM validations WHERE applicationvalidationstep_id = ' . $stepId,
        )->fetch('assoc');
        $this->assertSame(2, (int)$validation['role_id']);
        $this->assertSame(1, (int)$validation['is_proxy']);
        $this->assertMatchesRegularExpression(
            '/^outrepassé par admin@example\.test à \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/',
            (string)$validation['obs'],
        );
    }

    /** Vérifie qu'une étape à venir outrepassée n'active pas la suite du cycle. */
    public function testLeDepassementDUneEtapeBloqueeNeDeclenchePasUneChaine(): void
    {
        $this->configureVisibilityWorkflow();
        $connection = ConnectionManager::get('test');
        $connection->update('applicationvalidationsteps', ['state' => 'a_venir'], ['id' => self::WORKFLOW_TEST_ID + 1]);

        $this->session(['Auth' => new User([
            'id' => 1,
            'email' => 'admin@example.test',
            'issuperuser' => true,
            'role_id' => User::ROLE_ADMIN,
        ])]);
        $this->enableCsrfToken();
        $this->post('/api/applicationforms/1/validation/vote.json', [
            'step_id' => self::WORKFLOW_TEST_ID + 1,
            'decision' => 'accepter',
            'override' => true,
        ]);

        $this->assertResponseOk();
        $this->assertSame('en_attente', $connection->execute(
            'SELECT state FROM validation_workflow_runs WHERE id = ' . self::WORKFLOW_TEST_ID,
        )->fetchColumn(0));
        $this->assertSame('en_attente', $connection->execute(
            'SELECT state FROM applicationvalidationsteps WHERE id = ' . self::WORKFLOW_TEST_ID,
        )->fetchColumn(0));
        $this->assertSame('acceptee', $connection->execute(
            'SELECT state FROM applicationvalidationsteps WHERE id = ' . (self::WORKFLOW_TEST_ID + 1),
        )->fetchColumn(0));
    }

    /** Vérifie que l'API refuse un refus dépourvu de commentaire. */
    public function testLApiExigeUnCommentairePourUnRefus(): void
    {
        $this->configureVotableWorkflow();
        $stepId = $this->startVotableWorkflow();

        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->enableCsrfToken();
        $this->post('/api/applicationforms/1/validation/vote.json', [
            'step_id' => $stepId,
            'decision' => 'refuser',
            'comment' => '',
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('"errors":["Un commentaire est obligatoire');
    }

    /** Un validateur ordinaire ne voit que l'étape correspondant à son rôle. */
    public function testLEtatDeValidationEstLimiteALEtapeDuValidateur(): void
    {
        $this->configureVisibilityWorkflow();
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);

        $this->get('/api/applicationforms/1/validation.json');

        $this->assertResponseOk();
        $this->assertResponseContains('Validateur de test');
        $this->assertResponseNotContains('Second validateur');
    }

    /** Un super-utilisateur conserve la vision de toutes les étapes du cycle. */
    public function testLeSuperUtilisateurVoitToutesLesEtapesDeValidation(): void
    {
        $this->configureVisibilityWorkflow();
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/api/applicationforms/1/validation.json');

        $this->assertResponseOk();
        $this->assertResponseContains('Validateur de test');
        $this->assertResponseContains('Second validateur');
    }

    /** Un administrateur simple ne voit pas les étapes qui ne sont pas encore activées. */
    public function testLAdministrateurSimpleNeVoitPasLesEtapesAVenir(): void
    {
        $this->configureVisibilityWorkflow();
        ConnectionManager::get('test')->update(
            'applicationvalidationsteps',
            ['state' => 'a_venir'],
            ['id' => self::WORKFLOW_TEST_ID + 1],
        );
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => false, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/api/applicationforms/1/validation.json');

        $this->assertResponseOk();
        $this->assertResponseContains('Validateur de test');
        $this->assertResponseNotContains('Second validateur');
    }

    /** Vérifie qu'un rôle du cycle peut modifier la demande et laisse une trace d'audit. */
    public function testUnValidateurDuCyclePeutModifierLaDemandeAvecUnCommentaireDAudit(): void
    {
        $this->configureActiveWorkflowForEdit();
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->enableCsrfToken();

        $this->put('/api/applicationforms/1.json', ['jobtitle' => 'Poste modifié pendant le cycle']);

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $connection = ConnectionManager::get('test');
        $this->assertSame('Poste modifié pendant le cycle', $connection->execute(
            'SELECT jobtitle FROM applicationforms WHERE id = 1',
        )->fetchColumn(0));
        $this->assertSame(1, (int)$connection->execute(
            "SELECT COUNT(*) FROM comments WHERE foreign_key = 1 AND type = 'WORKFLOW_EDIT_AUDIT' AND user_id = 2",
        )->fetchColumn(0));
    }

    /** Vérifie que le département reste immuable pendant un cycle actif. */
    public function testUnValidateurDuCycleNePeutPasModifierLeDepartement(): void
    {
        $this->configureActiveWorkflowForEdit();
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 2])]);
        $this->enableCsrfToken();

        $this->put('/api/applicationforms/1.json', ['department_id' => 2]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"field":"department_id"');
        $this->assertResponseContains('verrouillés');
    }

    public function testLeSuperAdministrateurNeChangePasLeContratApresUnCycleTermine(): void
    {
        $this->configureActiveWorkflowForEdit();
        ConnectionManager::get('test')->insert('contracttypes', [
            'id' => 2, 'base' => 1, 'code' => 'AUTRE', 'name' => 'Autre contrat', 'sort' => 'Autre contrat',
            'created' => '2026-11-06 10:00:00', 'modified' => '2026-11-06 10:00:00',
        ]);
        ConnectionManager::get('test')->update('validation_workflow_runs', ['state' => 'acceptee'], ['applicationform_id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->put('/api/applicationforms/1.json', ['contracttype_id' => 2]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertNotEmpty($body['message']);
        $this->assertNotEmpty($body['errors']);
        $this->assertSame(1, (int)$this->getTableLocator()->get('Applicationforms')->get(1)->contracttype_id);
    }

    /** Vérifie que le demandeur reste verrouillé dès la création du cycle. */
    public function testLeDemandeurNePeutPasModifierUneDemandeAyantUnCycle(): void
    {
        $this->configureActiveWorkflowForEdit();
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => false, 'role_id' => User::ROLE_DEMANDEUR])]);
        $this->enableCsrfToken();

        $this->put('/api/applicationforms/1.json', ['jobtitle' => 'Modification interdite']);

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    /** Vérifie qu'un Admin visible ne bénéficie d'aucun droit d'édition général. */
    public function testUnAdministrateurVisibleHorsEtapeActiveNePeutPasModifier(): void
    {
        $this->configureActiveWorkflowForEdit();
        ConnectionManager::get('test')->update('users', ['role_id' => User::ROLE_ADMIN], ['id' => 2]);
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->put('/api/applicationforms/1.json', ['jobtitle' => 'Modification interdite']);

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    /** Vérifie qu'un Super Administrateur supprime atomiquement l'AF et son cycle. */
    public function testLeSuperAdministrateurSupprimeLaDemandeEtSonCycle(): void
    {
        $this->configureActiveWorkflowForEdit();
        $connection = ConnectionManager::get('test');
        $connection->insert('validations', [
            'id' => self::WORKFLOW_TEST_ID,
            'applicationform_id' => 1,
            'applicationvalidationstep_id' => self::WORKFLOW_TEST_ID,
            'user_id' => 2,
            'role_id' => 2,
            'validationstatus_id' => null,
            'validated' => '2026-09-18 10:00:00',
            'is_proxy' => 0,
            'created' => '2026-09-18 10:00:00',
            'modified' => '2026-09-18 10:00:00',
        ]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->delete('/api/applicationforms/1.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM applicationforms WHERE id = 1')->fetchColumn(0));
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM validation_workflow_runs WHERE applicationform_id = 1')->fetchColumn(0));
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM applicationvalidationsteps WHERE applicationform_id = 1')->fetchColumn(0));
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM validations WHERE applicationform_id = 1')->fetchColumn(0));
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM applicationvalidationsteps WHERE id = ' . self::WORKFLOW_TEST_ID)->fetchColumn(0));
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM validations WHERE id = ' . self::WORKFLOW_TEST_ID)->fetchColumn(0));
    }

    public function testUnAdministrateurPeutRemettreAZeroUnCycleExistant(): void
    {
        $this->configureVisibilityWorkflow();
        $connection = ConnectionManager::get('test');
        $now = '2026-09-17 12:00:00';
        $connection->update('applicationvalidationsteps', [
            'state' => 'a_venir',
            'activated_at' => null,
        ], ['id' => self::WORKFLOW_TEST_ID + 1]);
        $connection->update('applicationvalidationsteps', [
            'activated_at' => $now,
        ], ['id' => self::WORKFLOW_TEST_ID]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/reset.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM validation_workflow_runs WHERE id = ' . self::WORKFLOW_TEST_ID)->fetchColumn(0));
        $this->assertSame(0, (int)$connection->execute('SELECT COUNT(*) FROM applicationvalidationsteps WHERE validation_workflow_run_id = ' . self::WORKFLOW_TEST_ID)->fetchColumn(0));
    }

    public function testUnAdministrateurNePeutPasRemettreAZeroUnCycleASequenceUnique(): void
    {
        $this->configureActiveWorkflowForEdit();
        $connection = ConnectionManager::get('test');
        $connection->update('applicationvalidationsteps', [
            'activated_at' => '2026-09-17 12:00:00',
        ], ['id' => self::WORKFLOW_TEST_ID]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/reset.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->assertSame(1, (int)$connection->execute('SELECT COUNT(*) FROM validation_workflow_runs WHERE id = ' . self::WORKFLOW_TEST_ID)->fetchColumn(0));
        $this->assertSame(1, (int)$connection->execute('SELECT COUNT(*) FROM applicationvalidationsteps WHERE id = ' . self::WORKFLOW_TEST_ID)->fetchColumn(0));
    }

    /** Vérifie qu'un opérateur ordinaire ne peut pas déclencher une relance. */
    public function testUnOperateurNePeutPasRelancerUnCycleBloque(): void
    {
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_DEMANDEUR])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/remind.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    /** Vérifie que l'administrateur relance les validateurs du cycle bloqué. */
    public function testUnAdministrateurPeutRelancerLesValidateursDUnCycleBloque(): void
    {
        $this->configureVotableWorkflow();
        $stepId = $this->startVotableWorkflow();
        $connection = ConnectionManager::get('test');
        $connection->update(
            'applicationvalidationsteps',
            ['activated_at' => '2026-09-10 10:00:00'],
            ['id' => $stepId],
        );
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => User::ROLE_ADMIN])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/remind.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"recipients":1');
    }

    /** @return array<string, array{string, string}> */
    public static function workflowPermissionEndpoints(): array
    {
        return [
            'lancement' => ['applicationforms.launch_validation', 'validation/start'],
            'réinitialisation' => ['applicationforms.reset_validation', 'validation/reset'],
            'relance' => ['applicationforms.remind_validation', 'validation/remind'],
            'archivage' => ['applicationforms.archive', 'archive'],
            'vote par procuration' => ['applicationforms.override_validation', 'validation/vote'],
        ];
    }

    #[DataProvider('workflowPermissionEndpoints')]
    public function testChaqueMutationWorkflowRefuseUnePermissionAbsenteSansChangerLEtat(
        string $code,
        string $endpoint,
    ): void {
        if (in_array($endpoint, ['validation/start', 'archive'], true)) {
            $this->configureStartableWorkflow();
        } else {
            $this->configureVisibilityWorkflow();
        }
        $connection = ConnectionManager::get('test');
        $connection->update('contracttypes', ['code' => 'PIGE'], ['id' => 1]);
        $connection->update('applicationforms', ['archived' => null], ['id' => 1]);
        $connection->update('applicationvalidationsteps', [
            'activated_at' => '2026-09-10 10:00:00',
        ], ['applicationform_id' => 1]);
        $before = $this->workflowSnapshot();

        $this->withoutWorkflowPermission($code, function () use ($endpoint): void {
            $this->session(['Auth' => new User(['id' => 1, 'role_id' => User::ROLE_ADMIN, 'issuperuser' => false])]);
            $this->enableCsrfToken();
            $this->post('/api/applicationforms/1/' . $endpoint . '.json', [
                'step_id' => self::WORKFLOW_TEST_ID,
                'decision' => 'accepter',
                'override' => true,
            ]);

            $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        });

        $this->assertSame($before, $this->workflowSnapshot());
    }

    public function testUnAdministrateurHabilitePeutVoterParProcurationEtCloreLeCycle(): void
    {
        $this->configureVotableWorkflow();
        $stepId = $this->startVotableWorkflow();
        $this->session(['Auth' => new User([
            'id' => 1, 'role_id' => User::ROLE_ADMIN, 'issuperuser' => false,
            'email' => 'admin@example.test',
        ])]);
        $this->enableCsrfToken();

        $this->post('/api/applicationforms/1/validation/vote.json', [
            'step_id' => $stepId, 'decision' => 'accepter', 'override' => true,
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"final":true');
        $connection = ConnectionManager::get('test');
        $this->assertSame('acceptee', $connection->execute(
            'SELECT state FROM validation_workflow_runs WHERE applicationform_id = 1',
        )->fetchColumn(0));
        $this->assertSame(1, (int)$connection->execute(
            'SELECT is_proxy FROM validations WHERE applicationvalidationstep_id = ' . $stepId,
        )->fetchColumn(0));
    }

    public function testLaPermissionDeRelanceNeDonnePasCelleDOutrepasser(): void
    {
        $this->configureVisibilityWorkflow();
        $connection = ConnectionManager::get('test');
        $connection->update('applicationvalidationsteps', ['role_id' => User::ROLE_ADMIN], ['id' => self::WORKFLOW_TEST_ID]);
        $connection->update('applicationvalidationsteps', [
            'activated_at' => '2026-09-10 10:00:00',
        ], ['applicationform_id' => 1]);
        $this->withoutWorkflowPermission('applicationforms.override_validation', function (): void {
            $this->session(['Auth' => new User(['id' => 1, 'role_id' => User::ROLE_ADMIN, 'issuperuser' => false])]);

            $this->get('/api/applicationforms/1/validation.json');

            $this->assertResponseOk();
            $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(1, $body['steps']);
            $this->assertSame(self::WORKFLOW_TEST_ID, $body['steps'][0]['id']);
            $this->assertFalse($body['steps'][0]['can_override']);

            $this->get('/api/applicationforms/blocked-validations.json');

            $this->assertResponseOk();
            $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(1, $body['data']);
            $this->assertSame([
                'overrideValidation' => false,
                'resendValidation' => true,
            ], $body['data'][0]['grid_rights']['actions']);
        });
    }

    public function testLaPermissionDOverrideNeDonnePasCelleDeRelance(): void
    {
        $this->configureVisibilityWorkflow();
        ConnectionManager::get('test')->update('applicationvalidationsteps', [
            'activated_at' => '2026-09-10 10:00:00',
        ], ['applicationform_id' => 1]);
        $this->withoutWorkflowPermission('applicationforms.remind_validation', function (): void {
            $this->session(['Auth' => new User(['id' => 1, 'role_id' => User::ROLE_ADMIN, 'issuperuser' => false])]);

            $this->get('/api/applicationforms/blocked-validations.json');

            $this->assertResponseOk();
            $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(1, $body['data']);
            $this->assertSame([
                'overrideValidation' => true,
                'resendValidation' => false,
            ], $body['data'][0]['grid_rights']['actions']);
        });
    }

    /** Retire uniquement l'attribution ciblée, puis la restaure même en cas d'échec. */
    private function withoutWorkflowPermission(string $code, callable $callback): void
    {
        [, $action] = explode('.', $code, 2);
        $permission = $this->getTableLocator()->get('Permissions')->find()
            ->where(['resource' => 'applicationforms', 'action' => $action])
            ->firstOrFail();
        $connection = ConnectionManager::get('test');
        $conditions = ['role_id' => User::ROLE_ADMIN, 'permission_id' => $permission->get('id')];
        $grants = $connection->selectQuery()->select('*')->from('role_permissions')->where($conditions)->execute()->fetchAll('assoc');
        $this->assertNotEmpty($grants);
        $connection->delete('role_permissions', $conditions);
        try {
            $callback();
        } finally {
            foreach ($grants as $grant) {
                $connection->insert('role_permissions', $grant);
            }
        }
    }

    /** @return array<string, array<mixed>> État persistant attendu inchangé lors d'un refus. */
    private function workflowSnapshot(): array
    {
        $connection = ConnectionManager::get('test');
        $snapshot = [];
        foreach (['validation_workflow_runs', 'applicationvalidationsteps', 'validations'] as $table) {
            $snapshot[$table] = $connection->selectQuery()->select('*')->from($table)
                ->where(['applicationform_id' => 1])->orderBy(['id' => 'ASC'])->execute()->fetchAll('assoc');
        }
        $snapshot['applicationforms'] = $connection->selectQuery()->select(['archived'])->from('applicationforms')
            ->where(['id' => 1])->execute()->fetchAll('assoc');

        return $snapshot;
    }

    /** Prépare une demande, une séquence et un validateur actifs pour le lancement. */
    private function configureStartableWorkflow(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('applicationforms', ['deleted' => null], ['id' => 1]);
        $connection->update('users', ['deleted' => null], ['id' => 1]);
        $connection->update('roles', ['deleted' => null, 'code' => 'adm'], ['id' => 1]);
        $connection->update('validationsequences', [
            'deleted' => null,
            'role_id' => 1,
            'sequence' => 1,
            'reminder_delay_hours' => 24,
        ], ['id' => 1]);
    }

    /** Prépare une étape de validation attribuée à un validateur non administrateur. */
    private function configureVotableWorkflow(): void
    {
        $this->configureStartableWorkflow();
        $connection = ConnectionManager::get('test');
        $now = '2026-09-18 10:00:00';
        $connection->insert('roles', [
            'id' => 2,
            'base' => 0,
            'code' => 'val',
            'name' => 'Validateur de test',
            'sort' => 'Validateur de test',
            'deleted' => null,
            'created' => $now,
            'modified' => $now,
        ]);
        $this->grantPermissionForRole(2, 'applicationforms', 'read', 'assigned');
        $this->grantPermissionForRole(2, 'applicationforms', 'update', 'assigned');
        $this->grantPermissionForRole(2, 'applicationforms', 'vote', 'unscoped');
        $connection->update('users', ['role_id' => 2, 'deleted' => null], ['id' => 2]);
        $connection->insert('user_departments', [
            'id' => 2,
            'user_id' => 2,
            'department_id' => 1,
            'created' => $now,
            'modified' => $now,
        ]);
        foreach ([3, 5] as $id) {
            $connection->insert('validationstatuses', [
                'id' => $id,
                'code' => 'test-' . $id,
                'name' => 'Statut de test ' . $id,
                'deleted' => null,
                'created' => $now,
                'modified' => $now,
            ]);
        }
        $connection->update('validationsequences', ['role_id' => 2], ['id' => 1]);
    }

    /** Prépare deux étapes afin de vérifier le filtrage de l'état par utilisateur. */
    private function configureVisibilityWorkflow(): void
    {
        $this->configureVotableWorkflow();
        $connection = ConnectionManager::get('test');
        $now = '2026-09-18 10:00:00';
        $connection->insert('roles', [
            'id' => 3,
            'base' => 0,
            'code' => 'val-2',
            'name' => 'Second validateur',
            'sort' => 'Second validateur',
            'deleted' => null,
            'created' => $now,
            'modified' => $now,
        ]);
        $connection->insert('users', [
            'id' => 3,
            'username' => 'second-validateur',
            'email' => 'second-validateur@example.test',
            'password' => 'mot-de-passe-de-test',
            'firstname' => 'Second',
            'lastname' => 'Validateur',
            'token' => null,
            'issuperuser' => 0,
            'role_id' => 3,
            'token_expires' => null,
            'deleted' => null,
            'created' => $now,
            'modified' => $now,
        ]);
        $connection->insert('user_departments', [
            'id' => 3,
            'user_id' => 3,
            'department_id' => 1,
            'created' => $now,
            'modified' => $now,
        ]);
        $connection->insert('validationsequences', [
            'id' => 2,
            'department_id' => 1,
            'role_id' => 3,
            'sequence' => 2,
            'reminder_delay_hours' => 12,
            'deleted' => null,
            'created' => $now,
            'modified' => $now,
        ]);
        $connection->insert('validation_workflow_runs', [
            'id' => self::WORKFLOW_TEST_ID,
            'applicationform_id' => 1,
            'started_by_user_id' => 1,
            'state' => 'en_attente',
            'started_at' => $now,
            'created' => $now,
            'modified' => $now,
        ]);
        foreach (
            [
                [self::WORKFLOW_TEST_ID, 1, 2],
                [self::WORKFLOW_TEST_ID + 1, 2, 3],
            ] as [$id, $sequenceId, $roleId]
        ) {
            $connection->insert('applicationvalidationsteps', [
                'id' => $id,
                'applicationform_id' => 1,
                'validation_workflow_run_id' => self::WORKFLOW_TEST_ID,
                'validationsequence_id' => $sequenceId,
                'role_id' => $roleId,
                'sequence_number' => $roleId === 2 ? 1 : 2,
                'state' => 'en_attente',
                'reminder_count' => 0,
            ]);
        }
    }

    /** Lance directement le cycle préparé afin d'isoler la requête HTTP de vote. */
    private function startVotableWorkflow(): int
    {
        /** @var \App\Model\Entity\Applicationform $applicationform */
        $applicationform = TableRegistry::getTableLocator()->get('Applicationforms')->get(1);
        /** @var \App\Model\Entity\User $actor */
        $actor = TableRegistry::getTableLocator()->get('Users')->get(1);
        $result = (new ApplicationformValidationWorkflow())->start($applicationform, $actor);

        return (int)TableRegistry::getTableLocator()->get('Applicationvalidationsteps')->find()
            ->select(['id'])
            ->where(['validation_workflow_run_id' => $result['run']->id, 'state' => 'en_attente'])
            ->firstOrFail()
            ->id;
    }

    /** Prépare une exécution active pour vérifier l'édition pendant le cycle. */
    private function configureActiveWorkflowForEdit(): void
    {
        $this->configureVotableWorkflow();
        $connection = ConnectionManager::get('test');
        $now = '2026-09-18 10:00:00';
        $connection->insert('validation_workflow_runs', [
            'id' => self::WORKFLOW_TEST_ID,
            'applicationform_id' => 1,
            'started_by_user_id' => 1,
            'state' => 'en_attente',
            'started_at' => $now,
            'created' => $now,
            'modified' => $now,
        ]);
        $connection->insert('applicationvalidationsteps', [
            'id' => self::WORKFLOW_TEST_ID,
            'applicationform_id' => 1,
            'validation_workflow_run_id' => self::WORKFLOW_TEST_ID,
            'validationsequence_id' => 1,
            'role_id' => 2,
            'sequence_number' => 1,
            'state' => 'en_attente',
            'reminder_count' => 0,
        ]);
    }

    private function seedAssistantOptions(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('departments', ['deleted' => null], ['id' => 2]);
        $connection->insert('departments', [
            'id' => 3,
            'parent_id' => null,
            'lft' => 5,
            'rght' => 6,
            'level' => 1,
            'base' => 1,
            'code' => 'AUTRE-SERVICE',
            'name' => 'Autre service',
            'sort' => 'Autre service',
            'department_type_id' => 1,
            'deleted' => null,
        ]);
        $connection->update('roles', ['deleted' => null], ['id' => User::ROLE_ADMIN]);
        $connection->insert('roles', [
            'id' => User::ROLE_DEMANDEUR,
            'base' => 1,
            'code' => 'DEMANDEUR',
            'name' => 'Demandeur',
            'sort' => 'Demandeur',
            'deleted' => null,
            'created' => '2026-07-03 09:01:32',
            'modified' => '2026-07-03 09:01:32',
        ]);
        $this->grantPermissionForRole(User::ROLE_DEMANDEUR, 'applicationforms', 'read', 'self');
        $this->grantPermissionForRole(User::ROLE_DEMANDEUR, 'applicationforms', 'create', 'self');
        foreach ([3, 4] as $id) {
            $connection->insert('users', [
                'id' => $id,
                'username' => 'assistante-api-' . $id,
                'email' => 'assistante-api-' . $id . '@example.test',
                'password' => 'mot-de-passe',
                'firstname' => 'Assistante',
                'lastname' => (string)$id,
                'issuperuser' => 0,
                'role_id' => User::ROLE_DEMANDEUR,
                'deleted' => null,
                'created' => '2026-07-03 09:01:33',
                'modified' => '2026-07-03 09:01:33',
            ]);
        }
        $userDepartments = TableRegistry::getTableLocator()->get('UserDepartments');
        $userDepartments->saveManyOrFail($userDepartments->newEntities([
            ['user_id' => 2, 'department_id' => 2],
            ['user_id' => 3, 'department_id' => 2],
            ['user_id' => 4, 'department_id' => 3],
        ]));
    }

    private function seedUniqueCgrCode(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->update('cgr_strategies', [
            'code' => 'UNIQUE',
            'name' => 'CGR analytique unique',
            'definition_json' => json_encode(['ANALYTIQUE'], JSON_THROW_ON_ERROR),
        ], ['id' => 1]);
        $connection->update('departments', ['cgr_strategy_id' => 1], ['id' => 2]);
        $connection->update('cgr_codes', [
            'type' => 'ANALYTIQUE',
            'code' => 'AAN02',
            'label' => 'Développement Éditorial',
        ], ['id' => 1]);
        $connection->insert('department_cgr_codes', [
            'department_id' => 2,
            'cgr_code_id' => 1,
        ]);
    }

    private function seedDepartmentManager(int $departmentId, int $userId): void
    {
        $table = TableRegistry::getTableLocator()->get('DepartmentManagers');
        $table->saveOrFail($table->newEntity([
            'department_id' => $departmentId,
            'user_id' => $userId,
        ]));
    }

    private function grantPermissionForRole(int $roleId, string $resource, string $action, string $scope): void
    {
        $connection = ConnectionManager::get('test');
        $roles = $this->getTableLocator()->get('Roles');
        if (!$roles->exists(['id' => $roleId])) {
            $connection->insert('roles', [
                'id' => $roleId,
                'base' => 0,
                'code' => 'TEST_ROLE_' . $roleId,
                'name' => 'Rôle de test ' . $roleId,
                'sort' => (string)$roleId,
                'deleted' => null,
                'created' => '2026-11-19 10:00:00',
                'modified' => '2026-11-19 10:00:00',
            ]);
        }
        $permission = $this->getTableLocator()->get('Permissions')->find()
            ->where(['resource' => $resource, 'action' => $action])
            ->firstOrFail();
        $rolePermissions = $this->getTableLocator()->get('RolePermissions');
        $rolePermissions->saveOrFail($rolePermissions->newEntity([
            'role_id' => $roleId,
            'permission_id' => $permission->get('id'),
            'scope_type' => $scope,
        ]));
    }
}
