<?php

namespace App\Services\Rag;

interface EmbeddingProvider
{
    /** @return array<int, array<int, float>> */
    public function embed(array $texts): array;
}
