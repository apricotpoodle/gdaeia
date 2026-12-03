<?php
declare(strict_types=1);

namespace App\View\Action;

/** Commandes du domaine des permissions. */
final class PermissionsActions
{
    /** Déclenche la copie des périmètres du rôle modèle vers le rôle cible. */
    public static function copyRoleScopes(): UiAction
    {
        return new UiAction(
            UiAction::TYPE_BUTTON,
            __('Copier les périmètres'),
            null,
            '#',
            'manage',
            'Permissions',
            [
                'class' => 'btn btn-primary',
                'id' => 'permissions-copy-role-scopes',
                'disabled' => true,
            ],
        );
    }
}
