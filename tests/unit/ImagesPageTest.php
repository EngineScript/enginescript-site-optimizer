<?php
/**
 * Tests for the Large Images page: requests, notices, what is said about a check, and the list.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/images-page.php with the doubles from the bootstrap.
 */
final class ImagesPageTest extends EsOptimizerTestCase {

	/**
	 * Address of the page, as the markup holds it.
	 */
	private const ADDRESS = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=images';

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Uploads folder.
	 *
	 * @var string
	 */
	private $folder;

	/**
	 * Start with an empty database and an empty uploads folder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database  = new Es_Optimizer_Test_Sqlite();
		$this->folder    = sys_get_temp_dir() . '/es-optimizer-images-page-' . bin2hex( random_bytes( 6 ) );
		$GLOBALS['wpdb'] = $this->database;
		mkdir( $this->folder );

		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder;
	}

	/**
	 * Remove the request, the database, the folder, and the kept scan.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		es_optimizer_test_remove_folder( $this->folder );
		unset( $_SERVER['REQUEST_METHOD'], $GLOBALS['wpdb'] );
		$_POST = array();
		delete_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION );
		parent::tearDown();
	}

	/**
	 * Store an image in the Media Library.
	 *
	 * @param string               $file   File.
	 * @param int                  $bytes  Size of the file.
	 * @param array<string, mixed> $meta   Other metadata, and fields of the post.
	 * @param int                  $width  Width.
	 * @param int                  $height Height.
	 * @return int ID.
	 */
	private function add( string $file, int $bytes, array $meta = array(), int $width = 1600, int $height = 1200 ): int {
		return es_optimizer_test_add_image( $this->database, $file, $width, $height, $bytes, $meta );
	}

	/**
	 * Post a form of the page.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return array<string, mixed>|null Query arguments of the address that follows, or null when the page is shown.
	 */
	private function post( array $fields ): ?array {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
		$url                       = es_optimizer_images_process_request();

		if ( null === $url ) {
			return null;
		}

		$this->assertStringStartsWith( 'https://site.example/wp-admin/options-general.php?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $found );

		return $found;
	}

	/**
	 * Post a form that stops the request, and get the message.
	 *
	 * @param mixed $action Action.
	 * @param int   $status Status of the answer.
	 * @return string Message.
	 */
	private function die_message( mixed $action, int $status ): string {
		try {
			$this->post( array( 'es_optimizer_images_action' => $action ) );
		} catch ( Es_Optimizer_Test_Die $error ) {
			$this->assertSame( $status, $error->getCode() );

			return $error->getMessage();
		}

		$this->fail( 'The request was not stopped.' );
	}

	/**
	 * Print the page.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string Markup.
	 */
	private function page( array $args = array() ): string {
		$_GET = $args;
		$page = $this->capture( 'es_optimizer_images_render_tab' );
		$this->assert_elements_are_closed( $page );

		return $page;
	}

	/**
	 * Get the texts of the cells of the list on a page.
	 *
	 * @param string $page Markup.
	 * @return array<int, array<int, string>> Texts by row.
	 */
	private static function cells( string $page ): array {
		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8">' . str_replace( '<br />', ' / ', $page ) );
		libxml_clear_errors();
		$rows = array();

		foreach ( $document->getElementsByTagName( 'tr' ) as $row ) {
			$cells = array_map( static fn ( DOMNode $cell ): string => trim( $cell->textContent ), iterator_to_array( $row->getElementsByTagName( 'td' ) ) );
			$rows  = array() === $cells ? $rows : array( ...$rows, array_values( $cells ) );
		}

		return $rows;
	}

	/**
	 * Nothing happens without the page's own form.
	 *
	 * @return void
	 */
	public function test_nothing_happens_without_the_form(): void {
		$this->assertNull( es_optimizer_images_process_request() );
		$this->assertNull( $this->post( array( 'es_optimizer_content_action' => 'scan' ) ) );

		$_POST                     = array( 'es_optimizer_images_action' => 'scan' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_images_process_request() );

		$this->page();
		$this->assertNull( es_optimizer_images_get_scan(), 'Opening the page starts no check.' );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_images_handle_request' ) );
	}

	/**
	 * A request needs the capability and the nonce, and an action of this page.
	 *
	 * @return void
	 */
	public function test_who_may_start_a_check(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'upload_files' );
		$this->assertSame( 'You do not have sufficient permissions to check the images.', $this->die_message( 'scan', 403 ) );
		$this->assertArrayNotHasKey( 'nonce_checked', array_filter( $GLOBALS['es_optimizer_test'] ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );

		foreach ( array( 'delete', array( 'scan' ), '' ) as $action ) {
			$this->assertSame( 'Unknown action.', $this->die_message( $action, 400 ) );
		}

		$GLOBALS['es_optimizer_test']['nonce_ok'] = false;
		$this->assertSame( 'The link you followed has expired.', $this->die_message( 'scan', 0 ), 'The stand-in for the check of WordPress gives no status.' );
		$this->assertSame( array( 'es_optimizer_images' ), array_unique( $GLOBALS['es_optimizer_test']['nonce_checked'] ) );
		$this->assertNull( es_optimizer_images_get_scan() );
	}

	/**
	 * A check leads back to the page. Only the button to go on keeps what was read before.
	 *
	 * @return void
	 */
	public function test_check_action(): void {
		$back = array( 'page' => 'es-optimizer-settings', 'tab' => 'images', 'es_notice' => 'scanned' );

		foreach ( array( 'scan_on' => 1234, 'scan' => 0 ) as $action => $images ) {
			es_optimizer_images_save_scan( array( 'images' => 1234 ) + es_optimizer_images_new_scan() );
			$this->assertSame( $back, $this->post( array( 'es_optimizer_images_action' => $action ) ) );
			$this->assertSame( $images, es_optimizer_images_get_scan()['images'] ?? null );
		}

		unset( $GLOBALS['wpdb'] );
		$this->assertSame( array_merge( $back, array( 'es_notice' => 'scan_failed' ) ), $this->post( array( 'es_optimizer_images_action' => 'scan' ) ) );
	}

	/**
	 * Notices, with their type.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Code, type, and text.
	 */
	public static function notices(): array {
		return array(
			'finished' => array( 'scanned', 'success', 'The check is finished.' ),
			'stopped'  => array( 'scan_paused', 'info', 'The check is not finished: it stopped to keep the request short. Continue it below.' ),
			'failed'   => array( 'scan_failed', 'error', 'The check could not read the database, or could not keep its result. Try again.' ),
			'unknown'  => array( 'other', 'error', 'The check could not read the database, or could not keep its result. Try again.' ),
		);
	}

	/**
	 * The page says what became of a check.
	 *
	 * @param string $code Code.
	 * @param string $type Type.
	 * @param string $text Text.
	 * @return void
	 */
	#[DataProvider( 'notices' )]
	public function test_notices( string $code, string $type, string $text ): void {
		$page = $this->page( array( 'es_notice' => $code ) );
		$this->assertMatchesRegularExpression( '~<div[^>]*class="[^"]*notice-' . $type . '\b[^>]*><p>' . preg_quote( $text, '~' ) . '</p>~', $page );
		$this->assertStringNotContainsString( $text, $this->page() );
	}

	/**
	 * Before the first check, the page has one button and no list. The help text names the limits.
	 *
	 * @return void
	 */
	public function test_page_before_a_check(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<h2>Large Images</h2>', $page );
		$this->assertStringContainsString( '<p>The images of this site have not been checked yet.</p>', $page );
		$this->assertSame( 1, substr_count( $page, '<form method="post" action="' . self::ADDRESS . '"' ) );
		$this->assertStringContainsString( '<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_images" /><input type="hidden" name="es_optimizer_images_action" value="scan"', $page );
		$this->assertStringContainsString( '</form><span class="description">Each click works for about 15 seconds at most.</span></div>', $page );
		$this->assertStringContainsString( 'value="Check the images"', $page );
		$this->assertStringNotContainsString( '<table', $page );
		$this->assertStringContainsString( 'what is enough for the web: 1,920 pixels on the longer side, and one byte for every six pixels, which is 338 KB for 1,920 by 1,080 pixels.', $page );
		$this->assertStringContainsString( 'An image is listed when it is more than 50% larger than that,', $page );
		$this->assertStringContainsString( es_optimizer_images_get_help()['effect'], $page );
	}

	/**
	 * A check that stopped can go on, and its list shows what was found so far.
	 *
	 * @return void
	 */
	public function test_page_of_a_check_that_stopped(): void {
		$this->add( 'a.jpg', 900000 );
		$this->add( 'b.jpg', 900000 );
		es_optimizer_images_scan( false, 0.0 );
		$page = $this->page();

		$this->assertMatchesRegularExpression( '~<p>Not finished yet; stopped [^<]+\. Images read so far: 1\. Time so far: 0\.\d\d seconds\.</p>~', $page );
		$this->assertSame( 1, preg_match_all( '~name="es_optimizer_images_action" value="scan_on" />\s*<input[^>]*value="Continue the check"~', $page ) );
		$this->assertSame( 1, preg_match_all( '~name="es_optimizer_images_action" value="scan" />\s*<input[^>]*value="Check again from the start"~', $page ) );
		$this->assertCount( 1, self::cells( $page ) );

		es_optimizer_images_scan( true );
		$this->assertStringNotContainsString( 'scan_on', $this->page() );
	}

	/**
	 * What is said about a check.
	 *
	 * @return void
	 */
	public function test_description_of_a_check(): void {
		$scan     = array( 'is_done' => true, 'time' => 1700000000, 'images' => 1234, 'seconds' => 2.345 ) + es_optimizer_images_new_scan();
		$describe = static fn ( array $values ): array => array_slice( es_optimizer_images_describe_scan( $values + $scan ), 1 );
		$none     = 'None of these images is much larger than it should be.';

		$this->assertSame( array( 'Checked ' . es_optimizer_autoload_format_time( 1700000000 ) . '. Images read: 1,234. Time: 2.35 seconds.', $none ), es_optimizer_images_describe_scan( $scan ) );
		$this->assertSame( array( '1 image is much larger than it should be. A smaller version could save about 200.0 KB.' ), $describe( array( 'count' => 1, 'saving' => 204800 ) ) );
		$this->assertSame( array( '1,200 images are much larger than they should be. Smaller versions could save about 200.0 KB in all.' ), $describe( array( 'count' => 1200, 'saving' => 204800 ) ) );
		$this->assertStringStartsWith( '1 large image is not listed, because a smaller copy of it in a newer format is stored beside it.', $describe( array( 'copies' => 1 ) )[1] );
		$this->assertStringStartsWith( '2 large images are not listed, because smaller copies of them', $describe( array( 'copies' => 2 ) )[1] );
		$this->assertStringStartsWith( 'WordPress made a smaller version of 1 image when it was uploaded, and keeps the original beside it: 4.0 KB.', $describe( array( 'originals' => 1, 'original_bytes' => 4096 ) )[1] );
		$this->assertStringStartsWith( 'WordPress made smaller versions of 2 images when they were uploaded, and keeps the originals beside them: 4.0 KB.', $describe( array( 'originals' => 2, 'original_bytes' => 4096 ) )[1] );
		$this->assertSame( array( $none, '1 image was not checked, because its file is missing or cannot be read.' ), $describe( array( 'unread' => 1 ) ) );
		$this->assertSame( array( $none, '2 images were not checked, because their files are missing or cannot be read.' ), $describe( array( 'unread' => 2 ) ) );
		$this->assertCount( 4, $describe( array( 'copies' => 1, 'originals' => 1, 'unread' => 1 ) ) );
	}

	/**
	 * Without a large image there is no list.
	 *
	 * @return void
	 */
	public function test_page_without_large_images(): void {
		$this->add( 'a.jpg', 1000 );
		es_optimizer_images_scan( false );
		$page = $this->page();

		$this->assertStringContainsString( 'None of these images is much larger than it should be.', $page );
		$this->assertStringNotContainsString( 'es-optimizer-list-title', $page );
		$this->assertStringContainsString( 'value="Check again from the start"', $page );
	}

	/**
	 * The list says what is wrong with each image, and where it belongs.
	 *
	 * @return void
	 */
	public function test_list(): void {
		$GLOBALS['es_optimizer_test']['content_posts'][900] = array( 'post_title' => 'Home & <b>garden</b>' );
		$GLOBALS['es_optimizer_test']['content_posts'][901] = array( 'post_title' => 'Private' );
		$GLOBALS['es_optimizer_test']['not_editable']       = array( 901 );

		$photo = $this->add( '2027/01/photo-scaled.jpg', 3000000, array( 'post' => array( 'post_parent' => 900, 'post_title' => ' A "photo" <i>x</i> ' ), 'sizes' => array( 'thumbnail' => array( 'file' => 'photo-150x150.jpg' ) ) ), 2560, 1920 );
		$png   = $this->add( 'graphic.png', 900000, array( 'post' => array( 'post_parent' => 901, 'post_title' => ' ' ) ) );
		$this->add( 'wide.png', 30000, array( 'post' => array( 'post_parent' => 999 ) ), 4000, 3000 );
		es_optimizer_images_scan( false );
		$page = $this->page();
		$rows = self::cells( $page );

		$this->assertSame(
			array(
				array( 'A "photo" x / photo-scaled.jpg / Edit A "photo" x | View the file A "photo" xShow more details', '2,560 by 1,920 pixels', '2,929.7 KB, JPEG', '2,479.7 KB (84%). It should have 450 KB or less.', 'More than 1,920 pixels on a side. It could be compressed more.', 'Home & garden' ),
				array( "Without a title (ID $png) / graphic.png / Edit Without a title (ID $png) | View the file Without a title (ID $png)Show more details", '1,600 by 1,200 pixels', '878.9 KB, PNG', '566.4 KB (64%). It should have 313 KB or less.', 'WebP or AVIF needs much less than PNG.', 'Private' ),
				array( 'wide / wide.png / Edit wide | View the file wideShow more details', '4,000 by 3,000 pixels', '29.3 KB, PNG', 'Hardly any in file size', 'More than 1,920 pixels on a side.', 'No post or page' ),
			),
			$rows
		);
		$this->assert_cells_name_their_columns( $page );
		$this->assertMatchesRegularExpression( '~id="es-optimizer-list-title"[^>]*>Images that are much larger than they should be</h2>\s*<p>An image can be large on purpose, [^<]+ in either case\.</p>\s*<table~', $page );
		$this->assertMatchesRegularExpression( '~</table><p>The list shows the full version of each image\. [^<]+ where else it is used\.</p>~', $page );
		$this->assertStringContainsString( '<td class="column-image column-primary"><img src="https://site.example/thumbnail-' . $photo . '.jpg" alt="" /><strong>A &quot;photo&quot; x</strong>', $page );
		$this->assertSame( 1, substr_count( $page, '<img' ), 'Without a small version, the large image itself would load here.' );
		$this->assertStringContainsString( '<a href="https://site.example/wp-admin/post.php?post=' . $photo . '&#038;action=edit">Edit<span class="screen-reader-text"> A &quot;photo&quot; x</span></a> | <a href="https://site.example/wp-content/uploads/2027/01/photo-scaled.jpg">View the file<span', str_replace( '&amp;', '&#038;', $page ) );
		$this->assertSame( 1, preg_match( '~post=900[^"]*">Home &amp; garden</a></td>~', $page ) );
		$this->assertStringNotContainsString( 'post=901', $page );
		$this->assertStringNotContainsString( 'Page 1 of', $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );
		$this->assertStringNotContainsString( 'since the check', $page );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['parents_read'] );
	}

	/**
	 * Images that were deleted or made smaller since the check are not shown.
	 *
	 * @return void
	 */
	public function test_images_that_were_dealt_with(): void {
		$ids = array_map( fn ( string $name ): int => $this->add( $name . '.jpg', 900000 ), array( 'kept', 'deleted', 'binned', 'smaller', 'gone' ) );
		es_optimizer_images_scan( false );
		$this->assertCount( 5, self::cells( $this->page() ) );

		unset( $GLOBALS['es_optimizer_test']['content_posts'][ $ids[1] ] );
		$this->assertCount( 4, self::cells( $this->page() ) );
		$this->assertStringContainsString( '<p>1 image of this page of the list was deleted or made smaller since the check, so it is not shown.</p>', $this->page() );

		$GLOBALS['es_optimizer_test']['content_posts'][ $ids[2] ]['post_status'] = 'trash';
		es_optimizer_test_write_image( $this->folder . '/smaller.jpg', 'image/jpeg', 1600, 1200, 200000 );
		$GLOBALS['es_optimizer_test']['post_meta'][ $ids[4] ] = array();

		$page = $this->page();
		$this->assertCount( 1, self::cells( $page ) );
		$this->assertStringContainsString( '<p>4 images of this page of the list were deleted or made smaller since the check, so they are not shown.</p>', $page );

		unset( $GLOBALS['es_optimizer_test']['content_posts'][ $ids[0] ] );
		$page = $this->page();
		$this->assertStringNotContainsString( '<table', $page );
		$this->assertStringContainsString( '<p>5 images of this page', $page );
	}

	/**
	 * An image whose file is on another server is judged by what WordPress has stored.
	 *
	 * @return void
	 */
	public function test_image_on_another_server(): void {
		$this->add( 'away.jpg', 900000 );
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $this->folder . '/away.jpg' );
		es_optimizer_images_scan( false );
		// WordPress answers the question for post 0 with the post of the request.
		$GLOBALS['es_optimizer_test']['content_posts'][0] = array( 'post_title' => 'The post of the request' );

		$cells = self::cells( $this->page() )[0] ?? array();
		$this->assertSame( array( '1,600 by 1,200 pixels', '878.9 KB, JPEG' ), array_slice( $cells, 1, 2 ) );
		$this->assertSame( 'No post or page', $cells[5] ?? '' );
	}

	/**
	 * A long list has pages. Only the images of the page are read.
	 *
	 * @return void
	 */
	public function test_pages_of_the_list(): void {
		$found = array();

		for ( $number = 1; $number <= ES_SITE_OPTIMIZER_IMAGES_PER_PAGE + 1; $number++ ) {
			$found[ 'key' . $number ] = array( 'id' => $this->add( $number . '.jpg', 900000 ), 'saving' => 1 );
		}

		es_optimizer_images_save_scan( array( 'is_done' => true, 'count' => 1500, 'found' => $found ) + es_optimizer_images_new_scan() );

		$page = $this->page();
		$this->assertCount( ES_SITE_OPTIMIZER_IMAGES_PER_PAGE, self::cells( $page ) );
		$this->assertCount( ES_SITE_OPTIMIZER_IMAGES_PER_PAGE, $GLOBALS['es_optimizer_test']['get_posts'][0]['post__in'] );
		$this->assertStringContainsString( 'Page 1 of 2. <a href="' . self::ADDRESS . '&amp;paged=2">Next page</a>', str_replace( '&#038;', '&amp;', $page ) );
		$this->assertStringContainsString( '<p>This list keeps 51 of the 1,500 images found, the ones with the largest savings. After you have dealt with these, check again for the others.</p>', $page );

		foreach ( array( '2', '99' ) as $paged ) {
			$page = $this->page( array( 'paged' => $paged ) );
			$this->assertCount( 1, self::cells( $page ) );
			$this->assertStringContainsString( '<br />51.jpg<br />', $page );
			$this->assertStringContainsString( 'Page 2 of 2.', $page );
		}

		$this->assertStringContainsString( '<br />1.jpg<br />', $this->page( array( 'paged' => '0' ) ) );
	}

	/**
	 * A format without a name is shown as it is, and small sizes have no decimals.
	 *
	 * @return void
	 */
	public function test_formats_and_sizes(): void {
		$this->assertSame( array( 'JPEG', 'WebP', 'AVIF', 'image/x' ), array_map( es_optimizer_images_name_format( ... ), array( 'image/jpeg', 'image/webp', 'image/avif', 'image/x' ) ) );
		$this->assertSame( array( '338 KB', '1,024.0 KB' ), array_map( es_optimizer_images_format_target( ... ), array( 345600, 1048576 ) ) );

		$image = static fn ( int $bytes ): array => array( 'mime' => 'image/jpeg', 'width' => 600, 'height' => 600, 'bytes' => $bytes, 'is_large' => true, 'has_copy' => false );
		$this->assertSame( 'Hardly any in file size', es_optimizer_images_describe_saving( $image( 61023 ) ) );
		$this->assertSame( '1.0 KB (1%). It should have 59 KB or less.', es_optimizer_images_describe_saving( $image( 61024 ) ) );
	}
}
