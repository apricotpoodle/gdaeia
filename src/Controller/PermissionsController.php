<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Role;

/** Écran d’audit du catalogue des permissions. */
final class PermissionsController extends AppController
{
    /** Affiche le sélecteur de rôles et la grille du catalogue. */
    public function index(): void
    {
        $permission = $this->fetchTable('Permissions')->newEmptyEntity();
        $this->Authorization->authorize($permission, 'index');

        $roles = $this->fetchTable('Roles')->find(
            'list',
            keyField: Role::FIELD_ID,
            valueField: Role::FIELD_NAME,
        )
            ->orderByAsc('Roles.' . Role::FIELD_NAME)
            ->toArray();
        $this->set(compact('roles'));
    }
}
