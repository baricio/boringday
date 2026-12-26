# BoringDay Server

**Bored? Find out what is happening today in your Brazilian city.**

[![Tests](https://github.com/baricio/boringday/actions/workflows/tests.yml/badge.svg?branch=master)](https://github.com/baricio/boringday/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.3-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

BoringDay Server is a small, stateless JSON API. Give it a city and it returns the experiences happening **today** there: shows, talks, workshops, parties and more. Events come from [Sympla](https://www.sympla.com.br), a Brazilian ticketing platform.

## Table of contents

- [Requirements](#requirements)
- [Getting started](#getting-started)
- [API reference](#api-reference)
- [Usage examples](#usage-examples)
- [Configuration](#configuration)
- [How it works](#how-it-works)
- [Development](#development)
- [License](#license)

## Requirements

| Dependency | Version |
| --- | --- |
| [PHP](https://www.php.net/downloads) | 8.3 or newer (CI runs 8.5) |
| [Composer](https://getcomposer.org/download/) | 2.x |

No database, Node.js or API key is needed. The default cache driver stores files on disk.

## Getting started

```bash
git clone https://github.com/baricio/boringday.git
cd boringday

composer setup   # installs dependencies, creates .env and generates APP_KEY
composer dev     # starts the server at http://localhost:8000
```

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

An empty array means there are no experiences today.

**Response fields**

Every field can be `null` if Sympla does not provide it.

| Field | Type | Description |
| --- | --- | --- |
| `title` | string | Experience name. |
| `url` | string | Link to the experience page on Sympla. |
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
| `404 Not Found` | Sympla does not know the city. | `{"message": "City not found."}` |
| `502 Bad Gateway` | Sympla is unreachable or returned an unexpected response. | `{"message": "Experiences are temporarily unavailable. Please try again later."}` |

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

Settings live in `.env`, which `composer setup` creates from `.env.example`. All Sympla variables are optional.

| Variable | Default | Description |
| --- | --- | --- |
| `SYMPLA_URL` | `https://www.sympla.com.br/eventos.data` | Sympla search endpoint. |
| `SYMPLA_TIMEZONE` | `America/Sao_Paulo` | Timezone that defines what "today" means. |
| `SYMPLA_CONNECT_TIMEOUT` | `3` | Connection timeout, in seconds. |
| `SYMPLA_TIMEOUT` | `10` | Total request timeout, in seconds. |
| `CACHE_STORE` | `file` | Laravel cache driver. |

## How it works

1. The request is validated and the city slug is normalized to lowercase.
2. The API asks Sympla for today's events in that city and decodes the response.
3. Events are mapped to the JSON shape above.

Results are cached for **20 minutes** per city and per day. The day follows `SYMPLA_TIMEZONE`, so a cached list is never served as "today" after midnight. Failed requests are not cached.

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
├── Actions/     # Use cases (ListTodayExperiences)
├── Data/        # Plain data objects (Experience)
├── Http/        # Controller, form request and API resource
└── Services/    # Sympla client, response decoder and mapper
tests/
├── Feature/     # HTTP tests
├── Fixtures/    # Recorded Sympla payloads
└── Unit/        # Service tests
```

## License

Released under the [MIT License](LICENSE).
