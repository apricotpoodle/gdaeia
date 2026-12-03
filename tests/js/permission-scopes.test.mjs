import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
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
        click() {
            if (this.type === 'checkbox') this.checked = !this.checked;
            this.listeners.click?.({ preventDefault() {} });
        },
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

test('les clics sur les cases modifient la sélection enregistrée', () => {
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
    controls.find(control => control.value === 'assigned').click();
    controls.find(control => control.value === 'self').click();
    saveButton.click();

    assert.deepEqual(saved, ['assigned']);
});

test('les styles Tabulator préservent les cases et les actions de cet éditeur', () => {
    const styles = readFileSync(new URL('../../webroot/css/tabulator/custom-theme.css', import.meta.url), 'utf8');

    assert.match(styles, /#permissions-catalog[^}]*\.tabulator-cell\.tabulator-editing[^}]*overflow:\s*visible/s);
    assert.match(styles, /#permissions-catalog \.permissions-scope-editor[^}]*white-space:\s*normal/s);
    assert.match(styles, /#permissions-catalog \.tabulator-cell\.tabulator-editing \.permissions-scope-editor \.form-check-input[^}]*background-image:\s*var\(--bs-form-check-bg-image\)/s);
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
