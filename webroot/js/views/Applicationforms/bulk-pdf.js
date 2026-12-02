/** Limite commune à l’interface et au serveur pour l’export PDF groupé. */
export const MAX_BULK_PDF_APPLICATIONFORMS = 50;

/**
 * Retourne les identifiants sélectionnés dans l’ordre d’affichage de la grille.
 *
 * @param {object} table Grille Tabulator des demandes.
 * @returns {number[]} Identifiants des lignes cochées.
 */
export function selectedApplicationformIds(table) {
    return table.getRows('active')
        .filter((row) => row.isSelected())
        .map((row) => Number(row.getData().id));
}

/**
 * Décrit la première erreur d’une sélection PDF groupée.
 *
 * @param {number[]} ids Identifiants reçus de la grille.
 * @returns {string|null} Message français, ou null si la sélection est valide.
 */
export function bulkPdfSelectionError(ids) {
    if (!Array.isArray(ids) || ids.length === 0) {
        return 'Sélectionnez au moins une demande.';
    }
    if (ids.length > MAX_BULK_PDF_APPLICATIONFORMS) {
        return 'La sélection ne peut pas contenir plus de 50 demandes.';
    }

    const seen = new Set();
    for (const id of ids) {
        if (!Number.isSafeInteger(id) || id <= 0) {
            return 'La sélection de demandes est invalide.';
        }
        if (seen.has(id)) {
            return 'La sélection contient plusieurs fois la même demande.';
        }
        seen.add(id);
    }

    return null;
}

/**
 * Construit l’URL du PDF groupé en conservant l’ordre des identifiants.
 *
 * @param {number[]} ids Identifiants des demandes sélectionnées.
 * @returns {string} URL de la route Web du PDF groupé.
 */
export function buildBulkPdfUrl(ids) {
    const query = new URLSearchParams();
    ids.forEach((id) => query.append('ids[]', String(id)));

    return `/applicationforms/viewpdf-bulk?${query.toString()}`;
}

/**
 * Signale une sélection invalide ou ouvre le PDF groupé dans un nouvel onglet.
 *
 * @param {object} table Grille Tabulator des demandes.
 * @param {{showError: (message: string) => void, openUrl: (url: string) => void}} actions Actions d'interface.
 * @returns {boolean} Vrai lorsqu'une URL PDF a été ouverte.
 */
export function openSelectedBulkPdf(table, actions) {
    const ids = selectedApplicationformIds(table);
    const error = bulkPdfSelectionError(ids);
    if (error) {
        actions.showError(error);
        return false;
    }

    actions.openUrl(buildBulkPdfUrl(ids));
    return true;
}
