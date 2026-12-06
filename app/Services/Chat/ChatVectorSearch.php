<?php

namespace App\Services\Chat;

use App\Models\ChatKnowledgeDocument;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ChatVectorSearch
{
    private bool $sourceIndexEnsured = false;

    public function syncEnabled(): bool
    {
        return (bool) config('services.ai_chat.qdrant_inference_enabled', false);
    }

    /**
     * @param  array<int, string>  $allowedSourceIds
     * @return array<int, int> chunk database IDs in rank order
     */
    public function search(string $query, int $limit = 5, array $allowedSourceIds = [], ?string $topic = null): array
    {
        return array_column($this->searchScored($query, $limit, $allowedSourceIds, $topic), 'id');
    }

    /**
     * Same query as search(), keeping the cosine score Qdrant returns. The score is a relevance signal only,
     * never evidence authority.
     *
     * @param  array<int, string>  $allowedSourceIds
     * @return array<int, array{id: int, score: float}> in rank order
     */
    public function searchScored(string $query, int $limit = 5, array $allowedSourceIds = [], ?string $topic = null): array
    {
        if (! $this->syncEnabled()) {
            throw new RuntimeException('Qdrant Cloud Inference is disabled.');
        }

        $payload = [
            'query' => [
                'text' => $query,
                'model' => $this->model(),
            ],
            'limit' => min(20, max(1, $limit)),
            'with_payload' => true,
        ];
        $must = [];
        if ($allowedSourceIds !== []) {
            $must[] = [
                'key' => 'source_id',
                'match' => ['any' => array_values(array_unique($allowedSourceIds))],
            ];
        }
        if ($topic !== null && $topic !== '') {
            $must[] = [
                'key' => 'topic',
                'match' => ['value' => $topic],
            ];
        }
        if ($must !== []) {
            $payload['filter'] = ['must' => $must];
        }
        $points = $this->client()->post($this->endpoint('/points/query'), $payload)
            ->throw()->json('result.points', []);

        return collect(is_array($points) ? $points : [])
            ->map(fn ($point) => ['id' => $point['payload']['chunk_id'] ?? null, 'score' => (float) ($point['score'] ?? 0.0)])
            ->filter(fn (array $hit) => is_int($hit['id']) || ctype_digit((string) $hit['id']))
            ->map(fn (array $hit) => ['id' => (int) $hit['id'], 'score' => $hit['score']])
            ->unique('id')->values()->all();
    }

    public function syncDocument(ChatKnowledgeDocument $document): int
    {
        if (! $this->syncEnabled()) {
            return 0;
        }

        $this->configuration();
        $this->ensureSourceIndex();
        $this->deleteSource($document->source_id);
        $chunks = $document->chunks()->get();
        foreach ($chunks->chunk(32) as $batch) {
            $points = $batch->map(fn ($chunk) => [
                'id' => (int) $chunk->id,
                'vector' => [
                    'text' => $chunk->retrieval_text ?: $chunk->content,
                    'model' => $this->model(),
                ],
                'payload' => [
                    'chunk_id' => (int) $chunk->id,
                    'source_id' => $document->source_id,
                    'locale' => $document->locale,
                    'topic' => $document->topic,
                    'checksum' => $chunk->checksum,
                ],
            ])->values()->all();

            $this->client()->put($this->endpoint('/points').'?wait=true', [
                'points' => $points,
            ])->throw();
        }

        return $chunks->count();
    }

    public function deleteSource(string $sourceId): void
    {
        if (! $this->syncEnabled()) {
            return;
        }

        $this->ensureSourceIndex();
        $this->client()->post($this->endpoint('/points/delete').'?wait=true', [
            'filter' => [
                'must' => [[
                    'key' => 'source_id',
                    'match' => ['value' => $sourceId],
                ]],
            ],
        ])->throw();
    }

    private function ensureSourceIndex(): void
    {
        if ($this->sourceIndexEnsured) {
            return;
        }

        // search() filters on both fields; Qdrant Cloud rejects a filter on an unindexed key.
        foreach (['source_id', 'topic'] as $field) {
            $this->client()->put($this->endpoint('/index').'?wait=true', [
                'field_name' => $field,
                'field_schema' => 'keyword',
            ])->throw();
        }
        $this->sourceIndexEnsured = true;
    }

    private function client(): PendingRequest
    {
        $configuration = $this->configuration();

        return Http::acceptJson()
            ->withHeaders(['api-key' => $configuration['key']])
            ->connectTimeout(2)
            ->timeout(15);
    }

    private function endpoint(string $suffix): string
    {
        $configuration = $this->configuration();

        return $configuration['url'].'/collections/'.rawurlencode($configuration['collection']).$suffix;
    }

    private function model(): string
    {
        return $this->configuration()['model'];
    }

    /** @return array{url: string, key: string, collection: string, model: string} */
    private function configuration(): array
    {
        $configuration = [
            'url' => rtrim((string) config('services.ai_chat.qdrant_url'), '/'),
            'key' => (string) config('services.ai_chat.qdrant_key'),
            'collection' => (string) config('services.ai_chat.qdrant_collection'),
            'model' => (string) config('services.ai_chat.qdrant_inference_model'),
        ];
        if (in_array('', $configuration, true)) {
            throw new RuntimeException('Qdrant Cloud Inference is not fully configured.');
        }
        if (! preg_match('/^farta_chat_knowledge(?:_[a-z0-9_-]+)?$/', $configuration['collection'])) {
            throw new RuntimeException('Qdrant collection must be dedicated to Farta chat knowledge.');
        }

        return $configuration;
    }
}
