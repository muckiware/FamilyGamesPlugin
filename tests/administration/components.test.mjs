/**
 * Contract tests for the actual FamilyGames admin component options (no Vue runtime).
 *
 * Run: node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
 *
 * Node 24 `module.registerHooks` resolves the bundler-style imports of the sources: `.twig`
 * templates become an empty default export, extensionless relative imports get `.js`/`/index.js`.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

registerHooks({
    resolve(specifier, context, nextResolve) {
        if (specifier.endsWith('.twig')) {
            return { url: 'data:text/javascript,export default ""', shortCircuit: true };
        }
        if (specifier.startsWith('.') && !/\.[cm]?js$|\.json$/.test(specifier)) {
            for (const suffix of ['.js', '/index.js']) {
                const url = new URL(specifier + suffix, context.parentURL);
                if (existsSync(fileURLToPath(url))) {
                    return nextResolve(url.href, context);
                }
            }
        }
        return nextResolve(specifier, context);
    },
});

// Minimal Shopware global. The date filter reproduces core format.utils date(): user time zone,
// year numeric, month long, day numeric, hour + minute numeric, overridable by options.
let userTimeZone = 'Europe/Berlin';
globalThis.Shopware = {
    compatConfig: {},
    Mixin: { getByName: () => ({}) },
    Data: { Criteria: class {} },
    Filter: {
        getByName(name) {
            assert.equal(name, 'date');
            return (value, options = {}) => new Intl.DateTimeFormat('de-DE', {
                timeZone: options.skipTimezoneConversion ? undefined : userTimeZone,
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                hour: 'numeric',
                minute: 'numeric',
                ...options,
            }).format(new Date(value));
        },
    },
};

const MODULE = '../../src/Resources/app/administration/src/module/mucki-fg-family-games';
const playerList = (await import(`${MODULE}/page/mucki-fg-player-list/index.js`)).default;
const playerDetail = (await import(`${MODULE}/page/mucki-fg-player-detail/index.js`)).default;
const gameDetail = (await import(`${MODULE}/page/mucki-fg-game-detail/index.js`)).default;
const editor = (await import(`${MODULE}/component/mucki-fg-points-scheme-editor/index.js`)).default;

/** Plain object exposing state, computed getters and bound methods like a component instance. */
function makeVm(options, state) {
    const vm = { ...state };
    for (const [name, def] of Object.entries(options.computed ?? {})) {
        const get = typeof def === 'function' ? def : def.get;
        Object.defineProperty(vm, name, { get: () => get.call(vm), configurable: true });
    }
    for (const [name, fn] of Object.entries(options.methods ?? {})) {
        vm[name] = fn.bind(vm);
    }
    return vm;
}

function aclWith(...granted) {
    return { can: (privilege) => granted.includes(privilege) };
}

for (const timeZone of ['Europe/Berlin', 'America/Los_Angeles']) {
    test(`player list renders a UTC-midnight birthday as date only in ${timeZone}`, () => {
        userTimeZone = timeZone;
        const vm = makeVm(playerList, {});
        assert.equal(vm.dateFilter('2000-03-15T00:00:00.000+00:00'), '15. März 2000');
    });
}

test('player detail: creator may save a new player with names, viewer may not', () => {
    const player = { firstName: 'Anna', lastName: 'Muster' };
    const base = { $route: { params: {} }, player, isLoading: false, isSaving: false };
    assert.equal(makeVm(playerDetail, { ...base, acl: aclWith('mucki_fg.creator') }).canSave, true);
    assert.equal(makeVm(playerDetail, { ...base, acl: aclWith('mucki_fg.viewer') }).canSave, false);
    assert.equal(makeVm(playerDetail, { ...base, acl: aclWith('mucki_fg.editor') }).canSave, false);
});

test('player detail: editor saves existing players; blank last name disables save', () => {
    const base = { $route: { params: { id: 'x' } }, isLoading: false, isSaving: false, acl: aclWith('mucki_fg.editor') };
    assert.equal(makeVm(playerDetail, { ...base, player: { firstName: 'A', lastName: 'B' } }).canSave, true);
    assert.equal(makeVm(playerDetail, { ...base, player: { firstName: 'A', lastName: '  ' } }).canSave, false);
});

test('player detail: upload needs edit right plus media:create and media:update', () => {
    const base = { $route: { params: { id: 'x' } } };
    assert.equal(makeVm(playerDetail, { ...base, acl: aclWith('mucki_fg.editor', 'media:create', 'media:update') }).canUpload, true);
    assert.equal(makeVm(playerDetail, { ...base, acl: aclWith('mucki_fg.editor', 'media:create') }).canUpload, false);
    assert.equal(makeVm(playerDetail, { ...base, acl: aclWith('mucki_fg.viewer', 'media:create', 'media:update') }).canUpload, false);
});

test('game detail: invalid points scheme disables save', () => {
    const base = {
        $route: { params: { id: 'x' } },
        acl: aclWith('mucki_fg.editor'),
        game: { name: 'Uno' },
        isLoading: false,
        isSaving: false,
    };
    assert.equal(makeVm(gameDetail, { ...base, pointsScheme: [{ place: 1, points: 7 }] }).canSave, true);
    assert.equal(makeVm(gameDetail, { ...base, pointsScheme: [{ place: 1, points: -1 }] }).canSave, false);
    assert.equal(makeVm(gameDetail, { ...base, pointsScheme: [{ place: 1, points: null }] }).canSave, false);
});

test('points editor emits a new array and leaves modelValue untouched', () => {
    const modelValue = Object.freeze([Object.freeze({ place: 1, points: 7 }), Object.freeze({ place: 2, points: 6 })]);
    const emitted = [];
    const vm = makeVm(editor, { modelValue, $emit: (...args) => emitted.push(args) });

    vm.onChangePoints(1, 4);
    vm.onAddRow();
    vm.onRemoveRow(0);

    assert.deepEqual(emitted.map(([event]) => event), Array(3).fill('update:modelValue'));
    assert.deepEqual(emitted[0][1], [{ place: 1, points: 7 }, { place: 2, points: 4 }]);
    assert.deepEqual(emitted[1][1], [{ place: 1, points: 7 }, { place: 2, points: 6 }, { place: 3, points: 5 }]);
    assert.deepEqual(emitted[2][1], [{ place: 1, points: 6 }]);
    emitted.forEach(([, rows]) => assert.notEqual(rows, modelValue));
    assert.deepEqual(modelValue, [{ place: 1, points: 7 }, { place: 2, points: 6 }]);
});
