<?php

use App\Data\Experience;
use App\Services\Experiences\ProviderUnavailableException;
use Illuminate\Support\Facades\Exceptions;
use Tests\Fakes\FakeExperienceProvider;

beforeEach(function () {
    $this->first = new FakeExperienceProvider('first', [new Experience('first', 'Jazz night', null, null, null, null, null, null)]);
    $this->second = new FakeExperienceProvider('second', [new Experience('second', 'Food fair', null, null, null, null, null, null)]);

    $this->app->instance('first-provider', $this->first);
    $this->app->instance('second-provider', $this->second);
    config(['experiences.providers' => ['first-provider', 'second-provider']]);

    Exceptions::fake();
});

it('merges the experiences of every provider and identifies their source', function () {
    $this->getJson('/api/experience?city=sao-paulo-sp')
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.source', 'first')
        ->assertJsonPath('0.title', 'Jazz night')
        ->assertJsonPath('1.source', 'second')
        ->assertJsonPath('1.title', 'Food fair');

    Exceptions::assertNothingReported();
});

it('returns the available experiences and reports the provider that failed', function () {
    $this->first->unavailable = true;

    $this->getJson('/api/experience?city=sao-paulo-sp')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.source', 'second');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (ProviderUnavailableException $exception): bool => $exception->context() === [
        'provider' => 'first',
        'city' => 'sao-paulo-sp',
    ]);
});

it('returns the experiences of the providers that know the city', function () {
    $this->first->knowsCity = false;

    $this->getJson('/api/experience?city=sao-paulo-sp')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.source', 'second');
});

it('returns 502 and reports each failure once when every provider is unavailable', function () {
    $this->first->unavailable = true;
    $this->second->unavailable = true;

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertStatus(502);

    Exceptions::assertReportedCount(2);
});

it('returns 502 when one provider is unavailable and the other does not know the city', function () {
    $this->first->unavailable = true;
    $this->second->knowsCity = false;

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertStatus(502);

    Exceptions::assertReportedCount(1);
});

it('returns 502 and reports once when one provider is unavailable and the other has no experiences', function (string $unavailable, string $empty) {
    $this->{$unavailable}->unavailable = true;
    $this->{$empty}->experiences = [];

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertStatus(502);

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (ProviderUnavailableException $exception): bool => $exception->context()['provider'] === $unavailable);
})->with([
    'first unavailable' => ['first', 'second'],
    'second unavailable' => ['second', 'first'],
]);

it('returns an empty list when no provider has experiences', function () {
    $this->first->experiences = [];
    $this->second->experiences = [];

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->assertExactJson([]);

    Exceptions::assertNothingReported();
});

it('returns an empty list when one provider has no experiences and the other does not know the city', function () {
    $this->first->experiences = [];
    $this->second->knowsCity = false;

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->assertExactJson([]);

    Exceptions::assertNothingReported();
});

it('returns an empty list when the unavailable provider had no experiences earlier today', function () {
    $this->travelTo('2026-12-20 15:00:00');
    $this->first->experiences = [];
    $this->second->experiences = [];
    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk();
    $this->first->unavailable = true;

    $this->travel(31)->minutes();

    $this->getJson('/api/experience?city=sao-paulo-sp')->assertOk()->assertExactJson([]);
    Exceptions::assertReportedCount(1);
});

it('returns 404 when no provider knows the city', function () {
    $this->first->knowsCity = false;
    $this->second->knowsCity = false;

    $this->getJson('/api/experience?city=unknown-city')
        ->assertNotFound()
        ->assertExactJson(['message' => 'City not found.']);
});
