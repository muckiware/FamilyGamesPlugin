# Muckiware FamilyGames Plugin

Family game nights for Muckidrive: manage players, games and sessions in the administration, then enter placements and view standings in a login-free, server-rendered frontend. No Checkout or Storefront is required.

## Features

- Players with names, optional nickname, birthday, gender, image and active flag.
- Games with description, active flag and an editable points scheme.
- Sessions with a required start date, optional title, participants and ordered games. The same game may occur more than once.
- Game statuses **Geplant**, **Läuft** and **Gespielt**; result entry and correction in the frontend.
- Competition ranking: ties share a place and skip subsequent places (for example `1, 2, 2, 4`). Placement gaps are normalized before points are assigned.
- Points are stored with each result. Changing a game's scheme does not retroactively change existing results; saving the result again recalculates it.
- Session standings include all participants, including those with zero points. The all-time table includes active players and inactive players with result history. Only played games count.
- German administration/frontend, English administration snippets, tablet-friendly result forms and Family Games branding.
- Administration ACL roles for viewing, editing, creating and deleting.

## Security and intended deployment

**Use only on a trusted home network. Do not expose `/familygames` to the public Internet.** The frontend deliberately has no login: anyone who can reach it can read player/session data, enter or correct results, change running status and add active participants. Names and images may contain personal data.

POST requests require a matching `Origin`, or matching `Referer` if `Origin` is absent. This is a cross-origin request guard, **not authentication or authorization**. Non-browser clients can supply these headers. The normal Admin API remains authenticated; administration roles do not restrict the public frontend.

## Requirements and version metadata

| Item | Declared requirement / verification |
|---|---|
| Package | `muckiware/family-games-plugin` |
| Plugin | `FamilyGamesPlugin` |
| Shopware Core | `~6.7.6` (from `composer.json`), used in Muckidrive without commerce services |
| PHP | `~8.3.0 \|\| ~8.4.0 \|\| ~8.5.0` |
| Verified local environment | Shopware Core `v6.7.17.0`, PHP `8.4.20`, PHPUnit `11.5.58`, Node `v24.17.0` |
| License | MIT |

Declared compatibility is not a test matrix for every allowed PHP/Core version. The package version remains **`v1.0.0`**. The historical `0.1.0` changelog heading and the implementation plan do not change Composer metadata; new work is recorded under `Unreleased` pending a release decision.

## Installation and update

The plugin is already installed in the local development project. The following lifecycle examples are for an installation/update workflow, **not commands to run again for routine testing**. Back up the database before installing migrations or updating an existing deployment.

Run from the Muckidrive project root. On this Mac use `/opt/homebrew/bin/ddev`; the executable named `ddev` elsewhere on `PATH` may be older.

```bash
/opt/homebrew/bin/ddev exec env MUCKIWARE_ROOT=/var/www/html bin/console plugin:refresh
/opt/homebrew/bin/ddev exec env MUCKIWARE_ROOT=/var/www/html bin/console plugin:install --activate FamilyGamesPlugin
# Existing installation, when deploying an update:
/opt/homebrew/bin/ddev exec env MUCKIWARE_ROOT=/var/www/html bin/console plugin:update FamilyGamesPlugin
```

Then build the administration, synchronize generated assets and clear the cache:

```bash
/opt/homebrew/bin/ddev mutagen sync
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html bin/build-administration.sh
/opt/homebrew/bin/ddev mutagen sync
/opt/homebrew/bin/ddev exec env XDEBUG_MODE=off MUCKIWARE_ROOT=/var/www/html bin/console cache:clear -n
```

The local site is **`https://muckidirve.ddev.site`** (the spelling is intentional).

## Usage

1. Open **Einstellungen → Plugins → FamilyGames** in the administration.
2. Create players and games; define game points by consecutive places starting at 1. Points must be non-negative integers; an empty scheme is valid and awards zero points.
3. Create a Spieleabend, choose its date and participants, add games and set their order, then save.
4. Open `/familygames`, select the session and enter placements. An unplayed participant receives no result. Results can be corrected later.
5. Open `/familygames/ranking` for the all-time table.

Only active players/games are offered for new selections. Already assigned inactive participants remain in the session and can still receive results.

### Deletion and history

- A game used by **any session** cannot be deleted, even while still planned and without results. Deactivate it instead.
- A player with results cannot be deleted.
- A participant with results cannot be removed from that session; a session game with results cannot be removed individually.
- Deleting a complete session removes its participant mappings, session games and results. Player and game master data remain. The administration asks for confirmation because this operation destroys session history.

### Configuration limitation

The scaffold still provides `FamilyGamesPlugin.config.active` (default `false`) in plugin configuration. **The Family Games controller and administration do not consult this setting.** It is not a functional access switch or security control. Use Shopware's plugin lifecycle and network restrictions for deployment control; do not rely on this legacy switch to hide data.

### Uninstallation

The current uninstall handler removes the scaffold's custom-field sets unless user data is retained. It does **not** drop the `mucki_fg_*` tables or implement deletion of uploaded media. Do not assume uninstall erases player data; back up first and arrange a separate, reviewed data-retention/deletion procedure if needed. No destructive uninstall is part of the verification workflow.

## Development and verification

See [CLAUDE.md](CLAUDE.md) for architecture, routes and exact test commands. PHP tests run inside DDEV; administration tests run with Node 24 on the Mac. HTTP and concurrency suites require explicit opt-in and create committed, randomly identified fixtures before targeted cleanup.

Known acceptance gaps from the implementation work remain separate from automated test success: the actual player image upload/birthday save flow (Task 7), and the final post-fix participant-guard/session-deletion UI checks (Task 8). Do not treat this documentation update as confirmation that those checks passed. Temporary Task 8 UI fixtures may still exist until that acceptance run is completed.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).
