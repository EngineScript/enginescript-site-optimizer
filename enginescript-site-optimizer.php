<?php
/**
 * Plugin Name: EngineScript Site Optimizer
 * Plugin URI: https://github.com/EngineScript/enginescript-site-optimizer
 * Description: Configure optional WordPress features and resource hints.
 * Version: 2.3.0
 * Author: EngineScript
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: enginescript-site-optimizer
 * Domain Path: /languages
 * Requires at least: 7.0
 * Requires PHP: 8.3
 *
 * @package EngineScript_Site_Optimizer
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	return;
}

// Define plugin version.
if ( ! defined( 'ES_SITE_OPTIMIZER_VERSION' ) ) {
	define( 'ES_SITE_OPTIMIZER_VERSION', '2.3.0' );
}

if ( ! defined( 'ES_SITE_OPTIMIZER_FILE' ) ) {
	define( 'ES_SITE_OPTIMIZER_FILE', __FILE__ );
}

require_once __DIR__ . '/includes/options.php';
require_once __DIR__ . '/includes/autoload.php';
require_once __DIR__ . '/includes/autoload-insight.php';
require_once __DIR__ . '/includes/autoload-page.php';
require_once __DIR__ . '/includes/postmeta.php';
require_once __DIR__ . '/includes/postmeta-page.php';
require_once __DIR__ . '/includes/coupons.php';
require_once __DIR__ . '/includes/coupons-page.php';
require_once __DIR__ . '/includes/users.php';
require_once __DIR__ . '/includes/users-page.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/bootstrap.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-es-optimizer-autoload-command.php';
	require_once __DIR__ . '/includes/class-es-optimizer-meta-command.php';
}
