# canton-php

[![CI](https://github.com/rantailabs/canton-php/actions/workflows/ci.yml/badge.svg)](https://github.com/rantailabs/canton-php/actions/workflows/ci.yml)

PHP client and Laravel integration for the [Canton Network](https://www.canton.network/)
JSON Ledger API (v2).

> **Status: early (0.x).** Reading the ledger and submitting create/exercise
> commands work and are tested against a cn-quickstart LocalNet. Token Standard
> support, update streams and other parts of the Ledger Client Standard are not
> there yet. See [CHANGELOG.md](CHANGELOG.md), and
> [docs/ledger-client-standard.md](docs/ledger-client-standard.md) for coverage
> of the Ledger Client Standard, row by row.

## Requirements

- PHP 8.2 or newer
- Guzzle 7 or 8
- Laravel 12 or 13, for the optional Laravel integration
- Tested against Canton 3.5 (cn-quickstart LocalNet)

## Install

```bash
composer require rantailabs/canton-php
```

## Usage

```php
use RantaiLabs\Canton\LedgerClient;
use RantaiLabs\Canton\SharedSecretToken;

// LocalNet (cn-quickstart) runs in shared-secret auth mode
$token = SharedSecretToken::create('ledger-api-user', 'https://canton.network.global', 'unsafe');
$ledger = new LedgerClient('http://localhost:3975', $token);

$ledger->version();                      // participant version and features
$ledger->ledgerEnd();                    // latest offset
$ledger->authenticatedUser();            // the ledger user of this token
$ledger->parties();                      // known parties
$ledger->connectedSynchronizers($party); // synchronizers serving $party
$ledger->packages();                     // uploaded package IDs
$ledger->activeContracts($party);        // active contracts visible to $party
$ledger->transactions($party, $offset);  // transactions after $offset, one page

// write: both wait until the transaction is committed
$created = $ledger->create('#my-package:My.Module:Asset', ['owner' => $party], actAs: $party);
$result = $ledger->exercise('#my-package:My.Module:Asset', $created['contractId'], 'Transfer', ['newOwner' => $bob], actAs: $party);
```

`parties()` and `activeContracts()` fetch page by page, so large result sets do
not hit the node's response size limit. `activeContracts()` takes an optional
`pageSize` to tune memory use.

Daml records with no fields (e.g. an empty `TextMap`) must be passed as
`new stdClass()`, since PHP encodes an empty array as `[]`.

See [examples/licensing-demo.php](examples/licensing-demo.php) for a full flow
against the cn-quickstart licensing app.

## Following the ledger

To react when contracts are created or archived (by your app, another app or
another party), run a long-lived worker that asks for transactions after the
last offset it has seen. `transactions()` returns one page plus the offset to
continue from. Store that offset (database, cache) so a restarted worker
picks up where it stopped. When the offset comes back unchanged, there is
nothing new yet.

In Laravel, this fits an Artisan command run by Supervisor, like `queue:work`:

```php
use Illuminate\Support\Facades\Cache;
use RantaiLabs\Canton\Laravel\Canton;

$offset = Cache::get('canton-offset', 0);

while (true) {
    $page = Canton::transactions($party, $offset);

    foreach ($page['transactions'] as $tx) {
        foreach ($tx['events'] as $event) {
            // ['CreatedEvent' => [...]] or ['ArchivedEvent' => [...]]
            ProcessLedgerEvent::dispatch($tx['offset'], $event);
        }
    }

    if ($page['offset'] === $offset) {
        sleep(1);
        continue;
    }
    $offset = $page['offset'];
    Cache::forever('canton-offset', $offset);
}
```

Events are delivered at least once: if the worker stops after handling a page
but before saving the offset, that page comes again. Make the handlers safe to
run twice, for example by keying on the contract ID.

[examples/follow-transactions.php](examples/follow-transactions.php) is a
runnable version for LocalNet.

## Authentication

LocalNet from cn-quickstart uses a shared secret, as in the example above.

> **Warning:** shared-secret auth and the `unsafe` secret are for LocalNet only.
> Never use them against a node that holds real assets.

DevNet, TestNet and MainNet nodes use an OAuth2 provider. `ClientCredentials`
gets tokens with the client credentials grant and renews them before they expire:

```php
$token = new ClientCredentials(
    tokenUrl: 'https://auth.example.com/oauth/token',
    clientId: 'my-backend',
    clientSecret: getenv('CANTON_CLIENT_SECRET'),
    audience: 'https://canton.network.global', // needed by Auth0
    scope: 'openid',                           // needed by Keycloak
    cache: $psr16Cache,                        // optional, see below
);
$ledger = new LedgerClient('https://ledger.example.com', $token);
```

Each PHP process keeps its own token. With PHP-FPM that means one token request
per web request, so pass a PSR-16 cache to share tokens between processes. The
Laravel integration does this automatically. Tokens in the cache are secrets;
see [SECURITY.md](SECURITY.md).

`LedgerClient` accepts any callable that returns a token, so other token
sources can be plugged in the same way.

## Errors and retries

Errors from the participant throw `RantaiLabs\Canton\LedgerException`
with `httpStatus` and the Canton `errorCode`. When the node cannot be reached
or does not answer within the timeout (30 seconds by default, see the
`timeout` constructor argument), `httpStatus` is `0`.

After a network error you cannot tell whether the command reached the ledger.
To retry safely, give the command your own ID and reuse it on the retry. If the
first attempt went through, the retry fails with `DUPLICATE_COMMAND` instead of
running twice:

```php
$commandId = "issue-license-{$order->id}";

try {
    $ledger->exercise($templateId, $contractId, 'Issue', $args, actAs: $party, commandId: $commandId);
} catch (LedgerException $e) {
    if ($e->httpStatus === 0) {
        // same ID: safe to retry. Throws DUPLICATE_COMMAND if the first attempt went through
        $ledger->exercise($templateId, $contractId, 'Issue', $args, actAs: $party, commandId: $commandId);
    }
}
```

## Logging

Pass any PSR-3 logger to get one debug line per request (method, path, status,
duration). Tokens and request/response bodies are never logged.

```php
$ledger = new LedgerClient('http://localhost:3975', $token, logger: $logger);
```

## Laravel

The service provider and the `Canton` facade are registered automatically.
Configure the connection in `.env`:

```dotenv
CANTON_URL=http://localhost:3975
CANTON_TIMEOUT=30
CANTON_LOGGING=false

# shared secret (LocalNet only)
CANTON_USER=ledger-api-user
CANTON_AUDIENCE=https://canton.network.global
CANTON_SECRET=unsafe

# or OAuth2
CANTON_AUTH=oauth2
CANTON_TOKEN_URL=https://auth.example.com/oauth/token
CANTON_CLIENT_ID=my-backend
CANTON_CLIENT_SECRET=...
CANTON_SCOPE=openid
```

```php
use RantaiLabs\Canton\Laravel\Canton;

Canton::activeContracts($party);
Canton::create('#my-package:My.Module:Asset', ['owner' => $party], actAs: $party);
```

You can also inject `RantaiLabs\Canton\LedgerClient`, and mock it in tests with
`Canton::shouldReceive(...)`. To publish the config file:

```bash
php artisan vendor:publish --tag=canton-config
```

## Development

```bash
composer test                          # unit tests
composer analyse                       # PHPStan
CANTON_LOCALNET=1 composer test        # plus tests against a running cn-quickstart LocalNet
CANTON_LOCALNET=oauth2 composer test   # same, for a LocalNet started with AUTH_MODE=oauth2
```

See [CONTRIBUTING.md](CONTRIBUTING.md). Security issues: [SECURITY.md](SECURITY.md).

## License

Apache-2.0
