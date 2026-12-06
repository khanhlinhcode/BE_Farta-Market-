<?php

namespace App\Services\Rag;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class QdrantVectorStore
{
    public function upsert(array $chunks, array $vectors): void
    {
        if (! (bool) config('services.rag.vector_enabled', false)) {
            return;
        }
        if (count($chunks) !== count($vectors) || $chunks === []) {
            throw new RuntimeException('RAG_VECTOR_INPUT_INVALID');
        }

        $points = [];
        foreach ($chunks as $index => $chunk) {
            $points[] = [
                'id' => $chunk['chunk_id'],
                'vector' => $vectors[$index],
                'payload' => [
                    'source_id' => $chunk['source_id'],
                    'title' => $chunk['title'],
                    'section' => $chunk['section'],
                    'language' => $chunk['language'],
                    'content' => $chunk['content'],
                    'content_hash' => $chunk['content_hash'],
                    'version' => $chunk['version'],
                ],
            ];
        }

        $request = Http::acceptJson()
            ->withToken((string) config('services.rag.qdrant_api_key'))
            ->timeout((int) config('services.rag.qdrant_timeout', 3))
            ->put($this->url('/collections/'.config('services.rag.qdrant_collection', 'farta_market_knowledge').'/points'), [
                'points' => $points,
            ]);

        if ($request->failed()) {
            throw new RuntimeException('RAG_VECTOR_UNAVAILABLE');
        }
    }

    public function search(array $vector, int $limit = 5): array
    {
        if (! (bool) config('services.rag.vector_enabled', false)) {
            return [];
        }

        $response = Http::acceptJson()
            ->withToken((string) config('services.rag.qdrant_api_key'))
            ->timeout((int) config('services.rag.qdrant_timeout', 3))
            ->post($this->url('/collections/'.config('services.rag.qdrant_collection', 'farta_market_knowledge').'/points/search'), [
                'vector' => $vector,
                'limit' => max(1, min($limit, 10)),
                'with_payload' => true,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('RAG_VECTOR_UNAVAILABLE');
        }

        return $response->json('result', []);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.rag.qdrant_url', 'http://127.0.0.1:6333'), '/').$path;
    }
}
