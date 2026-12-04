import assert from 'node:assert/strict';
import { test } from 'node:test';
import { FlashManager } from '../../webroot/js/core/FlashManager.js';
import { TabulatorBuilder } from '../../webroot/js/core/Tabulator/TabulatorBuilder.js?v=20261125160000';
import { globalTabulatorObserver } from '../../webroot/js/core/Tabulator/TabulatorObserver.js';

let pageNumber = 0;

async function loadUsersPage(context, { authorized = true, confirmed = true, send, reload, rejectSetData = false } = {}) {
    const events = new Map();
    const subscriptions = new Map();
    const messages = { confirmations: [], errors: [], successes: [], warnings: [] };
    const requests = [];
    let rows = [];
    let refreshes = 0;
    let click;
    let configuration;
    const tableElement = {
        id: 'users-table',
        getAttribute: () => 'false',
        addEventListener() {},
    };
    const button = {
        disabled: true,
        addEventListener(event, handler) {
            assert.equal(event, 'click');
            click = handler;
        },
    };
    const table = {
        on: (event, handler) => events.set(event, handler),
        getRows: () => rows,
        selectRow: (selectedRows) => selectedRows.forEach((row) => row.check()),
        deselectRow: () => rows.filter((row) => row.isSelected()).forEach((row) => row.uncheck()),
        async setData() {
            refreshes += 1;
            if (rejectSetData) throw new Error('Rechargement indisponible');
            await configuration.ajaxRequestFunc('/api/users.json', { method: 'GET' }, {});
            // Tabulator traite aussi la réponse vide de repli comme un chargement fini.
            events.get('dataProcessed')?.();
        },
    };
    const replaceRows = (ids) => {
        // Tabulator vide sa sélection interne avec les lignes distantes et
        // signale le vidage global sans émettre rowDeselected pour chaque ligne.
        rows = ids.map((id) => {
            let checked = false;
            return {
                getData: () => ({ id }),
                isSelected: () => checked,
                check() {
                    checked = true;
                    events.get('rowSelected')?.(this);
                },
                uncheck() {
                    checked = false;
                    events.get('rowDeselected')?.(this);
                },
            };
        });
        events.get('rowSelectionChanged')?.([], [], [], []);
        events.get('dataProcessed')?.();
    };

    function FakeTabulator(selector, options) {
        assert.equal(selector, '#users-table');
        configuration = options;
        return table;
    }
    context.mock.method(globalTabulatorObserver, 'subscribe', (event, handler) => subscriptions.set(event, handler));
    context.mock.method(FlashManager, 'success', (message) => messages.successes.push(message));
    context.mock.method(FlashManager, 'error', (message) => messages.errors.push(message));
    context.mock.method(FlashManager, 'warning', (message) => messages.warnings.push(message));
    const previousGlobals = new Map();
    const confirm = (message) => {
        messages.confirmations.push(message);
        return confirmed;
    };
    const globals = {
        document: {
            getElementById: () => null,
            querySelector(selector) {
                if (selector === '#users-table') return tableElement;
                if (selector === '#swap-user-names') return authorized ? button : null;
                if (selector === 'meta[name="csrfToken"]') return { getAttribute: () => 'csrf-123' };
                return null;
            },
        },
        Tabulator: FakeTabulator,
        window: { location: { pathname: '/users' }, confirm },
        confirm,
        fetch: async (url, options) => {
            if (url === '/api/users.json') {
                const loaded = await reload?.();
                if (loaded === false) throw new TypeError('Failed to fetch');
                if (loaded && typeof loaded === 'object') return loaded;
                return {
                    ok: true,
                    json: async () => ({ data: [], last_page: 1 }),
                };
            }
            requests.push({ url, options });
            return send ? send() : {
                ok: true,
                json: async () => ({ success: true, message: 'Échange effectué.', users_count: 2 }),
            };
        },
    };
    for (const [key, value] of Object.entries(globals)) {
        previousGlobals.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
        globalThis[key] = value;
    }
    context.after(() => {
        for (const [key, descriptor] of previousGlobals) {
            if (descriptor) {
                Object.defineProperty(globalThis, key, descriptor);
            } else {
                delete globalThis[key];
            }
        }
    });

    await import(`../../webroot/js/views/Users/index.js?test=${++pageNumber}`);
    return {
        button, replaceRows, messages, requests, configuration, table,
        doubleClickRow: (user) => subscriptions.get('#users-table:rowDblClick')?.(user),
        row: (index = 0) => rows[index],
        refreshes: () => refreshes,
        click: () => click?.(),
    };
}

test('affiche les cases à cocher uniquement quand la commande est disponible', async (context) => {
    await context.test('la grille autorisée propose la sélection par case sans sélectionner au clic sur la ligne', async (authorized) => {
        const { configuration } = await loadUsersPage(authorized);

        assert.equal(configuration.rowHeader?.formatter, 'rowSelection');
        assert.equal(configuration.selectableRows, 'highlight');
        assert.equal(configuration.progressiveLoad, 'scroll');
        assert.equal(configuration.filterMode, 'remote');
    });

    await context.test('la grille sans commande omet les cases', async (unauthorized) => {
        const { configuration } = await loadUsersPage(unauthorized, { authorized: false });

        assert.equal(configuration.rowHeader, undefined);
    });
});

test('réserve l’incarnation au double-clic sur la ligne hors de la case à cocher', async (context) => {
    const page = await loadUsersPage(context);
    const user = { id: 8, display_name: 'Jeanne Martin', grid_rights: { actions: { impersonate: true } } };
    let impersonations = 0;
    const checkbox = { setAttribute() {} };
    const action = { click: () => impersonations++ };
    const elements = new Map([
        ['.tabulator-row-header input[type="checkbox"]', checkbox],
        ['.btn-action[data-action="impersonate"]', action],
    ]);
    const row = {
        getData: () => user,
        getElement: () => ({ querySelector: (selector) => elements.get(selector) }),
    };
    page.table.getRow = (id) => id === user.id ? row : undefined;
    page.configuration.rowFormatter(row);

    const event = new Event('dblclick', { bubbles: true });
    const stopPropagation = context.mock.method(event, 'stopPropagation');
    checkbox.ondblclick?.(event);
    if (!event.cancelBubble) page.doubleClickRow(user);

    assert.equal(stopPropagation.mock.callCount(), 1);
    assert.deepEqual(page.messages.confirmations, []);
    assert.equal(impersonations, 0);

    page.doubleClickRow(user);

    assert.deepEqual(page.messages.confirmations, ['Voulez-vous vraiment vous connecter sous l’identité de Jeanne Martin ?']);
    assert.equal(impersonations, 1);
});

test('conserve la sélection lors du défilement et après un filtre distant', async (context) => {
    const page = await loadUsersPage(context);
    assert.equal(page.button.disabled, true);
    page.replaceRows([8, 12]);
    page.row().check();
    assert.equal(page.button.disabled, false);

    page.replaceRows([8, 12, 42]);
    assert.equal(page.row().isSelected(), true);
    page.row(2).check();

    page.replaceRows([]);
    page.replaceRows([17]);
    assert.equal(page.button.disabled, false);
    assert.equal(page.row().isSelected(), false);

    page.replaceRows([42, 8]);
    assert.equal(page.row().isSelected(), true);
    assert.equal(page.row(1).isSelected(), true);
    page.row().uncheck();
    page.row(1).uncheck();
    assert.equal(page.button.disabled, true);
});

test('annule l’échange sans envoyer la requête ni perdre les identifiants cochés', async (context) => {
    const page = await loadUsersPage(context, { confirmed: false });
    page.replaceRows([8, 42]);
    page.row().check();
    page.row(1).check();
    page.replaceRows([42]);

    await page.click();

    assert.match(page.messages.confirmations[0], /\b2\b.*utilisateurs/i);
    assert.deepEqual(page.requests, []);
    assert.equal(page.refreshes(), 0);
    assert.equal(page.button.disabled, false);
    page.replaceRows([8, 42]);
    assert.equal(page.row().isSelected(), true);
    assert.equal(page.row(1).isSelected(), true);
});

test('poste les identifiants et le jeton CSRF puis vide la sélection et recharge la grille', async (context) => {
    const page = await loadUsersPage(context);
    page.replaceRows([42, 8]);
    page.row().check();
    page.row(1).check();
    page.replaceRows([8]);

    await page.click();

    assert.equal(page.requests.length, 1);
    const [{ url, options }] = page.requests;
    assert.equal(url, '/api/users/swap-names.json');
    assert.equal(options.method, 'POST');
    assert.equal(options.headers['Content-Type'], 'application/json');
    assert.equal(options.headers['X-CSRF-Token'], 'csrf-123');
    assert.deepEqual(JSON.parse(options.body), { user_ids: [42, 8] });
    assert.equal(page.refreshes(), 1);
    assert.equal(page.button.disabled, true);
    page.replaceRows([42, 8]);
    assert.equal(page.row().isSelected(), false);
    assert.equal(page.row(1).isSelected(), false);
    assert.deepEqual(page.messages.successes, ['Échange effectué.']);
    assert.deepEqual(page.messages.warnings, []);
});

test('confirme l’échange et invite à actualiser la grille si le rechargement échoue', async (context) => {
    const failures = {
        'rejet de setData()': { rejectSetData: true },
        'erreur Ajax interceptée par Tabulator': { reload: async () => false },
        'réponse HTTP en erreur': {
            reload: async () => ({
                ok: false,
                status: 500,
                statusText: 'Internal Server Error',
                json: async () => ({ message: 'Erreur serveur.' }),
            }),
        },
    };
    for (const [name, failureOptions] of Object.entries(failures)) {
        await context.test(name, async (failure) => {
            const page = await loadUsersPage(failure, failureOptions);
            page.replaceRows([42, 8]);
            page.row().check();
            page.row(1).check();
            page.replaceRows([8]);

            await page.click();

            assert.equal(page.refreshes(), 1);
            assert.deepEqual(page.messages.successes, ['Échange effectué.']);
            assert.deepEqual(page.messages.errors, []);
            assert.deepEqual(page.messages.warnings, [
                'Les prénoms et noms ont été échangés. La grille n’a pas pu être actualisée. Actualisez la page.',
            ]);
            assert.equal(page.button.disabled, true);
            assert.equal(page.row().isSelected(), false);
            page.replaceRows([42, 8]);
            assert.equal(page.row().isSelected(), false);
            assert.equal(page.row(1).isSelected(), false);
        });
    }
});

test('garde la sélection après un rejet applicatif ou une panne réseau', async (context) => {
    const failures = [
        {
            name: 'rejet applicatif',
            send: async () => ({
                ok: true,
                json: async () => ({ success: false, message: 'Échange refusé.' }),
            }),
            expected: /Échange refusé/,
        },
        {
            name: 'panne réseau',
            send: async () => { throw new TypeError('Failed to fetch'); },
            expected: /Impossible d’échanger les prénoms et noms/,
        },
    ];

    for (const { name, send, expected } of failures) {
        await context.test(name, async (failure) => {
            const page = await loadUsersPage(failure, { send });
            page.replaceRows([42, 8]);
            page.row().check();
            page.replaceRows([8]);

            await page.click();

            assert.equal(page.requests.length, 1);
            assert.match(page.messages.errors[0], expected);
            assert.equal(page.refreshes(), 0);
            assert.equal(page.button.disabled, false);
            page.replaceRows([42, 8]);
            assert.equal(page.row().isSelected(), true);
        });
    }
});
