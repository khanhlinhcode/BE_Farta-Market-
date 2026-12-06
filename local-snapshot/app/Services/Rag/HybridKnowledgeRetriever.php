<?php

namespace App\Services\Rag;

class HybridKnowledgeRetriever
{
    public function __construct(private readonly LexicalRetriever $lexical) {}

    public function retrieve(string $query, string $language = 'vi', array $intents = ['faq'], int $limit = 5): array
    {
        $chunks = $this->lexical->search($query, $language, $intents, $limit);
        return [
            'chunks' => $chunks,
            'query' => $query,
            'mode' => 'lexical',
            'confidence' => $chunks[0]['score'] ?? 0.0,
            'rewritten' => false,
        ];
    }
}
