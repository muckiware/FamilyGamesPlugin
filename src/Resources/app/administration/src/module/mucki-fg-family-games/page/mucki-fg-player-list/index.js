import template from './mucki-fg-player-list.html.twig';
import { describeApiError } from '../../helper/api-error';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Player list, embedded as tab `players` of mucki-fg-index.
 * No listing mixin: it syncs with the route query, which the index page owns.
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
            players: null,
            isLoading: false,
            limit: 25,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('mucki_fg_player');
        },

        // Birthdays are DAL DateFields (UTC midnight): format in UTC and without time, otherwise
        // the core default (user time zone + hours) shows the previous day in negative offsets.
        dateFilter() {
            const coreDateFilter = Shopware.Filter.getByName('date');

            return (value, options = {}) => coreDateFilter(value, {
                ...options,
                timeZone: 'UTC',
                hour: undefined,
                minute: undefined,
            });
        },

        columns() {
            return [
                {
                    property: 'media',
                    label: this.$t('mucki-fg-family-games.player.columnImage'),
                    sortable: false,
                    width: '80px',
                },
                {
                    property: 'displayName',
                    label: this.$t('mucki-fg-family-games.player.columnDisplayName'),
                    routerLink: 'mucki.fg.family.games.player.detail',
                    primary: true,
                    sortable: false,
                },
                {
                    property: 'lastName',
                    dataIndex: 'lastName',
                    label: this.$t('mucki-fg-family-games.player.lastName'),
                },
                {
                    property: 'birthday',
                    dataIndex: 'birthday',
                    label: this.$t('mucki-fg-family-games.player.birthday'),
                },
                {
                    property: 'active',
                    dataIndex: 'active',
                    label: this.$t('mucki-fg-family-games.player.active'),
                    align: 'center',
                },
            ];
        },
    },

    created() {
        this.getList();
    },

    methods: {
        buildCriteria() {
            const criteria = new Criteria(1, this.limit);
            criteria.addAssociation('media');
            criteria.addSorting(Criteria.sort('lastName', 'ASC'));
            criteria.addSorting(Criteria.sort('firstName', 'ASC'));

            return criteria;
        },

        async getList() {
            this.isLoading = true;
            try {
                this.players = await this.repository.search(this.buildCriteria(), Shopware.Context.api);
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isLoading = false;
            }
        },

        displayName(player) {
            const nickname = (player.nickname ?? '').trim();

            return nickname !== '' ? nickname : player.firstName;
        },

        // sw-entity-listing confirms in its own modal, deletes and reloads with the same criteria.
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
