import template from './mucki-fg-session-detail.html.twig';
import { describeApiError } from '../../helper/api-error';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Create (`session.create`) and detail (`session.detail`) page of a session (game night).
 */
export default {
    template,

    compatConfig: Shopware.compatConfig,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            session: null,
            sessionGames: [],
            removedSessionGameIds: [],
            persistedParticipantIds: [],
            isLoading: false,
            isSaving: false,
            isDeleting: false,
            showDeleteModal: false,
            processSuccess: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.session?.title || ''),
        };
    },

    computed: {
        // Saved through the sync API (core option `useSync`): removed participants (mucki_fg_session_player
        // deletions) and the session write go out as one atomic `_action/sync` request, and a rejection
        // (e.g. the write guard) is rethrown unchanged. The REST save path deletes mappings separately and
        // passes the axios rejection to ErrorResolver.handleDeleteError, which expects an array and replaces
        // the API error with a TypeError. get/search/delete are unaffected by the option.
        sessionRepository() {
            return this.repositoryFactory.create('mucki_fg_session', null, { useSync: true });
        },

        sessionGameRepository() {
            return this.repositoryFactory.create('mucki_fg_session_game');
        },

        isNew() {
            return !this.$route.params.id;
        },

        canEdit() {
            return this.isNew ? this.acl.can('mucki_fg.creator') : this.acl.can('mucki_fg.editor');
        },

        canSave() {
            return this.canEdit && !!this.session && !!this.session.startDate
                && !this.isLoading && !this.isSaving;
        },

        // Adding a participant creates a mapping row (creator role); removing a stored one deletes it.
        canEditParticipants() {
            return this.canEdit && this.acl.can('mucki_fg.creator');
        },

        canDelete() {
            return !this.isNew && this.acl.can('mucki_fg.deleter');
        },

        // Adding a game creates a session game row (creator role); reordering only updates positions.
        canAddGames() {
            return this.canEdit && this.acl.can('mucki_fg.creator');
        },

        // Only new selections are limited to active players; existing participants are loaded unfiltered.
        playerCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addFilter(Criteria.equals('active', true));
            criteria.addSorting(Criteria.sort('lastName', 'ASC'));
            criteria.addSorting(Criteria.sort('firstName', 'ASC'));

            return criteria;
        },
    },

    watch: {
        '$route.params.id'() {
            this.loadSession();
        },
    },

    created() {
        this.loadSession();
    },

    methods: {
        buildSessionCriteria() {
            const criteria = new Criteria(1, 1);
            criteria.addAssociation('players');

            return criteria;
        },

        // Session games are independent entities (the same game may occur several times). The
        // results association is limited to 1: it only tells whether results exist.
        buildSessionGameCriteria(sessionId) {
            const criteria = new Criteria(null, null);
            criteria.addFilter(Criteria.equals('sessionId', sessionId));
            criteria.addAssociation('game');
            criteria.getAssociation('results').setLimit(1);
            criteria.addSorting(Criteria.sort('position', 'ASC'));
            criteria.addSorting(Criteria.sort('createdAt', 'ASC'));

            return criteria;
        },

        async loadSession() {
            this.removedSessionGameIds = [];
            this.persistedParticipantIds = [];
            if (this.isNew) {
                this.session = this.sessionRepository.create(Shopware.Context.api);
                this.session.startDate = null;
                this.session.title = null;
                this.sessionGames = [];
                return;
            }

            const sessionId = this.$route.params.id;
            this.isLoading = true;
            try {
                const [session, sessionGames] = await Promise.all([
                    this.sessionRepository.get(sessionId, Shopware.Context.api, this.buildSessionCriteria()),
                    this.sessionGameRepository.search(this.buildSessionGameCriteria(sessionId), Shopware.Context.api),
                ]);
                this.session = session;
                this.persistedParticipantIds = Array.from(session?.players?.getIds() ?? []);
                this.sessionGames = [...sessionGames];
                if (!session) {
                    this.createNotificationError({
                        title: this.$t('mucki-fg-family-games.error.title'),
                        message: this.$t('mucki-fg-family-games.general.loadError'),
                    });
                }
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isLoading = false;
            }
        },

        isParticipantLocked(player) {
            return this.persistedParticipantIds.includes(player.id) && !this.acl.can('mucki_fg.deleter');
        },

        // The multi-select's backspace removal bypasses selection-disabling-method, so stored
        // participants are protected here as well. Removals of stored participants are sent with the
        // session save as mucki_fg_session_player delete operations in the same `_action/sync` request
        // (checked by the write guard; a violation rolls back the whole session write).
        onChangePlayers(players) {
            const keptIds = players.getIds();
            const removesLocked = this.session.players.getIds()
                .some((id) => !keptIds.includes(id) && this.isParticipantLocked({ id }));
            if (removesLocked) {
                return;
            }
            this.session.players = players;
        },

        onAddGame(game) {
            if (!this.canAddGames || !game) {
                return;
            }

            const positions = this.sessionGames.map((sessionGame) => Number(sessionGame.position) || 0);
            const sessionGame = this.sessionGameRepository.create(Shopware.Context.api);
            sessionGame.sessionId = this.session.id;
            sessionGame.gameId = game.id;
            sessionGame.game = game;
            sessionGame.status = 'planned';
            sessionGame.position = Math.max(0, ...positions) + 1;
            this.sessionGames = [...this.sessionGames, sessionGame];
        },

        // Swaps the positions of two neighbours (persisted on save). Equal positions (legacy or
        // concurrent additions) cannot be swapped meaningfully, so the list is renumbered 1..n.
        onMoveGame(index, direction) {
            const target = index + direction;
            if (!this.canEdit || target < 0 || target >= this.sessionGames.length) {
                return;
            }

            const list = [...this.sessionGames];
            const current = list[index];
            const neighbour = list[target];
            list[index] = neighbour;
            list[target] = current;

            if (current.position === neighbour.position) {
                list.forEach((sessionGame, position) => {
                    sessionGame.position = position + 1;
                });
            } else {
                [current.position, neighbour.position] = [neighbour.position, current.position];
            }
            this.sessionGames = list;
        },

        // Order: the session (one sync request incl. participant changes; must exist before new
        // session games), then the explicit deletions, then new/reordered session games. On failure
        // the persisted state is reloaded so the page never shows a selection that was not stored.
        // A failed create keeps the input, since nothing was stored.
        async onSave() {
            if (!this.canSave) {
                return;
            }

            const wasNew = this.isNew;
            let sessionPersisted = false;
            this.isSaving = true;
            this.processSuccess = false;
            try {
                await this.sessionRepository.save(this.session, Shopware.Context.api);
                sessionPersisted = true;
                await this.saveSessionGames();
                this.processSuccess = true;
                this.createNotificationSuccess({
                    message: this.$t('mucki-fg-family-games.general.saveSuccess'),
                });
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isSaving = false;
            }

            if (!wasNew) {
                await this.loadSession();
            } else if (sessionPersisted) {
                await this.$router.push({ name: 'mucki.fg.family.games.session.detail', params: { id: this.session.id } });
            }
        },

        // Removing a session game from a list does not delete it through the repository changeset
        // (it only tracks the session's own associations), so persisted ones are deleted explicitly.
        // Sequential on purpose: the first guard violation stops the save.
        async saveSessionGames() {
            for (const id of [...this.removedSessionGameIds]) {
                // eslint-disable-next-line no-await-in-loop
                await this.sessionGameRepository.delete(id, Shopware.Context.api);
                this.removedSessionGameIds = this.removedSessionGameIds.filter((removedId) => removedId !== id);
            }
            for (const sessionGame of this.sessionGames) {
                // eslint-disable-next-line no-await-in-loop
                await this.sessionGameRepository.save(sessionGame, Shopware.Context.api);
            }
        },

        onSaveFinish() {
            this.processSuccess = false;
        },

        onOpenDeleteModal() {
            this.showDeleteModal = true;
        },

        onCloseDeleteModal() {
            this.showDeleteModal = false;
        },

        // Deletes only the session; the DAL/DB cascade removes participants, session games and results.
        async onConfirmDelete() {
            if (!this.canDelete) {
                return;
            }

            this.showDeleteModal = false;
            this.isDeleting = true;
            try {
                await this.sessionRepository.delete(this.session.id, Shopware.Context.api);
                this.createNotificationSuccess({
                    message: this.$t('mucki-fg-family-games.general.deleteSuccess'),
                });
                await this.$router.push({ name: 'mucki.fg.family.games.index', params: { tab: 'sessions' } });
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isDeleting = false;
            }
        },

        hasResults(sessionGame) {
            return (sessionGame.results?.length ?? 0) > 0;
        },

        // A game with results must be corrected in the frontend first; persisted session games are
        // deleted through the API (deleter role), unsaved ones only disappear from the list.
        canRemoveGame(sessionGame) {
            if (!this.canEdit || this.hasResults(sessionGame)) {
                return false;
            }

            return sessionGame.isNew() || this.acl.can('mucki_fg.deleter');
        },

        onRemoveGame(index) {
            const sessionGame = this.sessionGames[index];
            if (!sessionGame || !this.canRemoveGame(sessionGame)) {
                return;
            }

            if (!sessionGame.isNew()) {
                this.removedSessionGameIds = [...this.removedSessionGameIds, sessionGame.id];
            }
            this.sessionGames = this.sessionGames.filter((item) => item !== sessionGame);
        },

        notifyError(exception) {
            const { snippet, detail } = describeApiError(exception);
            this.createNotificationError({
                title: this.$t('mucki-fg-family-games.error.title'),
                message: this.$t(snippet, { detail }),
            });
        },
    },
};
