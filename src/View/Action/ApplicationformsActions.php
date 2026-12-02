<?php
declare(strict_types=1);

namespace App\View\Action;

use App\Model\Entity\Applicationform;

/** Fabrique des commandes d'interface du domaine des demandes. */
final class ApplicationformsActions
{
    /** @return \App\View\Action\UiAction Commande de création d'une demande. */
    public static function add(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_LINK,
            __('Nouvelle demande'),
            'fa-plus',
            ['action' => 'add'],
            'add',
            'Applicationforms',
            ['class' => 'btn btn-primary'],
        );
    }

    /**
     * @param \App\Model\Entity\Applicationform $applicationform Demande à modifier.
     * @return \App\View\Action\UiAction Commande d'édition contextuelle.
     */
    public static function edit(Applicationform $applicationform, bool $requiresConfirmation = false): UiAction
    {
        return new UiAction(
            UiAction::TYPE_LINK,
            __('Éditer'),
            'fa-pen',
            ['action' => 'edit', $applicationform->id],
            'edit',
            $applicationform,
            [
                'class' => 'btn btn-sm btn-primary',
                'confirm' => $requiresConfirmation
                    ? __('Vous allez modifier une demande en cours de validation. Confirmez-vous cette opération ?')
                    : null,
            ],
        );
    }

    /**
     * @param \App\Model\Entity\Applicationform $applicationform Demande à consulter.
     * @return \App\View\Action\UiAction Commande de consultation contextuelle.
     */
    public static function view(Applicationform $applicationform): UiAction
    {
        return new UiAction(
            UiAction::TYPE_LINK,
            __('Consulter'),
            'fa-eye',
            ['action' => 'view', $applicationform->id],
            'view',
            $applicationform,
            ['class' => 'btn btn-outline-info btn-sm'],
        );
    }

    /**
     * Commande d'ouverture du PDF dans un nouvel onglet.
     *
     * @param \App\Model\Entity\Applicationform $applicationform Demande à exporter.
     * @return \App\View\Action\UiAction Commande protégée par la Policy.
     */
    public static function viewPdf(Applicationform $applicationform): UiAction
    {
        return new UiAction(
            UiAction::TYPE_LINK,
            __('Ouvrir le PDF'),
            'fa-file-pdf',
            ['action' => 'viewpdf', $applicationform->id],
            'viewpdf',
            $applicationform,
            [
                'class' => 'btn btn-sm btn-outline-warning',
                'target' => '_blank',
                'rel' => 'noopener',
            ],
        );
    }

    /**
     * Commande de duplication d'une demande depuis sa fiche.
     *
     * @param \App\Model\Entity\Applicationform $applicationform Demande source.
     * @return \App\View\Action\UiAction Commande API protégée par la Policy.
     */
    public static function duplicate(Applicationform $applicationform): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Dupliquer'),
            'fa-copy',
            '#',
            'duplicate',
            $applicationform,
            [
                'class' => 'btn btn-sm btn-outline-primary',
                'id' => 'duplicate-applicationform',
                'data-applicationform-id' => $applicationform->id,
            ],
        );
    }

    /**
     * @param \App\Model\Entity\Applicationform $applicationform Demande à supprimer.
     * @return \App\View\Action\UiAction Commande POST de suppression contextuelle.
     */
    public static function delete(Applicationform $applicationform, bool $requiresConfirmation = false): UiAction
    {
        return new UiAction(
            UiAction::TYPE_POST_LINK,
            __('Supprimer'),
            'fa-trash',
            ['action' => 'delete', $applicationform->id],
            'delete',
            $applicationform,
            [
                'confirm' => $requiresConfirmation
                    ? __(
                        '⚠️ La demande n° {0}, ses votes, ses étapes et son cycle seront définitivement supprimés. '
                        . 'Confirmez-vous cette opération ?',
                        $applicationform->id,
                    )
                    : __('⚠️ Supprimer la demande n° {0} ?', $applicationform->id),
                'class' => 'btn btn-sm btn-outline-danger',
            ],
        );
    }

    /** Commande de lancement API du cycle de validation. */
    public static function launchValidation(Applicationform $applicationform): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Lancer la validation'),
            'fa-rocket',
            '#',
            'launchValidation',
            $applicationform,
            [
                'class' => 'btn btn-sm btn-success',
                'id' => 'launch-validation',
                'data-applicationform-id' => $applicationform->id,
            ],
        );
    }

    /** Commande de remise à zéro administrative du cycle. */
    public static function resetValidation(Applicationform $applicationform): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Annuler et réinitialiser le cycle'),
            'fa-rotate-left',
            '#',
            'resetValidation',
            $applicationform,
            ['class' => 'btn btn-sm btn-outline-warning', 'id' => 'reset-validation'],
        );
    }

    /**
     * @param string $label Libellé du lien de retour.
     * @param string $class Classes CSS Bootstrap.
     * @return \App\View\Action\UiAction Commande de retour vers la liste des demandes.
     */
    public static function index(string $label = 'Retour', string $class = 'btn btn-sm btn-outline-secondary'): UiAction
    {
        return new UiAction(
            UiAction::TYPE_LINK,
            __($label),
            'fa-arrow-left',
            ['action' => 'index'],
            'index',
            'Applicationforms',
            ['class' => $class],
        );
    }

    /** Lien vers la liste des DAE archivées, protégé par le droit de lecture. */
    public static function archives(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_LINK,
            __('Archives'),
            'fa-box-archive',
            ['action' => 'archives'],
            'index',
            'Applicationforms',
            ['class' => 'btn btn-outline-secondary'],
        );
    }

    /** Filtre la grille distante sur les DAE votables par l'identité courante. */
    public static function pendingValidations(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('À valider'),
            'fa-list-check',
            '#',
            'index',
            'Applicationforms',
            [
                'id' => 'pending-validations',
                'class' => 'btn btn-outline-primary',
                'aria-pressed' => 'false',
            ],
        );
    }

    /** Commande groupée d'archivage, affichée selon la Policy. */
    public static function archiveSelected(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Archiver la sélection'),
            'fa-box-archive',
            '#',
            'archiveBulk',
            'Applicationforms',
            ['id' => 'archive-selected', 'class' => 'btn btn-outline-warning'],
        );
    }

    /** Commande groupée de restauration, affichée selon la Policy. */
    public static function restoreSelected(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Restaurer la sélection'),
            'fa-box-open',
            '#',
            'restoreBulk',
            'Applicationforms',
            ['id' => 'restore-selected', 'class' => 'btn btn-outline-success'],
        );
    }

    /** Commande protégée d'export PDF groupé des demandes cochées. */
    public static function viewPdfBulk(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Ouvrir les PDF de la sélection'),
            'fa-file-pdf',
            '#',
            'index',
            'Applicationforms',
            [
                'id' => 'viewpdf-bulk-selected',
                'class' => 'btn btn-outline-warning',
            ],
        );
    }
}
