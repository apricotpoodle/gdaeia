<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Action;

use App\Model\Entity\Applicationform;
use App\Model\Entity\User;
use App\View\Action\ApplicationformsActions;
use App\View\Action\FieldAuthorizationsActions;
use App\View\Action\MenusActions;
use App\View\Action\PermissionsActions;
use App\View\Action\PublicActions;
use App\View\Action\RolesActions;
use App\View\Action\UiAction;
use App\View\Action\UsersActions;
use App\View\Action\ValidationsequencesActions;
use App\View\Action\WorkflowSettingsActions;
use Cake\TestSuite\TestCase;

/** Vérifie le contrat déclaratif des commandes rendues par ActionHelper. */
class DomainActionsTest extends TestCase
{
    /** Vérifie le contrat d'autorisation et de navigation des actions Menus. */
    public function testLesActionsMenusPortentLeurPolicyEtLeurRessource(): void
    {
        $action = MenusActions::roleAccess();

        $this->assertSame('roleAccess', $action->authorizationAction);
        $this->assertSame('Menus', $action->resource);
        $this->assertSame(['action' => 'roleAccess'], $action->url);
    }

    /** Vérifie qu'une action contextuelle Users cible son entité. */
    public function testLesActionsUtilisateursContextuellesPortentLEntiteCible(): void
    {
        $user = new User(['id' => 42]);
        $action = UsersActions::edit($user);

        $this->assertSame('edit', $action->authorizationAction);
        $this->assertSame($user, $action->resource);
        $this->assertSame(['action' => 'edit', 42], $action->url);
    }

    /** Vérifie qu'une suppression est rendue comme une action HTTP POST protégée. */
    public function testLaSuppressionDeDemandeEstUneCommandePostProtegee(): void
    {
        $applicationform = new Applicationform(['id' => 12]);
        $action = ApplicationformsActions::delete($applicationform);

        $this->assertSame(UiAction::TYPE_POST_LINK, $action->type);
        $this->assertSame('delete', $action->authorizationAction);
        $this->assertSame($applicationform, $action->resource);
    }

    /** Vérifie qu'une consultation Applicationforms cible son entité. */
    public function testLaConsultationDeDemandePorteLEntiteCible(): void
    {
        $applicationform = new Applicationform(['id' => 12]);
        $action = ApplicationformsActions::view($applicationform);

        $this->assertSame('view', $action->authorizationAction);
        $this->assertSame($applicationform, $action->resource);
        $this->assertSame(['action' => 'view', 12], $action->url);
    }

    /** Vérifie que l'action PDF est ouverte dans un nouvel onglet et protégée. */
    public function testLePdfDeDemandeEstUneCommandeProtegeeDansUnNouvelOnglet(): void
    {
        $applicationform = new Applicationform(['id' => 12]);
        $action = ApplicationformsActions::viewPdf($applicationform);

        $this->assertSame('viewpdf', $action->authorizationAction);
        $this->assertSame(['action' => 'viewpdf', 12], $action->url);
        $this->assertSame('_blank', $action->options['target']);
    }

    /** Vérifie que la duplication porte la Policy de la DAE source. */
    public function testLaDuplicationDeDemandeEstUneCommandeProtegee(): void
    {
        $applicationform = new Applicationform(['id' => 12]);
        $action = ApplicationformsActions::duplicate($applicationform);

        $this->assertSame(UiAction::TYPE_BUTTON, $action->type);
        $this->assertSame('duplicate', $action->authorizationAction);
        $this->assertSame($applicationform, $action->resource);
    }

    /** Vérifie le contrat de la commande de lancement du cycle de validation. */
    public function testLeLancementDeValidationEstUneCommandeProtegeeDeDomaine(): void
    {
        $applicationform = new Applicationform(['id' => 12]);
        $action = ApplicationformsActions::launchValidation($applicationform);

        $this->assertSame(UiAction::TYPE_BUTTON, $action->type);
        $this->assertSame('launchValidation', $action->authorizationAction);
        $this->assertSame($applicationform, $action->resource);
        $this->assertSame('fa-rocket', $action->icon);
    }

    /** Vérifie le contrat de la commande de remise à zéro du cycle. */
    public function testLaRemiseAZeroDuCycleEstUneCommandeProtegeeDeDomaine(): void
    {
        $applicationform = new Applicationform(['id' => 12]);
        $action = ApplicationformsActions::resetValidation($applicationform);

        $this->assertSame(UiAction::TYPE_BUTTON, $action->type);
        $this->assertSame('resetValidation', $action->authorizationAction);
        $this->assertSame($applicationform, $action->resource);
        $this->assertSame('reset-validation', $action->options['id']);
    }

    /** Vérifie que les retours restent soumis à la Policy de consultation de liste. */
    public function testLesActionsDeRetourDesDomainesRestentSoumisesALaPolicyIndex(): void
    {
        $this->assertSame('index', MenusActions::index()->authorizationAction);
        $this->assertSame('index', UsersActions::index()->authorizationAction);
        $this->assertSame('index', ApplicationformsActions::index()->authorizationAction);
        $this->assertSame('index', FieldAuthorizationsActions::index()->authorizationAction);
        $this->assertSame('index', RolesActions::index()->authorizationAction);
    }

    /** Vérifie le contrat de la commande de création des rôles. */
    public function testLaCreationDeRoleCibleLeDomaineRoles(): void
    {
        $action = RolesActions::add();

        $this->assertSame('add', $action->authorizationAction);
        $this->assertSame('Roles', $action->resource);
        $this->assertSame(['action' => 'add'], $action->url);
    }

    /** Vérifie que la copie de périmètres est une commande protégée et initialement désactivée. */
    public function testLaCopieDesPerimetresPorteLaPolicyDeGestionDesPermissions(): void
    {
        $action = PermissionsActions::copyRoleScopes();

        $this->assertSame(UiAction::TYPE_BUTTON, $action->type);
        $this->assertSame('Copier les périmètres', $action->label);
        $this->assertSame('manage', $action->authorizationAction);
        $this->assertSame('Permissions', $action->resource);
        $this->assertTrue($action->requiresAuthorization);
        $this->assertSame('permissions-copy-role-scopes', $action->options['id']);
        $this->assertTrue($action->options['disabled']);
    }

    /** Vérifie que le raccourci des associations délègue son autorisation à Menus. */
    public function testLAssociationDesRolesAuxMenusCibleLEcranDeMenus(): void
    {
        $action = RolesActions::menuAccess();

        $this->assertSame('roleAccess', $action->authorizationAction);
        $this->assertSame('Menus', $action->resource);
        $this->assertSame(['controller' => 'Menus', 'action' => 'roleAccess'], $action->url);
    }

    /** Vérifie que les actions publiques contournent explicitement les Policies. */
    public function testLesActionsPubliquesNeDemandentPasDAutorisation(): void
    {
        $this->assertFalse(PublicActions::home()->requiresAuthorization);
        $this->assertFalse(PublicActions::forgotPassword()->requiresAuthorization);
        $this->assertFalse(PublicActions::login()->requiresAuthorization);
    }

    /** Vérifie que la navigation du paramétrage global porte la Policy du domaine. */
    public function testLaNavigationDuParametrageGlobalEstUneCommandeProtegee(): void
    {
        $action = WorkflowSettingsActions::validationSequences();

        $this->assertSame('index', $action->authorizationAction);
        $this->assertSame('WorkflowSettings', $action->resource);
        $this->assertSame(['controller' => 'Validationsequences', 'action' => 'index'], $action->url);
    }

    /** Vérifie que les séquences donnent accès au paramétrage global via une commande protégée. */
    public function testLeRaccourciDesSequencesCibleLeParametrageGlobal(): void
    {
        $action = ValidationsequencesActions::workflowSettings();

        $this->assertSame('index', $action->authorizationAction);
        $this->assertSame('Validationsequences', $action->resource);
        $this->assertSame(['controller' => 'WorkflowSettings', 'action' => 'index'], $action->url);
    }
}
