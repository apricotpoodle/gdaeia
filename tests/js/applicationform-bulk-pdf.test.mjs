import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    buildBulkPdfUrl,
    bulkPdfSelectionError,
    openSelectedBulkPdf,
    selectedApplicationformIds,
} from '../../webroot/js/views/Applicationforms/bulk-pdf.js';

test('conserve l’ordre affiché des demandes cochées dans la grille', () => {
    const rows = [
        { id: 42, selected: true },
        { id: 17, selected: false },
        { id: 8, selected: true },
    ];
    const rowComponents = rows.map((row) => ({
        isSelected: () => row.selected,
        getData: () => ({ id: row.id }),
    }));
    const table = {
        getRows: () => rowComponents,
        getSelectedRows: () => rowComponents.filter((row) => row.isSelected()),
    };

    assert.deepEqual(selectedApplicationformIds(table), [42, 8]);
});

test('signale une sélection vide sans construire de demande PDF', () => {
    assert.equal(bulkPdfSelectionError([]), 'Sélectionnez au moins une demande.');
});

test('signale les identifiants non positifs, mal formés et répétés', () => {
    assert.equal(bulkPdfSelectionError([0]), 'La sélection de demandes est invalide.');
    assert.equal(bulkPdfSelectionError([1.5]), 'La sélection de demandes est invalide.');
    assert.equal(bulkPdfSelectionError([1, 1]), 'La sélection contient plusieurs fois la même demande.');
});

test('accepte 50 demandes et refuse une sélection de 51 demandes', () => {
    assert.equal(bulkPdfSelectionError(Array.from({ length: 50 }, (_, index) => index + 1)), null);
    assert.equal(
        bulkPdfSelectionError(Array.from({ length: 51 }, (_, index) => index + 1)),
        'La sélection ne peut pas contenir plus de 50 demandes.',
    );
});

test('construit une URL GET avec les identifiants dans leur ordre de sélection', () => {
    assert.equal(
        buildBulkPdfUrl([42, 8]),
        '/applicationforms/viewpdf-bulk?ids%5B%5D=42&ids%5B%5D=8',
    );
});

test('affiche un message sans ouvrir un onglet quand la sélection est invalide', () => {
    const messages = [];
    const openedUrls = [];
    const selections = [
        [],
        Array.from({ length: 51 }, (_, index) => index + 1),
    ];

    for (const ids of selections) {
        const rows = ids.map((id) => ({ isSelected: () => true, getData: () => ({ id }) }));
        openSelectedBulkPdf({ getRows: () => rows, getSelectedRows: () => rows }, {
            showError: (message) => messages.push(message),
            openUrl: (url) => openedUrls.push(url),
        });
    }

    assert.deepEqual(messages, [
        'Sélectionnez au moins une demande.',
        'La sélection ne peut pas contenir plus de 50 demandes.',
    ]);
    assert.deepEqual(openedUrls, []);
});

test('ouvre un nouvel onglet uniquement après validation de la sélection', () => {
    const rows = [42, 8].map((id) => ({ isSelected: () => true, getData: () => ({ id }) }));
    const table = { getRows: () => rows, getSelectedRows: () => rows };
    const openedUrls = [];

    openSelectedBulkPdf(table, {
        showError: () => assert.fail('Une sélection valide ne doit pas afficher d’erreur.'),
        openUrl: (url) => openedUrls.push(url),
    });

    assert.deepEqual(openedUrls, ['/applicationforms/viewpdf-bulk?ids%5B%5D=42&ids%5B%5D=8']);
});
