<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integration\Service;

use App\Model\Entity\Applicationform;
use App\Model\Entity\Applicationvalidationstep;
use App\Service\Metadata\FieldMetadataProviderInterface;
use App\Service\Pdf\ApplicationformPdfService;
use Authorization\IdentityInterface;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;
use ReflectionMethod;

/** Vérifie les étapes chargées par la génération du PDF sur MySQL. */
final class ApplicationformPdfServiceIntegrationTest extends TestCase
{
    protected array $fixtures = [
        'app.Applicationforms',
        'app.Applicationvalidationsteps',
        'app.Roles',
        'app.Users',
        'app.Validations',
        'app.Validationsequences',
        'app.Validationstatuses',
        'app.ValidationWorkflowRuns',
    ];

    public function testLeServiceChargeLesEtapesDuCycleParRunSansFiltrerCellesSupprimees(): void
    {
        $connection = ConnectionManager::get('test');
        $timestamp = '2026-07-03 10:00:00';
        $connection->insert('validation_workflow_runs', [
            'id' => 10,
            'applicationform_id' => 1,
            'started_by_user_id' => 1,
            'state' => 'en_attente',
            'started_at' => $timestamp,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
        $connection->update('applicationvalidationsteps', [
            'validation_workflow_run_id' => 10,
            'sequence_number' => 1,
            'state' => 'en_attente',
            'deleted' => $timestamp,
        ], ['id' => 1]);
        $this->addLegacyStep();
        $this->addForeignStepToRun($timestamp);
        $this->addUnvotedStepToRun($timestamp);
        $connection->update('validations', [
            'applicationvalidationstep_id' => 1,
            'deleted' => null,
            'obs' => 'Commentaire du cycle courant',
        ], ['id' => 1]);

        $runs = TableRegistry::getTableLocator()->get('ValidationWorkflowRuns');
        $run = $runs->find()->where(['ValidationWorkflowRuns.id' => 10])->first();
        $this->assertNotNull($run);
        $runSteps = TableRegistry::getTableLocator()->get('Applicationvalidationsteps')->find()
            ->where(['Applicationvalidationsteps.validation_workflow_run_id' => 10])
            ->all()
            ->extract('id')
            ->toList();
        $this->assertSame([1, 3, 4], array_map('intval', $runSteps));

        $steps = $this->workflowStepsForPdf();
        $html = $this->workflowHtmlForPdf($steps);

        $this->assertSame([1, 4], array_map(static fn(Applicationvalidationstep $step): int => $step->id, $steps));
        $this->assertSame(1, $steps[0]->validation?->id);
        $this->assertSame(1, $steps[0]->validation?->user?->id);
        $this->assertNull($steps[1]->validation);
        $this->assertWorkflowRows($html, [1, 4]);
        $this->assertStringContainsString('Commentaire du cycle courant', $html);
        $this->assertStringNotContainsString('Commentaire confidentiel d’une autre DAE', $html);
    }

    public function testLeServiceIgnoreUnVoteRattacheAUneAutreDae(): void
    {
        $connection = ConnectionManager::get('test');
        $timestamp = '2026-07-03 10:00:00';
        $connection->insert('validation_workflow_runs', [
            'id' => 10,
            'applicationform_id' => 1,
            'started_by_user_id' => 1,
            'state' => 'en_attente',
            'started_at' => $timestamp,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
        $connection->update('applicationvalidationsteps', [
            'validation_workflow_run_id' => 10,
            'sequence_number' => 1,
            'state' => 'en_attente',
            'deleted' => null,
        ], ['id' => 1]);
        $connection->update('validations', [
            'applicationform_id' => 2,
            'applicationvalidationstep_id' => 1,
            'deleted' => null,
            'obs' => 'Commentaire confidentiel d’une autre DAE',
        ], ['id' => 1]);

        $steps = $this->workflowStepsForPdf();
        $html = $this->workflowHtmlForPdf($steps);

        $this->assertSame([1], array_map(static fn(Applicationvalidationstep $step): int => $step->id, $steps));
        $this->assertNull($steps[0]->validation);
        $this->assertStringNotContainsString('Commentaire confidentiel d’une autre DAE', $html);
    }

    public function testLeServiceConserveUneEtapeHistoriqueSupprimeeSansCycle(): void
    {
        $this->addLegacyStep();
        ConnectionManager::get('test')->update('validations', ['deleted' => null], ['id' => 1]);
        ConnectionManager::get('test')->update('applicationvalidationsteps', [
            'sequence_number' => 1,
        ], ['id' => 1]);

        $steps = $this->workflowStepsForPdf();
        $html = $this->workflowHtmlForPdf($steps);

        $this->assertSame([1, 2], array_map(static fn(Applicationvalidationstep $step): int => $step->id, $steps));
        $this->assertSame(1, $steps[0]->validation?->id);
        $this->assertNull($steps[1]->validation);
        $this->assertWorkflowRows($html, [1, 2]);
    }

    private function addLegacyStep(): void
    {
        $timestamp = '2026-07-03 09:00:00';
        $connection = ConnectionManager::get('test');
        $connection->insert('roles', [
            'id' => 3,
            'base' => 0,
            'code' => 'role-three',
            'name' => 'Rôle historique sans vote',
            'sort' => 'Rôle historique sans vote',
            'deleted' => null,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
        $connection->insert('applicationvalidationsteps', [
            'id' => 2,
            'applicationform_id' => 1,
            'role_id' => 3,
            'validationsequence_id' => 1,
            'sequence_number' => 2,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
    }

    private function addUnvotedStepToRun(string $timestamp): void
    {
        $connection = ConnectionManager::get('test');
        $connection->insert('roles', [
            'id' => 4,
            'base' => 0,
            'code' => 'role-four',
            'name' => 'Rôle sans vote',
            'sort' => 'Rôle sans vote',
            'deleted' => null,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
        $connection->insert('applicationvalidationsteps', [
            'id' => 4,
            'applicationform_id' => 1,
            'role_id' => 4,
            'validationstatus_id' => null,
            'validationsequence_id' => 1,
            'validation_workflow_run_id' => 10,
            'sequence_number' => 4,
            'state' => 'a_venir',
            'deleted' => null,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
    }

    private function addForeignStepToRun(string $timestamp): void
    {
        $connection = ConnectionManager::get('test');
        $connection->insert('roles', [
            'id' => 2,
            'base' => 0,
            'code' => 'role-two',
            'name' => 'Rôle autre DAE',
            'sort' => 'Rôle autre DAE',
            'deleted' => null,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
        $connection->insert('applicationvalidationsteps', [
            'id' => 3,
            'applicationform_id' => 2,
            'role_id' => 2,
            'validationstatus_id' => 1,
            'validationsequence_id' => 1,
            'validation_workflow_run_id' => 10,
            'sequence_number' => 3,
            'state' => 'acceptee',
            'deleted' => null,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
        $connection->insert('validations', [
            'id' => 2,
            'applicationform_id' => 2,
            'user_id' => 1,
            'role_id' => 2,
            'validated' => $timestamp,
            'validationstatus_id' => 1,
            'obs' => 'Commentaire confidentiel d’une autre DAE',
            'deleted' => null,
            'applicationvalidationstep_id' => 3,
            'is_proxy' => 0,
            'created' => $timestamp,
            'modified' => $timestamp,
        ]);
    }

    /** @return list<\App\Model\Entity\Applicationvalidationstep> */
    private function workflowStepsForPdf(): array
    {
        $service = new ApplicationformPdfService();
        $loader = new ReflectionMethod($service, 'workflowStepsForPdf');

        /** @var list<\App\Model\Entity\Applicationvalidationstep> $steps */
        $steps = $loader->invoke($service, new Applicationform(['id' => 1]));

        return $steps;
    }

    /** @param list<\App\Model\Entity\Applicationvalidationstep> $steps */
    private function workflowHtmlForPdf(array $steps): string
    {
        $metadata = $this->createStub(FieldMetadataProviderInterface::class);
        $metadata->method('label')->willReturnCallback(
            static fn(string $resource, string $field): string => $field,
        );
        $identity = $this->createStub(IdentityInterface::class);
        $identity->method('can')->willReturn(true);
        $service = new ApplicationformPdfService($metadata);
        $renderer = new ReflectionMethod($service, 'renderHtml');

        return $renderer->invoke(
            $service,
            new Applicationform(['id' => 1]),
            [],
            $steps,
            $identity,
        );
    }

    /** @param list<int> $expectedSequences */
    private function assertWorkflowRows(string $html, array $expectedSequences): void
    {
        preg_match('/<table class="workflow">.*?<tbody>(.*?)<\\/tbody>/s', $html, $tableBody);

        $this->assertArrayHasKey(1, $tableBody);
        preg_match_all('/<tr><td>(\\d+)<\\/td>/', $tableBody[1], $sequences);

        $this->assertSame(
            $expectedSequences,
            array_map('intval', $sequences[1]),
        );
    }
}
