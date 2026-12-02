<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpStatusCode;
use App\Log\EmailLoggerTrait;
use App\Mailer\UserMailer;
use App\Model\Entity\User;
use App\Model\Entity\UserDepartment;
use App\Service\Security\FieldAuthorizationService;
use App\Service\UserDepartmentAuthorizationService;
use App\Service\UserRoleAuthorizationService;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\Log\Log;
use DateTime;
use Exception;

/**
 * Class UsersController (Web)
 *
 * Contrôleur d'interface utilisateur pour la gestion des entités User.
 * A pour responsabilité la livraison des vues HTML et la gestion des formulaires.
 *
 * @package App\Controller
 * @property \App\Model\Table\UsersTable $Users
 */
class UsersController extends AppController
{
    use EmailLoggerTrait;

    private UserDepartmentAuthorizationService $userDepartmentAuthorization;
    private UserRoleAuthorizationService $userRoleAuthorization;

    /** @inheritDoc */
    public function initialize(): void
    {
        parent::initialize();
        $this->userDepartmentAuthorization = new UserDepartmentAuthorizationService();
        $this->userRoleAuthorization = new UserRoleAuthorizationService();
    }

    /** @inheritDoc */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        $this->Authentication->allowUnauthenticated(['login', 'register', 'verify', 'forgotPassword', 'resetPassword']);
        $this->Authorization->skipAuthorization();
    }

    /**
     * Action Login (GET/POST /users/login)
     *
     * @return \Cake\Http\Response|null Redirection ou rendu du formulaire.
     */
    public function login(): ?Response
    {
        if ($this->request->getQuery('session_expired') === '1') {
            $this->Flash->error(__('Votre session a expiré. Veuillez vous reconnecter.'));
        }

        $result = $this->Authentication->getResult();

        if ($result && $result->isValid()) {
            return $this->redirect($this->getPostAuthenticationRedirect());
        }

        if ($this->request->is('post') && !$result?->isValid()) {
            $this->Flash->error(__('Identifiant ou mot de passe invalide.'));
        }

        return null;
    }

    /**
     * Détermine une destination applicable après une authentification réussie.
     *
     * Le composant Authentication valide déjà le caractère local de l'URL.
     * Les routes dont le sens dépend d'un état de session sont ensuite
     * remplacées par une destination sûre lorsque cet état est absent.
     *
     * @return string URL locale de destination.
     */
    private function getPostAuthenticationRedirect(): string
    {
        $target = $this->Authentication->getLoginRedirect() ?? '/users/index';
        $path = parse_url($target, PHP_URL_PATH);

        if ($path === '/users/revert_identity' && !$this->Authentication->isImpersonating()) {
            return '/users/index';
        }

        return $target;
    }

    /**
     * Action Logout (GET /users/logout)
     *
     * @return \Cake\Http\Response Redirection vers la page de connexion.
     */
    public function logout(): Response
    {
        $this->Authentication->logout();

        return $this->redirect(['controller' => 'Users', 'action' => 'login']) ?? $this->response;
    }

    /**
     * Action Index (GET /users)
     * Rend le gabarit HTML contenant la grille Tabulator.
     *
     * @return void
     */
    public function index(): void
    {
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'index');
        $this->set('canBulkDepartments', $this->Authorization->can($this->Users->newEmptyEntity(), 'associate'));
    }

    /**
     * Action Bulk Departments (GET /users/bulk-departments)
     *
     * Affiche l'interface de sélection groupée. Les données et l'écriture sont
     * déléguées à l'API afin de préserver la séparation Web/API.
     *
     * @return void
     */
    public function bulkDepartments(): void
    {
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'associate');

        $fieldSchema = $this->fieldAuthorizationSchema('Users');
        $this->set('canEditDepartments', ($fieldSchema['user_departments'] ?? 'EDIT') === 'EDIT');
    }

    /**
     * Action View (GET /users/view/{id})
     * Affiche le profil détaillé d'un utilisateur et ses départements rattachés.
     *
     * @param string $id Identifiant de l'utilisateur.
     * @return void
     */
    public function view(string $id): void
    {
        $user = $this->Users->get($id, contain: [
            'Roles',
            'UserDepartments' => ['Departments'],
        ]);
        /** @var \App\Model\Entity\User $user */

        $this->Authorization->authorize($user, 'view');

        $identity = $this->request->getAttribute('identity');
        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        $authService = new FieldAuthorizationService();
        $fieldSchema = $authService->getFieldSchema($identity, 'Users');

        // Récupération de l'arborescence des départements selon le périmètre de l'opérateur
        /** @var \App\Model\Table\DepartmentsTable $departmentsTable */
        $departmentsTable = $this->fetchTable('Departments');
        $departmentsTree = $departmentsTable->findTreeSelectFormat($currentUser);

        // Extraction des identifiants des départements rattachés sous forme d'IDs numériques
        $selectedDepartmentIds = [];
        if (!empty($user->user_departments)) {
            foreach ($user->user_departments as $userDept) {
                $selectedDepartmentIds[] = (int)$userDept->get(UserDepartment::FIELD_DEPARTMENT_ID);
            }
        }

        $this->set(compact('user', 'fieldSchema', 'departmentsTree', 'selectedDepartmentIds'));
    }

    /**
     * Action Add (GET/POST /users/add)
     * Création d'un utilisateur et association avec son périmètre de départements.
     *
     * @return \Cake\Http\Response|null Redirection en cas de succès ou rendu du formulaire.
     */

    /**
     * Action Add (GET/POST /users/add)
     * Création d'un utilisateur et association avec son périmètre de départements.
     *
     * @return \Cake\Http\Response|null Redirection en cas de succès ou rendu du formulaire.
     */
    public function add(): ?Response
    {
        $user = $this->Users->newEmptyEntity();
        $before = clone $user;
        $beforeDepartmentIds = $this->userDepartmentAuthorization->snapshotDepartmentIds($user);
        $this->Authorization->authorize($user, 'add');

        if ($this->request->is('post')) {
            $rawParams = $this->request->getData();

            // 💡 FIX : Garantit que la clé user_departments est un tableau (même vide)
            if (!isset($rawParams['user_departments']) || $rawParams['user_departments'] === '') {
                $rawParams['user_departments'] = [];
            }

            $user = $this->Users->patchEntity($user, $this->authorizedRequestData('Users', $rawParams), [
                'associated' => ['UserDepartments'],
            ]);
            /** @var \App\Model\Entity\User $user */

            $operator = $this->request->getAttribute('identity')->getOriginalData();
            $this->userDepartmentAuthorization->assertMutationAllowed(
                $operator,
                $beforeDepartmentIds,
                $user,
            );
            if ($this->userDepartmentAuthorization->hasAssociationChanges($beforeDepartmentIds, $user)) {
                $this->Authorization->authorize($user, 'associate');
            }
            $this->userRoleAuthorization->assertMutationAllowed(
                $operator,
                $before,
                $user,
            );
            $this->Authorization->authorize($user, 'changeRole');

            if ($this->Users->save($user)) {
                $this->Flash->success(__('L\'utilisateur a été créé avec succès.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->flashValidationErrors($user, 'Users');
        }

        $identity = $this->request->getAttribute('identity');
        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        $fieldSchema = $this->fieldAuthorizationSchema('Users');

        // Récupération de la liste des rôles applicatifs
        $roles = $this->Users->Roles->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Roles.name' => 'ASC'])
            ->toArray();
        $allowedRoleIds = $this->userRoleAuthorization->allowedRoleIds($currentUser);
        if ($allowedRoleIds !== null) {
            $roles = $this->Users->Roles->find('list', keyField: 'id', valueField: 'name')
                ->where(['Roles.id IN' => $allowedRoleIds])
                ->orderBy(['Roles.name' => 'ASC'])
                ->toArray();
        }

        // Récupération de l'arborescence des départements autorisés
        /** @var \App\Model\Table\DepartmentsTable $departmentsTable */
        $departmentsTable = $this->fetchTable('Departments');
        $departmentsTree = $departmentsTable->findTreeSelectFormat($currentUser);
        $selectedDepartmentIds = []; // Vide par défaut lors d'une création

        $this->set(compact('user', 'roles', 'fieldSchema', 'departmentsTree', 'selectedDepartmentIds'));

        return null;
    }

    /**
     * Action Edit (GET/POST /users/edit/{id})
     * Modification d'un utilisateur et mise à jour de ses départements rattachés.
     *
     * @param string $id Identifiant de l'utilisateur.
     * @return \Cake\Http\Response|null Redirection en cas de succès ou rendu du formulaire.
     */
    public function edit(string $id): ?Response
    {
        $user = $this->Users->get($id, contain: ['UserDepartments']);
        $this->Authorization->authorize($user, 'edit');
        $before = clone $user;
        $beforeDepartmentIds = $this->userDepartmentAuthorization->snapshotDepartmentIds($user);

        if ($this->request->is(['post', 'put', 'patch'])) {
            $rawParams = $this->request->getData();

            // ==============================================================
            // 🛠️ DÉBUT DES LOGS D'ANALYSE (CONTROLEUR WEB)
            // ==============================================================
            Log::debug("========== EDITION USER (WEB) #{$id} ==========");
            Log::debug(
                "1. [HTTP POST] Données brutes reçues pour user_departments : \n"
                . print_r($rawParams['user_departments'] ?? 'CLÉ ABSENTE', true),
            );

            if (
                array_key_exists(User::FIELD_USER_DEPARTMENTS, $rawParams)
                && ($rawParams[User::FIELD_USER_DEPARTMENTS] === null
                    || $rawParams[User::FIELD_USER_DEPARTMENTS] === '')
            ) {
                $rawParams['user_departments'] = [];
            }

            $user = $this->Users->patchEntity($user, $this->authorizedRequestData('Users', $rawParams), [
                'associated' => ['UserDepartments'],
            ]);
            /** @var \App\Model\Entity\User $user */

            $operator = $this->request->getAttribute('identity')->getOriginalData();
            $this->userDepartmentAuthorization->assertMutationAllowed($operator, $beforeDepartmentIds, $user);
            if ($this->userDepartmentAuthorization->hasAssociationChanges($beforeDepartmentIds, $user)) {
                $this->Authorization->authorize($user, 'associate');
            }
            $this->userRoleAuthorization->assertMutationAllowed($operator, $before, $user);
            if (
                $before->get(User::FIELD_ROLE_ID) !== $user->get(User::FIELD_ROLE_ID)
                || (bool)$before->get(User::FIELD_ISSUPERUSER)
                    !== (bool)$user->get(User::FIELD_ISSUPERUSER)
            ) {
                $this->Authorization->authorize($user, 'changeRole');
            }

            Log::debug(
                "2. [ORM PATCH] Entité après hydratation (Que contient-elle ?) : \n"
                . print_r($user->user_departments, true),
            );

            if ($user->hasErrors()) {
                Log::error(
                    "🚨 [ORM ERRORS] L'entité User refuse l'enregistrement : \n"
                    . print_r($user->getErrors(), true),
                );
            }
            $this->Authorization->authorize($user, 'edit');
            if ($this->Users->save($user)) {
                Log::debug('3. [ORM SAVE] Sauvegarde réussie en Base de données !');
                Log::debug("=========================================\n");
                $this->Flash->success(__('L\'utilisateur #{0} a été mis à jour avec succès.', $user->id));

                return $this->redirect(['action' => 'index']);
            }

            Log::error('3. [ORM SAVE] Sauvegarde ÉCHOUÉE !');
            Log::debug("=========================================\n");
            // ==============================================================
            // 🛠️ FIN DES LOGS D'ANALYSE
            // ==============================================================

            $this->flashValidationErrors($user, 'Users');
        }

        $identity = $this->request->getAttribute('identity');
        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        $fieldSchema = $this->fieldAuthorizationSchema('Users');

        $roles = $this->Users->Roles->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Roles.name' => 'ASC'])
            ->toArray();
        $allowedRoleIds = $this->userRoleAuthorization->allowedRoleIds($currentUser);
        if ($allowedRoleIds !== null) {
            $roles = $this->Users->Roles->find('list', keyField: 'id', valueField: 'name')
                ->where(['Roles.id IN' => $allowedRoleIds])
                ->orderBy(['Roles.name' => 'ASC'])
                ->toArray();
        }

        // Arborescence complète disponible pour l'opérateur
        /** @var \App\Model\Table\DepartmentsTable $departmentsTable */
        $departmentsTable = $this->fetchTable('Departments');
        $departmentsTree = $departmentsTable->findTreeSelectFormat($currentUser);

        // Extraction des identifiants des départements déjà associés au format typé int
        $selectedDepartmentIds = [];
        if (!empty($user->user_departments)) {
            foreach ($user->user_departments as $userDept) {
                $selectedDepartmentIds[] = (int)$userDept->get(UserDepartment::FIELD_DEPARTMENT_ID);
            }
        }

        $this->set(compact('user', 'roles', 'fieldSchema', 'departmentsTree', 'selectedDepartmentIds'));

        return null;
    }

    /**
     * Action Delete Hybride (POST/DELETE /users/delete/{id})
     *
     * @param string|null $id Identifiant de l'utilisateur.
     * @return \Cake\Http\Response|null Redirection ou payload JSON.
     */
    public function delete(?string $id = null): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);

        $user = $this->Users->get($id);
        /** @var \App\Model\Entity\User $user */
        $this->Authorization->authorize($user, 'delete');

        $success = false;
        try {
            if ($user->get(User::FIELD_ISSUPERUSER)) {
                throw new Exception(__('Action interdite : Impossible de supprimer un compte Super Administrateur.'));
            }

            if ($this->Users->delete($user)) {
                $message = __('L\'utilisateur {0} a été supprimé avec succès.', $user->get(User::FIELD_EMAIL));
                $success = true;
            } else {
                throw new Exception(__('L\'ORM a refusé la suppression de l\'enregistrement.'));
            }
        } catch (Exception $e) {
            $message = $e->getMessage();
        }

        if ($this->request->is('ajax') || $this->request->accepts('application/json')) {
            return $this->response
                ->withType('application/json')
                ->withStatus($success ? HttpStatusCode::HTTP_OK : HttpStatusCode::HTTP_BAD_REQUEST)
                ->withStringBody((string)json_encode([
                    'success' => $success,
                    'message' => $message,
                ]));
        }

        if ($success) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Action Forgot Password (GET/POST)
     * Envoie un jeton de réinitialisation par courriel.
     *
     * @return \Cake\Http\Response|null
     */
    public function forgotPassword(): ?Response
    {
        if ($this->request->is('post')) {
            $email = $this->request->getData('email');

            /** @var \App\Model\Entity\User|null $user */
            $user = $this->Users->find()->where(['email' => $email])->first();

            if ($user !== null) {
                $token = bin2hex(random_bytes(32));

                $user->set('token', $token);
                $user->set('token_expires', new DateTime('+1 hour'));

                if ($this->Users->save($user)) {
                    $this->traceEmail("Lien de récupération généré pour {$email} : /users/reset-password/{$token}");

                    $mailer = new UserMailer();
                    $mailer->safeSend('forgotPassword', [$user]);
                }
            }

            $this->Flash->success(__(
                'Si cette adresse existe dans notre système, un email de réinitialisation vous a été envoyé.',
            ));

            return $this->redirect(['action' => 'login']);
        }

        return null;
    }

    /**
     * Action Reset Password (GET/POST)
     * Saisie du nouveau mot de passe avec jeton à usage unique.
     *
     * @param string|null $token Jeton de sécurité.
     * @return \Cake\Http\Response|null
     */
    public function resetPassword(?string $token = null): ?Response
    {
        $this->Authorization->skipAuthorization();

        if (empty($token)) {
            $this->Flash->error(__('Jeton de récupération invalide ou manquant.'));

            return $this->redirect(['action' => 'login']);
        }

        /** @var \App\Model\Entity\User|null $user */
        $user = $this->Users->find()
            ->where([
                'token' => $token,
                'token_expires >' => new DateTime(),
            ])
            ->first();

        if ($user === null) {
            $this->Flash->error(__('Ce lien de récupération a expiré ou est invalide.'));

            return $this->redirect(['action' => 'login']);
        }

        if ($this->request->is(['post', 'put'])) {
            $user = $this->Users->patchEntity($user, $this->request->getData());
            $user->set('token', null);
            $user->set('token_expires', null);

            if ($this->Users->save($user)) {
                $this->Flash->success(__('Votre mot de passe a été modifié avec succès. Veuillez vous connecter.'));

                return $this->redirect(['action' => 'login']);
            }
            $this->flashValidationErrors($user, 'Users');
        }

        $this->set(compact('token'));

        return null;
    }

    /**
     * Usurpation d'identité (Impersonate)
     *
     * @param string|null $id Identifiant de l'utilisateur cible.
     * @return \Cake\Http\Response|null
     */
    public function impersonate(?string $id = null): ?Response
    {
        // 1. Verrou : Interdiction d'usurper une identité si l'on est DÉJÀ en train d'en incarner une
        if ($this->Authentication->isImpersonating()) {
            $this->Flash->error(__(
                'Vous êtes déjà en mode usurpation d\'identité. Veuillez revenir à votre session '
                . 'd\'origine avant de réitérer.',
            ));

            return $this->redirect(['action' => 'index']);
        }

        /** @var \App\Model\Entity\User $targetUser */
        $targetUser = $this->Users->get($id);
        $this->Authorization->authorize($targetUser, 'impersonate');

        /** @var \Authentication\IdentityInterface $currentIdentity */
        $currentIdentity = $this->Authentication->getIdentity();

        // Injection des métadonnées d'impersonation sur l'entité cible
        $targetUser->set('is_impersonating', true);
        $targetUser->set('original_admin_id', $currentIdentity->getIdentifier());

        $this->Authentication->impersonate($targetUser);

        $this->Flash->success(__('Vous êtes maintenant connecté en tant que {0}', $targetUser->display_name));

        return $this->redirect('/');
    }

    /**
     * Annulation de l'usurpation d'identité
     *
     * @return \Cake\Http\Response|null
     */
    public function revertIdentity(): ?Response
    {
        $this->Authorization->skipAuthorization();
        // Une URL mémorisée avant la connexion peut revenir ici sans usurpation active.
        if (!$this->Authentication->isImpersonating()) {
            return $this->redirect(['action' => 'index']);
        }

        $this->Authentication->stopImpersonating();

        return $this->redirect(['action' => 'index']);
    }
}
