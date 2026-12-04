import assert from 'node:assert/strict';
import { test } from 'node:test';
import { TabulatorFactory } from '../../webroot/js/core/Tabulator/TabulatorFactory.js';

class FakeTable {
    handlers = new Map();
    selected = [];
    deselectCalls = 0;

    on(eventName, callback) {
        this.handlers.set(eventName, callback);
    }

    emit(eventName, ...args) {
        this.handlers.get(eventName)?.(...args);
    }

    getSelectedRows() {
        return this.selected.map((data) => ({ getData: () => data }));
    }

    deselectRow() {
        this.deselectCalls += 1;
        this.selected = [];
    }
}

function createTimers() {
    let nextId = 0;
    const pending = new Map();

    return {
        setTimeout(callback, delay) {
            const id = ++nextId;
            pending.set(id, { callback, delay });
            return id;
        },
        clearTimeout(id) {
            pending.delete(id);
        },
        runPending() {
            const callbacks = [...pending.values()];
            pending.clear();
            callbacks.forEach(({ callback }) => callback());
        },
        get pendingCount() {
            return pending.size;
        },
    };
}

function createRow(table, data) {
    return {
        toggleCalls: 0,
        treeToggle() {
            this.toggleCalls += 1;
        },
        getData: () => data,
        select() {
            table.selected = [data];
        },
    };
}

test('la grille désactive la sélection automatique au clic', () => {
    const originalCreateBaseGrid = TabulatorFactory._createBaseGrid;
    const options = {};
    const builder = {
        setAjaxSource() { return this; },
        disablePagination() { return this; },
        setHeight() { return this; },
        addOptions(value) { Object.assign(options, value); return this; },
        setColumns() { return this; },
        build() { return this; },
    };

    TabulatorFactory._createBaseGrid = () => builder;
    try {
        TabulatorFactory.createBulkDepartmentsGrid();
    } finally {
        TabulatorFactory._createBaseGrid = originalCreateBaseGrid;
    }

    assert.equal(options.selectableRows, false, 'seul le double clic pilote la sélection');
});

test('un clic déplie l’arbre et un double clic sélectionne une seule ligne', async (t) => {
    const previousDocument = globalThis.document;
    const previousWindow = globalThis.window;
    const originalFactories = {
        departments: TabulatorFactory.createBulkDepartmentsGrid,
        availableUsers: TabulatorFactory.createBulkAvailableUsersGrid,
        selectedUsers: TabulatorFactory.createBulkSelectedUsersGrid,
    };
    const departmentsTable = new FakeTable();
    const availableUsersTable = new FakeTable();
    const selectedUsersTable = new FakeTable();
    const timers = createTimers();

    TabulatorFactory.createBulkDepartmentsGrid = () => departmentsTable;
    TabulatorFactory.createBulkAvailableUsersGrid = () => availableUsersTable;
    TabulatorFactory.createBulkSelectedUsersGrid = () => selectedUsersTable;
    globalThis.document = {
        querySelector: (selector) => selector === 'meta[name="csrfToken"]' ? null : {},
    };
    globalThis.window = timers;

    t.after(() => {
        TabulatorFactory.createBulkDepartmentsGrid = originalFactories.departments;
        TabulatorFactory.createBulkAvailableUsersGrid = originalFactories.availableUsers;
        TabulatorFactory.createBulkSelectedUsersGrid = originalFactories.selectedUsers;
        if (previousDocument === undefined) delete globalThis.document;
        else globalThis.document = previousDocument;
        if (previousWindow === undefined) delete globalThis.window;
        else globalThis.window = previousWindow;
    });

    await import(`../../webroot/js/views/Users/bulk-departments.js?test=${Date.now()}`);

    const clickTarget = { closest: () => null };
    const clickedRow = createRow(departmentsTable, { id: 1 });
    departmentsTable.emit('rowClick', { target: clickTarget }, clickedRow);

    assert.equal(clickedRow.toggleCalls, 0, 'le dépliage attend la fin du délai du clic simple');
    timers.runPending();
    assert.equal(clickedRow.toggleCalls, 1, 'le clic simple bascule la branche');
    assert.deepEqual(departmentsTable.selected, [], 'le clic simple ne sélectionne pas la ligne');

    departmentsTable.selected = [{ id: 1 }];
    const doubleClickedRow = createRow(departmentsTable, { id: 2 });
    departmentsTable.emit('rowClick', { target: clickTarget }, doubleClickedRow);
    departmentsTable.emit('rowClick', { target: clickTarget }, doubleClickedRow);
    departmentsTable.emit('rowDblClick', { target: clickTarget }, doubleClickedRow);

    assert.equal(timers.pendingCount, 0, 'le double clic annule le dépliage différé');
    timers.runPending();
    assert.equal(doubleClickedRow.toggleCalls, 0, 'le double clic ne bascule pas la branche');
    assert.deepEqual(departmentsTable.selected, [{ id: 2 }], 'le double clic remplace la sélection');
    assert.equal(departmentsTable.deselectCalls, 1, 'la sélection précédente est retirée');

    departmentsTable.emit('rowClick', { target: clickTarget }, doubleClickedRow);
    departmentsTable.emit('rowClick', { target: clickTarget }, doubleClickedRow);
    departmentsTable.emit('rowDblClick', { target: clickTarget }, doubleClickedRow);
    assert.deepEqual(departmentsTable.selected, [{ id: 2 }], 'un second double clic conserve la sélection');
    assert.equal(departmentsTable.deselectCalls, 1, 'la ligne sélectionnée ne se désélectionne pas');
});
