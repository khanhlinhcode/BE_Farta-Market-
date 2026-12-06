<?php

use Tests\Support\ChatFixtureAudit;

it('freezes the post-Phase 15 engineering candidate revision', function () {
    $parent = 'eb4d5d239789eeb087185e93612516090ad2c7760c7b18febf5a995d1327ce41';
    $candidate = 'f3e8817d0e2e343f08b61d334a62800d11205b7a449ef823c9fbb662ec2f0a2f';

    expect(ChatFixtureAudit::runtimeHash())
        ->toBe($candidate)
        ->not->toBe($parent);
})->group('phase15-candidate-freeze');
