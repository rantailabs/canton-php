# Ledger Client Standard coverage

This file maps canton-php to Digital Asset's Ledger Client Standard, the
capability matrix that [RFP 17](https://github.com/canton-foundation/canton-dev-fund/blob/main/2026-2028-strategic-roadmap.md)
asks language SDKs to follow. It describes the code on the `main` branch;
[CHANGELOG.md](../CHANGELOG.md) shows what is released.

The row names follow the June 2026 matrix. The official spreadsheet is not
public, so the row list was taken from the
[Rust SDK's row-by-row copy](https://github.com/nodejumper-org/canton-rust-sdk/blob/HEAD/conformance/ledger-client-standard-mapping.md).
If a row name here differs from the current standard, please open an issue.

Status values:

- **Yes**: the row is covered and tested.
- **Partial**: some of the row works. The note says what is missing.
- **No**: not implemented yet.
- **Not planned**: left out on purpose. The note says why.

## Summary

Of the 51 core rows, 6 are covered, 12 are partial and 33 are not done yet.
Six of those 33 are gRPC rows, which this SDK leaves out on purpose (see
below). None of the 19 rows outside the core set is done.

canton-php talks to the JSON Ledger API only. gRPC in PHP needs the `grpc`
C extension, which most shared hosts and many PaaS images don't have, and
PHP-FPM workers don't hold long-lived connections. The JSON API covers the
same ledger operations, so the gRPC rows are marked Not planned.

## Codegen and bindings

| Row | Status | Notes |
|---|---|---|
| Daml representation (codegen) | No | Payloads are plain PHP arrays |
| gRPC bindings | Not planned | JSON API only |
| gRPC codec | Not planned | JSON API only |
| JSON bindings | No | Depends on codegen |
| JSON codec | No | Depends on codegen |
| PQS bindings | No | |

## Basic infrastructure

| Row | Status | Notes |
|---|---|---|
| Authorization | Yes | Shared-secret tokens for LocalNet, OAuth2 client credentials with early renewal and an optional PSR-16 cache shared between processes. The token is added to every request. Tests: `ClientCredentialsTest`, `LedgerClientTest::testVersionSendsBearerToken` |
| Error parsing & handling | Partial | `LedgerException` carries the HTTP status, the Canton error code and the cause. No retriable/non-retriable classification and no structured error details yet |
| Logging | Partial | Optional PSR-3 logger, one debug line per request (method, path, status, duration). Level and destination come from the logger. No trace IDs and no verbose ledger errors in the log yet |
| Metrics | No | |
| Node health | No | `version()` shows the node answers, but there is no health check |
| Retry logic | Partial | Timeouts are set on every request, and a caller can retry `create()`/`exercise()` safely with the same command ID. The SDK does not retry on its own |
| Signing | No | |
| TLS | Partial | HTTPS works through Guzzle. Client certificates (mutual TLS) can't be configured yet |
| Tracing | No | |

## Commands

| Row | Status | Notes |
|---|---|---|
| Command recovery | No | |
| Contract keys | No | |
| Deduplication | Partial | Caller-supplied command ID; a retry that reached the ledger is rejected as `DUPLICATE_COMMAND`. No `deduplicationPeriod` or `submissionId`. Test: `LocalNetTest::testRetryWithSameCommandIdIsRejectedAsDuplicate` |
| Explicit disclosure | No | Needed for Token Standard transfers |
| External commands | No | |
| gRPC | Not planned | JSON API only |
| Internal commands | Partial | Only `submit-and-wait-for-transaction`, one command and one `actAs` party per call |
| JSON | Yes | `create()` and `exercise()`. Tests: `LedgerClientTest::testCreateSubmitsCreateCommandAndReturnsCreatedEvent`, `LedgerClientTest::testExerciseReturnsChoiceResult`, `LocalNetTest::testLicensingFlowAllowsAtMostThreeLicenses` |

## Streams

| Row | Status | Notes |
|---|---|---|
| ACS paging | Yes | `activeContracts()` follows `/v2/state/active-contracts-page` to the end, at the ledger end or a given offset. JSON only. Tests: `LedgerClientTest::testActiveContractsFollowsPagesAndKeepsOnlyActiveContracts`, `LedgerClientTest::testActiveContractsSendsGivenOffsetWithFirstPageOnly` |
| ACS streaming | No | No WebSocket support |
| gRPC | Not planned | JSON API only |
| Interfaces | No | Filters are wildcard only |
| JSON | Partial | ACS and update queries over JSON work, page by page. No WebSocket subscriptions |
| Resilient streams | Partial | `transactions()` resumes from any stored offset, so a restarted worker continues where it stopped. No record-time or continuation-token recovery |
| Reverse order | No | |
| Updates paging | Yes | `transactions()` reads `/v2/updates/get-updates-page` from a given offset and returns the offset to continue from. Tests: `LedgerClientTest::testTransactionsReturnsOnePageAndTheOffsetToContinueFrom`, `LocalNetTest::testTransactionsPicksUpANewContract`, `LocalNetTest::testTransactionsWalksTheWholeLedgerWithoutRepeats` |
| Updates streaming | No | Following the ledger works by polling `transactions()`, see the README. No WebSocket stream |

## Parties

| Row | Status | Notes |
|---|---|---|
| External parties creation | No | |
| gRPC party management | Not planned | JSON API only |
| JSON party management | Partial | Listing only. No allocate, get or update |
| List parties | Partial | `parties()` follows all pages. No filtering. Test: `LedgerClientTest::testPartiesFollowsPagesUntilNoNextPageToken` |
| Local parties creation | No | |

## Packages

| Row | Status | Notes |
|---|---|---|
| gRPC package management | Not planned | JSON API only |
| JSON package management | Partial | Listing only. No package status |
| Listing | Yes | `packages()`. Test: `LedgerClientTest::testAuthenticatedUserConnectedSynchronizersAndPackages` |
| Vetting | No | |

## Topology

| Row | Status | Notes |
|---|---|---|
| Generic mappings | No | |
| List mappings | No | |
| Namespace delegations | No | |

## User

| Row | Status | Notes |
|---|---|---|
| Self-inspect | Partial | `authenticatedUser()` returns the user record. User rights aren't fetched yet |

## Multi-synchronizer

| Row | Status | Notes |
|---|---|---|
| Listing connected synchronizers | Yes | `connectedSynchronizers()`. Test: `LedgerClientTest::testAuthenticatedUserConnectedSynchronizersAndPackages` |

## Token Standard

| Row | Status | Notes |
|---|---|---|
| Allocate | No | |
| Instrument inspection | No | |
| One-step transfers | No | |
| Pre-approvals | No | |
| Transfer | No | |

## Rows outside the core set

None of these are done.

| Domain | Row |
|---|---|
| Commands | Batching |
| Commands | Pending set |
| Commands | Package selection |
| Commands | HA (deduplication) |
| Streams | Topology events |
| Streams | In-memory ACS |
| Streams | HA (streams) |
| Parties | Local parties modification |
| Parties | External parties modification |
| Parties | Decentralized party creation |
| Packages | Upload |
| Packages | Package preference |
| Packages | Description |
| Topology | Decentralized namespaces |
| User | Self-admin |
| Multi-synchronizer | Parties across synchronizers |
| Multi-synchronizer | Packages (per-synchronizer vetting) |
| Multi-synchronizer | Commands (target synchronizer selection) |
| Multi-synchronizer | Streams |
