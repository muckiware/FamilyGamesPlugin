import template from './mucki-fg-session-list.html.twig';
import { describeApiError } from '../../helper/api-error';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Session (game night) list, embedded as tab `sessions` of mucki-fg-index.
 * Participant and game counts are the sizes of the `players` / `sessionGames` associations, which
 * are requested without a limit so the counts are never truncated.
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
            sessions: null,
            isLoading: false,
            limit: 25,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('mucki_fg_session');
        },

        // Start dates are DAL DateFields (UTC midnight): format in UTC and without time, as the
        // player birthday column does.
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
                    property: 'startDate',
                    dataIndex: 'startDate',
                    label: this.$t('mucki-fg-family-games.session.startDate'),
                    routerLink: 'mucki.fg.family.games.session.detail',
                    primary: true,
                },
                {
                    property: 'title',
                    dataIndex: 'title',
                    label: this.$t('mucki-fg-family-games.session.title'),
                },
                {
                    property: 'participantCount',
                    label: this.$t('mucki-fg-family-games.session.columnParticipants'),
                    sortable: false,
                    align: 'right',
                },
                {
                    property: 'gameCount',
                    label: this.$t('mucki-fg-family-games.session.columnGames'),
                    sortable: false,
                    align: 'right',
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
            criteria.addAssociation('players');
            criteria.addAssociation('sessionGames');
            criteria.addSorting(Criteria.sort('startDate', 'DESC'));
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));

            return criteria;
        },

        async getList() {
            this.isLoading = true;
            try {
                this.sessions = await this.repository.search(this.buildCriteria(), Shopware.Context.api);
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isLoading = false;
            }
        },

        participantCount(session) {
            return session.players?.length ?? 0;
        },

        gameCount(session) {
            return session.sessionGames?.length ?? 0;
        },

        // sw-entity-listing confirms in its own modal (with the cascade warning), deletes and reloads.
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
