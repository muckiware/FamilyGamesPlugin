import template from './mucki-fg-game-detail.html.twig';
import { isValid } from '../../helper/points-scheme';
import { describeApiError } from '../../helper/api-error';

const { Mixin } = Shopware;

/**
 * Create (`game.create`) and detail (`game.detail`) page of a game.
 * The points scheme is edited as a separate array and written to the entity on save.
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
            game: null,
            pointsScheme: [],
            isLoading: false,
            isSaving: false,
            processSuccess: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.game?.name || ''),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('mucki_fg_game');
        },

        isNew() {
            return !this.$route.params.id;
        },

        canEdit() {
            return this.isNew ? this.acl.can('mucki_fg.creator') : this.acl.can('mucki_fg.editor');
        },

        isNameValid() {
            return typeof this.game?.name === 'string' && this.game.name.trim() !== '';
        },

        isSchemeValid() {
            return isValid(this.pointsScheme);
        },

        canSave() {
            return this.canEdit && !!this.game && !this.isLoading && !this.isSaving
                && this.isNameValid && this.isSchemeValid;
        },
    },

    watch: {
        '$route.params.id'() {
            this.loadGame();
        },
    },

    created() {
        this.loadGame();
    },

    methods: {
        async loadGame() {
            if (this.isNew) {
                this.game = this.repository.create(Shopware.Context.api);
                this.game.active = true;
                this.game.pointsScheme = [];
                this.pointsScheme = [];
                return;
            }

            this.isLoading = true;
            try {
                this.game = await this.repository.get(this.$route.params.id, Shopware.Context.api);
                const scheme = this.game?.pointsScheme;
                this.pointsScheme = Array.isArray(scheme) ? scheme.map((row) => ({ ...row })) : [];
                if (!this.game) {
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

        async onSave() {
            if (!this.canSave) {
                return;
            }

            this.isSaving = true;
            this.processSuccess = false;
            this.game.pointsScheme = this.pointsScheme.map((row) => ({ place: row.place, points: row.points }));

            try {
                await this.repository.save(this.game, Shopware.Context.api);
                this.processSuccess = true;
                this.createNotificationSuccess({
                    message: this.$t('mucki-fg-family-games.general.saveSuccess'),
                });
                if (this.isNew) {
                    await this.$router.push({
                        name: 'mucki.fg.family.games.game.detail',
                        params: { id: this.game.id },
                    });
                    return;
                }
                await this.loadGame();
            } catch (exception) {
                this.notifyError(exception);
            } finally {
                this.isSaving = false;
            }
        },

        onSaveFinish() {
            this.processSuccess = false;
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
