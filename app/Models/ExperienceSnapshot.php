<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The result of asking one provider for the experiences of a city on a given day.
 *
 * @property int $id
 * @property string $provider
 * @property string $city
 * @property string $date
 * @property CarbonImmutable $synced_at
 */
class ExperienceSnapshot extends Model
{
    public $timestamps = false;

    /**
     * Get the experiences in the order the provider returned them.
     *
     * @return HasMany<StoredExperience, $this>
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(StoredExperience::class)->orderBy('id');
    }

    public function isFresh(int $ttlMinutes): bool
    {
        return $this->synced_at->addMinutes($ttlMinutes)->isFuture();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'synced_at' => 'immutable_datetime',
        ];
    }
}
