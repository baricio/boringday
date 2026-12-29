<?php

use App\Actions\LoadProviderExperiences;
use App\Data\Experience;
use App\Models\ExperienceSnapshot;
use App\Models\StoredExperience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Tests\Fakes\FakeExperienceProvider;

function experience(string $title, ?CarbonImmutable $startsAt = null): Experience
{
    return new Experience('fake', $title, null, null, $startsAt, null, null, null);
}

/**
 * @return list<?string>
 */
function loadTitles(FakeExperienceProvider $provider, string $city = 'sao-paulo-sp'): array
{
    return array_column(app(LoadProviderExperiences::class)->handle($provider, $city), 'title');
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00', 'America/Sao_Paulo'));
});

it('stores dates in utc and returns them in the configured timezone', function () {
    $startsAt = CarbonImmutable::parse('2026-12-20T22:30:00+01:00');
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night', $startsAt)]);

    $fromProvider = app(LoadProviderExperiences::class)->handle($provider, 'sao-paulo-sp');
    $fromDatabase = app(LoadProviderExperiences::class)->handle($provider, 'sao-paulo-sp');

    $this->assertDatabaseHas('experiences', ['title' => 'Jazz night', 'starts_at' => '2026-12-20 21:30:00']);
    $this->assertDatabaseHas('experience_snapshots', [
        'provider' => 'fake',
        'city' => 'sao-paulo-sp',
        'date' => '2026-12-20',
        'synced_at' => '2026-12-20 15:00:00',
    ]);
    expect($fromProvider[0]->startsAt?->toIso8601String())->toBe('2026-12-20T18:30:00-03:00')
        ->and($fromDatabase)->toEqual($fromProvider)
        ->and($provider->calls)->toBe(1);
});

it('serves the stored experiences for 30 minutes and then replaces them', function () {
    $provider = new FakeExperienceProvider(experiences: [experience('Kept'), experience('Cancelled')]);
    loadTitles($provider);
    $provider->experiences = [experience('Kept'), experience('New')];

    $this->travel(29)->minutes();
    expect(loadTitles($provider))->toBe(['Kept', 'Cancelled'])
        ->and($provider->calls)->toBe(1);

    $this->travel(2)->minutes();
    expect(loadTitles($provider))->toBe(['Kept', 'New'])
        ->and($provider->calls)->toBe(2)
        ->and(ExperienceSnapshot::count())->toBe(1)
        ->and(StoredExperience::count())->toBe(2);
});

it('remembers that there are no experiences today', function () {
    $provider = new FakeExperienceProvider;

    expect(loadTitles($provider))->toBe([])
        ->and(loadTitles($provider))->toBe([])
        ->and($provider->calls)->toBe(1);
});

it('serves the expired experiences of today when the provider is unavailable', function () {
    Exceptions::fake();
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);
    loadTitles($provider);
    $provider->unavailable = true;

    $this->travel(31)->minutes();

    expect(loadTitles($provider))->toBe(['Jazz night'])
        ->and($provider->calls)->toBe(2);
    $this->assertDatabaseHas('experience_snapshots', ['synced_at' => '2026-12-20 15:00:00']);
    Exceptions::assertReported(ProviderUnavailableException::class);
});

it('does not serve the experiences of yesterday when the provider is unavailable', function () {
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);
    loadTitles($provider);
    $provider->unavailable = true;

    $this->travel(1)->days();

    loadTitles($provider);
})->throws(ProviderUnavailableException::class);

it('stores nothing when the provider does not know the city', function () {
    expect(fn () => loadTitles(new FakeExperienceProvider(knowsCity: false)))
        ->toThrow(CityNotFoundException::class);

    $this->assertDatabaseEmpty('experience_snapshots');
});

it('deletes experiences older than 3 days when storing new ones', function () {
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);

    foreach (range(1, 5) as $ignored) {
        loadTitles($provider);
        $this->travel(1)->days();
    }

    expect(ExperienceSnapshot::query()->orderBy('date')->pluck('date')->all())
        ->toBe(['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'])
        ->and(StoredExperience::count())->toBe(4);
});

it('stores each provider and city separately', function () {
    $first = new FakeExperienceProvider('first', [experience('From first')]);
    $second = new FakeExperienceProvider('second', [experience('From second')]);

    loadTitles($first);
    loadTitles($first, 'rio-de-janeiro-rj');
    loadTitles($second);

    expect(ExperienceSnapshot::count())->toBe(3)
        ->and(loadTitles($first))->toBe(['From first'])
        ->and(loadTitles($second))->toBe(['From second'])
        ->and($first->calls)->toBe(2);
});
