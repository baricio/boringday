<?php

use App\Services\Sympla\MalformedTurboStreamException;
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

it('rejects object keys that are not index references', function () {
    (new TurboStreamDecoder)->decode([['not-a-key-reference' => 1], 'value']);
})->throws(MalformedTurboStreamException::class, 'Invalid object key reference [not-a-key-reference].');

it('rejects circular references', function () {
    (new TurboStreamDecoder)->decode([['_1' => 0], 'self']);
})->throws(MalformedTurboStreamException::class, 'Circular reference at index [0].');

it('rejects payloads nested deeper than 64 levels', function () {
    $payload = array_map(fn (int $index): array => [$index + 1], range(0, 70));

    (new TurboStreamDecoder)->decode($payload);
})->throws(MalformedTurboStreamException::class, 'Payload is nested deeper than 64 levels.');
