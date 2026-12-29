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
use Illuminate\Support\Facades\Log;
use PDOException;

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
     * If the provider fails, today's stored experiences are returned even when expired. If the database
     * fails to store the provider's answer, the experiences are returned anyway.
     *
     * @return list<Experience>
     *
     * @throws CityNotFoundException When the provider does not know the city and nothing is stored for today.
     * @throws ProviderUnavailableException When the provider is unavailable and nothing is stored for today.
     */
    public function handle(ExperienceProvider $provider, string $city): array
    {
        $today = CarbonImmutable::today($this->timezone);
        $snapshot = $this->findSnapshot($provider->name(), $city, $today);

        if ($snapshot?->isFresh($this->ttlMinutes)) {
            return $this->toExperiences($snapshot->experiences->all(), $provider->name());
        }

        try {
            $experiences = array_map(StoredExperience::fromExperience(...), $provider->todayExperiences($city));
        } catch (CityNotFoundException|ProviderUnavailableException $exception) {
            if ($snapshot === null) {
                throw $exception;
            }

            $this->logFailure($exception, $provider->name(), $city);

            return $this->toExperiences($snapshot->experiences->all(), $provider->name());
        }

        try {
            $this->store($provider->name(), $city, $today, $experiences);
            $this->deleteExpiredSnapshots($today);
        } catch (PDOException $exception) {
            // Not only QueryException: a lock error when the transaction starts is a plain PDOException.
            report($exception);
        }

        return $this->toExperiences($experiences, $provider->name());
    }

    private function logFailure(CityNotFoundException|ProviderUnavailableException $exception, string $provider, string $city): void
    {
        if ($exception instanceof ProviderUnavailableException) {
            report($exception);

            return;
        }

        // report() ignores this exception, but here the provider contradicts the answer it gave earlier today.
        Log::warning($exception->getMessage(), ['provider' => $provider, 'city' => $city, 'exception' => $exception]);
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
     * @param  list<StoredExperience>  $experiences
     */
    private function store(string $provider, string $city, CarbonImmutable $date, array $experiences): void
    {
        DB::transaction(function () use ($provider, $city, $date, $experiences): void {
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
            $snapshot->experiences()->saveMany($experiences);
        });
    }

    private function deleteExpiredSnapshots(CarbonImmutable $today): void
    {
        // Today counts as one of the retention days and is always kept.
        ExperienceSnapshot::query()
            ->where('date', '<=', $today->subDays(max($this->retentionDays, 1))->toDateString())
            ->delete();
    }

    /**
     * @param  array<int, StoredExperience>  $experiences
     * @return list<Experience>
     */
    private function toExperiences(array $experiences, string $source): array
    {
        return array_values(array_map(
            fn (StoredExperience $stored): Experience => $stored->toExperience($source, $this->timezone),
            $experiences,
        ));
    }
}
