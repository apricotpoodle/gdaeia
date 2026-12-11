// ==============================================================================
// Fichier : webroot/js/core/Tabulator/ColumnFilters.js
// Rôle : Éditeurs et filtres personnalisés pour les en-têtes Tabulator
// ==============================================================================

/**
 * @file ColumnFilters.js
 * @description Filtres d'en-tête personnalisés pour les grilles Tabulator.
 */
export class ColumnFilters {

    /**
     * Éditeur de filtre à choix multiples. La sélection est appliquée uniquement
     * après validation explicite et reste annulable tant que le menu est ouvert.
     *
     * @static
     * @param {Object} cell Composant de filtre d'en-tête Tabulator.
     * @param {Function} onRendered Callback de rendu Tabulator.
     * @param {Function} success Callback qui transmet la sélection appliquée.
     * @param {Function} cancel Callback d'annulation Tabulator.
     * @param {{values?: Object<string, string>}} editorParams Options et libellés.
     * @returns {HTMLElement} Bouton ouvrant le menu de sélection.
     */
    static multiSelectEditor(cell, onRendered, success, cancel, editorParams = {}) {
        const container = document.createElement('div');
        container.className = 'w-100';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-secondary w-100 text-start';
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-label', 'Filtrer les valeurs');
        container.appendChild(button);

        const entries = Object.entries(editorParams.values || {}).map(([value, label]) => [
            value,
            String(label),
        ]);
        const normalize = (values) => Array.isArray(values)
            ? values.filter((value) => ['string', 'number', 'boolean'].includes(typeof value)).map(String)
            : [];
        const normalizeSearch = (value) => value
            .toLocaleLowerCase('fr-FR')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');

        let appliedValues = normalize(cell.getValue());
        let draftValues = new Set(appliedValues);
        let menu = null;
        let searchInput = null;
        let optionRows = [];

        const updateButton = () => {
            const count = appliedValues.length;
            button.textContent = count === 0
                ? 'Tous'
                : `${count} sélection${count > 1 ? 's' : ''}`;
            button.title = count === 0
                ? 'Aucun filtre appliqué'
                : `${count} valeur${count > 1 ? 's' : ''} sélectionnée${count > 1 ? 's' : ''}`;
        };

        const closeMenu = () => {
            if (!menu) return;
            document.removeEventListener('pointerdown', onOutsidePointerDown);
            document.removeEventListener('keydown', onDocumentKeyDown);
            menu.remove();
            menu = null;
            searchInput = null;
            optionRows = [];
            button.setAttribute('aria-expanded', 'false');
        };

        const onOutsidePointerDown = (event) => {
            if (!menu?.contains(event.target) && !container.contains(event.target)) {
                closeMenu();
            }
        };

        const onDocumentKeyDown = (event) => {
            if (event.key === 'Escape') {
                closeMenu();
                button.focus();
            }
        };

        const renderOptions = () => {
            const query = normalizeSearch(searchInput.value.trim());
            for (const option of optionRows) {
                option.row.hidden = !normalizeSearch(option.label).includes(query);
            }
        };

        const openMenu = () => {
            if (menu) return;

            // Relire la valeur du filtre permet de restaurer l'état après une
            // réinitialisation ou une restauration de l'état Tabulator.
            appliedValues = normalize(cell.getValue());
            updateButton();
            draftValues = new Set(appliedValues);

            menu = document.createElement('div');
            menu.className = 'bg-body border rounded shadow p-2';
            menu.setAttribute('role', 'dialog');
            menu.setAttribute('aria-label', 'Filtrer les valeurs');
            menu.style.position = 'fixed';
            menu.style.zIndex = '1080';
            menu.style.width = '240px';
            const bounds = button.getBoundingClientRect();
            menu.style.left = `${bounds.left}px`;
            menu.style.top = `${bounds.bottom}px`;

            searchInput = document.createElement('input');
            searchInput.type = 'search';
            searchInput.className = 'form-control form-control-sm mb-2';
            searchInput.placeholder = 'Rechercher une valeur';
            searchInput.setAttribute('aria-label', 'Rechercher une valeur');
            searchInput.addEventListener('input', renderOptions);
            menu.appendChild(searchInput);

            const optionsList = document.createElement('div');
            optionsList.className = 'd-flex flex-column gap-1 overflow-auto mb-2';
            optionsList.style.maxHeight = '220px';
            for (const [value, label] of entries) {
                const row = document.createElement('label');
                row.className = 'form-check d-flex align-items-center gap-2 mb-0';

                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'form-check-input mt-0';
                checkbox.checked = draftValues.has(value);
                checkbox.value = value;
                checkbox.addEventListener('change', () => {
                    if (checkbox.checked) {
                        draftValues.add(value);
                    } else {
                        draftValues.delete(value);
                    }
                });

                const labelText = document.createElement('span');
                labelText.textContent = label;
                row.appendChild(checkbox);
                row.appendChild(labelText);
                optionsList.appendChild(row);
                optionRows.push({ row, label });
            }
            menu.appendChild(optionsList);

            const actions = document.createElement('div');
            actions.className = 'd-flex justify-content-between gap-1';
            const clearButton = document.createElement('button');
            clearButton.type = 'button';
            clearButton.className = 'btn btn-sm btn-outline-secondary';
            clearButton.textContent = 'Effacer';
            clearButton.addEventListener('click', () => {
                draftValues.clear();
                for (const row of optionRows) {
                    row.row.children[0].checked = false;
                }
            });

            const cancelButton = document.createElement('button');
            cancelButton.type = 'button';
            cancelButton.className = 'btn btn-sm btn-outline-secondary';
            cancelButton.textContent = 'Annuler';
            cancelButton.addEventListener('click', closeMenu);

            const applyButton = document.createElement('button');
            applyButton.type = 'button';
            applyButton.className = 'btn btn-sm btn-primary';
            applyButton.textContent = 'Appliquer';
            applyButton.addEventListener('click', () => {
                appliedValues = entries
                    .filter(([value]) => draftValues.has(value))
                    .map(([value]) => value);
                updateButton();
                success([...appliedValues]);
                closeMenu();
            });

            actions.appendChild(clearButton);
            actions.appendChild(cancelButton);
            actions.appendChild(applyButton);
            menu.appendChild(actions);
            document.body.appendChild(menu);
            button.setAttribute('aria-expanded', 'true');
            document.addEventListener('pointerdown', onOutsidePointerDown);
            document.addEventListener('keydown', onDocumentKeyDown);
            searchInput.focus();
        };

        button.addEventListener('mousedown', (event) => event.stopPropagation());
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            if (menu) {
                closeMenu();
            } else {
                openMenu();
            }
        });
        onRendered(() => updateButton());
        updateButton();

        return container;
    }

    /**
     * Éditeur de plage de dates adaptatif avec police ultra-compacte et support du reset.
     *
     * @static
     * @param {Object} cell - Composant cellule de Tabulator.
     * @param {Function} onRendered - Callback exécuté après le rendu du DOM.
     * @param {Function} success - Callback déclenchant le filtre ({ start, end }).
     * @param {Function} cancel - Callback d'annulation.
     * @param {Object} editorParams - Paramètres d'édition optionnels.
     * @returns {HTMLElement}
     */
    static dateRangeEditor(cell, onRendered, success, cancel, editorParams) {
        const container = document.createElement("div");
        container.className = "d-flex gap-1 w-100 p-1 align-items-center justify-content-between";

        // Champ Date Début
        const inputStart = document.createElement("input");
        inputStart.type = "date";
        inputStart.className = "form-control form-control-sm p-0 text-center border-secondary-subtle";
        inputStart.style.fontSize = "0.60rem";
        inputStart.style.height = "22px";
        inputStart.title = "Date de début (laisser vide pour réinitialiser)";

        // Champ Date Fin
        const inputEnd = document.createElement("input");
        inputEnd.type = "date";
        inputEnd.className = "form-control form-control-sm p-0 text-center border-secondary-subtle";
        inputEnd.style.fontSize = "0.60rem";
        inputEnd.style.height = "22px";
        inputEnd.title = "Date de fin (laisser vide pour réinitialiser)";

        container.appendChild(inputStart);
        container.appendChild(inputEnd);

        const currentValue = cell.getValue();
        if (currentValue && typeof currentValue === 'object') {
            inputStart.value = currentValue.start || '';
            inputEnd.value = currentValue.end || '';
        }

        // Adaptation dynamique selon la largeur de la colonne (ResizeObserver)
        const updateLayout = (width) => {
            const breakpoint = editorParams?.responsiveBreakpoint || 120;
            if (width < breakpoint) {
                // Mode Étroit : Empilement vertical
                container.classList.remove("flex-row");
                container.classList.add("flex-column");
                inputStart.style.width = "100%";
                inputEnd.style.width = "100%";
            } else {
                // Mode Large : Côte à côte
                container.classList.remove("flex-column");
                container.classList.add("flex-row");
                inputStart.style.width = "48%";
                inputEnd.style.width = "48%";
            }
        };

        const resizeObserver = new ResizeObserver((entries) => {
            for (let entry of entries) {
                updateLayout(entry.contentRect.width);
            }
        });

        onRendered(() => {
            resizeObserver.observe(container);
            updateLayout(container.clientWidth);
        });

        // Propagation de la valeur et gestion du reset
        const onChange = () => {
            const startVal = inputStart.value || null;
            const endVal = inputEnd.value || null;

            if (!startVal && !endVal) {
                success(null);
            } else {
                success({ start: startVal, end: endVal });
            }
        };

        inputStart.addEventListener("change", onChange);
        inputEnd.addEventListener("change", onChange);

        inputStart.addEventListener("keydown", (e) => { if (e.key === "Escape") cancel(); });
        inputEnd.addEventListener("keydown", (e) => { if (e.key === "Escape") cancel(); });

        return container;
    }
}
