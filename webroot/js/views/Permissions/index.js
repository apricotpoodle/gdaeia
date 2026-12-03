import { TabulatorFactory } from '../../core/Tabulator/TabulatorFactory.js';
import { FlashManager } from '../../core/FlashManager.js';
import { TabulatorCellEditHandler } from '../../core/Tabulator/TabulatorCellEditHandler.js';
import { TabulatorMutationClient } from '../../core/Tabulator/TabulatorMutationClient.js';
import { createPermissionScopesRequest } from './permission-scopes.js';

const roleSelect = document.querySelector('#permissions-role');
const sourceRoleSelect = document.querySelector('#permissions-role-model');
const copyButton = document.querySelector('#permissions-copy-role-scopes');
const gridSelector = '#permissions-catalog';
const gridHost = document.querySelector(gridSelector);
const mutationClient = new TabulatorMutationClient();
let grid;
let pendingChange;
let copying = false;

function updateCopyButton() {
    if (!copyButton) return;

    copyButton.disabled = copying || !roleSelect.value || !sourceRoleSelect.value;
}

function updateSourceRoleOptions() {
    const targetRoleId = roleSelect.value;
    if (sourceRoleSelect.value === targetRoleId) sourceRoleSelect.value = '';

    for (const option of sourceRoleSelect.options) {
        const isTarget = option.value !== '' && option.value === targetRoleId;
        option.hidden = isTarget;
        option.disabled = isTarget;
    }

    updateCopyButton();
}

/** Recharge la grille depuis la première page pour le rôle actuellement sélectionné. */
function scheduleGridRefresh() {
    clearTimeout(pendingChange);
    // Tabulator initialise la grille dans une tâche différée. Regrouper les
    // changements évite de reconstruire le conteneur pour une sélection déjà passée.
    pendingChange = setTimeout(() => {
        grid?.destroy();
        grid = undefined;
        gridHost.hidden = roleSelect.value === '';

        // Une nouvelle instance repart en page 1 sans reprendre les anciens filtres.
        if (!gridHost.hidden) {
            const roleId = roleSelect.value;
            const cellEditHandler = new TabulatorCellEditHandler({
                editableFields: ['role_permissions'],
                requestFactory: cell => createPermissionScopesRequest(
                    roleId,
                    cell.getRow().getData().id,
                    cell.getValue(),
                ),
                responseMapper: payload => ({ role_permissions: payload.data }),
                client: mutationClient,
                onSuccess: () => FlashManager.success('Les périmètres attribués ont été enregistrés.'),
                onError: error => FlashManager.error(error.message),
            });
            grid = TabulatorFactory.createPermissionsGrid(gridSelector, roleId, cellEditHandler);
        }
    });
}

roleSelect.addEventListener('change', () => {
    updateSourceRoleOptions();
    scheduleGridRefresh();
});
sourceRoleSelect.addEventListener('change', updateCopyButton);
updateSourceRoleOptions();

copyButton?.addEventListener('click', async () => {
    if (copyButton.disabled) return;

    const targetRoleId = roleSelect.value;
    const sourceRoleId = sourceRoleSelect.value;
    const targetRoleName = roleSelect.selectedOptions[0].textContent;
    const sourceRoleName = sourceRoleSelect.selectedOptions[0].textContent;
    const message = `Copier les périmètres du rôle « ${sourceRoleName} » vers le rôle « ${targetRoleName} » ?\n\n`
        + 'Toutes les attributions du rôle cible seront remplacées.';
    if (!window.confirm(message)) return;

    copying = true;
    updateCopyButton();

    try {
        await mutationClient.send({
            url: `/api/permissions/roles/${encodeURIComponent(targetRoleId)}/scopes/copy-from/`
                + `${encodeURIComponent(sourceRoleId)}.json`,
            method: 'PUT',
        });
        FlashManager.success('Les périmètres du rôle ont été copiés.');

        if (roleSelect.value === targetRoleId) scheduleGridRefresh();
    } catch (error) {
        FlashManager.error(error.message.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;'));
    } finally {
        copying = false;
        updateCopyButton();
    }
});
