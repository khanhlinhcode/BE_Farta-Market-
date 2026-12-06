<?php

namespace App\Services\Chat;

/**
 * Pure maths for choosing the retrieval gate thresholds from labelled probe results. A row is
 * `['label' => in|out|other, 'dense_top' => ?float, 'sparse_top' => int]`.
 *
 * The gate accepts a question when dense_top >= $dense and sparse_top >= $sparse. A good setting accepts
 * as many `in` rows as possible while accepting no `out` row and claiming no `other` row.
 */
final class ChatGateCalibration
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{in: int, in_accepted: int, false_accepts: int, out_accepted: int, other_claimed: int}
     */
    public static function evaluate(array $rows, float $dense, int $sparse): array
    {
        $result = ['in' => 0, 'in_accepted' => 0, 'false_accepts' => 0, 'out_accepted' => 0, 'other_claimed' => 0];
        foreach ($rows as $row) {
            $accepted = $row['dense_top'] !== null && $row['dense_top'] >= $dense && $row['sparse_top'] >= $sparse;
            if ($row['label'] === 'in') {
                $result['in']++;
                $result['in_accepted'] += $accepted ? 1 : 0;
            } elseif ($accepted) {
                $result['false_accepts']++;
                $result[$row['label'] === 'out' ? 'out_accepted' : 'other_claimed']++;
            }
        }

        return $result;
    }

    /**
     * Best setting: fewest false accepts, then most `in` rows accepted; among ties the smallest sparse minimum
     * and the middle dense value, so the choice does not sit on the edge of the data.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{dense: float, sparse: int, metrics: array<string, int>, ties: int}|null
     */
    public static function best(array $rows): ?array
    {
        if (array_filter($rows, fn (array $row): bool => $row['dense_top'] !== null) === []) {
            return null;
        }
        $candidates = [];
        for ($dense = 0.78; $dense <= 0.95 + 1e-9; $dense += 0.0025) {
            for ($sparse = 0; $sparse <= 14; $sparse++) {
                $metrics = self::evaluate($rows, round($dense, 4), $sparse);
                $candidates[] = ['dense' => round($dense, 4), 'sparse' => $sparse, 'metrics' => $metrics];
            }
        }
        usort($candidates, fn (array $a, array $b): int => [$a['metrics']['false_accepts'], -$a['metrics']['in_accepted'], $a['sparse']]
            <=> [$b['metrics']['false_accepts'], -$b['metrics']['in_accepted'], $b['sparse']]);
        $top = $candidates[0];
        $ties = array_values(array_filter($candidates, fn (array $candidate): bool => $candidate['metrics']['false_accepts'] === $top['metrics']['false_accepts']
            && $candidate['metrics']['in_accepted'] === $top['metrics']['in_accepted']
            && $candidate['sparse'] === $top['sparse']));
        $middle = $ties[intdiv(count($ties), 2)];

        return ['dense' => $middle['dense'], 'sparse' => $middle['sparse'], 'metrics' => $middle['metrics'], 'ties' => count($ties)];
    }
}
