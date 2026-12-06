<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Reagent;
use InvalidArgumentException;

/** Аудит сохранённой выгрузки SS14 без записи в БД и без обращения к актуальным YAML. */
final class ReagentAudit
{
    public static function inspect(array $data): array
    {
        $reagents = self::records($data, 'reagents');
        $reactions = self::records($data, 'reactions');
        $produced = $used = $catalysts = $missing = $reactionIssues = [];
        $unsupportedProducts = 0;

        foreach ($reactions as $id => $reaction) {
            $products = self::map($reaction['products'] ?? null, "reactions.$id.products");
            $reactants = self::map($reaction['reactants'] ?? null, "reactions.$id.reactants");
            $issues = [];
            if (count($products) !== 1) {
                ++$unsupportedProducts;
                $issues[] = 'product_count_not_one';
            }
            foreach ($products as $target => $amount) {
                $produced[$target][$id] = $reaction;
                if (! isset($reagents[$target])) {
                    $missing[$target]['product_of'][] = $id;
                    $issues[] = 'missing_product';
                }
                if (! is_numeric($amount) || (float) $amount <= 0 || (float) $amount > 10000) {
                    $issues[] = 'invalid_product_amount_for_import';
                }
            }
            foreach ($reactants as $ingredient => $info) {
                $used[$ingredient][$id] = true;
                if (is_array($info) && ! empty($info['catalyst'])) {
                    $catalysts[$ingredient][$id] = true;
                }
                if (! isset($reagents[$ingredient])) {
                    $missing[$ingredient]['reactant_of'][] = $id;
                    $issues[] = 'missing_reactant';
                }
                if (! is_array($info) || ! is_numeric($info['amount'] ?? null) || (float) $info['amount'] <= 0) {
                    $issues[] = 'invalid_reactant_amount_for_import';
                }
            }
            if ($reactants === []) {
                $issues[] = 'no_reactants_for_import';
            }
            if ($issues !== []) {
                $reactionIssues[$id] = array_values(array_unique($issues));
            }
        }

        $rows = $aliases = $signatures = [];
        $summary = [
            'reagents' => count($reagents), 'reactions' => count($reactions),
            'by_source' => [], 'by_purpose' => array_fill_keys(ReagentClassifier::keys(), 0),
            'with_production_reaction' => 0, 'used_in_reactions' => 0, 'used_as_catalyst' => 0,
            'without_description_or_effects' => 0, 'empty_but_has_known_use' => 0,
            'empty_without_known_use' => 0, 'unknown_purpose' => 0,
            'modified_reagents' => 0, 'modified_reactions' => 0,
            'missing_reference_ids' => count($missing),
            'reactions_with_import_issues' => count($reactionIssues),
            'reactions_without_exactly_one_product' => $unsupportedProducts,
        ];
        foreach ($reactions as $reaction) {
            if (in_array('modified', (array) ($reaction['forkStatus'] ?? []), true)) {
                ++$summary['modified_reactions'];
            }
        }

        foreach ($reagents as $id => $raw) {
            $source = (string) ($raw['source'] ?? 'unknown');
            $name = (string) ($raw['name'] ?? $id);
            $nameRu = (string) ($raw['nameRu'] ?? '');
            // Используем тот же классификатор без запроса и сохранения модели.
            $model = new Reagent([
                'name' => $nameRu !== '' ? $nameRu : $name,
                'effects' => (string) ($raw['effects'] ?? ''),
                'extra_data' => $raw,
            ]);
            $model->setRelation('category', new Category(['name' => (string) ($raw['category'] ?? '')]));
            $purposes = ReagentClassifier::classify($model);
            $unknown = isset($purposes['unknown']);
            foreach (array_keys($purposes) as $purpose) {
                ++$summary['by_purpose'][$purpose];
            }
            $summary['by_source'][$source] = ($summary['by_source'][$source] ?? 0) + 1;
            $effectEvidence = self::hasEffectEvidence($raw);
            $hasDescription = self::hasText($raw['desc'] ?? null) || self::hasText($raw['descRu'] ?? null);
            $empty = ! $hasDescription && ! $effectEvidence;
            $hasRecipe = ! empty($produced[$id]) || ! empty($raw['recipe']);
            $isUsed = ! empty($used[$id]);
            $knownUse = $hasRecipe || $isUsed || ! empty($raw['obtainSources'])
                || ! empty($raw['isBase']) || ! empty($raw['isDispenser']);
            $modified = in_array('modified', (array) ($raw['forkStatus'] ?? []), true);
            $summary['with_production_reaction'] += (int) ! empty($produced[$id]);
            $summary['used_in_reactions'] += (int) $isUsed;
            $summary['used_as_catalyst'] += (int) ! empty($catalysts[$id]);
            $summary['without_description_or_effects'] += (int) $empty;
            $summary['empty_but_has_known_use'] += (int) ($empty && $knownUse);
            $summary['empty_without_known_use'] += (int) ($empty && ! $knownUse);
            $summary['unknown_purpose'] += (int) $unknown;
            $summary['modified_reagents'] += (int) $modified;

            $recipeForkChanges = [];
            foreach ($produced[$id] ?? [] as $reactionId => $reaction) {
                if (! empty($reaction['forkStatus'])) {
                    $recipeForkChanges[$reactionId] = [
                        'status' => $reaction['forkStatus'], 'notes' => $reaction['forkNotes'] ?? [],
                    ];
                }
            }
            $rows[$id] = [
                'name' => $name, 'name_ru' => $nameRu ?: null, 'source' => $source,
                'category' => $raw['category'] ?? null, 'group' => $raw['group'] ?? null,
                'purposes' => $purposes, 'has_description' => $hasDescription,
                'effect_tags' => $raw['effectTags'] ?? [],
                'verified_mechanics_count' => count((array) ($raw['verifiedMechanics'] ?? [])),
                'plant_effects_count' => count((array) ($raw['plantEffects'] ?? [])),
                'metabolism_paths' => $raw['metabolismPaths'] ?? [],
                'has_exported_recipe' => $hasRecipe,
                'production_reactions' => array_keys($produced[$id] ?? []),
                'ingredient_reactions' => count($used[$id] ?? []),
                'catalyst_reactions' => count($catalysts[$id] ?? []),
                'is_base' => ! empty($raw['isBase']), 'is_dispenser' => ! empty($raw['isDispenser']),
                'obtain_sources_count' => count((array) ($raw['obtainSources'] ?? [])),
                'also_in' => $raw['alsoIn'] ?? [], 'fork_status' => $raw['forkStatus'] ?? [],
                'fork_notes' => $raw['forkNotes'] ?? [], 'production_fork_changes' => $recipeForkChanges,
                'needs_manual_review' => $unknown || ($empty && ! $knownUse) || $modified || $recipeForkChanges !== [],
                'empty_candidate' => $empty && ! $knownUse,
            ];
            $signatures[$id] = [
                'effects' => $effectEvidence ? self::effectSignature($raw) : null,
                'recipes' => self::recipeSignatures($id, $produced[$id] ?? []),
            ];
            foreach (array_unique([self::normalizeName($name), self::normalizeName($nameRu)]) as $alias) {
                if ($alias !== '') {
                    $aliases[$alias][] = (string) $id;
                }
            }
        }

        // Кандидаты имеют одинаковые нормализованные названия. Записи не объединяем,
        // даже если данные совпадают: экстрактор объединяет переопределения с одинаковым ID.
        $pairs = [];
        foreach ($aliases as $alias => $ids) {
            sort($ids, SORT_STRING);
            for ($i = 0; $i < count($ids); ++$i) {
                for ($j = $i + 1; $j < count($ids); ++$j) {
                    [$a, $b] = [$ids[$i], $ids[$j]];
                    $key = json_encode([$a, $b], JSON_THROW_ON_ERROR);
                    if (! isset($pairs[$key])) {
                        $effectComparison = self::compare($signatures[$a]['effects'], $signatures[$b]['effects']);
                        $recipeComparison = self::compare($signatures[$a]['recipes'], $signatures[$b]['recipes']);
                        $hasForkAnnotations = ! empty($rows[$a]['fork_status']) || ! empty($rows[$b]['fork_status'])
                            || ! empty($rows[$a]['production_fork_changes']) || ! empty($rows[$b]['production_fork_changes']);
                        $pairs[$key] = [
                            'ids' => [$a, $b], 'sources' => [$rows[$a]['source'], $rows[$b]['source']],
                            'matching_names' => [], 'effects' => $effectComparison, 'recipes' => $recipeComparison,
                            'has_fork_annotations' => $hasForkAnnotations,
                            'assessment' => in_array('different_export', [$effectComparison, $recipeComparison], true)
                                ? 'different_export'
                                : ($effectComparison === 'same_export' && $recipeComparison === 'same_export' && ! $hasForkAnnotations
                                    ? 'same_export_review_required' : 'insufficient_evidence'),
                        ];
                    }
                    $pairs[$key]['matching_names'][] = $alias;
                }
            }
        }
        $summary['duplicate_candidate_pairs'] = count($pairs);
        $summary['duplicate_assessments'] = array_count_values(array_column($pairs, 'assessment'));
        ksort($summary['by_source']);
        ksort($rows);
        ksort($missing);
        ksort($pairs);
        ksort($reactionIssues);

        return [
            'snapshot' => ['schema' => $data['meta']['schemaVersion'] ?? null, 'generated' => $data['meta']['generated'] ?? null],
            'limitations' => [
                'Exported game data only; the database and upstream YAML are not queried.',
                'Same-ID fork overrides can be collapsed by the exporter. Missing annotations are not proof of equality.',
                'Duplicate candidates are normalized name matches, not a complete semantic duplicate search.',
                'same_export means matching exported evidence, never verified identity or permission to merge.',
                'Import issue flags are diagnostic, not a complete simulation of the importer.',
            ],
            'summary' => $summary, 'reagents' => $rows, 'duplicate_candidates' => array_values($pairs),
            'missing_references' => $missing, 'reaction_import_issues' => $reactionIssues,
        ];
    }

    private static function records(array $data, string $key): array
    {
        $records = self::map($data[$key] ?? null, $key);
        if ($records === []) {
            throw new InvalidArgumentException("Empty dataset: $key");
        }
        foreach ($records as $id => $record) {
            if (! is_string($id) || $id === '' || ! is_array($record)) {
                throw new InvalidArgumentException("Invalid record in $key: $id");
            }
        }
        return $records;
    }

    private static function map(mixed $value, string $path): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException("Expected object/map at $path");
        }
        return $value;
    }

    private static function hasText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private static function hasEffectEvidence(array $raw): bool
    {
        return self::hasText($raw['effects'] ?? null) || ! empty($raw['verifiedMechanics'])
            || ! empty($raw['effectTags']) || ! empty($raw['plantEffects']);
    }

    private static function normalizeName(string $name): string
    {
        $name = str_replace('ё', 'е', mb_strtolower(trim($name), 'UTF-8'));
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    // Сортируем только множества и словари, сохраняя содержимое каждой записи механики.
    private static function effectSignature(array $raw): string
    {
        $fields = [];
        foreach (['effectTags', 'verifiedMechanics', 'plantEffects', 'metabolismPaths'] as $key) {
            $values = array_map(fn ($value) => self::encodeCanonical($value), (array) ($raw[$key] ?? []));
            sort($values, SORT_STRING);
            $fields[$key] = array_values(array_unique($values));
        }
        // Текстовые эффекты выгрузки могут содержать сведения, отсутствующие в тегах.
        $lines = preg_split('/\s*(?:;|·|•|\R)\s*/u', trim((string) ($raw['effects'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($lines, SORT_STRING);
        $fields['effects'] = array_values(array_unique($lines));
        foreach (['boilingPoint', 'meltingPoint', 'overdose', 'criticalOverdose'] as $key) {
            $fields[$key] = $raw[$key] ?? null;
        }
        return self::encodeCanonical($fields);
    }

    private static function recipeSignatures(string $target, array $reactions): ?array
    {
        if ($reactions === []) {
            return null;
        }
        $signatures = [];
        foreach ($reactions as $reaction) {
            $products = $reaction['products'];
            $amount = $products[$target];
            unset($products[$target]);
            $mixers = (array) ($reaction['mixer'] ?? []);
            sort($mixers, SORT_STRING);
            // Сохраняем точные ID других продуктов и компонентов; не считаем псевдонимы
            // идентичными и не игнорируем условия или катализаторы.
            $signatures[] = self::encodeCanonical([
                'reactants' => $reaction['reactants'], 'target_amount' => $amount, 'other_products' => $products,
                'min_temp' => $reaction['minTemp'] ?? null, 'max_temp' => $reaction['maxTemp'] ?? null,
                'mixer' => $mixers, 'priority' => $reaction['priority'] ?? 0,
                'impact' => $reaction['impact'] ?? null, 'effects' => $reaction['effects'] ?? null,
            ]);
        }
        sort($signatures, SORT_STRING);
        return array_values(array_unique($signatures));
    }

    private static function compare(mixed $a, mixed $b): string
    {
        if ($a === null || $b === null) {
            return 'insufficient_evidence';
        }
        return $a === $b ? 'same_export' : 'different_export';
    }

    private static function encodeCanonical(mixed $value): string
    {
        return json_encode(self::canonical($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        return array_map(fn ($item) => self::canonical($item), $value);
    }
}
