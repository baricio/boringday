# BoringDay Server

**Bored? Find out what is happening today in your Brazilian city.**

[![Tests](https://github.com/baricio/boringday/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/baricio/boringday/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.3-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

BoringDay Server is a small JSON API. Give it a city and it returns the experiences happening **today** there: shows, talks, workshops, parties and more. Events come from [Sympla](https://www.sympla.com.br), a Brazilian ticketing platform, and are stored in SQLite. Other event APIs can be [added as providers](#adding-a-provider).

## Table of contents

- [Requirements](#requirements)
- [Getting started](#getting-started)
- [API reference](#api-reference)
- [Usage examples](#usage-examples)
- [Configuration](#configuration)
- [How it works](#how-it-works)
- [Adding a provider](#adding-a-provider)
- [Development](#development)
- [License](#license)

## Requirements

| Dependency | Version |
| --- | --- |
| [PHP](https://www.php.net/downloads) | 8.3 or newer (CI runs 8.5) |
| [Composer](https://getcomposer.org/download/) | 2.x |
| PHP extension `pdo_sqlite` | SQLite 3.26 or newer |

No database server, Node.js or API key is needed. Data is stored in the `database/database.sqlite` file, which `composer setup` creates.

## Getting started

```bash
git clone https://github.com/baricio/boringday.git
cd boringday

composer setup   # installs dependencies, creates .env, generates APP_KEY and creates the database
composer dev     # starts the server at http://localhost:8000
```

When updating an existing installation, run `php artisan migrate` to create the tables.

Check that it works:

```bash
curl http://localhost:8000/up
curl "http://localhost:8000/api/experience?city=sao-paulo-sp"
```

## API reference

### `GET /api/experience`

Lists the experiences happening today in a city.

| Query parameter | Required | Description |
| --- | --- | --- |
| `city` | Yes | City slug in the format `city-name-uf`, for example `sao-paulo-sp` or `rio-de-janeiro-rj`. Lowercase letters, digits and hyphens only, up to 64 characters. Uppercase input is lowercased. |

**Example request**

```bash
curl "http://localhost:8000/api/experience?city=sao-paulo-sp"
```

**Example response** — `200 OK`

```json
[
  {
    "source": "sympla",
    "title": "ANTÍGONA: 1964",
    "url": "https://www.sympla.com.br/evento/antigona-1964/3643900",
    "location": "São Paulo, SP",
    "startsAt": "2026-12-17T19:00:00-03:00",
    "endsAt": "2026-12-22T19:00:00-03:00",
    "image": "https://images.sympla.com.br/antigona.png",
    "price": { "from": 2399 }
  }
]
```

An empty array means there are no experiences today. If a provider without stored data for today is unavailable, an empty result is a `502` instead.

**Response fields**

Every field except `source` can be `null` if the provider does not supply it.

| Field | Type | Description |
| --- | --- | --- |
| `source` | string | Provider the experience came from, for example `sympla`. |
| `title` | string | Experience name. |
| `url` | string | Link to the experience page on the provider's site. |
| `location` | string | Venue or city. |
| `startsAt` | string | Start date and time, ISO 8601. |
| `endsAt` | string | End date and time, ISO 8601. |
| `image` | string | Cover image URL. |
| `price.from` | integer | Lowest ticket price in centavos (`2399` = R$ 23.99). `null` when free or unknown. |

**Errors**

All errors are JSON.

| Status | When | Body |
| --- | --- | --- |
| `422 Unprocessable Content` | `city` is missing or not a valid slug. | Laravel validation errors under `errors.city`. |
| `404 Not Found` | No provider knows the city. | `{"message": "City not found."}` |
| `502 Bad Gateway` | There are no experiences to return, and at least one provider is unreachable or sent an unexpected response with nothing stored for today. | `{"message": "Experiences are temporarily unavailable. Please try again later."}` |

### Other endpoints

| Endpoint | Description |
| --- | --- |
| `GET /up` | Laravel health check. |
| `GET /` | Returns `{"status": "ok"}`. |

## Usage examples

**List only the titles with [jq](https://jqlang.github.io/jq/)**

```bash
curl -s "http://localhost:8000/api/experience?city=rio-de-janeiro-rj" | jq -r '.[].title'
```

**JavaScript**

```js
const response = await fetch(
  'http://localhost:8000/api/experience?city=sao-paulo-sp',
  { headers: { Accept: 'application/json' } },
);

if (!response.ok) {
  throw new Error((await response.json()).message ?? 'Request failed');
}

const experiences = await response.json();

for (const { title, startsAt, price } of experiences) {
  const cost = price.from === null ? 'Free or unknown' : `R$ ${(price.from / 100).toFixed(2)}`;
  console.log(`${title} — ${startsAt} — ${cost}`);
}
```

## Configuration

Settings live in `.env`, which `composer setup` creates from `.env.example`. All variables below are optional.

| Variable | Default | Description |
| --- | --- | --- |
| `EXPERIENCES_TTL_MINUTES` | `30` | How long stored experiences are served before the provider is called again. |
| `EXPERIENCES_RETENTION_DAYS` | `3` | How many days of experiences to keep, including today. The minimum is `1`. |
| `EXPERIENCES_TIMEZONE` | `America/Sao_Paulo` | Timezone that defines what "today" means and the offset of the dates in the response. Falls back to `SYMPLA_TIMEZONE`, its former name. |
| `DB_DATABASE` | `database/database.sqlite` | Absolute path to the SQLite file. |
| `SYMPLA_URL` | `https://www.sympla.com.br/eventos.data` | Sympla search endpoint. |
| `SYMPLA_CONNECT_TIMEOUT` | `3` | Connection timeout, in seconds. |
| `SYMPLA_TIMEOUT` | `10` | Total request timeout, in seconds. |

## How it works

1. The request is validated and the city slug is normalized to lowercase.
2. For each provider in `config/experiences.php`, experiences stored less than **30 minutes** ago are read from SQLite.
3. If they are missing or expired, the provider is called and its answer replaces the stored one, even when it has no experiences.
4. The results of all providers are merged into the JSON shape above.

Each answer is stored as a snapshot per provider, city and day (`experience_snapshots`), with its experiences in a standard format (`experiences`). The day follows `EXPERIENCES_TIMEZONE`, so a stored list is never served as "today" after midnight.

**When a provider fails** or no longer recognizes the city, its stored experiences for today are returned even if expired, and the failure is logged. The other providers are not affected. Failures never change stored data, and the provider is called again on the next request.

**When the database fails to store an answer**, the failure is logged and the experiences just fetched are returned. The provider is called again on the next request.

**Retention:** by default, today and the 2 previous days are kept. Older experiences are deleted only after a provider's answer is stored, so no scheduled task is needed. Without requests, or while every provider is failing, old data stays in the file until the next successful refresh, but it is never returned.

## Adding a provider

1. Create a class in `app/Services/<Provider>` that implements `App\Contracts\ExperienceProvider`:

   ```php
   class AcmeClient implements ExperienceProvider
   {
       public function name(): string
       {
           return 'acme'; // unique and stable: stored in the database and returned as "source"
       }

       public function todayExperiences(string $city): array
       {
           // Convert the "city-name-uf" slug, call the API and return a list of App\Data\Experience.
       }
   }
   ```

2. Throw `CityNotFoundException` when the API does not know the city and `ProviderUnavailableException` for any other failure, including timeouts and unexpected payloads. Both are in `App\Services\Experiences`.
3. Add its URL, credentials and timeouts to `config/services.php` and `.env.example`.
4. Add the class to `providers` in `config/experiences.php`. The order there is the order of the results.

Storage, refresh and fallback then work without further changes. Providers are called one after another, and the same event listed by two providers appears twice.

## Development

```bash
composer test         # lint check, static analysis and the test suite
composer lint         # fix code style with Pint
composer types:check  # static analysis with PHPStan (Larastan)
php artisan test      # test suite only (Pest)
```

The same `composer ci:check` runs in GitHub Actions on every push to `master` and on pull requests.

```text
app/
├── Actions/     # Use cases (ListTodayExperiences, LoadProviderExperiences)
├── Contracts/   # Interface every provider implements
├── Data/        # Plain data objects (Experience)
├── Http/        # Controller, form request and API resource
├── Models/      # Stored snapshots and experiences
└── Services/    # Experience gateway and one folder per provider (Sympla)
tests/
├── Fakes/       # Fake provider
├── Feature/     # HTTP and database tests
├── Fixtures/    # Recorded Sympla payloads
└── Unit/        # Service tests
```

## License

Released under the [MIT License](LICENSE).
