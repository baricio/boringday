<?php

namespace App\Actions;

use App\Contracts\ExperienceProvider;
use App\Data\Experience;
use App\Models\ExperienceSnapshot;
use App\Models\StoredExperience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\DB;

class LoadProviderExperiences
{
    public function __construct(
        #[Config('experiences.ttl_minutes')] private int $ttlMinutes,
        #[Config('experiences.retention_days')] private int $retentionDays,
        #[Config('experiences.timezone')] private string $timezone,
    ) {}

    /**
     * List today's experiences from one provider, calling it only when the stored ones are missing or expired.
     *
     * If the provider is unavailable, today's stored experiences are returned even when expired.
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException
     * @throws ProviderUnavailableException
     */
    public function handle(ExperienceProvider $provider, string $city): array
    {
        $today = CarbonImmutable::today($this->timezone);
        $snapshot = $this->findSnapshot($provider->name(), $city, $today);

        if ($snapshot?->isFresh($this->ttlMinutes)) {
            return $this->experiencesFrom($snapshot);
        }

        try {
            $experiences = $provider->todayExperiences($city);
        } catch (ProviderUnavailableException $exception) {
            if ($snapshot === null) {
                throw $exception;
            }

            report($exception);

            return $this->experiencesFrom($snapshot);
        }

        $refreshedSnapshot = $this->store($provider->name(), $city, $today, $experiences);
        $this->deleteExpiredSnapshots($today);

        return $this->experiencesFrom($refreshedSnapshot);
    }

    private function findSnapshot(string $provider, string $city, CarbonImmutable $date): ?ExperienceSnapshot
    {
        return ExperienceSnapshot::query()
            ->where('provider', $provider)
            ->where('city', $city)
            ->where('date', $date->toDateString())
            ->first();
    }

    /**
     * Replace the experiences of the day, so the ones the provider no longer lists are removed.
     *
     * @param  list<Experience>  $experiences
     */
    private function store(string $provider, string $city, CarbonImmutable $date, array $experiences): ExperienceSnapshot
    {
        return DB::transaction(function () use ($provider, $city, $date, $experiences): ExperienceSnapshot {
            // Must be the first statement: starting with a write takes SQLite's write lock right away,
            // while upgrading from a read fails if another request wrote in the meantime. PHP 8.3
            // needs this because Laravel ignores the "transaction_mode" option before PHP 8.4.
            ExperienceSnapshot::query()->upsert(
                [
                    'provider' => $provider,
                    'city' => $city,
                    'date' => $date->toDateString(),
                    'synced_at' => CarbonImmutable::now('UTC'),
                ],
                uniqueBy: ['provider', 'city', 'date'],
                update: ['synced_at'],
            );

            $snapshot = ExperienceSnapshot::query()
                ->where('provider', $provider)
                ->where('city', $city)
                ->where('date', $date->toDateString())
                ->firstOrFail();

            $snapshot->experiences()->delete();
            $snapshot->experiences()->saveMany(array_map(StoredExperience::fromExperience(...), $experiences));

            return $snapshot;
        });
    }

    private function deleteExpiredSnapshots(CarbonImmutable $today): void
    {
        ExperienceSnapshot::query()
            ->where('date', '<', $today->subDays($this->retentionDays)->toDateString())
            ->delete();
    }

    /**
     * @return list<Experience>
     */
    private function experiencesFrom(ExperienceSnapshot $snapshot): array
    {
        return array_values($snapshot->experiences
            ->map(fn (StoredExperience $stored): Experience => $stored->toExperience($snapshot->provider, $this->timezone))
            ->all());
    }
}
