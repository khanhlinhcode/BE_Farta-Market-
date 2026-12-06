<?php

namespace App\Console\Commands;

use App\Services\Chat\ChatGateCalibration;
use App\Services\Chat\ChatKnowledgeRetriever;
use Illuminate\Console\Command;

class CalibrateChatKnowledge extends Command
{
    protected $signature = 'chat:knowledge:calibrate {--dataset= : Path to the labelled dataset JSON} {--json : Print the raw rows as JSON instead of the report}';

    protected $description = 'Score the labelled retrieval-gate dataset against the real knowledge index and suggest gate thresholds';

    public function handle(ChatKnowledgeRetriever $retriever): int
    {
        $path = (string) ($this->option('dataset') ?: resource_path('chat/evaluation/retrieval-gate-dataset.json'));
        $cases = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['cases'];
        $rows = [];
        foreach ($cases as $case) {
            $probe = $retriever->probe($case['q']);
            $top = $probe['hits'][0] ?? null;
            $rows[] = [
                'id' => $case['id'], 'label' => $case['label'], 'kind' => $case['kind'] ?? ($case['handler'] ?? ''), 'q' => $case['q'],
                'expect' => $case['expect'] ?? [],
                'dense_top' => $probe['dense_top'], 'sparse_top' => $probe['sparse_top'],
                'top' => $top === null ? '-' : $top['source_id'].'#'.mb_substr($top['section'], 0, 36).($top['reachable'] ? '' : ' (UNREACHABLE)'),
                'rank1_ok' => $top !== null && in_array($top['source_id'], $case['expect'] ?? [], true),
                'top3_ok' => count(array_intersect(array_column(array_slice($probe['hits'], 0, 3), 'source_id'), $case['expect'] ?? [])) > 0,
            ];
        }
        if ($this->option('json')) {
            $this->line(json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }
        if (array_filter($rows, fn (array $row): bool => $row['dense_top'] !== null) === []) {
            $this->warn('No dense scores: enable AI_VECTOR_SEARCH_ENABLED and QDRANT_INFERENCE_ENABLED and run chat:knowledge:sync first.');
        }

        foreach ($rows as $row) {
            $this->line(sprintf(
                '%-5s %-11s dense=%s sparse=%-3d %s%s | %s => %s',
                $row['label'], $row['kind'], $row['dense_top'] === null ? ' n/a ' : number_format($row['dense_top'], 3), $row['sparse_top'],
                $row['label'] === 'in' ? ($row['rank1_ok'] ? 'R1 ' : ($row['top3_ok'] ? 'R3 ' : 'MISS ')) : '',
                '', $row['q'], $row['top'],
            ));
        }

        $in = array_filter($rows, fn (array $row): bool => $row['label'] === 'in');
        $this->newLine();
        $this->info(sprintf('in: %d | top-1 source correct %d | expected source in top 3 %d',
            count($in), count(array_filter($in, fn (array $row): bool => $row['rank1_ok'])), count(array_filter($in, fn (array $row): bool => $row['top3_ok']))));
        foreach (['in', 'out', 'other'] as $label) {
            $dense = array_filter(array_column(array_filter($rows, fn (array $row): bool => $row['label'] === $label), 'dense_top'), fn ($value): bool => $value !== null);
            $sparse = array_column(array_filter($rows, fn (array $row): bool => $row['label'] === $label), 'sparse_top');
            if ($dense !== []) {
                $this->line(sprintf('%-5s dense_top min %.3f max %.3f | sparse_top min %d max %d', $label, min($dense), max($dense), min($sparse), max($sparse)));
            }
        }

        $best = ChatGateCalibration::best($rows);
        if ($best === null) {
            return self::SUCCESS;
        }
        $this->newLine();
        $this->info(sprintf(
            'Suggested gate: AI_RETRIEVAL_GATE_DENSE_MIN=%.4f AI_RETRIEVAL_GATE_SPARSE_MIN=%d -> accepts %d/%d in, %d out, %d other (%d equally good settings)',
            $best['dense'], $best['sparse'], $best['metrics']['in_accepted'], $best['metrics']['in'], $best['metrics']['out_accepted'], $best['metrics']['other_claimed'], $best['ties'],
        ));

        return self::SUCCESS;
    }
}
