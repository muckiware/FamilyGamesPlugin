# FamilyGamesPlugin

**Package:** `muckiware/family-games-plugin`
**PHP namespace:** `FamilyGamesPlugin\`
**Plugin class:** `FamilyGamesPlugin\FamilyGamesPlugin`
**Shopware:** `~6.7.6` (Muckidrive), PHP `~8.3 || ~8.4 || ~8.5`
**Table prefix:** `mucki_fg_`
**Command prefix:** `muckiware:family-games:`
**Admin component prefix:** `mucki-fg-`

## Purpose

TODO: describe the purpose of the plugin.

## Constraints

Runs on Muckidrive: Shopware Core without Checkout and Storefront. Do not use
commerce entities or services (product, order, customer, cart, sales channel context).

---

## Directory structure

```
src/
├── FamilyGamesPlugin.php                 # Plugin main class
├── Core/
│   └── ConfigPath.php                    # Configuration key enum
├── CustomFields/
│   └── CustomFieldSets/
│       └── README.md                     # JSON format documentation
├── Services/
│   ├── SettingsInterface.php             # Settings service contract
│   └── Settings.php                      # Reads plugin configuration
├── Setup/
│   ├── Setup.php                         # install/update/uninstall orchestrator
│   └── CustomFieldInstaller.php          # Creates/removes custom fields
└── Resources/
    └── config/
        ├── config.xml                    # Plugin settings (admin UI)
        └── services.xml                  # Dependency injection
```

---

## Important services

| Service class | Description |
|---|---|
| `Services\Settings` | Reads plugin configuration via `SystemConfigService` |

**Configuration keys:**
- `FamilyGamesPlugin.config.active` — plugin activation switch

---

## Development

```bash
ddev exec bin/console plugin:install --activate FamilyGamesPlugin
ddev exec bin/console plugin:update FamilyGamesPlugin
ddev exec bin/console cache:clear
```
