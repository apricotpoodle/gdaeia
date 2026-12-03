<?php
declare(strict_types=1);

namespace App\Test\TestCase\Policy;

use App\Model\Entity\User;
use App\Model\Entity\ValidationCircuitRule;
use App\Policy\ValidationCircuitRulePolicy;
use Authorization\IdentityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;

/** Vérifie le refus par défaut et la séparation des droits locaux. */
final class ValidationCircuitRulePolicyTest extends TestCase
{
    public function testLeRoleAdministrateurNeDonneAucunDroitImplicite(): void
    {
        $operator = new User(['role_id' => User::ROLE_ADMIN, 'issuperuser' => false]);
        $policy = new ValidationCircuitRulePolicy();
        $identity = $this->createStub(IdentityInterface::class);
        $identity->method('getOriginalData')->willReturn([]);

        $this->assertFalse($policy->canIndex($operator, new ValidationCircuitRule()));
        $this->assertFalse($policy->canManage($operator, new ValidationCircuitRule(['department_id' => 1])));
        $this->assertFalse($policy->canIndex($identity, new ValidationCircuitRule()));
        $this->assertFalse($policy->canManageGrants($operator, new ValidationCircuitRule()));
    }

    public function testLeSuperAdministrateurPeutGererLesReglesSansRoleMetier(): void
    {
        $operator = new User(['issuperuser' => true]);
        $policy = new ValidationCircuitRulePolicy();

        $this->assertTrue($policy->canIndex($operator, new ValidationCircuitRule()));
        $this->assertTrue($policy->canManage($operator, new ValidationCircuitRule(['department_id' => 1])));
        $this->assertTrue($policy->canManageGrants($operator, new ValidationCircuitRule()));
    }

    public function testLesActionsPartageesRespectentLePerimetreDeLaRegle(): void
    {
        $locator = TableRegistry::getTableLocator();
        $originalDepartments = $locator->get('Departments');
        $query = $this->createMock(SelectQuery::class);
        $query->expects($this->exactly(6))
            ->method('where')
            ->with(['Departments.id' => 1])
            ->willReturnSelf();
        $query->expects($this->exactly(6))->method('count')->willReturn(1);
        $departments = $this->createMock(Table::class);
        $departments->expects($this->exactly(6))->method('find')->willReturn($query);
        $locator->set('Departments', $departments);

        try {
            $operator = new User(['id' => 1, 'role_id' => User::ROLE_ADMIN, 'issuperuser' => false]);
            $rule = new ValidationCircuitRule(['department_id' => 1]);
            $policy = new ValidationCircuitRulePolicy();

            self::assertTrue($policy->canIndex($operator, $rule));
            self::assertTrue($policy->canManage($operator, $rule));
            self::assertTrue($policy->canAdd($operator, $rule));
            self::assertTrue($policy->canView($operator, $rule));
            self::assertTrue($policy->canEdit($operator, $rule));
            self::assertTrue($policy->canDelete($operator, $rule));
        } finally {
            $locator->set('Departments', $originalDepartments);
        }
    }
}
