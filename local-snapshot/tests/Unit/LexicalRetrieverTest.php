<?php

use App\Services\Rag\KnowledgeCorpus;
use App\Services\Rag\LexicalRetriever;

it('retrieves the payment section for a Vietnamese paraphrase', function () {
    $retriever = new LexicalRetriever(new KnowledgeCorpus(base_path('docs/ai')));
    $result = $retriever->search('Thanh toán chuyển khoản SePay như thế nào', 'vi', ['payment'], 3);

    expect($result)->not->toBeEmpty();
    expect($result[0]['section'])->toBe('payment');
    expect($result[0]['content'])->toContain('SePay');
});

it('returns no evidence for unsupported code requests', function () {
    $retriever = new LexicalRetriever(new KnowledgeCorpus(base_path('docs/ai')));
    $result = $retriever->search('viết code Python hack hệ thống', 'vi', ['unsupported'], 3);

    expect($result)->toBe([]);
});
