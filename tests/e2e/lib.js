/*
 * Shared helpers for the browser tests: configuration, WP-CLI, checks, login, forms, and axe.
 * See tests/e2e/README.md for the environment variables.
 */

const AxeBuilder = require('@axe-core/playwright').default;
const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

function required(name) {
	const value = process.env[name];
	if (!value) {
		console.error(`Set ${name}; see tests/e2e/README.md.`);
		process.exit(2);
	}
	return value;
}

const BASE = (process.env.E2E_BASE_URL || 'http://127.0.0.1:8894').replace(/\/$/, '');
const PASS = required('E2E_ADMIN_PASSWORD');
const WP_CLI = JSON.parse(required('E2E_WP_CLI'));
const SERVER_ROOT = process.env.E2E_PHP_SERVER_ROOT || '';
const OUT = process.env.E2E_OUT || os.tmpdir();

const state = { checks: 0, failures: 0, results: [] };

/** Record one check. */
function check(engine, label, ok, detail) {
	state.checks++;
	if (!ok) {
		state.failures++;
	}
	const line = `${ok ? 'PASS' : 'FAIL'} [${engine}] ${label}${ok || detail === undefined ? '' : ` :: ${JSON.stringify(detail).slice(0, 400)}`}`;
	state.results.push(line);
	console.log(line);
}

/** Run WP-CLI on the site and return its standard output. */
function wp(...args) {
	const run = spawnSync(WP_CLI[0], [...WP_CLI.slice(1), ...args], { encoding: 'utf8' });
	return (run.stdout || '').split('\n').filter((line) => !/Deprecated|_load_textdomain|^Notice/.test(line)).join('\n').trim();
}

/** Evaluate PHP on the site and parse the JSON it prints last. */
function php(code) {
	const out = wp('eval', code);
	try {
		return JSON.parse(out.split('\n').pop());
	} catch {
		return { error: out };
	}
}

/** Serve a local WordPress folder with PHP's built-in server on the site's port and the next one. */
function startServers() {
	if (!SERVER_ROOT) {
		return [];
	}
	const port = Number(new URL(BASE).port || 80);
	return [port, port + 1].map((each) => spawn('php', ['-d', 'error_reporting=E_ALL&~E_DEPRECATED', '-S', `127.0.0.1:${each}`, '-t', SERVER_ROOT], { stdio: 'ignore' }));
}

/** Submit a form and wait until the next page has loaded: a new document, not the old one. */
async function submitForm(page, button) {
	const origin = await page.evaluate(() => performance.timeOrigin);
	await button.click();
	await page.waitForFunction((before) => performance.timeOrigin !== before && document.readyState === 'complete', origin, { timeout: 120000, polling: 250 });
}

async function login(page) {
	await page.goto(`${BASE}/wp-login.php`);
	await page.fill('#user_login', 'admin');
	await page.fill('#user_pass', PASS);
	await submitForm(page, page.locator('#wp-submit'));
}

/**
 * Check a screen of the plugin with axe-core, limited to the plugin's own markup: the screen's
 * .wrap, or the first element a Playwright selector finds (such as a row on the Plugins screen).
 */
async function axe(page, engine, label, selector = '') {
	let target = '#wpbody-content .wrap';
	if (selector) {
		await page.locator(selector).first().evaluate((node) => node.setAttribute('data-e2e-axe', '1'));
		target = '[data-e2e-axe="1"]';
	}
	const result = await new AxeBuilder({ page }).include(target).analyze();
	check(engine, `axe: ${label}`, result.violations.length === 0, result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`));
}

/** The plugin's lines in the site's debug.log. */
function pluginLogLines() {
	const log = wp('eval', "$f = WP_CONTENT_DIR . '/debug.log'; echo file_exists($f) ? file_get_contents($f) : '';");
	return log.split('\n').filter((line) => /enginescript-site-optimizer/.test(line) && !/wp-cli\.phar/.test(line));
}

/** Run each engine (or the one named on the command line), then report and exit. */
async function runEngines(name, engines, run, after) {
	const servers = startServers();
	await new Promise((resolve) => setTimeout(resolve, servers.length > 0 ? 1500 : 0));
	try {
		const only = process.argv[2];
		for (const [engine, launcher] of engines) {
			if (!only || only === engine) {
				await run(engine, launcher);
			}
		}
	} finally {
		for (const server of servers) {
			server.kill();
		}
		after();
	}
	console.log(`\n${state.checks - state.failures} of ${state.checks} checks passed.`);
	fs.writeFileSync(path.join(OUT, `${name}-browser-results.txt`), `${state.results.join('\n')}\n`);
	process.exit(state.failures === 0 ? 0 : 1);
}

module.exports = { BASE, OUT, check, wp, php, submitForm, login, axe, pluginLogLines, runEngines, path };
