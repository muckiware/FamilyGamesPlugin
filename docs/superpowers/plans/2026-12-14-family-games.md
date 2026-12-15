# FamilyGames Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Family game nights with configurable placement points: players/games/sessions in the admin, a login-free web frontend for entering results and showing standings.

**Architecture:** DAL entities + one migration in the plugin. Pure scoring/status/ranking logic in small classes with unit tests. DB-touching services orchestrate them. A plugin-owned route scope `familygames` serves server-rendered Twig pages (no build step, no JS required). One admin module (Settings → Plugins) with tabs for players, games, sessions.

**Tech Stack:** Shopware Core 6.7 DAL on Muckidrive, Symfony controllers + Twig, Shopware admin (Vue 3, `Shopware.Component`/`Shopware.Module`), PHPUnit 9.6, `node --test` for admin helpers.

**Spec:** `custom/static-plugins/FamilyGamesPlugin/docs/superpowers/specs/2026-12-14-family-games-design.md`

## Execution Mode (user requirement)

- Execute the plan **strictly task by task**, in order.
- After each task is finished (implemented, verified, reviewed), **stop** and give the user a short summary
  in German: what was built, which files changed, verification results (tests, PHPStan, manual checks),
  open points or rulings made.
- **Do not start the next task until the user explicitly releases it.** This overrides the
  "continuous execution" default of the execution skills.
- No git actions (see Global Constraints); per-task diffs for reviews are produced from a snapshot of the
  plugin directory taken before the task, not from commits.

## Global Constraints

- Plugin root: `custom/static-plugins/FamilyGamesPlugin`, namespace `FamilyGamesPlugin\`, package `muckiware/family-games-plugin`.
- Muckidrive has no Storefront, Checkout, SalesChannel — never reference those classes or entities.
- Conventions as in `MuckiFacilityPlugin`: **non-final** classes, constructor-promoted dependencies `protected readonly`, Muckiware file header (`@copyright Copyright (c) 2026 by Muckiware`, `@license MIT`), `declare(strict_types=1)`, services in `services.xml` (no attributes for services; `#[Route]` attributes on controllers are fine), entity folders `src/Core/Content/<Entity>/` (Definition, Entity, Collection).
- Table prefix `mucki_fg_`, admin component prefix `mucki-fg-`, ACL key `mucki_fg`.
- Code, comments, docs in English; frontend UI texts in German.
- Points rules (spec, verbatim): standard competition ranking ("1, 2, 2, 4"); places without scheme entry = 0 points; points stored at save time (snapshot); only `played` games count.
- Status values: `planned`, `running`, `played`. Gender values: `female`, `male`, `diverse`.
- **No git actions** (no commit, branch, push) — the user does git themselves. Each task ends with a verification step instead of a commit.
- Commands run in DDEV (local PHP is broken): `ddev exec ...` from the project root `/Users/torstenfreyda/shopdev/muckidrive`.
- Unit tests: `ddev exec vendor/bin/phpunit --configuration=custom/static-plugins/FamilyGamesPlugin/phpunit.unit.xml`
- Static analysis: `ddev exec bash -c "PROJECT_ROOT=/var/www/html vendor/bin/phpstan analyse --no-progress -c custom/static-plugins/FamilyGamesPlugin/phpstan.neon"` must report no errors after every PHP task.

## Review Focus

1. **Two devices save the same game** → the later save replaces all result rows of that session game; never duplicates (unique key + delete-then-insert in one transaction). Test in Task 5: `testSaveTwiceReplacesRows`.
2. **URL manipulation: session game of another session** (`/familygames/session/A/game/<game of B>`) → treated as not found, nothing written. Test in Task 5: `testSaveRejectsSessionGameOfOtherSession`.
3. **Participant deactivated after joining the session** → can still receive a result (active flag only limits new selections). Test in Task 5: `testInactiveParticipantCanReceiveResult`.
4. **Game with an empty points scheme** → all placements give 0 points, no error. Test in Task 2: `testEmptySchemeGivesZero`.
5. **"Save" with all players set to "–"**: game with results → back to `planned`, results deleted; game without results → status unchanged (a `running` game stays `running`). Test in Task 3: `testStatusAfterSave`.

---

### Task 1: Align skeleton to Muckiware conventions + unit test setup

**Files:**
- Modify: all PHP files under `src/` and `tests/` created by the skeleton (headers, remove `final`, `private readonly` → `protected readonly`)
- Create: `phpunit.unit.xml`, `tests/UnitTestBootstrap.php`, `src/Resources/config/routes.xml`
- Modify: `composer.json` (`license` stays MIT, `autoload-dev` namespace `FamilyGamesPlugin\\Tests\\`)

**Interfaces:**
- Produces: unit test command from Global Constraints; `routes.xml` importing `../../**/Controller/*Controller.php` with `type="attribute"` (as in MuckiFacilityPlugin).

- [x] **Step 1:** Apply conventions to existing classes (`FamilyGamesPlugin`, `Settings`, `Setup`, `CustomFieldInstaller`, `SettingsTest`). Behaviour unchanged.
- [x] **Step 2:** Create `tests/UnitTestBootstrap.php` (autoloader only, like MuckiSafePlugin: require `dirname(__DIR__, 4) . '/vendor/autoload.php'`, add PSR-4 for `FamilyGamesPlugin\\Tests\\` → `tests` and `FamilyGamesPlugin\\` → `src`) and `phpunit.unit.xml` with bootstrap `tests/UnitTestBootstrap.php` and testsuite directory `tests/Unit`.
- [x] **Step 3:** Create `src/Resources/config/routes.xml` (controller import as above; no controllers exist yet — the glob must not fail when empty; if Symfony errors on an empty glob, add this file in Task 6 instead).
- [x] **Step 4: Verify** unit tests (3 passing) and PHPStan clean; `ddev exec bin/console plugin:refresh` lists `FamilyGamesPlugin`.

**Task 1 verification notes:**
- Verified on the Mac in DDEV with PHP 8.4.20 and PHPUnit 11.5.58 (the plan's PHPUnit 9.6 assumption is outdated). The new unit configuration uses the 11.5 schema and fails on warnings, risky tests, deprecations, notices and empty suites.
- Before setup, the planned unit command failed because `phpunit.unit.xml` did not exist. After setup: 3 tests, 3 assertions, no warnings or deprecations; PHPStan level 6 reports no errors.
- `plugin:refresh` succeeded; `plugin:list` confirms `FamilyGamesPlugin` 1.0.0 is installed and active.
- `cache:clear` and `debug:router` succeeded with the empty controller glob; no deferral to Task 6 is needed. The Settings service is wired to `SystemConfigService`; `/admin` returns HTTP 200.
- `composer.json` already has the required MIT license and case-correct `FamilyGamesPlugin\\Tests\\` autoload namespace, so no change was necessary. The existing version `v1.0.0` is preserved; Task 9's `v0.1.0` assumption remains a decision for the user.
- The existing `phpunit.xml` remains unchanged; its old-schema deprecation was present before this task. The new unit command is clean.
- Reviewed against the pre-task snapshot at `/Users/torstenfreyda/.cache/hermes/family-games-task1-20261214-175023/before`; no behavior changes and no git mutations.

---

### Task 2: Scoring — points scheme, placement normalization, result calculation

**Files:**
- Create: `src/Scoring/PointsScheme.php`, `src/Scoring/PlacementNormalizer.php`, `src/Scoring/ResultCalculator.php`, `src/Scoring/PlayerResult.php`, `src/Scoring/InvalidPointsSchemeException.php`
- Test: `tests/Unit/Scoring/PointsSchemeTest.php`, `tests/Unit/Scoring/PlacementNormalizerTest.php`, `tests/Unit/Scoring/ResultCalculatorTest.php`

**Interfaces:**
- Produces:
  - `PointsScheme::fromArray(array $rows): PointsScheme` — `$rows` is `list<array{place:int, points:int}>`; throws `InvalidPointsSchemeException` unless places are exactly 1..n in order and every points value is an int ≥ 0. Empty list is valid.
  - `PointsScheme::pointsForPlace(int $place): int` — 0 when no row.
  - `PointsScheme::toArray(): list<array{place:int, points:int}>`
  - `PlacementNormalizer::normalize(array $placesByPlayerId): array` — `array<string,int>` → `array<string,int>`; normalized place = 1 + number of players with a strictly smaller entered place.
  - `PlayerResult` (readonly props `string $playerId`, `int $place`, `int $points`)
  - `ResultCalculator::calculate(PointsScheme $scheme, array $placesByPlayerId): list<PlayerResult>` — normalizes, then looks up points.

- [x] **Step 1: Write failing tests**

```php
// PlacementNormalizerTest
public function testTieSkipsNextPlace(): void {
    self::assertSame(['a'=>1,'b'=>2,'c'=>2,'d'=>4], (new PlacementNormalizer())->normalize(['a'=>1,'b'=>2,'c'=>2,'d'=>3]));
}
public function testDenseTieInputIsNormalized(): void {
    self::assertSame(['a'=>1,'b'=>1,'c'=>3], (new PlacementNormalizer())->normalize(['a'=>1,'b'=>1,'c'=>2]));
}
public function testGapsAreClosed(): void {
    self::assertSame(['a'=>1,'b'=>2], (new PlacementNormalizer())->normalize(['a'=>1,'b'=>3]));
}
public function testEmptyInput(): void { self::assertSame([], (new PlacementNormalizer())->normalize([])); }

// PointsSchemeTest
public function testPointsForPlace(): void {
    $s = PointsScheme::fromArray([['place'=>1,'points'=>7],['place'=>2,'points'=>6]]);
    self::assertSame(7, $s->pointsForPlace(1));
    self::assertSame(0, $s->pointsForPlace(3));
}
public function testEmptySchemeGivesZero(): void { self::assertSame(0, PointsScheme::fromArray([])->pointsForPlace(1)); }
/** @dataProvider invalidRows */
public function testRejectsInvalid(array $rows): void { $this->expectException(InvalidPointsSchemeException::class); PointsScheme::fromArray($rows); }
// invalidRows: [[place 2 only]], [[1,7],[3,5]], [[1,-1]], [['place'=>1]] (missing points), [[1,'7']] (string)

// ResultCalculatorTest — spec example, scheme 7/6/5/4
public function testSpecTieExample(): void {
    $scheme = PointsScheme::fromArray([['place'=>1,'points'=>7],['place'=>2,'points'=>6],['place'=>3,'points'=>5],['place'=>4,'points'=>4]]);
    $r = (new ResultCalculator(new PlacementNormalizer()))->calculate($scheme, ['anna'=>2,'ben'=>2,'opa'=>3,'eva'=>1]);
    // expected (playerId, place, points): eva 1/7, anna 2/6, ben 2/6, opa 4/4
}
public function testPlaceBeyondSchemeGivesZero(): void { /* 5 players, scheme of 4 rows, last place → 0 points */ }
```

- [x] **Step 2:** Run unit tests → FAIL (classes missing).
- [x] **Step 3:** Implement the classes with the signatures above. `ResultCalculator` takes `PlacementNormalizer` via constructor; result list ordered by place, then playerId.
- [x] **Step 4: Verify** unit tests pass, PHPStan clean.

**Task 2 verification notes:**
- Implemented the five planned scoring classes and three scoring test classes; no persistence, routing, administration or DI changes.
- Used incremental RED/GREEN cycles: normalization and calculation tests first failed on missing classes; scheme validation tests then failed because invalid schemes were not rejected. Implementations were added after those failures.
- Full unit suite: 41 tests, 56 assertions, no warnings or deprecations, verified with randomized order and fixed seed 42 on PHP 8.4.20 / PHPUnit 11.5.58 in the Mac's DDEV container.
- PHPStan level 6: no errors for production code and the new scoring tests.
- Coverage includes competition-ranking ties, gaps, empty inputs and schemes, missing-place zero points, deterministic result ordering, readonly result fields, scheme/result snapshot independence and malformed scheme rows/types.
- Scheme input is validated as a list; places are strictly consecutive integers and points strictly non-negative integers. Extra row metadata is not retained in the exported canonical scheme.
- Independent source review of all eight new files: no security concerns or logic findings. The reviewer used the complete source supplied from Mac reads; actual execution was verified by the parent on the Mac because child tools lack remote-device routing.
- Reviewed changes against `/Users/torstenfreyda/.cache/hermes/family-games-task2-20261214-180401/before`. No git mutations. Task 3 has not been started.

---

### Task 3: Status rules and standings ranking

**Files:**
- Create: `src/Session/GameStatus.php` (enum), `src/Session/StatusRules.php`, `src/Standings/StandingRow.php`, `src/Standings/StandingsRanker.php`
- Test: `tests/Unit/Session/StatusRulesTest.php`, `tests/Unit/Standings/StandingsRankerTest.php`

**Interfaces:**
- Produces:
  - `enum GameStatus: string { PLANNED='planned'; RUNNING='running'; PLAYED='played' }`
  - `StatusRules::canMarkRunning(GameStatus $s): bool` — only `PLANNED`.
  - `StatusRules::canUnmarkRunning(GameStatus $s): bool` — only `RUNNING`.
  - `StatusRules::statusAfterSave(GameStatus $current, int $newResultCount): GameStatus` — `>0` → `PLAYED`; `0` and current `PLAYED` → `PLANNED`; `0` otherwise → `$current`.
  - `StandingRow` (readonly: `string $playerId`, `string $displayName`, `?string $mediaUrl`, `int $points`, `int $gamesPlayed`, `int $rank`)
  - `StandingsRanker::rank(array $rows): list<StandingRow>` — input `list<array{playerId:string, displayName:string, mediaUrl:?string, points:int, gamesPlayed:int}>`; sort points desc, then displayName asc (case-insensitive); equal points share rank, next rank skipped.

- [x] **Step 1: Write failing tests**

```php
public function testRunningTransitions(): void {
    self::assertTrue(StatusRules::canMarkRunning(GameStatus::PLANNED));
    self::assertFalse(StatusRules::canMarkRunning(GameStatus::PLAYED));
    self::assertFalse(StatusRules::canMarkRunning(GameStatus::RUNNING));
    self::assertTrue(StatusRules::canUnmarkRunning(GameStatus::RUNNING));
    self::assertFalse(StatusRules::canUnmarkRunning(GameStatus::PLANNED));
}
public function testStatusAfterSave(): void {
    self::assertSame(GameStatus::PLAYED, StatusRules::statusAfterSave(GameStatus::RUNNING, 3));
    self::assertSame(GameStatus::PLANNED, StatusRules::statusAfterSave(GameStatus::PLAYED, 0));
    self::assertSame(GameStatus::RUNNING, StatusRules::statusAfterSave(GameStatus::RUNNING, 0));
    self::assertSame(GameStatus::PLANNED, StatusRules::statusAfterSave(GameStatus::PLANNED, 0));
}
public function testTiesShareRank(): void {
    // Anna 13, Ben 12, Carl 12, Opa 6 → ranks 1, 2, 2, 4; Ben before Carl (name order)
}
public function testZeroPointPlayersAreListed(): void { /* row with 0 points keeps its place at the end */ }
```

- [x] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4: Verify** tests pass, PHPStan clean.

**Task 3 verification notes:**
- Added `Session/GameStatus`, `Session/StatusRules`, `Standings/StandingRow` and `Standings/StandingsRanker`, with two focused unit test classes. No database, routing, administration or DI changes.
- Incremental RED/GREEN cycles verified missing status classes, the missing save-status method and the missing ranker before implementation. A subsequent failing umlaut-ordering test demonstrated ASCII-only `strcasecmp` was insufficient; the implementation now compares explicit UTF-8 lowercase names.
- Status tests cover every running start/stop decision, exact persisted enum values and all three starting statuses with zero, one and multiple results. In particular, an empty save preserves `running`, while clearing a `played` game returns it to `planned`.
- Ranking tests cover shared and skipped ranks, leading ties, zero-point players, all-zero rankings, empty lists, case-insensitive ASCII/UTF-8 names, readonly result fields and unchanged player metadata/input. Ordering is case-insensitive Unicode string order, not locale-specific German collation.
- Full suite passed with 61 tests and 91 assertions, both randomized and seed 42, without warnings or deprecations, on PHP 8.4.20 / PHPUnit 11.5.58 in the Mac's DDEV container. `mb_strtolower` availability was verified there.
- PHPStan level 6 reports no errors for all production code and all unit tests.
- Independent source-only review of all six new files: no security concerns, logic findings or suggestions. Test and static-analysis execution was verified by the parent on the Mac.
- Reviewed scope against `/Users/torstenfreyda/.cache/hermes/family-games-task3-20261214-181412/before`; no git mutations. Task 4 has not been started.

---

### Task 4: Database schema and DAL entities

**Files:**
- Create: `src/Migration/Migration1797238800CreateFamilyGamesTables.php`
- Create (Definition/Entity/Collection each): `src/Core/Content/Player/`, `Game/`, `Session/`, `SessionGame/`, `Result/`; `src/Core/Content/Session/Aggregate/SessionPlayerDefinition.php` (`MappingEntityDefinition`)
- Modify: `src/Resources/config/services.xml` (tag each definition `shopware.entity.definition` with its `entity` name)

**Interfaces:**
- Produces entity names / repositories: `mucki_fg_player`, `mucki_fg_game`, `mucki_fg_session`, `mucki_fg_session_player`, `mucki_fg_session_game`, `mucki_fg_result` (repository ids `<entity>.repository`).
- Field names (storage → property):

| Entity | Fields | Associations |
|---|---|---|
| player | `last_name`→`lastName` (Required), `first_name`→`firstName` (Required), `nickname`, `birthday` (DateField), `media_id`→`mediaId`, `gender`, `active` (Bool, default true) | `media` ManyToOne(media), `sessions` ManyToMany via SessionPlayer, `results` OneToMany **RestrictDelete** |
| game | `name` (Required), `description` (LongText), `active`, `points_scheme`→`pointsScheme` (JsonField, Required, default `[]`) | `sessionGames` OneToMany **RestrictDelete** |
| session | `start_date`→`startDate` (DateField, Required), `title` | `players` ManyToMany (CascadeDelete on mapping), `sessionGames` OneToMany **CascadeDelete** |
| session_player | `session_id`, `player_id` (both PK + FK) | — |
| session_game | `session_id`, `game_id` (Required FKs), `status` (String 16, Required, default `planned`), `position` (Int, Required) | `session`, `game` ManyToOne; `results` OneToMany **CascadeDelete** |
| result | `session_game_id`, `player_id` (Required FKs), `place` (Int, Required), `points` (Int, Required) | `sessionGame`, `player` ManyToOne |

- Migration SQL (InnoDB, utf8mb4, `binary(16)` ids, `created_at datetime(3) NOT NULL`, `updated_at datetime(3) NULL`), foreign keys:
  - `mucki_fg_player.media_id` → `media.id` ON DELETE SET NULL
  - `mucki_fg_session_player` PK (`session_id`,`player_id`), both FKs ON DELETE CASCADE
  - `mucki_fg_session_game.session_id` CASCADE, `.game_id` RESTRICT; index (`session_id`,`position`)
  - `mucki_fg_result.session_game_id` CASCADE, `.player_id` RESTRICT; UNIQUE (`session_game_id`,`player_id`)
- **Tightening vs. spec (note it in CHANGELOG):** a game used in any session (even only planned) cannot be deleted — otherwise deleting the game would cascade into sessions. Deactivate instead.

- [x] **Step 1:** Write the migration and all definitions/entities/collections (pattern: `MuckiFacilityPlugin/src/Core/Content/BackupSchedule/*`, but without `WriteProtected` flags).
- [x] **Step 2: Verify schema**
  - `ddev exec bin/console plugin:install --activate FamilyGamesPlugin` (or `plugin:update` if installed) → success
  - `ddev exec bin/console dal:validate` → no errors for `mucki_fg_*`
  - `ddev mysql -e "SHOW CREATE TABLE mucki_fg_result\G"` shows the unique key and FKs above.
- [x] **Step 3: Verify** PHPStan clean, unit tests still pass.

**Task 4 verification notes:**
- Migration applied through `plugin:update`; all six repositories, tables, composite/unique keys and delete policies verified in DDEV. Added a media reverse association (`PlayerMediaExtension`) required by DAL validation.
- Unit tests: 70 tests, 373 assertions; PHPStan level 6 clean for source and unit tests. Integration suite: 11 tests, 40 assertions, including the final repository-registration and exact foreign-key-policy checks. Fixtures use transactions with complete nested rollback.
- `dal:validate`: no FamilyGames findings, unchanged pre-existing 169 errors in seven unrelated entities. Legacy `phpunit.xml` retains its existing schema deprecation; database tests are explicitly excluded there and opt-in through `phpunit.integration.xml`.
- Independent read-only Claude Code review on the Mac passed after correcting default-suite isolation and nested rollback. The stricter deletion policy is documented in CHANGELOG.md. No git mutations.


---

### Task 5: Session services and write guards

**Files:**
- Create: `src/Session/SessionGameService.php`, `src/Session/ParticipantService.php`, `src/Session/FamilyGamesException.php`, `src/Session/ResultLookup.php` (+ `ResultLookupInterface.php`), `src/Session/WriteGuardSubscriber.php`, `src/Standings/StandingsReader.php`
- Modify: `services.xml`
- Test: `tests/Unit/Session/SessionGameServiceTest.php`, `tests/Unit/Session/ParticipantServiceTest.php`, `tests/Unit/Session/WriteGuardSubscriberTest.php`

**Interfaces:**
- Consumes: Task 2 `ResultCalculator`, `PointsScheme`; Task 3 `StatusRules`, `GameStatus`, `StandingsRanker`; Task 4 repositories.
- Produces:
  - `FamilyGamesException extends \RuntimeException` with named constructors `notFound()`, `notParticipant(string $playerId)`, `invalidPlace(int $place, int $max)`, `transitionNotAllowed(string $from, string $action)`, `playerNotSelectable(string $playerId)`, `hasResults()`; message texts in German (shown in the frontend).
  - `SessionGameService::saveResult(string $sessionId, string $sessionGameId, array $placesByPlayerId, Context $context): void` — `$placesByPlayerId` is `array<string,int>` with only played players. Loads session game with `session.players` + `game`; not found or other session → `notFound()`; every key must be a participant (`notParticipant`), every place `1..count(participants)` (`invalidPlace`). Inside `Connection::transactional`: delete all results of the session game, create `ResultCalculator` output, update status via `StatusRules::statusAfterSave`.
  - `SessionGameService::markRunning(string $sessionId, string $sessionGameId, Context $context): void` / `unmarkRunning(...)` — `transitionNotAllowed` if `StatusRules` forbids.
  - `ParticipantService::addParticipant(string $sessionId, string $playerId, Context $context): void` — player must exist, be active, not yet participant (`playerNotSelectable`).
  - `ParticipantService::selectablePlayers(string $sessionId, Context $context): PlayerCollection` — active, not yet participants, sorted by display name.
  - `ResultLookupInterface`: `hasResultsForParticipant(string $sessionId, string $playerId): bool`, `hasResultsForSessionGame(string $sessionGameId): bool` (DBAL queries).
  - `WriteGuardSubscriber` on `PreWriteValidationEvent`: for `DeleteCommand` on `mucki_fg_session_player` / `mucki_fg_session_game` adds a violation (`FAMILY_GAMES_HAS_RESULTS`) if `ResultLookup` reports results; for Insert/Update on `mucki_fg_game` with `points_scheme` payload runs `PointsScheme::fromArray` and adds a violation on `InvalidPointsSchemeException`. Session deletion remains allowed: the DAL also emits cascade DeleteCommands, so child commands are exempt only when their parent session is deleted in the same batch.
  - `StandingsReader::forSession(string $sessionId, Context $context): list<StandingRow>` — all participants (0 if no points), sums over results of `played` session games of that session.
  - `StandingsReader::allTime(Context $context): list<StandingRow>` — players with ≥1 result plus active players without results; sums over all `played` session games; `gamesPlayed` = count of result rows. Sums via DBAL, names/media via player repository with `media` association; `displayName` = nickname if non-empty, else first name; `mediaUrl` = `$media->getUrl()`; ranked with `StandingsRanker`.

- [x] **Step 1: Write failing tests** (mock `EntityRepository` and `Connection`; `transactional` mock invokes the closure)

```php
testSaveCreatesResultsAndSetsPlayed()        // scheme 7/6/5/4, places anna 1, ben 2 → create called with points 7 and 6; status update 'played'
testSaveTwiceReplacesRows()                  // delete of existing result ids is issued before create on every save
testSaveRejectsSessionGameOfOtherSession()   // sessionGame.sessionId !== $sessionId → FamilyGamesException, no write
testSaveRejectsNonParticipant()
testSaveRejectsPlaceAboveParticipantCount()  // 3 participants, place 4 → exception
testInactiveParticipantCanReceiveResult()
testEmptySaveOnPlayedGameDeletesAndSetsPlanned()
testMarkRunningOnPlayedGameThrows()
testAddParticipantRejectsInactivePlayer()
testAddParticipantRejectsExistingParticipant()
testGuardBlocksParticipantDeletionWithResults()     // fake ResultLookup → violation added
testGuardAllowsParticipantDeletionWithoutResults()
testGuardRejectsInvalidPointsScheme()
```

- [x] **Step 2:** Run → FAIL. **Step 3:** Implement and register in `services.xml` (subscriber tagged `kernel.event_subscriber`). **Step 4: Verify** unit tests pass, PHPStan clean, `ddev exec bin/console cache:clear` succeeds (container compiles).

**Task 5 verification notes:**
- Implemented `SessionGameService`, `ParticipantService`, `FamilyGamesException`, `ResultLookupInterface`/`ResultLookup`, `WriteGuardSubscriber` and `StandingsReader`, with explicit XML service registration. Added `IdNormalizer` for strict UUID validation and `PlayerDisplayName` for shared display-name ordering.
- Result saves lock the session-game row, then current result rows, then current participant mappings inside the transaction. Participant membership and placement limits use a `FOR SHARE` current read, not a possibly stale outer-transaction DAL snapshot. Existing inactive participants can still receive results. The entire previous result set is replaced and status rules are respected.
- Participant additions serialize on the session row and recheck the mapping before insertion. Selection excludes inactive/existing participants and uses the display-name order.
- The guard validates storage JSON for every game Insert/Update command, including nested DAL writes, with `FAMILY_GAMES_INVALID_POINTS_SCHEME`. Individual participant/session-game deletions with results raise `FAMILY_GAMES_HAS_RESULTS`. The actual DAL emits cascade delete commands too; child commands are exempt only when their parent session is deleted in the same batch, keeping whole-session deletion valid.
- `ResultLookupInterface::findSessionIdOfSessionGame()` supports that cascade decision. Domain exceptions expose stable error codes through `getErrorCode()` for future consumers; user-facing messages are German.
- Standings count only played session games; session standings retain zero-point participants; all-time standings include active players and inactive players with result history. Names/media are loaded through DAL, sums through parameterized DBAL queries.
- Final parent-executed checks: unit suite 140 tests / 672 assertions; normal integration suite 21 tests / 93 assertions; explicit concurrency suite 2 tests / 18 assertions; PHPStan level 6 clean for source and all unit tests. `cache:clear` and targeted service-container inspection passed; `/admin` returns HTTP 200.
- Concurrency suite command: `ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html FAMILY_GAMES_CONCURRENCY_TEST=1 vendor/bin/phpunit --configuration=custom/static-plugins/FamilyGamesPlugin/phpunit.concurrency.xml`. It requires DDEV and explicit opt-in, is excluded from default suites, and uses only its own random committed fixtures with targeted cleanup.
- Real two-connection/process verification: NOWAIT and the actual second-save lock-timeout counter-probe confirm the lock; a waiting second save completes after the first commit and leaves only its own replacement rows. A separate stale-snapshot test confirms that a concurrently removed participant is rejected. Cleanup read-back found zero remaining concurrency players, games or sessions.
- Independent read-only Claude Code reviews passed the Task 5 contract and the current-read/concurrency follow-up. Suggestions about arbitrary administrative reassignment and corrupted legacy data remain outside this task; no Task 6 code was added.
- DAL validation remains at the known baseline of 169 errors in seven unrelated entities, with no FamilyGames findings. No git mutations. Reviewed against `/Users/torstenfreyda/.cache/hermes/family-games-task5-20261214-185143/before`. Task 6 has not been started.

---

### Task 6: Frontend — route scope, controller, templates

**Files:**
- Create: `src/Framework/Routing/FamilyGamesRouteScope.php`, `src/Frontend/SameOriginGuard.php`, `src/Controller/FrontendController.php`
- Create: `src/Resources/views/familygames/base.html.twig`, `index.html.twig`, `session.html.twig`, `result.html.twig`, `ranking.html.twig`
- Create (copied from the plugin's `images/` folder, see Step 0): `src/Resources/public/img/logo-wide.svg`, `favicon.svg`, `favicon-32.png`, `apple-touch-icon-180.png`, `podium-banner.png`
- Modify: `services.xml` (route scope tagged `shopware.route_scope`; controller `public="true"` with `setContainer` call), `routes.xml` (if deferred from Task 1)
- Test: `tests/Unit/Frontend/SameOriginGuardTest.php`

**Interfaces:**
- Consumes: Task 5 services and `StandingsReader`; repositories for session listing.
- Produces:
  - `FamilyGamesRouteScope extends AbstractRouteScope`: `ID = 'familygames'`, allowed path `familygames`, `isAllowed()` true (pattern: `custom/muckiware/master/Framework/Routing/AdministrationRouteScope.php`, but **not** `ApiContextRouteScopeDependant`).
  - `SameOriginGuard::isSameOrigin(Request $request): bool` — compares the exact normalized scheme/host/effective-port tuple with the request origin. A present invalid/foreign `Origin` never falls back to `Referer`; only when `Origin` is absent may an absolute same-origin `Referer` be used. Neither header → false.
  - Routes (all `defaults: ['_routeScope' => ['familygames'], 'auth_required' => false]`):

| Method | Path | Name | Behaviour |
|---|---|---|---|
| GET | `/familygames` | `familygames.index` | sessions newest first (`startDate` desc); sessions with a `running` game first |
| GET | `/familygames/ranking` | `familygames.ranking` | `StandingsReader::allTime` (rank, name, image, points, games played) |
| GET | `/familygames/session/{sessionId}` | `familygames.session` | standings, games by `position` with status, buttons; "Spieler hinzufügen" select with `selectablePlayers` |
| GET | `/familygames/session/{sessionId}/game/{sessionGameId}` | `familygames.result` | one row per participant, radio buttons `1..n` and `–`, current places preselected |
| POST | same | `familygames.result.save` | `places[<playerId>]` = `1..n` or empty → `saveResult` → 303 to session |
| POST | `/familygames/session/{sessionId}/game/{sessionGameId}/running` | `familygames.running` | `action=start|stop` → `markRunning`/`unmarkRunning` → 303 |
| POST | `/familygames/session/{sessionId}/participant` | `familygames.participant` | `playerId` → `addParticipant` → 303 |

  - Every POST: `SameOriginGuard` false → 403. `FamilyGamesException::notFound` → 404; other `FamilyGamesException` → re-render the page with the German message (status 422).
  - `Context::createCLIContext()` for DAL access.
- Branding (spec "Branding"): Shopware copies `src/Resources/public/` to `public/bundles/familygamesplugin/` on plugin install/update (`bin/console assets:install`). `base.html.twig` references `/bundles/familygamesplugin/img/...` via Twig `asset()`:
  - header: `<img src="…/logo-wide.svg" alt="Family Games">`, height ~48px, links to `/familygames`
  - `<link rel="icon" type="image/svg+xml" href="…/favicon.svg">`, `<link rel="icon" type="image/png" sizes="32x32" href="…/favicon-32.png">`, `<link rel="apple-touch-icon" href="…/apple-touch-icon-180.png">`, `<meta name="apple-mobile-web-app-title" content="Family Games">`
  - `ranking.html.twig`: `podium-banner.png` as full-width header image (`max-height` ~240px, `object-fit: cover`)
  - CSS custom properties: `--fg-brand-1: #3F58DE; --fg-brand-2: #4B33B8; --fg-text: #1E2447; --fg-accent: #FF5D5D; --fg-highlight: #FFB627`; light background; primary buttons and selected placement buttons use the brand gradient; rank 1 highlighted with `--fg-highlight`.
- Templates: `@FamilyGamesPlugin/familygames/*.html.twig` via Shopware `TemplateFinderInterface::find()` (as in `AdministrationController::index`). CSS inline in `base.html.twig`; tap targets ≥ 44px; radio buttons rendered as large buttons via `input:checked + label`; no JavaScript. German texts: "Spieleabende", "Ewige Tabelle", "Ergebnis eintragen", "Korrigieren", "Läuft", "Gespielt", "Geplant", "Spieler hinzufügen", "Speichern", "hat nicht mitgespielt".

- [x] **Step 0: Copy brand assets** into `src/Resources/public/img/` (only these five files; the zip and the other sizes stay in `images/`):

```bash
cd custom/static-plugins/FamilyGamesPlugin
TMP=$(mktemp -d) && unzip -q images/FamilyGames-Logo-Kit.zip -d "$TMP"
mkdir -p src/Resources/public/img
cp "$TMP/familygames/svg/familygames-logo-wide-light.svg"        src/Resources/public/img/logo-wide.svg
cp "$TMP/familygames/svg/familygames-mark-favicon.svg"           src/Resources/public/img/favicon.svg
cp "$TMP/familygames/png/familygames-mark-favicon-32x32.png"     src/Resources/public/img/favicon-32.png
cp "$TMP/familygames/png/familygames-mark-square-180x180.png"    src/Resources/public/img/apple-touch-icon-180.png
cp images/concept-b-podium-banner-1024x576.png                    src/Resources/public/img/podium-banner.png
rm -rf "$TMP"
```

- [x] **Step 1:** Write `SameOriginGuardTest` (matching Origin → true; foreign Origin → false; no Origin + matching Referer → true; neither → false). Run → FAIL. Implement → PASS.
- [x] **Step 2:** Implement route scope, controller, templates; `ddev exec bin/console cache:clear`.
- [x] **Step 3: Verify** with a test session created via `ddev mysql` or the admin API (2 players, 1 game with scheme 7/6, 1 session):
  - `curl -sk -o /dev/null -w '%{http_code}' https://muckidirve.ddev.site/familygames` → `200`; same for session, result and ranking pages.
  - `curl -sk -X POST -H 'Origin: https://muckidirve.ddev.site' -d 'places[<p1>]=1&places[<p2>]=2' .../result` → `303`; session page then shows 7 and 6 points, game "Gespielt".
  - Same POST without `Origin`/`Referer` → `403`.
  - `/api/_info/version` without token still → `401` (API not opened).
  - After `ddev exec bin/console assets:install`: `curl -sk -o /dev/null -w '%{http_code}' https://muckidirve.ddev.site/bundles/familygamesplugin/img/logo-wide.svg` → `200` (same for the other four files); the page HTML contains the favicon and `apple-touch-icon` links.
  - Open `/familygames` in the browser at iPad width (Playwright `browser_resize` 820×1180) and confirm the result page is usable without zooming; take screenshots of the start page and the ranking page to check logo, podium banner and colours.
- [x] **Step 4: Verify** unit tests pass, PHPStan clean.

**Task 6 verification notes:**
- Implemented all seven routes under the dedicated `familygames` scope, the public controller, `SameOriginGuard`, five Twig templates and explicit DI. Read-only `FrontendPageLoader` and `FrontendRenderer` keep DAL loading and TemplateFinder/Twig rendering separate from POST handling. No Storefront/Checkout dependency, JavaScript application bundle or Task 7 code was added.
- Strengthened the original host-only guard to compare scheme, case-insensitive hostname and effective port. Present invalid/null/foreign/multiple Origin values never fall back to Referer; only an absent Origin permits an absolute same-origin Referer. Trusted proxies and global API authentication were not broadened.
- Copied exactly the five planned assets; SHA-256 comparison confirmed byte identity with the original ZIP entries/banner. `assets:install` succeeded and all asset URLs returned 200 with the expected content types.
- Final independently executed gates: unit suite 201 tests / 832 assertions; normal integration 21 / 93; explicit HTTP suite 6 / 253; explicit concurrency suite 2 / 18; PHPStan level 6 clean for source and all unit tests. All five Twig templates lint successfully. Cache build and targeted controller-container inspection passed.
- Real HTTP coverage confirms GET 200, successful POST 303 with exact 7/6-point rows and played status, foreign/missing-origin 403 without writes, wrong-session/malformed identifiers 404, malformed forms/domain errors 422, escaped stored XSS payloads, native start/stop/participant actions and Admin API 401 without a token.
- Added a regression for out-of-range submitted placements: after a 422, an invalid choice visibly selects the explicit did-not-play option while valid choices remain selected. HTTP tests use narrowly owned committed UUID fixtures, require DDEV plus `FAMILY_GAMES_HTTP_TEST=1`, are excluded from default suites and verify cleanup.
- Native Chrome 158 on the Mac was tested at 820×1180 and 390×844 through a local dedicated headless/CDP process. No horizontal overflow, broken images or application script tags were found; interactive targets were at least 44 px. Actual radio clicks and native form submission stored Anna 7 / Ben 6 and showed `Gespielt`.
- Five screenshots plus a machine-readable browser report are in `var/qa/task6-screenshots/`: `ipad-index.png`, `ipad-result.png`, `ipad-session-saved.png`, `ipad-ranking.png`, `mobile-result.png`, `browser-report.json`. Visual review found no blocking issue; the tight index heading/card gap was corrected to 20 px and verified by a failing-then-passing browser check. The original podium image remains unmodified.
- Independent read-only Claude Code security/logic review passed. Rendering remains login-free by design and intended for the trusted deployment environment. Temporary HTTP/browser fixtures were removed and read-back showed zero remaining owned rows.
- Baseline DAL findings remain 169 errors in seven unrelated entities, with no FamilyGames findings. No git mutations. Reviewed against `/Users/torstenfreyda/.cache/hermes/family-games-task6-20261215-075530/before`. Task 7 has not been started.

---

### Task 7: Admin module — players and games

**Files:**
- Create under `src/Resources/app/administration/src/`: `main.js`; `module/mucki-fg-family-games/index.js`, `acl/index.js`, `snippet/de-DE.json`, `snippet/en-GB.json`, `helper/points-scheme.js`, `page/mucki-fg-index/` (tabs Players | Games | Sessions), `page/mucki-fg-player-list/`, `page/mucki-fg-player-detail/`, `page/mucki-fg-game-list/`, `page/mucki-fg-game-detail/`, `component/mucki-fg-points-scheme-editor/`
- Test: `tests/administration/points-scheme.test.mjs`

**Interfaces:**
- Produces:
  - Module `mucki-fg-family-games` (type `plugin`, `settingsItem` group `plugins`, like `muwa-backup-repository`), routes `index` (`:tab?`), `player.create`, `player.detail` (`player/:id`), `game.create`, `game.detail` (`game/:id`), and (Task 8) `session.create`, `session.detail`.
  - ACL key `mucki_fg`, roles viewer/editor/creator/deleter covering all six `mucki_fg_*` entities plus `media:read` (viewer) and `media:create`/`media_folder:read` (editor/creator).
  - `helper/points-scheme.js` exports `renumber(rows)`, `addRow(rows)` (new place n+1, points = max(0, last.points − 1), first row 1/1), `removeRow(rows, index)` (then renumber), `isValid(rows)` (places 1..n, points integer ≥ 0) — all pure, return new arrays.
- Player detail: last name, first name, nickname, birthday (date field), gender select (`female`/`male`/`diverse`, labels from snippets), active switch, image via media upload + preview (pattern from any SW media field; upload tag `mucki-fg-player-media`). List columns: image, display name, last name, birthday, active.
- Game detail: name, description (textarea), active switch, `mucki-fg-points-scheme-editor` (rows place | points, add/remove). Save disabled while `!isValid`. Server-side `WriteGuardSubscriber` errors shown as notification.
- Deleting a player/game with restrict violation → show the DAL error as notification (snippet "Cannot delete — deactivate instead").

- [x] **Step 1:** Write `points-scheme.test.mjs` (`renumber([{place:3,points:5},{place:7,points:2}])` → places 1,2; `addRow([])` → `[{place:1,points:1}]`; `addRow([{place:1,points:7}])` adds `{place:2,points:6}`; `removeRow` of middle row renumbers; `isValid` false for negative/non-integer points). Run `node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs` → FAIL. Implement helper → PASS.
- [x] **Step 2:** Implement module, pages, component, ACL, snippets.
- [ ] **Step 3: Verify** `bin/build-administration.sh` succeeds; in the admin (`https://muckidirve.ddev.site/admin`): create a player with image, a game with scheme 7/6/5/4, edit, deactivate; deleting a game used in a session shows the error notification.

**Task 7 implementation and verification notes (manual acceptance still pending):**
- Implemented the Settings → Plugins module, player/game list and detail pages, immutable points-scheme editor, ACL mappings and German/English snippets. The sessions tab is only a placeholder; no Task 8 implementation was started.
- Node tests: 26 passing, including pure points/error helpers, actual component-option tests for creator/editor/viewer save/upload controls, immutable editor emissions and date formatting. Helper functionality was developed with RED/GREEN cycles.
- The independent review found a birthday-list formatting error: the core date filter adds user timezone and time. Fixed the computed wrapper to force UTC and suppress hour/minute; regression tests first reproduced the Berlin time suffix and Los Angeles previous-day error. Follow-up review passed the fix.
- Parent independently rebuilt administration after the fix, synchronized Mutagen and confirmed generated FamilyGames bundle markers. The build and asset installation succeeded. Existing build output warns about APP_URL/dev mode, old caniuse-lite data and a large FroshTools chunk; these did not fail the production build.
- Final regression gates: PHP unit 201 tests / 832 assertions; integration 21 / 93; HTTP 6 / 253; concurrency 2 / 18; PHPStan level 6 clean for source and all PHP unit tests; cache build succeeded.
- Actual authenticated admin QA: module visible under Settings/Plugins; player form requires names and enables Save after they are supplied; game created through the UI with exactly 7/6/5/4 (database read-back), edited/deactivated and verified inactive. Deleting that game after linking it to a narrowly owned temporary session showed the localized deactivate-instead notification with DAL conflict detail and preserved the game.
- The owned game/session/session-game QA rows were subsequently removed with exact UUID-scoped cleanup; read-back found zero remaining rows. No persisted QA player was created. No temporary users/roles or authentication bypasses were introduced.
- **Outstanding acceptance:** creating/saving a player with an actual uploaded image, choosing the birthday in the widget, and checking the saved preview/list. The preview automation cannot operate the native file chooser here, and the computer-use daemon is unavailable. The user was asked to select the date and image; that manual step has not been confirmed. Step 3 intentionally remains unchecked. ACL states were tested on the real component options, not by logging in as separate role users.
- The authenticated preview is open at the player-create form. No git mutations. Reviewed against `/Users/torstenfreyda/.cache/hermes/family-games-task7-20261215-083452/before`.

---

### Task 8: Admin module — sessions

**Files:**
- Create: `page/mucki-fg-session-list/`, `page/mucki-fg-session-detail/`, `component/mucki-fg-session-games/` in the same module; snippets extended
- Modify: `module/mucki-fg-family-games/index.js` (routes `session.create`, `session.detail`)

**Interfaces:**
- Consumes: Task 4 entities, Task 5 `WriteGuardSubscriber` violations.
- Session list: start date, title, number of participants, number of games, sorted by start date desc.
- Session detail:
  - start date (required), title.
  - participants: `sw-entity-multi-select` on association `players`, criteria `active = true`; removing a participant with results → guard violation shown as notification, selection restored by reloading.
  - games (`mucki-fg-session-games`): add via entity single select (criteria `active = true`) → new `mucki_fg_session_game` with `status: 'planned'`, `position: max + 1`; same game may be added repeatedly; up/down buttons swap `position`; remove button disabled when the session game has results (load with `results` association limited to 1, or aggregation); status shown read-only.
  - delete session: confirm modal ("Löscht auch alle Ergebnisse dieser Session") → repository delete (DB cascade removes games/results).

- [ ] **Step 1:** Implement pages and component.
- [ ] **Step 2: Verify** `bin/build-administration.sh` succeeds; in the admin create a session with 3 players and 2 games (one twice), reorder; enter a result in the frontend; back in the admin the remove button for that game is disabled and removing a participant with results shows the error; deleting the session removes it from `/familygames`.

---

### Task 9: Documentation and release metadata

**Files:**
- Modify: `README.md` (features, frontend URL `/familygames`, admin location, home-network-only note), `CHANGELOG.md` (`[0.1.0]` entries incl. the "games used in a session cannot be deleted" tightening), `CLAUDE.md` (purpose, structure, services, route scope, test commands), `composer.json` version `v0.1.0` unchanged unless the user decides otherwise.

- [x] **Step 1:** Update the docs.
- [x] **Step 2: Verify** full run: unit tests, node tests, PHPStan, `bin/build-administration.sh`, and the Task 6 curl checks all pass.

**Task 9 implementation and verification notes:**
- Updated `README.md`, `CHANGELOG.md` and `CLAUDE.md` against the installed source: features, administration entry, public routes, services, data/deletion rules, deployment boundary and executable verification commands.
- Deliberate metadata deviation: `composer.json` already contains `v1.0.0`, not the plan's `v0.1.0`. It was left unchanged. New functionality stays under `Unreleased`; the historical `0.1.0` heading is preserved, not treated as a new release. No tag or release was created.
- Corrected the scaffold documentation: `FamilyGamesPlugin.config.active` is not consulted by the Family Games features; uninstall does not drop the game tables or remove uploaded media. The setting is not an access-control mechanism.
- Full run on the Mac/DDEV: Node **58 tests**, PHP unit **201 tests / 832 assertions**, integration **21 / 93**, HTTP **6 / 253**, concurrency **2 / 18**; all passed. PHPStan level 6 passed for source and unit tests. Administration build, asset synchronization and cache clearing succeeded.
- Real curl checks with normal local TLS verification returned `/familygames` **200**, `/familygames/ranking` **200**, unauthenticated `/api/mucki-fg-player` **401**. The opted-in HTTP suite also exercised fixture-backed forms, writes, validation and cross-origin rejection and removed its owned fixtures.
- Existing non-fatal build warnings remain: missing APP_URL for development mode, old caniuse data and a large third-party chunk. Node emits a module-type warning for the installed core TS imports. No unrelated configuration/package changes were made to suppress them.
- Task 9 does **not** close Task 7/8 manual acceptance gaps. Actual image/birthday save, the final post-fix participant guard notification/restoration, whole-session deletion in the UI and targeted Task 8 UI-fixture cleanup remain pending as documented in the README/developer guide.
- Task 9 scope: documentation/plan only; no application-code changes or Git commands. Baseline snapshot: `/Users/torstenfreyda/.cache/hermes/family-games-task9-20261215-134121/before`.

