<?php

use App\Actions\LoadProviderExperiences;
use App\Data\Experience;
use App\Models\ExperienceSnapshot;
use App\Models\StoredExperience;
use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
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

it('serves the expired experiences of today and logs when the provider no longer knows the city', function () {
    $log = Log::spy();
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);
    loadTitles($provider);
    $provider->knowsCity = false;

    $this->travel(31)->minutes();

    expect(loadTitles($provider))->toBe(['Jazz night'])
        ->and($provider->calls)->toBe(2);
    $this->assertDatabaseHas('experience_snapshots', ['synced_at' => '2026-12-20 15:00:00']);
    $log->shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'The provider [fake] does not know the city [sao-paulo-sp].'
            && $context['provider'] === 'fake'
            && $context['city'] === 'sao-paulo-sp',
    );
});

it('does not serve the experiences of yesterday when the provider no longer knows the city', function () {
    $log = Log::spy();
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);
    loadTitles($provider);
    $provider->knowsCity = false;

    $this->travel(1)->days();

    expect(fn () => loadTitles($provider))->toThrow(CityNotFoundException::class);
    $log->shouldNotHaveReceived('warning');
});

it('returns the fetched experiences and reports when the database cannot store them', function (Closure $breakDatabase, string $reported) {
    Exceptions::fake();
    $breakDatabase();
    $startsAt = CarbonImmutable::parse('2026-12-20T22:30:00+01:00');
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night', $startsAt)]);

    $experiences = app(LoadProviderExperiences::class)->handle($provider, 'sao-paulo-sp');

    expect($experiences)->toHaveCount(1)
        ->and($experiences[0]->source)->toBe('fake')
        ->and($experiences[0]->title)->toBe('Jazz night')
        ->and($experiences[0]->startsAt?->toIso8601String())->toBe('2026-12-20T18:30:00-03:00');
    $this->assertDatabaseEmpty('experience_snapshots');
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported($reported);
})->with([
    'failed query' => [
        fn () => DB::statement("create trigger fail_insert before insert on experiences begin select raise(abort, 'Fake failure.'); end"),
        QueryException::class,
    ],
    'lock when the transaction starts' => [
        fn () => DB::connection()->beforeStartingTransaction(fn () => throw new PDOException('database is locked')),
        PDOException::class,
    ],
]);

it('does not hide errors unrelated to the database when storing', function () {
    StoredExperience::saving(fn () => throw new LogicException('Fake bug.'));

    loadTitles(new FakeExperienceProvider(experiences: [experience('Jazz night')]));
})->throws(LogicException::class, 'Fake bug.');

it('stores the experiences and reports when only the cleanup fails', function () {
    Exceptions::fake();
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);
    loadTitles($provider);
    DB::statement("create trigger fail_delete before delete on experience_snapshots begin select raise(abort, 'Fake failure.'); end");

    $this->travel(3)->days();

    expect(loadTitles($provider))->toBe(['Jazz night'])
        ->and(ExperienceSnapshot::query()->orderBy('date')->pluck('date')->all())->toBe(['2026-12-20', '2026-12-23']);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(QueryException::class);
});

it('stores nothing when the provider does not know the city', function () {
    expect(fn () => loadTitles(new FakeExperienceProvider(knowsCity: false)))
        ->toThrow(CityNotFoundException::class);

    $this->assertDatabaseEmpty('experience_snapshots');
});

it('keeps only today and the 2 previous days when storing new experiences', function () {
    $provider = new FakeExperienceProvider(experiences: [experience('Jazz night')]);

    foreach (range(1, 5) as $ignored) {
        loadTitles($provider);
        $this->travel(1)->days();
    }

    expect(ExperienceSnapshot::query()->orderBy('date')->pluck('date')->all())
        ->toBe(['2026-12-22', '2026-12-23', '2026-12-24'])
        ->and(StoredExperience::count())->toBe(3);
});

it('never deletes the experiences of today', function () {
    config(['experiences.retention_days' => 0]);

    loadTitles(new FakeExperienceProvider(experiences: [experience('Jazz night')]));

    expect(ExperienceSnapshot::query()->pluck('date')->all())->toBe(['2026-12-20']);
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
