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

        createRoute() {
            if (this.tab === 'players') {
                return { name: 'mucki.fg.family.games.player.create' };
            }
            if (this.tab === 'games') {
                return { name: 'mucki.fg.family.games.game.create' };
            }

            return null;
        },

        createLabel() {
            return this.tab === 'games'
                ? this.$t('mucki-fg-family-games.game.createButton')
                : this.$t('mucki-fg-family-games.player.createButton');
        },
    },
};
