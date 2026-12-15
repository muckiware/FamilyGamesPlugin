/**
 * FamilyGames admin module (Settings > Plugins): players, games and sessions (game nights).
 */
import './acl';

import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

Shopware.Component.register('mucki-fg-index', () => import('./page/mucki-fg-index'));
Shopware.Component.register('mucki-fg-player-list', () => import('./page/mucki-fg-player-list'));
Shopware.Component.register('mucki-fg-player-detail', () => import('./page/mucki-fg-player-detail'));
Shopware.Component.register('mucki-fg-game-list', () => import('./page/mucki-fg-game-list'));
Shopware.Component.register('mucki-fg-game-detail', () => import('./page/mucki-fg-game-detail'));
Shopware.Component.register('mucki-fg-points-scheme-editor', () => import('./component/mucki-fg-points-scheme-editor'));
Shopware.Component.register('mucki-fg-session-list', () => import('./page/mucki-fg-session-list'));
Shopware.Component.register('mucki-fg-session-detail', () => import('./page/mucki-fg-session-detail'));
Shopware.Component.register('mucki-fg-session-games', () => import('./component/mucki-fg-session-games'));

Shopware.Module.register('mucki-fg-family-games', {
    type: 'plugin',
    name: 'muckiFgFamilyGames',
    title: 'mucki-fg-family-games.general.mainMenuLabel',
    description: 'mucki-fg-family-games.general.description',
    color: '#3F58DE',
    icon: 'regular-users',

    snippets: {
        'de-DE': deDE,
        'en-GB': enGB,
    },

    routes: {
        index: {
            component: 'mucki-fg-index',
            path: ':tab?',
            meta: {
                parentPath: 'sw.settings.index.plugins',
                privilege: 'mucki_fg.viewer',
            },
        },
        'player.create': {
            component: 'mucki-fg-player-detail',
            path: 'player/create',
            meta: {
                parentPath: 'mucki.fg.family.games.index',
                privilege: 'mucki_fg.creator',
            },
        },
        'player.detail': {
            component: 'mucki-fg-player-detail',
            path: 'player/:id',
            meta: {
                parentPath: 'mucki.fg.family.games.index',
                privilege: 'mucki_fg.viewer',
            },
        },
        'game.create': {
            component: 'mucki-fg-game-detail',
            path: 'game/create',
            meta: {
                parentPath: 'mucki.fg.family.games.index',
                privilege: 'mucki_fg.creator',
            },
        },
        'game.detail': {
            component: 'mucki-fg-game-detail',
            path: 'game/:id',
            meta: {
                parentPath: 'mucki.fg.family.games.index',
                privilege: 'mucki_fg.viewer',
            },
        },
        'session.create': {
            component: 'mucki-fg-session-detail',
            path: 'session/create',
            meta: {
                parentPath: 'mucki.fg.family.games.index',
                privilege: 'mucki_fg.creator',
            },
        },
        'session.detail': {
            component: 'mucki-fg-session-detail',
            path: 'session/:id',
            meta: {
                parentPath: 'mucki.fg.family.games.index',
                privilege: 'mucki_fg.viewer',
            },
        },
    },

    settingsItem: [
        {
            name: 'mucki-fg-family-games',
            to: 'mucki.fg.family.games.index',
            group: 'plugins',
            icon: 'regular-users',
            backgroundEnabled: true,
            privilege: 'mucki_fg.viewer',
            label: 'mucki-fg-family-games.general.mainMenuLabel',
        },
    ],
});
