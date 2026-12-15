/**
 * Maps an Admin API error (axios rejection) to a localized snippet key plus the server detail,
 * so DAL restrict violations and FamilyGames write-guard violations become readable notifications.
 */
const SNIPPETS_BY_CODE = {
    FRAMEWORK__DELETE_RESTRICTED: 'mucki-fg-family-games.error.deleteRestricted',
    FAMILY_GAMES_INVALID_POINTS_SCHEME: 'mucki-fg-family-games.error.invalidPointsScheme',
    FAMILY_GAMES_HAS_RESULTS: 'mucki-fg-family-games.error.hasResults',
};

const GENERIC_SNIPPET = 'mucki-fg-family-games.error.generic';

/**
 * @param {unknown} exception
 * @returns {{snippet: string, detail: string}}
 */
export function describeApiError(exception) {
    const errors = exception?.response?.data?.errors;
    const list = Array.isArray(errors) ? errors : [];
    const known = list.find((error) => SNIPPETS_BY_CODE[error?.code] !== undefined);

    if (known) {
        return { snippet: SNIPPETS_BY_CODE[known.code], detail: String(known.detail ?? '') };
    }

    const detail = list[0]?.detail ?? exception?.message ?? '';

    return { snippet: GENERIC_SNIPPET, detail: String(detail) };
}
