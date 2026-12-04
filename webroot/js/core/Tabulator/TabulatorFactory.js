// ==============================================================================
// Fichier : webroot/js/core/Tabulator/TabulatorFactory.js
// Rôle : Centralisation de l'instanciation des composants grilles métiers
// ==============================================================================

import { TabulatorBuilder } from './TabulatorBuilder.js?v=20261125160000';
import { ColumnsFactory } from './ColumnsFactory.js'; // inutile à terme car définitions des colonnes déléguée *-columns.js
import { getApplicationformColumns } from '../../views/Applicationforms/applicationform-columns.js?v=20261029170000';
import { getMenusColumns } from '../../views/Menus/menus-columns.js';
import { formatUserReadOnlyRow } from '../../views/Users/user-readonly.js';
import { createPermissionScopesEditor, formatPermissionScopes } from '../../views/Permissions/permission-scopes.js';

/**
 * @class TabulatorFactory
 * @description Centralisation des fabriques de création de grilles Tabulator métiers.
 */
export class TabulatorFactory {

    /**
     * Fabrique commune des grilles de nomenclatures code/libellé/tri.
     * @param {string} selector Sélecteur CSS cible.
     * @param {string} controller Nom du contrôleur CakePHP au pluriel.
     * @returns {Tabulator} Instance Tabulator configurée.
     */
    static createReferenceGrid(selector, controller) {
        const resource = controller.toLowerCase();
        return this._createActionGrid(selector)
            .setAjaxSource(`/api/${resource}.json`)
            .setController(resource)
            .setHeight('calc(100vh - 180px)')
            .setColumns([
                ColumnsFactory.id({ visible: true }),
                ColumnsFactory.text('code', 'Code'),
                ColumnsFactory.text('name', 'Libellé'),
                ColumnsFactory.text('sort', 'Clé de tri'),
            ])
            .build();
    }

    /**
     * SOCLE COMMUN (DRY)
     * Définit le standard UX/UI de l'entreprise pour une grille de données classique.
     * Maintient impérativement le système de contrôle et la pagination en HAUT.
     * @private
     * @param {string} selector - Le sélecteur CSS de l'élément cible.
     * @returns {TabulatorBuilder} L'instance configurée du builder.
     */
    static _createBaseGrid(selector) {
        return new TabulatorBuilder(selector)
            .enableStatePersistence() // Mémorisation locale
            .setContinuousScroll(20)  // 💡 NOUVEAU STANDARD : Défilement infini par lots de 20
            // 💡 Applique une règle de base à toutes les colonnes de la table
            .setColumnDefaults({
                widthGrow: 1,
                tooltip: true // (Exemple : active les infobulles partout par défaut)
            })
            ;
    }

    static createBaseGrid(selector) {
        return this._createBaseGrid(selector);
    }
    /**
     * SOCLE COMMUN (DRY)
     * Définit le standard UX/UI de l'entreprise pour une grille de données avec colonne Actions.
     * @private
     * @param {string} selector - Le sélecteur CSS de l'élément cible.
     * @returns {TabulatorBuilder} L'instance configurée du builder.
     */
    static _createActionGrid(selector) {
        return this._createBaseGrid(selector)
            .setWithActions()
            ;
    }

    static createActionGrid(selector) {
        return this._createActionGrid(selector);
    }

    /**
     * Fabrique dédiée à la configuration de la grille des Utilisateurs (USERS).
     * @static
     * @param {string} selector - Le sélecteur CSS cible.
     * @param {boolean} allowSelection - Affiche les cases de sélection pour l’échange groupé.
     * @param {((details: Object) => boolean)|null} ajaxErrorHandler Handler contextuel des erreurs Ajax.
     * @returns {Tabulator} L'instance finale de la grille Tabulator.
     */
    static createUsersGrid(selector, allowSelection = false, ajaxErrorHandler = null) {
        const builder = this._createActionGrid(selector)
            .setAjaxSource('/api/users.json')
            .setAjaxErrorHandler(ajaxErrorHandler)
            .setController('users')
            .addActions(['impersonate'])
            // .disablePagination() // < --- SUPPRIMÉ : On veut conserver les 20 lignes!
            // .setHeight("100%)") // 100% du parent flexbox
            // 💡 LA FENÊTRE : Il FAUT une hauteur absolue pour forcer l'ascenseur INTERNE.
            // Si Flexbox bugue, utilise un calc strict pour garantir l'apparition de l'ascenseur.
            .setHeight("calc(100vh - 180px)") // <--- AJOUT : Bloque la grille avant le bas de l'écran
            .addOptions({ rowFormatter: formatUserReadOnlyRow })
            // .setHeight("calc(100vh - 220px)")
            // .setHeight("calc(100vh)")
            .setColumns([
                ColumnsFactory.id({ visible: true }),
                ColumnsFactory.text("firstname", "Prénom"),
                ColumnsFactory.text("lastname", "Nom"),
                ColumnsFactory.text("role.name", "Rôle"),
                // ColumnsFactory.text("username", "Identifiant", { frozen: true }),
                ColumnsFactory.text("email", "Adresse Email"),
                ColumnsFactory.boolean("issuperuser", "Admin."),
                // ColumnsFactory.dateRange("created", "Date d'inscription"),
                // ColumnsFactory.dateRange("modified", "Dernière modification")
            ]);

        if (allowSelection) {
            builder.addOptions({
                selectableRows: 'highlight',
                rowHeader: {
                    formatter: 'rowSelection',
                    headerSort: false,
                    resizable: false,
                    frozen: true,
                    responsive: 0,
                    hozAlign: 'center',
                    width: 40,
                },
                rowFormatter(row) {
                    formatUserReadOnlyRow(row);
                    const checkbox = row.getElement().querySelector('.tabulator-row-header input[type="checkbox"]');
                    if (checkbox) {
                        checkbox.setAttribute('aria-label', 'Sélectionner cet utilisateur');
                        checkbox.ondblclick = (event) => event.stopPropagation();
                    }
                },
            });
        }

        return builder.build();
    }

    /**
     * Fabrique de la grille distante du référentiel des rôles.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @returns {Tabulator} Instance Tabulator configurée.
     */
    static createRolesGrid(selector) {
        return this._createActionGrid(selector)
            .setAjaxSource('/api/roles.json')
            .setController('roles')
            .setHeight('calc(100vh - 180px)')
            .setColumns([
                ColumnsFactory.id({ visible: true }),
                ColumnsFactory.text('code', 'Code'),
                ColumnsFactory.text('name', 'Libellé'),
                ColumnsFactory.text('sort', 'Clé de tri'),
            ])
            .build();
    }

    /**
     * Construit la grille en lecture seule pour le rôle sélectionné.
     * @param {string} selector Sélecteur CSS cible.
     * @param {string} roleId Identifiant du rôle sélectionné.
     * @returns {Tabulator} Instance Tabulator configurée.
     */
    static createPermissionsGrid(selector, roleId, cellEditHandler) {
        const relatedColumn = (field, title, property, empty = '') => ColumnsFactory.text(field, title, {
            headerSort: false,
            tooltip: false,
            cssClass: 'text-wrap text-break',
            variableHeight: true,
            formatter(cell) {
                const values = (cell.getValue() ?? []).map((item) => item[property]).filter(Boolean);
                const text = document.createElement('span');
                text.textContent = values.join(', ') || empty;
                return text;
            },
        });

        const assignedScopesColumn = ColumnsFactory.text('role_permissions', 'Périmètres attribués', {
            headerSort: true,
            headerFilterFunc: '=',
            tooltip: false,
            cssClass: 'text-wrap text-break',
            variableHeight: true,
            formatter(cell) {
                const text = document.createElement('span');
                text.textContent = formatPermissionScopes(cell.getValue());
                return text;
            },
            editor: createPermissionScopesEditor,
            editable: () => true,
        });

        const builder = new TabulatorBuilder(selector)
            .setAjaxSource(`/api/permissions.json?${new URLSearchParams({ role_id: roleId })}`)
            .setContinuousScroll(20)
            .setHeight('calc(100vh - 240px)')
            .setColumnDefaults({ widthGrow: 1 })
            .setColumns([
                ColumnsFactory.text('code', 'Code'),
                ColumnsFactory.text('label', 'Libellé'),
                relatedColumn('permission_scopes', 'Périmètres admissibles', 'scope_type'),
                assignedScopesColumn,
                relatedColumn('menus', 'URLs des menus', 'url'),
            ]);

        if (cellEditHandler) {
            builder.setCellEditHandler(cellEditHandler);
        }

        return builder.build();
    }

    /** Fabrique la grille arborescente lazy des départements. */
    static createDepartmentsGrid(selector = '#departments-table') {
        return this._createActionGrid(selector)
            .setAjaxSource('/api/departments/tree.json')
            .setController('departments')
            .disablePagination()
            .setHeight('calc(100vh - 180px)')
            .setOptions({
                dataTree: true,
                dataTreeChildField: 'children',
                dataTreeStartExpanded: false,
                dataTreeCollapseElement: '<i class="fas fa-chevron-right"></i>',
                dataTreeExpandElement: '<i class="fas fa-chevron-down"></i>',
                rowFormatter: (row) => {
                    if (row.getData()._tree_placeholder === true) row.getElement().style.display = 'none';
                },
            })
            .setColumns([
                ColumnsFactory.id({ visible: false }),
                ColumnsFactory.text('code', 'Code', { width: 160 }),
                ColumnsFactory.text('name', 'Département'),
                ColumnsFactory.text('managers', 'Responsable(s)', {
                    width: 100,
                    widthGrow: 0,
                    widthShrink: 0,
                    headerWordWrap: true,
                    formatter: (cell) => `${(cell.getValue() || []).length} responsable(s)`,
                    tooltip: (_event, cell) => {
                        const managers = cell.getValue() || [];
                        return managers.length > 0 ? managers.join('\n') : 'Aucun responsable';
                    },
                }),
                ColumnsFactory.text('cgr_strategy', 'Stratégie CGR'),
                ColumnsFactory.text('cgr_codes', 'CGR(s)', {
                    width: 70,
                    widthGrow: 0,
                    widthShrink: 0,
                    headerWordWrap: true,
                    formatter: (cell) => `${(cell.getValue() || []).length} CGR`,
                    tooltip: (_event, cell) => {
                        const codes = cell.getValue() || [];
                        const labels = codes
                            .map((cgr) => cgr.code || '')
                            .filter(Boolean);
                        return labels.length > 0 ? labels.join('\n') : 'Aucun CGR';
                    },
                }),
            ])
            .setWithActions(['edit', 'deactivate'])
            .build();
    }

    /** Fabrique la sous-grille distante des codes CGR d’un département. */
    static createDepartmentCgrCodesGrid(selector, departmentId) {
        return this._createActionGrid(selector)
            .setAjaxSource(`/api/departments/${departmentId}/cgr-codes.json`)
            .setController('departments')
            .setHeight('300px')
            .setColumns([
                ColumnsFactory.text('type', 'Type'),
                ColumnsFactory.text('code', 'Code'),
                ColumnsFactory.text('label', 'Libellé'),
                ColumnsFactory.boolean('active', 'Actif'),
                ColumnsFactory.boolean('is_system', 'Système'),
            ])
            .setWithActions(['edit', 'deactivate'])
            .build();
    }

    /**
     * Fabrique une grille distante de double liste d’associations départementales.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @param {number|string} departmentId Identifiant du département.
     * @param {'managers'|'cgrs'} association Type d’association.
     * @param {boolean} associated Affiche les éléments déjà associés.
     * @returns {Tabulator} Instance Tabulator configurée.
     */
    static createDepartmentAssociationGrid(selector, departmentId, association, associated) {
        const suffix = associated ? 'associated' : 'available';
        const columns = association === 'managers'
            ? [
                ColumnsFactory.text('lastname', 'Nom'),
                ColumnsFactory.text('firstname', 'Prénom'),
                ColumnsFactory.text('email', 'Adresse courriel'),
            ]
            : [
                ColumnsFactory.text('type', 'Type'),
                ColumnsFactory.text('code', 'Code'),
                ColumnsFactory.text('label', 'Libellé'),
            ];

        return this._createBaseGrid(selector)
            .setAjaxSource(`/api/departments/${departmentId}/${association}/${suffix}.json`)
            .setController('departments')
            .setHeight('320px')
            .addOptions({ persistence: false })
            .addOptions({
                rowFormatter: (row) => {
                    const data = row.getData();
                    const readOnlyMessage = data.association_read_only_message;
                    row.getElement().title = readOnlyMessage
                        || 'Double-cliquez pour transférer cette ligne.';
                    if (data.can_dissociate === false) {
                        row.getElement().classList.add('association-row-readonly');
                    }
                },
            })
            .setColumns(columns)
            .build();
    }

    /**
     * Fabrique de la grille distante des utilisateurs à ajouter à un périmètre.
     * Les filtres d'en-tête sont traduits par l'API Tabulator existante.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @param {Map<number, Object>} selectedUsers Utilisateurs déjà retenus, indexés par identifiant.
     * @returns {Tabulator} Instance Tabulator.
     */
    static createBulkDepartmentsGrid(selector = '#bulk-departments-table') {
        return this._createBaseGrid(selector)
            .setAjaxSource('/api/users/bulk-departments-tree.json')
            .disablePagination()
            .setHeight('100%')
            .addOptions({
                persistence: false,
                dataTree: true,
                dataTreeStartExpanded: false,
                dataTreeChildField: 'children',
                selectableRows: false,
                layout: 'fitColumns',
            })
            .setColumns([ColumnsFactory.text('name', 'Département')])
            .build();
    }

    static createBulkAvailableUsersGrid(selector = '#bulk-available-users-table') {
        return this._createBaseGrid(selector)
            .setAjaxSource('/api/users/bulk-departments-users.json')
            .addOptions({ persistence: false, layout: 'fitColumns', rowFormatter: formatUserReadOnlyRow })
            .setColumns(this.getBulkUsersColumns())
            .build();
    }

    /**
     * Fabrique de la grille locale des utilisateurs retenus pour l'opération de masse.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @returns {Tabulator} Instance Tabulator.
     */
    static createBulkSelectedUsersGrid(selector = '#bulk-selected-users-table') {
        return this._createBaseGrid(selector)
            .setAjaxSource('/api/users/bulk-departments-assigned-users.json')
            .addOptions({ persistence: false, layout: 'fitColumns', rowFormatter: formatUserReadOnlyRow })
            .setColumns(this.getBulkUsersColumns())
            .build();
    }

    /**
     * Colonnes communes aux deux grilles de sélection de masse.
     *
     * @returns {Array<Object>} Configurations de colonnes Tabulator.
     */
    static getBulkUsersColumns() {
        return [
            ColumnsFactory.text('lastname', 'Nom'),
            ColumnsFactory.text('firstname', 'Prénom'),
            ColumnsFactory.text('email', 'Adresse courriel'),
            ColumnsFactory.text('role.code', 'Rôle'),
        ];
    }

    static createFieldAuthorizationsGrid(selector = "#fieldauthorizations-grid", options = {}) {
        const builder = this._createActionGrid(selector)
            .setAjaxSource('/api/field-authorizations.json')
            .setController('field-authorizations')
            .setHeight('calc(100vh - 240px)')
            .addOptions({ editTriggerEvent: 'dblclick' })
            .setColumns([
                ColumnsFactory.id({ visible: true }),
                ColumnsFactory.text('role.name', 'Rôle', {
                    formatter: (cell) => cell.getRow().getData().role?.name || 'N/A',
                }),
                ColumnsFactory.text('resource', 'Ressource'),
                ColumnsFactory.text('target', 'Cible', {
                    formatter: (cell) => cell.getRow().getData().target_label || cell.getRow().getData().field_label || cell.getValue(),
                    tooltip: (cell) => {
                        const data = cell.getRow().getData();
                        const target = data.target || data.field;
                        return data.target_description || data.field_description
                            ? `${data.target_description || data.field_description} (${data.resource}.${target})`
                            : `${data.resource}.${target}`;
                    },
                }),
                ColumnsFactory.select('access_level', 'Niveau d\'accès', {
                    EDIT: 'Modification',
                    VIEW: 'Lecture seule',
                    NONE: 'Aucun accès',
                }, {
                    formatter: (cell) => {
                        const value = cell.getValue();
                        const classes = {
                            EDIT: 'bg-success',
                            VIEW: 'bg-info text-dark',
                            NONE: 'bg-danger',
                        };

                        return `<span class="badge ${classes[value] || 'bg-secondary'}">${value || 'N/A'}</span>`;
                    },
                }),
            ])
            .setWithActions(['edit', 'delete']);

        if (options.cellEditHandler) builder.setCellEditHandler(options.cellEditHandler);

        return builder.build();
    }

    /**
     * Fabrique dédiée à la configuration de la grille des Demandes de Recrutement (APPLICATIONFORMS).
     * @static
     * @param {string} [selector="#applicationforms-table"] - Le sélecteur CSS cible.
     * @returns {Tabulator} L'instance finale de la grille Tabulator.
     */
    static createApplicationformsGrid(selector = "#applicationforms-table", options = {}) {
        const metadata = JSON.parse(document.querySelector(selector)?.dataset.fieldMetadata || '{}');
        const ajaxParams = {};
        if (options.archiveMode === 'archives') {
            ajaxParams.archived_only = '1';
        } else if (options.includeArchived) {
            ajaxParams.include_archived = '1';
        }
        const builder = this._createActionGrid(selector)
            .setAjaxSource('/api/applicationforms.json')
            // 💡 SUPPRESSION DE fitColumns : On autorise le comportement fitDataFill
            .setLayout("fitDataFill")
            .setController('applicationforms')
            .setHeight("calc(100vh - 180px)")
            .setColumns(getApplicationformColumns(metadata))
            .setWithActions([
                'view', 'viewpdf', 'edit', 'duplicate', 'launchValidation', 'resetValidation',
                'archive', 'restore', 'delete',
            ])
            .setOptions({
                ajaxParams,
                selectableRows: true,
                rowHeader: {
                    formatter: 'rowSelection',
                    titleFormatter: 'rowSelection',
                    headerSort: false,
                    resizable: false,
                    frozen: true,
                    headerHozAlign: 'center',
                    hozAlign: 'center',
                    width: 40,
                },
            });

        if (options.cellEditHandler) builder.setCellEditHandler(options.cellEditHandler);

        return builder.build();
    }

    /** Fabrique la grille à défilement infini des cycles de validation bloqués. */
    static createBlockedValidationGrid(selector = '#blocked-validations-table') {
        const frenchDate = (cell) => {
            const value = cell.getValue();
            return value ? new Date(`${value}T00:00:00`).toLocaleDateString('fr-FR') : '—';
        };
        return this._createActionGrid(selector)
            .setAjaxSource('/api/applicationforms/blocked-validations.json')
            .setController('applicationforms')
            .setHeight('calc(100vh - 180px)')
            .setContinuousScroll(20)
            .setLayout('fitColumns')
            .setOptions({
                placeholder: "<div class='tabulator-empty-msg p-4 text-center text-muted'>Aucun cycle de validation bloqué.</div>",
            })
            .setColumns([
                ColumnsFactory.text('number', 'DAE', { width: 90, widthGrow: 0 }),
                ColumnsFactory.text('begin_at', 'Date de début', { formatter: frenchDate }),
                ColumnsFactory.text('department', 'Département'),
                ColumnsFactory.text('blocked_steps', 'Étapes bloquées et rôles attendus', {
                    formatter: (cell) => cell.getValue()
                        .map((step) => `<div><strong>Étape ${step.sequence}</strong> — ${step.role}</div>`)
                        .join(''),
                }),
                ColumnsFactory.text('activated_at', 'Activation', { formatter: frenchDate }),
                ColumnsFactory.text('blocked_since', 'Début du blocage', { formatter: frenchDate }),
                ColumnsFactory.text('business_days', 'Ancienneté', {
                    formatter: (cell) => `${cell.getValue()} jours ouvrés`,
                }),
            ])
            .setWithActions(['overrideValidation', 'resendValidation'])
            .build();
    }

    /**
         * Fabrique dédiée à la configuration de l'arbre des Menus (MENUS).
         * @static
         * @param {string} [selector="#menus-grid"] - Le sélecteur CSS cible.
         * @returns {Tabulator} L'instance finale de la grille Tabulator.
         */
    static createMenusGrid(selector = "#menus-grid") {
        return this._createActionGrid(selector)
            .setAjaxSource('/api/menus/grid.json')
            .setController('menus')
            .setHeight('calc(100vh - 180px)')
            .addOptions({
                persistence: false, // Bloque la propagation de l'option aux colonnes
                dataTree: true,
                dataTreeStartExpanded: true,
                dataTreeChildField: "children",
                layout: "fitColumns",
                ajaxResponse: function(url, params, response) {
                    return response.data;
                }
            })
            .setColumns(getMenusColumns())
            .setWithActions(['edit', 'delete', 'moveUp', 'moveDown'])
            .build();
    }

    /**
     * Arbre des options à administrer dans l'écran d'accès par rôle.
     * Cette grille est locale au workflow : elle ne porte ni actions CRUD,
     * ni pagination distante, et accepte une sélection multiple.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @returns {Tabulator} Instance Tabulator.
     */
    static createRoleAccessMenusGrid(selector = '#role-access-menus-table') {
        return this._createBaseGrid(selector)
            .setAjaxSource('/api/menus/role-access-tree.json')
            .disablePagination()
            .setHeight('100%')
            .addOptions({
                persistence: false,
                dataTree: true,
                dataTreeStartExpanded: false,
                dataTreeChildField: 'children',
                selectableRows: true,
                layout: 'fitColumns',
            })
            .setColumns([
                ColumnsFactory.text('name', 'Option de menu'),
            ])
            .build();
    }

    /**
     * Grille locale des rôles accessibles à l'opérateur.
     * Son contenu est fourni par l'orchestrateur afin d'exclure immédiatement
     * les rôles présents dans la grille des associations.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @returns {Tabulator} Instance Tabulator.
     */
    static createRoleAccessAvailableRolesGrid(selector = '#role-access-available-roles-table') {
        return this._createBaseGrid(selector)
            .setLocalData([])
            .disablePagination()
            .setHeight('100%')
            .addOptions({ persistence: false, layout: 'fitColumns' })
            .setColumns(this.getRoleAccessColumns())
            .build();
    }

    /**
     * Grille locale des rôles qui possèdent toutes les options sélectionnées.
     *
     * @param {string} selector Sélecteur CSS cible.
     * @returns {Tabulator} Instance Tabulator.
     */
    static createRoleAccessSelectedRolesGrid(selector = '#role-access-selected-roles-table') {
        return this._createBaseGrid(selector)
            .setLocalData([])
            .disablePagination()
            .setHeight('100%')
            .addOptions({ persistence: false, layout: 'fitColumns' })
            .setColumns(this.getRoleAccessColumns())
            .build();
    }

    /**
     * Définit les colonnes partagées par les deux grilles de rôles.
     *
     * @returns {Array<Object>} Configurations de colonnes Tabulator.
     */
    static getRoleAccessColumns() {
        return [
            ColumnsFactory.text('code', 'Code', { widthGrow: 0.6 }),
            ColumnsFactory.text('name', 'Rôle'),
        ];
    }

    static createValidationSequencesDepartmentsGrid(selector = '#validation-sequences-departments-table') {
        return this._createBaseGrid(selector)
            .setAjaxSource('/api/validationsequences/departments-tree.json')
            .disablePagination()
            .setHeight('100%')
            .addOptions({ persistence: false, dataTree: true, dataTreeStartExpanded: false, dataTreeChildField: 'children', selectableRows: 'highlight', layout: 'fitColumns' })
            .setColumns([ColumnsFactory.text('name', 'Département')])
            .build();
    }

    static createValidationSequencesAvailableRolesGrid(selector = '#validation-sequences-available-roles-table') {
        return this._createBaseGrid(selector)
            .setLocalData([])
            .disablePagination()
            .setHeight('100%')
            .addOptions({ persistence: false, layout: 'fitColumns' })
            .setColumns(this.getRoleAccessColumns())
            .build();
    }

    static createValidationSequencesAssignedRolesGrid(selector = '#validation-sequences-assigned-roles-table') {
        return this._createBaseGrid(selector)
            .setLocalData([])
            .disablePagination()
            .setHeight('100%')
            .addOptions({ persistence: false, layout: 'fitColumns' })
            .setColumns([
                ...this.getRoleAccessColumns(),
                { title: 'Séquence', field: 'sequence', editor: 'number', editorParams: { min: 1, step: 1 }, sorter: 'number', hozAlign: 'center', width: 110 },
                { title: 'Délai (h)', field: 'reminder_delay_hours', editor: 'number', editorParams: { min: 1, step: 1 }, sorter: 'number', hozAlign: 'center', width: 110 },
            ])
            .build();
    }

    /**
     * Fabrique la grille des règles locales avec traitement distant complet.
     * @param {string} selector Sélecteur du conteneur.
     * @returns {Tabulator} Grille protégée par les droits fournis par l’API.
     */
    static createValidationCircuitRulesGrid(selector = '#validation-circuit-rules-grid') {
        return this._createActionGrid(selector)
            .setAjaxSource('/api/validation-circuit-rules.json')
            .setController('validation-circuit-rules')
            .setContinuousScroll(40)
            .setHeight('800px')
            .addOptions({ persistence: false })
            .setColumns([
                ColumnsFactory.text('department.name', 'Département', { formatter: 'plaintext' }),
                ColumnsFactory.text('contracttype.name', 'Type de contrat', { formatter: 'plaintext' }),
                ColumnsFactory.text('final_role.name', 'Rôle final', { formatter: 'plaintext' }),
                ColumnsFactory.text('configuration_issues', 'Configuration', {
                    headerSort: false,
                    headerFilter: false,
                    formatter: (cell) => {
                        const issues = cell.getValue() || [];
                        const status = cell.getElement().ownerDocument.createElement('span');
                        status.textContent = issues.length > 0 ? issues.join(' ') : 'Circuit utilisable.';
                        status.className = issues.length > 0 ? 'text-warning' : 'text-success';
                        return status;
                    },
                }),
            ])
            .setWithActions(['edit', 'delete'])
            .build();
    }

    /**
     * Fabrique la grille distante des habilitations réservée aux super-administrateurs.
     * @param {string} selector Sélecteur du conteneur.
     * @returns {Tabulator} Grille des habilitations révocables individuellement.
     */
    static createValidationCircuitManagersGrid(selector = '#validation-circuit-managers-grid') {
        return this._createActionGrid(selector)
            .setAjaxSource('/api/validation-circuit-rules/managers.json')
            .setController('validation-circuit-rules')
            .setContinuousScroll(20)
            .setHeight('800px')
            .addOptions({ persistence: false })
            .setColumns([
                ColumnsFactory.text('department.name', 'Département', { formatter: 'plaintext' }),
                ColumnsFactory.text('role.name', 'Rôle gestionnaire', { formatter: 'plaintext' }),
            ])
            .setWithActions(['delete'])
            .build();
    }

    static createWorkflowCommentTemplatesGrid(selector = '#validation-comment-templates-grid') {
        return this._createActionGrid(selector)
            .setAjaxSource('/api/workflow-settings/comment-templates.json')
            .setController('workflow-settings')
            .setHeight('100%')
            .setColumns([
                { title: 'Décision', field: 'decision', headerFilter: 'input' },
                { title: 'Libellé', field: 'label', headerFilter: 'input' },
                { title: 'Commentaire', field: 'content', headerFilter: 'input' },
                { title: 'Position', field: 'position', sorter: 'number' },
                { title: 'Actif', field: 'active', formatter: 'tickCross' },
            ])
            .setWithActions(['edit', 'delete'])
            .build();
    }

}
