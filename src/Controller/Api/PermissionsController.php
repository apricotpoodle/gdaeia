<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\AppController;
use App\Http\HttpStatusCode;
use App\Model\Entity\Permission;
use App\Model\Entity\Role;
use App\Model\Entity\RolePermission;
use App\Model\Table\PermissionsTable;
use App\Service\DataGrid\TabulatorAdapter;
use App\Service\Security\PermissionResolver;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\Paging\Exception\PageOutOfBoundsException;
use Cake\Datasource\Paging\NumericPaginator;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/** API d’audit et d’attribution du catalogue des permissions. */
final class PermissionsController extends AppController
{
    /** Initialise le rendu JSON. */
    public function initialize(): void
    {
        parent::initialize();
        $this->viewBuilder()->setClassName('Json');
    }

    /** Retourne le catalogue des permissions, enrichi pour le rôle demandé. */
    public function index(): ?Response
    {
        $this->request->allowMethod(['get']);
        /** @var \App\Model\Table\PermissionsTable $permissions */
        $permissions = $this->fetchTable('Permissions');
        $this->Authorization->authorize($permissions->newEmptyEntity(), 'index');

        $roleId = null;
        $roleParameter = $this->request->getQuery(RolePermission::FIELD_ROLE_ID);
        if ($roleParameter !== null) {
            $roleId = filter_var($roleParameter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($roleId === false || !$this->fetchTable('Roles')->exists([Role::FIELD_ID => $roleId])) {
                return $this->jsonError(__('Le rôle sélectionné est invalide.'));
            }
        }

        $output = ['success' => true];
        $params = $this->request->getQueryParams();
        if (array_key_exists('page', $params) || array_key_exists('size', $params)) {
            $output += $this->paginateCatalog($permissions, $roleId);
        } else {
            $output['data'] = $permissions->find('catalog', roleId: $roleId)->all()->toList();
        }
        if ($roleId === null) {
            foreach ($output['data'] as $permission) {
                $permission->set(Permission::FIELD_ROLE_PERMISSIONS, []);
            }
        }
        $this->set($output);
        $this->viewBuilder()->setOption('serialize', array_keys($output));

        return null;
    }

    /**
     * Pagine le catalogue avec les champs et opérateurs textuels de la grille.
     *
     * @return array{data: list<\Cake\Datasource\EntityInterface>, last_page: int}
     */
    private function paginateCatalog(PermissionsTable $permissions, ?int $roleId): array
    {
        $sortFields = [Permission::FIELD_CODE => 'Permissions.code', Permission::FIELD_LABEL => 'Permissions.label'];
        $relations = [
            Permission::FIELD_PERMISSION_SCOPES => 'PermissionScopes',
            Permission::FIELD_ROLE_PERMISSIONS => 'RolePermissions',
            'menus' => 'Menus',
        ];
        $filterResolvers = [];
        foreach ($relations as $field => $relation) {
            $filterResolvers[$field] = static fn(mixed $value, string $operator): QueryExpression => $permissions
                ->resolveCatalogRelationFilter($relation, (string)$value, $operator, $roleId);
        }

        $params = $this->request->getQueryParams();
        $filterFields = $sortFields + $filterResolvers;
        $params['sorters'] = array_values(array_filter(
            (array)($params['sorters'] ?? []),
            static fn($item): bool => is_array($item)
                && is_string($item['field'] ?? null) && isset($sortFields[$item['field']])
                && is_string($item['dir'] ?? null),
        ));
        $params['filters'] = array_values(array_filter(
            (array)($params['filters'] ?? []),
            static fn($item): bool => is_array($item)
                && is_string($item['field'] ?? null) && isset($filterFields[$item['field']])
                && in_array($item['type'] ?? '=', ['=', 'like'], true)
                && is_string($item['value'] ?? null),
        ));

        $adapter = new TabulatorAdapter();
        $query = $adapter->adaptRequest(
            $this->request->withQueryParams($params),
            $permissions->find('catalog', roleId: $roleId),
            $sortFields,
            filterResolvers: $filterResolvers,
        );
        $query->orderByAsc('Permissions.id');

        $page = filter_var($params['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $size = filter_var($params['size'] ?? 20, FILTER_VALIDATE_INT) ?: 20;
        try {
            $paginated = (new NumericPaginator())->paginate($query, ['page' => $page], [
                'limit' => $size,
                'maxLimit' => 100,
                'sortableFields' => [],
            ]);
        } catch (PageOutOfBoundsException $exception) {
            throw new NotFoundException(null, null, $exception);
        }

        return $adapter->adaptResponse($paginated);
    }

    /** Attribue un périmètre admissible à un rôle. */
    public function assign(): Response
    {
        $this->request->allowMethod(['post']);
        $permission = $this->fetchTable('Permissions')->newEmptyEntity();
        $this->Authorization->authorize($permission, 'manage');
        $data = $this->request->getData();
        $roleId = (int)($data['role_id'] ?? 0);
        $permissionId = (int)($data['permission_id'] ?? 0);
        $scopeType = (string)($data['scope_type'] ?? '');
        $scopes = $this->fetchTable('PermissionScopes')->find()->where([
            'permission_id' => $permissionId,
            'scope_type' => $scopeType,
        ]);
        if (
            $roleId < 1
            || $permissionId < 1
            || !in_array($scopeType, PermissionResolver::SCOPE_TYPES, true)
        ) {
            return $this->jsonError(__('La permission, le rôle ou le périmètre est invalide.'));
        }
        if ($scopes->count() === 0) {
            return $this->jsonError(__('Ce périmètre n’est pas admissible pour cette permission.'));
        }
        $table = $this->fetchTable('RolePermissions');
        $existing = $table->find()->where([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'scope_type' => $scopeType,
        ])->first();
        if ($existing instanceof RolePermission) {
            return $this->jsonSuccess(message: __('La permission a été attribuée.'));
        }
        $saved = $table->save($table->newEntity([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'scope_type' => $scopeType,
        ]));
        if ($saved) {
            return $this->jsonSuccess(message: __('La permission a été attribuée.'));
        }

        return $this->jsonError(__('L’attribution de la permission a échoué.'));
    }

    /** Retire une attribution de permission. */
    public function revoke(string $id): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $permission = $this->fetchTable('Permissions')->newEmptyEntity();
        $this->Authorization->authorize($permission, 'manage');
        $table = $this->fetchTable('RolePermissions');
        $assignment = $table->get($id);
        if ($table->delete($assignment)) {
            return $this->jsonSuccess(message: __('La permission a été retirée.'));
        }

        return $this->jsonError(__('Le retrait de la permission a échoué.'));
    }

    /** Construit une réponse JSON positive. */
    private function jsonSuccess(?string $message = null): Response
    {
        return $this->response->withType('application/json')->withStringBody((string)json_encode([
            'success' => true,
            'message' => $message,
        ]));
    }

    /** Construit une réponse JSON d’erreur de validation. */
    private function jsonError(string $message): Response
    {
        return $this->response->withType('application/json')
            ->withStatus(HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY)
            ->withStringBody((string)json_encode([
                'success' => false,
                'message' => $message,
                'errors' => [],
            ]));
    }
}
