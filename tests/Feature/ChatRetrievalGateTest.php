<?php

use App\Models\ChatKnowledgeDocument;
use App\Services\Chat\ChatGateCalibration;
use App\Services\Chat\ChatKnowledgeRetriever;
use App\Services\Chat\ChatKnowledgeSyncService;
use App\Services\Chat\ChatVectorSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function gateTestDocumentDirectory(): string
{
    $directory = storage_path('framework/testing/chat-gate-'.bin2hex(random_bytes(4)));
    mkdir($directory, 0777, true);
    file_put_contents($directory.'/published.json', json_encode([
        'source_id' => 'storage-policy-vi', 'title' => 'Hướng dẫn bảo quản', 'locale' => 'vi', 'topic' => 'storage',
        'version' => 1, 'status' => 'published', 'updated_at' => '2026-09-24', 'owner' => 'Farta Market',
        'aliases' => ['chính sách giữ thực phẩm'],
        'sample_questions' => ['Bảo quản đồ ăn như thế nào?'],
        'sections' => [['heading' => 'Bảo quản lạnh', 'content' => 'Giữ sản phẩm trong ngăn mát sau khi mở bao bì.']],
    ], JSON_UNESCAPED_UNICODE));

    return $directory;
}

function configureGateQdrant(): void
{
    config()->set('services.ai_chat.vector_search_enabled', true);
    config()->set('services.ai_chat.qdrant_inference_enabled', true);
    config()->set('services.ai_chat.qdrant_inference_model', 'intfloat/multilingual-e5-small');
    config()->set('services.ai_chat.qdrant_url', 'https://qdrant.test');
    config()->set('services.ai_chat.qdrant_key', 'test-qdrant-key');
    config()->set('services.ai_chat.qdrant_collection', 'farta_chat_knowledge');
}

it('keeps the cosine score from Qdrant while search() still returns plain ids', function () {
    configureGateQdrant();
    Http::fake(['*' => Http::response(['result' => ['points' => [
        ['score' => 0.91, 'payload' => ['chunk_id' => 7]],
        ['score' => 0.84, 'payload' => ['chunk_id' => '9']],
        ['score' => 0.80, 'payload' => ['chunk_id' => 7]],
        ['score' => 0.70, 'payload' => []],
    ]]])]);

    expect(app(ChatVectorSearch::class)->searchScored('q'))->toBe([['id' => 7, 'score' => 0.91], ['id' => 9, 'score' => 0.84]])
        ->and(app(ChatVectorSearch::class)->search('q'))->toBe([7, 9]);
});

it('probes a question against every published chunk and reports dense and keyword signals', function () {
    configureGateQdrant();
    $chunkId = null;
    Http::fake(function ($request) use (&$chunkId) {
        if (str_ends_with($request->url(), '/points/query')) {
            return Http::response(['result' => ['points' => [['score' => 0.8765, 'payload' => ['chunk_id' => $chunkId]]]]]);
        }

        return Http::response(['status' => 'ok']);
    });
    app(ChatKnowledgeSyncService::class)->sync(gateTestDocumentDirectory());
    $chunkId = ChatKnowledgeDocument::where('source_id', 'storage-policy-vi')->firstOrFail()->chunks()->firstOrFail()->id;

    $probe = app(ChatKnowledgeRetriever::class)->probe('giữ sản phẩm lạnh');

    expect($probe['dense_available'])->toBeTrue()
        ->and($probe['dense_top'])->toBe(0.8765)
        ->and($probe['sparse_top'])->toBeGreaterThan(0)
        ->and($probe['hits'][0]['source_id'])->toBe('storage-policy-vi')
        // The storage topic's evidence domain does not list this document, so it is not answerable evidence.
        ->and($probe['hits'][0]['reachable'])->toBeFalse();
});

it('probes with keyword signals only when the vector index is off', function () {
    config()->set('services.ai_chat.vector_search_enabled', false);
    app(ChatKnowledgeSyncService::class)->sync(gateTestDocumentDirectory());
    Http::preventStrayRequests();

    $probe = app(ChatKnowledgeRetriever::class)->probe('giữ sản phẩm lạnh');

    expect($probe['dense_available'])->toBeFalse()
        ->and($probe['dense_top'])->toBeNull()
        ->and($probe['sparse_top'])->toBeGreaterThan(0);
});

it('chooses gate thresholds that accept every in-scope row and no out-of-scope or other row', function () {
    $rows = [
        ['label' => 'in', 'dense_top' => 0.90, 'sparse_top' => 12],
        ['label' => 'in', 'dense_top' => 0.87, 'sparse_top' => 6],
        ['label' => 'in', 'dense_top' => 0.86, 'sparse_top' => 9],
        ['label' => 'out', 'dense_top' => 0.84, 'sparse_top' => 4],
        ['label' => 'out', 'dense_top' => 0.80, 'sparse_top' => 0],
        ['label' => 'other', 'dense_top' => 0.865, 'sparse_top' => 1],
    ];

    $best = ChatGateCalibration::best($rows);

    expect($best['metrics'])->toBe(['in' => 3, 'in_accepted' => 3, 'false_accepts' => 0, 'out_accepted' => 0, 'other_claimed' => 0])
        ->and($best['sparse'])->toBeGreaterThanOrEqual(2)
        ->and($best['dense'])->toBeGreaterThanOrEqual(0.80)
        ->and($best['dense'])->toBeLessThanOrEqual(0.86)
        ->and(ChatGateCalibration::evaluate($rows, 0.85, 0)['false_accepts'])->toBe(1)
        ->and(ChatGateCalibration::best([['label' => 'in', 'dense_top' => null, 'sparse_top' => 9]]))->toBeNull();
});

it('runs the calibrate command over the real dataset and warns when there are no dense scores', function () {
    config()->set('services.ai_chat.vector_search_enabled', false);
    app(ChatKnowledgeSyncService::class)->sync(resource_path('chat/knowledge'));
    Http::preventStrayRequests();

    $this->artisan('chat:knowledge:calibrate')
        ->expectsOutputToContain('No dense scores')
        ->assertSuccessful();
});
