import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ColumnsFactory } from '../../webroot/js/core/Tabulator/ColumnsFactory.js';
import { ColumnFilters } from '../../webroot/js/core/Tabulator/ColumnFilters.js';

class FakeElement {
    constructor(tagName) {
        this.tagName = tagName;
        this.children = [];
        this.listeners = new Map();
        this.attributes = new Map();
        this.style = {};
        this.parentNode = null;
        this.hidden = false;
        this.value = '';
        this.checked = false;
        this.textContent = '';
    }

    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        return child;
    }

    addEventListener(name, callback) {
        const callbacks = this.listeners.get(name) || [];
        callbacks.push(callback);
        this.listeners.set(name, callbacks);
    }

    removeEventListener(name, callback) {
        this.listeners.set(name, (this.listeners.get(name) || []).filter(item => item !== callback));
    }

    dispatch(name, properties = {}) {
        const event = {
            target: this,
            stopPropagation() {},
            ...properties,
        };
        for (const callback of this.listeners.get(name) || []) callback(event);
    }

    setAttribute(name, value) {
        this.attributes.set(name, value);
    }

    getAttribute(name) {
        return this.attributes.get(name);
    }

    contains(element) {
        return this === element || this.children.some(child => child.contains(element));
    }

    remove() {
        if (!this.parentNode) return;
        this.parentNode.children = this.parentNode.children.filter(child => child !== this);
        this.parentNode = null;
    }

    focus() {
        this.focused = true;
    }

    getBoundingClientRect() {
        return { left: 10, right: 180, top: 20, bottom: 40 };
    }
}

function createFakeDocument() {
    const document = new FakeElement('document');
    document.body = new FakeElement('body');
    document.createElement = tagName => new FakeElement(tagName);
    return document;
}

function createEditor(document, initialValues = []) {
    const applied = [];
    let value = initialValues;
    const editor = ColumnFilters.multiSelectEditor(
        { getValue: () => value },
        callback => callback(),
        nextValue => {
            value = nextValue;
            applied.push(nextValue);
        },
        () => {},
        { values: { EDIT: 'Modification', VIEW: 'Lecture seule', NONE: 'Aucun accès' } },
    );

    return { editor, applied, getValue: () => value, document };
}

function withFakeDocument(callback) {
    const previousDocument = globalThis.document;
    const document = createFakeDocument();
    globalThis.document = document;

    try {
        callback(document);
    } finally {
        if (previousDocument === undefined) {
            delete globalThis.document;
        } else {
            globalThis.document = previousDocument;
        }
    }
}

test('le menu recherche les libellés, ajoute et retire des valeurs avant application', () => {
    withFakeDocument(document => {
        const { editor, applied } = createEditor(document, ['VIEW']);
        const button = editor.children[0];
        button.dispatch('click');

        const menu = document.body.children[0];
        const searchInput = menu.children[0];
        const options = menu.children[1].children;
        searchInput.value = 'lecture';
        searchInput.dispatch('input');
        assert.deepEqual(options.map(option => option.hidden), [true, false, true]);

        options[0].children[0].checked = true;
        options[0].children[0].dispatch('change');
        options[1].children[0].checked = false;
        options[1].children[0].dispatch('change');
        menu.children[2].children[2].dispatch('click');

        assert.deepEqual(applied, [['EDIT']]);
        assert.equal(document.body.children.length, 0);
        assert.equal(button.textContent, '1 sélection');

        button.dispatch('click');
        const restoredOptions = document.body.children[0].children[1].children;
        assert.deepEqual(restoredOptions.map(option => option.children[0].checked), [true, false, false]);
        document.body.children[0].children[2].children[1].dispatch('click');
        assert.deepEqual(applied, [['EDIT']]);
    });
});

test('Effacer vide le brouillon, Annuler restaure les valeurs et Appliquer retire le filtre', () => {
    withFakeDocument(document => {
        const { editor, applied } = createEditor(document, ['VIEW', 'NONE']);
        const button = editor.children[0];
        button.dispatch('click');

        let menu = document.body.children[0];
        menu.children[2].children[0].dispatch('click');
        assert.deepEqual(menu.children[1].children.map(option => option.children[0].checked), [false, false, false]);
        menu.children[2].children[1].dispatch('click');
        assert.deepEqual(applied, []);

        button.dispatch('click');
        menu = document.body.children[0];
        assert.deepEqual(menu.children[1].children.map(option => option.children[0].checked), [false, true, true]);
        menu.children[2].children[0].dispatch('click');
        menu.children[2].children[2].dispatch('click');

        assert.deepEqual(applied, [[]]);
        assert.equal(button.textContent, 'Tous');
    });
});

test('ColumnsFactory.select conserve un éditeur de cellule à choix unique', () => {
    const values = { EDIT: 'Modification', VIEW: 'Lecture seule', NONE: 'Aucun accès' };
    const column = ColumnsFactory.select('access_level', 'Niveau d’accès', values);

    assert.equal(column.editor, 'list');
    assert.deepEqual(column.editorParams.values, values);
    assert.equal(typeof column.headerFilter, 'function');
    assert.equal(column.headerFilterEmptyCheck([]), true);
    assert.equal(column.headerFilterEmptyCheck(null), true);
    assert.equal(column.headerFilterEmptyCheck(''), true);
    assert.equal(column.headerFilterFunc(['EDIT', 'NONE'], 'NONE'), true);
    assert.equal(column.headerFilterFunc(['EDIT'], 'VIEW'), false);
});
