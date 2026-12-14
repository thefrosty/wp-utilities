/**
 * Shared utilities for wp-utilities scripts.
 * Registered as the script module `@thefrosty/wp-utilities/functions`:
 * `import { isNumeric } from '@thefrosty/wp-utilities/functions'`.
 * @module @thefrosty/wp-utilities/functions
 */

/**
 * Is the value a number, or a string holding one?
 * @link https://stackoverflow.com/a/16655847/558561
 * @param {*} value
 * @returns {boolean}
 */
export const isNumeric = (value) =>
  (typeof value === 'number' || typeof value === 'string') &&
  !Number.isNaN(value - Number.parseFloat(value))

export default { isNumeric }
