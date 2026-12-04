import { FlashManager } from '../../core/FlashManager.js';

/** Échappe un message texte avant son rendu HTML par FlashManager. */
function escapeMessage(message) {
    const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;' };
    return message.replace(/[&<>]/g, (character) => entities[character]);
}

/**
 * Relie la sélection des lignes distantes à la commande d’échange des noms.
 *
 * @param {Tabulator} table Grille distante des utilisateurs.
 * @param {HTMLButtonElement} button Commande autorisée et rendue par le serveur.
 * @returns {(details: Object) => boolean} Handler des erreurs Ajax de la grille.
 */
export function bindUserNameSwap(table, button) {
    const selectedIds = new Set();
    let pending = false;
    let refreshing = false;
    let refreshFailed = false;
    const updateButton = () => {
        button.disabled = pending || selectedIds.size === 0;
    };

    table.on('rowSelected', (row) => {
        selectedIds.add(row.getData().id);
        updateButton();
    });
    table.on('rowDeselected', (row) => {
        selectedIds.delete(row.getData().id);
        updateButton();
    });
    table.on('dataProcessed', () => {
        // Le défilement et les filtres distants recréent les lignes sans décochage individuel.
        const selectedRows = table.getRows().filter((row) => selectedIds.has(row.getData().id) && !row.isSelected());
        table.selectRow(selectedRows);
    });
    updateButton();

    const handleAjaxError = () => {
        if (!refreshing) return false;
        refreshFailed = true;
        return true;
    };

    button.addEventListener('click', async () => {
        if (button.disabled) return;

        const ids = [...selectedIds];
        const label = ids.length === 1 ? 'utilisateur sélectionné' : 'utilisateurs sélectionnés';
        if (!confirm(`Échanger les prénoms et les noms de ${ids.length} ${label} ?`)) return;

        pending = true;
        updateButton();
        try {
            const failureMessage = 'Impossible d’échanger les prénoms et noms.';
            let message;
            try {
                const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content');
                if (!csrfToken) {
                    FlashManager.error('Jeton CSRF manquant.');
                    return;
                }

                const response = await fetch('/api/users/swap-names.json', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ user_ids: ids }),
                });
                const payload = await response.json();
                message = typeof payload?.message === 'string' && payload.message ? escapeMessage(payload.message) : '';

                if (!response.ok || payload?.success !== true) {
                    FlashManager.error(message || failureMessage);
                    return;
                }
            } catch {
                FlashManager.error(failureMessage);
                return;
            }

            selectedIds.clear();
            table.deselectRow();
            FlashManager.success(message || 'Les prénoms et noms ont été échangés.');

            // Le builder absorbe les erreurs Ajax et peut résoudre setData()
            // avec des données vides ; son handler fournit le résultat fiable.
            refreshFailed = false;
            refreshing = true;
            try {
                await table.setData();
            } catch {
                refreshFailed = true;
            } finally {
                refreshing = false;
            }
            if (refreshFailed) {
                FlashManager.warning('Les prénoms et noms ont été échangés. La grille n’a pas pu être actualisée. Actualisez la page.');
            }
        } finally {
            pending = false;
            updateButton();
        }
    });

    return handleAjaxError;
}
