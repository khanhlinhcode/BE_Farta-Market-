<?php

use Tests\Support\ChatFixtureAudit;

it('freezes the post-Phase 15 engineering candidate revision', function () {
    $parent = 'eb4d5d239789eeb087185e93612516090ad2c7760c7b18febf5a995d1327ce41';
    $candidate = '4f29f05a5b6118beda7d7de12cf45fd3491729c08bbc663193cea6326b8b2b87';

    expect(ChatFixtureAudit::runtimeHash())
        ->toBe($candidate)
        ->not->toBe($parent);
})->group('phase15-candidate-freeze');
