<?php
/**
 * WordPress doubles for the history, loaded by the unit bootstrap.
 *
 * They do not establish native behavior; the integration and end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
	/**
	 * Check text for bytes that are not valid UTF-8.
	 *
	 * @param string $text  Text.
	 * @param bool   $strip Whether to put a replacement character in their place, as WordPress does since 6.9.
	 * @return string Valid text; empty when it is not valid and nothing is to be replaced.
	 */
	function wp_check_invalid_utf8( string $text, bool $strip = false ): string {
		if ( mb_check_encoding( $text, 'UTF-8' ) ) {
			return $text;
		}

		$before = mb_substitute_character();
		mb_substitute_character( 0xFFFD );
		$scrubbed = mb_scrub( $text, 'UTF-8' );
		mb_substitute_character( $before );

		return $strip ? $scrubbed : '';
	}
}

if ( ! function_exists( '_n_noop' ) ) {
	/**
	 * Keep the texts for one and for several, to choose between them later.
	 *
	 * @param string $singular Text for one.
	 * @param string $plural   Text for several.
	 * @param string $domain   Text domain.
	 * @return array<array-key, string> Texts.
	 */
	function _n_noop( string $singular, string $plural, string $domain = 'default' ): array {
		return array( 'singular' => $singular, 'plural' => $plural, 'domain' => $domain );
	}
}

if ( ! function_exists( 'translate_nooped_plural' ) ) {
	/**
	 * Choose between the texts of _n_noop().
	 *
	 * @param array<array-key, string> $texts  Texts.
	 * @param int                      $number Number.
	 * @param string                   $domain Text domain.
	 * @return string Text.
	 */
	function translate_nooped_plural( array $texts, int $number, string $domain = 'default' ): string {
		return _n( $texts['singular'], $texts['plural'], $number, $domain );
	}
}
