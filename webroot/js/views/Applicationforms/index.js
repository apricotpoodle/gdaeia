// ==============================================================================
// Fichier : webroot/js/views/Applicationforms/index.js
// Rôle : Orchestrateur de la vue Index des Demandes de Recrutement
// Standard : Module ES6 & Event-Driven (Miroir de Users/index.js)
// ==============================================================================

import { TabulatorFactory } from '../../core/Tabulator/TabulatorFactory.js?v=20261125160000';
import { globalTabulatorObserver } from '../../core/Tabulator/TabulatorObserver.js';
import { FlashManager } from '../../core/FlashManager.js';
import {
    openSelectedBulkPdf,
} from './bulk-pdf.js';

const tableSelector = "#applicationforms-table";
const isArchivePage = window.location.pathname.replace(/\/$/, '') === '/applicationforms/archives';
const includeArchivedCheckbox = document.querySelector('#include-archived');
const includeArchivedInitially = new URLSearchParams(window.location.search).get('include_archived') === '1';
const pendingValidationButton = document.querySelector('#pending-validations');
let pendingValidationActive = false;
let pendingValidationCountBadge = null;
if (includeArchivedCheckbox) includeArchivedCheckbox.checked = includeArchivedInitially;
if (pendingValidationButton) {
    pendingValidationCountBadge = document.createElement('span');
    pendingValidationCountBadge.className = 'badge bg-secondary ms-1';
    pendingValidationCountBadge.setAttribute('aria-hidden', 'true');
    pendingValidationButton.append(pendingValidationCountBadge);
}

// 1. Instanciation de la grille du domaine, avec le filtre d'archive de la page.
const applicationformsTable = TabulatorFactory.createApplicationformsGrid(tableSelector, {
    archiveMode: isArchivePage ? 'archives' : 'current',
    includeArchived: includeArchivedInitially,
});

function gridQueryParameters() {
    return {
        include_archived: includeArchivedCheckbox?.checked ? '1' : undefined,
        pending_validation: pendingValidationActive ? '1' : undefined,
    };
}

async function refreshPendingValidationCount() {
    if (!pendingValidationButton || !pendingValidationCountBadge) return;

    try {
        const response = await fetch('/api/applicationforms/pending-validation-count.json', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        const payload = await response.json();
        if (!response.ok || !Number.isInteger(payload.count)) {
            throw new Error('Le compteur des demandes à valider est indisponible.');
        }

        pendingValidationCountBadge.textContent = String(payload.count);
        pendingValidationButton.setAttribute('aria-label', `À valider : ${payload.count}`);
    } catch {
        pendingValidationCountBadge.hidden = true;
    }
}

pendingValidationButton?.addEventListener('click', () => {
    pendingValidationActive = !pendingValidationActive;
    pendingValidationButton.setAttribute('aria-pressed', String(pendingValidationActive));
    pendingValidationButton.classList.toggle('active', pendingValidationActive);
    applicationformsTable.setData('/api/applicationforms.json', gridQueryParameters());
});
void refreshPendingValidationCount();

async function postArchiveTransition(url, ids = null) {
    const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content');
    if (!csrfToken) throw new Error('Jeton CSRF manquant.');
    const payload = { _csrfToken: csrfToken };
    if (Array.isArray(ids)) payload.ids = ids;

    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'X-CSRF-Token': csrfToken,
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(payload),
    });
    const result = await response.json();
    if (!response.ok || !result.success) {
        throw new Error(result.message || 'La modification de l’archive a échoué.');
    }

    FlashManager.success(result.message);
    await applicationformsTable.replaceData();
    await refreshPendingValidationCount();
}

function selectedApplicationformIds() {
    return applicationformsTable.getSelectedData().map((row) => Number(row.id));
}

async function transitionSelected(action) {
    const ids = selectedApplicationformIds();
    if (ids.length === 0) {
        FlashManager.error('Sélectionnez au moins une demande.');
        return;
    }
    const archive = action === 'archive';
    const verb = archive ? 'archiver' : 'restaurer';
    if (!confirm(`Confirmez-vous l’action « ${verb} » sur ${ids.length} demande(s) ?`)) return;

    try {
        await postArchiveTransition(`/api/applicationforms/${archive ? 'archive' : 'restore'}-bulk.json`, ids);
    } catch (error) {
        FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
    }
}

includeArchivedCheckbox?.addEventListener('change', () => {
    applicationformsTable.setData('/api/applicationforms.json', gridQueryParameters());
});

document.querySelector('#archive-selected')?.addEventListener('click', () => transitionSelected('archive'));
document.querySelector('#restore-selected')?.addEventListener('click', () => transitionSelected('restore'));
document.querySelector('#viewpdf-bulk-selected')?.addEventListener('click', () => {
    openSelectedBulkPdf(applicationformsTable, {
        showError: (message) => FlashManager.error(message),
        openUrl: (url) => window.open(url, '_blank', 'noopener'),
    });
});

// 2. Écouteurs d'événements Pub/Sub sur le bus global
if (globalTabulatorObserver) {

    // Signal d'action : Clic sur "Créer" dans le menu engrenage d'en-tête
    globalTabulatorObserver.subscribe(`${tableSelector}:action:create`, () => {
        window.location.href = '/applicationforms/add';
    });

    // Signal d'action : Clic sur le bouton de ligne "Consulter"
    globalTabulatorObserver.subscribe(`${tableSelector}:action:view`, (demande) => {
        window.location.href = demande._actionUrl;
    });

    // Signal d'action : Clic sur le bouton de ligne "Éditer"
    globalTabulatorObserver.subscribe(`${tableSelector}:action:edit`, (demande) => {
        window.location.href = demande._actionUrl;
    });

    globalTabulatorObserver.subscribe(`${tableSelector}:action:duplicate`, async (demande) => {
        if (!confirm(`Dupliquer la demande n° ${demande.id} en brouillon ?`)) return;
        try {
            const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content');
            if (!csrfToken) throw new Error('Jeton CSRF manquant.');
            const response = await fetch(`/api/applicationforms/${demande.id}/duplicate.json`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ _csrfToken: csrfToken }),
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) throw new Error(payload.message || 'La duplication a échoué.');
            FlashManager.success(payload.message);
            window.location.href = `/applicationforms/edit/${payload.details?.id ?? payload.data?.id ?? ''}`;
        } catch (error) {
            FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
        }
    });

    globalTabulatorObserver.subscribe(`${tableSelector}:action:archive`, async (demande) => {
        if (!confirm(`Archiver la demande n° ${demande.id} ?`)) return;
        try {
            await postArchiveTransition(`/api/applicationforms/${demande.id}/archive.json`);
        } catch (error) {
            FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
        }
    });

    globalTabulatorObserver.subscribe(`${tableSelector}:action:restore`, async (demande) => {
        if (!confirm(`Restaurer la demande n° ${demande.id} ?`)) return;
        try {
            await postArchiveTransition(`/api/applicationforms/${demande.id}/restore.json`);
        } catch (error) {
            FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
        }
    });

    globalTabulatorObserver.subscribe(`${tableSelector}:action:launchValidation`, async (demande) => {
        if (!confirm(`Lancer le cycle de validation de la demande n° ${demande.id} ?`)) return;
        try {
            const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content');
            if (!csrfToken) throw new Error('Jeton CSRF manquant.');
            const response = await fetch(`/api/applicationforms/${demande.id}/validation/start.json`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ _csrfToken: csrfToken }),
            });
            const body = await response.text();
            let payload;
            try { payload = JSON.parse(body); } catch (_) { throw new Error(`Réponse serveur inattendue (${response.status}) : ${body.slice(0, 160)}`); }
            if (!response.ok || !payload.success) throw new Error(payload.message || 'Le cycle ne peut pas être lancé.');
            FlashManager.success(payload.message);
            const row = applicationformsTable.getRow(demande.id);
            if (row) {
                const rowData = row.getData();
                await row.update({
                    grid_rights: {
                        ...rowData.grid_rights,
                        actions: {
                            ...rowData.grid_rights?.actions,
                            launchValidation: false,
                        },
                    },
                });
            }
            await applicationformsTable.replaceData();
            await refreshPendingValidationCount();
        } catch (error) {
            FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
        }
    });

    globalTabulatorObserver.subscribe(`${tableSelector}:action:resetValidation`, async (demande) => {
        const confirmation = `Remettre à zéro le cycle de la demande n° ${demande.id} ?\n\nCette opération supprime définitivement les étapes et les votes du cycle. La demande elle-même reste inchangée.`;
        if (!confirm(confirmation)) return;
        try {
            const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content');
            if (!csrfToken) throw new Error('Jeton CSRF manquant.');
            const response = await fetch(`/api/applicationforms/${demande.id}/validation/reset.json`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ _csrfToken: csrfToken }),
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) throw new Error(payload.message || 'Le cycle ne peut pas être remis à zéro.');
            FlashManager.success(payload.message);
            await applicationformsTable.replaceData();
            await refreshPendingValidationCount();
        } catch (error) {
            FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
        }
    });

    // Signal d'action : Suppression asynchrone (AJAX / Fetch) avec jeton CSRF
    globalTabulatorObserver.subscribe(`${tableSelector}:action:delete`, async (demande) => {
        const posteTitle = demande.jobtitle || `#${demande.id}`;
        const demandeId = demande.id;
        if (confirm(`⚠️ ATTENTION : Êtes-vous sûr de vouloir supprimer définitivement la demande n° ${demandeId} ("${posteTitle}") ?`)) {
            try {
                // Extraction du jeton CSRF injecté par le Layout principal
                const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content');
                if (!csrfToken) throw new Error("Jeton CSRF manquant.");

                const response = await fetch(demande._actionUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-Token': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                if (response.ok) {
                    applicationformsTable.deleteRow(demande.id);
                    FlashManager.success(`La demande pour le poste <strong>${posteTitle}</strong> a été supprimée.`);
                } else {
                    let serverMessage = `Erreur serveur (Code ${response.status})`;
                    try {
                        const errorPayload = await response.json();
                        if (errorPayload && errorPayload.message) {
                            serverMessage = errorPayload.message;
                        }
                    } catch (e) {
                        console.warn("La réponse d'erreur du serveur n'est pas un JSON valide.");
                    }
                    throw new Error(serverMessage);
                }
            } catch (error) {
                console.error("Erreur lors de la suppression :", error);
                FlashManager.error(`<strong>Action refusée :</strong> ${error.message}`);
            }
        }
    });
}
