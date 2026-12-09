<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/** Rôles référencés par la matrice complète des permissions des DAE. */
final class ApplicationformAssistantRolesFixture extends TestFixture
{
    public string $table = 'roles';

    public function init(): void
    {
        foreach (['Admin', 'Demandeur', 'Pôle', 'RRH', 'DRH', 'CG', 'Direction'] as $index => $name) {
            $this->records[] = ['id' => $index + 1, 'code' => 'role-' . ($index + 1), 'name' => $name, 'sort' => $name];
        }
        parent::init();
    }
}
