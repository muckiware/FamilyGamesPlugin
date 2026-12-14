# Custom Field Sets — JSON Format

On plugin install and update, `CustomFieldInstaller` reads every `*.json` file in this
directory and creates the custom field sets and fields defined there. Existing sets and
fields are never overwritten (idempotent). On uninstall (without "keep user data") all
sets and fields defined here are removed.

## File naming convention

```
mucki_fg_{entity}.json
```

Example: `mucki_fg_media.json`

## JSON structure

```json
{
    "name": "mucki_fg_{entity}",
    "config": {
        "label": {
            "de-DE": "Label (German)",
            "en-GB": "Label (English)"
        }
    },
    "relations": [
        { "entityName": "{shopware_entity}" }
    ],
    "customFields": [
        {
            "name": "mucki_fg_{entity}_{field_name}",
            "type": "{field_type}",
            "config": {
                "customFieldType": "{admin_type}",
                "customFieldPosition": 1,
                "label": {
                    "de-DE": "Field label (German)",
                    "en-GB": "Field label (English)"
                }
            }
        }
    ]
}
```

## Required fields

| Field | Description |
|---|---|
| `name` | Technical set name — **globally unique**, always use the plugin prefix |
| `config.label` | Display name in the admin (at least `de-DE` or `en-GB`) |
| `relations[].entityName` | Shopware entity the set is attached to |
| `customFields[].name` | Technical field name — also globally unique |
| `customFields[].type` | Data type (see table below) |
| `customFields[].config.customFieldType` | Admin UI type (see table below) |
| `customFields[].config.customFieldPosition` | Sort order in the admin (ascending integer) |

## Available entities (`entityName`)

Muckidrive runs without Checkout/Storefront, so commerce entities (`order`, `product`,
`customer`, `category`, `sales_channel`) are **not available**. Usable examples:

| Value | Description |
|---|---|
| `media` | Media |
| `user` | Admin user |
| `cms_page` | CMS page |

## Field types

| `type` (database) | `customFieldType` (admin UI) | Description |
|---|---|---|
| `text` | `text` | Single-line text |
| `html` | `textEditor` | HTML editor |
| `int` | `number` | Integer |
| `float` | `number` | Decimal |
| `bool` | `checkbox` | Yes/no checkbox |
| `datetime` | `date` | Date with time |
| `json` | `select` | JSON (e.g. multi-select) |

## Notes

- **Prefix is mandatory:** custom fields share a global namespace.
- **No updates:** existing fields are not changed. Type changes require a migration.
- **Position:** leave gaps (1, 10, 20, …) to make later insertions easy.
