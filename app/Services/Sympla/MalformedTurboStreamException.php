<?php

namespace App\Services\Sympla;

use UnexpectedValueException;

class MalformedTurboStreamException extends UnexpectedValueException
{
    public static function invalidKeyReference(int|string $reference): self
    {
        return new self("Invalid object key reference [{$reference}].");
    }

    public static function circularReference(int $index): self
    {
        return new self("Circular reference at index [{$index}].");
    }

    public static function tooDeep(int $maxDepth): self
    {
        return new self("Payload is nested deeper than {$maxDepth} levels.");
    }
}
