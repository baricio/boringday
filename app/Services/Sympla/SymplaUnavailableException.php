<?php

namespace App\Services\Sympla;

use RuntimeException;
use Throwable;

class SymplaUnavailableException extends RuntimeException
{
    private function __construct(string $message, private readonly string $city, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function requestFailed(string $city, Throwable $previous): self
    {
        return new self('The Sympla request failed.', $city, $previous);
    }

    public static function unexpectedPayload(string $city, string $reason, ?Throwable $previous = null): self
    {
        return new self("Sympla returned an unexpected payload: {$reason}", $city, $previous);
    }

    /**
     * @return array{city: string}
     */
    public function context(): array
    {
        return ['city' => $this->city];
    }
}
