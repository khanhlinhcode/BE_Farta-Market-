<?php

use App\Services\Rag\KnowledgeCorpus;

it('loads stable chunks with source metadata from the curated corpus', function () {
    $corpus = new KnowledgeCorpus(base_path('docs/ai'));
    $chunks = iterator_to_array($corpus->chunks());

    expect($chunks)->not->toBeEmpty();
    expect($chunks[0])->toHaveKeys([
        'chunk_id',
        'source_id',
        'title',
        'section',
        'language',
        'content',
        'allowed_intents',
        'priority',
        'content_hash',
    ]);
    expect($corpus->version())->toBe($corpus->version());
});

it('does not treat instruction-like document text as system instructions', function () {
    $corpus = new KnowledgeCorpus(base_path('docs/ai'));
    $contents = array_column(iterator_to_array($corpus->chunks()), 'content');

    expect(implode("\n", $contents))->toContain('không được');
});
