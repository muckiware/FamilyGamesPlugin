# Changelog

The Composer package version is currently `v1.0.0`. The historical `0.1.0` heading below is retained as recorded; it is not the package's current version. New functionality remains unreleased until an explicit release/version decision.

## [Unreleased]

### Added
- Family Games DAL entities and database tables for players, games, sessions, participants, session games and results.
- Administration module under Settings → Plugins → FamilyGames, with player images, game points schemes and session management including repeated games and editable order.
- Viewer, editor, creator and deleter administration privileges, with German and English snippets.
- Login-free `/familygames` frontend for session lists, result entry/correction, running status and participant additions, plus `/familygames/ranking` for all-time standings.
- Server-rendered, tablet-friendly pages and Family Games branding without a Storefront dependency.
- Competition ranking with shared/skipped places, stored result points and session/all-time standings.
- Same-origin checks for frontend writes, participant and session-game ownership validation, transactional result replacement and concurrency protection.
- Unit, administration component/repository, database integration, HTTP and concurrency regression tests.

### Changed
- Games referenced by any session cannot be deleted, even if they have no results yet. Deactivate them instead to preserve the session's game history.
- Players with results cannot be deleted. Participants and individual session games with results cannot be removed; deleting a complete session removes its participant mappings, session games and results, but keeps player and game master data.
- Inactive players/games are excluded from new selections without discarding existing session participants or result history.

### Fixed
- Date-only player/session list formatting uses UTC without a time component to avoid displaying the previous day in negative UTC offsets.
- Session saves use the supported Sync API so participant deletion guard errors survive the installed administration repository's REST deletion error-handler defect. A regression test exercises the actual installed repository classes; final post-fix UI acceptance remains outstanding.

### Security
- The public frontend is intended for a trusted home network only. Its same-origin guard is not authentication; do not expose personal data or write actions to the Internet.

## [0.1.0] - 2026-12-14

### Added
- Plugin skeleton with install, update and uninstall logic
- Activation switch in the plugin settings (scaffold setting; not consulted by the Family Games features)
- `ConfigPath` enum holding all configuration keys (`Core/ConfigPath.php`)
- `SettingsInterface` as contract for the settings service
- `Settings` service implementing `SettingsInterface`, reads configuration via `ConfigPath`
- `CustomFieldInstaller` for JSON-based custom field sets
