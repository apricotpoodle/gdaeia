<?php
declare(strict_types=1);

namespace App\Service\DataGrid;

use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\Paging\PaginatedInterface;
use Cake\Http\Exception\UnprocessableContentException;
use Cake\Http\ServerRequest;
use Cake\ORM\Query\SelectQuery;
use Cake\Utility\Inflector;
use DateTimeImmutable;

/**
 * Class TabulatorAdapter
 *
 * Implémentation du Patron de Conception "Adaptateur" (GoF).
 * Cette classe a pour unique responsabilité de traduire les requêtes de la grille
 * front-end (Tabulator) vers l'ORM CakePHP, et de formater la réponse paginée.
 *
 * @package App\Service
 */
class TabulatorAdapter
{
    /**
     * Applique les paramètres de tri (Sorters) et de filtrage (Filters)
     * envoyés par Tabulator à la requête ORM.
     *
     * @param \Cake\Http\ServerRequest $request L'objet requête HTTP courant.
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query La requête ORM initiale.
     * @param array<string, string> $fieldMap Correspondance entre champs JSON et champs ORM.
     * @param array<string, string> $sortFieldMap Correspondance spécifique aux tris.
     * @param array<string, callable(mixed, string): (array{0: string, 1: mixed, 2?: string}|\Cake\Database\Expression\QueryExpression|null)> $filterResolvers Résolution métier optionnelle des filtres. Une valeur nulle conserve le filtre standard.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> La requête ORM modifiée.
     */
    public function adaptRequest(
        ServerRequest $request,
        SelectQuery $query,
        array $fieldMap = [],
        array $sortFieldMap = [],
        array $filterResolvers = [],
    ): SelectQuery {
        $queryParams = $request->getQueryParams();
        $mainAlias = $query->getRepository()->getAlias();

        // --- 1. GESTION DES TRIS (Sorters) ---
        if (!empty($queryParams['sorters']) && is_array($queryParams['sorters'])) {
            foreach ($queryParams['sorters'] as $sorter) {
                $field = $sorter['field'] ?? null;
                $direction = strtoupper($sorter['dir'] ?? 'ASC');

                if (is_string($field) && in_array($direction, ['ASC', 'DESC'], true)) {
                    $ormField = $this->resolveOrmField($field, $mainAlias, $sortFieldMap ?: $fieldMap);
                    $query->orderBy([$ormField => $direction]);
                }
            }
        }

        // --- 2. GESTION DES FILTRES (Filters) ---
        if (!empty($queryParams['filters']) && is_array($queryParams['filters'])) {
            foreach ($queryParams['filters'] as $filter) {
                $field = $filter['field'] ?? null;
                $type = strtolower($filter['type'] ?? '=');
                /** @var mixed $value Valeur de filtre issue de la requête Tabulator. */
                $value = $filter['value'] ?? '';

                $dateRange = $this->dateRange($value);

                if (!is_string($field)) {
                    continue;
                }

                // Les listes de valeurs émises par le filtre multi-sélection
                // deviennent un IN. Une liste vide ne pose aucune condition.
                if (is_array($value) && array_is_list($value)) {
                    if ($value === [] || array_filter($value, 'is_scalar') !== $value) {
                        continue;
                    }

                    $ormField = $this->resolveOrmField($field, $mainAlias, $fieldMap);
                    $query->where([$ormField . ' IN' => $value]);
                    continue;
                }

                // On autorise les chaînes non vides OU les tableaux (pour le filtre Date Range)
                if ($value !== '' || $dateRange !== null) {
                    $ormField = $this->resolveOrmField($field, $mainAlias, $fieldMap);

                    // 🛡️ INTERCEPTION : Gestion spécifique du filtre "Date Range" (Plage de dates)
                    if (
                        $dateRange !== null
                        && (array_key_exists('start', $dateRange) || array_key_exists('end', $dateRange))
                    ) {
                        $this->validateDateRange($dateRange);
                        $this->applyDateRangeCondition($query, $ormField, $dateRange);
                        continue; // On passe au filtre suivant
                    }

                    // Les autres tableaux ne font pas partie du contrat des filtres.
                    if (is_array($value)) {
                        continue;
                    }

                    $filterValue = $value;
                    $filterOperator = $type;
                    $resolvedFilter = isset($filterResolvers[$field]) ? $filterResolvers[$field]($value, $type) : null;
                    if (is_array($resolvedFilter)) {
                        $ormField = $resolvedFilter[0];
                        $filterValue = $resolvedFilter[1];
                        if (isset($resolvedFilter[2])) {
                            $filterOperator = strtolower($resolvedFilter[2]);
                        }
                    }

                    // Les champs numériques imposent l’égalité, quel que soit l’opérateur demandé.
                    if (in_array(strtolower($field), ['id', 'level', 'validation_status'], true)) {
                        $query->where([$ormField => (int)$filterValue]);
                        continue; // On passe au filtre suivant
                    }

                    if ($resolvedFilter instanceof QueryExpression) {
                        $query->where($resolvedFilter);
                        continue;
                    }

                    // Traduction de l'opérateur Tabulator vers la clause ORM
                    switch ($filterOperator) {
                        case 'like':
                            $query->where([$ormField . ' LIKE' => '%' . $filterValue . '%']);
                            break;
                        case '=':
                        case '!=':
                        case '<':
                        case '<=':
                        case '>':
                        case '>=':
                            $query->where([$ormField . ' ' . $filterOperator => $filterValue]);
                            break;
                        default:
                            $query->where([$ormField => $filterValue]);
                    }
                }
            }
        }

        return $query;
    }

    /**
     * Applique les conditions de filtre SQL pour une plage de dates (Tabulator Date Range).
     * Formate intelligemment les limites horaires pour inclure la journée entière sur les champs DATETIME.
     * (Respect du principe DRY et encapsulation de la logique complexe).
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query La requête ORM à modifier.
     * @param string $field Le champ ORM sécurisé (ex: 'Users.created').
     * @param array<string, mixed> $range Le tableau contenant les clés 'start' et/ou 'end'.
     * @return void
     */
    private function applyDateRangeCondition(SelectQuery $query, string $field, array $range): void
    {
        // Ajout des bornes horaires pour englober la journée entière (00:00:00 à 23:59:59)
        $start = !empty($range['start']) ? $range['start'] . ' 00:00:00' : null;
        $end = !empty($range['end']) ? $range['end'] . ' 23:59:59' : null;

        if ($start !== null && $end !== null) {
            // Condition stricte BETWEEN via QueryExpression (Compatible PHPStan)
            $query->where(function (QueryExpression $exp) use ($field, $start, $end) {
                return $exp->between($field, $start, $end);
            });
        } elseif ($start !== null) {
            $query->where(["{$field} >=" => $start]);
        } elseif ($end !== null) {
            $query->where(["{$field} <=" => $end]);
        }
    }

    /**
     * Normalise une valeur de filtre de plage de dates lorsqu'elle est structurée.
     *
     * @param mixed $value Valeur transmise par Tabulator.
     * @return array<string, mixed>|null
     */
    private function dateRange(mixed $value): ?array
    {
        return is_array($value) ? $value : null;
    }

    /**
     * Vérifie la cohérence chronologique d'une plage de dates reçue par l'API.
     *
     * @param array<string, mixed> $range Plage contenant éventuellement start et end.
     * @return void
     * @throws \Cake\Http\Exception\UnprocessableContentException Si la plage est inversée ou mal formée.
     */
    private function validateDateRange(array $range): void
    {
        $start = $range['start'] ?? null;
        $end = $range['end'] ?? null;
        if ($start === null || $start === '' || $end === null || $end === '') {
            return;
        }

        $startDate = is_string($start) ? DateTimeImmutable::createFromFormat('!Y-m-d', $start) : false;
        $endDate = is_string($end) ? DateTimeImmutable::createFromFormat('!Y-m-d', $end) : false;
        $validStart = $startDate !== false && $startDate->format('Y-m-d') === $start;
        $validEnd = $endDate !== false && $endDate->format('Y-m-d') === $end;

        if (!$validStart || !$validEnd) {
            throw new UnprocessableContentException(
                __('Les dates de la plage doivent respecter le format AAAA-MM-JJ.'),
            );
        }

        if ($startDate > $endDate) {
            throw new UnprocessableContentException(
                __('La date de début doit être antérieure ou égale à la date de fin.'),
            );
        }
    }

    /**
     * Résout l'ambiguïté des noms de colonnes entre le format JSON et l'ORM SQL.
     * (Méthode privée extraite pour respecter le principe DRY)
     *
     * @param string $field Le champ envoyé par Tabulator (ex: "id" ou "role.name")
     * @param string $mainAlias L'alias de la table principale
     * @param array<string, string> $fieldMap Correspondance entre champs JSON et champs ORM.
     * @return string Le champ sécurisé pour l'ORM (ex: "Users.id" ou "Roles.name")
     */
    private function resolveOrmField(string $field, string $mainAlias, array $fieldMap = []): string
    {
        if (isset($fieldMap[$field])) {
            return $fieldMap[$field];
        }

        if (strpos($field, '.') === false) {
            return $mainAlias . '.' . $field;
        }

        [$relation, $column] = explode('.', $field, 2);
        $relationAlias = Inflector::camelize(Inflector::pluralize($relation));

        return $relationAlias . '.' . $column;
    }

    /**
     * Formate la réponse paginée pour Tabulator.
     *
     * @param \Cake\Datasource\Paging\PaginatedInterface<int, \Cake\Datasource\EntityInterface> $paginatedData Les entités issues de la pagination
     * @param callable|null $rightsFormatter Fonction anonyme pour injecter les grid_rights
     * @return array{data: list<\Cake\Datasource\EntityInterface>, last_page: int} Structure JSON attendue par Tabulator
     */
    public function adaptResponse(PaginatedInterface $paginatedData, ?callable $rightsFormatter = null): array
    {
        // 1. CRUCIAL : On fige les entités dans un tableau physique (Array).
        // Cela empêche le moteur JSON de relancer un cycle d'itération
        // et de perdre nos droits dynamiques (grid_rights) calculés ci-dessous.
        $entities = [];
        foreach ($paginatedData->items() as $item) {
            $entities[] = $item;
        }

        // 2. Application des droits via la fabrique DRY du contrôleur
        if ($rightsFormatter !== null) {
            foreach ($entities as $entity) {
                $entity->set('grid_rights', $rightsFormatter($entity));
            }
        }

        // 3. Récupération des métadonnées de pagination (CakePHP 5)
        $pagingParams = $paginatedData->pagingParams();

        // 4. Formatage standard Tabulator
        return [
            'data' => $entities,
            'last_page' => $pagingParams['pageCount'] ?? 1, // Restauration de last_page !
        ];
    }
}
