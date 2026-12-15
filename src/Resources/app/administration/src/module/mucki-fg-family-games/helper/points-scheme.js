/**
 * Pure helpers for editing a FamilyGames points scheme (rows of `{ place, points }`).
 *
 * All functions return new arrays with new row objects; inputs are never mutated.
 * Mirrors the server rules of FamilyGamesPlugin\Scoring\PointsScheme: places 1..n
 * without gaps, points integer >= 0. An empty scheme is valid (every place gives 0).
 */

/**
 * @param {Array<{place: number, points: number}>} rows
 * @returns {Array<{place: number, points: number}>}
 */
export function renumber(rows) {
    return rows.map((row, index) => ({ ...row, place: index + 1 }));
}

/**
 * Appends a row: first row gets 1 point, every further row max(0, last.points - 1).
 * A non-integer last value (half-edited row) yields 0 instead of NaN.
 *
 * @param {Array<{place: number, points: number}>} rows
 * @returns {Array<{place: number, points: number}>}
 */
export function addRow(rows) {
    if (rows.length === 0) {
        return [{ place: 1, points: 1 }];
    }

    const lastPoints = rows[rows.length - 1].points;
    const points = Number.isInteger(lastPoints) ? Math.max(0, lastPoints - 1) : 0;

    return renumber([...rows, { place: rows.length + 1, points }]);
}

/**
 * Removes the row at `index` and renumbers the remaining rows.
 *
 * @param {Array<{place: number, points: number}>} rows
 * @param {number} index
 * @returns {Array<{place: number, points: number}>}
 */
export function removeRow(rows, index) {
    return renumber(rows.filter((_row, rowIndex) => rowIndex !== index));
}

/**
 * Places must be exactly 1..n in order, points strict integers >= 0. Empty is valid.
 *
 * @param {unknown} rows
 * @returns {boolean}
 */
export function isValid(rows) {
    if (!Array.isArray(rows)) {
        return false;
    }

    return rows.every((row, index) => row !== null
        && typeof row === 'object'
        && row.place === index + 1
        && Number.isInteger(row.points)
        && row.points >= 0);
}
