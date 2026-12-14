# Changelog

## [Unreleased]

### Added
- Family Games DAL entities and database tables for players, games, sessions, participants, session games and results.

### Changed
- Games referenced by any session cannot be deleted, even if they have no results yet. Deactivate them instead to preserve the session's game history.
- Players with results cannot be deleted; deleting a session removes its participant mappings, session games and results, but keeps player and game master data.

## [0.1.0] - 2026-12-14

### Added
- Plugin skeleton with install, update and uninstall logic
- Activation switch in the plugin settings
- `ConfigPath` enum holding all configuration keys (`Core/ConfigPath.php`)
- `SettingsInterface` as contract for the settings service
- `Settings` service implementing `SettingsInterface`, reads configuration via `ConfigPath`
- `CustomFieldInstaller` for JSON-based custom field sets
