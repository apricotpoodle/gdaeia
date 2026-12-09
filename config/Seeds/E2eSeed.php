<?php
declare(strict_types=1);

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Migrations\BaseSeed;

/** Crée le super-administrateur synthétique de la pile E2E jetable. */
final class E2eSeed extends BaseSeed
{
    /** @inheritDoc */
    public function run(): void
    {
        $email = getenv('E2E_ADMIN_EMAIL');
        $password = getenv('E2E_ADMIN_PASSWORD');
        if (!is_string($email) || $email === '' || !is_string($password) || $password === '') {
            throw new RuntimeException('E2E_ADMIN_EMAIL et E2E_ADMIN_PASSWORD sont obligatoires.');
        }

        $this->table('roles')->insert([
            'id' => 1,
            'base' => 0,
            'code' => 'E2E-ADMIN',
            'name' => 'Administrateur E2E',
            'sort' => 'Administrateur E2E',
        ])->saveData();

        $this->table('users')->insert([
            'id' => 1,
            'username' => 'e2e-superadmin',
            'email' => $email,
            'password' => (new DefaultPasswordHasher())->hash($password),
            'firstname' => 'Administrateur',
            'lastname' => 'E2E',
            'issuperuser' => 1,
            'role_id' => 1,
        ])->saveData();
    }
}
