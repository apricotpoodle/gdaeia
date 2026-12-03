import assert from 'node:assert/strict';
import { test } from 'node:test';

function createElement(tagName) {
    return {
        tagName,
        children: [],
        listeners: {},
        options: [],
        className: '',
        type: '',
        value: '',
        checked: false,
        disabled: false,
        hidden: false,
        classList: { add() {} },
        textContent: '',
        appendChild(child) { this.children.push(child); return child; },
        append(...children) { this.children.push(...children); },
        addEventListener(name, callback) { this.listeners[name] = callback; },
        setAttribute() {},
        querySelector() { return null; },
        remove() {},
        focus() {},
        click() {
            if (this.type === 'checkbox') this.checked = !this.checked;
            this.listeners.click?.({ preventDefault() {} });
        },
    };
}

function descendants(element) {
    return element.children.flatMap(child => [child, ...descendants(child)]);
}

test('la grille attend un rôle et revient à la première page sans filtre au changement', async (t) => {
    const flushChange = () => new Promise((resolve) => setTimeout(resolve));
    const roleHandlers = new Map();
    const createSelect = () => {
        const select = createElement('select');
        select.addEventListener = (event, handler) => { roleHandlers.set(`${select.id}:${event}`, handler); };
        Object.defineProperty(select, 'selectedOptions', {
            get() { return this.options.filter(option => option.value === this.value); },
        });
        return select;
    };
    const roleSelect = createSelect();
    roleSelect.id = 'permissions-role';
    roleSelect.options = [
        { value: '', textContent: 'Sélectionner un rôle' },
        { value: '1', textContent: 'Admin' },
        { value: '2', textContent: 'Demandeur' },
    ];
    const sourceRoleSelect = createSelect();
    sourceRoleSelect.id = 'permissions-role-model';
    sourceRoleSelect.options = roleSelect.options.map(option => ({ ...option }));
    const copyButton = createElement('button');
    copyButton.disabled = true;
    const confirmCalls = [];
    let confirmResult = false;
    const gridHost = { hidden: true };
    const flashContainer = createElement('div');
    const elements = {
        '#permissions-role': roleSelect,
        '#permissions-role-model': sourceRoleSelect,
        '#permissions-copy-role-scopes': copyButton,
        '#permissions-catalog': gridHost,
    };
    const requests = [];
    const mutations = [];
    let resolveCopy;
    let activeGrid;

    // Tabulator et le navigateur sont les frontières externes de ce test Node.
    t.mock.method(globalThis, 'fetch', async (url, options = {}) => {
        if (options.method === 'PUT') {
            mutations.push({ url: new URL(url, 'https://example.test'), options });
            return new Promise(resolve => { resolveCopy = resolve; });
        }
        requests.push(new URL(url, 'https://example.test'));
        return { ok: true, json: async () => ({ success: true, data: [], last_page: 1 }) };
    });
    globalThis.document = {
        querySelector: (selector) => selector === 'meta[name="csrfToken"]'
            ? { getAttribute: () => 'csrf-test-token' }
            : elements[selector],
        getElementById: id => id === 'flash-container' ? flashContainer : null,
        createElement,
        body: { appendChild() {} },
    };
    globalThis.window = { confirm: message => { confirmCalls.push(message); return confirmResult; } };
    globalThis.Tabulator = class {
        constructor(selector, options) {
            assert.equal(selector, '#permissions-catalog');
            assert.equal(options.paginationMode, 'remote');
            assert.equal(options.filterMode, 'remote');
            assert.equal(options.sortMode, 'remote');
            assert.equal(options.progressiveLoad, 'scroll');
            assert.equal(options.pagination, undefined);
            assert.equal(options.paginationSize, 20);
            assert.equal(options.height, 'calc(100vh - 240px)');
            this.options = options;
            this.events = new Map();
            this.page = 1;
            this.filters = [];
            this.reload();
            activeGrid = this;
        }

        on(event, handler) { this.events.set(event, handler); }

        reload() {
            return this.options.ajaxRequestFunc(this.options.ajaxURL, { method: 'GET' }, {
                page: this.page,
                size: this.options.paginationSize,
                [this.options.dataSendParams.filter]: this.filters,
            });
        }

        replaceData() { return this.reload(); }

        destroy() { activeGrid = null; }
    };
    t.after(() => {
        delete globalThis.document;
        delete globalThis.Tabulator;
        delete globalThis.window;
    });

    await import('../../webroot/js/views/Permissions/index.js');

    assert.equal(requests.length, 0);
    assert.equal(gridHost.hidden, true);
    const changeRole = roleHandlers.get('permissions-role:change');
    assert.equal(typeof changeRole, 'function', 'Le sélecteur doit écouter l’événement change.');
    assert.equal(copyButton.disabled, true, 'Le bouton reste désactivé tant que les deux rôles sont absents.');

    roleSelect.value = '1';
    changeRole();
    await flushChange();
    assert.equal(gridHost.hidden, false);
    assert.equal(sourceRoleSelect.options.find(option => option.value === '1').hidden, true);
    assert.equal(sourceRoleSelect.options.find(option => option.value === '1').disabled, true);
    assert.equal(requests[0].pathname, '/api/permissions.json');
    assert.equal(requests[0].searchParams.get('role_id'), '1');
    const columns = Object.fromEntries(activeGrid.options.columns.map((column) => [column.field, column]));
    assert.equal(columns.role_permissions.headerSort, true);
    assert.equal(columns.role_permissions.headerFilterFunc, '=');
    assert.equal(typeof columns.role_permissions.editor, 'function');
    assert.equal(typeof activeGrid.events.get('cellEdited'), 'function');
    assert.equal(columns.role_permissions.formatter({ getValue: () => [] }).textContent, 'Non attribuée');
    assert.equal(columns.role_permissions.formatter({ getValue: () => [
        { scope_type: 'self' },
        { scope_type: 'assigned' },
    ] }).textContent, 'assigned, self');
    assert.equal(columns.menus.formatter({ getValue: () => [
        { url: '/applicationforms' },
        { url: '/applicationforms/archives' },
    ] }).textContent, '/applicationforms, /applicationforms/archives');

    let editedValue = [{ scope_type: 'assigned' }];
    const editedCell = {
        getField: () => 'role_permissions',
        getValue: () => editedValue,
        getRow: () => ({
            getData: () => ({
                id: 42,
                permission_scopes: [{ scope_type: 'all' }, { scope_type: 'assigned' }],
            }),
        }),
    };
    const editor = columns.role_permissions.editor(
        editedCell,
        callback => callback(),
        value => {
            editedValue = value;
            activeGrid.events.get('cellEdited')(editedCell);
        },
        () => {},
        { documentRef: { createElement } },
    );
    descendants(editor).find(element => element.value === 'all').click();
    descendants(editor).find(element => element.textContent === 'Enregistrer').click();
    await flushChange();

    assert.equal(mutations.length, 1, 'Enregistrer doit lancer une mutation.');
    assert.equal(mutations[0].url.pathname, '/api/permissions/roles/1/permissions/42/scopes.json');
    assert.deepEqual(JSON.parse(mutations[0].options.body), { scope_types: ['all', 'assigned'] });
    mutations.length = 0;

    activeGrid.page = 3;
    activeGrid.filters = [{ field: 'code', type: 'like', value: 'users' }];
    await activeGrid.reload();
    assert.equal(requests[1].searchParams.get('page'), '3');
    assert.equal(requests[1].searchParams.get('filters[0][value]'), 'users');

    activeGrid.page = 1;
    activeGrid.filters = [{ field: 'role_permissions', type: '=', value: 'self' }];
    await activeGrid.reload();
    assert.equal(requests[2].searchParams.get('filters[0][field]'), 'role_permissions');
    assert.equal(requests[2].searchParams.get('filters[0][type]'), '=');
    assert.equal(requests[2].searchParams.get('filters[0][value]'), 'self');

    const changeSourceRole = roleHandlers.get('permissions-role-model:change');
    sourceRoleSelect.value = '2';
    changeSourceRole();
    assert.equal(copyButton.disabled, false);

    roleSelect.value = '2';
    changeRole();
    assert.equal(sourceRoleSelect.value, '');
    assert.equal(copyButton.disabled, true);
    assert.equal(sourceRoleSelect.options.find(option => option.value === '2').hidden, true);
    assert.equal(sourceRoleSelect.options.find(option => option.value === '2').disabled, true);
    assert.equal(sourceRoleSelect.options.find(option => option.value === '1').hidden, false);
    assert.equal(sourceRoleSelect.options.find(option => option.value === '1').disabled, false);

    roleSelect.value = '3';
    changeRole();
    await flushChange();
    assert.deepEqual(Object.fromEntries(requests[3].searchParams), { role_id: '3', page: '1', size: '20' });

    roleSelect.value = '';
    changeRole();
    await flushChange();
    assert.equal(gridHost.hidden, true);
    assert.equal(activeGrid, null);
    assert.equal(requests.length, 4);

    roleSelect.value = '1';
    changeRole();
    await flushChange();
    sourceRoleSelect.value = '2';
    changeSourceRole();
    assert.equal(copyButton.disabled, false);

    copyButton.click();
    assert.equal(confirmCalls.length, 1);
    assert.match(confirmCalls[0], /Demandeur/);
    assert.match(confirmCalls[0], /Admin/);
    assert.match(confirmCalls[0], /attributions du rôle cible seront remplacées/);
    assert.equal(mutations.length, 0, 'Une annulation ne doit envoyer aucune requête.');

    confirmResult = true;
    copyButton.click();
    assert.equal(copyButton.disabled, true, 'Le bouton est désactivé pendant la copie.');
    assert.equal(mutations.length, 1);
    assert.equal(mutations[0].url.pathname, '/api/permissions/roles/1/scopes/copy-from/2.json');
    assert.equal(mutations[0].options.method, 'PUT');
    resolveCopy({
        ok: true,
        status: 200,
        json: async () => ({ success: true, message: 'Les périmètres du rôle ont été copiés.' }),
    });
    await flushChange();
    await flushChange();
    assert.equal(copyButton.disabled, false);
    assert.equal(requests.length, 6, 'La copie recharge le catalogue du rôle cible.');
    assert.equal(requests[5].searchParams.get('role_id'), '1');

    const gridAfterCopy = activeGrid;
    copyButton.click();
    assert.equal(copyButton.disabled, true);
    assert.equal(mutations.length, 2);
    resolveCopy({
        ok: false,
        status: 422,
        json: async () => ({ success: false, message: 'Le rôle modèle est incompatible.' }),
    });
    await flushChange();
    await flushChange();

    const errorToast = flashContainer.children.at(-1);
    assert.equal(errorToast.className, 'toast flash-toast flash-toast--danger show');
    assert.equal(errorToast.children[0].innerHTML, 'Le rôle modèle est incompatible.');
    assert.equal(copyButton.disabled, false);
    assert.equal(activeGrid, gridAfterCopy);
    assert.equal(requests.length, 6);
});

test('le sélecteur de rôle reste utilisable quand la commande de copie est masquée', async (t) => {
    const roleSelect = createElement('select');
    const sourceRoleSelect = createElement('select');
    const gridHost = { hidden: false };
    const elements = {
        '#permissions-role': roleSelect,
        '#permissions-role-model': sourceRoleSelect,
        '#permissions-copy-role-scopes': null,
        '#permissions-catalog': gridHost,
    };
    globalThis.document = { querySelector: selector => elements[selector] };
    t.after(() => { delete globalThis.document; });

    await import('../../webroot/js/views/Permissions/index.js?without-copy');
    roleSelect.listeners.change();
    await new Promise(resolve => setTimeout(resolve));

    assert.equal(gridHost.hidden, true);
});
