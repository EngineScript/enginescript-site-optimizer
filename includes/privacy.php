<?php
/**
 * Account privacy: what visitors can learn about the accounts, and two ways into the site that can be closed.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Error codes with which WordPress says whether an account exists, or that only its password was wrong. It says
 * that application passwords are off only after it has found the account.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_LOGIN_ERROR_CODES = [
	'invalid_username',
	'invalid_email',
	'incorrect_password',
	'application_passwords_disabled',
	'application_passwords_disabled_for_user',
];

/**
 * Error codes with which the lost-password form says that an account does not exist, or may not reset its password.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_LOST_PASSWORD_ERROR_CODES = [ 'invalid_email', 'invalidcombo', 'no_password_reset' ];

/**
 * Register the hooks of the account privacy settings. Each one reads its setting when it runs.
 *
 * Called when the plugin loads: another plugin may ask who the current user is early in plugins_loaded, which
 * makes WordPress check an application password.
 *
 * @since 2.8.0
 */
function es_optimizer_privacy_init(): void {
	add_filter( 'wp_is_application_passwords_available', 'es_optimizer_privacy_filter_app_passwords', PHP_INT_MAX );

	add_filter( 'xmlrpc_enabled', 'es_optimizer_privacy_filter_xmlrpc', PHP_INT_MAX );
	add_filter( 'wp_xmlrpc_server_class', 'es_optimizer_privacy_refuse_xmlrpc', PHP_INT_MAX );
	add_filter( 'wp_headers', 'es_optimizer_privacy_filter_headers', PHP_INT_MAX );
	add_action( 'init', 'es_optimizer_privacy_remove_rsd_link' );

	add_filter( 'request', 'es_optimizer_privacy_filter_request', PHP_INT_MAX );
	add_filter( 'wp_sitemaps_add_provider', 'es_optimizer_privacy_filter_sitemap', PHP_INT_MAX, 2 );
	add_filter( 'oembed_response_data', 'es_optimizer_privacy_filter_embed', PHP_INT_MAX );

	add_filter( 'rest_request_before_callbacks', 'es_optimizer_privacy_filter_rest_users', PHP_INT_MAX, 3 );
	add_filter( 'comment_class', 'es_optimizer_privacy_filter_comment_class', PHP_INT_MAX );
	add_filter( 'authenticate', 'es_optimizer_privacy_filter_login_error', PHP_INT_MAX );
	add_filter( 'rest_authentication_errors', 'es_optimizer_privacy_filter_login_error', PHP_INT_MAX );
	add_action( 'lost_password', 'es_optimizer_privacy_answer_lost_password', PHP_INT_MAX );
	add_filter( 'wp_login_errors', 'es_optimizer_privacy_filter_confirmation' );
	add_action( 'lostpassword_post', 'es_optimizer_privacy_answer_shop_lost_password', PHP_INT_MAX, 2 );
	add_filter( 'woocommerce_lost_password_confirmation_message', 'es_optimizer_privacy_filter_shop_confirmation' );
}

/**
 * Switch off application passwords. Stored ones are kept.
 *
 * @since 2.8.0
 * @param mixed $available Incoming value from WordPress or another plugin.
 * @return mixed False when disabled; otherwise the original value.
 */
function es_optimizer_privacy_filter_app_passwords( mixed $available ): mixed {
	return es_optimizer_is_option_enabled( 'disable_app_passwords' ) ? false : $available;
}

/**
 * Tell WordPress, and the plugins that ask it, that XML-RPC is off.
 *
 * @since 2.8.0
 * @param mixed $enabled Incoming value from WordPress or another plugin.
 * @return mixed False when disabled; otherwise the original value.
 */
function es_optimizer_privacy_filter_xmlrpc( mixed $enabled ): mixed {
	return es_optimizer_is_option_enabled( 'disable_xmlrpc' ) ? false : $enabled;
}

/**
 * Refuse a request to xmlrpc.php, just before WordPress would create the server that answers it.
 *
 * The xmlrpc_enabled filter stops only the methods that need a login, and leaves pingbacks and other public
 * methods open.
 *
 * @since 2.8.0
 * @param mixed $server_class Name of the server class.
 * @return mixed Name of the server class, while XML-RPC is on.
 */
function es_optimizer_privacy_refuse_xmlrpc( mixed $server_class ): mixed {
	if ( es_optimizer_is_option_enabled( 'disable_xmlrpc' ) ) {
		// In an XML-RPC request, wp_die() leaves the status as it is.
		status_header( 403 );
		wp_die( esc_html__( 'XML-RPC is turned off on this site.', 'enginescript-site-optimizer' ), '', 403 );
	}

	return $server_class;
}

/**
 * Leave out the header that tells other sites where to send a pingback.
 *
 * @since 2.8.0
 * @param mixed $headers Headers by name.
 * @return mixed Headers by name.
 */
function es_optimizer_privacy_filter_headers( mixed $headers ): mixed {
	if ( is_array( $headers ) && es_optimizer_is_option_enabled( 'disable_xmlrpc' ) ) {
		unset( $headers['X-Pingback'] );
	}

	return $headers;
}

/**
 * Remove the RSD link from the page head, because it leads to the XML-RPC address.
 *
 * @since 2.8.0
 */
function es_optimizer_privacy_remove_rsd_link(): void {
	if ( es_optimizer_is_option_enabled( 'disable_xmlrpc' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
	}
}

/**
 * Check whether the current user may see who the other users are: people who write posts, or manage users.
 *
 * The block editor reads the list of users to show the author of a post.
 *
 * @since 2.8.0
 * @return bool Whether they may.
 */
function es_optimizer_privacy_may_see_users(): bool {
	return current_user_can( 'edit_posts' ) || current_user_can( 'list_users' );
}

/**
 * Check whether an address such as ?author=1 is closed for the current user, because usernames are hidden.
 *
 * It leads to the address of the author page, which has the username in it. With plain permalinks it is the author
 * page itself, and stays open.
 *
 * @since 2.8.0
 * @return bool Whether it is closed.
 */
function es_optimizer_privacy_closes_author_numbers(): bool {
	return es_optimizer_is_option_enabled( 'hide_usernames' )
		&& ! in_array( get_option( 'permalink_structure' ), [ '', false ], true )
		&& ! es_optimizer_privacy_may_see_users();
}

/**
 * Answer "not found" to a request for an author page that is closed.
 *
 * @since 2.8.0
 * @param mixed $query_vars Query variables of the request.
 * @return mixed Query variables.
 */
function es_optimizer_privacy_filter_request( mixed $query_vars ): mixed {
	// The lists of the admin area are requests too, and use the same variables.
	if ( ! is_array( $query_vars ) || is_admin() ) {
		return $query_vars;
	}

	$by_number = ! empty( $query_vars['author'] );

	if ( ! $by_number && empty( $query_vars['author_name'] ) ) {
		return $query_vars;
	}

	$closed = es_optimizer_is_option_enabled( 'disable_author_pages' ) || ( $by_number && es_optimizer_privacy_closes_author_numbers() );

	return $closed ? [ 'error' => '404' ] : $query_vars;
}

/**
 * Leave the authors out of WordPress's sitemap.
 *
 * @since 2.8.0
 * @param mixed $provider Provider of a sitemap.
 * @param mixed $name     Its name.
 * @return mixed The provider, or false for the one of the authors.
 */
function es_optimizer_privacy_filter_sitemap( mixed $provider, mixed $name ): mixed {
	return 'users' === $name && ( es_optimizer_is_option_enabled( 'hide_usernames' ) || es_optimizer_is_option_enabled( 'disable_author_pages' ) ) ? false : $provider;
}

/**
 * Name the site instead of the author when another site embeds a post.
 *
 * @since 2.8.0
 * @param mixed $data Data of the embed.
 * @return mixed Data of the embed.
 */
function es_optimizer_privacy_filter_embed( mixed $data ): mixed {
	if ( ! is_array( $data ) ) {
		return $data;
	}

	$hide = es_optimizer_is_option_enabled( 'hide_usernames' );

	if ( $hide ) {
		$data['author_name'] = get_bloginfo( 'name' );
	}

	if ( $hide || es_optimizer_is_option_enabled( 'disable_author_pages' ) ) {
		$data['author_url'] = get_home_url();
	}

	return $data;
}

/**
 * Refuse a request for the users in the REST API by someone who may not see them.
 *
 * It runs before WordPress looks up the user, so that the answer is the same for every ID. An account can always
 * read itself, which its profile screen needs.
 *
 * @since 2.8.0
 * @param mixed $response The answer so far: null, or an error.
 * @param mixed $handler  Handler of the route.
 * @param mixed $request  Request.
 * @return mixed The answer so far, or an error.
 */
function es_optimizer_privacy_filter_rest_users( mixed $response, mixed $handler, mixed $request ): mixed {
	unset( $handler );

	if ( ! $request instanceof WP_REST_Request || 1 !== preg_match( '#^/wp/v2/users(?:/([^/]+))?(?:/|$)#i', $request->get_route(), $matches ) ) {
		return $response;
	}

	if ( ! es_optimizer_is_option_enabled( 'hide_usernames' ) || es_optimizer_privacy_may_see_users() ) {
		return $response;
	}

	if ( in_array( strtolower( $matches[1] ?? '' ), [ 'me', (string) get_current_user_id() ], true ) ) {
		return $response;
	}

	return new WP_Error(
		'rest_user_cannot_view',
		__( 'Sorry, you are not allowed to list users.', 'enginescript-site-optimizer' ),
		[ 'status' => rest_authorization_required_code() ]
	);
}

/**
 * Leave the username out of the classes that WordPress gives a comment by someone with an account.
 *
 * @since 2.8.0
 * @param mixed $classes Classes of the comment.
 * @return mixed Classes of the comment.
 */
function es_optimizer_privacy_filter_comment_class( mixed $classes ): mixed {
	if ( ! is_array( $classes ) || ! es_optimizer_is_option_enabled( 'hide_usernames' ) ) {
		return $classes;
	}

	return array_values( array_filter( $classes, static fn ( mixed $name ): bool => ! is_string( $name ) || ! str_starts_with( $name, 'comment-author-' ) ) );
}

/**
 * Give the same answer to a login with an unknown name as to one with a wrong password.
 *
 * The code is the same too: the login form empties its first field for an unknown name only. WooCommerce's form
 * and the REST API show the error as well.
 *
 * @since 2.8.0
 * @param mixed $result The result so far: a user, an error, or another value.
 * @return mixed The result, or the one error for all of these cases.
 */
function es_optimizer_privacy_filter_login_error( mixed $result ): mixed {
	if ( ! $result instanceof WP_Error || ! in_array( $result->get_error_code(), ES_SITE_OPTIMIZER_LOGIN_ERROR_CODES, true ) || ! es_optimizer_is_option_enabled( 'hide_usernames' ) ) {
		return $result;
	}

	return new WP_Error(
		'incorrect_password',
		__( '<strong>Error:</strong> The username, the email address, or the password is not correct.', 'enginescript-site-optimizer' ),
		[ 'status' => 401 ]
	);
}

/**
 * Lead the lost-password form to the same page for an unknown name as for a known one.
 *
 * WordPress runs this action before it shows the form again. An error about something else, such as an empty
 * field or an email that could not be sent, is still shown.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads the address that WordPress itself would lead to.
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect ends the request.
 * @param mixed $errors Errors of the form.
 */
function es_optimizer_privacy_answer_lost_password( mixed $errors ): void {
	if ( ! $errors instanceof WP_Error || ! es_optimizer_is_option_enabled( 'hide_usernames' ) ) {
		return;
	}

	$codes = $errors->get_error_codes();

	if ( [] === $codes || [] !== array_diff( $codes, ES_SITE_OPTIMIZER_LOST_PASSWORD_ERROR_CODES ) ) {
		return;
	}

	// The address that WordPress leads to when the account exists, unchanged, so that both cases end on the same page.
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- WordPress's form has no nonce, and wp_safe_redirect() cleans the address and keeps it on this site.
	$target = $_POST['redirect_to'] ?? $_GET['redirect_to'] ?? '';

	wp_safe_redirect( is_string( $target ) && '' !== $target && '0' !== $target ? $target : 'wp-login.php?checkemail=confirm' );
	exit;
}

/**
 * Get the text that a visitor reads after the lost-password form, whether the account exists or not.
 *
 * @since 2.8.0
 * @return string Text.
 */
function es_optimizer_privacy_get_confirmation(): string {
	return __( 'If there is an account with this username or email address, it gets an email with a link to set a new password. If no email arrives, check the spelling and your spam folder.', 'enginescript-site-optimizer' );
}

/**
 * Say on the login screen that an email was sent only if the account exists.
 *
 * @since 2.8.0
 * @param mixed $errors Errors and messages of the login screen.
 * @return mixed Errors and messages.
 */
function es_optimizer_privacy_filter_confirmation( mixed $errors ): mixed {
	if ( $errors instanceof WP_Error && in_array( 'confirm', $errors->get_error_codes(), true ) && es_optimizer_is_option_enabled( 'hide_usernames' ) ) {
		$errors->remove( 'confirm' );
		$errors->add( 'confirm', esc_html( es_optimizer_privacy_get_confirmation() ), 'message' );
	}

	return $errors;
}

/**
 * Lead WooCommerce's lost-password form to the same page for an unknown name as for a known one.
 *
 * WooCommerce has checked the form before it runs this action, and would show its own error next.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Tells WooCommerce's form from WordPress's own.
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect ends the request.
 * @param mixed $errors Errors that other plugins added.
 * @param mixed $user   The user, or false for an unknown name.
 */
function es_optimizer_privacy_answer_shop_lost_password( mixed $errors, mixed $user ): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce has checked its nonce.
	if ( $user instanceof WP_User || ! isset( $_POST['wc_reset_password'] ) || ! function_exists( 'wc_get_account_endpoint_url' ) ) {
		return;
	}

	if ( ! $errors instanceof WP_Error || $errors->has_errors() || ! es_optimizer_is_option_enabled( 'hide_usernames' ) ) {
		return;
	}

	wp_safe_redirect( add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) ) );
	exit;
}

/**
 * Say on WooCommerce's page that an email was sent only if the account exists.
 *
 * @since 2.8.0
 * @param mixed $message Text of WooCommerce, which escapes the result.
 * @return mixed Text.
 */
function es_optimizer_privacy_filter_shop_confirmation( mixed $message ): mixed {
	return es_optimizer_is_option_enabled( 'hide_usernames' ) ? es_optimizer_privacy_get_confirmation() : $message;
}
