/**
 * Integration test: participant removal on the session detail page through the INSTALLED admin data layer
 * of muckiware/master (src/core/data: RepositoryFactory, Repository, EntityHydrator, ChangesetGenerator,
 * ErrorResolver; `.ts` sources loaded via Node 24 type stripping) with the admin SDK Entity/EntityCollection.
 * Only the HTTP transport (JSON:API responses + write-guard rejection), the error store and the Vue
 * reactive setter are replaced.
 *
 * Regression: the REST save path of repository.data.ts (sendDeletions) hands the axios rejection to
 * ErrorResolver.handleDeleteError, which expects an array, so the write-guard error was replaced by
 * "forEach is not a function". The session repository therefore saves through the sync API (saveWithSync):
 * mapping deletions and the session write are one atomic `_action/sync` request whose rejection is rethrown
 * unchanged.
 *
 * Run: node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { ADMIN, MODULE, EntityCollection, makeVm, aclWith } from './support/admin-env.mjs';

const load = async (path) => (await import(new URL(path, ADMIN).href)).default;

const merge = await load('node_modules/lodash/merge.js');

const API = 'http://localhost/api';
Object.assign(Shopware.Context.api, { authToken: { access: 'test-token' }, apiResourcePath: API });

const errorStore = { systemErrors: [], resetApiErrors() {}, addSystemError(e) { this.systemErrors.push(e); }, addApiError() {} };

// Excerpt of `bin/console framework:schema -s entity-schema` (read_protected flags omitted).
const SCHEMA = {
    mucki_fg_session: {
        id: { type: 'uuid', flags: { primary_key: true, required: true } },
        startDate: { type: 'date', flags: { required: true } },
        title: { type: 'string', flags: {} },
        players: {
            type: 'association', relation: 'many_to_many', local: 'sessionId', reference: 'playerId',
            mapping: 'mucki_fg_session_player', entity: 'mucki_fg_player', flags: { cascade_delete: true },
            localField: 'id', referenceField: 'id',
        },
        sessionGames: {
            type: 'association', relation: 'one_to_many', entity: 'mucki_fg_session_game',
            flags: { cascade_delete: true }, localField: 'id', referenceField: 'sessionId', primary: 'id',
        },
        createdAt: { type: 'date', flags: { required: true } },
        updatedAt: { type: 'date', flags: {} },
    },
    mucki_fg_player: {
        id: { type: 'uuid', flags: { primary_key: true, required: true } },
        lastName: { type: 'string', flags: { required: true } },
        firstName: { type: 'string', flags: { required: true } },
        active: { type: 'boolean', flags: { required: true } },
    },
    mucki_fg_session_game: {
        id: { type: 'uuid', flags: { primary_key: true, required: true } },
        sessionId: { type: 'uuid', flags: { required: true }, entity: 'mucki_fg_session' },
        gameId: { type: 'uuid', flags: { required: true }, entity: 'mucki_fg_game' },
        status: { type: 'string', flags: { required: true } },
        position: { type: 'int', flags: { required: true } },
        results: {
            type: 'association', relation: 'one_to_many', entity: 'mucki_fg_result',
            flags: { cascade_delete: true }, localField: 'id', referenceField: 'sessionGameId', primary: 'id',
        },
    },
};

Object.assign(Shopware, {
    Application: { view: { setReactive: (target, property, value) => { target[property] = value; } } },
    Classes: { ShopwareError: class ShopwareError { constructor(error) { Object.assign(this, error); } } },
    Utils: { object: { merge, hasOwnProperty: (object, key) => Object.prototype.hasOwnProperty.call(object, key) } },
    Store: { get: (name) => { assert.equal(name, 'error'); return errorStore; } },
});

const EntityDefinition = await load('src/core/data/entity-definition.data.ts');
const definitions = Object.fromEntries(Object.entries(SCHEMA)
    .map(([entity, properties]) => [entity, new EntityDefinition({ entity, properties })]));
Shopware.EntityDefinition = {
    get(name) {
        if (!definitions[name]) {
            throw new Error(`[test] no schema for ${name}`);
        }
        return definitions[name];
    },
};

const RepositoryFactory = await load('src/core/data/repository-factory.data.ts');
const EntityHydrator = await load('src/core/data/entity-hydrator.data.ts');
const ChangesetGenerator = await load('src/core/data/changeset-generator.data.js');
const EntityFactory = await load('src/core/data/entity-factory.data.js');
const ErrorResolver = await load('src/core/data/error-resolver.data.js');
const sessionDetail = (await import(`${MODULE}/page/mucki-fg-session-detail/index.js`)).default;

const HAS_RESULTS = 'Es sind bereits Ergebnisse eingetragen. Bitte zuerst die Ergebnisse entfernen.';

/** Admin API double: JSON:API search responses from a mutable server state, write-guard on writes. */
function fakeServer({ title, participants, guardRejects }) {
    const state = { title, participants: [...participants] };
    const requests = [];
    const rejections = [];

    const reject = () => {
        const error = Object.assign(new Error('Request failed with status code 400'), {
            isAxiosError: true,
            response: {
                status: 400,
                data: { errors: [{ status: '400', code: 'FAMILY_GAMES_HAS_RESULTS', title: 'Bad Request', detail: HAS_RESULTS, source: { pointer: '/0/players' } }] },
            },
        });
        rejections.push(error);
        throw error;
    };

    const sessionSearch = () => ({
        data: {
            data: [{
                id: 's1',
                type: 'mucki_fg_session',
                attributes: { startDate: '2026-12-14T00:00:00.000+00:00', title: state.title, createdAt: '2026-12-01T10:00:00.000+00:00', updatedAt: null },
                links: {},
                relationships: {
                    players: { data: state.participants.map((id) => ({ type: 'mucki_fg_player', id })), links: { related: `${API}/mucki-fg-session/s1/players` } },
                    sessionGames: { data: [], links: { related: `${API}/mucki-fg-session/s1/session-games` } },
                },
            }],
            included: state.participants.map((id) => ({
                id, type: 'mucki_fg_player', attributes: { firstName: id, lastName: 'Test', active: true }, links: {}, relationships: {},
            })),
            links: {},
            meta: { total: 1 },
            aggregations: {},
        },
    });

    const applySync = (operations) => {
        for (const operation of operations) {
            if (operation.action === 'delete' && operation.entity === 'mucki_fg_session_player') {
                const removed = operation.payload.map(({ playerId }) => playerId);
                state.participants = state.participants.filter((id) => !removed.includes(id));
            }
            if (operation.action === 'upsert' && operation.entity === 'mucki_fg_session') {
                Object.assign(state, { title: operation.payload[0].title ?? state.title });
            }
        }
        return { data: {} };
    };

    const httpClient = {
        async post(url, data, config) {
            requests.push({ method: 'post', url, data, headers: config?.headers });
            if (url === '/search/mucki-fg-session') {
                return sessionSearch();
            }
            if (url === '/search/mucki-fg-session-game') {
                return { data: { data: [], included: [], links: {}, meta: { total: 0 }, aggregations: {} } };
            }
            if (url === '_action/sync') {
                return guardRejects ? reject() : applySync(data);
            }
            throw new Error(`[test] unexpected POST ${url}`);
        },
        async patch(url, data) {
            requests.push({ method: 'patch', url, data });
            return guardRejects ? reject() : { data: {} };
        },
        async delete(url) {
            requests.push({ method: 'delete', url });
            return guardRejects ? reject() : { data: {} };
        },
    };

    const factory = new RepositoryFactory(new EntityHydrator(), new ChangesetGenerator(), new EntityFactory(), httpClient, new ErrorResolver());

    return { state, requests, rejections, factory };
}

async function loadedDetail(server) {
    const sent = [];
    const caught = [];
    const vm = makeVm(sessionDetail, {
        $route: { params: { id: 's1' } },
        repositoryFactory: server.factory,
        acl: aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator', 'mucki_fg.deleter'),
        session: null,
        sessionGames: [],
        removedSessionGameIds: [],
        persistedParticipantIds: [],
        isLoading: false,
        isSaving: false,
        processSuccess: false,
        createNotificationError: (n) => sent.push(['error', n]),
        createNotificationSuccess: (n) => sent.push(['success', n]),
        $t: (key, params) => (params ? `${key} ${JSON.stringify(params)}` : key),
    });
    const notifyError = vm.notifyError;
    vm.notifyError = (exception) => {
        caught.push(exception);
        notifyError(exception);
    };
    await vm.loadSession();
    assert.deepEqual(caught, [], 'the session loads without errors');
    server.requests.length = 0;

    return { vm, sent, caught };
}

/** What sw-entity-multi-select emits when a selected entry is removed: a new collection without it. */
function withoutPlayer(players, id) {
    const next = EntityCollection.fromCollection(players);
    next.remove(id);
    return next;
}

test('session save sync: removing a participant with results keeps the original guard error and restores the selection', async () => {
    const server = fakeServer({ title: 'Weihnachten', participants: ['p-anna', 'p-opa'], guardRejects: true });
    const { vm, sent, caught } = await loadedDetail(server);
    assert.deepEqual([...vm.session.players.getIds()], ['p-anna', 'p-opa']);

    vm.onChangePlayers(withoutPlayer(vm.session.players, 'p-opa'));
    vm.session.title = 'Silvester';
    await vm.onSave();

    assert.equal(caught.length, 1);
    assert.equal(caught[0], server.rejections[0], 'the API rejection reaches the page unchanged');
    const [type, notification] = sent.at(-1);
    assert.equal(type, 'error');
    assert.equal(notification.message, `mucki-fg-family-games.error.hasResults ${JSON.stringify({ detail: HAS_RESULTS })}`);

    const writes = server.requests.filter(({ url }) => !url.startsWith('/search/'));
    assert.equal(writes.length, 1, 'mapping deletion and session write are one request');
    const [sync] = writes;
    assert.equal(sync.method, 'post');
    assert.equal(sync.url, '_action/sync');
    assert.equal(sync.headers['single-operation'], true);
    assert.deepEqual(sync.data, [
        { action: 'delete', entity: 'mucki_fg_session_player', payload: [{ sessionId: 's1', playerId: 'p-opa' }] },
        { key: 'write', action: 'upsert', entity: 'mucki_fg_session', payload: [{ id: 's1', title: 'Silvester' }] },
    ]);

    assert.ok(server.requests.some(({ url }) => url === '/search/mucki-fg-session'), 'reloaded after the failure');
    assert.deepEqual([...vm.session.players.getIds()], ['p-anna', 'p-opa'], 'the stored selection is restored');
    assert.deepEqual(vm.persistedParticipantIds, ['p-anna', 'p-opa']);
    assert.equal(vm.session.title, 'Weihnachten', 'the atomic sync stored nothing');
    assert.equal(vm.processSuccess, false);
    assert.equal(vm.isSaving, false);
});

test('session save sync: removing a participant without results deletes the mapping and reloads the stored state', async () => {
    const server = fakeServer({ title: 'Weihnachten', participants: ['p-anna', 'p-opa'], guardRejects: false });
    const { vm, sent, caught } = await loadedDetail(server);

    vm.onChangePlayers(withoutPlayer(vm.session.players, 'p-opa'));
    await vm.onSave();

    const writes = server.requests.filter(({ url }) => !url.startsWith('/search/'));
    assert.deepEqual(writes.map(({ method, url, data }) => [method, url, data]), [
        ['post', '_action/sync', [{ action: 'delete', entity: 'mucki_fg_session_player', payload: [{ sessionId: 's1', playerId: 'p-opa' }] }]],
    ]);
    assert.deepEqual(caught, []);
    assert.equal(sent.at(-1)[0], 'success');
    assert.deepEqual([...vm.session.players.getIds()], ['p-anna']);
    assert.deepEqual(vm.persistedParticipantIds, ['p-anna']);
});
