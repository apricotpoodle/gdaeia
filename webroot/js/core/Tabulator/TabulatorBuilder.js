/**
 * file :: webroot/js/core/Tabulator/TabulatorBuilder.js
 * @class TabulatorBuilder
 * @description Implémentation du patron de conception "Builder" (Monteur).
 * Classe technique agnostique dont l'unique responsabilité est d'accumuler
 * les configurations de la grille front-end Tabulator de manière fluide (chaînage).
 * Elle ne contient aucune règle métier ou colonne par défaut.
 * @package Core\Tabulator
 * @author L'Équipe de Développement
 */
import { globalTabulatorObserver } from './TabulatorObserver.js';
import { FlashManager } from '../FlashManager.js';
import { ButtonFactory } from './ButtonFactory.js?v=20261125160000';

/**
 * Extrait l’action d’un bouton du menu global d’une grille.
 *
 * @param {Element|null} target Élément à l’origine du clic.
 * @returns {string|null} Identifiant de l’action ou null si le clic est sans effet.
 */
export function resolveGlobalAction(target) {
    const actionButton = target?.closest?.('.action-create')
        || target?.closest?.('.action-reset');

    if (!actionButton) {
        return null;
    }

    return actionButton.dataset.action
        || (actionButton.classList.contains('action-create') ? 'create' : 'reset');
}

export class TabulatorBuilder {

    /**
     * Initialise une configuration vierge avec le socle UX et l'internationalisation.
     * @param {string} selector - Le sélecteur CSS de l'élément DOM cible (ex: "#users-table").
     */
    constructor(selector) {
        /** @type {string} */
        this.selector = selector;

        /** @type {string|null} */
        this.controller = null;

        /** @type {Array<string>} */
        this.actionButtons = [];

        // Configuration par défaut de la stratégie de masquage visuel
        /** @type {string} - 'COL_HIDE' (colonne entière) ou 'CELL_MASK' (cellule par cellule) */
        this.securityStrategy = 'COL_HIDE';

        /** @type {string} - Texte affiché en cas de stratégie CELL_MASK */
        this.maskPlaceholder = 'Masqué';

        /** @type {Object} */
        this.config = {
            layout: "fitColumns",
            responsiveLayout: "collapse",
            multiSort: true,
            headerFilterLiveFilterDelay: 300,
            placeholder: "<div class='tabulator-empty-msg p-4 text-center text-muted'>Aucune donnée trouvée !</div>",
            ajaxLoader: true,
            dataLoaderLoading: "Chargement en cours...",
            paginationPosition: "top",
            locale: "fr-fr",
            langs: {
                "fr-fr": {
                    "ajax": {
                        "loading": "Chargement",
                        "error": "Erreur de chargement des données"
                    },
                    "pagination": {
                        "page_size": "Afficher :",
                        "first": "Premier",
                        "last": "Dernier",
                        "prev": "Précédent",
                        "next": "Suivant",
                        "all": "Toutes",
                        "counter": {
                            "showing": "Lignes",
                            "of": "sur",
                            "rows": "au total",
                            "pages": "sur"
                        }
                    },
                    "headerFilters": {
                        "default": "Filtrer..."
                    }
                }
            }
        };

        /** @type {{handle: Function}|null} Handler de persistance des éditions de cellules. */
        this.cellEditHandler = null;

        /** @type {((details: Object) => boolean)|null} Handler contextuel des erreurs Ajax. */
        this.ajaxErrorHandler = null;
    }

    // =========================================================================
    // 💡 EXTENSIBILITÉ & SCHÉMAS D'OPTIONS (ADR - Configuration Fluide)
    // =========================================================================

    /**
     * Schéma 1.a : Définit une seule option brute dans la configuration.
     * @param {string} key - La clé d'option Tabulator (ex: "autoResize")
     * @param {*} value - La valeur à assigner
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setOption(key, value) {
        this.config[key] = value;
        return this;
    }

    /**
     * Schéma 1.b : Remplace ou écrase la configuration globale par un nouvel objet d'options.
     * @param {Object} optionsObject - Objet contenant les options brutes Tabulator.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setOptions(optionsObject = {}) {
        this.config = { ...this.config, ...optionsObject };
        return this;
    }

    /**
     * Schéma 2 : Fusionne des options personnalisées complémentaires sans écraser la configuration existante.
     * Alias récursif pour `addOptions`.
     * @param {Object} options - Options supplémentaires à fusionner.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setExtraOptions(options = {}) {
        return this.addOptions(options);
    }

    /**
     * Schéma 2 : Fusionne des options personnalisées complémentaires avec les options par défaut.
     * @param {Object} options - Options supplémentaires à fusionner.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    addOptions(options = {}) {
        Object.keys(options).forEach(key => {
            if (typeof options[key] === 'object' && options[key] !== null && !Array.isArray(options[key])) {
                this.config[key] = { ...(this.config[key] || {}), ...options[key] };
            } else {
                this.config[key] = options[key];
            }
        });
        return this;
    }

    /**
     * Schéma 3 (Fluent) : Active ou désactive le redimensionnement automatique en fonction du conteneur.
     * @param {boolean} flag - True pour activer, False pour désactiver (ex: pour éviter les boucles Flexbox).
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setAutoResize(flag = true) {
        this.config.autoResize = flag;
        return this;
    }

    /**
     * Schéma 3 (Fluent) : Définit la disposition des colonnes.
     * @param {string} layoutMode - Ex: "fitColumns", "fitData", "fitDataFill"
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setLayout(layoutMode) {
        this.config.layout = layoutMode;
        return this;
    }

    // =========================================================================
    // MÉTHODES STANDARD DU BUILDER
    // =========================================================================

    /**
     * Force le positionnement du système de pagination et des contrôles tout en haut de la grille.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setControlsAtTop() {
        const targetTable = document.querySelector(this.selector);
        if (targetTable) {
            let containerId = `pagination-top-${targetTable.id || 'default'}`;
            let pContainer = document.getElementById(containerId);

            if (!pContainer) {
                pContainer = document.createElement("div");
                pContainer.id = containerId;
                pContainer.className = "tabulator-controls-top-wrapper mb-2 p-2 bg-light border rounded shadow-sm d-flex justify-content-between align-items-center";

                targetTable.parentNode.insertBefore(pContainer, targetTable);
            }

            this.config.paginationElement = pContainer;
        }
        return this;
    }

    /**
     * Désactive, retire et rend complètement invisible le système de pagination et ses contrôles.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    disablePagination() {
        this.config.pagination = false;
        this.config.height = "100%";

        const targetTable = document.querySelector(this.selector);
        if (targetTable) {
            const containerId = `pagination-top-${targetTable.id || 'default'}`;
            const pContainer = document.getElementById(containerId);

            if (pContainer) {
                pContainer.remove();
            }
        }

        if (this.config.paginationElement) {
            delete this.config.paginationElement;
        }
        delete this.config.paginationMode;
        delete this.config.paginationSize;
        delete this.config.paginationPosition;
        delete this.config.progressiveLoad;
        delete this.config.progressiveLoadScrollMargin;

        return this;
    }

    /**
     * Active la mémorisation de l'état de la grille (Tris et Filtres) dans le navigateur.
     * Exclut strictement la colonne d'actions de la sauvegarde structurelle.
     * @returns {TabulatorBuilder} L'instance courante pour le chaînage.
     */
    enableStatePersistence() {
        const safePath = window.location.pathname.replace(/[\/\\]/g, '-').replace(/^-+|-+$/g, '');
        const safeSelector = this.selector.replace(/[^a-zA-Z0-9_-]/g, '');

        this.config.persistenceID = `${safePath}-${safeSelector}`;
        this.config.persistenceMode = "local";
        this.config.persistence = {
            sort: true,
            filter: true,
            headerFilter: true,
            group: true,
            page: true,
            columns: false, // ["width", "visible"]
        };

        return this;
    }

    /**
     * Enregistre un écouteur d'événement directement dans la configuration native.
     * @param {string} eventName
     * @param {Function} callback
     * @returns {TabulatorBuilder}
     */
    addEvent(eventName, callback) {
        this.config[eventName] = callback;
        return this;
    }

    /**
     * Configure la persistance d'une édition inline par un handler spécialisé.
     * @param {Object} handler Handler exposant handle(cell).
     * @returns {TabulatorBuilder}
     */
    setCellEditHandler(handler) {
        if (!handler || typeof handler.handle !== 'function') {
            throw new TypeError('Le handler d’édition Tabulator doit exposer handle(cell).');
        }
        this.cellEditHandler = handler;
        return this;
    }

    /**
     * Définit un handler appelé lorsqu'une requête Ajax de la grille échoue.
     * Retourner true indique que l'erreur a été traitée et évite le message
     * générique affiché par le builder.
     *
     * @param {((details: Object) => boolean)|null} handler Handler d'erreur ou null.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setAjaxErrorHandler(handler) {
        if (handler !== null && typeof handler !== 'function') {
            throw new TypeError('Le handler d’erreur Ajax doit être une fonction ou null.');
        }
        this.ajaxErrorHandler = handler;
        return this;
    }

    /**
     * Branche le handler sur l’événement externe émis par Tabulator après une édition.
     *
     * @param {Tabulator} table Instance Tabulator construite.
     * @returns {void}
     */
    attachCellEditHandler(table) {
        if (this.cellEditHandler) {
            table.on('cellEdited', (cell) => this.cellEditHandler.handle(cell));
        }
    }

    setSecurityStrategy(strategy, placeholder = 'Masqué') {
        this.securityStrategy = strategy;
        this.maskPlaceholder = placeholder;
        return this;
    }

    setAjaxSource(url) {
        this.config.ajaxURL = url;
        return this;
    }

    /**
     * Définit une source locale pour une grille dont les lignes sont pilotées par la vue.
     *
     * @param {Array<Object>} data Données initiales de la grille.
     * @returns {this}
     */
    setLocalData(data = []) {
        this.config.data = data;
        this.config.isLocalDataSource = true;
        delete this.config.ajaxURL;
        delete this.config.progressiveLoad;
        delete this.config.progressiveLoadScrollMargin;
        delete this.config.paginationMode;
        delete this.config.filterMode;
        delete this.config.sortMode;
        delete this.config.dataSendParams;
        return this;
    }

    setRemotePagination(size = 20) {
        this.config.pagination = true;
        this.config.paginationMode = "remote";
        this.config.sortMode = "remote";
        this.config.filterMode = "remote";
        this.config.paginationSize = size;
        this.config.dataSendParams = { "sort": "sorters", "filter": "filters" };
        // Tabulator interdit d'utiliser simultanément la pagination et le
        // chargement progressif. Cette méthode remplace donc explicitement
        // le mode progressif activé par le socle commun.
        delete this.config.progressiveLoad;
        delete this.config.progressiveLoadScrollMargin;
        return this;
    }

    setColumnDefaults(defaults) {
        this.config.columnDefaults = defaults;
        return this;
    }

    setColumns(columns = []) {
        this.config.columns = columns;
        return this;
    }

    addColumns(columns = []) {
        if (!this.config.columns) this.config.columns = [];
        this.config.columns = [...this.config.columns, ...columns];
        return this;
    }

    setWithActions(buttons = ['view', 'edit', 'delete']) {
        this.actionButtons = buttons;
        return this;
    }

    addActions(extraButtons = []) {
        this.actionButtons = [...this.actionButtons, ...extraButtons];
        return this;
    }

    setController(controllerName) {
        this.controller = controllerName.trim().toLowerCase();
        return this;
    }

    /**
     * Définit la hauteur de la grille pour forcer l'apparition de l'ascenseur interne
     * de Tabulator et empêcher le défilement de la fenêtre globale du navigateur.
     * @param {string} height - Valeur CSS (ex: "100%", "400px", "calc(100vh - 150px)")
     * @returns {TabulatorBuilder} L'instance courante pour le chaînage.
     */
    setHeight(height) {
        this.config.height = height;
        return this;
    }

    /**
     * Active le défilement infini (Progressive Loading).
     * Remplace la pagination classique par un chargement transparent au défilement.
     * @param {number} size - Nombre d'enregistrements récupérés par requête Ajax.
     * @returns {this} L'instance du builder pour le chaînage.
     */
    setContinuousScroll(size = 20) {
        this.config.paginationMode = "remote";
        this.config.filterMode = "remote";
        this.config.sortMode = "remote";
        this.config.paginationSize = size;
        this.config.dataSendParams = { "sort": "sorters", "filter": "filters" };

        this.config.progressiveLoad = "scroll";
        this.config.progressiveLoadScrollMargin = 150;
        this.config.ajaxLoader = false;
        const clearProgressiveData = function () {
            // Les réponses d'un filtre distant ne doivent jamais s'ajouter aux
            // lignes chargées pour le filtre précédent.
            this.clearData();
        };
        this.config.dataFiltering = clearProgressiveData;
        this.config.headerFilterChanged = clearProgressiveData;

        const targetTable = document.querySelector(this.selector);
        if (targetTable) {
            const containerId = `pagination-top-${targetTable.id || 'default'}`;
            const pContainer = document.getElementById(containerId);
            if (pContainer) pContainer.remove();
        }
        delete this.config.paginationElement;

        return this;
    }

    /**
     * Compile et injecte la colonne "Actions" avec routage dynamique et gestion des droits.
     * @private
     */
    _compileActionColumn() {
        if (!this.actionButtons || this.actionButtons.length === 0) {
            return;
        }

        const buttonCount = this.actionButtons.length;
        const calculatedWidth = Math.max(120, (buttonCount * 36) + 30);

        const actionColumn = {
            title: typeof ButtonFactory !== 'undefined' ? ButtonFactory.getHeaderDropdown() : 'Actions',
            field: "_actions",
            headerSort: false,
            headerFilter: false,
            responsive: 0,
            hozAlign: "right",
            headerHozAlign: "right",
            // 💡 2. VERROU STRICT : Interdit à Tabulator d'étirer ou d'écraser cette colonne
            width: calculatedWidth,
            minWidth: calculatedWidth,
            maxWidth: calculatedWidth + 30,
            widthGrow: 1,
            widthShrink: 0,
            resizable: false,

            formatter: (cell) => {
                let html = '<div class="d-flex justify-content-start align-items-center ps-2">';
                const rowData = cell.getRow().getData();
                const gridRights = rowData.grid_rights || {};
                const actionPermissions = gridRights.actions || {};

                this.actionButtons.forEach(btnKey => {
                    html += ButtonFactory.getCellButton(btnKey, actionPermissions);
                });

                html += '</div>';
                return html;
            },
            cellClick: (e, cell) => {
                e.stopPropagation();
                const btn = e.target.closest('.btn-action');
                if (!btn || btn.classList.contains('disabled')) return;

                const action = btn.dataset.action;
                const target = btn.dataset.target || '_self';
                const isEvent = btn.dataset.isEvent === 'true';
                const rowData = cell.getRow().getData();
                const targetController = rowData.table_controller || this.controller;
                const id = rowData.id;

                let generatedUrl = '#';
                if (targetController && action && id) {
                    generatedUrl = `/${targetController}/${action}/${id}`;
                }

                if (action === 'overrideValidation' && rowData.override_url) {
                    generatedUrl = rowData.override_url;
                }

                if (isEvent) {
                    if (typeof globalTabulatorObserver !== 'undefined') {
                        rowData._actionUrl = generatedUrl;
                        globalTabulatorObserver.publish(`${this.selector}:action:${action}`, rowData);
                    }
                    return;
                }

                if (generatedUrl !== '#') {
                    if (target === '_blank') {
                        window.open(generatedUrl, '_blank');
                    } else {
                        window.location.href = generatedUrl;
                    }
                }
            },
        };

        const tableElement = document.querySelector(this.selector);
        const canCreateRecord = tableElement ? tableElement.getAttribute('data-can-create') === 'true' : false;
        actionColumn.title = ButtonFactory.getHeaderDropdown({ create: canCreateRecord });

        if (!this.config.columns) this.config.columns = [];
        this.config.columns.push(actionColumn);
    }

    /**
     * Finalise la construction de la grille et injecte les verrous de sécurité.
     * @returns {Tabulator} L'instance active et initialisée de Tabulator.
     */
    build() {
        this._compileActionColumn();

        const displayAjaxError = (payload, fallback = 'Impossible de charger les données.') => {
            const message = payload?.message
                || (Array.isArray(payload?.errors) ? payload.errors[0] : null)
                || fallback;

            FlashManager.error(message);
        };

        /**
         * Intercepte les réponses HTTP en erreur afin de respecter le contrat
         * JSON de l'API et d'éviter le journal d'erreur interne de Tabulator.
         *
         * @param {string} url URL appelée par Tabulator.
         * @param {RequestInit} config Configuration Fetch générée par Tabulator.
         * @returns {Promise<Object>} Charge utile Tabulator, vide en cas d'erreur.
         */
        this.config.ajaxRequestFunc = async (url, config, params = {}) => {
            try {
                const queryParts = [];
                const hasMeaningfulValue = (value) => {
                    if (Array.isArray(value)) {
                        return value.some(hasMeaningfulValue);
                    }

                    if (value !== null && typeof value === 'object') {
                        return Object.values(value).some(hasMeaningfulValue);
                    }

                    return value !== null && value !== undefined && value !== '';
                };

                const appendQueryParam = (value, key) => {
                    if (value === null || value === undefined || value === '') {
                        return;
                    }

                    if (Array.isArray(value)) {
                        value.forEach((item, index) => {
                            appendQueryParam(item, key + '[' + index + ']');
                        });

                        return;
                    }

                    if (value !== null && typeof value === 'object') {
                        Object.keys(value).forEach((childKey) => {
                            appendQueryParam(value[childKey], key + '[' + childKey + ']');
                        });

                        return;
                    }

                    queryParts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
                };

                Object.keys(params).forEach((key) => {
                    let value = params[key];
                    if (key === 'filters' && Array.isArray(value)) {
                        value = value.filter((filter) => hasMeaningfulValue(filter?.value));
                    }
                    appendQueryParam(value, key);
                });
                const requestUrl = queryParts.length > 0
                    ? url + (url.includes('?') ? '&' : '?') + queryParts.join('&')
                    : url;
                const response = await fetch(requestUrl, config);
                const payload = await response.json().catch(() => null);

                if (!response.ok) {
                    const handled = this.ajaxErrorHandler?.({ url, response, payload }) === true;
                    if (!handled) {
                        displayAjaxError(
                            payload,
                            response.status + ' ' + response.statusText,
                        );
                    }

                    return { data: [], last_page: 1 };
                }

                return payload;
            } catch (error) {
                const handled = this.ajaxErrorHandler?.({ url, error }) === true;
                if (!handled) {
                    displayAjaxError(null, error?.message || 'Impossible de charger les données.');
                }

                return { data: [], last_page: 1 };
            }
        };

        const isProgressive = this.config.progressiveLoad === "scroll";
        const isPaginationDisabled = !this.config.pagination && !isProgressive;

        if (this.securityStrategy === 'COL_HIDE') {
            this.config.ajaxResponse = function (url, params, response) {
                let rowsData = [];
                if (response && response.data && Array.isArray(response.data)) {
                    rowsData = response.data;
                } else if (Array.isArray(response)) {
                    rowsData = response;
                }

                const isFirstPage = !params.page || params.page === 1;

                if (isFirstPage && rowsData.length > 0) {
                    const finalColumnVisibility = {};
                    Object.assign(finalColumnVisibility, rowsData[0].grid_rights?.columns || {});

                    rowsData.forEach(row => {
                        if (row.grid_rights && row.grid_rights.columns) {
                            Object.keys(row.grid_rights.columns).forEach(fieldKey => {
                                if (row.grid_rights.columns[fieldKey] === false) {
                                    finalColumnVisibility[fieldKey] = false;
                                }
                            });
                        }
                    });

                    const tableInstance = this;
                    setTimeout(() => {
                        Object.keys(finalColumnVisibility).forEach(fieldKey => {
                            if (finalColumnVisibility[fieldKey] === false) {
                                tableInstance.hideColumn(fieldKey);
                            } else {
                                tableInstance.showColumn(fieldKey);
                            }
                        });
                    }, 10);
                }

                if (isPaginationDisabled) {
                    return rowsData;
                }
                return response;
            };
        } else {
            if (isPaginationDisabled) {
                this.config.ajaxResponse = function (url, params, response) {
                    if (response && response.data && Array.isArray(response.data)) {
                        return response.data;
                    }
                    return response;
                };
            }
        }

        if (this.securityStrategy === 'CELL_MASK') {
            const originalRowFormatter = this.config.rowFormatter;
            const placeholderText = this.maskPlaceholder;

            this.config.rowFormatter = function (row) {
                if (typeof originalRowFormatter === "function") {
                    originalRowFormatter(row);
                }

                const rowData = row.getData();
                if (rowData.grid_rights && rowData.grid_rights.columns) {
                    const columnPermissions = rowData.grid_rights.columns;

                    row.getCells().forEach(cell => {
                        const fieldName = cell.getColumn().getField();
                        if (columnPermissions[fieldName] === false) {
                            cell.getElement().innerHTML = `
                                <span class="text-muted text-decoration-line-through opacity-50" title="Donnée confidentielle">
                                    ${placeholderText}
                                </span>
                            `;
                        }
                    });
                }
            };
        }

        const hostElement = document.querySelector(this.selector);
        const table = new Tabulator(this.selector, this.config);
        this.attachCellEditHandler(table);
        this._installGlobalActionDelegation(table, hostElement);

        if (!this.config.ajaxURL && !this.config.isLocalDataSource) {
            console.warn("TabulatorBuilder: Aucune source Ajax configurée avant l'appel à build().");
        }

        table.on("rowClick", (e, row) => {
            if (typeof globalTabulatorObserver !== "undefined") {
                globalTabulatorObserver.publish(`${this.selector}:rowClick`, row.getData());
            }
        });

        table.on("rowDblClick", (e, row) => {
            if (typeof globalTabulatorObserver !== "undefined") {
                globalTabulatorObserver.publish(`${this.selector}:rowDblClick`, row.getData());
            }
        });

        return table;
    }

    /**
     * Installe le traitement délégué des actions du menu global de la grille.
     *
     * @param {Tabulator} table Instance Tabulator construite.
     * @param {Element|null} hostElement Conteneur DOM demandé par la vue.
     * @returns {void}
     * @private
     */
    _installGlobalActionDelegation(table, hostElement = null) {
        const tableElement = hostElement || table.element;
        if (!tableElement || !this.actionButtons.length) {
            return;
        }

        tableElement.addEventListener('click', (event) => {
            const toggleButton = event.target.closest?.('.action-menu-btn');
            if (toggleButton && tableElement.contains(toggleButton)) {
                event.preventDefault();
                event.stopPropagation();
                const dropdownContainer = toggleButton.closest('.dropdown');
                const menu = dropdownContainer?.querySelector('.dropdown-menu');
                if (!menu) {
                    return;
                }

                const isVisible = menu.style.display === 'block';
                tableElement.querySelectorAll('.dropdown-menu').forEach((dropdownMenu) => {
                    dropdownMenu.style.display = 'none';
                    dropdownMenu.classList.remove('show');
                });
                if (!isVisible) {
                    menu.style.display = 'block';
                    menu.classList.add('show');
                    const closeOnOutsideClick = (outsideEvent) => {
                        if (!dropdownContainer.contains(outsideEvent.target)) {
                            menu.style.display = 'none';
                            menu.classList.remove('show');
                            document.removeEventListener('click', closeOnOutsideClick);
                        }
                    };
                    setTimeout(() => document.addEventListener('click', closeOnOutsideClick), 10);
                }
                return;
            }

            const action = resolveGlobalAction(event.target);
            const actionButton = event.target.closest?.('.action-create, .action-reset');
            if (!action || !actionButton || !tableElement.contains(actionButton)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            if (action === 'reset') {
                table.clearHeaderFilter();
                table.clearSort();
                FlashManager.info('Filtres et tris réinitialisés.');
            }

            if (typeof globalTabulatorObserver !== 'undefined') {
                const selector = tableElement.id ? `#${tableElement.id}` : this.selector;
                globalTabulatorObserver.publish(`${selector}:action:${action}`);
            }

            const menu = actionButton.closest('.dropdown-menu');
            if (menu) {
                menu.style.display = 'none';
                menu.classList.remove('show');
            }
        }, true);
    }
}
