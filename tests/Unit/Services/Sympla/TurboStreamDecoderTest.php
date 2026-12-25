<?php

use App\Services\Sympla\TurboStreamDecoder;

it('resolves nested objects and lists through their value indexes', function () {
    $payload = [
        ['_1' => 2],
        'tags',
        [3, 4, 'inline'],
        'music',
        ['_5' => 6],
        'name',
        'jazz',
    ];

    expect((new TurboStreamDecoder)->decode($payload))
        ->toBe(['tags' => ['music', ['name' => 'jazz'], 'inline']]);
});

it('returns null for sentinel and missing indexes', function () {
    $payload = [
        ['_1' => -5, '_2' => 99],
        'undefined',
        'missing',
    ];

    expect((new TurboStreamDecoder)->decode($payload))
        ->toBe(['undefined' => null, 'missing' => null]);
});

it('returns null for an empty payload', function () {
    expect((new TurboStreamDecoder)->decode([]))->toBeNull();
});
