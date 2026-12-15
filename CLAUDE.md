# FamilyGamesPlugin — developer guide

## Purpose and constraints

Family game nights: administer players, games and sessions, collect placements in a login-free frontend, calculate points and standings. Package `muckiware/family-games-plugin`, namespace `FamilyGamesPlugin\`, main class `FamilyGamesPlugin\FamilyGamesPlugin`.

- Runs on Muckidrive: Shopware Core **without Checkout or Storefront**. Do not introduce commerce entities/services or a sales-channel context.
- Composer requirements: Core `~6.7.6`; PHP `~8.3.0 || ~8.4.0 || ~8.5.0`. Verified locally on Core `v6.7.17.0`, PHP `8.4.20`, PHPUnit `11.5.58`, Node `v24.17.0`.
- Version stays `v1.0.0` until the user decides otherwise. Do not infer a downgrade from the plan's `0.1.0` text.
- PHP classes are non-final; promoted dependencies use `protected readonly`. Preserve Muckiware 2026/MIT headers. Code/docs/comments are English; UI is German with English administration snippets.
- Work on the Mac at `/Users/torstenfreyda/shopdev/muckidrive/custom/static-plugins/FamilyGamesPlugin`. Do not run Git commands or commit/push without separate authorization. Compare task snapshots with `diff` instead.
- Complete one released plan task at a time. Never check an acceptance box based only on source review or mocked tests.

## Structure

```text
src/
  FamilyGamesPlugin.php
  Core/Content/             DAL definitions, entities, collections and media extension
  Core/ConfigPath.php       Legacy configuration key enum
  Migration/                Family Games table migration
  Scoring/                  PointsScheme, normalization and result calculation
  Session/                  Status rules, write services, result lookup and DAL guards
  Standings/                Session/all-time reads and ranking
  Framework/Routing/        Dedicated public FamilyGames route scope
  Frontend/                 Same-origin guard, page loader and Twig renderer
  Controller/FrontendController.php
  Services/                 Legacy SettingsInterface/Settings
  Setup/                    Lifecycle/custom-field scaffolding
  Resources/
    config/                 Explicit service wiring and route/config files
    app/administration/src/ Module, ACL, snippets, pages, components and helpers
    views/familygames/      Server-rendered frontend Twig templates
    public/                 Branding and generated administration assets
 tests/                     Unit, Integration, Http, Concurrency, administration
```

The DAL entities/tables are `mucki_fg_player`, `mucki_fg_game`, `mucki_fg_session`, `mucki_fg_session_player`, `mucki_fg_session_game` and `mucki_fg_result`. The mapping has a composite session/player primary key. Results are unique per session-game/player. A repeated game is a separate session-game entity with its own status, position and results.

## Important services and invariants

| Class / namespace | Responsibility |
|---|---|
| `Scoring\PointsScheme` | Validates an ordered list of consecutive places starting at 1 and non-negative integer points; `[]` is valid; unknown places award zero |
| `Scoring\PlacementNormalizer` | Competition ranking; closes gaps while preserving ties and player keys |
| `Scoring\ResultCalculator` | Normalizes before points lookup; returns readonly result values in deterministic order |
| `Session\StatusRules` | Planned/running/played transition rules |
| `Session\SessionGameService` | Ownership/placement validation, locked transactional result replacement and status updates |
| `Session\ParticipantService` | Adds active participants under a session lock; existing inactive participants remain valid for results |
| `Session\ResultLookupInterface` / `ResultLookup` | Queries result existence for deletion guards |
| `Session\WriteGuardSubscriber` | Rejects participant/session-game deletion with results; validates points schemes, including nested DAL writes |
| `Standings\StandingsReader` / `StandingsRanker` | Session/all-time totals, competition ranking and case-insensitive Unicode name ordering |
| `Frontend\SameOriginGuard` | Exact scheme/host/effective-port check; Origin takes precedence, Referer only when Origin is absent |
| `Frontend\FrontendPageLoader` / `FrontendRenderer` | Loads page data and renders the plugin's Twig templates without Storefront services |
| `Services\Settings` | Reads the legacy `FamilyGamesPlugin.config.active` setting; not used to gate Family Games features |

Service wiring is explicit in `src/Resources/config/services.xml`. Do not replace current-read locks with snapshot reads: participant membership and existing results must be rechecked under concurrent writes. Result points are snapshots; changing a game's points scheme alone does not rewrite them.

Deletion policy: restrict a game used in any session, or a player with results. Block individual participant/session-game removal with results. Allow whole-session deletion and its child cascade, while preserving master players/games. Guard error codes include `FAMILY_GAMES_HAS_RESULTS` and `FAMILY_GAMES_INVALID_POINTS_SCHEME`.

Uninstallation currently removes custom-field sets unless user data is retained, but does not drop Family Games tables or remove uploaded media. The legacy active setting is not a security switch.

## Public routes and security boundary

The controller uses its own `FamilyGamesRouteScope`, `auth_required: false`, and a CLI context, not a sales-channel context. The scope does not open the normal Admin API. Deploy only on a trusted home network: **the frontend has no authentication** and the request-origin guard does not change that.

| Method | Path | Purpose / form fields |
|---|---|---|
| GET | `/familygames` | Session overview |
| GET | `/familygames/ranking` | All-time standings |
| GET | `/familygames/session/{sessionId}` | Session standings and games |
| GET | `/familygames/session/{sessionId}/game/{sessionGameId}` | Result form |
| POST | same result path | `places[playerId]`: integer place string; blank means did not play |
| POST | `/familygames/session/{sessionId}/game/{sessionGameId}/running` | `action=start` or `action=stop` |
| POST | `/familygames/session/{sessionId}/participant` | `playerId` |

All POSTs run the same-origin check before reads/writes. Success redirects with 303; invalid input/domain errors render 422; unknown or foreign resource IDs render 404; origin failures render 403. Twig interpolation escapes output. Do not weaken the route scope or turn origin checks into an authorization claim.

## Administration

Entry: Settings → Plugins → FamilyGames. Module `mucki-fg-family-games`, component prefix `mucki-fg-`, ACL key `mucki_fg` with viewer/editor/creator/deleter roles. Routes use `mucki.fg.family.games.*`, including `session.create` and `session.detail`.

Inspect installed Muckidrive administration APIs under `custom/muckiware/master/Resources/app/administration`, rather than assuming generic Shopware examples match. Player uploads require media create/update privileges. Date-only list rendering uses UTC and suppresses hour/minute options.

The session repository deliberately uses `repositoryFactory.create('mucki_fg_session', null, { useSync: true })`. In the installed core, REST `sendDeletions` passes an AxiosError to an array-based error resolver, masking participant guard errors with a TypeError. The supported Sync path preserves the API rejection and groups mapping/session changes. Do not remove this option without regression testing. Persisted session-game removals are explicit repository deletes; collection mutation alone is insufficient. Session/game operations across separate requests are not one atomic save.

## Verification commands

Run from `/Users/torstenfreyda/shopdev/muckidrive`. On this Mac use the absolute DDEV executable. PHP executes inside DDEV; Node executes on the Mac. The root build script is customized for Muckidrive and installs assets.

```bash
/opt/homebrew/bin/ddev mutagen sync
/usr/local/bin/node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off vendor/bin/phpunit --configuration=custom/static-plugins/FamilyGamesPlugin/phpunit.unit.xml
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html vendor/bin/phpunit --configuration=custom/static-plugins/FamilyGamesPlugin/phpunit.integration.xml
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html FAMILY_GAMES_HTTP_TEST=1 vendor/bin/phpunit --configuration=custom/static-plugins/FamilyGamesPlugin/phpunit.http.xml
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html FAMILY_GAMES_CONCURRENCY_TEST=1 vendor/bin/phpunit --configuration=custom/static-plugins/FamilyGamesPlugin/phpunit.concurrency.xml
/opt/homebrew/bin/ddev exec bash -c 'PROJECT_ROOT=/var/www/html XDEBUG_MODE=off vendor/bin/phpstan analyse --no-progress -c custom/static-plugins/FamilyGamesPlugin/phpstan.neon custom/static-plugins/FamilyGamesPlugin/src custom/static-plugins/FamilyGamesPlugin/tests/Unit'
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html bin/build-administration.sh
/opt/homebrew/bin/ddev mutagen sync
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html bin/console cache:clear -n
```

The Node harness loads real component option objects and, for the sync regression, installed repository/changeset/error-resolver classes with a mocked HTTP transport. It is not a mounted-browser test. Node may warn about the installed core's missing module type; do not change unrelated package metadata to suppress it.

HTTP/concurrency suites require explicit opt-in, create committed randomly owned fixtures, and perform targeted cleanup. Never use broad fixture deletion, truncation or database reset on this running instance. Legacy `phpunit.xml` excludes these suites and has a known old-schema deprecation; use dedicated configurations above.

Read-only curl smoke checks (the trusted local DDEV CA permits normal TLS verification here):

```bash
curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' https://muckidirve.ddev.site/familygames
curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' https://muckidirve.ddev.site/familygames/ranking
curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' https://muckidirve.ddev.site/api/mucki-fg-player
```

Expected statuses: 200, 200, 401. The HTTP suite covers fixture-backed result forms, writes, validation, origin rejection and closed API access; curl overview checks alone do not prove those flows.

Manual acceptance remains necessary: player image/birthday save (Task 7), final post-fix participant guard notification/restoration and whole-session delete disappearing from the frontend (Task 8). Temporary Task 8 UI fixtures are tracked under ignored `var/qa/`; finish their targeted cleanup as part of that acceptance, not by deleting unrelated records. A successful Task 9 test run does not close these UI gaps.
