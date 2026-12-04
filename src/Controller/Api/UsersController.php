<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Model\Entity\User;
use App\Service\DataGrid\TabulatorAdapter;
use App\Service\Security\FieldAuthorizationService;
use App\Service\UserDepartmentAuthorizationService;
use App\Service\UserRoleAuthorizationService;
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InternalErrorException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Exception\UnprocessableContentException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use DomainException;
use PDOException;
use stdClass;

/**
 * Class UsersController (API)
 *
 * Contrôleur dédié à l'exposition des données Utilisateurs au format JSON.
 *
 * @package App\Controller\Api
 * @property \App\Model\Table\UsersTable $Users
 */
class UsersController extends AppController
{
    private UserDepartmentAuthorizationService $userDepartmentAuthorization;
    private UserRoleAuthorizationService $userRoleAuthorization;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setClassName('Json');
        $this->userDepartmentAuthorization = new UserDepartmentAuthorizationService();
        $this->userRoleAuthorization = new UserRoleAuthorizationService();
    }

    /** @inheritDoc */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }

    /**
     * Endpoint : GET /api/users/get-form-schema.json
     * Fournit les permissions sur les champs, les rôles, et l'arborescence des départements autorisés.
     *
     * @return void
     */
    public function getFormSchema(): void
    {
        $this->request->allowMethod(['get']);

        $service = new FieldAuthorizationService();
        $identity = $this->request->getAttribute('identity');

        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        // Schéma ACL des champs
        $schema = $service->getFieldSchema($identity, 'Users');

        // Liste des rôles
        $rolesTable = TableRegistry::getTableLocator()->get('Roles');
        $roles = $rolesTable->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Roles.name' => 'ASC'])
            ->toArray();
        $allowedRoleIds = $this->userRoleAuthorization->allowedRoleIds($currentUser);
        if ($allowedRoleIds !== null) {
            $roles = $rolesTable->find('list', keyField: 'id', valueField: 'name')
                ->where(['Roles.id IN' => $allowedRoleIds])
                ->orderBy(['Roles.name' => 'ASC'])
                ->toArray();
        }

        // Arborescence filtrée par périmètre opérateur
        /** @var \App\Model\Table\DepartmentsTable $departmentsTable */
        $departmentsTable = TableRegistry::getTableLocator()->get('Departments');
        $departments = $departmentsTable->findTreeSelectFormat($currentUser);

        $this->set(compact('schema', 'roles', 'departments'));
        $this->viewBuilder()->setOption('serialize', ['schema', 'roles', 'departments']);
    }

    /**
     * Endpoint : POST /api/users/add.json
     * Traite l'ajout d'un utilisateur et gère l'association de ses départements.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $this->request->allowMethod(['post']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'add');

        $before = $this->Users->newEmptyEntity();
        $beforeDepartmentIds = $this->userDepartmentAuthorization->snapshotDepartmentIds($before);
        $user = clone $before;
        $rawParams = $this->request->getData();

        // 💡 FIX : Maintien du tableau user_departments s'il est transmis
        if (!isset($rawParams['user_departments']) || $rawParams['user_departments'] === '') {
            $rawParams['user_departments'] = [];
        }

        $filteredData = $this->authorizedRequestData('Users', $rawParams);

        $user = $this->Users->patchEntity($user, $filteredData, [
            'associated' => ['UserDepartments'],
        ]);
        /** @var \App\Model\Entity\User $user */

        $operator = $this->request->getAttribute('identity')->getOriginalData();
        $this->userDepartmentAuthorization->assertMutationAllowed($operator, $beforeDepartmentIds, $user);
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
            return $this->response->withType('application/json')
                ->withStringBody((string)json_encode(['success' => true, 'id' => $user->id]));
        }

        return $this->validationErrorResponse($user, 'Users');
    }

    /**
     * Permute les noms des comptes sélectionnés via POST /api/users/swap-names.json.
     *
     * @return \Cake\Http\Response Réponse JSON avec le nombre de comptes traités.
     */
    public function swapNames(): Response
    {
        $this->request->allowMethod(['post']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'swapNames');

        // Le parseur global convertit aussi les objets JSON à clés numériques en tableaux PHP.
        $payload = json_decode((string)$this->request->getBody());

        try {
            $count = $this->Users->swapNames($payload instanceof stdClass ? $payload->user_ids ?? null : null);
        } catch (DomainException $exception) {
            $selection = $this->Users->newEmptyEntity()->setError('user_ids', $exception->getMessage());

            return $this->validationErrorResponse($selection, 'Users');
        } catch (PersistenceFailedException $exception) {
            return $this->validationErrorResponse($exception->getEntity(), 'Users');
        } catch (PDOException $exception) {
            throw new InternalErrorException(__('Impossible de permuter les noms des utilisateurs.'), null, $exception);
        }

        return $this->response->withType('application/json')->withStringBody((string)json_encode([
            'success' => true,
            'message' => __('Les noms des utilisateurs sélectionnés ont été permutés.'),
            'users_count' => $count,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Endpoint : PUT/PATCH /api/users/edit/{id}.json
     *
     * @param string $id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'put', 'patch']);

        $user = $this->Users->get($id, contain: ['UserDepartments']);
        $this->Authorization->authorize($user, 'edit');
        $before = clone $user;
        $beforeDepartmentIds = $this->userDepartmentAuthorization->snapshotDepartmentIds($user);

        $rawParams = $this->request->getData();
        // ==============================================================
        // 🛠️ DÉBUT DES LOGS D'ANALYSE
        // ==============================================================
        Log::debug("========== EDITION USER #{$id} ==========");
        Log::debug(
            "1. [HTTP POST] Données brutes reçues pour user_departments : \n"
            . print_r($rawParams['user_departments'] ?? 'CLÉ ABSENTE', true),
        );

        // 💡 FIX : Forcer la présence du tableau vide si tous les départements ont été décochés
        if (
            array_key_exists(User::FIELD_USER_DEPARTMENTS, $rawParams)
            && ($rawParams[User::FIELD_USER_DEPARTMENTS] === null
                || $rawParams[User::FIELD_USER_DEPARTMENTS] === '')
        ) {
            $rawParams['user_departments'] = [];
        }

        $filteredData = $this->authorizedRequestData('Users', $rawParams);
        Log::debug(
            "2. [SECURITY SERVICE] Données après filtrage : \n"
            . print_r($filteredData['user_departments'] ?? 'PURGÉ PAR LE SERVICE', true),
        );

        $user = $this->Users->patchEntity($user, $filteredData, [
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

        // if ($this->Users->save($user)) {
        //     return $this->response->withType('application/json')
        //         ->withStringBody(json_encode(['success' => true]));
        // }

        Log::debug(
            "3. [ORM PATCH] Entité après hydratation (Que contient-elle ?) : \n"
            . print_r($user->user_departments, true),
        );

        if ($user->hasErrors()) {
            Log::error(
                "🚨 [ORM ERRORS] L'entité User refuse l'enregistrement pour les raisons suivantes : \n"
                . print_r($user->getErrors(), true),
            );
        }

        $this->Authorization->authorize($user, 'edit');
        if ($this->Users->save($user)) {
            Log::debug('4. [ORM SAVE] Sauvegarde réussie en Base de données !');
            Log::debug("=========================================\n");

            return $this->response->withType('application/json')
                ->withStringBody((string)json_encode(['success' => true]));
        }

        Log::error('4. [ORM SAVE] Sauvegarde ÉCHOUÉE !');
        Log::debug("=========================================\n");
        // ==============================================================
        // 🛠️ FIN DES LOGS D'ANALYSE
        // ==============================================================
        return $this->validationErrorResponse($user, 'Users');
    }

    /**
     * Endpoint : POST /api/users/bulk-departments.json
     *
     * Ajoute un même périmètre explicite de départements à plusieurs utilisateurs.
     * Les identifiants transmis correspondent à l'état effectif de TreeSelectAdapter :
     * lorsqu'un parent est coché, ses descendants font déjà partie de cette liste.
     *
     * @return \Cake\Http\Response
     */
    public function bulkDepartments(): Response
    {
        $this->request->allowMethod(['post']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'associate');

        $rawParams = $this->request->getData();
        $userIds = $this->normalizePositiveIntegerList($rawParams['user_ids'] ?? null, 'user_ids');
        $associationMode = $rawParams['association_mode'] ?? 'add';
        if (!is_string($associationMode) || !in_array($associationMode, ['add', 'replace'], true)) {
            throw new BadRequestException(__('Le mode d’association est invalide.'));
        }
        $departmentIds = $this->normalizePositiveIntegerList(
            $rawParams['department_ids'] ?? null,
            'department_ids',
            $associationMode === 'replace',
        );

        $identity = $this->request->getAttribute('identity');
        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $identity->getOriginalData();

        $authService = new FieldAuthorizationService();
        $fieldSchema = $authService->getFieldSchema($identity, 'Users');
        if (($fieldSchema['user_departments'] ?? 'EDIT') !== 'EDIT') {
            throw new ForbiddenException(__(
                'Vous ne disposez pas du droit de modifier les périmètres organisationnels.',
            ));
        }

        $targetUsers = $this->Users->find('manageableTo', user: $currentUser)
            ->where(['Users.id IN' => $userIds])
            ->all()
            ->toList();

        if (count($targetUsers) !== count($userIds)) {
            throw new ForbiddenException(__('Au moins un utilisateur ciblé est hors de votre périmètre.'));
        }
        foreach ($targetUsers as $targetUser) {
            $this->Authorization->authorize($targetUser, 'edit');
        }

        $this->userDepartmentAuthorization->assertDepartmentIdsAllowed($currentUser, $departmentIds);

        /** @var \App\Model\Table\UserDepartmentsTable $userDepartments */
        $userDepartments = $this->fetchTable('UserDepartments');
        $createdCount = $userDepartments->getConnection()->transactional(function () use (
            $userDepartments,
            $userIds,
            $departmentIds,
            $associationMode,
        ): int {
            if ($associationMode === 'replace') {
                return $userDepartments->replaceAssociationsForUsers($userIds, $departmentIds);
            }

            return $userDepartments->addMissingAssociations($userIds, $departmentIds);
        });

        return $this->response->withType('application/json')
            ->withStringBody((string)json_encode([
                'success' => true,
                'users_count' => count($userIds),
                'departments_count' => count($departmentIds),
                'associations_created' => $createdCount,
                'association_mode' => $associationMode,
            ]));
    }

    /** Retourne l'arbre des départements administrables dans l'écran d'association. */
    public function bulkDepartmentsTree(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'associate');

        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $this->request->getAttribute('identity')->getOriginalData();
        $departments = $this->fetchTable('Departments')->find('treeThreadedVisibleTo', user: $currentUser)
            ->all();

        $this->set('data', $departments);
        $this->viewBuilder()->setOption('serialize', ['data']);
    }

    /** Retourne les utilisateurs administrables non associés à la sélection éventuelle. */
    public function bulkDepartmentsUsers(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'associate');

        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $this->request->getAttribute('identity')->getOriginalData();
        $selectedDepartmentIds = $this->request->getQuery('department_ids');
        $users = is_array($selectedDepartmentIds)
            ? $this->Users->find(
                'notAssociatedWithDepartments',
                departmentIds: $this->resolveAuthorizedDepartmentIds($selectedDepartmentIds, $currentUser),
                user: $currentUser,
            )
            : $this->Users->find('associationVisibleTo', user: $currentUser);
        $this->renderBulkDepartmentUsers($users
            ->contain(['Roles'])
            ->orderBy(['Users.lastname' => 'ASC', 'Users.firstname' => 'ASC']), $currentUser);
    }

    /** Retourne les utilisateurs associés à tous les départements sélectionnés. */
    public function bulkDepartmentsAssignedUsers(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'associate');

        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $this->request->getAttribute('identity')->getOriginalData();
        $selectedDepartmentIds = $this->request->getQuery('department_ids');
        $users = is_array($selectedDepartmentIds)
            ? $this->Users->find(
                'associatedWithDepartments',
                departmentIds: $this->resolveAuthorizedDepartmentIds($selectedDepartmentIds, $currentUser),
                user: $currentUser,
            )
            : $this->Users->find('associationVisibleTo', user: $currentUser)->where(['Users.id IS' => null]);
        $this->renderBulkDepartmentUsers($users
            ->contain(['Roles'])
            ->orderBy(['Users.lastname' => 'ASC', 'Users.firstname' => 'ASC']), $currentUser);
    }

    /** Associe un utilisateur à tous les départements sélectionnés. */
    public function assignBulkDepartments(): Response
    {
        return $this->updateBulkDepartmentAccess(false);
    }

    /** Retire un utilisateur de tous les départements sélectionnés. */
    public function unassignBulkDepartments(): Response
    {
        return $this->updateBulkDepartmentAccess(true);
    }

    /**
     * Méthode Index (GET /api/users.json)
     *
     * @return void
     */
    public function index(): void
    {
        $this->request->allowMethod(['get']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'index');

        $adapter = new TabulatorAdapter();
        $queryParams = $this->request->getQueryParams();

        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $this->request->getAttribute('identity')->getOriginalData();

        $query = $this->Users->find('visibleTo', user: $currentUser)
            ->contain(['Roles', 'UserDepartments' => ['Departments']]);

        $query = $adapter->adaptRequest(
            $this->request,
            $query,
            filterResolvers: [
                User::FIELD_ISSUPERUSER => static function (mixed $value): array {
                    if ($value === true || $value === 'true') {
                        $normalizedValue = true;
                    } elseif ($value === false || $value === 'false') {
                        $normalizedValue = false;
                    } else {
                        throw new UnprocessableContentException(
                            __('La valeur du filtre « Admin. » doit être « true » ou « false ».'),
                        );
                    }

                    return ['Users.' . User::FIELD_ISSUPERUSER, $normalizedValue, '='];
                },
            ],
        );

        try {
            $paginatedData = $this->paginate($query, [
                'limit' => (int)($queryParams['size'] ?? 40),
                'page' => (int)($queryParams['page'] ?? 1),
            ]);
        } catch (NotFoundException $e) {
            $this->request = $this->request->withQueryParams(array_merge($queryParams, ['page' => 1]));
            $paginatedData = $this->paginate($query, [
                'limit' => (int)($queryParams['size'] ?? 40),
                'page' => 1,
            ]);
        }
        // 2. Détermination dynamique des actions supplémentaires selon le mode d'impersonation
        $extraActions = [];
        if (!$this->Authentication->isImpersonating()) {
            $extraActions[] = 'impersonate';
        }
        $manageableIds = $this->manageableUserIds($currentUser);
        $baseRightsFormatter = $this->createGridRightsFormatter($extraActions);
        $rightsFormatter = static function (User $user) use ($baseRightsFormatter, $manageableIds): array {
            $manageable = in_array((int)$user->get(User::FIELD_ID), $manageableIds, true);
            $user->set('is_manageable', $manageable);
            $user->set(
                'read_only_message',
                $manageable
                    ? null
                    : __('Utilisateur visible mais non gérable : consultation uniquement.'),
            );
            /** @var array{actions: array<string, bool>, columns: array<string, bool>} $rights */
            $rights = $baseRightsFormatter($user);
            if (!$manageable) {
                $rights['actions']['edit'] = false;
                $rights['actions']['delete'] = false;
            }

            return $rights;
        };
        $output = $adapter->adaptResponse($paginatedData, $rightsFormatter);

        $this->set($output);
        $this->viewBuilder()->setOption('serialize', array_keys($output));
    }

    /**
     * Valide une liste d'identifiants entiers positifs et élimine ses doublons.
     *
     * @param mixed $values Valeur brute issue du corps JSON.
     * @param string $field Nom du champ à afficher en cas d'erreur.
     * @param bool $allowEmpty Autorise une liste vide, uniquement pour une suppression explicite par remplacement.
     * @return list<int>
     * @throws \Cake\Http\Exception\BadRequestException Si le format est invalide.
     */
    private function normalizePositiveIntegerList(mixed $values, string $field, bool $allowEmpty = false): array
    {
        if (!is_array($values) || (!$allowEmpty && $values === [])) {
            throw new BadRequestException(__('Le champ « {0} » doit être une liste non vide d’identifiants.', $field));
        }

        $normalized = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || (int)$value < 1) {
                throw new BadRequestException(__('Le champ « {0} » contient un identifiant invalide.', $field));
            }
            $normalized[(int)$value] = (int)$value;
        }

        return array_values($normalized);
    }

    /**
     * Valide le périmètre et applique une mutation atomique d'association.
     *
     * @param bool $remove True pour retirer les associations, false pour les créer.
     * @return \Cake\Http\Response
     */
    private function updateBulkDepartmentAccess(bool $remove): Response
    {
        $this->request->allowMethod(['post']);
        $this->Authorization->authorize($this->Users->newEmptyEntity(), 'associate');

        /** @var \App\Model\Entity\User $currentUser */
        $currentUser = $this->request->getAttribute('identity')->getOriginalData();
        $selectedDepartmentIds = $this->resolveAuthorizedDepartmentIds(
            $this->request->getData('department_ids'),
            $currentUser,
        );
        $departmentIds = $this->resolveSelectedDepartmentAndDescendantIds($selectedDepartmentIds, $currentUser);
        $userId = $this->normalizePositiveIntegerList([$this->request->getData('user_id')], 'user_id')[0];
        $targetUser = $this->Users->find('manageableTo', user: $currentUser)
            ->where(['Users.id' => $userId])
            ->first();
        if ($targetUser === null) {
            throw new ForbiddenException(__('L’utilisateur ciblé est hors de votre périmètre.'));
        }
        $this->Authorization->authorize($targetUser, 'edit');

        /** @var \App\Model\Table\UserDepartmentsTable $userDepartments */
        $userDepartments = $this->fetchTable('UserDepartments');
        $count = $userDepartments->getConnection()->transactional(function () use (
            $userDepartments,
            $userId,
            $departmentIds,
            $remove,
        ): int {
            return $remove
                ? $userDepartments->removeAssociationsForUser($userId, $departmentIds)
                : $userDepartments->addMissingAssociations([$userId], $departmentIds);
        });

        return $this->response->withType('application/json')->withStringBody((string)json_encode([
            'success' => true,
            $remove ? 'associations_deleted' : 'associations_created' => $count,
        ]));
    }

    /**
     * Applique le protocole Tabulator aux listes d'utilisateurs de l'association.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Utilisateurs déjà filtrés par le finder métier.
     * @return void
     */
    private function renderBulkDepartmentUsers(SelectQuery $query, User $operator): void
    {
        $adapter = new TabulatorAdapter();
        $query = $adapter->adaptRequest($this->request, $query);
        $queryParams = $this->request->getQueryParams();

        try {
            $users = $this->paginate($query, [
                'limit' => (int)($queryParams['size'] ?? 40),
                'page' => (int)($queryParams['page'] ?? 1),
            ]);
        } catch (NotFoundException) {
            $this->request = $this->request->withQueryParams(array_merge($queryParams, ['page' => 1]));
            $users = $this->paginate($query, [
                'limit' => (int)($queryParams['size'] ?? 40),
                'page' => 1,
            ]);
        }

        $manageableIds = $this->manageableUserIds($operator);
        $rightsFormatter = static function (User $user) use ($manageableIds): array {
            $manageable = in_array((int)$user->get(User::FIELD_ID), $manageableIds, true);
            $user->set('is_manageable', $manageable);
            $user->set(
                'read_only_message',
                $manageable
                    ? null
                    : __('Utilisateur visible mais non gérable : consultation uniquement.'),
            );

            return [];
        };
        $output = $adapter->adaptResponse($users, $rightsFormatter);
        $this->set($output);
        $this->viewBuilder()->setOption('serialize', array_keys($output));
    }

    /**
     * Ajoute aux lignes de grille le statut de gérabilité de l'opérateur.
     *
     * @param \App\Model\Entity\User $operator Opérateur courant.
     * @return list<int> Identifiants des utilisateurs gérables.
     */
    private function manageableUserIds(User $operator): array
    {
        $ids = $this->Users->find('manageableTo', user: $operator)
            ->select(['Users.id'])
            ->all()
            ->extract('id')
            ->toList();

        return array_values(array_map(static fn(mixed $id): int => (int)$id, $ids));
    }

    /**
     * Valide que les départements sélectionnés appartiennent au périmètre de l'opérateur.
     *
     * @param mixed $values Valeur brute issue de la requête.
     * @param \App\Model\Entity\User $currentUser Opérateur connecté.
     * @return list<int>
     */
    private function resolveAuthorizedDepartmentIds(mixed $values, User $currentUser): array
    {
        $departmentIds = $this->normalizePositiveIntegerList($values, 'department_ids');
        $visibleCount = $this->fetchTable('Departments')->find('visibleTo', user: $currentUser)
            ->where(['Departments.id IN' => $departmentIds])
            ->count();
        if ($visibleCount !== count($departmentIds)) {
            throw new ForbiddenException(__('Au moins un département ciblé est hors de votre périmètre.'));
        }

        return $departmentIds;
    }

    /**
     * Étend les départements explicitement sélectionnés à leurs descendants visibles.
     *
     * L'écran conserve la sélection explicite dans la grille, comme l'association
     * rôles/options de menu ; l'extension hiérarchique intervient uniquement lors
     * de la mutation afin de persister tous les droits effectifs.
     *
     * @param list<int> $selectedDepartmentIds Départements explicitement sélectionnés.
     * @param \App\Model\Entity\User $currentUser Opérateur connecté.
     * @return list<int> Départements sélectionnés et descendants autorisés.
     */
    private function resolveSelectedDepartmentAndDescendantIds(array $selectedDepartmentIds, User $currentUser): array
    {
        /** @var \App\Model\Table\DepartmentsTable $departments */
        $departments = $this->fetchTable('Departments');
        $selectedDepartments = $departments->find('visibleTo', user: $currentUser)
            ->select(['id', 'lft', 'rght'])
            ->where(['Departments.id IN' => $selectedDepartmentIds])
            ->all()
            ->toList();
        /** @var list<\App\Model\Entity\Department> $selectedDepartments */
        $visibleDepartments = $departments->find('visibleTo', user: $currentUser)
            ->select(['id', 'lft', 'rght'])
            ->all()
            ->toList();
        /** @var list<\App\Model\Entity\Department> $visibleDepartments */
        $departmentIds = [];
        foreach ($visibleDepartments as $department) {
            foreach ($selectedDepartments as $selectedDepartment) {
                if ($department->lft >= $selectedDepartment->lft && $department->rght <= $selectedDepartment->rght) {
                    $departmentIds[] = (int)$department->id;
                    break;
                }
            }
        }

        return array_values(array_unique($departmentIds));
    }
}
