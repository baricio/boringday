<?php

namespace App\Services\Sympla;

/**
 * Rebuilds values from Sympla's turbo-stream payload, where every value is stored
 * once in a flat array, objects use "_{keyIndex}" => valueIndex pairs, lists hold
 * value indexes and negative indexes are sentinels (null, undefined, NaN...).
 */
class TurboStreamDecoder
{
    private const int MAX_DEPTH = 64;

    private const string KEY_REFERENCE_PATTERN = '/^_(\d+)$/';

    /**
     * @param  array<int, mixed>  $payload
     *
     * @throws MalformedTurboStreamException
     */
    public function decode(array $payload): mixed
    {
        $resolved = [];

        return $this->resolve($payload, 0, $resolved, []);
    }

    /**
     * @param  array<int, mixed>  $payload
     * @param  array<int, mixed>  $resolved  Values already rebuilt, so shared references are decoded once.
     * @param  array<int, true>  $ancestors  Indexes being rebuilt on the current branch, used to detect cycles.
     */
    private function resolve(array $payload, int $index, array &$resolved, array $ancestors): mixed
    {
        if ($index < 0 || ! array_key_exists($index, $payload)) {
            return null;
        }

        if (array_key_exists($index, $resolved)) {
            return $resolved[$index];
        }

        if (isset($ancestors[$index])) {
            throw MalformedTurboStreamException::circularReference($index);
        }

        if (count($ancestors) >= self::MAX_DEPTH) {
            throw MalformedTurboStreamException::tooDeep(self::MAX_DEPTH);
        }

        $value = $payload[$index];

        if (is_array($value)) {
            $ancestors[$index] = true;

            $value = array_is_list($value)
                ? $this->resolveList($payload, $value, $resolved, $ancestors)
                : $this->resolveObject($payload, $value, $resolved, $ancestors);
        }

        return $resolved[$index] = $value;
    }

    /**
     * @param  array<int, mixed>  $payload
     * @param  list<mixed>  $list
     * @param  array<int, mixed>  $resolved
     * @param  array<int, true>  $ancestors
     * @return list<mixed>
     */
    private function resolveList(array $payload, array $list, array &$resolved, array $ancestors): array
    {
        $items = [];

        foreach ($list as $item) {
            $items[] = is_int($item) ? $this->resolve($payload, $item, $resolved, $ancestors) : $item;
        }

        return $items;
    }

    /**
     * @param  array<int, mixed>  $payload
     * @param  array<array-key, mixed>  $object
     * @param  array<int, mixed>  $resolved
     * @param  array<int, true>  $ancestors
     * @return array<array-key, mixed>
     */
    private function resolveObject(array $payload, array $object, array &$resolved, array $ancestors): array
    {
        $properties = [];

        foreach ($object as $keyReference => $valueIndex) {
            $key = $this->resolveKey($payload, $keyReference);
            $properties[$key] = is_int($valueIndex) ? $this->resolve($payload, $valueIndex, $resolved, $ancestors) : $valueIndex;
        }

        return $properties;
    }

    /**
     * @param  array<int, mixed>  $payload
     */
    private function resolveKey(array $payload, int|string $keyReference): int|string
    {
        if (! is_string($keyReference) || preg_match(self::KEY_REFERENCE_PATTERN, $keyReference, $matches) !== 1) {
            throw MalformedTurboStreamException::invalidKeyReference($keyReference);
        }

        $key = $payload[(int) $matches[1]] ?? null;

        if (! is_string($key) && ! is_int($key)) {
            throw MalformedTurboStreamException::invalidKeyReference($keyReference);
        }

        return $key;
    }
}
