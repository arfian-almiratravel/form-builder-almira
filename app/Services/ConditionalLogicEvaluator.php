<?php

namespace App\Services;

/**
 * Evaluates `visibleWhen` conditional logic per docs/03-form-schema.md §5.
 *
 * Pure PHP, no eval/code execution. Mirrors the frontend evaluator semantics:
 * strict comparisons, trimmed strings, topological dependency ordering, and
 * hidden fields treated as empty for dependent conditions.
 */
final class ConditionalLogicEvaluator
{
    public function __construct(private readonly FormSchemaReader $reader) {}

    /**
     * Compute visibility for every answerable field in the schema.
     *
     * @param  array<array-key, mixed>  $schema
     * @param  array<array-key, mixed>  $answers
     * @return array<string, bool> field ID => visible
     */
    public function computeVisibility(array $schema, array $answers): array
    {
        $fields = $this->reader->answerableFields($schema);
        $orderedIds = array_keys($fields);

        /** @var array<string, array<string, true>> $deps */
        $deps = [];
        /** @var array<string, array<string, true>> $dependents */
        $dependents = [];
        /** @var array<string, int> $indegree */
        $indegree = [];

        foreach ($orderedIds as $id) {
            $deps[$id] = [];
            $dependents[$id] = [];
            $indegree[$id] = 0;
        }

        foreach ($orderedIds as $id) {
            $field = $fields[$id];
            $rule = $field['visibleWhen'] ?? null;

            if (! is_array($rule)) {
                continue;
            }

            $conditions = $rule['conditions'] ?? null;

            if (! is_array($conditions)) {
                continue;
            }

            foreach ($conditions as $condition) {
                if (! is_array($condition)) {
                    continue;
                }

                $ref = $condition['fieldId'] ?? null;

                if (! is_string($ref) || $ref === $id || ! isset($fields[$ref])) {
                    continue;
                }

                if (! isset($deps[$id][$ref])) {
                    $deps[$id][$ref] = true;
                    $indegree[$id]++;
                    $dependents[$ref][$id] = true;
                }
            }
        }

        $queue = [];

        foreach ($orderedIds as $id) {
            if ($indegree[$id] === 0) {
                $queue[] = $id;
            }
        }

        /** @var array<string, bool> $visibility */
        $visibility = [];
        /** @var array<string, true> $hidden */
        $hidden = [];
        /** @var array<string, mixed> $effectiveAnswers */
        $effectiveAnswers = $this->normalizeAnswers($answers);

        $evaluateField = function (string $id) use ($fields, $effectiveAnswers, &$visibility, &$hidden): void {
            $field = $fields[$id];
            $rule = $field['visibleWhen'] ?? null;

            $visible = ! is_array($rule) || $this->evaluateVisibleWhen($rule, $effectiveAnswers, $fields, $hidden);

            $visibility[$id] = $visible;

            if (! $visible) {
                $hidden[$id] = true;
                $effectiveAnswers[$id] = null;
            }
        };

        while ($queue !== []) {
            $id = array_shift($queue);
            $evaluateField($id);

            foreach (array_keys($dependents[$id]) as $dependent) {
                $indegree[$dependent]--;

                if ($indegree[$dependent] <= 0) {
                    $queue[] = $dependent;
                }
            }
        }

        // Defensive: schema cycles are rejected at publish time, but never hang.
        foreach ($orderedIds as $id) {
            if (! array_key_exists($id, $visibility)) {
                $evaluateField($id);
            }
        }

        return $visibility;
    }

    /**
     * @param  array<array-key, mixed>  $answers
     * @return array<string, mixed>
     */
    private function normalizeAnswers(array $answers): array
    {
        $normalized = [];

        foreach ($answers as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $rule
     * @param  array<string, mixed>  $answers
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, true>  $hidden
     */
    private function evaluateVisibleWhen(array $rule, array $answers, array $fields, array $hidden): bool
    {
        $conditions = $rule['conditions'] ?? null;

        if (! is_array($conditions) || $conditions === []) {
            return true;
        }

        $logic = $rule['logic'] ?? 'all';

        foreach ($conditions as $condition) {
            if (! is_array($condition)) {
                return false;
            }

            $fieldId = $condition['fieldId'] ?? null;

            if (! is_string($fieldId) || ! isset($fields[$fieldId])) {
                if ($logic === 'any') {
                    continue;
                }

                return false;
            }

            $rawValue = isset($hidden[$fieldId]) ? null : ($answers[$fieldId] ?? null);
            $result = $this->evaluateCondition($condition, $rawValue);

            if ($logic === 'any' && $result) {
                return true;
            }

            if ($logic !== 'any' && ! $result) {
                return false;
            }
        }

        return $logic !== 'any';
    }

    /**
     * @param  array<array-key, mixed>  $condition
     */
    private function evaluateCondition(array $condition, mixed $answer): bool
    {
        $operator = $condition['operator'] ?? null;

        if (! is_string($operator)) {
            return false;
        }

        $expected = $condition['value'] ?? null;

        if ($operator === 'empty') {
            return $this->isValueEmpty($answer);
        }

        if ($operator === 'not_empty') {
            return ! $this->isValueEmpty($answer);
        }

        if ($operator === 'eq') {
            return $this->strictEqual($answer, $expected);
        }

        if ($operator === 'neq') {
            return ! $this->strictEqual($answer, $expected);
        }

        if ($operator === 'in' || $operator === 'not_in') {
            if ($this->isValueEmpty($answer)) {
                return $operator === 'not_in';
            }

            if (! is_array($expected)) {
                return $operator === 'not_in';
            }

            $found = false;

            foreach ($expected as $item) {
                if ($this->strictEqual($answer, $item)) {
                    $found = true;
                    break;
                }
            }

            return $operator === 'in' ? $found : ! $found;
        }

        if (in_array($operator, ['gt', 'gte', 'lt', 'lte'], true)) {
            return $this->compareOrdered($answer, $expected, $operator);
        }

        return false;
    }

    public function isValueEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        if (is_array($value)) {
            return $value === [];
        }

        return false;
    }

    private function strictEqual(mixed $answer, mixed $expected): bool
    {
        $aEmpty = $this->isValueEmpty($answer);
        $bEmpty = $this->isValueEmpty($expected);

        if ($aEmpty && $bEmpty) {
            return true;
        }

        if ($aEmpty || $bEmpty) {
            return false;
        }

        if (is_int($answer) && is_int($expected)) {
            return $answer === $expected;
        }

        if (is_float($answer) && is_float($expected)) {
            return $answer === $expected;
        }

        if (is_int($answer) && is_float($expected)) {
            return (float) $answer === $expected;
        }

        if (is_float($answer) && is_int($expected)) {
            return $answer === (float) $expected;
        }

        if (is_string($answer) && is_string($expected)) {
            return trim($answer) === trim($expected);
        }

        return false;
    }

    private function compareOrdered(mixed $answer, mixed $expected, string $operator): bool
    {
        if ($this->isValueEmpty($answer) || $this->isValueEmpty($expected)) {
            return false;
        }

        $comparison = null;

        if ((is_int($answer) || is_float($answer)) && (is_int($expected) || is_float($expected))) {
            $comparison = $answer <=> $expected;
        } elseif (is_string($answer) && is_string($expected)) {
            $comparison = strcmp(trim($answer), trim($expected));
        }

        if ($comparison === null) {
            return false;
        }

        return match ($operator) {
            'gt' => $comparison > 0,
            'gte' => $comparison >= 0,
            'lt' => $comparison < 0,
            'lte' => $comparison <= 0,
            default => false,
        };
    }
}
