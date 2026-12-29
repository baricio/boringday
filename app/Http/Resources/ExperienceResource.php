<?php

namespace App\Http\Resources;

use App\Data\Experience;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Experience
 */
class ExperienceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{source: string, title: ?string, url: ?string, location: ?string, startsAt: ?string, endsAt: ?string, image: ?string, price: array{from: ?int}}
     */
    public function toArray(Request $request): array
    {
        return [
            'source' => $this->source,
            'title' => $this->title,
            'url' => $this->url,
            'location' => $this->location,
            'startsAt' => $this->startsAt?->toIso8601String(),
            'endsAt' => $this->endsAt?->toIso8601String(),
            'image' => $this->image,
            'price' => [
                'from' => $this->priceFrom,
            ],
        ];
    }
}
