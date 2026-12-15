import template from './mucki-fg-game-list.html.twig';
import { describeApiError } from '../../helper/api-error';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Game list, embedded as tab `games` of mucki-fg-index.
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
            games: null,
            isLoading: false,
            limit: 25,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('mucki_fg_game');
        },

        columns() {
            return [
                {
                    property: 'name',
                    dataIndex: 'name',
                    label: this.$t('mucki-fg-family-games.game.name'),
                    routerLink: 'mucki.fg.family.games.game.detail',
                    primary: true,
                },
                {
                    property: 'active',
                    dataIndex: 'active',
                    label: this.$t('mucki-fg-family-games.game.active'),
                    align: 'center',
                },
            ];
        },
    },

    created() {
        this.getList();
    },

    methods: {
        async getList() {
            const criteria = new Criteria(1, this.limit);
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            this.isLoading = true;
            try {
                this.games = await this.repository.search(criteria, Shopware.Context.api);
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isLoading = false;
            }
        },

        onDeleteFinish() {
            this.createNotificationSuccess({
                message: this.$t('mucki-fg-family-games.general.deleteSuccess'),
            });
        },

        onDeleteFailed({ errorResponse }) {
            this.notifyError(errorResponse);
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
