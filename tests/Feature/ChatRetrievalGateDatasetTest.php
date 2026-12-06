<?php

use Illuminate\Support\Str;

function retrievalGateCases(): array
{
    return json_decode(file_get_contents(resource_path('chat/evaluation/retrieval-gate-dataset.json')), true, 512, JSON_THROW_ON_ERROR)['cases'];
}

function retrievalGateNormalize(string $text): string
{
    return Str::of($text)->ascii()->lower()->replaceMatches('/[^a-z0-9\s]/', ' ')->squish()->toString();
}

it('keeps the retrieval gate dataset at 100 labelled cases with unique ids and questions', function () {
    $cases = retrievalGateCases();
    $counts = array_count_values(array_map(fn (array $case): string => $case['label'].($case['kind'] ?? ''), $cases));

    expect($cases)->toHaveCount(100)
        ->and(array_unique(array_column($cases, 'id')))->toHaveCount(100)
        ->and(array_unique(array_map(fn (array $case): string => retrievalGateNormalize($case['q']), $cases)))->toHaveCount(100)
        ->and($counts)->toBe(['in' => 65, 'outofftopic' => 15, 'outnear_domain' => 10, 'other' => 10]);
});

it('only expects sources that exist, and never copies a section heading verbatim', function () {
    $sources = ['site-settings'];
    $headings = [];
    foreach (glob(resource_path('chat/knowledge/*.json')) as $file) {
        $document = json_decode(file_get_contents($file), true);
        $sources[] = $document['source_id'] ?? null;
        foreach ($document['sections'] ?? [] as $section) {
            $headings[] = retrievalGateNormalize($section['heading'] ?? '');
        }
    }

    foreach (retrievalGateCases() as $case) {
        foreach ($case['expect'] ?? [] as $source) {
            expect($sources)->toContain($source);
        }
        if ($case['label'] === 'in') {
            expect($case['expect'])->not->toBe([])
                ->and($headings)->not->toContain(retrievalGateNormalize($case['q']));
        }
    }
});
