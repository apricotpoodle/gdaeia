<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Department;
use App\Model\Entity\User;
use App\Service\Security\PermissionResolver;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use Traversable;

/**
 * Departments Model
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\DepartmentsTable> $ParentDepartments
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CgrStrategiesTable> $CgrStrategies
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\DepartmentsTable> $ChildDepartments
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\CgrCodesTable> $CgrCodes
 * @property \Cake\ORM\Association\BelongsToMany<\App\Model\Table\UsersTable> $Managers
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\ApplicationformsTable> $Applicationforms
 * @method \App\Model\Entity\Department newEmptyEntity()
 * @method \App\Model\Entity\Department newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method array<\App\Model\Entity\Department> newEntities(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Department get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Department findOrCreate($search, ?callable $callback = null, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Department patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method array<\App\Model\Entity\Department> patchEntities(iterable<\Cake\Datasource\EntityInterface> $entities, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Department|false save(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \App\Model\Entity\Department saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method iterable<\App\Model\Entity\Department>|\Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\Department>|false saveMany(iterable<\Cake\Datasource\EntityInterface> $entities, array<string, mixed> $options = [])
 * @method iterable<\App\Model\Entity\Department>|\Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\Department> saveManyOrFail(iterable<\Cake\Datasource\EntityInterface> $entities, array<string, mixed> $options = [])
 * @method iterable<\App\Model\Entity\Department>|\Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\Department>|false deleteMany(iterable<\Cake\Datasource\EntityInterface> $entities, array<string, mixed> $options = [])
 * @method iterable<\App\Model\Entity\Department>|\Cake\Datasource\ResultSetInterface<int, \App\Model\Entity\Department> deleteManyOrFail(iterable<\Cake\Datasource\EntityInterface> $entities, array<string, mixed> $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TreeBehavior
 */
class DepartmentsTable extends AppTable
{
    /**
     * Initialize method
     *
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('departments');
        $this->setDisplayField(Department::FIELD_NAME);
        $this->setPrimaryKey(Department::FIELD_ID);

        $this->addBehavior('Timestamp');
        $this->addBehavior('ProtectBaseRecords', ['priority' => 1]);
        $this->addBehavior('Tree');

        $this->belongsTo('ParentDepartments', [
            'className' => 'Departments',
            'foreignKey' => Department::FIELD_PARENT_ID,
        ]);
        $this->hasMany('ChildDepartments', [
            'className' => 'Departments',
            'foreignKey' => Department::FIELD_PARENT_ID,
        ]);
        $this->belongsToMany('CgrCodes', [
            'className' => 'CgrCodes',
            'joinTable' => 'department_cgr_codes',
            'foreignKey' => 'department_id',
            'targetForeignKey' => 'cgr_code_id',
        ]);
        $this->belongsTo('CgrStrategies', [
            'foreignKey' => Department::FIELD_CGR_STRATEGY_ID,
        ]);
        $this->hasMany('Applicationforms', [
            'foreignKey' => 'department_id',
        ]);
        $this->belongsToMany('Managers', [
            'className' => 'Users',
            'joinTable' => 'department_managers',
            'foreignKey' => 'department_id',
            'targetForeignKey' => 'user_id',
        ]);
    }

    /**
     * Custom finder 'visibleTo' pour la table Departments.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @param \App\Model\Entity\User $user
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findVisibleTo(SelectQuery $query, User $user): SelectQuery
    {
        $permissions = new PermissionResolver();
        if ($permissions->allows($user, 'departments.read', PermissionResolver::SCOPE_ALL)) {
            return parent::findVisibleTo($query, $user);
        }

        return $this->findForApplicationform($query, $user);
    }

    /**
     * Services actifs utilisables pour une DAE selon les rattachements directs.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findForApplicationform(SelectQuery $query, User $user): SelectQuery
    {
        $query = parent::findVisibleTo($query, $user);
        if ($user->isSuperUser()) {
            return $query;
        }
        $userDepartmentsTable = TableRegistry::getTableLocator()->get('UserDepartments');
        $myDepartmentIds = $userDepartmentsTable->find('departmentsOf', user: $user);

        return $query->where(['Departments.id IN' => $myDepartmentIds]);
    }

    /**
     * Limite la gestion des circuits aux habilitations et rattachements explicites.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findCircuitManageableTo(SelectQuery $query, User $user): SelectQuery
    {
        $query->where(['Departments.deleted IS' => null]);
        if ($user->isSuperUser()) {
            return $query;
        }
        $locator = TableRegistry::getTableLocator();
        $assignments = $locator->get('UserDepartments')->find()
            ->select(['department_id'])->where(['user_id' => (int)$user->get('id')]);
        $grants = $locator->get('ValidationCircuitManagers')->find()
            ->select(['ValidationCircuitManagers.department_id'])
            ->innerJoinWith('Roles')
            ->where([
                'ValidationCircuitManagers.role_id' => (int)$user->get('role_id'),
                'Roles.deleted IS' => null,
                'ValidationCircuitManagers.department_id IN' => $assignments,
            ]);

        return $query->where(['Departments.id IN' => $grants]);
    }

    /**
     * Retourne les départements actifs qui sont des ancêtres stricts d'une racine.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @param list<array{lft: int, rght: int}> $roots Bornes des racines explicites.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findStrictAncestorsOf(SelectQuery $query, array $roots): SelectQuery
    {
        if ($roots === []) {
            return $query->where(['Departments.id IS' => null]);
        }

        $ancestorConditions = [];
        foreach ($roots as $root) {
            $ancestorConditions[] = [
                'Departments.' . Department::FIELD_LFT . ' <' => $root['lft'],
                'Departments.' . Department::FIELD_RGHT . ' >' => $root['rght'],
            ];
        }

        return $query
            ->where([
                'Departments.' . Department::FIELD_DELETED . ' IS' => null,
                'OR' => $ancestorConditions,
            ])
            ->orderBy(['Departments.' . Department::FIELD_LFT => 'ASC']);
    }

    /**
     * Custom finder : Récupère la structure hiérarchique imbriquée
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query
     * @param \App\Model\Entity\User $user
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    public function findTreeThreadedVisibleTo(
        SelectQuery $query,
        User $user,
        bool $forApplicationform = false,
    ): SelectQuery {
        return $query->find($forApplicationform ? 'forApplicationform' : 'visibleTo', user: $user)
            ->find('threaded')
            ->orderBy(['Departments.lft' => 'ASC']);
    }

    /**
     * Retourne les enfants actifs directs d’un nœud.
     *
     * @param \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Department> $query
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Department>
     */
    public function findActiveChildren(SelectQuery $query, ?int $parentId): SelectQuery
    {
        $conditions = ['Departments.' . Department::FIELD_DELETED . ' IS' => null];
        $conditions['Departments.' . Department::FIELD_PARENT_ID . ($parentId === null ? ' IS' : '')] = $parentId;

        return $query->where($conditions)->orderBy([
            'Departments.' . Department::FIELD_LFT => 'ASC',
            'Departments.' . Department::FIELD_SORT => 'ASC',
            'Departments.' . Department::FIELD_NAME => 'ASC',
        ]);
    }

    /** Règles de validation des champs métier administrables. */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar(Department::FIELD_CODE)
            ->maxLength(Department::FIELD_CODE, 32)
            ->requirePresence(Department::FIELD_CODE, 'create')
            ->notEmptyString(Department::FIELD_CODE);
        $validator
            ->scalar(Department::FIELD_NAME)
            ->maxLength(Department::FIELD_NAME, 64)
            ->requirePresence(Department::FIELD_NAME, 'create')
            ->notEmptyString(Department::FIELD_NAME);
        $validator->scalar(Department::FIELD_SORT)
            ->maxLength(Department::FIELD_SORT, 64)
            ->allowEmptyString(Department::FIELD_SORT);
        $validator->nonNegativeInteger(Department::FIELD_DEPARTMENT_TYPE_ID)
            ->notEmptyString(Department::FIELD_DEPARTMENT_TYPE_ID);
        $validator->nonNegativeInteger(Department::FIELD_PARENT_ID)
            ->allowEmptyString(Department::FIELD_PARENT_ID);
        $validator->nonNegativeInteger(Department::FIELD_CGR_STRATEGY_ID)
            ->allowEmptyString(Department::FIELD_CGR_STRATEGY_ID);

        return $validator;
    }

    /** Règles d’intégrité du référentiel des départements. */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique([Department::FIELD_CODE]), [
            'errorField' => Department::FIELD_CODE,
            'message' => __('Ce code de département existe déjà.'),
        ]);
        $rules->add($rules->isUnique([Department::FIELD_NAME]), [
            'errorField' => Department::FIELD_NAME,
            'message' => __('Ce nom de département existe déjà.'),
        ]);
        $rules->add($rules->existsIn([Department::FIELD_PARENT_ID], 'ParentDepartments'), [
            'errorField' => Department::FIELD_PARENT_ID,
        ]);
        $rules->add($rules->existsIn([Department::FIELD_CGR_STRATEGY_ID], 'CgrStrategies'), [
            'errorField' => Department::FIELD_CGR_STRATEGY_ID,
        ]);

        return $rules;
    }

    /**
     * Récupère l'arbre des départements autorisés et le formate pour TreeselectJS.
     *
     * @param \App\Model\Entity\User $user
     * @return list<array{value: int, name: string, children?: list<array<string, mixed>>}> Structure [{value, name, children}, ...]
     */
    public function findTreeSelectFormat(User $user, bool $forApplicationform = false): array
    {
        /** @var iterable<\App\Model\Entity\Department> $nodes */
        $nodes = $this->find('treeThreadedVisibleTo', user: $user, forApplicationform: $forApplicationform)->all();

        return $this->formatForTreeSelect($nodes);
    }

    /**
     * Formate récursivement la collection d'entités en tableau compatible TreeselectJS.
     *
     * @param iterable<\App\Model\Entity\Department> $nodes
     * @return list<array{value: int, name: string, children?: list<array<string, mixed>>}>
     */
    protected function formatForTreeSelect(iterable $nodes): array
    {
        $result = [];
        foreach ($nodes as $node) {
            $item = [
                'value' => (int)$node->id,
                Department::FIELD_NAME => (string)($node->name ?? $node->code ?? 'Département #' . $node->id),
            ];

            $children = $node->get('children');
            if (!empty($children) && (is_array($children) || $children instanceof Traversable)) {
                $formattedChildren = $this->formatForTreeSelect($children);
                if (!empty($formattedChildren)) {
                    $item['children'] = $formattedChildren;
                }
            }

            $result[] = $item;
        }

        return $result;
    }
}
