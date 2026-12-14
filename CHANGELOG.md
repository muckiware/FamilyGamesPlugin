# Changelog

## [Unreleased]

## [0.1.0] - 2026-12-14

### Added
- Plugin skeleton with install, update and uninstall logic
- Activation switch in the plugin settings
- `ConfigPath` enum holding all configuration keys (`Core/ConfigPath.php`)
- `SettingsInterface` as contract for the settings service
- `Settings` service implementing `SettingsInterface`, reads configuration via `ConfigPath`
- `CustomFieldInstaller` for JSON-based custom field sets
