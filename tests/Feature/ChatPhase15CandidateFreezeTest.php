<?php

use Tests\Support\ChatFixtureAudit;

it('freezes the post-Phase 15 engineering candidate revision', function () {
    $parent = 'eb4d5d239789eeb087185e93612516090ad2c7760c7b18febf5a995d1327ce41';
    $candidate = '1cb9118c60860c8f2485223464fa3fd6c489e2a610eb3dd6481aef69028aab48';

    expect(ChatFixtureAudit::runtimeHash())
        ->toBe($candidate)
        ->not->toBe($parent);
})->group('phase15-candidate-freeze');
