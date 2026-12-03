<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Model\Entity\User;
use App\Model\Entity\ValidationCircuitManager;
use App\Policy\ValidationCircuitManagerPolicy;
use Cake\TestSuite\TestCase;

/** Vérifie que seules les opérations de lecture et de retrait sont accordées. */
final class ValidationCircuitManagerPolicyTest extends TestCase
{
    public function testLesDesignationsSontReserveesAuSuperAdministrateur(): void
    {
        $policy = new ValidationCircuitManagerPolicy();
        $manager = new ValidationCircuitManager();
        $operator = new User(['issuperuser' => false]);
        $superAdministrator = new User(['issuperuser' => true]);

        self::assertFalse($policy->canView($operator, $manager));
        self::assertFalse($policy->canEdit($operator, $manager));
        self::assertFalse($policy->canDelete($operator, $manager));
        self::assertTrue($policy->canView($superAdministrator, $manager));
        self::assertFalse($policy->canEdit($superAdministrator, $manager));
        self::assertTrue($policy->canDelete($superAdministrator, $manager));
    }
}
