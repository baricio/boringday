<?php

use App\Services\Experiences\ExperienceGateway;
use Tests\Fakes\FakeExperienceProvider;

it('exposes the providers in the configured order', function () {
    $providers = [new FakeExperienceProvider('first'), new FakeExperienceProvider('second')];

    expect((new ExperienceGateway($providers))->providers())->toBe($providers);
});

it('rejects providers that share a name', function () {
    new ExperienceGateway([new FakeExperienceProvider('same'), new FakeExperienceProvider('same')]);
})->throws(InvalidArgumentException::class, 'The experience provider name [same] is used more than once.');

it('rejects an empty list of providers', function () {
    new ExperienceGateway([]);
})->throws(InvalidArgumentException::class, 'At least one experience provider must be configured.');
