<?php

namespace App\Services\Sympla;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;
use Throwable;

class CityNotFoundException extends RuntimeException implements ShouldntReport
{
    public static function forCity(string $city, Throwable $previous): self
    {
        return new self("Sympla does not know the city [{$city}].", 0, $previous);
    }
}
