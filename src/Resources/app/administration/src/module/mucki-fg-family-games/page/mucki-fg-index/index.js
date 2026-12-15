import template from './mucki-fg-index.html.twig';

const TABS = ['players', 'games', 'sessions'];

/**
 * Entry page with the tabs Players | Games | Sessions (`:tab?` route param, default players).
 */
export default {
    template,

    compatConfig: Shopware.compatConfig,

    inject: ['acl'],

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        tab() {
            const tab = this.$route.params.tab;

            return TABS.includes(tab) ? tab : 'players';
        },

        tabs() {
            return TABS;
        },

        // Tab name → entity key of the create route and snippet (`players` → `player`, …).
        createEntity() {
            return { players: 'player', games: 'game', sessions: 'session' }[this.tab];
        },

        createRoute() {
            return { name: `mucki.fg.family.games.${this.createEntity}.create` };
        },

        createLabel() {
            return this.$t(`mucki-fg-family-games.${this.createEntity}.createButton`);
        },
    },
};
