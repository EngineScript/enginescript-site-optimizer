/**
 * The full ESLint configuration: the WordPress JavaScript coding standards and
 * this project's settings from eslint.config.mjs (modern JavaScript rules).
 * npm run lint:js, and so CI, runs this file.
 *
 * The "recommended-with-formatting" set checks formatting with ESLint's own
 * rules. The plain "recommended" set hands formatting to Prettier, whose
 * output does not match the WordPress style without the WordPress fork.
 *
 * The other EngineScript plugins also check their admin scripts against the
 * browsers WordPress supports. This plugin ships no JavaScript, so that check
 * is left out; add it back with eslint-plugin-compat if a script is added.
 */
import wordpress from '@wordpress/eslint-plugin';
import { ignores, projectConfigs } from './eslint.config.mjs';

export default [ ignores, ...wordpress.configs[ 'recommended-with-formatting' ], ...projectConfigs ];
