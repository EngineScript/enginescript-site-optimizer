<?php
/**
 * Tests for the settings that stop emails to the administrator.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Which emails each setting stops, and that an email about a failure is never stopped.
 */
final class AdminEmailsTest extends EsOptimizerTestCase {

	/**
	 * Build an update as WordPress passes it to the filters.
	 *
	 * @param mixed $result Result: true for a success.
	 * @return stdClass Update.
	 */
	private static function update( mixed $result ): stdClass {
		return (object) array( 'name' => 'Sample', 'result' => $result );
	}

	/**
	 * With everything off, each callback gives back what it got.
	 *
	 * @return void
	 */
	public function test_everything_off_changes_nothing(): void {
		foreach ( array( true, false, 'other' ) as $value ) {
			$this->assertSame( $value, es_optimizer_emails_filter_new_user( $value ) );
			$this->assertSame( $value, es_optimizer_emails_filter_shop_password_change( $value ) );
			$this->assertSame( $value, es_optimizer_emails_filter_core_update( $value, 'success' ) );
			$this->assertSame( $value, es_optimizer_emails_filter_updates( $value, array( self::update( true ) ) ) );
		}
		es_optimizer_emails_stop_password_change();
		$this->assertSame( array(), $this->removals() );
	}

	/**
	 * Each setting stops its own email, and none of the others.
	 *
	 * @return void
	 */
	public function test_each_setting_stops_its_own_email(): void {
		$answers = function ( string $option ): array {
			$this->store_options( array( $option => 1 ) );
			$GLOBALS['es_optimizer_test']['removed'] = array();
			es_optimizer_emails_stop_password_change();

			return array(
				'new user'      => es_optimizer_emails_filter_new_user( true ),
				'shop disabled' => es_optimizer_emails_filter_shop_password_change( false ),
				'removed'       => $this->removals(),
				'core'          => es_optimizer_emails_filter_core_update( true, 'success' ),
				'plugins'       => es_optimizer_emails_filter_updates( true, array( self::update( true ) ) ),
			);
		};
		$nothing = array( 'new user' => true, 'shop disabled' => false, 'removed' => array(), 'core' => true, 'plugins' => true );

		$this->assertSame( array_merge( $nothing, array( 'new user' => false ) ), $answers( 'disable_new_user_emails' ) );
		$this->assertSame( array_merge( $nothing, array( 'shop disabled' => true, 'removed' => array( 'after_password_reset wp_password_change_notification 10' ) ) ), $answers( 'disable_reset_emails' ) );
		$this->assertSame( array_merge( $nothing, array( 'core' => false, 'plugins' => false ) ), $answers( 'disable_update_emails' ) );
	}

	/**
	 * An email about an update that failed is always sent, also when other updates of the same run went well.
	 *
	 * @return void
	 */
	public function test_an_email_about_a_failure_is_never_stopped(): void {
		$this->store_options( array( 'disable_update_emails' => 1 ) );
		foreach ( array( 'fail', 'critical', 'manual', '', null ) as $type ) {
			$this->assertTrue( es_optimizer_emails_filter_core_update( true, $type ), (string) $type );
		}
		$this->assertTrue( es_optimizer_emails_filter_core_update( true ), 'Without the kind of email.' );

		$good = self::update( true );
		foreach ( array( new WP_Error( 'download_failed', 'No.' ), false, null, 1, 'true' ) as $result ) {
			$this->assertTrue( es_optimizer_emails_filter_updates( true, array( self::update( $result ) ) ) );
			$this->assertTrue( es_optimizer_emails_filter_updates( true, array( $good, self::update( $result ), $good ) ), 'One of several.' );
		}
		$this->assertTrue( es_optimizer_emails_filter_updates( true, array( $good, new stdClass() ) ), 'An update without a result.' );
		$this->assertTrue( es_optimizer_emails_filter_updates( true, array( $good, array( 'result' => true ) ) ), 'Not an update of WordPress.' );
		$this->assertTrue( es_optimizer_emails_filter_updates( true, 'other' ) );
		$this->assertTrue( es_optimizer_emails_filter_updates( true ), 'Without the updates.' );
		$this->assertFalse( es_optimizer_emails_filter_updates( true, array( 'a' => $good, 'b' => $good ) ), 'All went well.' );
	}

	/**
	 * An email that another plugin has stopped stays stopped.
	 *
	 * @return void
	 */
	public function test_an_email_that_is_stopped_stays_stopped(): void {
		$this->store_options( array( 'disable_new_user_emails' => 1, 'disable_reset_emails' => 1, 'disable_update_emails' => 1 ) );

		$this->assertFalse( es_optimizer_emails_filter_new_user( false ) );
		$this->assertTrue( es_optimizer_emails_filter_shop_password_change( true ) );
		$this->assertFalse( es_optimizer_emails_filter_core_update( false, 'fail' ) );
		$this->assertFalse( es_optimizer_emails_filter_updates( false, array( self::update( false ) ) ) );
	}

	/**
	 * The help says which emails stay, so that nobody waits for one that no longer comes.
	 *
	 * @return void
	 */
	public function test_the_help_says_what_still_arrives(): void {
		es_optimizer_load_admin_files();
		$help = es_optimizer_get_option_help();

		$this->assertStringContainsString( 'New users still get their own email.', $help['disable_new_user_emails']['effect'] );
		$this->assertStringContainsString( 'sends the person the link', $help['disable_reset_emails']['effect'] );
		$this->assertStringContainsString( 'WordPress still sends its emails about updates that failed.', $help['disable_update_emails']['effect'] );
	}
}
