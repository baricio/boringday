<?php

namespace App\Services\Experiences;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;
use Throwable;

class CityNotFoundException extends RuntimeException implements ShouldntReport
{
    public static function forCity(string $provider, string $city, ?Throwable $previous = null): self
    {
        return new self("The provider [{$provider}] does not know the city [{$city}].", 0, $previous);
    }
}
