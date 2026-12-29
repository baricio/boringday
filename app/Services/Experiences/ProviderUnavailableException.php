<?php

namespace App\Services\Experiences;

use RuntimeException;
use Throwable;

class ProviderUnavailableException extends RuntimeException
{
    private function __construct(
        string $message,
        private readonly string $provider,
        private readonly string $city,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function requestFailed(string $provider, string $city, Throwable $previous): self
    {
        return new self("The request to [{$provider}] failed.", $provider, $city, $previous);
    }

    public static function unexpectedPayload(string $provider, string $city, string $reason, ?Throwable $previous = null): self
    {
        return new self("The provider [{$provider}] returned an unexpected payload: {$reason}", $provider, $city, $previous);
    }

    /**
     * @return array{provider: string, city: string}
     */
    public function context(): array
    {
        return ['provider' => $this->provider, 'city' => $this->city];
    }
}
