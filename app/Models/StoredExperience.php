<?php

namespace App\Models;

use App\Data\Experience;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An experience in the format shared by every provider. Dates are stored in UTC.
 *
 * @property int $id
 * @property int $experience_snapshot_id
 * @property ?string $title
 * @property ?string $url
 * @property ?string $location
 * @property ?CarbonImmutable $starts_at
 * @property ?CarbonImmutable $ends_at
 * @property ?string $image
 * @property ?int $price_from
 */
class StoredExperience extends Model
{
    public $timestamps = false;

    protected $table = 'experiences';

    public static function fromExperience(Experience $experience): self
    {
        $stored = new self;

        $stored->title = $experience->title;
        $stored->url = $experience->url;
        $stored->location = $experience->location;
        // Eloquent drops the offset without converting the date, so it must already be in UTC.
        $stored->starts_at = $experience->startsAt?->utc();
        $stored->ends_at = $experience->endsAt?->utc();
        $stored->image = $experience->image;
        $stored->price_from = $experience->priceFrom;

        return $stored;
    }

    public function toExperience(string $source, string $timezone): Experience
    {
        return new Experience(
            source: $source,
            title: $this->title,
            url: $this->url,
            location: $this->location,
            startsAt: $this->starts_at?->setTimezone($timezone),
            endsAt: $this->ends_at?->setTimezone($timezone),
            image: $this->image,
            priceFrom: $this->price_from,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'price_from' => 'integer',
        ];
    }
}
