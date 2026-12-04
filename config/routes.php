<?php
/**
 * Routes configuration.
 *
 * In this file, you set up routes to your controllers and their actions.
 * Routes are very important mechanism that allows you to freely connect
 * different URLs to chosen controllers and their actions (functions).
 *
 * It's loaded within the context of `Application::routes()` method which
 * receives a `RouteBuilder` instance `$routes` as method argument.
 *
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

/*
 * This file is loaded in the context of the `Application` class.
 * So you can use `$this` to reference the application class instance
 * if required.
 */
return function (RouteBuilder $routes): void {
    /*
     * The default class to use for all routes
     *
     * The following route classes are supplied with CakePHP and are appropriate
     * to set as the default:
     *
     * - Route
     * - InflectedRoute
     * - DashedRoute
     *
     * If no call is made to `Router::defaultRouteClass()`, the class used is
     * `Route` (`Cake\Routing\Route\Route`)
     *
     * Note that `Route` does not do any inflections on URLs which will result in
     * inconsistently cased URLs when used with `{plugin}`, `{controller}` and
     * `{action}` markers.
     */
    $routes->setRouteClass(DashedRoute::class);

    $routes->scope('/', function (RouteBuilder $builder): void {
        /*
         * Here, we are connecting '/' (base path) to a controller called 'Pages',
         * its action called 'display', and we pass a param to select the view file
         * to use (in this case, templates/Pages/home.php)...
         */
        // $builder->connect('/', ['controller' => 'Pages', 'action' => 'display', 'home']);
        $builder->connect('/', ['controller' => 'Applicationforms', 'action' => 'index']);
        $builder->connect('/applicationforms/archives', [
            'controller' => 'Applicationforms',
            'action' => 'archives',
        ]);

        // Export PDF protégé par ApplicationformPolicy::canViewpdf().
        $builder->connect('/applicationforms/viewpdf/{id}', [
            'controller' => 'Applicationforms',
            'action' => 'viewpdf',
        ], ['pass' => ['id']]);
        $builder->connect('/applicationforms/viewpdf-bulk', [
            'controller' => 'Applicationforms',
            'action' => 'viewpdfBulk',
        ]);
        $builder->connect('/applicationforms/blocked-validations', [
            'controller' => 'Applicationforms',
            'action' => 'blockedValidations',
        ]);

        /*
         * ...and connect the rest of 'Pages' controller's URLs.
         */
        $builder->connect('/pages/*', 'Pages::display');

        /*
         * Connect catchall routes for all controllers.
         *
         * The `fallbacks` method is a shortcut for
         *
         * ```
         * $builder->connect('/{controller}', ['action' => 'index']);
         * $builder->connect('/{controller}/{action}/*', []);
         * ```
         *
         * It is NOT recommended to use fallback routes after your initial prototyping phase!
         * See https://book.cakephp.org/5/en/development/routing.html#fallbacks-method for more information
         */
        $builder->fallbacks();
    });

    // Routes pour l'API (Rendu JSON)
    $routes->prefix('Api', function (\Cake\Routing\RouteBuilder $builder) {
        $builder->setExtensions(['json']);

        // Routes spécifiques pour l'API Users
        $builder->connect('/users/get-form-schema', ['controller' => 'Users', 'action' => 'getFormSchema', '_ext' => 'json']);
        $builder->post('/users/swap-names', ['controller' => 'Users', 'action' => 'swapNames', '_ext' => 'json']);
        $builder->connect('/users/bulk-departments', ['controller' => 'Users', 'action' => 'bulkDepartments', '_ext' => 'json']);
        $builder->connect('/users/bulk-departments-tree', ['controller' => 'Users', 'action' => 'bulkDepartmentsTree', '_ext' => 'json']);
        $builder->connect('/users/bulk-departments-users', ['controller' => 'Users', 'action' => 'bulkDepartmentsUsers', '_ext' => 'json']);
        $builder->connect('/users/bulk-departments-assigned-users', ['controller' => 'Users', 'action' => 'bulkDepartmentsAssignedUsers', '_ext' => 'json']);
        $builder->connect('/users/assign-bulk-departments', ['controller' => 'Users', 'action' => 'assignBulkDepartments', '_ext' => 'json']);
        $builder->connect('/users/unassign-bulk-departments', ['controller' => 'Users', 'action' => 'unassignBulkDepartments', '_ext' => 'json']);
        $builder->connect('/menus/role-access-tree', ['controller' => 'Menus', 'action' => 'roleAccessTree', '_ext' => 'json']);
        $builder->connect('/menus/role-access-roles', ['controller' => 'Menus', 'action' => 'roleAccessRoles', '_ext' => 'json']);
        $builder->connect('/menus/role-access-assigned-roles', ['controller' => 'Menus', 'action' => 'roleAccessAssignedRoles', '_ext' => 'json']);
        $builder->connect('/menus/assign-role-access', ['controller' => 'Menus', 'action' => 'assignRoleAccess', '_ext' => 'json']);
        $builder->connect('/menus/unassign-role-access', ['controller' => 'Menus', 'action' => 'unassignRoleAccess', '_ext' => 'json']);
        $builder->connect('/validationsequences/departments-tree', ['controller' => 'Validationsequences', 'action' => 'departmentsTree', '_ext' => 'json']);
        $builder->connect('/validationsequences/roles', ['controller' => 'Validationsequences', 'action' => 'roles', '_ext' => 'json']);
        $builder->connect('/validationsequences/assigned-roles', ['controller' => 'Validationsequences', 'action' => 'assignedRoles', '_ext' => 'json']);
        $builder->connect('/validationsequences/assign-role', ['controller' => 'Validationsequences', 'action' => 'assignRole', '_ext' => 'json']);
        $builder->connect('/validationsequences/unassign-role', ['controller' => 'Validationsequences', 'action' => 'unassignRole', '_ext' => 'json']);
        $builder->connect('/validationsequences/update-sequence', ['controller' => 'Validationsequences', 'action' => 'updateSequence', '_ext' => 'json']);
        $builder->connect('/validationsequences/update-delay', ['controller' => 'Validationsequences', 'action' => 'updateDelay', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules', ['controller' => 'ValidationCircuitRules', 'action' => 'index', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/add', ['controller' => 'ValidationCircuitRules', 'action' => 'add', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/departments-tree', ['controller' => 'ValidationCircuitRules', 'action' => 'departmentsTree', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/options', ['controller' => 'ValidationCircuitRules', 'action' => 'options', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/preview', ['controller' => 'ValidationCircuitRules', 'action' => 'preview', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/managers', ['controller' => 'ValidationCircuitRules', 'action' => 'managers', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/managers/assign', ['controller' => 'ValidationCircuitRules', 'action' => 'assignManager', '_ext' => 'json']);
        $builder->connect('/validation-circuit-rules/managers/{id}/revoke', ['controller' => 'ValidationCircuitRules', 'action' => 'revokeManager', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/validation-circuit-rules/{id}', ['controller' => 'ValidationCircuitRules', 'action' => 'edit', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/validation-circuit-rules/{id}/delete', ['controller' => 'ValidationCircuitRules', 'action' => 'delete', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/workflow-settings/default-due-hours', ['controller' => 'WorkflowSettings', 'action' => 'defaultDueHours', '_ext' => 'json']);
        $builder->connect('/workflow-settings/blocked-after-business-days', ['controller' => 'WorkflowSettings', 'action' => 'blockedAfterBusinessDays', '_ext' => 'json']);
        $builder->connect('/workflow-settings/comment-requirements', ['controller' => 'WorkflowSettings', 'action' => 'commentRequirements', '_ext' => 'json']);
        $builder->connect('/workflow-settings/k-coefficient', ['controller' => 'WorkflowSettings', 'action' => 'kCoefficient', '_ext' => 'json']);
        $builder->connect('/workflow-settings/duplicate-reset-fields', ['controller' => 'WorkflowSettings', 'action' => 'duplicateResetFields', '_ext' => 'json']);
        $builder->connect('/workflow-settings/comment-templates', ['controller' => 'WorkflowSettings', 'action' => 'commentTemplates', '_ext' => 'json']);
        $builder->connect('/workflow-settings/comment-templates/create', ['controller' => 'WorkflowSettings', 'action' => 'createCommentTemplate', '_ext' => 'json']);
        $builder->connect('/workflow-settings/comment-templates/{id}', ['controller' => 'WorkflowSettings', 'action' => 'updateCommentTemplate', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/workflow-settings/comment-templates/{id}/delete', ['controller' => 'WorkflowSettings', 'action' => 'deleteCommentTemplate', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/departments/tree', ['controller' => 'Departments', 'action' => 'tree', '_ext' => 'json']);
        $builder->connect('/departments/add', ['controller' => 'Departments', 'action' => 'add', '_ext' => 'json']);
        $builder->connect('/departments/{departmentId}/impact', ['controller' => 'Departments', 'action' => 'impact', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/cgr-codes', ['controller' => 'Departments', 'action' => 'cgrCodes', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/cgr-codes/add', ['controller' => 'Departments', 'action' => 'addCgrCode', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/cgr-codes/{id}', ['controller' => 'Departments', 'action' => 'editCgrCode', '_ext' => 'json'], ['pass' => ['departmentId', 'id']]);
        $builder->connect('/departments/{departmentId}/cgr-codes/{id}/deactivate', ['controller' => 'Departments', 'action' => 'deactivateCgrCode', '_ext' => 'json'], ['pass' => ['departmentId', 'id']]);
        $builder->connect('/departments/{departmentId}/managers/available', ['controller' => 'Departments', 'action' => 'managersAvailable', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/managers/associated', ['controller' => 'Departments', 'action' => 'managersAssociated', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/managers/{userId}/add', ['controller' => 'Departments', 'action' => 'addManager', '_ext' => 'json'], ['pass' => ['departmentId', 'userId']]);
        $builder->connect('/departments/{departmentId}/managers/{userId}/remove', ['controller' => 'Departments', 'action' => 'removeManager', '_ext' => 'json'], ['pass' => ['departmentId', 'userId']]);
        $builder->connect('/departments/{departmentId}/cgrs/available', ['controller' => 'Departments', 'action' => 'cgrsAvailable', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/cgrs/associated', ['controller' => 'Departments', 'action' => 'cgrsAssociated', '_ext' => 'json'], ['pass' => ['departmentId']]);
        $builder->connect('/departments/{departmentId}/cgrs/{cgrCodeId}/add', ['controller' => 'Departments', 'action' => 'addCgr', '_ext' => 'json'], ['pass' => ['departmentId', 'cgrCodeId']]);
        $builder->connect('/departments/{departmentId}/cgrs/{cgrCodeId}/remove', ['controller' => 'Departments', 'action' => 'removeCgr', '_ext' => 'json'], ['pass' => ['departmentId', 'cgrCodeId']]);
        $builder->connect('/departments/{id}/deactivate', ['controller' => 'Departments', 'action' => 'deactivate', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/departments/{id}/view', ['controller' => 'Departments', 'action' => 'view', '_ext' => 'json'], ['pass' => ['id'], 'methods' => ['GET']]);
        $builder->connect('/departments/{id}', ['controller' => 'Departments', 'action' => 'edit', '_ext' => 'json'], ['pass' => ['id'], 'methods' => ['POST']]);
        $builder->connect('/permissions/assign', ['controller' => 'Permissions', 'action' => 'assign', '_ext' => 'json']);
        $builder->connect('/permissions/{id}/revoke', ['controller' => 'Permissions', 'action' => 'revoke', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect(
            '/permissions/roles/{roleId}/permissions/{permissionId}/scopes',
            ['controller' => 'Permissions', 'action' => 'replaceScopes', '_ext' => 'json'],
            ['pass' => ['roleId', 'permissionId'], 'methods' => ['PUT']],
        );
        $builder->connect(
            '/permissions/roles/{targetRoleId}/scopes/copy-from/{sourceRoleId}',
            ['controller' => 'Permissions', 'action' => 'copyScopesFromRole', '_ext' => 'json'],
            ['pass' => ['targetRoleId', 'sourceRoleId'], 'methods' => ['PUT']],
        );
        $builder->connect('/applicationforms/pending-validation-count', [
            'controller' => 'Applicationforms',
            'action' => 'pendingValidationCount',
            '_ext' => 'json',
        ], ['methods' => ['GET']]);
        $builder->connect('/applicationforms/{id}/validation/start', ['controller' => 'Applicationforms', 'action' => 'startValidation', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/{id}/validation/vote', ['controller' => 'Applicationforms', 'action' => 'voteValidation', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/{id}/validation/reset', ['controller' => 'Applicationforms', 'action' => 'resetValidation', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/{id}/validation/remind', ['controller' => 'Applicationforms', 'action' => 'remindValidation', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/{id}/validation', ['controller' => 'Applicationforms', 'action' => 'validationState', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/calculate-salary', ['controller' => 'Applicationforms', 'action' => 'calculateSalary', '_ext' => 'json']);
        $builder->connect('/applicationforms/blocked-validations', ['controller' => 'Applicationforms', 'action' => 'blockedValidations', '_ext' => 'json']);
        $builder->connect('/applicationforms/assistants-for-department', [
            'controller' => 'Applicationforms',
            'action' => 'assistantsForDepartment',
            '_ext' => 'json',
        ], ['methods' => ['GET']]);
        $builder->connect('/applicationforms/managers-for-department', [
            'controller' => 'Applicationforms',
            'action' => 'managersForDepartment',
            '_ext' => 'json',
        ], ['methods' => ['GET']]);
        $builder->connect('/applicationforms/{id}/duplicate', ['controller' => 'Applicationforms', 'action' => 'duplicate', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/{id}/archive', ['controller' => 'Applicationforms', 'action' => 'archive', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/{id}/restore', ['controller' => 'Applicationforms', 'action' => 'restore', '_ext' => 'json'], ['pass' => ['id']]);
        $builder->connect('/applicationforms/archive-bulk', ['controller' => 'Applicationforms', 'action' => 'archiveBulk', '_ext' => 'json']);
        $builder->connect('/applicationforms/restore-bulk', ['controller' => 'Applicationforms', 'action' => 'restoreBulk', '_ext' => 'json']);

        $builder->resources('Users'); // Crée automatiquement les routes RESTful (GET /api/users)
        $builder->resources('Departments');
        $builder->resources('Roles');
        $builder->resources('Permissions');
        $builder->resources('FieldAuthorizations');
        $builder->resources('Applicationforms');
        $builder->resources('Comments');
        $builder->resources('Contracttypes');
        $builder->resources('Hiringreasons');
        $builder->resources('Professionalcategories');
        $builder->resources('Worktimes');
        $builder->resources('Periods');
        $builder->resources('Budgetfeatures');
        $builder->resources('Yesnos');

        $builder->fallbacks();
    });

    /*
     * If you need a different set of middleware or none at all,
     * open new scope and define routes there.
     *
     * ```
     * $routes->scope('/api', function (RouteBuilder $builder): void {
     *     // No $builder->applyMiddleware() here.
     *
     *     // Parse specified extensions from URLs
     *     // $builder->setExtensions(['json', 'xml']);
     *
     *     // Connect API actions here.
     * });
     * ```
     */
};
