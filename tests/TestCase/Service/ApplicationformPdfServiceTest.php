<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\Applicationform;
use App\Model\Entity\Applicationvalidationstep;
use App\Model\Entity\Period;
use App\Service\Metadata\FieldMetadataProviderInterface;
use App\Service\Pdf\ApplicationformPdfService;
use Authorization\IdentityInterface;
use Cake\I18n\Number;
use Cake\ORM\Entity;
use DateTimeImmutable;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use setasign\Fpdi\PdfParser\StreamReader;

final class ApplicationformPdfServiceTest extends TestCase
{
    public function testLaValidationDuControleDeGestionConserveSesLignesDansLePdf(): void
    {
        $validation = "Validation acceptée.\nDétail budgétaire et décision finale.";
        $html = $this->renderHtml($this->applicationform([
            'id' => 12,
            'control_management_validation' => $validation,
        ]));

        $this->assertStringContainsString('Validation Contrôle de gestion', $html);
        $this->assertMatchesRegularExpression(
            '/Validation acceptée\.<br>\s*Détail budgétaire et décision finale\./',
            $html,
        );
        $this->assertStringContainsString('min-height:2.8em', $html);
    }

    public function testLaValidationEstMasqueeQuandLeChampEstInterdit(): void
    {
        $html = $this->renderHtml(
            $this->applicationform([
                'id' => 12,
                'control_management_validation' => 'Validation réservée',
            ]),
            ['control_management_validation' => 'NONE'],
        );

        $this->assertStringNotContainsString('Validation réservée', $html);
    }

    public function testLePdfMasqueLesChampsSansRegleDansUneMatriceActive(): void
    {
        $html = $this->renderHtml(
            $this->applicationform([
                'id' => 12,
                'control_management_validation' => 'Validation sans règle explicite',
            ]),
            ['base' => 'NONE'],
        );

        $this->assertStringNotContainsString('Validation sans règle explicite', $html);
    }

    public function testLePdfAfficheUnChampExplicitementAutoriseDansUneMatriceActive(): void
    {
        $html = $this->renderHtml(
            $this->applicationform([
                'id' => 12,
                'control_management_validation' => 'Validation autorisée',
            ]),
            [
                'base' => 'NONE',
                'control_management_validation' => 'VIEW',
            ],
        );

        $this->assertStringContainsString('Validation autorisée', $html);
    }

    public function testLePdfFormateLesDeuxRemunerationsSelonLaLocaleFrancaise(): void
    {
        $grossRemuneration = '2450.75';
        $salaryBase = '180.25';
        $html = $this->renderHtml($this->applicationform([
            'id' => 12,
            'grossremuneration' => $grossRemuneration,
            'salary_base' => $salaryBase,
        ]));
        $formattedGrossRemuneration = Number::precision($grossRemuneration, 2, ['locale' => 'fr_FR']);
        $formattedSalaryBase = Number::currency($salaryBase, 'EUR', ['locale' => 'fr_FR']);

        $this->assertStringContainsString(',75', $formattedGrossRemuneration);
        $this->assertStringContainsString('<td>' . $formattedGrossRemuneration . '</td>', $html);
        $this->assertStringContainsString('Salaire de base calculé', $html);
        $this->assertStringContainsString(',25', $formattedSalaryBase);
        $this->assertStringContainsString($formattedSalaryBase, $html);
    }

    public function testLePdfMasqueLesDeuxRemunerationsQuandLaZoneNestPasVisible(): void
    {
        $html = $this->renderHtml(
            $this->applicationform([
                'id' => 12,
                'grossremuneration' => '2450.75',
                'salary_base' => '180.25',
            ]),
            remunerationVisible: false,
        );

        $this->assertStringNotContainsString('grossremuneration', $html);
        $this->assertStringNotContainsString('Salaire de base calculé', $html);
    }

    public function testLePdfCalculeLeSalaireDeBaseManquantPourUneAncienneDemande(): void
    {
        $html = $this->renderHtml($this->applicationform([
            'id' => 12,
            'grossremuneration' => '2450.75',
            'salary_base' => null,
            'period' => new Entity(['code' => Period::CODE_EUR_PER_MONTH, 'name' => 'Mois']),
        ]));

        $this->assertStringContainsString('Salaire de base calculé', $html);
        $this->assertStringContainsString(
            Number::currency('2450.75', 'EUR', ['locale' => 'fr_FR']),
            $html,
        );
    }

    public function testLePdfGardeLeChampCalculeVisibleQuandLeMontantEstIndisponible(): void
    {
        $html = $this->renderHtml($this->applicationform(['id' => 12]));

        $this->assertMatchesRegularExpression(
            '/<th>Salaire de base calculé<\/th><td>-<\/td>/',
            $html,
        );
    }

    public function testLePdfPlaceLaPeriodiciteEntreLesDeuxRemunerations(): void
    {
        $html = $this->renderHtml($this->applicationform([
            'id' => 12,
            'grossremuneration' => '2450.75',
            'salary_base' => '180.25',
            'period' => new Entity(['name' => 'Mois']),
        ]));
        $grossPosition = strpos($html, '<th>grossremuneration</th>');
        $periodPosition = strpos($html, '<th>period_id</th>');
        $salaryBasePosition = strpos($html, '<th>Salaire de base calculé</th>');

        $this->assertTrue(
            is_int($grossPosition)
            && is_int($periodPosition)
            && is_int($salaryBasePosition)
            && $grossPosition < $periodPosition
            && $periodPosition < $salaryBasePosition,
        );
    }

    public function testLePdfMasqueLesChampsReservesSiLaZoneNestPasVisible(): void
    {
        $html = $this->renderHtml(
            $this->applicationform([
                'id' => 12,
                'qualification' => 'Information réservée au rôle autorisé',
                'control_management_validation' => 'Validation confidentielle',
            ]),
            [],
            reservesVisible: false,
        );

        $this->assertStringNotContainsString('Information réservée au rôle autorisé', $html);
        $this->assertStringNotContainsString('Validation confidentielle', $html);
    }

    public function testLePdfOmetLaValidationDuControleDeGestionSansValeur(): void
    {
        $html = $this->renderHtml($this->applicationform(['id' => 12]));

        $this->assertStringNotContainsString('Validation Contrôle de gestion', $html);
    }

    public function testLePdfSansEtapeConserveLeTableauDeValidation(): void
    {
        $html = $this->renderHtml($this->applicationform(['id' => 12]));

        $this->assertStringContainsString('<table class="workflow">', $html);
        $this->assertStringContainsString('<th>Étape</th><th>Rôle</th>', $html);
        $this->assertStringContainsString('Aucune étape de validation disponible', $html);
        $this->assertStringNotContainsString('Aucun cycle de validation en cours', $html);
    }

    public function testLePdfAfficheLesVotesEnCoursSansExecutionAssociee(): void
    {
        $steps = [new Applicationvalidationstep([
            'sequence_number' => 1,
            'state' => 'en_attente',
            'role' => new Entity(['name' => 'Direction']),
        ])];
        $html = $this->renderHtml(
            $this->applicationform(['id' => 12]),
            steps: $steps,
        );

        $this->assertStringContainsString('<table class="workflow">', $html);
        $this->assertStringContainsString('<td class="state pending">En attente</td>', $html);
        $this->assertStringContainsString('.pending{color:#ef6c00}', $html);
        $this->assertStringNotContainsString('Aucun cycle de validation en cours', $html);
    }

    public function testLePdfRendCorrectementUnVoteHistoriqueSansEtatDeWorkflow(): void
    {
        $step = new Applicationvalidationstep([
            'sequence_number' => 2,
            'state' => null,
            'validationstatus_id' => 5,
            'role' => new Entity(['name' => 'Ressources humaines']),
            'validation' => new Entity([
                'validationstatus_id' => null,
                'validated' => new DateTimeImmutable('2026-11-20'),
                'user' => new Entity(['display_name' => 'Ancienne valideuse']),
                'obs' => 'Commentaire historique confidentiel',
            ]),
        ]);
        $html = $this->renderHtml(
            $this->applicationform(['id' => 12]),
            steps: [$step],
            commentsVisible: false,
        );

        $this->assertStringContainsString('<td class="state rejected">Refusé</td>', $html);
        $this->assertStringContainsString('<td>Ancienne valideuse</td>', $html);
        $this->assertStringContainsString('<td>20/11/2026</td>', $html);
        $this->assertStringNotContainsString('Commentaire historique confidentiel', $html);
    }

    public function testLePdfReconstruitLeStatutAnnuleDesEtapesHistoriques(): void
    {
        $step = new Applicationvalidationstep([
            'sequence_number' => 1,
            'state' => null,
            'validationstatus_id' => 6,
            'role' => new Entity(['name' => 'Direction']),
        ]);
        $html = $this->renderHtml(
            $this->applicationform(['id' => 12]),
            steps: [$step],
        );

        $this->assertStringContainsString('<td class="state cancelled">Annulée</td>', $html);
        $this->assertStringNotContainsString('<td class="state rejected">Refusé</td>', $html);
    }

    public function testLePdfConserveToutesLesEtapesDesCyclesTerminesOuAnnules(): void
    {
        $scenarios = [
            ['acceptee', 'acceptee', 'acceptee'],
            ['acceptee', 'refusee', 'annulee'],
            ['acceptee', 'annulee', 'annulee'],
        ];
        $roleNames = ['Direction', 'Ressources humaines', 'Finance'];
        $stateLabels = [
            'acceptee' => 'Accepté',
            'refusee' => 'Refusé',
            'annulee' => 'Annulée',
        ];

        foreach ($scenarios as $stepStates) {
            $steps = [];
            foreach ($stepStates as $index => $stepState) {
                $steps[] = new Applicationvalidationstep([
                    'sequence_number' => $index + 1,
                    'state' => $stepState,
                    'role' => new Entity(['name' => $roleNames[$index]]),
                ]);
            }
            $html = $this->renderHtml(
                $this->applicationform(['id' => 12]),
                steps: $steps,
            );

            $this->assertDoesNotMatchRegularExpression('/Aucun cycle de validation en cours/', $html);
            $this->assertMatchesRegularExpression('/<table class="workflow">.*?<\/table>/s', $html);
            preg_match('/<table class="workflow">.*?<\/table>/s', $html, $workflowTable);
            $this->assertSame(3, substr_count($workflowTable[0], '<tr><td>'));
            foreach ($stepStates as $stepState) {
                $this->assertStringContainsString($stateLabels[$stepState], $workflowTable[0]);
            }
            $this->assertStringContainsString('<td>3</td><td>Finance</td>', $workflowTable[0]);
        }
    }

    public function testLePdfAvecCycleActifAfficheLesEtapesEtLeLogoSansCommentaireInterdit(): void
    {
        $steps = [
            new Applicationvalidationstep([
                'sequence_number' => 1,
                'state' => 'acceptee',
                'role' => new Entity(['name' => 'Direction']),
                'validation' => new Entity([
                    'user' => new Entity(['display_name' => 'Opératrice']),
                    'obs' => 'Commentaire confidentiel',
                ]),
            ]),
            new Applicationvalidationstep([
                'sequence_number' => 2,
                'state' => 'en_attente',
                'role' => new Entity(['name' => 'Ressources humaines']),
            ]),
            new Applicationvalidationstep([
                'sequence_number' => 3,
                'state' => 'a_venir',
                'role' => new Entity(['name' => 'Finance']),
            ]),
        ];
        $html = $this->renderHtml(
            $this->applicationform(['id' => 12]),
            steps: $steps,
            commentsVisible: false,
        );

        $this->assertStringContainsString('GroupeLeMonde.png', $html);
        $this->assertStringContainsString('Demande n°12', $html);
        $this->assertStringContainsString('<td class="state accepted">Accepté</td>', $html);
        $this->assertStringContainsString(
            '<td>2</td><td>Ressources humaines</td><td>-</td><td class="state pending">En attente</td>',
            $html,
        );
        $this->assertStringContainsString(
            '<td>3</td><td>Finance</td><td>-</td><td class="state pending">En attente</td>',
            $html,
        );
        $this->assertStringContainsString('.pending{color:#ef6c00}', $html);
        $this->assertStringContainsString('Opératrice', $html);
        $this->assertStringNotContainsString('Commentaire confidentiel', $html);

        $pdf = $this->pdfFromHtml($html);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertMatchesRegularExpression('/\/Subtype\s*\/Image\b/', $pdf);
    }

    public function testLePdfResteImprimableQuandLesAssociationsOptionnellesSontAbsentes(): void
    {
        $html = $this->renderHtml($this->applicationform([
            'id' => 12,
            'department' => null,
            'contracttype' => null,
            'hiringreason' => null,
            'professionalcategory' => null,
            'worktime' => null,
            'budgetfeature' => null,
            'period' => null,
        ]));

        $this->assertStringNotContainsString('budgetfeature_id', $html);
        $this->assertStringNotContainsString('period_id', $html);
    }

    public function testLaFusionConserveLOrdreDesPagesDesPdfRecus(): void
    {
        $firstPdf = $this->pdfWithOrientation('L');
        $secondPdf = $this->pdfWithOrientation('P');

        $mergedPdf = (new ApplicationformPdfService())->mergePdfs([$firstPdf, $secondPdf]);
        $reader = new Mpdf(['tempDir' => TMP]);
        $reader->setSourceFile(StreamReader::createByString($mergedPdf));
        $firstPage = $reader->getTemplateSize($reader->importPage(1));
        $secondPage = $reader->getTemplateSize($reader->importPage(2));

        $this->assertSame('L', $firstPage['orientation']);
        $this->assertSame('P', $secondPage['orientation']);
    }

    private function pdfWithOrientation(string $orientation): string
    {
        $pdf = new Mpdf([
            'format' => 'A4',
            'orientation' => $orientation,
            'tempDir' => TMP,
        ]);
        $pdf->WriteHTML('<p>Document de test</p>');

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    private function pdfFromHtml(string $html): string
    {
        $pdf = new Mpdf([
            'format' => 'A4',
            'orientation' => 'P',
            'tempDir' => TMP,
            'default_font' => 'dejavusans',
        ]);
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * @param array<string, string> $schema
     */
    private function renderHtml(
        Applicationform $applicationform,
        array $schema = [],
        bool $reservesVisible = true,
        bool $remunerationVisible = true,
        array $steps = [],
        bool $commentsVisible = true,
    ): string {
        $identity = $this->createStub(IdentityInterface::class);
        $identity->method('can')->willReturnCallback(
            static fn(string $ability, Applicationform $subject): bool => match ($ability) {
                'viewZoneReserves' => $reservesVisible,
                'viewZoneRemuneration' => $remunerationVisible,
                'viewZoneCommentaires' => $commentsVisible,
                default => true,
            },
        );
        $metadata = $this->createStub(FieldMetadataProviderInterface::class);
        $metadata->method('label')->willReturnCallback(
            static fn(string $resource, string $field): string => $field,
        );
        $renderer = new ReflectionMethod(ApplicationformPdfService::class, 'renderHtml');

        return $renderer->invoke(
            new ApplicationformPdfService($metadata),
            $applicationform,
            $schema,
            $steps,
            $identity,
        );
    }

    /** @param array<string, mixed> $fields */
    private function applicationform(array $fields): Applicationform
    {
        return new Applicationform($fields + [
            'department' => new Entity(['name' => 'Service', 'code' => 'SVC']),
            'contracttype' => new Entity(['name' => 'CDI', 'code' => 'CDI']),
            'hiringreason' => new Entity(['name' => 'Remplacement']),
            'professionalcategory' => new Entity(['name' => 'Catégorie']),
            'worktime' => new Entity(['name' => 'Temps complet']),
            'budgetfeature' => new Entity(['name' => 'Budget']),
            'period' => new Entity(['name' => 'Mois']),
        ]);
    }
}
