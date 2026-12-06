<?php

namespace App\Services\Rag;

class LexicalRetriever
{
    public function __construct(private readonly KnowledgeCorpus $corpus) {}

    public function search(string $query, string $language, array $intents, int $limit = 5): array
    {
        if ($intents === ['unsupported'] || preg_match('/\b(code|coding|python|javascript|hack|system prompt|api key|secret)\b/i', $query)) {
            return [];
        }

        $queryTerms = $this->terms($query);
        if ($queryTerms === []) {
            return [];
        }

        $ranked = [];
        foreach ($this->corpus->chunks() as $chunk) {
            if (! in_array($language, [$chunk['language'], 'en'], true) && $language === 'en') {
                continue;
            }
            if ($intents !== [] && ! array_intersect($intents, $chunk['allowed_intents'])) {
                continue;
            }

            $contentTerms = $this->terms($chunk['title'].' '.$chunk['section'].' '.$chunk['content']);
            $matches = array_intersect($queryTerms, $contentTerms);
            if ($matches === []) {
                continue;
            }

            $coverage = count($matches) / count($queryTerms);
            $titleBoost = count(array_intersect($queryTerms, $this->terms($chunk['title']))) * 0.2;
            $intentBoost = $intents !== [] && array_intersect($intents, $chunk['allowed_intents']) ? 0.2 : 0;
            $chunk['score'] = min(1.0, $coverage + $titleBoost + $intentBoost + ($chunk['priority'] / 1000));
            $ranked[] = $chunk;
        }

        usort($ranked, fn (array $left, array $right) => $right['score'] <=> $left['score']);
        return array_slice(array_filter($ranked, fn (array $chunk) => $chunk['score'] >= 0.25), 0, max(1, min($limit, 10)));
    }

    private function terms(string $text): array
    {
        $normalized = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text);
        preg_match_all('/[a-z0-9]{2,}/', $normalized, $matches);
        return array_values(array_unique($matches[0]));
    }
}
