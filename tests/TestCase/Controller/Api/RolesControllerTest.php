<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api;

use App\Http\HttpStatusCode;
use App\Model\Entity\User;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DOMDocument;
use DOMXPath;

/**
 * @link \App\Controller\Api\RolesController
 */
class RolesControllerTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = ['app.Roles', 'app.Users', 'app.FieldDefinitions'];

    public function testLApiDesRolesSignaleUnePerteDeSessionEnJson(): void
    {
        $this->get('/api/roles.json');

        $this->assertResponseCode(HttpStatusCode::HTTP_UNAUTHORIZED);
        $this->assertResponseContains('Votre session a expiré. Veuillez vous reconnecter.');
    }

    public function testLeCrudApiDesRolesEstReserveAuSuperAdministrateur(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);

        $this->post('/api/roles.json', [
            'code' => 'GESTIONNAIRE',
            'name' => 'Gestionnaire',
            'sort' => 'gestionnaire',
            'base' => true,
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('"success":true');

        $roles = $this->getTableLocator()->get('Roles');
        $role = $roles->find()->where(['code' => 'GESTIONNAIRE'])->firstOrFail();
        $this->assertTrue($role->base);

        $this->get('/api/roles/' . $role->id . '.json');
        $this->assertResponseOk();
        $this->assertResponseRegExp('/"base"\s*:\s*true/');

        $this->put('/api/roles/' . $role->id . '.json', ['base' => false]);
        $this->assertResponseOk();
        $this->assertFalse($roles->get($role->id)->base);

        $this->put('/api/roles/' . $role->id . '.json', [
            'code' => 'GESTIONNAIRE',
            'name' => 'Gestionnaire confirmé',
            'sort' => 'gestionnaire',
        ]);
        $this->assertResponseOk();

        $this->delete('/api/roles/' . $role->id . '.json');
        $this->assertResponseOk();
        $this->assertNotNull($roles->get($role->id)->deleted);
    }

    public function testUnRoleSocleNePeutEtreModifieQueParBasculeIsolee(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $this->getTableLocator()->get('Roles')->updateAll(['deleted' => null], ['id' => 1]);

        $this->put('/api/roles/1.json', ['base' => false, 'name' => 'Modification interdite']);
        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('"errors":');
        $this->assertTrue($this->getTableLocator()->get('Roles')->get(1)->base);

        $this->put('/api/roles/1.json', ['base' => false]);
        $this->assertResponseOk();
        $this->assertFalse($this->getTableLocator()->get('Roles')->get(1)->base);

        $this->put('/api/roles/1.json', ['base' => true]);
        $this->assertResponseOk();
        $this->delete('/api/roles/1.json');
        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
    }

    public function testLeFormulaireWebDuRoleSocleConserveSeulementBaseModifiable(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->getTableLocator()->get('Roles')->updateAll(['deleted' => null], ['id' => 1]);

        $this->get('/roles/add');
        $this->assertResponseOk();
        $this->assertResponseContains('name="base"');
        $this->assertResponseContains('Rôle socle');

        $this->get('/roles/edit/1');
        $this->assertResponseOk();
        $this->assertResponseContains('name="base"');
        foreach (['code', 'name', 'sort'] as $field) {
            $this->assertResponseRegExp('/<input(?=[^>]*name="' . $field . '")(?=[^>]*readonly)[^>]*>/');
        }
    }

    public function testUnUtilisateurStandardNePeutPasCreerUnRoleSocleParPost(): void
    {
        $this->session(['Auth' => new User(['id' => 2, 'issuperuser' => false, 'role_id' => 1])]);
        $this->enableCsrfToken();
        $this->post('/api/roles.json', [
            'code' => 'SOCLEFORGE', 'name' => 'Socle forgé', 'sort' => 'socle', 'base' => true,
        ]);

        $this->assertResponseCode(HttpStatusCode::HTTP_FORBIDDEN);
        $this->assertSame(
            0,
            $this->getTableLocator()->get('Roles')->find()->where(['code' => 'SOCLEFORGE'])->count(),
        );
    }

    public function testLaGrilleNeRetourneQueLesRolesActifs(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->getTableLocator()->get('Roles')->updateAll(['deleted' => '2026-09-15 12:00:00'], ['id' => 1]);

        $this->get('/api/roles.json');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/"data"\\s*:\\s*\\[\\]/');
    }

    public function testLeFormulaireWebAfficheUnFlashParChampInvalideDuRole(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/roles/add', ['code' => '', 'name' => '', 'sort' => '']);

        $this->assertResponseOk();
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $this->assertTrue($document->loadHTML((string)$this->_response->getBody()));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $toasts = (new DOMXPath($document))->query(
            '//div[@id="flash-container"]/div[@data-flash-type="danger"]',
        );
        $this->assertCount(3, $toasts);
        $this->assertStringContainsString('Champ « Code » : Ce champ est obligatoire.', $toasts[0]->textContent);
        $this->assertStringContainsString('Champ « Libellé » : Ce champ est obligatoire.', $toasts[1]->textContent);
        $this->assertStringContainsString('Champ « Clé de tri » : Ce champ est obligatoire.', $toasts[2]->textContent);
    }

    public function testLApiPresenteLesErreursDeValidationDuRole(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'issuperuser' => true, 'role_id' => 1])]);
        $this->enableCsrfToken();

        $this->post('/api/roles.json', ['code' => '', 'name' => 'Nouveau rôle', 'sort' => 'nouveau']);

        $this->assertResponseCode(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertResponseContains('Champ « Code » :');
        $this->assertResponseContains('"field":"code","label":"Code","reason":');
    }
}
