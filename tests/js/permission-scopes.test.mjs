import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    createPermissionScopesEditor,
    createPermissionScopesRequest,
    formatPermissionScopes,
} from '../../webroot/js/views/Permissions/permission-scopes.js';

function createElement(tagName) {
    return {
        tagName,
        children: [],
        listeners: {},
        className: '',
        type: '',
        value: '',
        checked: false,
        textContent: '',
        appendChild(child) { this.children.push(child); return child; },
        addEventListener(name, callback) { this.listeners[name] = callback; },
        setAttribute() {},
        focus() {},
        click() { this.listeners.click?.({ preventDefault() {} }); },
    };
}

function descendants(element) {
    return element.children.flatMap(child => [child, ...descendants(child)]);
}

function createCell(value = [{ scope_type: 'self' }]) {
    return {
        getValue: () => value,
        getRow: () => ({
            getData: () => ({
                permission_scopes: [
                    { scope_type: 'self' },
                    { scope_type: 'assigned' },
                ],
            }),
        }),
    };
}

test('affiche les périmètres attribués dans l’ordre alphabétique', () => {
    assert.equal(formatPermissionScopes([
        { scope_type: 'self' },
        { scope_type: 'assigned' },
    ]), 'assigned, self');
    assert.equal(formatPermissionScopes([]), 'Non attribuée');
});

test('l’éditeur ne propose que les périmètres admissibles et enregistre la sélection', () => {
    let saved;
    const editor = createPermissionScopesEditor(
        createCell(),
        callback => callback(),
        value => { saved = value; },
        () => {},
        { documentRef: { createElement } },
    );
    const controls = descendants(editor).filter(element => element.tagName === 'input');
    const saveButton = descendants(editor).find(element => element.textContent === 'Enregistrer');

    assert.deepEqual(controls.map(control => control.value), ['assigned', 'self']);
    assert.equal(controls.find(control => control.value === 'self').checked, true);
    controls.find(control => control.value === 'assigned').checked = true;
    saveButton.click();

    assert.deepEqual(saved, ['assigned', 'self']);
});

test('annuler ferme l’éditeur sans valider de changement', () => {
    let saved = false;
    let cancelled = false;
    const editor = createPermissionScopesEditor(
        createCell(),
        () => {},
        () => { saved = true; },
        () => { cancelled = true; },
        { documentRef: { createElement } },
    );

    descendants(editor).find(element => element.textContent === 'Annuler').click();

    assert.equal(saved, false);
    assert.equal(cancelled, true);
});

test('construit la requête de remplacement de toutes les attributions', () => {
    const request = createPermissionScopesRequest('7', 42, ['self', 'assigned']);

    assert.equal(request.url, '/api/permissions/roles/7/permissions/42/scopes.json');
    assert.equal(request.method, 'PUT');
    assert.deepEqual(request.headers, { 'Content-Type': 'application/json' });
    assert.deepEqual(JSON.parse(request.body), { scope_types: ['assigned', 'self'] });
});
