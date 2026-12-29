<?php

namespace App\Data;

use Carbon\CarbonImmutable;

readonly class Experience
{
    public function __construct(
        public string $source,
        public ?string $title,
        public ?string $url,
        public ?string $location,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public ?string $image,
        public ?int $priceFrom,
    ) {}
}
