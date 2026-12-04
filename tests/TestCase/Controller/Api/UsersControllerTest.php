<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api;

use App\Http\HttpStatusCode;
use App\Model\Entity\User;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @link \App\Controller\Api\UsersController
 */
class UsersControllerTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.FieldDefinitions',
        'app.Users',
        'app.Roles',
        'app.Departments',
        'app.UserDepartments',
        'app.Permissions',
        'app.PermissionScopes',
        'app.Role1Permissions',
    ];

    public function testLApiDesUtilisateursSignaleUnePerteDeSessionEnJson(): void
    {
        $this->get('/api/users.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNAUTHORIZED);
        $this->assertResponseContains('Votre session a expiré. Veuillez vous reconnecter.');
    }

    public function testLApiDesUtilisateursRetourneDuJsonPourUnOperateurConnecte(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/users.json');

        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Type', 'application/json');
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['data'][0]['is_manageable']);
    }

    public function testLaPermutationDesNomsEstReserveeAuxSuperadministrateurs(): void
    {
        $this->posterPermutationDesNoms('{"user_ids":[2]}', false);

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $user = $this->getTableLocator()->get('Users')->get(2);
        $this->assertSame('Utilisateur', $user->get('firstname'));
        $this->assertSame('Test', $user->get('lastname'));
    }

    #[DataProvider('listesUtilisateursInvalides')]
    public function testLaPermutationDesNomsRefuseUneListeInvalide(string $json): void
    {
        $this->posterPermutationDesNoms($json);

        $this->verifierErreurDeSelection();
        $user = $this->getTableLocator()->get('Users')->get(2);
        $this->assertSame('Utilisateur', $user->get('firstname'));
        $this->assertSame('Test', $user->get('lastname'));
    }

    /** @return array<string, array{string}> */
    public static function listesUtilisateursInvalides(): array
    {
        return [
            'champ absent' => ['{}'],
            'liste vide' => ['{"user_ids":[]}'],
            'valeur isolée' => ['{"user_ids":2}'],
            'objet' => ['{"user_ids":{"0":2}}'],
            'chaîne numérique' => ['{"user_ids":["2"]}'],
            'nombre décimal' => ['{"user_ids":[2.0]}'],
            'identifiant nul' => ['{"user_ids":[0]}'],
            'identifiant négatif' => ['{"user_ids":[-2]}'],
            'identifiant booléen' => ['{"user_ids":[true]}'],
            'doublon' => ['{"user_ids":[2,2]}'],
        ];
    }

    public function testLaPermutationEchangeEtNormaliseLesNomsDesUtilisateurs(): void
    {
        $users = $this->getTableLocator()->get('Users');
        $users->updateAll(['firstname' => '  JEAN-PAUL ', 'lastname' => " D'ARC  "], ['id' => 2]);

        $this->posterPermutationDesNoms('{"user_ids":[2]}');

        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Type', 'application/json');
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['success']);
        $this->assertIsString($body['message']);
        $this->assertSame(1, $body['users_count']);
        $user = $users->get(2);
        $this->assertSame("D'Arc", $user->get('firstname'));
        $this->assertSame('Jean-Paul', $user->get('lastname'));
    }

    #[DataProvider('apostrophesUnicode')]
    public function testLaPermutationConserveLApostropheEtNormaliseLaLettreSuivante(string $apostrophe): void
    {
        $users = $this->getTableLocator()->get('Users');
        $users->updateAll(['lastname' => "D{$apostrophe}ARC"], ['id' => 2]);

        $this->posterPermutationDesNoms('{"user_ids":[2]}');

        $this->assertResponseOk();
        $this->assertSame("D{$apostrophe}Arc", $users->get(2)->get('firstname'));
    }

    /** @return array<string, array{string}> */
    public static function apostrophesUnicode(): array
    {
        return [
            'lettre modificative U+02BC' => ["\u{02BC}"],
            'apostrophe typographique U+2019' => ["\u{2019}"],
            'apostrophe pleine chasse U+FF07' => ["\u{FF07}"],
        ];
    }

    public function testLaPermutationAccepteLesComptesDesactivesEtPreserveLesValeursVidesEtNulles(): void
    {
        $users = $this->getTableLocator()->get('Users');
        $users->updateAll(['firstname' => '', 'lastname' => null], ['id' => 1]);
        $users->updateAll(['firstname' => ' ÉLISE MArIE ', 'lastname' => ''], ['id' => 2]);

        $this->posterPermutationDesNoms('{"user_ids":[1,2]}');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $body['users_count']);
        $disabledUser = $users->get(1);
        $this->assertNotNull($disabledUser->get('deleted'));
        $this->assertNull($disabledUser->get('firstname'));
        $this->assertSame('', $disabledUser->get('lastname'));
        $activeUser = $users->get(2);
        $this->assertSame('', $activeUser->get('firstname'));
        $this->assertSame('Élise Marie', $activeUser->get('lastname'));
    }

    public function testLaPermutationRejetteToutLeLotSiUnUtilisateurEstAbsent(): void
    {
        $this->posterPermutationDesNoms('{"user_ids":[2,999]}');

        $this->verifierErreurDeSelection();
        $user = $this->getTableLocator()->get('Users')->get(2);
        $this->assertSame('Utilisateur', $user->get('firstname'));
        $this->assertSame('Test', $user->get('lastname'));
    }

    /** Envoie la requête JSON avec le même mécanisme CSRF que la grille. */
    private function posterPermutationDesNoms(string $json, bool $superuser = true): void
    {
        $this->session(['Auth' => new User([
            'id' => $superuser ? 1 : 2,
            'issuperuser' => $superuser,
            'role_id' => User::ROLE_ADMIN,
        ])]);
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->configRequest(['headers' => [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-CSRF-Token' => $token,
        ]]);

        $this->post('/api/users/swap-names.json', $json);
    }

    /** Vérifie le contrat des erreurs de validation de sélection. */
    private function verifierErreurDeSelection(): void
    {
        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertHeaderContains('Content-Type', 'application/json');
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertIsString($body['message']);
        $this->assertCount(1, $body['errors']);
        $this->assertSame('user_ids', $body['errors'][0]['field']);
        $this->assertSame('Utilisateurs sélectionnés', $body['errors'][0]['label']);
        $this->assertNotEmpty($body['errors'][0]['reason']);
    }

    public function testLeFiltreAdminOuiRetourneUniquementLesSuperadministrateurs(): void
    {
        $this->getTableLocator()->get('Users')->updateAll(['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $filters = http_build_query(['filters' => [[
            'field' => 'issuperuser',
            'type' => 'like',
            'value' => 'true',
        ]]]);

        $this->get('/api/users.json?' . $filters);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([1], array_column($body['data'], 'id'));
    }

    public function testLeFiltreAdminNonRetourneUniquementLesUtilisateursOrdinaires(): void
    {
        $this->getTableLocator()->get('Users')->updateAll(['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $filters = http_build_query(['filters' => [[
            'field' => 'issuperuser',
            'type' => 'like',
            'value' => 'false',
        ]]]);

        $this->get('/api/users.json?' . $filters);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([2], array_column($body['data'], 'id'));
    }

    public function testLeFiltreAdminRefuseUneValeurBooleenneInvalide(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $filters = http_build_query(['filters' => [[
            'field' => 'issuperuser',
            'type' => 'like',
            'value' => 'invalide',
        ]]]);

        $this->get('/api/users.json?' . $filters);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testLesListesMassivesExposentLeStatutDeLectureSeule(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/api/users/bulk-departments-users.json');

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['data'][0]['is_manageable']);
    }

    public function testLApiRetourneLesUtilisateursDisponiblesPourLAssociationDeDepartements(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/api/users/bulk-departments-users.json');

        $this->assertResponseOk();
        $this->assertResponseContains('"data"');
        $this->assertResponseContains('"last_page"');
    }

    public function testLApiRetourneUneListePagineeVideDesUtilisateursAssociesSansSelection(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/api/users/bulk-departments-assigned-users.json?page=1&size=20');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/"data"\\s*:\\s*\\[\\]/');
        $this->assertResponseContains('"last_page"');
    }

    public function testLApiAssocieUnPerimetreExpliciteAPlusieursUtilisateurs(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $this->configRequest([
            'headers' => [
                'Accept' => 'application/json',
            ],
        ]);

        $this->post('/api/users/bulk-departments.json', [
            'user_ids' => [1, 2],
            'department_ids' => [2],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"associations_created":2');

        $userDepartments = $this->getTableLocator()->get('UserDepartments');
        $this->assertSame(2, $userDepartments->find()->where(['department_id' => 2])->count());
    }

    public function testLApiAssocieEtRetireUnUtilisateurDesDepartementsSelectionnes(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);

        $this->post('/api/users/assign-bulk-departments.json', [
            'user_id' => 2,
            'department_ids' => [2],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"associations_created":1');

        $this->post('/api/users/unassign-bulk-departments.json', [
            'user_id' => 2,
            'department_ids' => [2],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"associations_deleted":1');
    }

    public function testLApiEtendUnDepartementParentAChacunDeSesEnfantsLorsDeLAssociation(): void
    {
        $this->getTableLocator()->get('Departments')->updateAll(['deleted' => null], ['id' => 1]);
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);

        $this->post('/api/users/assign-bulk-departments.json', [
            'user_id' => 2,
            'department_ids' => [1],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('"associations_created":2');
        $this->assertSame(2, $this->getTableLocator()->get('UserDepartments')->find()
            ->where(['user_id' => 2])
            ->count());

        $this->get('/api/users/bulk-departments-assigned-users.json?department_ids[]=1');

        $this->assertResponseOk();
        $this->assertResponseContains('utilisateur-de-test@example.test');
        $this->assertResponseContains('"last_page"');

        $this->get('/api/users/bulk-departments-users.json?department_ids[]=1');

        $this->assertResponseOk();
        $this->assertResponseNotContains('utilisateur-de-test@example.test');
    }

    public function testLEcranDAssociationMultipleEstAccessibleParUnSuperAdministrateur(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/users/bulk-departments');

        $this->assertResponseOk();
        $this->assertResponseContains('Associer des départements à plusieurs utilisateurs');
        $this->assertResponseContains('id="bulk-departments-table"');
        $this->assertResponseContains('id="bulk-available-users-table"');
        $this->assertResponseContains('id="bulk-selected-users-table"');
        $this->assertResponseNotContains('bulk-departments-replace');
    }

    public function testLeRetourDUsurpationSansSessionDUsurpationRevientALIndex(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/users/revert_identity');

        $this->assertRedirectContains('/users');
    }

    public function testLaConnexionNeSuitPasUnRetourDUsurpationSansSessionDUsurpation(): void
    {
        $this->get('/users/revert_identity');

        $this->assertRedirectContains('/users/login?redirect=%2Fusers%2Frevert_identity');

        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/users/login?redirect=%2Fusers%2Frevert_identity');

        $this->assertRedirect('/users/index');
    }

    public function testLaConnexionConserveUnRetourInterneApplicable(): void
    {
        $this->get('/users/bulk-departments');

        $this->assertRedirectContains('/users/login?redirect=%2Fusers%2Fbulk-departments');

        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->get('/users/login?redirect=%2Fusers%2Fbulk-departments');

        $this->assertRedirect('/users/bulk-departments');
    }

    public function testLaConnexionIgnoreUnRetourExterne(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/users/login?redirect=https%3A%2F%2Fexample.test%2Fconnexion');

        $this->assertRedirect('/users/index');
    }

    public function testLeLienDAssociationDesDepartementsEstMasqueSansDroitDeCreation(): void
    {
        $permission = $this->getTableLocator()->get('Permissions')->find()
            ->where(['resource' => 'users', 'action' => 'create'])
            ->firstOrFail();
        $this->getTableLocator()->get('RolePermissions')->deleteAll([
            'role_id' => User::ROLE_ADMIN,
            'permission_id' => $permission->get('id'),
        ]);
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => User::ROLE_ADMIN])]);

        $this->get('/users');

        $this->assertResponseOk();
        $this->assertResponseNotContains('Associer des départements');
    }

    public function testLeLienDAssociationDesDepartementsEstAfficheAvecLeDroitDeCreation(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/users');

        $this->assertResponseOk();
        $this->assertResponseContains('Associer des départements');
    }

    public function testLesLiensPublicsDAuthentificationSontRendusSansSession(): void
    {
        $this->get('/users/login');
        $this->assertResponseOk();
        $this->assertResponseContains('Mot de passe oublié ?');

        $this->get('/users/forgot-password');
        $this->assertResponseOk();
        $this->assertResponseContains('Retour à la connexion');
        $this->assertResponseNotContains('core/Navigation/MenuManager.js');
    }

    public function testUnePageAuthentifieeChargeLeMenu(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);

        $this->get('/users');

        $this->assertResponseOk();
        $this->assertResponseContains('core/Navigation/MenuManager.js');
    }

    public function testLaConnexionAfficheLeMessageDExpirationDeSession(): void
    {
        $this->get('/users/login?session_expired=1');

        $this->assertResponseOk();
        $this->assertResponseContains('Votre session a expiré. Veuillez vous reconnecter.');
    }

    public function testLeFormulaireWebAfficheLeChampInvalideDeLUtilisateur(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/users/edit/2', ['email' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Champ « Adresse courriel » :');
    }

    public function testLApiPresenteLesErreursDeValidationDeLUtilisateur(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/users/edit/2.json', ['email' => '']);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('Champ « Adresse courriel » :');
        $this->assertResponseContains('"field":"email","label":"Adresse courriel","reason":');
    }

    public function testLaCreationApiRetourneLesErreursExploitablesParLeFormulaire(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/users/add.json', ['email' => '', 'password' => 'mot-de-passe', 'role_id' => 1]);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"success":false');
        $this->assertResponseContains('"message":"Champ « Adresse courriel » :');
        $this->assertResponseContains('"field":"email","label":"Adresse courriel","reason":');
    }

    public function testLaReinitialisationAfficheUneErreurDeMotDePasseExplicite(): void
    {
        $this->getTableLocator()->get('Users')->updateAll([
            'token' => 'jeton-de-test',
            'token_expires' => new DateTime('+1 day'),
        ], ['id' => 2]);
        $this->enableCsrfToken();

        $this->post('/users/reset-password/jeton-de-test', ['password' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Champ « Mot de passe » :');
    }
}
