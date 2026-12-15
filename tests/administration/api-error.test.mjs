/**
 * Unit tests for the API error helper of the FamilyGames admin module.
 *
 * Run: node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

import {
    describeApiError,
} from '../../src/Resources/app/administration/src/module/mucki-fg-family-games/helper/api-error.js';

function axiosError(errors) {
    return { response: { data: { errors } } };
}

test('restricted delete maps to the deactivate-instead snippet and keeps the DAL detail', () => {
    const result = describeApiError(axiosError([
        { code: 'FRAMEWORK__DELETE_RESTRICTED', detail: 'The delete request for mucki_fg_game was denied.' },
    ]));
    assert.deepEqual(result, {
        snippet: 'mucki-fg-family-games.error.deleteRestricted',
        detail: 'The delete request for mucki_fg_game was denied.',
    });
});

test('write guard codes map to their own snippets', () => {
    assert.equal(
        describeApiError(axiosError([{ code: 'FAMILY_GAMES_INVALID_POINTS_SCHEME', detail: 'x' }])).snippet,
        'mucki-fg-family-games.error.invalidPointsScheme',
    );
    assert.equal(
        describeApiError(axiosError([{ code: 'FAMILY_GAMES_HAS_RESULTS', detail: 'y' }])).snippet,
        'mucki-fg-family-games.error.hasResults',
    );
});

test('a known code is found even when it is not the first error', () => {
    const result = describeApiError(axiosError([
        { code: 'OTHER', detail: 'first' },
        { code: 'FRAMEWORK__DELETE_RESTRICTED', detail: 'second' },
    ]));
    assert.equal(result.snippet, 'mucki-fg-family-games.error.deleteRestricted');
    assert.equal(result.detail, 'second');
});

test('unknown API errors fall back to the generic snippet with the first detail', () => {
    assert.deepEqual(describeApiError(axiosError([{ code: 'OTHER', detail: 'boom' }])), {
        snippet: 'mucki-fg-family-games.error.generic',
        detail: 'boom',
    });
});

test('non-API errors fall back to the message, then to an empty detail', () => {
    assert.deepEqual(describeApiError(new Error('network down')), {
        snippet: 'mucki-fg-family-games.error.generic',
        detail: 'network down',
    });
    assert.deepEqual(describeApiError(undefined), {
        snippet: 'mucki-fg-family-games.error.generic',
        detail: '',
    });
});
