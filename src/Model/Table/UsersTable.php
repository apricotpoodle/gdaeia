<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\User;
use App\Service\Security\PermissionResolver;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use DomainException;

/**
 * Users Model
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\RolesTable> $Roles
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\ApplicationformsTable> $Applicationforms
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\UrdsTable> $Urds
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\UserDepartmentsTable> $UserDepartments
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\ValidationsTable> $Validations
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}, \App\Model\Entity\User>
 * @method \Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\User>|false saveMany(iterable<\App\Model\Entity\User> $entities, array<string, mixed> $options = [])
 * @method \Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\User> saveManyOrFail(iterable<\App\Model\Entity\User> $entities, array<string, mixed> $options = [])
 * @method \Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\User>|false deleteMany(iterable<\App\Model\Entity\User> $entities, array<string, mixed> $options = [])
 * @method \Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\User> deleteManyOrFail(iterable<\App\Model\Entity\User> $entities, array<string, mixed> $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @method \App\Model\Entity\User newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\User[] newEntities(array<array<string, mixed>> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\User get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\User findOrCreate(\Cake\ORM\Query\SelectQuery<\App\Model\Entity\User>|callable|array<string, mixed> $search, ?callable $callback = null, array<string, mixed> $options = [])
 * @method \App\Model\Entity\User patchEntity(\App\Model\Entity\User $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\User[] patchEntities(iterable<\App\Model\Entity\User> $entities, array<array<string, mixed>> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\User|false save(\App\Model\Entity\User $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\User saveOrFail(\App\Model\Entity\User $entity, array<string, mixed> $options = [])
 * @method bool delete(\App\Model\Entity\User $entity, array<string, mixed> $options = [])
 * @method bool deleteOrFail(\App\Model\Entity\User $entity, array<string, mixed> $options = [])
 */
class UsersTable extends Table
{
    /**
     * Initialize method
     *
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('users');
        $this->setDisplayField(User::FIELD_EMAIL);
        $this->setPrimaryKey(User::FIELD_ID);

        $this->addBehavior('Timestamp');

        $this->belongsTo('Roles', [
            'foreignKey' => User::FIELD_ROLE_ID,
            'joinType' => 'INNER',
        ]);
        $this->hasMany('Applicationforms', [
            'foreignKey' => 'user_id',
        ]);
        $this->hasMany('Urds', [
            'foreignKey' => 'user_id',
        ]);
        $this->hasMany('UserDepartments', [
            'foreignKey' => 'user_id',
            'cascadeCallbacks' => true,
            'dependent' => true,
            'saveStrategy' => 'replace',
        ]);
        $this->hasMany('Validations', [
            'foreignKey' => 'user_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar(User::FIELD_USERNAME)
            ->maxLength(User::FIELD_USERNAME, 255)
            ->allowEmptyString(User::FIELD_USERNAME);

        $validator
            ->email(User::FIELD_EMAIL)
            ->requirePresence(User::FIELD_EMAIL, 'create')
            ->notEmptyString(User::FIELD_EMAIL);

        $validator
            ->scalar(User::FIELD_PASSWORD)
            ->maxLength(User::FIELD_PASSWORD, 255)
            ->requirePresence(User::FIELD_PASSWORD, 'create')
            ->notEmptyString(User::FIELD_PASSWORD);

        $validator
            ->scalar(User::FIELD_FIRSTNAME)
            ->maxLength(User::FIELD_FIRSTNAME, 255)
            ->allowEmptyString(User::FIELD_FIRSTNAME);

        $validator
            ->scalar(User::FIELD_LASTNAME)
            ->maxLength(User::FIELD_LASTNAME, 255)
            ->allowEmptyString(User::FIELD_LASTNAME);

        $validator
            ->boolean(User::FIELD_ISSUPERUSER)
            ->notEmptyString(User::FIELD_ISSUPERUSER);

        $validator
            ->integer(User::FIELD_ROLE_ID)
            ->notEmptyString(User::FIELD_ROLE_ID);

        return $validator;
    }

    /**
     * Returns a rules checker object.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique([User::FIELD_USERNAME]), ['errorField' => User::FIELD_USERNAME]);
        $rules->add($rules->isUnique([User::FIELD_EMAIL]), ['errorField' => User::FIELD_EMAIL]);
        $rules->add($rules->existsIn([User::FIELD_ROLE_ID], 'Roles'), ['errorField' => User::FIELD_ROLE_ID]);

        return $rules;
    }

    /**
     * Permute et normalise les prénoms et noms de tous les comptes sélectionnés.
     *
     * @param mixed $userIds Liste non vide d’identifiants entiers positifs et distincts.
     * @return int Nombre de comptes traités, y compris les comptes désactivés.
     * @throws \DomainException Si la sélection est invalide ou contient un compte absent.
     * @throws \Cake\ORM\Exception\PersistenceFailedException Si une sauvegarde échoue.
     * @throws \PDOException Si la base de données refuse la transaction ou une requête.
     */
    public function swapNames(mixed $userIds): int
    {
        if (!is_array($userIds) || $userIds === [] || !array_is_list($userIds)) {
            throw new DomainException(__('Sélectionnez au moins un utilisateur dans une liste d’identifiants.'));
        }

        $seen = [];
        foreach ($userIds as $id) {
            if (!is_int($id) || $id < 1) {
                throw new DomainException(__('Chaque identifiant doit être un entier positif.'));
            }
            if (isset($seen[$id])) {
                throw new DomainException(__('La sélection contient plusieurs fois le même utilisateur.'));
            }
            $seen[$id] = true;
        }

        return $this->getConnection()->transactional(function () use ($userIds): int {
            $idField = $this->aliasField(User::FIELD_ID);
            $users = $this->find()
                ->where([$idField . ' IN' => $userIds])
                ->orderByAsc($idField)
                ->epilog('FOR UPDATE')
                ->all()
                ->toList();

            if (count($users) !== count($userIds)) {
                throw new DomainException(__('Au moins un utilisateur sélectionné n’existe plus.'));
            }

            foreach ($users as $user) {
                $user->patch([
                    User::FIELD_FIRSTNAME => $this->normalizeName($user->lastname),
                    User::FIELD_LASTNAME => $this->normalizeName($user->firstname),
                ]);
                // Les règles sur les autres champs ne concernent pas cette permutation.
                $this->saveOrFail($user, ['associated' => [], 'atomic' => false, 'checkRules' => false]);
            }

            return count($users);
        });
    }

    /** Normalise la casse de chaque partie du nom en conservant ses séparateurs. */
    private function normalizeName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $trimmed = preg_replace('/^\s+|\s+$/u', '', $name) ?? trim($name);

        return preg_replace_callback("/[^\s\p{Pd}'’\u{02BC}\u{FF07}]+/u", static function (array $matches): string {
            $part = mb_strtolower($matches[0], 'UTF-8');
            $initial = mb_substr($part, 0, 1, 'UTF-8');

            return mb_convert_case($initial, MB_CASE_TITLE, 'UTF-8') . mb_substr($part, 1, null, 'UTF-8');
        }, $trimmed) ?? $trimmed;
    }

    /**
     * Custom finder : Restreint la liste des utilisateurs à ceux visibles par l'opérateur.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @param \App\Model\Entity\User $user
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findVisibleTo(SelectQuery $query, User $user): SelectQuery
    {
        $permissions = new PermissionResolver();
        if ($user->isSuperUser()) {
            return $query;
        }
        // La Policy conserve aussi les restrictions historiques de consultation.
        $conditions = [];
        if ($permissions->allowsUser($user, 'users.read', $user)) {
            $conditions[] = ['Users.id' => $user->id];
        }
        if ($user->hasRole(User::ALLOWED_ROLES_FOR_VIEW)) {
            if ($permissions->allows($user, 'users.read', PermissionResolver::SCOPE_ALL)) {
                return $query;
            }
            if ($permissions->allows($user, 'users.read', PermissionResolver::SCOPE_ASSIGNED)) {
                $myDepartmentIds = $this->UserDepartments->find('departmentsOf', user: $user);
                $sharedUserIds = $this->UserDepartments->find()->select(['user_id'])
                    ->where(['department_id IN' => $myDepartmentIds]);
                $conditions[] = ['Users.id IN' => $sharedUserIds];
            }
        }

        return $query->where($conditions === [] ? ['1 = 0'] : ['OR' => $conditions]);
    }

    /**
     * Conserve le périmètre historique des candidats aux associations.
     * Les permissions de lecture ne doivent pas étendre les cibles de gestion.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Requête à filtrer.
     * @param \App\Model\Entity\User $user Opérateur courant.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findAssociationVisibleTo(SelectQuery $query, User $user): SelectQuery
    {
        if ($user->isSuperUser()) {
            return $query;
        }

        $departmentIds = $this->UserDepartments->find('departmentsOf', user: $user);

        return $query->innerJoinWith('UserDepartments', static function (SelectQuery $associationQuery) use (
            $departmentIds,
        ): SelectQuery {
            return $associationQuery->where(['UserDepartments.department_id IN' => $departmentIds]);
        })->distinct(['Users.id']);
    }

    /**
     * Liste les demandeurs actifs explicitement associés à un département.
     *
     * La visibilité de l'opérateur se compose avec ce finder via
     * `find('visibleTo', user: $operator)` lorsque le contexte le nécessite.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @param int $departmentId Identifiant du département sélectionné.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findAssistantsForDepartment(SelectQuery $query, int $departmentId): SelectQuery
    {
        return $query
            ->where([
                'Users.role_id' => User::ROLE_DEMANDEUR,
                'Users.deleted IS' => null,
            ])
            ->innerJoinWith('Roles', static function (SelectQuery $roleQuery): SelectQuery {
                return $roleQuery->where(['Roles.deleted IS' => null]);
            })
            ->innerJoinWith('UserDepartments', static function ($query) use ($departmentId) {
                return $query->where(['UserDepartments.department_id' => $departmentId]);
            })
            ->distinct(['Users.id']);
    }

    /**
     * Restreint la liste des utilisateurs visibles à ceux gérables par l'opérateur.
     *
     * Un utilisateur associé à un ancêtre strict d'une racine explicite de
     * l'opérateur reste visible, mais ne peut pas être géré par celui-ci.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @param \App\Model\Entity\User $user
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findManageableTo(SelectQuery $query, User $user): SelectQuery
    {
        if ($user->get(User::FIELD_ISSUPERUSER)) {
            return $query;
        }

        $query = $this->findAssociationVisibleTo($query, $user);
        $departments = TableRegistry::getTableLocator()->get('Departments');
        $departmentIds = $this->UserDepartments->find('departmentsOf', user: $user);
        $roots = $departments->find()
            ->select(['lft', 'rght'])
            ->where(['Departments.id IN' => $departmentIds])
            ->all()
            ->map(static fn($department): array => [
                'lft' => (int)$department->get('lft'),
                'rght' => (int)$department->get('rght'),
            ])
            ->toList();

        if ($roots === []) {
            return $query->where(['Users.id IS' => null]);
        }

        $ancestorIds = $departments->find('strictAncestorsOf', roots: $roots)
            ->select(['Departments.id']);

        return $query->where([
            'Users.id NOT IN' => $this->UserDepartments->find()
                ->select(['UserDepartments.user_id'])
                ->where(['UserDepartments.department_id IN' => $ancestorIds]),
        ]);
    }

    /**
     * Restreint aux utilisateurs associés à tous les départements sélectionnés.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Requête à filtrer.
     * @param list<int> $departmentIds Départements explicitement sélectionnés.
     * @param \App\Model\Entity\User $user Opérateur connecté.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findAssociatedWithDepartments(SelectQuery $query, array $departmentIds, User $user): SelectQuery
    {
        return $this->findAssociationVisibleTo($query, $user)
            ->innerJoinWith('UserDepartments', function (
                SelectQuery $associationQuery,
            ) use ($departmentIds): SelectQuery {
                return $associationQuery->where(['UserDepartments.department_id IN' => $departmentIds]);
            })
            ->groupBy(['Users.id'])
            ->having(['COUNT(DISTINCT UserDepartments.department_id) =' => count($departmentIds)]);
    }

    /**
     * Restreint aux utilisateurs qui ne sont pas associés à tous les départements sélectionnés.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Requête à filtrer.
     * @param list<int> $departmentIds Départements explicitement sélectionnés.
     * @param \App\Model\Entity\User $user Opérateur connecté.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findNotAssociatedWithDepartments(SelectQuery $query, array $departmentIds, User $user): SelectQuery
    {
        $associatedUserIds = $this->UserDepartments->find(
            'userIdsAssociatedWithDepartments',
            departmentIds: $departmentIds,
        );

        return $this->findAssociationVisibleTo($query, $user)->where(['Users.id NOT IN' => $associatedUserIds]);
    }
}
