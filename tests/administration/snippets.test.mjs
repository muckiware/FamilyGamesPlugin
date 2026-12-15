/**
 * Snippet completeness: every literal snippet key used by the module sources exists in de-DE and
 * en-GB, and both files define the same keys.
 *
 * Run: node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';

const MODULE = fileURLToPath(new URL('../../src/Resources/app/administration/src/module/mucki-fg-family-games/', import.meta.url));
const PREFIX = 'mucki-fg-family-games';

function flatten(object, path = []) {
    return Object.entries(object).flatMap(([key, value]) => (
        typeof value === 'object' ? flatten(value, [...path, key]) : [[...path, key].join('.')]
    ));
}

function sourceFiles(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);
        if (entry.isDirectory()) {
            return sourceFiles(path);
        }
        return /\.(js|twig)$/.test(entry.name) ? [path] : [];
    });
}

const snippets = Object.fromEntries(['de-DE', 'en-GB'].map((locale) => [
    locale,
    new Set(flatten(JSON.parse(readFileSync(join(MODULE, 'snippet', `${locale}.json`), 'utf8')))),
]));

test('de-DE and en-GB define the same snippet keys', () => {
    assert.deepEqual([...snippets['de-DE']].sort(), [...snippets['en-GB']].sort());
});

test('every literal and dynamic snippet key used by the module exists in both languages', () => {
    const used = new Set();
    for (const file of sourceFiles(MODULE)) {
        for (const [key] of readFileSync(file, 'utf8').matchAll(new RegExp(`${PREFIX}(\\.[A-Za-z]+)+`, 'g'))) {
            used.add(key);
        }
    }
    // Keys built at runtime: status labels and the create button per tab.
    for (const status of ['planned', 'running', 'played']) {
        used.add(`${PREFIX}.sessionGame.status.${status}`);
    }
    for (const entity of ['player', 'game', 'session']) {
        used.add(`${PREFIX}.${entity}.createButton`);
    }
    for (const tab of ['players', 'games', 'sessions']) {
        used.add(`${PREFIX}.tabs.${tab}`);
    }

    for (const [locale, keys] of Object.entries(snippets)) {
        const missing = [...used].filter((key) => key !== PREFIX && !keys.has(key) && ![...keys].some((k) => k.startsWith(`${key}.`)));
        assert.deepEqual(missing, [], `missing in ${locale}`);
    }
});
