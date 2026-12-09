<?php
declare(strict_types=1);

namespace App\Service\Pdf;

use App\Model\Entity\Applicationform;
use App\Model\Entity\Applicationvalidationstep;
use App\Model\Entity\Period;
use App\Model\Entity\ValidationWorkflowRun;
use App\Service\Metadata\FieldMetadataProviderInterface;
use App\Service\Metadata\FieldMetadataService;
use App\Service\SalaryCalculationService;
use App\Service\Security\FieldAuthorizationService;
use App\Service\WorkingDaysService;
use Authorization\IdentityInterface;
use Cake\I18n\Number;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use setasign\Fpdi\PdfParser\StreamReader;

/** Produit le PDF sécurisé d'une demande de recrutement. */
final class ApplicationformPdfService
{
    /** @var array<string, string> Autorisation de zone appliquée à chaque champ imprimé. */
    private const FIELD_ZONE_PERMISSIONS = [
        'jobtitle' => 'viewZoneAdmin',
        'department_id' => 'viewZoneAdmin',
        'candidate_name' => 'viewZoneAdmin',
        'cgr' => 'viewZoneAdmin',
        'begin_at' => 'viewZoneContrat',
        'end_at' => 'viewZoneContrat',
        'contracttype_id' => 'viewZoneContrat',
        'hiringreason_id' => 'viewZoneContrat',
        'reasonforreplacement' => 'viewZoneContrat',
        'professionalcategory_id' => 'viewZoneRemuneration',
        'worktime_id' => 'viewZoneRemuneration',
        'grossremuneration' => 'viewZoneRemuneration',
        'salary_base' => 'viewZoneRemuneration',
        'period_id' => 'viewZoneRemuneration',
        'workingtimedistribution' => 'viewZoneRemuneration',
        'control_management_validation' => 'viewZoneReserves',
        'budgetfeature_id' => 'viewZoneReserves',
        'qualification' => 'viewZoneReserves',
    ];

    /** @param \App\Service\Metadata\FieldMetadataProviderInterface|null $metadata Fournisseur de métadonnées injectable. */
    public function __construct(private readonly ?FieldMetadataProviderInterface $metadata = null)
    {
    }

    /**
     * Génère un document PDF en appliquant les droits de la fiche et du workflow.
     *
     * @param \App\Model\Entity\Applicationform $applicationform Demande à produire.
     * @param \Authorization\IdentityInterface $identity Opérateur courant.
     * @return string Contenu binaire du PDF.
     */
    public function generate(Applicationform $applicationform, IdentityInterface $identity): string
    {
        $schema = (new FieldAuthorizationService())->getFieldSchema($identity, 'Applicationforms');
        $steps = $this->workflowStepsForPdf($applicationform);

        $html = $this->renderHtml($applicationform, $schema, $steps, $identity);
        $pdf = new Mpdf([
            'format' => 'A4',
            'orientation' => 'P',
            'tempDir' => TMP,
            'default_font' => 'dejavusans',
        ]);
        $pdf->SetTitle(sprintf('DAE n°%s', $applicationform->id));
        $pdf->SetAuthor('GDAETF2');
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * Charge les étapes du cycle courant, ou les étapes historiques sans cycle.
     *
     * @param \App\Model\Entity\Applicationform $applicationform Demande concernée.
     * @return list<\App\Model\Entity\Applicationvalidationstep>
     */
    private function workflowStepsForPdf(Applicationform $applicationform): array
    {
        $tableLocator = TableRegistry::getTableLocator();
        /** @var \App\Model\Entity\ValidationWorkflowRun|null $run */
        $run = $tableLocator->get('ValidationWorkflowRuns')->find()
            ->where([
                'ValidationWorkflowRuns.' . ValidationWorkflowRun::FIELD_APPLICATIONFORM_ID =>
                    $applicationform->id,
            ])
            ->first();

        $query = $tableLocator->get('Applicationvalidationsteps')->find()
            ->contain([
                'Roles',
                'Validations' => [
                    'Users',
                    'Validationstatuses',
                    'strategy' => 'select',
                    'queryBuilder' => static function (SelectQuery $query) use ($applicationform): SelectQuery {
                        return $query->where([
                            'Validations.applicationform_id' => $applicationform->id,
                        ]);
                    },
                ],
            ]);
        if ($run !== null) {
            $runIdField = 'Applicationvalidationsteps.'
                . Applicationvalidationstep::FIELD_VALIDATION_WORKFLOW_RUN_ID;
            $query->where([
                $runIdField => $run->get(ValidationWorkflowRun::FIELD_ID),
                'Applicationvalidationsteps.' . Applicationvalidationstep::FIELD_APPLICATIONFORM_ID =>
                    $applicationform->id,
            ]);
        } else {
            $query->where([
                'Applicationvalidationsteps.' . Applicationvalidationstep::FIELD_APPLICATIONFORM_ID =>
                    $applicationform->id,
            ]);
        }

        /** @var list<\App\Model\Entity\Applicationvalidationstep> $steps */
        $steps = $query
            ->orderByAsc('Applicationvalidationsteps.' . Applicationvalidationstep::FIELD_SEQUENCE_NUMBER)
            ->all()
            ->toList();

        if ($run === null && $steps !== []) {
            /** @var list<\App\Model\Entity\Validation> $legacyValidations */
            $legacyValidations = $tableLocator->get('Validations')->find()
                ->contain(['Users'])
                ->where([
                    'Validations.applicationform_id' => $applicationform->id,
                    'Validations.applicationvalidationstep_id IS' => null,
                    'Validations.deleted IS' => null,
                ])
                ->orderByDesc('Validations.validated')
                ->orderByDesc('Validations.id')
                ->all()
                ->toList();
            // Les votes historiques sont rattachés à la DAE et au rôle.
            $legacyValidationsByRole = [];
            foreach ($legacyValidations as $validation) {
                $roleId = (int)$validation->role_id;
                $legacyValidationsByRole[$roleId] ??= $validation;
            }
            foreach ($steps as $step) {
                if ($step->validation === null) {
                    $step->set(
                        'validation',
                        $legacyValidationsByRole[(int)$step->role_id] ?? null,
                        ['guard' => false],
                    );
                }
            }
        }

        return $steps;
    }

    /**
     * Génère puis fusionne les PDF sécurisés des demandes dans l'ordre reçu.
     *
     * @param list<\App\Model\Entity\Applicationform> $applicationforms Demandes autorisées à exporter.
     * @param \Authorization\IdentityInterface $identity Opérateur courant.
     * @return string Contenu binaire du PDF fusionné.
     * @throws \InvalidArgumentException Si aucune demande n'est fournie.
     */
    public function generateMerged(array $applicationforms, IdentityInterface $identity): string
    {
        if ($applicationforms === []) {
            throw new InvalidArgumentException('Au moins une demande est nécessaire pour produire un PDF.');
        }

        $sourcePdfs = [];
        foreach ($applicationforms as $applicationform) {
            $sourcePdfs[] = $this->generate($applicationform, $identity);
        }

        return $this->mergePdfs($sourcePdfs);
    }

    /**
     * Fusionne les PDF reçus en conservant leur ordre et celui de leurs pages.
     *
     * @param list<string> $sourcePdfs Contenus PDF à fusionner.
     * @return string Contenu binaire du PDF fusionné.
     * @throws \InvalidArgumentException Si aucun PDF n'est fourni.
     */
    public function mergePdfs(array $sourcePdfs): string
    {
        if ($sourcePdfs === []) {
            throw new InvalidArgumentException('Au moins un PDF est nécessaire pour produire un document fusionné.');
        }

        $mergedPdf = new Mpdf([
            'format' => 'A4',
            'orientation' => 'P',
            'tempDir' => TMP,
            'default_font' => 'dejavusans',
        ]);
        $mergedPdf->SetTitle(__('Export groupé des demandes de recrutement'));
        $mergedPdf->SetAuthor('GDAETF2');
        $mergedPageCount = 0;

        foreach ($sourcePdfs as $sourcePdf) {
            $sourcePageCount = $mergedPdf->setSourceFile(StreamReader::createByString($sourcePdf));

            for ($pageNumber = 1; $pageNumber <= $sourcePageCount; $pageNumber++) {
                $templateId = $mergedPdf->importPage($pageNumber);
                if ($mergedPageCount > 0) {
                    $mergedPdf->AddPage();
                }
                $mergedPdf->useTemplate($templateId, 0, 0, null, null, true);
                $mergedPageCount++;
            }
        }

        return $mergedPdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * @param array<string, string> $schema Autorisations de champs existantes.
     * @param list<\App\Model\Entity\Applicationvalidationstep> $steps Étapes du cycle.
     */
    private function renderHtml(
        Applicationform $applicationform,
        array $schema,
        array $steps,
        IdentityInterface $identity,
    ): string {
        $rows = [];
        $metadata = $this->metadata ?? new FieldMetadataService();
        $salaryBase = $this->salaryBaseForPdf($applicationform);
        $fields = [
            'jobtitle' => [$metadata->label('Applicationforms', 'jobtitle'), $applicationform->jobtitle],
            'department_id' => [
                $metadata->label('Applicationforms', 'department_id'),
                $applicationform->department->name ?? $applicationform->department->code ?? null,
            ],
            'begin_at' => [
                $metadata->label('Applicationforms', 'begin_at'),
                $this->formatDate($applicationform->begin_at),
            ],
            'end_at' => [
                $metadata->label('Applicationforms', 'end_at'),
                $this->formatDate($applicationform->end_at),
            ],
            'candidate_name' => [
                $metadata->label('Applicationforms', 'candidate_name'),
                $applicationform->candidate_name,
            ],
            'contracttype_id' => [
                $metadata->label('Applicationforms', 'contracttype_id'),
                $applicationform->contracttype->name ?? $applicationform->contracttype->code ?? null,
            ],
            'hiringreason_id' => [
                $metadata->label('Applicationforms', 'hiringreason_id'),
                $applicationform->hiringreason?->name,
            ],
            'professionalcategory_id' => [
                $metadata->label('Applicationforms', 'professionalcategory_id'),
                $applicationform->professionalcategory?->name,
            ],
            'worktime_id' => [
                $metadata->label('Applicationforms', 'worktime_id'),
                $applicationform->worktime?->name,
            ],
            'cgr' => [$metadata->label('Applicationforms', 'cgr'), $applicationform->cgr],
            'control_management_validation' => [
                __('Validation Contrôle de gestion'),
                $applicationform->control_management_validation,
            ],
            'budgetfeature_id' => [
                $metadata->label('Applicationforms', 'budgetfeature_id'),
                $applicationform->budgetfeature?->name,
            ],
            'grossremuneration' => [
                $metadata->label('Applicationforms', 'grossremuneration'),
                $applicationform->grossremuneration === null
                    ? null
                    : Number::precision($applicationform->grossremuneration, 2, ['locale' => 'fr_FR']),
            ],
            'period_id' => [
                $metadata->label('Applicationforms', 'period_id'),
                $applicationform->period?->get(Period::FIELD_NAME),
            ],
            'salary_base' => [
                __('Salaire de base calculé'),
                $salaryBase === null
                    ? '-'
                    : Number::currency($salaryBase, 'EUR', ['locale' => 'fr_FR']),
            ],
            'qualification' => [
                $metadata->label('Applicationforms', 'qualification'),
                $applicationform->qualification,
            ],
            'reasonforreplacement' => [
                $metadata->label('Applicationforms', 'reasonforreplacement'),
                $applicationform->reasonforreplacement,
            ],
            'workingtimedistribution' => [
                $metadata->label('Applicationforms', 'workingtimedistribution'),
                $applicationform->workingtimedistribution,
            ],
        ];
        foreach ($fields as $field => [$label, $value]) {
            if (
                !$this->isVisible($schema, $field, $identity, $applicationform)
                || $value === null
                || $value === ''
            ) {
                continue;
            }
            if ($field === 'control_management_validation') {
                $rows[] = sprintf(
                    '<tr><th>%s</th><td><div class="multiline">%s</div></td></tr>',
                    $this->escape($label),
                    nl2br($this->escape((string)$value), false),
                );
            } else {
                $rows[] = sprintf(
                    '<tr><th>%s</th><td>%s</td></tr>',
                    $this->escape($label),
                    $this->escape((string)$value),
                );
            }
        }

        $workflowRows = array_map(
            fn(Applicationvalidationstep $step): string => $this->workflowRow(
                $step,
                $identity,
                $applicationform,
            ),
            $steps,
        );
        if ($workflowRows === []) {
            $workflowRows[] = '<tr><td colspan="6" class="workflow-empty">'
                . 'Aucune étape de validation disponible</td></tr>';
        }
        $workflowContent = '<table class="workflow"><thead><tr>'
            . '<th>Étape</th><th>Rôle</th><th>Opérateur</th><th>Statut</th>'
            . '<th>Date</th><th>Commentaire final</th></tr></thead><tbody>'
            . implode('', $workflowRows)
            . '</tbody></table>';

        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>'
            . 'body{font-family:dejavusans,sans-serif;color:#263238;font-size:10pt}'
            . '.header{width:100%;border-collapse:collapse;margin-bottom:18px}'
            . '.header td{vertical-align:middle}.logo-cell{width:28mm}'
            . '.logo{width:22mm;height:auto}h1{color:#0d47a1;font-size:19pt;margin:0 0 4px}'
            . 'h2{color:#1565c0;font-size:13pt;border-bottom:1px solid #90caf9;'
            . 'padding-bottom:4px;margin-top:20px}.meta{color:#546e7a}'
            . '.data{width:100%;border-collapse:collapse}'
            . '.data th{width:34%;text-align:left;background:#eef4fb}'
            . '.data th,.data td{border:1px solid #cfd8dc;padding:6px}'
            . '.multiline{min-height:2.8em;line-height:1.4;white-space:pre-wrap;word-wrap:break-word}'
            . '.workflow{width:100%;border-collapse:collapse}'
            . '.workflow th{background:#1565c0;color:#fff}'
            . '.workflow th,.workflow td{border:1px solid #cfd8dc;padding:5px}'
            . '.workflow-empty{color:#546e7a;text-align:center}'
            . '.state{font-weight:bold}.accepted{color:#2e7d32}'
            . '.rejected{color:#c62828}.pending{color:#ef6c00}'
            . '.cancelled{color:#757575}'
            . '</style></head><body>'
            . '<table class="header"><tr><td class="logo-cell"><img class="logo" src="'
            . $this->escape(WWW_ROOT . 'img' . DS . 'GroupeLeMonde.png') . '"></td><td>'
            . sprintf('<h1>Demande n°%s</h1>', $this->escape((string)$applicationform->id))
            . '<div class="meta">Synthèse générée le ' . $this->escape(date('d/m/Y à H:i'))
            . '</div></td></tr></table>'
            . '<h2>Informations de la demande</h2><table class="data">' . implode('', $rows) . '</table>'
            . '<h2>Cycle de validation</h2>' . $workflowContent . '</body></html>';
    }

    /** @param array<string, string> $schema */
    private function isVisible(
        array $schema,
        string $field,
        IdentityInterface $identity,
        Applicationform $applicationform,
    ): bool {
        $access = $schema[$field] ?? ($schema === [] ? null : ($schema['base'] ?? 'NONE'));
        if ($access !== null && strtoupper($access) === 'NONE') {
            return false;
        }

        $zonePermission = self::FIELD_ZONE_PERMISSIONS[$field] ?? null;

        return $zonePermission === null || $identity->can($zonePermission, $applicationform);
    }

    /** Calcule à la volée le salaire de base absent des anciennes demandes. */
    private function salaryBaseForPdf(Applicationform $applicationform): ?string
    {
        $salaryBase = $applicationform->salary_base;
        if ($salaryBase !== null && $salaryBase !== '') {
            return $salaryBase;
        }

        $periodCode = strtoupper(trim((string)$applicationform->period?->get(Period::FIELD_CODE)));
        if ($periodCode === '' || $applicationform->grossremuneration === null) {
            return null;
        }

        $workingDaysValue = $applicationform->get(Applicationform::FIELD_WORKING_DAYS);
        $workingDays = $workingDaysValue === null || $workingDaysValue === ''
            ? null
            : (int)$workingDaysValue;
        if ($workingDays === null && $periodCode === Period::CODE_EUR_PER_DAY) {
            $workingDays = $this->estimateWorkingDays($applicationform);
        }

        $kCoefficient = $periodCode === Period::CODE_K_PER_MONTH
            ? $this->configuredKCoefficient()
            : SalaryCalculationService::DEFAULT_K_COEFFICIENT;

        try {
            return (new SalaryCalculationService())->calculateForPeriodCode(
                $periodCode,
                $applicationform->grossremuneration,
                $workingDays,
                $kCoefficient,
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** Retourne le coefficient k configuré, ou sa valeur par défaut historique. */
    private function configuredKCoefficient(): float
    {
        $setting = TableRegistry::getTableLocator()->get('WorkflowSettings')->find()
            ->where(['name' => 'salary.k_coefficient'])->first();
        $value = $setting?->get('value');

        return is_numeric($value) && (float)$value > 0
            ? (float)$value
            : SalaryCalculationService::DEFAULT_K_COEFFICIENT;
    }

    /** Estime les jours ouvrés d'une ancienne demande journalière. */
    private function estimateWorkingDays(Applicationform $applicationform): ?int
    {
        $begin = $this->dateForWorkingDays($applicationform->get(Applicationform::FIELD_BEGIN_AT));
        $end = $this->dateForWorkingDays($applicationform->get(Applicationform::FIELD_END_AT));
        if ($begin === null || $end === null || $end < $begin) {
            return null;
        }

        return (new WorkingDaysService())->countWorkingDays($begin, $end);
    }

    /** Convertit une valeur ORM ou textuelle en date civile. */
    private function dateForWorkingDays(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)->setTime(0, 0);
        }
        if (is_object($value) && method_exists($value, 'format')) {
            $value = $value->format('Y-m-d');
        }
        if (!is_string($value) || $value === '') {
            return null;
        }

        $dateText = substr($value, 0, 10);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateText);

        return $date !== false && $date->format('Y-m-d') === $dateText ? $date : null;
    }

    /** Construit une ligne du tableau du cycle de validation. */
    private function workflowRow(
        Applicationvalidationstep $step,
        IdentityInterface $identity,
        Applicationform $applicationform,
    ): string {
        $validation = $step->validation ?? null;
        $state = (string)($step->state ?? '');
        if ($state === '') {
            $validationStatusId = (int)(
                $validation->validationstatus_id
                ?? $step->validationstatus_id
                ?? 0
            );
            $state = match ($validationStatusId) {
                3, 4 => 'acceptee',
                5 => 'refusee',
                6 => 'annulee',
                default => 'en_attente',
            };
        }
        $status = match ($state) {
            'acceptee' => ['Accepté', 'accepted'],
            'refusee' => ['Refusé', 'rejected'],
            'a_venir' => ['En attente', 'pending'],
            'annulee' => ['Annulée', 'cancelled'],
            default => ['En attente', 'pending'],
        };
        $operator = '-';
        $date = $step->completed_at;
        $comment = '';
        if ($validation !== null) {
            $operator = $validation->user->display_name ?? $validation->user->email ?? '-';
            $date = $validation->validated ?? $date;
            $comment = $identity->can('viewZoneCommentaires', $applicationform)
                ? ($validation->obs ?? '')
                : '';
        }

        return sprintf(
            '<tr><td>%s</td><td>%s</td><td>%s</td><td class="state %s">%s</td><td>%s</td><td>%s</td></tr>',
            $this->escape((string)($step->sequence_number ?? '-')),
            $this->escape((string)($step->role->name ?? '-')),
            $this->escape((string)$operator),
            $status[1],
            $status[0],
            $this->escape($this->formatDate($date)),
            $this->escape((string)$comment),
        );
    }

    /** Formate une date selon la présentation française du document. */
    private function formatDate(mixed $date): string
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format('d/m/Y');
        }

        return $date === null ? '-' : (string)$date;
    }

    /** Échappe une valeur avant son insertion dans le gabarit HTML. */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
