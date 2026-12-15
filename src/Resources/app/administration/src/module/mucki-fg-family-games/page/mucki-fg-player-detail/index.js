import template from './mucki-fg-player-detail.html.twig';
import { describeApiError } from '../../helper/api-error';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

const GENDERS = ['female', 'male', 'diverse'];
const UPLOAD_TAG = 'mucki-fg-player-media';

/**
 * Create (`player.create`) and detail (`player.detail`) page of a player.
 *
 * Image upload follows the core avatar pattern (sw-upload-listener auto-upload + sw-media-upload-v2):
 * a finished upload only sets `mediaId` and the preview; the player itself is written on "Save".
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
            player: null,
            mediaItem: null,
            isLoading: false,
            isSaving: false,
            processSuccess: false,
            uploadTag: UPLOAD_TAG,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.player?.lastName || ''),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('mucki_fg_player');
        },

        mediaRepository() {
            return this.repositoryFactory.create('media');
        },

        isNew() {
            return !this.$route.params.id;
        },

        canEdit() {
            return this.isNew ? this.acl.can('mucki_fg.creator') : this.acl.can('mucki_fg.editor');
        },

        canUpload() {
            return this.canEdit && this.acl.can('media:create') && this.acl.can('media:update');
        },

        isNameValid() {
            return this.isFilled(this.player?.firstName) && this.isFilled(this.player?.lastName);
        },

        canSave() {
            return this.canEdit && !!this.player && !this.isLoading && !this.isSaving && this.isNameValid;
        },

        genderOptions() {
            return [
                { id: '', value: '', name: this.$t('mucki-fg-family-games.player.genderNone'), label: this.$t('mucki-fg-family-games.player.genderNone') },
                ...GENDERS.map((gender) => {
                    const label = this.$t(`mucki-fg-family-games.player.genders.${gender}`);

                    return { id: gender, value: gender, name: label, label };
                }),
            ];
        },

        gender: {
            get() {
                return this.player?.gender ?? '';
            },
            set(value) {
                this.player.gender = GENDERS.includes(value) ? value : null;
            },
        },
    },

    watch: {
        '$route.params.id'() {
            this.loadPlayer();
        },
    },

    created() {
        this.loadPlayer();
    },

    methods: {
        isFilled(value) {
            return typeof value === 'string' && value.trim() !== '';
        },

        async loadPlayer() {
            this.mediaItem = null;

            if (this.isNew) {
                this.player = this.repository.create(Shopware.Context.api);
                this.player.active = true;
                return;
            }

            const criteria = new Criteria(1, 1);
            criteria.addAssociation('media');

            this.isLoading = true;
            try {
                this.player = await this.repository.get(this.$route.params.id, Shopware.Context.api, criteria);
                this.mediaItem = this.player?.media ?? null;
                if (!this.player) {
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

        async onMediaUploadFinish({ targetId }) {
            if (!this.player || !targetId) {
                return;
            }

            this.player.mediaId = targetId;
            try {
                this.mediaItem = await this.mediaRepository.get(targetId, Shopware.Context.api);
            } catch (exception) {
                this.notifyError(exception);
            }
        },

        onRemoveMedia() {
            this.mediaItem = null;
            if (this.player) {
                this.player.mediaId = null;
            }
        },

        async onSave() {
            if (!this.canSave) {
                return;
            }

            this.isSaving = true;
            this.processSuccess = false;

            try {
                await this.repository.save(this.player, Shopware.Context.api);
                this.processSuccess = true;
                this.createNotificationSuccess({
                    message: this.$t('mucki-fg-family-games.general.saveSuccess'),
                });
                if (this.isNew) {
                    await this.$router.push({
                        name: 'mucki.fg.family.games.player.detail',
                        params: { id: this.player.id },
                    });
                    return;
                }
                await this.loadPlayer();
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
