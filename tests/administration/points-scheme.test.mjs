/**
 * Unit tests for the pure points-scheme helper of the FamilyGames admin module.
 *
 * Run: node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
 *
 * The helper is a plain ES module without Shopware globals. No package.json exists
 * between it and the filesystem root, so Node's module syntax detection loads it as ESM.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

import {
    renumber,
    addRow,
    removeRow,
    isValid,
} from '../../src/Resources/app/administration/src/module/mucki-fg-family-games/helper/points-scheme.js';

test('renumber assigns sequential places 1..n and keeps points', () => {
    assert.deepEqual(
        renumber([{ place: 3, points: 5 }, { place: 7, points: 2 }]),
        [{ place: 1, points: 5 }, { place: 2, points: 2 }],
    );
});

test('renumber does not mutate input array or rows', () => {
    const rows = Object.freeze([Object.freeze({ place: 3, points: 5 })]);
    const result = renumber(rows);
    assert.notEqual(result, rows);
    assert.notEqual(result[0], rows[0]);
    assert.deepEqual(rows, [{ place: 3, points: 5 }]);
});

test('addRow on empty scheme adds place 1 with 1 point', () => {
    assert.deepEqual(addRow([]), [{ place: 1, points: 1 }]);
});

test('addRow adds next place with one point less than the last row', () => {
    assert.deepEqual(
        addRow([{ place: 1, points: 7 }]),
        [{ place: 1, points: 7 }, { place: 2, points: 6 }],
    );
});

test('addRow never goes below 0 points', () => {
    assert.deepEqual(
        addRow([{ place: 1, points: 0 }]),
        [{ place: 1, points: 0 }, { place: 2, points: 0 }],
    );
});

test('addRow renumbers and does not mutate input', () => {
    const rows = Object.freeze([Object.freeze({ place: 5, points: 3 })]);
    const result = addRow(rows);
    assert.deepEqual(result, [{ place: 1, points: 3 }, { place: 2, points: 2 }]);
    assert.notEqual(result[0], rows[0]);
    assert.deepEqual(rows, [{ place: 5, points: 3 }]);
});

test('removeRow removes the middle row and renumbers', () => {
    const rows = Object.freeze([
        Object.freeze({ place: 1, points: 7 }),
        Object.freeze({ place: 2, points: 6 }),
        Object.freeze({ place: 3, points: 5 }),
    ]);
    const result = removeRow(rows, 1);
    assert.deepEqual(result, [{ place: 1, points: 7 }, { place: 2, points: 5 }]);
    assert.notEqual(result[0], rows[0]);
    assert.equal(rows.length, 3);
});

test('removeRow with an out-of-range index returns an equal renumbered copy', () => {
    const rows = [{ place: 1, points: 7 }];
    const result = removeRow(rows, 5);
    assert.deepEqual(result, [{ place: 1, points: 7 }]);
    assert.notEqual(result, rows);
});

test('isValid accepts an empty scheme', () => {
    assert.equal(isValid([]), true);
});

test('isValid accepts sequential places with integer points including 0', () => {
    assert.equal(isValid([{ place: 1, points: 7 }, { place: 2, points: 6 }, { place: 3, points: 0 }]), true);
});

test('isValid rejects negative, float, string, bool and missing points', () => {
    for (const points of [-1, 1.5, '3', true, null, undefined, NaN, Infinity]) {
        assert.equal(isValid([{ place: 1, points }]), false, 'points ' + String(points));
    }
});

test('isValid rejects missing fields and non-object rows', () => {
    assert.equal(isValid([{ place: 1 }]), false);
    assert.equal(isValid([{ points: 1 }]), false);
    assert.equal(isValid([null]), false);
});

test('isValid rejects gaps, duplicates, wrong start and non-integer places', () => {
    assert.equal(isValid([{ place: 1, points: 2 }, { place: 3, points: 1 }]), false);
    assert.equal(isValid([{ place: 1, points: 2 }, { place: 1, points: 1 }]), false);
    assert.equal(isValid([{ place: 2, points: 2 }]), false);
    assert.equal(isValid([{ place: '1', points: 2 }]), false);
});

test('isValid rejects non-array input', () => {
    assert.equal(isValid(null), false);
    assert.equal(isValid({}), false);
});
