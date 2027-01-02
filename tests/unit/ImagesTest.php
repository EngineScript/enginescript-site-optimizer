<?php
/**
 * Tests for the check for large images: the limits, what is read from a file, and how the scan is kept.
 *
 * The queries run on an SQLite database in memory, and the files are in a folder of their own.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/images.php.
 */
final class ImagesTest extends EsOptimizerTestCase {

	/**
	 * Formats that the check lists.
	 */
	private const TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );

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
		$this->folder    = sys_get_temp_dir() . '/es-optimizer-images-' . bin2hex( random_bytes( 6 ) );
		$GLOBALS['wpdb'] = $this->database;
		mkdir( $this->folder );

		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder;
	}

	/**
	 * Remove the database, the folder, and the kept scan.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		es_optimizer_test_remove_folder( $this->folder );
		unset( $GLOBALS['wpdb'] );
		delete_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION );
		parent::tearDown();
	}

	/**
	 * Describe an image as the judge does.
	 *
	 * @param string $mime   MIME type without "image/".
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param int    $bytes  File size.
	 * @return array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} Image.
	 */
	private static function image( string $mime, int $width, int $height, int $bytes ): array {
		return array( 'mime' => 'image/' . $mime, 'width' => $width, 'height' => $height, 'bytes' => $bytes, 'is_large' => false, 'has_copy' => false );
	}

	/**
	 * Images at the limits: format, dimensions, file size, whether it is listed, and the size that it should have.
	 *
	 * @return array<string, array{0: string, 1: int, 2: int, 3: int, 4: bool, 5: int}> Cases.
	 */
	public static function limits(): array {
		return array(
			'half as heavy again'           => array( 'jpeg', 1920, 1080, 518400, false, 345600 ),
			'a byte more'                   => array( 'jpeg', 1920, 1080, 518401, true, 345600 ),
			'the same as WebP'              => array( 'webp', 1920, 1080, 518401, true, 345600 ),
			'the same as AVIF'              => array( 'avif', 1920, 1080, 518401, true, 345600 ),
			'lighter than it may be'        => array( 'jpeg', 1920, 1080, 200000, false, 200000 ),
			'a small one that saves little' => array( 'jpeg', 600, 600, 162399, false, 60000 ),
			'a small one that saves enough' => array( 'jpeg', 600, 600, 162400, true, 60000 ),
			'half as wide again'            => array( 'jpeg', 2880, 1620, 10000, false, 6667 ),
			'a pixel more'                  => array( 'jpeg', 2881, 1620, 10000, true, 6664 ),
			'half as high again'            => array( 'jpeg', 1620, 2880, 10000, false, 6667 ),
			'a pixel higher'                => array( 'jpeg', 1620, 2881, 10000, true, 6664 ),
			'twice as high as wide'         => array( 'jpeg', 2000, 4000, 10000, true, 4800 ),
			'a long screenshot'             => array( 'jpeg', 1900, 9000, 2800000, false, 2800000 ),
			'a screenshot of a phone'       => array( 'jpeg', 1200, 2900, 100000, false, 100000 ),
			'a wide and long screenshot'    => array( 'jpeg', 2881, 9000, 10000, true, 6664 ),
			'made by WordPress, and light'  => array( 'jpeg', 2560, 1920, 400000, false, 300000 ),
			'made by WordPress, and heavy'  => array( 'jpeg', 2560, 1920, 691201, true, 460800 ),
			'from a phone'                  => array( 'jpeg', 4032, 3024, 3000000, true, 460800 ),
			'a graphic'                     => array( 'png', 3200, 2000, 300000, true, 300000 ),
			'a graphic of a screen'         => array( 'png', 2560, 1600, 576000, false, 384000 ),
			'a photo as PNG'                => array( 'png', 1600, 1200, 3000000, true, 320000 ),
			'a small animation'             => array( 'gif', 400, 300, 170000, false, 68000 ),
			'an animation'                  => array( 'gif', 400, 300, 200000, true, 80000 ),
		);
	}

	/**
	 * An image is listed when it is more than half as large again as it should be.
	 *
	 * @param string $mime     MIME type without "image/".
	 * @param int    $width    Width.
	 * @param int    $height   Height.
	 * @param int    $bytes    File size.
	 * @param bool   $is_large Whether it is listed.
	 * @param int    $target   Size that it should have.
	 * @return void
	 */
	#[DataProvider( 'limits' )]
	public function test_limits( string $mime, int $width, int $height, int $bytes, bool $is_large, int $target ): void {
		$image = self::image( $mime, $width, $height, $bytes );
		$this->assertSame( $is_large, es_optimizer_images_is_large( $image ) );
		$this->assertSame( $target, es_optimizer_images_get_target( $image ) );
	}

	/**
	 * The side is never 0, because the target is divided by it.
	 *
	 * @return void
	 */
	public function test_side(): void {
		$this->assertSame( 1.0, es_optimizer_images_get_side( 0, 0 ) );
		$this->assertSame( 1.0, es_optimizer_images_get_side( 1, 9000 ) );
	}

	/**
	 * Each listed image has a reason.
	 *
	 * @return void
	 */
	public function test_reasons(): void {
		$reasons = static fn ( string $mime, int $width, int $height, int $bytes ): array => es_optimizer_images_get_reasons( self::image( $mime, $width, $height, $bytes ) );

		$this->assertSame( array( 'compression' ), $reasons( 'jpeg', 1920, 1080, 518401 ) );
		$this->assertSame( array( 'compression' ), $reasons( 'webp', 1920, 1080, 518401 ) );
		$this->assertSame( array( 'compression' ), $reasons( 'avif', 1920, 1080, 518401 ) );
		$this->assertSame( array(), $reasons( 'jpeg', 1920, 1080, 518400 ) );
		$this->assertSame( array( 'pixels' ), $reasons( 'jpeg', 1921, 1080, 300000 ) );
		$this->assertSame( array( 'pixels', 'compression' ), $reasons( 'jpeg', 4000, 3000, 3000001 ) );
		$this->assertSame( array(), $reasons( 'png', 1600, 1200, 480000 ) );
		$this->assertSame( array( 'format' ), $reasons( 'png', 1600, 1200, 480001 ) );
		$this->assertSame( array( 'pixels' ), $reasons( 'png', 3200, 2000, 1000000 ) );

		foreach ( array( 'gif', 'bmp', 'tiff', 'heic', 'heif' ) as $mime ) {
			$this->assertSame( array( 'format' ), $reasons( $mime, 1600, 1200, 300000 ), $mime );
		}

		foreach ( self::limits() as $name => $case ) {
			if ( $case[4] ) {
				$this->assertNotSame( array(), $reasons( ...array_slice( $case, 0, 4 ) ), $name );
			}
		}
	}

	/**
	 * Judge a file with what WordPress has stored about it.
	 *
	 * @param string               $file File below the uploads folder.
	 * @param array<string, mixed> $meta Metadata.
	 * @param string               $mime MIME type of the entry.
	 * @return array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool}|null Result.
	 */
	private function judge( string $file, array $meta = array(), string $mime = 'image/jpeg' ): ?array {
		return es_optimizer_images_judge( array( 'file' => $file, 'mime' => $mime, 'meta' => $meta ), $this->folder );
	}

	/**
	 * Write a file into the uploads folder.
	 *
	 * @param string $file   File.
	 * @param int    $bytes  Its size.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param string $mime   MIME type.
	 * @return void
	 */
	private function write( string $file, int $bytes, int $width = 1600, int $height = 1200, string $mime = 'image/jpeg' ): void {
		es_optimizer_test_write_image( $this->folder . '/' . $file, $mime, $width, $height, $bytes );
	}

	/**
	 * The file says how large an image is, not what WordPress has stored about it.
	 *
	 * @return void
	 */
	public function test_the_file_has_the_last_word(): void {
		$this->write( '2027/01/a.jpg', 200000 );

		$stored = array( 'width' => 1600, 'height' => 1200, 'filesize' => 5000000 );
		$this->assertSame( self::image( 'jpeg', 1600, 1200, 200000 ), $this->judge( '2027/01/a.jpg', $stored ) );
		$this->assertArrayNotHasKey( 'heads_read', $GLOBALS['es_optimizer_test'], 'An image that is fine is not opened.' );

		$stored = array( 'width' => 4000, 'height' => 3000 );
		$this->assertSame( self::image( 'jpeg', 1600, 1200, 200000 ), $this->judge( '2027/01/a.jpg', $stored ), 'A plugin has scaled it down.' );
		$this->assertSame( array( $this->folder . '/2027/01/a.jpg' ), $GLOBALS['es_optimizer_test']['heads_read'] );

		$this->assertSame( self::image( 'jpeg', 1600, 1200, 200000 ), $this->judge( '2027/01/a.jpg' ), 'Nothing is stored.' );
		$this->assertSame( self::image( 'jpeg', 1600, 1200, 200000 ), $this->judge( '2027/01/a.jpg', array( 'width' => 1600 ) ) );

		$this->write( 'b.jpg', 900000, 1600, 1200, 'image/webp' );
		$this->assertSame( array( 'mime' => 'image/webp', 'is_large' => true ), array_intersect_key( (array) $this->judge( 'b.jpg', $stored ), array( 'mime' => 0, 'is_large' => 0 ) ), 'A plugin has changed its format and kept its name.' );
	}

	/**
	 * Without a file on this server, what WordPress has stored has to do.
	 *
	 * @return void
	 */
	public function test_files_that_cannot_be_read(): void {
		$stored = array( 'width' => 4000, 'height' => 3000, 'filesize' => 3000000 );
		$large  = array( 'is_large' => true ) + self::image( 'jpeg', 4000, 3000, 3000000 );
		ksort( $large );

		foreach ( array( 'missing.jpg', '', 'https://cdn.example/a.jpg', '/etc/a.jpg', '../a.jpg' ) as $file ) {
			$judged = (array) $this->judge( $file, $stored );
			ksort( $judged );
			$this->assertSame( $large, $judged, $file );
			$this->assertNull( $this->judge( $file ), $file );
			$this->assertNull( $this->judge( $file, array( 'width' => 4000, 'height' => 3000 ) ), $file );
			$this->assertNull( $this->judge( $file, array( 'width' => 4000, 'filesize' => 3000000 ) ), $file );
			$this->assertNull( $this->judge( $file, array( 'height' => 3000, 'filesize' => 3000000 ) ), $file );
		}

		file_put_contents( $this->folder . '/text.jpg', 'This is no image.' );
		$this->assertNull( $this->judge( 'text.jpg' ) );
	}

	/**
	 * An image has at least one pixel in each direction.
	 *
	 * @return void
	 */
	public function test_dimensions_in_a_file(): void {
		foreach ( array( array( 0, 5 ), array( 5, 0 ), array( 0, 0 ) ) as [ $width, $height ] ) {
			$this->write( 'a.png', 1000, $width, $height, 'image/png' );
			$this->assertSame( array(), es_optimizer_images_read_file( $this->folder . '/a.png' ) );
		}

		$this->write( 'a.png', 1000, 1, 1, 'image/png' );
		$this->assertSame( array( 'mime' => 'image/png', 'width' => 1, 'height' => 1 ), es_optimizer_images_read_file( $this->folder . '/a.png' ) );
	}

	/**
	 * Only files below the uploads folder on this server have a path.
	 *
	 * @return void
	 */
	public function test_paths(): void {
		$this->assertSame( '/up/2027/a b.jpg', es_optimizer_images_locate( '/up', '2027/a b.jpg' ) );

		foreach ( array( array( '', 'a.jpg' ), array( '/up', '' ), array( 's3://up', 'a.jpg' ), array( '/up', 'https://a.example/a.jpg' ), array( '/up', '/etc/passwd' ), array( '/up', '../a.jpg' ), array( '/up', 'b/../../a.jpg' ), array( '/up', 'C:/a.jpg' ) ) as [ $folder, $file ] ) {
			$this->assertSame( '', es_optimizer_images_locate( $folder, $file ), $folder . ' ' . $file );
		}
	}

	/**
	 * A smaller copy in a newer format counts in place of the image.
	 *
	 * @return void
	 */
	public function test_smaller_copies(): void {
		$this->write( 'a.jpg', 1000000 );
		$size = fn ( string $file = 'a.jpg' ): array => array_intersect_key( (array) $this->judge( $file ), array( 'mime' => 0, 'bytes' => 0, 'is_large' => 0, 'has_copy' => 0 ) );

		$this->assertSame( array( 'mime' => 'image/jpeg', 'bytes' => 1000000, 'is_large' => true, 'has_copy' => false ), $size() );

		foreach ( array( 'a.jpg.webp' => 900000, 'a.webp' => 800000, 'a-jpg.webp' => 700000, 'a.jpg.avif' => 600000, 'a.avif' => 500000, 'a-jpg.avif' => 400000 ) as $copy => $bytes ) {
			file_put_contents( $this->folder . '/' . $copy, str_repeat( 'a', $bytes ) );
			$judged = $size();
			ksort( $judged );
			$this->assertSame( array( 'bytes' => $bytes, 'has_copy' => true, 'is_large' => $bytes > 480000, 'mime' => str_ends_with( $copy, 'webp' ) ? 'image/webp' : 'image/avif' ), $judged, $copy );
		}

		$this->write( 'b.jpg', 1000000 );
		file_put_contents( $this->folder . '/b.webp', str_repeat( 'a', 1000000 ) );
		$this->assertFalse( $size( 'b.jpg' )['has_copy'], 'A copy of the same size helps nobody.' );

		$this->write( 'c.webp', 1000000, 1600, 1200, 'image/webp' );
		$this->assertFalse( $size( 'c.webp' )['has_copy'], 'The image itself is no copy.' );

		$this->write( 'plain', 1000000 );
		file_put_contents( $this->folder . '/plai.webp', 'a' );
		$this->assertSame( array( false, true ), array( $size( 'plain' )['has_copy'], $size( 'plain' )['is_large'] ), 'A file without an ending.' );
	}

	/**
	 * WordPress can put a video beside an animated GIF file, and uses it on the page.
	 *
	 * @return void
	 */
	public function test_video_of_an_animation(): void {
		$this->write( 'a.gif', 1000000, 600, 400, 'image/gif' );

		$judged = (array) $this->judge( 'a.gif', array(), 'image/gif' );
		$this->assertSame( array( true, false ), array( $judged['is_large'], $judged['has_copy'] ) );

		$judged = (array) $this->judge( 'a.gif', array( 'animated_video' => 'a.mp4' ), 'image/gif' );
		$this->assertSame( array( false, true ), array( $judged['is_large'], $judged['has_copy'] ) );
	}

	/**
	 * The original that WordPress keeps is measured apart from the image.
	 *
	 * @return void
	 */
	public function test_originals(): void {
		$this->write( '2027/a.jpg', 3000 );
		$this->write( '2027/a.heic', 500 );
		$this->write( 'b.jpg', 70 );
		$measure = fn ( string $file, array $meta ): int => es_optimizer_images_measure_original( array( 'file' => $file, 'mime' => 'image/jpeg', 'meta' => $meta ), $this->folder );

		$this->assertSame( 3000, $measure( '2027/a-scaled.jpg', array( 'original_image' => 'a.jpg' ) ) );
		$this->assertSame( 3500, $measure( '2027/a-scaled.jpg', array( 'original_image' => 'a.jpg', 'source_image' => 'a.heic' ) ) );
		$this->assertSame( 70, $measure( 'b-scaled.jpg', array( 'original_image' => 'b.jpg' ) ), 'Without folders for years.' );
		$this->assertSame( 0, $measure( '2027/a-scaled.jpg', array() ) );
		$this->assertSame( 0, $measure( '2027/a-scaled.jpg', array( 'original_image' => 'gone.jpg' ) ) );
		$this->assertSame( 0, $measure( '2027/a-scaled.jpg', array( 'original_image' => '../b.jpg' ) ) );
		$this->assertSame( 0, $measure( '2027/a-scaled.jpg', array( 'original_image' => array( 'a.jpg' ) ) ) );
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
	 * A check reads the whole Media Library, and keeps the large images, the ones with the largest savings first.
	 *
	 * @return void
	 */
	public function test_a_check(): void {
		$some  = $this->add( 'some.jpg', 700000 );
		$fine  = $this->add( 'fine.jpg', 200000, array( 'original_image' => 'original.jpg' ) );
		$much  = $this->add( 'much.png', 3000000 );
		$equal = $this->add( 'equal.webp', 700000 );
		$phone = $this->add( 'phone-scaled.jpg', 900000, array( 'original_image' => 'phone.jpg' ), 2560, 1920 );
		$this->write( 'original.jpg', 5000 );
		$this->write( 'phone.jpg', 3000 );
		$this->add( 'drawing.svg', 900000 );
		$this->add( 'trash.jpg', 900000, array( 'post' => array( 'post_status' => 'trash' ) ) );
		$this->add( 'other.jpg', 900000, array( 'post' => array( 'post_type' => 'page' ) ) );
		$this->add( 'copied.jpg', 900000 );
		$this->write( 'copied.webp', 1000 );

		foreach ( array( 'gone.jpg', 'lost.jpg' ) as $missing ) {
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			unlink( $this->folder . '/' . $this->file( $this->add( $missing, 0 ) ) );
		}

		$this->add( 'last.jpg', 1000 );

		$this->assertSame( 'scanned', es_optimizer_images_scan( false ) );
		$scan = es_optimizer_images_get_scan();

		$this->assertIsArray( $scan );
		$this->assertEqualsWithDelta( time(), $scan['time'], 2 );
		$this->assertGreaterThan( 0.0, $scan['seconds'] );
		$this->assertTrue( $scan['is_done'] );
		$this->assertSame( array( 'images' => 9, 'unread' => 2, 'copies' => 1, 'originals' => 2, 'original_bytes' => 8000, 'count' => 4 ), array_intersect_key( $scan, array_flip( array( 'images', 'unread', 'copies', 'originals', 'original_bytes', 'count' ) ) ) );
		$this->assertSame( array( $much => 2680000, $phone => 439200, $some => 380000, $equal => 380000 ), array_column( $scan['found'], 'saving', 'id' ) );
		$this->assertSame( array( $much, $phone, $some, $equal ), array_column( $scan['found'], 'id' ) );
		$this->assertSame( 3879200, $scan['saving'] );
		$this->assertNotContains( $fine, array_column( $scan['found'], 'id' ) );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION ], 'It does not load on every page.' );
	}

	/**
	 * Get the file of an image.
	 *
	 * @param int $image_id ID.
	 * @return string File below the uploads folder.
	 */
	private function file( int $image_id ): string {
		return (string) get_post_meta( $image_id, '_wp_attached_file', true );
	}

	/**
	 * A plugin for several languages has an entry of the same file for each language, which counts once.
	 *
	 * @return void
	 */
	public function test_entries_of_the_same_file(): void {
		$first = $this->add( 'a.jpg', 900000 );
		$this->add( 'a.jpg', 900000 );
		$this->add( '2027/a.jpg', 800000 );

		es_optimizer_images_scan( false );
		$scan = es_optimizer_images_get_scan();
		$this->assertSame( array( 3, 2, 580000 + 480000 ), array( $scan['images'] ?? 0, $scan['count'] ?? 0, $scan['saving'] ?? 0 ) );
		$this->assertSame( $first, array_values( $scan['found'] ?? array() )[0]['id'] ?? 0 );
	}

	/**
	 * Of several values of the same kind, WordPress uses the first.
	 *
	 * @return void
	 */
	public function test_the_first_of_several_values(): void {
		$image_id = $this->add( 'a.jpg', 900000 );
		$this->database->add_test_meta( $image_id, '_wp_attached_file', 'b.jpg' );
		$this->database->add_test_meta( $image_id, '_wp_attachment_metadata', serialize( array( 'width' => 1 ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As WordPress stores it.
		$this->database->add_test_meta( $image_id, '_wp_attachment_image_alt', 'c.jpg' );

		$images = es_optimizer_images_list_next( 0, self::TYPES );
		$this->assertSame( array( 'a.jpg', 1600 ), array( $images[ $image_id ]['file'] ?? '', $images[ $image_id ]['meta']['width'] ?? 0 ) );
		$this->assertSame( 'image/jpeg', $images[ $image_id ]['mime'] ?? '' );
		$this->assertSame( array(), es_optimizer_images_list_next( $image_id, self::TYPES ) );

		$this->database->query( "UPDATE wp_postmeta SET meta_value = 'broken' WHERE meta_key = '_wp_attachment_metadata'" );
		$this->assertSame( array(), es_optimizer_images_list_next( 0, self::TYPES )[ $image_id ]['meta'] ?? null );

		$this->database->query( 'DELETE FROM wp_postmeta' );
		$this->assertSame( array( $image_id => array( 'file' => '', 'mime' => 'image/jpeg', 'meta' => array() ) ), es_optimizer_images_list_next( 0, self::TYPES ), 'Nothing is stored about the image.' );
	}

	/**
	 * A check that runs out of time goes on where it stopped, with at least one image per click.
	 *
	 * @return void
	 */
	public function test_a_check_in_parts(): void {
		$ids = array( $this->add( 'a.jpg', 900000 ), $this->add( 'b.jpg', 200000 ), $this->add( 'c.jpg', 800000 ) );

		foreach ( $ids as $number => $image_id ) {
			$this->assertSame( 'scan_paused', es_optimizer_images_scan( 0 !== $number, 0.0 ) );
			$scan = es_optimizer_images_get_scan();
			$this->assertSame( array( $number + 1, $image_id, false ), array( $scan['images'] ?? 0, $scan['after'] ?? 0, $scan['is_done'] ?? null ) );
		}

		$seconds = $scan['seconds'] ?? 0.0;
		$this->assertSame( 'scanned', es_optimizer_images_scan( true, 0.0 ) );
		$scan = es_optimizer_images_get_scan();
		$this->assertSame( array( 3, 2, true ), array( $scan['images'] ?? 0, $scan['count'] ?? 0, $scan['is_done'] ?? null ) );
		$this->assertGreaterThan( $seconds, $scan['seconds'] ?? 0.0, 'The time of all parts.' );

		$this->assertSame( 'scan_paused', es_optimizer_images_scan( true, 0.0 ), 'A finished check starts again.' );
		$this->assertSame( 1, es_optimizer_images_get_scan()['images'] ?? 0 );
		$this->assertSame( 'scan_paused', es_optimizer_images_scan( false, 0.0 ), 'So does one that is not to go on.' );
		$this->assertSame( 1, es_optimizer_images_get_scan()['images'] ?? 0 );
	}

	/**
	 * A library is read in parts, and all of them in one click when there is time.
	 *
	 * @return void
	 */
	public function test_more_images_than_one_query_reads(): void {
		for ( $number = 0; $number <= ES_SITE_OPTIMIZER_IMAGES_BATCH; $number++ ) {
			$this->add( $number . '.jpg', 1000 );
		}

		$this->assertCount( ES_SITE_OPTIMIZER_IMAGES_BATCH, es_optimizer_images_list_next( 0, self::TYPES ) ?? array() );
		$this->database->queries = array();
		$this->assertSame( 'scanned', es_optimizer_images_scan( false ) );
		$this->assertSame( ES_SITE_OPTIMIZER_IMAGES_BATCH + 1, es_optimizer_images_get_scan()['images'] ?? 0 );
		$this->assertCount( 5, $this->database->queries, 'Two for each of the two parts, and one that finds no more.' );
	}

	/**
	 * A query that fails ends the check, and keeps what was read before.
	 *
	 * @return void
	 */
	public function test_a_check_that_fails(): void {
		$this->add( 'a.jpg', 900000 );
		$this->add( 'b.jpg', 900000 );
		es_optimizer_images_scan( false, 0.0 );

		foreach ( array( 'post_mime_type FROM', 'meta_value FROM' ) as $query ) {
			$this->database->failing = array( $query );
			$this->assertSame( 'scan_failed', es_optimizer_images_scan( true ), $query );
			$this->assertSame( array( 1, false ), array( es_optimizer_images_get_scan()['images'] ?? 0, es_optimizer_images_get_scan()['is_done'] ?? null ), $query );
		}

		$this->database->failing = array();
		$this->assertSame( 'scanned', es_optimizer_images_scan( true ) );
		$this->assertSame( 2, es_optimizer_images_get_scan()['count'] ?? 0 );

		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION );
		$this->assertSame( 'scan_failed', es_optimizer_images_scan( false ), 'The result could not be kept.' );
		unset( $GLOBALS['es_optimizer_test']['fail_update'], $GLOBALS['wpdb'] );
		$this->assertSame( 'scan_failed', es_optimizer_images_scan( true ) );
	}

	/**
	 * The list keeps the images with the largest savings; all of them are counted.
	 *
	 * @return void
	 */
	public function test_the_longest_list(): void {
		$scan   = es_optimizer_images_new_scan();
		$images = array();

		for ( $number = 1; $number <= ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND + 2; $number++ ) {
			$images[ $number ] = array( 'file' => $number . '.jpg', 'mime' => 'image/jpeg', 'meta' => array( 'width' => 1600, 'height' => 1200, 'filesize' => 1000000 + $number ) );
		}

		es_optimizer_images_note_all( $scan, $images, '', microtime( true ) + 60 );
		$this->assertSame( ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND + 2, $scan['count'] );
		$this->assertCount( ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND, $scan['found'] );
		$this->assertSame( array( ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND + 2, 3 ), array( array_values( $scan['found'] )[0]['id'], array_values( $scan['found'] )[ ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND - 1 ]['id'] ) );
	}

	/**
	 * A kept scan that is broken does no harm.
	 *
	 * @return void
	 */
	public function test_broken_scans(): void {
		foreach ( array( false, 'text', array(), array( 'found' => 'text' ) ) as $kept ) {
			update_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION, $kept );
			$this->assertNull( es_optimizer_images_get_scan() );
		}

		update_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION, array( 'found' => array() ) );
		$this->assertSame( es_optimizer_images_new_scan(), es_optimizer_images_get_scan(), 'Without a word about its end, it is not finished.' );

		update_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION, array( 'time' => array(), 'count' => '5', 'is_done' => 1, 'seconds' => '3', 'found' => array( 'text', 'a' => array( 'id' => '7' ), 8 => array( 'saving' => 9 ) ) ) );
		$this->assertSame(
			array( 'count' => 5, 'found' => array( 'a' => array( 'id' => 7, 'saving' => 0 ), 8 => array( 'id' => 0, 'saving' => 9 ) ) ) + es_optimizer_images_new_scan(),
			array_merge( array( 'count' => 0, 'found' => array() ), (array) es_optimizer_images_get_scan() )
		);
	}
}
