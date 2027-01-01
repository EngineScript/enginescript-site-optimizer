<?php
/**
 * Base class for the unit suite.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\TestCase;

/**
 * Starts every test from a clean record of calls, no stored option, and no notices.
 */
abstract class EsOptimizerTestCase extends TestCase {

	/**
	 * Reset the stand-ins for WordPress.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reset();
	}

	/**
	 * Leave nothing behind for the next test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->reset();
		parent::tearDown();
	}

	/**
	 * Clear the recorded calls, the stored option, the notices, the field descriptions, the admin menu, and the address, which picks the page.
	 *
	 * @return void
	 */
	private function reset(): void {
		es_optimizer_test_reset();
		delete_option( 'es_optimizer_options' );
		delete_option( 'es_optimizer_autoload_changes' );
		delete_option( 'es_optimizer_history' );
		$GLOBALS['wp_settings_errors'] = array();
		unset( $GLOBALS['es_optimizer_field_descriptions'], $GLOBALS['menu'], $GLOBALS['submenu'], $GLOBALS['pagenow'] );
		$_GET = array();
	}

	/**
	 * Store the plugin's option, starting from the defaults.
	 *
	 * @param array<string, mixed> $values Values to store over the defaults.
	 * @return void
	 */
	protected function store_options( array $values ): void {
		update_option( 'es_optimizer_options', array_merge( es_optimizer_get_default_options(), $values ) );
	}

	/**
	 * Read what the history has noted, the oldest first.
	 *
	 * @return array<int, array{0: string, 1: int, 2: array<int, string>, 3: string}> Action, number of items, names, and post type.
	 */
	protected static function history(): array {
		return array_map( static fn ( array $entry ): array => array( $entry['action'], $entry['count'], $entry['names'], $entry['scope'] ), es_optimizer_history_get() );
	}

	/**
	 * Return what a callback prints.
	 *
	 * @param callable $callback Callback that prints.
	 * @return string Printed output.
	 */
	protected function capture( callable $callback ): string {
		ob_start();

		try {
			$callback();
		} finally {
			$output = (string) ob_get_clean();
		}

		return $output;
	}

	/**
	 * Check that a button stands once above and once below a list, and that no ID is on the page twice.
	 *
	 * The table is named by the heading above it.
	 *
	 * @param string $button Part of the button's markup.
	 * @param string $html   Page with one list that has rows.
	 * @return void
	 */
	protected function assert_button_above_and_below( string $button, string $html ): void {
		[ $above, $list ] = explode( '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">', $html );
		$below            = explode( '</table>', $list )[1];

		$this->assertSame( 1, substr_count( $above, $button ), 'Above the list.' );
		$this->assertSame( 1, substr_count( $below, $button ), 'Below the list.' );
		$this->assertSame( 1, substr_count( $above, '<h2 id="es-optimizer-list-title">' ) );
		$this->assertStringNotContainsString( '<p class="submit">', $html, 'Every button is in a paragraph of its own already.' );

		preg_match_all( '/ id="([^"]*)"/', $html, $ids );
		$this->assertSame( array(), array_keys( array_filter( array_count_values( $ids[1] ), static fn ( int $count ): bool => $count > 1 ) ), 'IDs that are on the page twice.' );
	}

	/**
	 * Check that every element of some markup is closed, in the right order.
	 *
	 * @param string $html Markup without named entities.
	 * @return void
	 */
	protected function assert_elements_are_closed( string $html ): void {
		$before = libxml_use_internal_errors( true );
		$parsed = simplexml_load_string( '<div>' . str_replace( ' required', '', $html ) . '</div>' );
		$errors = array_map( static fn ( LibXMLError $error ): string => trim( $error->message ), libxml_get_errors() );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );

		$this->assertSame( array(), $errors );
		$this->assertInstanceOf( SimpleXMLElement::class, $parsed );
	}

	/**
	 * Check that a list can be read on a narrow screen, where WordPress shows no headings.
	 *
	 * Each row has a primary cell with the button that opens the other cells, and each of those
	 * carries the heading of its column.
	 *
	 * @param string $html Page with one list that has rows.
	 * @return void
	 */
	protected function assert_cells_name_their_columns( string $html ): void {
		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8">' . $html );
		libxml_clear_errors();
		$xpath    = new DOMXPath( $document );
		$table    = '//table[contains(@class, "wp-list-table")]';
		$headings = $xpath->query( $table . '/thead/tr/th' );
		$rows     = $xpath->query( $table . '/tbody/tr' );
		$names    = array();

		foreach ( $headings as $index => $heading ) {
			$names[] = trim( $heading->textContent );
			$this->assertSame( 0 === $index, str_contains( $heading->getAttribute( 'class' ), 'column-primary' ), 'The first heading alone is the primary one.' );
		}

		$this->assertGreaterThan( 0, $rows->length );

		foreach ( $rows as $row ) {
			$cells = $xpath->query( 'td[not(contains(@class, "check-column"))]', $row );
			$this->assertSame( count( $names ), $cells->length );

			foreach ( $cells as $index => $cell ) {
				$this->assertSame( 0 === $index, str_contains( $cell->getAttribute( 'class' ), 'column-primary' ) );
				$this->assertSame( 0 === $index ? 1 : 0, $xpath->query( './/button[@type="button"][@class="toggle-row"]', $cell )->length );
				$this->assertSame( 0 === $index ? '' : $names[ $index ], $cell->getAttribute( 'data-colname' ) );
			}
		}
	}

	/**
	 * The notices registered so far, as setting/code/type triples.
	 *
	 * @return array<int, string> One entry per notice.
	 */
	protected function notice_keys(): array {
		$keys = array();

		foreach ( (array) $GLOBALS['wp_settings_errors'] as $error ) {
			$keys[] = $error['setting'] . '/' . $error['code'] . '/' . $error['type'];
		}

		return $keys;
	}

	/**
	 * The messages of the notices registered so far.
	 *
	 * @return array<int, string> Messages.
	 */
	protected function notice_messages(): array {
		return array_column( (array) $GLOBALS['wp_settings_errors'], 'message' );
	}

	/**
	 * The recorded calls to remove_action() and remove_filter(), as "hook callback priority" lines.
	 *
	 * @return array<int, string> One line per removal.
	 */
	protected function removals(): array {
		return array_map(
			static fn ( array $removal ): string => $removal[0] . ' ' . $removal[1] . ' ' . $removal[2],
			$GLOBALS['es_optimizer_test']['removed']
		);
	}
}
