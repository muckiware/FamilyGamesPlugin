# Muckiware FamilyGames Plugin

Shopware 6 plugin for the Muckidrive platform — FamilyGames.

## Features

- Enable/disable the plugin via a switch in the plugin settings

## Installation

```bash
ddev exec bin/console plugin:refresh
ddev exec bin/console plugin:install --activate FamilyGamesPlugin
ddev exec bin/console cache:clear
```

Update:

```bash
ddev exec bin/console plugin:update FamilyGamesPlugin
ddev exec bin/console cache:clear
```

## Configuration

Admin → Settings → System → Plugins → **Family Games**

| Setting | Description | Default |
|---|---|---|
| Activate plugin | Turns the plugin on/off | `false` |

## Technical details

- **Shopware:** `~6.7.6` (Muckidrive, no Checkout/Storefront)
- **PHP:** `~8.3 || ~8.4 || ~8.5`
- **Namespace:** `FamilyGamesPlugin\`
- **Plugin class:** `FamilyGamesPlugin\FamilyGamesPlugin`
- **Config key prefix:** `FamilyGamesPlugin.config.`

## Code quality

### PHPStan

```bash
ddev exec bash -c "cd /var/www/html && PROJECT_ROOT=/var/www/html vendor/bin/phpstan analyse --no-progress -c custom/static-plugins/FamilyGamesPlugin/phpstan.neon"
```

### PHPUnit

```bash
ddev exec vendor/bin/phpunit --configuration="custom/static-plugins/FamilyGamesPlugin"
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md)
