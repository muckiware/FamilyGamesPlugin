import template from './mucki-fg-session-games.html.twig';

const { Criteria } = Shopware.Data;

/**
 * Games of a session in position order (presentational). The detail page owns the session game
 * entities and persists them on save; this component only emits `add-game` (game entity),
 * `move` (index, -1|1) and `remove` (index). The status is shown read-only: it is changed in the
 * frontend by entering results or marking a game as running.
 */
export default {
    template,

    compatConfig: Shopware.compatConfig,

    emits: ['add-game', 'move', 'remove'],

    props: {
        sessionGames: {
            type: Array,
            required: true,
        },

        canAdd: {
            type: Boolean,
            required: false,
            default: false,
        },

        canReorder: {
            type: Boolean,
            required: false,
            default: false,
        },

        isRemovable: {
            type: Function,
            required: false,
            default: () => false,
        },
    },

    data() {
        return {
            selectedGameId: null,
        };
    },

    computed: {
        gameCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addFilter(Criteria.equals('active', true));
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return criteria;
        },
    },

    methods: {
        // The select is cleared after every choice, so the same game can be added again.
        onSelectGame(gameId, game) {
            this.selectedGameId = null;
            if (!this.canAdd || !gameId || !game) {
                return;
            }
            this.$emit('add-game', game);
        },

        onMove(index, direction) {
            if (!this.canReorder) {
                return;
            }
            this.$emit('move', index, direction);
        },

        onRemove(index) {
            const sessionGame = this.sessionGames[index];
            if (!sessionGame || this.isRemoveDisabled(sessionGame)) {
                return;
            }
            this.$emit('remove', index);
        },

        isRemoveDisabled(sessionGame) {
            return !this.isRemovable(sessionGame);
        },

        hasResults(sessionGame) {
            return (sessionGame.results?.length ?? 0) > 0;
        },

        removeHint(sessionGame) {
            return this.hasResults(sessionGame)
                ? this.$t('mucki-fg-family-games.sessionGame.removeBlockedByResults')
                : '';
        },

        statusLabel(status) {
            return this.$t(`mucki-fg-family-games.sessionGame.status.${status}`);
        },
    },
};
