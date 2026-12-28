// The checks that run on every screen of both sides. To add one, write a module like marks.mjs and list it here.
import marks from './marks.mjs';

/**
 * @typedef {object} Check
 * @property {string} name
 * @property {(page: object, ctx: { shot: object, side: string }) => Promise<object>} run
 *   Runs on the ready page; the fields it returns go into the screen's result in <side>.json.
 * @property {(page: object, result: object, side: string) => Promise<void>} [draw]
 *   Draws on the page just before the screenshot (not in `check`).
 * @property {(result: object, side: string) => string[]} problems
 *   One line per problem starting with ❌ (counted; the exit code is 1), plus any hint lines.
 * @property {(result: object) => string} [status]  Short text for the console line, e.g. "2/2 marks".
 * @property {{ title: string, lines: (result: object, side: string) => string[] }} [section]
 *   A section of report.md, filled screen by screen.
 */

/** @type {Check[]} */
export const checks = [marks];
