# FamilyGames — design

Date: 2026-12-14
Plugin: `muckiware/family-games-plugin` (`FamilyGamesPlugin\`), skeleton in `custom/static-plugins/FamilyGamesPlugin`
Platform: Muckidrive (Shopware Core ~6.7.6, installed 6.7.17, without Checkout, Storefront and SalesChannels)

## Intent

The family plays games together on game nights and wants to keep score. Each game awards points by
placement according to a freely configurable scheme (e.g. 1st = 7, 2nd = 6, …). Points add up per
player within a game night (session) and across all sessions (all-time ranking).

Master data (players, games, sessions) is maintained in the Muckidrive administration. During and after
a game night, **any family member** enters and corrects results on an iPad or a computer in a simple web
frontend **without logging in**, and everyone sees the current standings there.

## Goals

- Admin: manage players, games (incl. points scheme) and sessions.
- Frontend (no login, touch-friendly, iPad + desktop):
  - list of sessions,
  - session view with standings and the session's games with status,
  - enter and correct placements per game,
  - add existing active players as participants of a session,
  - all-time ranking over all sessions.
- Points are computed from the game's scheme with the agreed tie rule and summed per player.

## Non-goals

- Login, user accounts or per-player permissions in the frontend.
- Protection of the frontend against access from the internet (runs in the home network only — see
  "Later").
- Live updates between devices (a reload shows other devices' changes).
- Maintaining master data (players, games, sessions) in the frontend. Exception: adding an existing
  active player as participant to a session (see Frontend).
- Statistics beyond the totals (charts, per-game history, win rates).

## Anti-goals (failure even if it technically works)

- Changing a game's points scheme silently changes past results or totals.
- A correction leaves a game with points that no longer match its placements.
- Entering a result on the iPad needs more than a few taps or requires zooming/typing.
- Deleting a player or game destroys historical results.

## Constraints

- Muckidrive has **no Shopware Storefront** (`config/bundles.php`); the frontend must be built inside the
  plugin. Available: Symfony `TwigBundle`, Symfony UX `TwigComponentBundle`, `PentatrionViteBundle`.
- Existing route scopes: `api`, `store-api`, `administration` (`custom/muckiware/master/Framework/Routing/AdministrationRouteScope.php`).
  None fits a public, session-less HTML frontend.
- Plugin conventions follow `MuckiFacilityPlugin` / `MuckiSafePlugin`: DAL entities under
  `src/Core/Content/<Entity>/` (Definition, Entity, Collection), migrations in `src/Migration/`,
  services in `services.xml` (XML, no attributes), routes via `src/Resources/config/routes.xml`
  importing `Controller/*Controller.php`, admin modules under
  `src/Resources/app/administration/src/module/`.
- All code, comments and docs in English. Table prefix `mucki_fg_`, admin component prefix `mucki-fg-`.
- Player images use the Shopware media entity (Content bundle is loaded).

## Approaches considered (frontend)

| Approach | Trade-off |
|---|---|
| **A) Server-rendered Twig pages** — plugin controllers render Twig templates; plain HTML forms plus a little vanilla JS for tapping placements | No build step, little code, robust on iPad, easy to maintain. Full page reload after save; other devices see changes on reload. |
| B) Vue SPA (Vite) + plugin JSON API | Smoother, live updates easy. Roughly twice the code (API + frontend build + two layers to test); too heavy for four pages. |
| Shopware Storefront | Not possible — disabled in Muckidrive. |
| Everything in the admin | Requires a login for everyone — rejected. |

**Chosen: A.** Four pages, few concurrent users, home network. Parts can later be enhanced with JS
without starting over.

## Decisions

### Data model

| Entity (table) | Fields |
|---|---|
| `mucki_fg_player` | id, `last_name`, `first_name`, `nickname` (nullable, *my call*: frontend shows `nickname`, otherwise `first_name`, e.g. "Opa"), `birthday` (date, nullable), `media_id` (FK media, nullable), `gender` (`female` / `male` / `diverse`, nullable), `active` (bool, default true), timestamps |
| `mucki_fg_game` | id, `name`, `description` (long text, nullable), `active` (bool, default true), `points_scheme` (JSON, see below), timestamps |
| `mucki_fg_session` | id, `start_date` (date), `title` (nullable), timestamps |
| `mucki_fg_session_player` | mapping session ↔ player (participants of the session) |
| `mucki_fg_session_game` | id, `session_id`, `game_id`, `status` (`planned` / `running` / `played`), `position` (int, order in the session), timestamps |
| `mucki_fg_result` | id, `session_game_id`, `player_id`, `place` (int ≥ 1), `points` (int, stored at entry time), timestamps; unique (`session_game_id`, `player_id`) |

- `points_scheme` is an ordered list `[{"place": 1, "points": 7}, {"place": 2, "points": 6}, …]`.
  Places must be contiguous from 1; points are integers ≥ 0. Edited in the admin as a list of rows.
- `mucki_fg_session_game` has its own id, so **the same game can appear several times in a session**
  (e.g. two rounds of Uno). *(my call)*
- The "result table" of a session is **not a stored table** but computed: `SUM(result.points)` grouped by
  player over the session's games with status `played`. The all-time ranking is the same sum over all
  sessions. *(my call — avoids totals drifting out of sync with results)*

### Points rules

- **Snapshot:** points are computed when a result is saved and stored in `mucki_fg_result.points`.
  Changing a game's scheme later does not change existing results. A result is recomputed only when that
  game's result is corrected (then the current scheme applies).
- **Ties (agreed):** same place, same points, next place is skipped (standard competition ranking
  1, 2, 2, 4). Example with scheme 7/6/5/4: two players in 2nd get 6 each, the next player is 4th and
  gets 4. *(my call)* The entered places are treated as an **order** and normalized on save to
  standard competition ranking: place = 1 + number of players with a strictly better entered place.
  So entering 1, 1, 2 is stored as 1, 1, 3, and gaps (1, 3) become 1, 2. The user never gets an error
  for a "wrong" tie combination; points are then looked up by the normalized place. The normalization is
  a pure function with unit tests.
- **Place without scheme entry** (more players than scheme rows): 0 points.
- **Not every player plays every game:** only players with an entered place get a result row; players
  who sat out get nothing for that game (counts as 0).
- Only games with status `played` count towards totals.

### Status

- `planned` is the default when a game is added to a session.
- `running` is set manually in the frontend; display only ("what are we playing right now").
- Saving a result sets the game to `played`. A correction keeps `played`.
- Removing all placements of a game (correction to "nobody played") sets it back to `planned`. *(my call)*
- Allowed transitions *(my call)*: `planned → running`, `running → planned` (undo), `planned/running →
  played` (only by saving a result), `played → planned` (only by removing all placements). A `played`
  game can **not** be set to `running`, so points never disappear from totals by an accidental tap.
  Several games may be `running` at the same time.

### Active / inactive

- Inactive players and games cannot be selected for new sessions or added to existing ones in the
  admin.
- They stay visible in past sessions, in results and in the all-time ranking.

### Deletion *(my call)*

- Players and games that have results cannot be deleted (DAL restrict-delete); deactivate them
  instead. Without results they can be deleted.
- Deleting a session deletes its session games and results (cascade) after an admin confirmation.
- Removing a participant from a session in the admin is blocked while that player has results in the
  session.

### Administration

Three admin modules (listing + detail), following the `muwa-*` module pattern of `MuckiFacilityPlugin`:

- **Players:** fields above, image via media upload/selection.
- **Games:** fields above, points scheme as an editable row list (place → points; add/remove rows,
  places renumbered automatically).
- **Sessions:** start date, optional title, participants (multi-select of active players), games
  (add active games, reorder, remove; a game with results cannot be removed — correct it in the
  frontend first). Session games can also be added several times.

ACL privileges for the three modules (viewer/editor/creator/deleter) as in the existing plugins.

### Frontend

Public HTML pages under the prefix `/familygames` (served by the plugin, no login). Responsive,
touch-friendly (large tap targets, works in iPad Safari and desktop browsers). Language: German UI
texts via Twig translations or plain templates. *(my call: German texts, since the users are the
family; code stays English)*

1. **`/familygames`** — sessions, newest first; a session with a `running` game is highlighted at the
   top. Link to the all-time ranking.
2. **`/familygames/session/{id}`** — session title/date, standings (rank, player image/name, points;
   ties share a rank), the session's games in `position` order with status and per game a button
   "Enter result" / "Correct", plus a button to mark a game as `running` (and to undo it).
   **Add participant (agreed):** an action "Add player" offers the active players that are not yet
   participants of the session; choosing one adds them to `mucki_fg_session_player`. No new players
   can be created here, and participants cannot be removed in the frontend (removal stays in the
   admin, blocked while the player has results).
3. **`/familygames/session/{id}/game/{sessionGameId}`** — result entry: one row per session
   participant, tap a place (1…n, where n = number of participants) or "–" (did not play). Existing
   placements are preselected for corrections. Save → compute points → status `played` → back to the
   session view.
4. **`/familygames/ranking`** — all-time ranking: total points per player over all `played` games of
   all sessions, plus number of games played. *(my call: include number of games played)*

**Branding (agreed):** the frontend uses the images in the plugin's `images/` folder.

- From `images/FamilyGames-Logo-Kit.zip`: the wide logo for light backgrounds
  (`svg/familygames-logo-wide-light.svg`) in the page header, the favicon (`svg/familygames-mark-favicon.svg`
  + `png/familygames-mark-favicon-32x32.png`) and the iPad home-screen icon
  (`png/familygames-mark-square-180x180.png`).
- From the podium motif: `images/concept-b-podium-banner-1024x576.png` as the header image on the all-time
  ranking page.
- Page colours from the logo kit: brand gradient `#3F58DE → #4B33B8`, text `#1E2447`, accent `#FF5D5D`,
  star/highlight `#FFB627`; light page background.

Sketch of result entry:

```
Result: Uno
Anna  [1][2][3][4][–]
Ben   [1][2][3][4][–]
Opa   [1][2][3][4][–]
            [Save]
```

Validation on save: place values are integers between 1 and the number of participants; players must
be participants of the session; at least one place for a game to become `played`.

Saving a result replaces all result rows of that session game in one transaction.

### Later (not now)

- Secret per-session link (`/familygames/s/{token}`) with QR code, if Muckidrive is ever exposed to the
  internet. The data model needs no change for this (a token column on the session).

## Left to the builder

- How the public routes pass Shopware's routing (`_routeScope`): a dedicated route scope for the plugin
  (like `AdministrationRouteScope`) or another mechanism that works on Muckidrive — must be verified
  against `RouteScopeListener`, and must not open the API/admin.
- CSRF protection for the frontend forms (Symfony CSRF if available, otherwise a simple per-form token);
  how the frontend obtains a DAL `Context` without a user.
- Delivery of CSS/JS for the frontend (inline/static asset in the plugin vs. Vite) — no build step
  preferred.
- Whether `TwigComponent` is used for repeated fragments (standings table, game row).
- Exact admin component structure, snippets, ACL keys; migration class names; indexes.
- Test split (unit tests for the points/tie calculation and validation, integration tests where the
  TestBootstrapper allows).
