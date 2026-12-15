/**
 * ACL mapping of the FamilyGames module (key `mucki_fg`) for all six mucki_fg_* entities.
 *
 * Media: viewers read player images; editors/creators upload them. sw-media-upload-v2 creates the
 * media entity (media:create) and POSTs the file to /api/_action/media/{id}/upload, which requires
 * media:update. media_folder:read is listed by the plan for the media components.
 */
const ENTITIES = [
    'mucki_fg_player',
    'mucki_fg_game',
    'mucki_fg_session',
    'mucki_fg_session_player',
    'mucki_fg_session_game',
    'mucki_fg_result',
];

const MEDIA_UPLOAD_PRIVILEGES = [
    'media:create',
    'media:update',
    'media_folder:read',
];

function privilegesFor(action) {
    return ENTITIES.map((entity) => `${entity}:${action}`);
}

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'mucki_fg',
    roles: {
        viewer: {
            privileges: [...privilegesFor('read'), 'media:read'],
            dependencies: [],
        },
        editor: {
            privileges: [...privilegesFor('update'), ...MEDIA_UPLOAD_PRIVILEGES],
            dependencies: ['mucki_fg.viewer'],
        },
        creator: {
            privileges: [...privilegesFor('create'), ...MEDIA_UPLOAD_PRIVILEGES],
            dependencies: ['mucki_fg.viewer', 'mucki_fg.editor'],
        },
        deleter: {
            privileges: privilegesFor('delete'),
            dependencies: ['mucki_fg.viewer'],
        },
    },
});
