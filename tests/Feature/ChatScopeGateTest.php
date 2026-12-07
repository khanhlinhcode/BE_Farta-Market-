<?php

use App\Models\ChatKnowledgeChunk;
use App\Services\Chat\ChatKnowledgeSyncService;
use App\Services\Chat\ChatScopeGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/** Syncs the real knowledge base and makes the vector index answer every query with one fixed score. */
function scopeGateWithDenseScore(?float $score): void
{
    config()->set('services.ai_chat.vector_search_enabled', false);
    app(ChatKnowledgeSyncService::class)->sync(resource_path('chat/knowledge'));
    if ($score === null) {
        return;
    }
    config()->set('services.ai_chat.vector_search_enabled', true);
    config()->set('services.ai_chat.qdrant_inference_enabled', true);
    config()->set('services.ai_chat.qdrant_inference_model', 'intfloat/multilingual-e5-small');
    config()->set('services.ai_chat.qdrant_url', 'https://qdrant.test');
    config()->set('services.ai_chat.qdrant_key', 'test-qdrant-key');
    config()->set('services.ai_chat.qdrant_collection', 'farta_chat_knowledge');
    $chunkId = ChatKnowledgeChunk::query()->value('id');
    Http::fake(fn () => Http::response(['result' => ['points' => [['score' => $score, 'payload' => ['chunk_id' => $chunkId]]]]]));
}

it('lets a strong semantic match through whatever the wording', function () {
    scopeGateWithDenseScore(0.90);

    expect(app(ChatScopeGate::class)->verdict('Ngày mai có mưa không'))->toBe(ChatScopeGate::IN);
});

it('refuses a weak semantic match whose words the shop never uses', function () {
    scopeGateWithDenseScore(0.80);

    expect(app(ChatScopeGate::class)->verdict('Ngày mai có mưa không'))->toBe(ChatScopeGate::OUT)
        ->and(app(ChatScopeGate::class)->verdict('Cách cài lại Windows'))->toBe(ChatScopeGate::OUT);
});

it('reports no approved information when the shop words are there but nothing covers the question', function () {
    scopeGateWithDenseScore(0.84);

    expect(app(ChatScopeGate::class)->verdict('Chính sách hoàn tiền thịt bò có không'))->toBe(ChatScopeGate::NEAR);
});

it('fails open without the vector index', function () {
    scopeGateWithDenseScore(null);

    expect(app(ChatScopeGate::class)->verdict('Ngày mai có mưa không'))->toBe(ChatScopeGate::IN);
});

it('answers an off-topic chat message with the out-of-scope reply instead of a nearest FAQ', function () {
    scopeGateWithDenseScore(0.80);

    $this->postJson('/api/chat', ['message' => 'Cách cài lại Windows'], ['Accept-Language' => 'vi'])
        ->assertOk()
        ->assertJsonPath('source', 'scope-gate')
        ->assertJsonPath('code', 'OUT_OF_SCOPE');
});

it('never calls a question unrelated when the semantic score is close to the accepted range', function () {
    scopeGateWithDenseScore(0.855);

    expect(app(ChatScopeGate::class)->verdict('Nhìn sao biết thịt đã bị ôi'))->not->toBe(ChatScopeGate::OUT);
});

it('tells a shopper the shop lacks a product instead of calling the question out of scope', function () {
    scopeGateWithDenseScore(0.80);

    $this->postJson('/api/chat', ['message' => 'Cam giá bao nhiêu'], ['Accept-Language' => 'vi'])
        ->assertOk()
        ->assertJsonPath('source', 'catalog')
        ->assertJsonPath('code', 'PRODUCT_NOT_FOUND');
});
