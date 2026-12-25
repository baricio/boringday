<?php

namespace App\Services\Sympla;

/**
 * Rebuilds values from Sympla's turbo-stream payload, where every value is stored
 * once in a flat array, objects use "_{keyIndex}" => valueIndex pairs, lists hold
 * value indexes and negative indexes are sentinels (null, undefined, NaN...).
 */
class TurboStreamDecoder
{
    /**
     * @param  array<int, mixed>  $payload
     */
    public function decode(array $payload): mixed
    {
        return $this->hydrate($payload, 0);
    }

    /**
     * @param  array<int, mixed>  $payload
     */
    private function hydrate(array $payload, int $index): mixed
    {
        if ($index < 0 || ! array_key_exists($index, $payload)) {
            return null;
        }

        $value = $payload[$index];

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => is_int($item) ? $this->hydrate($payload, $item) : $item, $value);
        }

        $object = [];

        foreach ($value as $keyReference => $valueIndex) {
            $key = $payload[(int) ltrim((string) $keyReference, '_')] ?? $keyReference;
            $object[$key] = is_int($valueIndex) ? $this->hydrate($payload, $valueIndex) : $valueIndex;
        }

        return $object;
    }
}
