/**
 * Shared Node test environment for the FamilyGames admin components (no Vue runtime).
 *
 * - Node 24 `module.registerHooks` resolves the bundler-style imports of the sources: `.twig` templates
 *   become an empty default export, extensionless relative imports get `.js`/`/index.js`, and lodash
 *   subpath imports of the admin SDK get `.js`.
 * - `Shopware.Data.Criteria` and `EntityCollection` are the real classes of the installed
 *   `@shopware-ag/meteor-admin-sdk` (the same ones `src/core/data/*.data.ts` re-exports), so criteria
 *   assertions run against the actual `parse()` payload sent to the Admin API.
 */
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/** Installed muckiware/master administration (core data layer sources and node_modules). */
export const ADMIN = new URL('../../../../../muckiware/master/Resources/app/administration/', import.meta.url);

function resolveWithSuffix(base, context, nextResolve) {
    for (const suffix of ['.js', '.ts', '/index.js', '/index.ts']) {
        const url = new URL(base + suffix, context.parentURL);
        if (existsSync(fileURLToPath(url))) {
            return nextResolve(url.href, context);
        }
    }
    return null;
}

// Installed core `.ts` sources (src/core/data/*) are loaded through Node 24 type stripping; their
// extensionless relative, `src/…` alias and admin SDK subpath imports are resolved here.
registerHooks({
    resolve(specifier, context, nextResolve) {
        // CommonJS internals (lodash) resolve natively.
        if (context.conditions?.includes('require')) {
            return nextResolve(specifier, context);
        }
        if (specifier.endsWith('.twig')) {
            return { url: 'data:text/javascript,export default ""', shortCircuit: true };
        }
        if (specifier.startsWith('lodash/') && !specifier.endsWith('.js')) {
            return nextResolve(`${specifier}.js`, context);
        }
        // Deep SDK imports of the core sources (the package `exports` map does not list them).
        if (specifier.startsWith('@shopware-ag/meteor-admin-sdk/')) {
            const file = new URL(`node_modules/${specifier}${specifier.endsWith('.js') ? '' : '.js'}`, ADMIN);
            return nextResolve(file.href, context);
        }
        if (specifier.startsWith('src/')) {
            return resolveWithSuffix(new URL(specifier, ADMIN).href, context, nextResolve)
                ?? nextResolve(specifier, context);
        }
        if (specifier.startsWith('.') && !/\.[cm]?[jt]s$|\.json$/.test(specifier)) {
            return resolveWithSuffix(specifier, context, nextResolve) ?? nextResolve(specifier, context);
        }
        return nextResolve(specifier, context);
    },
});

const SDK = '../../../../../muckiware/master/Resources/app/administration/node_modules/@shopware-ag/meteor-admin-sdk/es';
export const Criteria = (await import(`${SDK}/data/Criteria.js`)).default;
export const EntityCollection = (await import(`${SDK}/_internals/data/EntityCollection.js`)).default;

// The date filter reproduces core format.utils date(): user time zone, year numeric, month long,
// day numeric, hour + minute numeric, overridable by options.
export const env = { userTimeZone: 'Europe/Berlin' };

globalThis.Shopware = {
    compatConfig: {},
    Context: { api: { apiContext: true } },
    Mixin: { getByName: () => ({}) },
    Data: { Criteria, EntityCollection },
    Filter: {
        getByName(name) {
            assert.equal(name, 'date');
            return (value, options = {}) => new Intl.DateTimeFormat('de-DE', {
                timeZone: options.skipTimezoneConversion ? undefined : env.userTimeZone,
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                hour: 'numeric',
                minute: 'numeric',
                ...options,
            }).format(new Date(value));
        },
    },
};

export const MODULE = '../../src/Resources/app/administration/src/module/mucki-fg-family-games';

/** Plain object exposing state, computed getters and bound methods like a component instance. */
export function makeVm(options, state) {
    const vm = { ...state };
    for (const [name, def] of Object.entries(options.computed ?? {})) {
        const get = typeof def === 'function' ? def : def.get;
        Object.defineProperty(vm, name, { get: () => get.call(vm), configurable: true });
    }
    for (const [name, fn] of Object.entries(options.methods ?? {})) {
        vm[name] = fn.bind(vm);
    }
    return vm;
}

export function aclWith(...granted) {
    return { can: (privilege) => granted.includes(privilege) };
}

/** Minimal admin entity: plain properties plus the isNew() flag of core Entity. */
export function entity(data, { isNew = false } = {}) {
    return { ...data, isNew: () => isNew };
}

export function collection(entityName, items = [], source = `/${entityName.replace(/_/g, '-')}`) {
    return new EntityCollection(source, entityName, Shopware.Context.api, new Criteria(1, 25), items);
}
