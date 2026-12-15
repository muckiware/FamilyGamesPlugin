/**
 * Behaviour tests for the actual FamilyGames session admin components (no Vue runtime).
 *
 * Run: node --test custom/static-plugins/FamilyGamesPlugin/tests/administration/*.test.mjs
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { MODULE, env, makeVm, aclWith, collection, entity } from './support/admin-env.mjs';

const sessionList = (await import(`${MODULE}/page/mucki-fg-session-list/index.js`)).default;
const sessionDetail = (await import(`${MODULE}/page/mucki-fg-session-detail/index.js`)).default;
const sessionGames = (await import(`${MODULE}/component/mucki-fg-session-games/index.js`)).default;
const indexPage = (await import(`${MODULE}/page/mucki-fg-index/index.js`)).default;

test('index: the sessions tab creates sessions', () => {
    const vm = makeVm(indexPage, { $route: { params: { tab: 'sessions' } }, $t: (key) => key });

    assert.deepEqual(vm.createRoute, { name: 'mucki.fg.family.games.session.create' });
    assert.equal(vm.createLabel, 'mucki-fg-family-games.session.createButton');

    const games = makeVm(indexPage, { $route: { params: { tab: 'games' } }, $t: (key) => key });
    assert.deepEqual(games.createRoute, { name: 'mucki.fg.family.games.game.create' });
    assert.equal(games.createLabel, 'mucki-fg-family-games.game.createButton');
});

const ACTIVE_FILTER = { type: 'equals', field: 'active', value: true };

test('session list: newest start date first, participants and games loaded without a limit', () => {
    const vm = makeVm(sessionList, { limit: 25 });
    const payload = vm.buildCriteria().parse();

    assert.deepEqual(payload.sort[0], { field: 'startDate', order: 'DESC', naturalSorting: false });
    assert.equal(payload.limit, 25);
    for (const association of ['players', 'sessionGames']) {
        assert.ok(payload.associations[association], `${association} association is loaded`);
        assert.equal(payload.associations[association].limit, undefined, `${association} is not truncated`);
        assert.equal(payload.associations[association].page, undefined);
    }
});

test('session list: counts are the sizes of the fully loaded associations', () => {
    const vm = makeVm(sessionList, {});
    const session = {
        players: collection('mucki_fg_player', [{ id: 'a' }, { id: 'b' }, { id: 'c' }]),
        sessionGames: collection('mucki_fg_session_game', [{ id: 'x' }, { id: 'y' }]),
    };
    assert.equal(vm.participantCount(session), 3);
    assert.equal(vm.gameCount(session), 2);
    assert.equal(vm.participantCount({}), 0);
});

for (const timeZone of ['Europe/Berlin', 'America/Los_Angeles']) {
    test(`session list renders the UTC-midnight start date as date only in ${timeZone}`, () => {
        env.userTimeZone = timeZone;
        const vm = makeVm(sessionList, {});
        assert.equal(vm.dateFilter('2026-12-14T00:00:00.000+00:00'), '14. Dezember 2026');
    });
}

test('session detail: start date is required, title is optional; creator creates, editor edits', () => {
    const newBase = { $route: { params: {} }, isLoading: false, isSaving: false };
    const dated = { startDate: '2026-12-14', title: null };

    assert.equal(makeVm(sessionDetail, { ...newBase, acl: aclWith('mucki_fg.creator'), session: dated }).canSave, true);
    assert.equal(makeVm(sessionDetail, { ...newBase, acl: aclWith('mucki_fg.creator'), session: { title: 'X' } }).canSave, false);
    assert.equal(makeVm(sessionDetail, { ...newBase, acl: aclWith('mucki_fg.editor'), session: dated }).canSave, false);

    const existing = { $route: { params: { id: 's1' } }, isLoading: false, isSaving: false, session: dated };
    assert.equal(makeVm(sessionDetail, { ...existing, acl: aclWith('mucki_fg.editor') }).canSave, true);
    assert.equal(makeVm(sessionDetail, { ...existing, acl: aclWith('mucki_fg.viewer') }).canSave, false);
    assert.equal(makeVm(sessionDetail, { ...existing, acl: aclWith('mucki_fg.editor'), isSaving: true }).canSave, false);
});

test('session detail: only the selection offers active players; loaded participants are unfiltered', () => {
    const vm = makeVm(sessionDetail, { $route: { params: { id: 's1' } } });

    assert.deepEqual(vm.playerCriteria.parse().filter, [ACTIVE_FILTER]);

    const players = vm.buildSessionCriteria().parse().associations.players;
    assert.ok(players, 'participants are loaded with the session');
    assert.equal(players.filter, undefined, 'inactive participants stay selected');
    assert.equal(players.limit, undefined, 'participants are not truncated');
});

/** Fake repositoryFactory recording every call; behaviour per entity can be overridden. */
function fakeRepositories(overrides = {}) {
    const calls = [];
    const repositories = {};
    let created = 0;
    const make = (name) => ({
        create: () => entity({ id: `new-${name}-${++created}` }, { isNew: true }),
        get: async (...args) => { calls.push([name, 'get', ...args]); return null; },
        search: async (...args) => { calls.push([name, 'search', ...args]); return collection(name); },
        save: async (item) => { calls.push([name, 'save', item]); },
        delete: async (id) => { calls.push([name, 'delete', id]); },
        ...(overrides[name] ?? {}),
    });
    return {
        calls,
        factory: { create: (name) => (repositories[name] ??= make(name)) },
    };
}

function notifications() {
    const sent = [];
    return {
        sent,
        createNotificationError: (n) => sent.push(['error', n]),
        createNotificationSuccess: (n) => sent.push(['success', n]),
        $t: (key, params) => (params ? `${key} ${JSON.stringify(params)}` : key),
    };
}

function persistedGame(id, position, { gameId = 'g-uno', results = [] } = {}) {
    return entity({ id, sessionId: 's1', gameId, position, status: 'planned', results: collection('mucki_fg_result', results) });
}

test('session detail: loads the session and its session games as own entities in position order', async () => {
    const players = collection('mucki_fg_player', [{ id: 'p-anna' }, { id: 'p-opa-inactive' }]);
    const games = collection('mucki_fg_session_game', [persistedGame('sg1', 1), persistedGame('sg2', 2)]);
    const repos = fakeRepositories({
        mucki_fg_session: { get: async (...args) => { repos.calls.push(['mucki_fg_session', 'get', ...args]); return entity({ id: 's1', startDate: '2026-12-14', players }); } },
        mucki_fg_session_game: { search: async (...args) => { repos.calls.push(['mucki_fg_session_game', 'search', ...args]); return games; } },
    });
    const vm = makeVm(sessionDetail, { $route: { params: { id: 's1' } }, repositoryFactory: repos.factory, ...notifications() });

    await vm.loadSession();

    assert.equal(vm.session.id, 's1');
    assert.deepEqual(vm.sessionGames.map((sg) => sg.id), ['sg1', 'sg2']);
    assert.deepEqual(vm.removedSessionGameIds, []);

    const [, , id, , sessionCriteria] = repos.calls.find(([name, method]) => name === 'mucki_fg_session' && method === 'get');
    assert.equal(id, 's1');
    assert.ok(sessionCriteria.parse().associations.players);

    const [, , gameCriteria] = repos.calls.find(([name, method]) => name === 'mucki_fg_session_game' && method === 'search');
    const payload = gameCriteria.parse();
    assert.deepEqual(payload.filter, [{ type: 'equals', field: 'sessionId', value: 's1' }]);
    assert.deepEqual(payload.sort[0], { field: 'position', order: 'ASC', naturalSorting: false });
    assert.equal(payload.limit, undefined, 'all session games of the session are loaded');
    assert.ok(payload.associations.game);
    assert.equal(payload.associations.results.limit, 1, 'results only tell whether any exist');
});

test('session detail: a new session starts without date, title, participants or games', async () => {
    const repos = fakeRepositories({
        mucki_fg_session: { create: () => entity({ id: 's-new', players: collection('mucki_fg_player') }, { isNew: true }) },
    });
    const vm = makeVm(sessionDetail, { $route: { params: {} }, repositoryFactory: repos.factory, ...notifications() });

    await vm.loadSession();

    assert.equal(vm.session.id, 's-new');
    assert.equal(vm.session.startDate ?? null, null);
    assert.deepEqual([...vm.sessionGames], []);
    assert.deepEqual(repos.calls, [], 'nothing is fetched for a new session');
});

function detailWithGames(sessionGames, { acl = aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator', 'mucki_fg.deleter'), overrides } = {}) {
    const repos = fakeRepositories(overrides);
    const vm = makeVm(sessionDetail, {
        $route: { params: { id: 's1' } },
        repositoryFactory: repos.factory,
        acl,
        session: entity({ id: 's1', startDate: '2026-12-14', players: collection('mucki_fg_player') }),
        sessionGames,
        removedSessionGameIds: [],
        isLoading: false,
        isSaving: false,
        ...notifications(),
    });
    return { vm, repos };
}

test('session detail: the session repository saves through the sync API (useSync), other repositories stay default', () => {
    const requested = [];
    const factory = { create: (...args) => { requested.push(args); return {}; } };
    const vm = makeVm(sessionDetail, { repositoryFactory: factory });

    void vm.sessionRepository;
    void vm.sessionGameRepository;

    assert.deepEqual(requested, [
        ['mucki_fg_session', null, { useSync: true }],
        ['mucki_fg_session_game'],
    ]);
});

function gamesComponent(props = {}) {
    const emitted = [];
    const vm = makeVm(sessionGames, {
        sessionGames: [],
        canAdd: true,
        canReorder: true,
        isRemovable: () => true,
        selectedGameId: null,
        $emit: (...args) => emitted.push(args),
        $t: (key) => key,
        ...props,
    });
    return { vm, emitted };
}

test('session games: the game selection offers active games only', () => {
    const { vm } = gamesComponent();
    const payload = vm.gameCriteria.parse();

    assert.deepEqual(payload.filter, [ACTIVE_FILTER]);
    assert.deepEqual(payload.sort[0], { field: 'name', order: 'ASC', naturalSorting: false });
});

test('session games: selecting a game emits add-game and clears the select, so the game can be chosen again', () => {
    const uno = { id: 'g-uno', name: 'Uno' };
    const { vm, emitted } = gamesComponent();

    vm.selectedGameId = 'g-uno';
    vm.onSelectGame('g-uno', uno);
    vm.selectedGameId = 'g-uno';
    vm.onSelectGame('g-uno', uno);
    vm.onSelectGame(null, null);

    assert.deepEqual(emitted, [['add-game', uno], ['add-game', uno]]);
    assert.equal(vm.selectedGameId, null);

    const readOnly = gamesComponent({ canAdd: false });
    readOnly.vm.onSelectGame('g-uno', uno);
    assert.deepEqual(readOnly.emitted, []);
});

test('session games: status is a read-only label; removal is disabled with a hint when results exist', () => {
    const played = persistedGame('played', 1, { results: [{ id: 'r1' }] });
    const planned = persistedGame('planned', 2);
    const { vm, emitted } = gamesComponent({
        sessionGames: [played, planned],
        isRemovable: (sessionGame) => sessionGame === planned,
    });

    assert.equal(vm.statusLabel('played'), 'mucki-fg-family-games.sessionGame.status.played');
    assert.equal(vm.isRemoveDisabled(played), true);
    assert.equal(vm.removeHint(played), 'mucki-fg-family-games.sessionGame.removeBlockedByResults');
    assert.equal(vm.isRemoveDisabled(planned), false);

    vm.onRemove(0);
    vm.onRemove(1);
    vm.onMove(1, -1);
    assert.deepEqual(emitted, [['remove', 1], ['move', 1, -1]]);

    const fixed = gamesComponent({ sessionGames: [played, planned], canReorder: false });
    fixed.vm.onMove(1, -1);
    assert.deepEqual(fixed.emitted, []);
});

function participants(...ids) {
    return collection('mucki_fg_player', ids.map((id) => ({ id })), '/mucki-fg-session/s1/players');
}

test('session detail: loading remembers the persisted participants', async () => {
    const repos = fakeRepositories({
        mucki_fg_session: { get: async () => entity({ id: 's1', startDate: '2026-12-14', players: participants('p-anna', 'p-opa') }) },
    });
    const vm = makeVm(sessionDetail, { $route: { params: { id: 's1' } }, repositoryFactory: repos.factory, ...notifications() });

    await vm.loadSession();

    assert.deepEqual(vm.persistedParticipantIds, ['p-anna', 'p-opa']);
});

test('session detail: participant changes – adding needs the creator role, removing stored ones the deleter role', () => {
    const all = aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator', 'mucki_fg.deleter');
    const noDelete = aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator');
    const make = (acl) => {
        const { vm } = detailWithGames([], { acl });
        vm.session.players = participants('p-anna', 'p-opa');
        vm.persistedParticipantIds = ['p-anna', 'p-opa'];
        return vm;
    };

    assert.equal(make(all).canEditParticipants, true);
    assert.equal(make(aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.deleter')).canEditParticipants, false);

    const deleter = make(all);
    deleter.onChangePlayers(participants('p-anna'));
    assert.deepEqual([...deleter.session.players.getIds()], ['p-anna'], 'the removal is applied and saved with the session');

    const restricted = make(noDelete);
    assert.equal(restricted.isParticipantLocked({ id: 'p-opa' }), true);
    assert.equal(restricted.isParticipantLocked({ id: 'p-ben' }), false);

    restricted.onChangePlayers(participants('p-anna', 'p-opa', 'p-ben'));
    assert.deepEqual([...restricted.session.players.getIds()], ['p-anna', 'p-opa', 'p-ben'], 'adding is allowed');

    restricted.onChangePlayers(participants('p-anna', 'p-opa'));
    assert.deepEqual([...restricted.session.players.getIds()], ['p-anna', 'p-opa'], 'an unsaved addition can be undone');

    restricted.onChangePlayers(participants('p-anna'));
    assert.deepEqual([...restricted.session.players.getIds()], ['p-anna', 'p-opa'], 'a stored participant stays (e.g. backspace)');
    assert.equal(make(all).isParticipantLocked({ id: 'p-opa' }), false);
});

test('session detail: adding a game appends a planned session game at max position + 1, duplicates allowed', () => {
    const uno = { id: 'g-uno', name: 'Uno' };
    const { vm } = detailWithGames([persistedGame('sg1', 1), persistedGame('sg2', 5)]);

    vm.onAddGame(uno);
    vm.onAddGame(uno);

    const added = vm.sessionGames.slice(2);
    assert.equal(added.length, 2, 'the same game can be added several times');
    assert.notEqual(added[0].id, added[1].id, 'each addition is its own session game');
    for (const [index, sessionGame] of added.entries()) {
        assert.equal(sessionGame.isNew(), true);
        assert.equal(sessionGame.sessionId, 's1');
        assert.equal(sessionGame.gameId, 'g-uno');
        assert.equal(sessionGame.game, uno);
        assert.equal(sessionGame.status, 'planned');
        assert.equal(sessionGame.position, 6 + index);
    }

    const empty = detailWithGames([]).vm;
    empty.onAddGame(uno);
    assert.equal(empty.sessionGames[0].position, 1);
});

test('session detail: adding games needs the creator role, reordering the edit right', () => {
    const editorOnly = detailWithGames([persistedGame('a', 1), persistedGame('b', 2)], { acl: aclWith('mucki_fg.viewer', 'mucki_fg.editor') }).vm;
    assert.equal(editorOnly.canAddGames, false);
    editorOnly.onAddGame({ id: 'g-uno' });
    assert.equal(editorOnly.sessionGames.length, 2);
    editorOnly.onMoveGame(1, -1);
    assert.deepEqual(editorOnly.sessionGames.map((sg) => sg.id), ['b', 'a'], 'editors reorder');

    const viewer = detailWithGames([persistedGame('a', 1), persistedGame('b', 2)], { acl: aclWith('mucki_fg.viewer') }).vm;
    viewer.onMoveGame(1, -1);
    assert.deepEqual(viewer.sessionGames.map((sg) => sg.id), ['a', 'b'], 'viewers do not reorder');
    assert.equal(detailWithGames([]).vm.canAddGames, true);
});

test('session detail: moving a game swaps the positions of the neighbours, the ends do not move', () => {
    const [a, b, c] = [persistedGame('a', 1), persistedGame('b', 4), persistedGame('c', 7)];
    const { vm } = detailWithGames([a, b, c]);

    vm.onMoveGame(2, -1);
    assert.deepEqual(vm.sessionGames.map((sg) => [sg.id, sg.position]), [['a', 1], ['c', 4], ['b', 7]]);

    vm.onMoveGame(0, 1);
    assert.deepEqual(vm.sessionGames.map((sg) => [sg.id, sg.position]), [['c', 1], ['a', 4], ['b', 7]]);

    vm.onMoveGame(0, -1);
    vm.onMoveGame(2, 1);
    assert.deepEqual(vm.sessionGames.map((sg) => [sg.id, sg.position]), [['c', 1], ['a', 4], ['b', 7]]);
});

test('session detail: moving between equal positions still changes the persisted order', () => {
    const { vm } = detailWithGames([persistedGame('a', 2), persistedGame('b', 2), persistedGame('c', 3)]);

    vm.onMoveGame(1, -1);

    assert.deepEqual(vm.sessionGames.map((sg) => sg.id), ['b', 'a', 'c']);
    const positions = vm.sessionGames.map((sg) => sg.position);
    assert.ok(positions[0] < positions[1] && positions[1] < positions[2], `strictly ascending: ${positions}`);
});

test('session detail: removing games – results block, unsaved ones vanish, persisted ones are queued for deletion', () => {
    const played = persistedGame('played', 1, { results: [{ id: 'r1' }] });
    const planned = persistedGame('planned', 2);
    const { vm } = detailWithGames([played, planned]);
    vm.onAddGame({ id: 'g-uno' });
    const unsaved = vm.sessionGames[2];

    assert.equal(vm.canRemoveGame(played), false, 'a session game with results cannot be removed');
    assert.equal(vm.canRemoveGame(planned), true);
    assert.equal(vm.canRemoveGame(unsaved), true);

    vm.onRemoveGame(0);
    assert.deepEqual(vm.sessionGames.map((sg) => sg.id), ['played', 'planned', unsaved.id], 'results keep the game');

    vm.onRemoveGame(2);
    assert.deepEqual(vm.removedSessionGameIds, [], 'an unsaved session game needs no deletion');

    vm.onRemoveGame(1);
    assert.deepEqual(vm.sessionGames.map((sg) => sg.id), ['played']);
    assert.deepEqual(vm.removedSessionGameIds, ['planned']);
});

test('session detail: persisted session games need the deleter role, unsaved ones only the edit right', () => {
    const planned = persistedGame('planned', 1);
    const { vm } = detailWithGames([planned], { acl: aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator') });
    vm.onAddGame({ id: 'g-uno' });

    assert.equal(vm.canRemoveGame(planned), false);
    assert.equal(vm.canRemoveGame(vm.sessionGames[1]), true);
    vm.onRemoveGame(0);
    assert.deepEqual(vm.sessionGames.map((sg) => sg.id)[0], 'planned');
    assert.deepEqual(vm.removedSessionGameIds, []);

    const viewer = detailWithGames([persistedGame('x', 1)], { acl: aclWith('mucki_fg.viewer', 'mucki_fg.deleter') }).vm;
    assert.equal(viewer.canRemoveGame(viewer.sessionGames[0]), false, 'no edit right, no removal');
});

const writes = (calls) => calls
    .filter(([, method]) => method === 'save' || method === 'delete')
    .map(([name, method, arg]) => [name, method, typeof arg === 'string' ? arg : arg.id]);

test('session detail: save writes the session, explicitly deletes removed session games, then saves the rest', async () => {
    const { vm, repos } = detailWithGames([persistedGame('a', 1), persistedGame('b', 2), persistedGame('c', 3)]);
    vm.onRemoveGame(1);
    vm.onMoveGame(1, -1);
    vm.onAddGame({ id: 'g-uno' });
    const added = vm.sessionGames[2];

    await vm.onSave();

    assert.deepEqual(writes(repos.calls), [
        ['mucki_fg_session', 'save', 's1'],
        ['mucki_fg_session_game', 'delete', 'b'],
        ['mucki_fg_session_game', 'save', 'c'],
        ['mucki_fg_session_game', 'save', 'a'],
        ['mucki_fg_session_game', 'save', added.id],
    ]);
    assert.equal(vm.sent.at(0)[0], 'success');
    assert.ok(repos.calls.some(([name, method]) => name === 'mucki_fg_session' && method === 'get'), 'reloaded after save');
    assert.equal(vm.processSuccess, true);
    assert.equal(vm.isSaving, false);
});

test('session detail: a guard violation is shown and the persisted selection is restored by reloading', async () => {
    const violation = { response: { data: { errors: [{ code: 'FAMILY_GAMES_HAS_RESULTS', detail: 'Ergebnisse vorhanden' }] } } };
    const { vm, repos } = detailWithGames([persistedGame('a', 1), persistedGame('b', 2)], {
        overrides: { mucki_fg_session: { save: async () => { throw violation; } } },
    });
    vm.onRemoveGame(1);

    await vm.onSave();

    assert.deepEqual(writes(repos.calls), [], 'nothing else is written after the failed session save');
    const [type, notification] = vm.sent.at(0);
    assert.equal(type, 'error');
    assert.match(notification.message, /^mucki-fg-family-games\.error\.hasResults .*Ergebnisse vorhanden/);
    assert.ok(repos.calls.some(([name, method]) => name === 'mucki_fg_session' && method === 'get'), 'reloaded');
    assert.ok(repos.calls.some(([name, method]) => name === 'mucki_fg_session_game' && method === 'search'), 'reloaded');
    assert.equal(vm.processSuccess, false);
    assert.equal(vm.isSaving, false);
});

test('session detail: a failing session game deletion stops the save and reloads', async () => {
    const violation = { response: { data: { errors: [{ code: 'FAMILY_GAMES_HAS_RESULTS', detail: 'x' }] } } };
    const { vm, repos } = detailWithGames([persistedGame('a', 1), persistedGame('b', 2)], {
        overrides: { mucki_fg_session_game: { delete: async (id) => { repos.calls.push(['mucki_fg_session_game', 'delete', id]); throw violation; } } },
    });
    vm.onRemoveGame(0);

    await vm.onSave();

    assert.deepEqual(writes(repos.calls), [
        ['mucki_fg_session', 'save', 's1'],
        ['mucki_fg_session_game', 'delete', 'a'],
    ]);
    assert.equal(vm.sent.at(0)[0], 'error');
    assert.ok(repos.calls.some(([, method]) => method === 'get'), 'reloaded');
});

test('session detail: a new session is created first, then its games, then the detail route opens', async () => {
    const pushed = [];
    const repos = fakeRepositories({
        mucki_fg_session: { create: () => entity({ id: 's-new', players: collection('mucki_fg_player') }, { isNew: true }) },
    });
    const vm = makeVm(sessionDetail, {
        $route: { params: {} },
        $router: { push: async (route) => pushed.push(route) },
        repositoryFactory: repos.factory,
        acl: aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator'),
        isLoading: false,
        isSaving: false,
        ...notifications(),
    });
    await vm.loadSession();
    vm.session.startDate = '2026-12-14';
    vm.onAddGame({ id: 'g-uno' });

    await vm.onSave();

    assert.deepEqual(writes(repos.calls), [
        ['mucki_fg_session', 'save', 's-new'],
        ['mucki_fg_session_game', 'save', vm.sessionGames[0].id],
    ]);
    assert.equal(vm.sessionGames[0].sessionId, 's-new');
    assert.deepEqual(pushed, [{ name: 'mucki.fg.family.games.session.detail', params: { id: 's-new' } }]);
});

test('session detail: deleting needs the deleter role and an explicit confirmation, then returns to the list', async () => {
    const pushed = [];
    const { vm, repos } = detailWithGames([persistedGame('a', 1, { results: [{ id: 'r1' }] })]);
    vm.$router = { push: async (route) => pushed.push(route) };
    vm.showDeleteModal = false;

    assert.equal(vm.canDelete, true);
    assert.equal(detailWithGames([], { acl: aclWith('mucki_fg.viewer', 'mucki_fg.editor') }).vm.canDelete, false);
    const fresh = detailWithGames([]).vm;
    fresh.$route = { params: {} };
    assert.equal(fresh.canDelete, false, 'an unsaved session cannot be deleted');

    vm.onOpenDeleteModal();
    assert.equal(vm.showDeleteModal, true);
    assert.deepEqual(writes(repos.calls), [], 'opening the modal deletes nothing');

    vm.onCloseDeleteModal();
    assert.equal(vm.showDeleteModal, false);
    assert.deepEqual(writes(repos.calls), []);

    vm.onOpenDeleteModal();
    await vm.onConfirmDelete();

    assert.deepEqual(writes(repos.calls), [['mucki_fg_session', 'delete', 's1']], 'only the session; the DB cascades');
    assert.equal(vm.showDeleteModal, false);
    assert.equal(vm.sent.at(0)[0], 'success');
    assert.deepEqual(pushed, [{ name: 'mucki.fg.family.games.index', params: { tab: 'sessions' } }]);
});

test('session detail: a failed deletion is reported and the page stays', async () => {
    const pushed = [];
    const { vm } = detailWithGames([], {
        overrides: { mucki_fg_session: { delete: async () => { throw new Error('denied'); } } },
    });
    vm.$router = { push: async (route) => pushed.push(route) };

    vm.onOpenDeleteModal();
    await vm.onConfirmDelete();

    assert.equal(vm.sent.at(0)[0], 'error');
    assert.deepEqual(pushed, []);
    assert.equal(vm.isDeleting, false);
});

test('session detail: a failed create keeps the input and does not reload', async () => {
    const repos = fakeRepositories({
        mucki_fg_session: {
            create: () => entity({ id: 's-new', players: collection('mucki_fg_player') }, { isNew: true }),
            save: async () => { throw new Error('network down'); },
        },
    });
    const vm = makeVm(sessionDetail, {
        $route: { params: {} },
        repositoryFactory: repos.factory,
        acl: aclWith('mucki_fg.viewer', 'mucki_fg.editor', 'mucki_fg.creator'),
        isLoading: false,
        isSaving: false,
        ...notifications(),
    });
    await vm.loadSession();
    vm.session.startDate = '2026-12-14';
    vm.session.title = 'Weihnachten';

    await vm.onSave();

    assert.equal(vm.session.title, 'Weihnachten');
    assert.equal(vm.sent.at(0)[0], 'error');
    assert.deepEqual(writes(repos.calls), []);
});
