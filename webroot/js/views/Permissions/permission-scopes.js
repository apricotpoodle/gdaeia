/** Trie les identifiants de périmètre selon leur ordre alphabétique. */
function sortScopeTypes(scopeTypes) {
    return [...new Set(scopeTypes)].sort((left, right) => (left < right ? -1 : left > right ? 1 : 0));
}

/** Extrait les identifiants de périmètre d’une liste ORM ou d’une sélection. */
function extractScopeTypes(value) {
    if (!Array.isArray(value)) return [];

    return sortScopeTypes(value
        .map(item => (typeof item === 'string' ? item : item?.scope_type))
        .filter(scopeType => typeof scopeType === 'string' && scopeType !== ''));
}

/**
 * Formate les périmètres d’une attribution dans l’ordre alphabétique.
 * @param {Array<Object|string>|null} assignments Attributions retournées par l’API.
 * @param {string} [emptyLabel='Non attribuée'] Texte affiché sans attribution.
 * @returns {string} Liste des périmètres ou le texte d’absence d’attribution.
 */
export function formatPermissionScopes(assignments, emptyLabel = 'Non attribuée') {
    const scopeTypes = extractScopeTypes(assignments);

    return scopeTypes.length > 0 ? scopeTypes.join(', ') : emptyLabel;
}

/**
 * Crée l’éditeur à cases à cocher avec les seuls périmètres admissibles.
 * @param {Object} cell Cellule Tabulator éditée.
 * @param {Function} onRendered Callback de rendu Tabulator.
 * @param {Function} success Valide la nouvelle liste dans Tabulator.
 * @param {Function} cancel Annule l’édition Tabulator.
 * @param {Object} [options={}] Dépendances du DOM injectables dans les tests.
 * @param {Document} [options.documentRef=document] Document utilisé par l’éditeur.
 * @returns {HTMLElement} Conteneur de l’éditeur.
 */
export function createPermissionScopesEditor(cell, onRendered, success, cancel, { documentRef = document } = {}) {
    const container = documentRef.createElement('div');
    container.className = 'permissions-scope-editor d-flex flex-column gap-2 p-2';
    const row = cell.getRow().getData();
    const current = new Set(extractScopeTypes(cell.getValue()));
    const admissible = extractScopeTypes(row.permission_scopes);
    const controls = new Map();

    for (const scopeType of admissible) {
        const label = documentRef.createElement('label');
        label.className = 'form-check d-flex align-items-center gap-2 m-0';

        const input = documentRef.createElement('input');
        input.type = 'checkbox';
        input.value = scopeType;
        input.checked = current.has(scopeType);
        input.className = 'form-check-input m-0';
        label.appendChild(input);

        const text = documentRef.createElement('span');
        text.className = 'form-check-label';
        text.textContent = scopeType;
        label.appendChild(text);
        container.appendChild(label);
        controls.set(scopeType, input);
    }

    const actions = documentRef.createElement('div');
    actions.className = 'd-flex gap-2';

    const save = documentRef.createElement('button');
    save.type = 'button';
    save.className = 'btn btn-sm btn-primary';
    save.textContent = 'Enregistrer';
    save.addEventListener('click', event => {
        event.preventDefault();
        success(admissible.filter(scopeType => controls.get(scopeType)?.checked));
    });

    const cancelButton = documentRef.createElement('button');
    cancelButton.type = 'button';
    cancelButton.className = 'btn btn-sm btn-outline-secondary';
    cancelButton.textContent = 'Annuler';
    cancelButton.addEventListener('click', event => {
        event.preventDefault();
        cancel();
    });

    actions.appendChild(save);
    actions.appendChild(cancelButton);
    container.appendChild(actions);
    onRendered(() => controls.values().next().value?.focus());

    return container;
}

/** Construit la mutation de remplacement complet des périmètres d’une permission. */
export function createPermissionScopesRequest(roleId, permissionId, value) {
    return {
        url: `/api/permissions/roles/${encodeURIComponent(roleId)}/permissions/${encodeURIComponent(permissionId)}/scopes.json`,
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ scope_types: extractScopeTypes(value) }),
    };
}
