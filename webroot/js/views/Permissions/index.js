import { TabulatorFactory } from '../../core/Tabulator/TabulatorFactory.js';
import { FlashManager } from '../../core/FlashManager.js';
import { TabulatorCellEditHandler } from '../../core/Tabulator/TabulatorCellEditHandler.js';
import { TabulatorMutationClient } from '../../core/Tabulator/TabulatorMutationClient.js';
import { createPermissionScopesRequest } from './permission-scopes.js';

const roleSelect = document.querySelector('#permissions-role');
const gridSelector = '#permissions-catalog';
const gridHost = document.querySelector(gridSelector);
let grid;
let pendingChange;

roleSelect.addEventListener('change', () => {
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
                client: new TabulatorMutationClient(),
                onSuccess: () => FlashManager.success('Les périmètres attribués ont été enregistrés.'),
                onError: error => FlashManager.error(error.message),
            });
            grid = TabulatorFactory.createPermissionsGrid(gridSelector, roleId, cellEditHandler);
        }
    });
});
