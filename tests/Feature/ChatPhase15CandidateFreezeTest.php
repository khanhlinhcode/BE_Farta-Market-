<?php

use Tests\Support\ChatFixtureAudit;

it('freezes the post-Phase 15 engineering candidate revision', function () {
    $parent = 'eb4d5d239789eeb087185e93612516090ad2c7760c7b18febf5a995d1327ce41';
    $candidate = '19eedc5aeff396b856cc960df83ddd75848fd53fa519c62f1484ff67d6d83e32';

    expect(ChatFixtureAudit::runtimeHash())
        ->toBe($candidate)
        ->not->toBe($parent);
})->group('phase15-candidate-freeze');
