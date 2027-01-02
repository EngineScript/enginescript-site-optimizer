<?php
/**
 * Tests for the setting that turns off comments.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the setting closes and hides, and which comments it leaves alone.
 */
final class CommentsTest extends EsOptimizerTestCase {

	private const POST    = 11;
	private const PRODUCT = 12;
	private const MESSAGE = 13;

	/**
	 * Start with the setting on, and with a post, a product, and a message of Sensei LMS.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store_options( array( 'disable_comments' => 1 ) );
		// The entry 0 is the post that WordPress shows: get_post_type( 0 ) gives its type. Post 1 is a product too, so that
		// a wrong ID for "no post" shows.
		$GLOBALS['es_optimizer_test']['post_type_of'] = array( 0 => 'product', 1 => 'product', self::POST => 'post', self::PRODUCT => 'product', self::MESSAGE => 'sensei_message' );
		$GLOBALS['es_optimizer_test']['capabilities'] = array();
		$GLOBALS['es_optimizer_test']['comments']     = array(
			1 => new WP_Comment( 'comment', (string) self::POST ),
			2 => new WP_Comment( 'review', (string) self::PRODUCT ),
			3 => new WP_Comment( 'note', (string) self::POST ),
			4 => new WP_Comment( 'reaction', (string) self::POST ),
			5 => new WP_Comment( 'pingback', (string) self::POST ),
		);
	}

	/**
	 * Ask for a comment in the REST API.
	 *
	 * @param string $route Route.
	 * @return mixed Answer: null when WordPress goes on, or the code of the error.
	 */
	private static function rest( string $route ): mixed {
		$answer = es_optimizer_comments_filter_rest_item( null, array(), new WP_REST_Request( 'GET', $route ) );

		return $answer instanceof WP_Error ? $answer->get_error_code() : $answer;
	}

	/**
	 * With the setting off, each callback gives back what it got, and removes nothing.
	 *
	 * @return void
	 */
	public function test_off_changes_nothing(): void {
		$this->store_options( array() );
		$toolbar = new WP_Admin_Bar();
		$columns = array( 'title' => 'Title', 'comments' => 'Comments' );
		$list    = array( 'type' => 'comment', 'post__in' => array() );

		foreach ( array( true, false ) as $value ) {
			$this->assertSame( $value, es_optimizer_comments_filter_open( $value, self::POST ) );
			$this->assertSame( $value, es_optimizer_comments_filter_feed_link( $value ) );
			$GLOBALS['es_optimizer_test']['singular'] = 'product';
			$this->assertSame( $value, es_optimizer_comments_filter_post_feed_link( $value ) );
		}
		$this->assertSame( '3', es_optimizer_comments_filter_number( '3', self::POST ) );
		$this->assertSame( '/theme/comments.php', es_optimizer_comments_filter_template( '/theme/comments.php' ) );
		$this->assertSame( array( 'number' => 5 ), es_optimizer_comments_filter_widget( array( 'number' => 5 ), new WP_Widget_Recent_Comments() ) );
		$this->assertSame( '<ol></ol>', es_optimizer_comments_filter_block( '<ol></ol>', array(), new WP_Block() ) );
		$this->assertSame( $list, es_optimizer_comments_filter_rest_list( $list ) );
		$this->assertNull( self::rest( '/wp/v2/comments/1' ) );
		$this->assertSame( $columns, es_optimizer_comments_filter_columns( $columns, 'post' ) );

		$GLOBALS['es_optimizer_test']['comment_feed'] = true;
		es_optimizer_comments_refuse_feed();
		es_optimizer_comments_remove_menu();
		es_optimizer_comments_remove_toolbar_item( $toolbar );
		es_optimizer_comments_remove_meta_box( 'post' );
		es_optimizer_comments_init_dashboard();
		$this->assertSame( array(), $toolbar->removed );
		$this->assertArrayNotHasKey( 'gone', $GLOBALS['es_optimizer_test'] );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['hooks'] );
	}

	/**
	 * Posts are closed and have no comments; product reviews and the messages of Sensei LMS stay as they are.
	 *
	 * @return void
	 */
	public function test_posts_are_closed_and_reviews_and_messages_stay(): void {
		$this->assertFalse( es_optimizer_comments_filter_open( true, self::POST ) );
		$this->assertSame( '0', es_optimizer_comments_filter_number( '3', self::POST ) );
		$this->assertFalse( es_optimizer_comments_filter_open( true, (string) self::POST ), 'Some code passes the ID as text.' );
		$this->assertFalse( es_optimizer_comments_filter_open( true, 99 ), 'A post that does not exist.' );

		foreach ( array( self::PRODUCT, self::MESSAGE ) as $post_id ) {
			$this->assertTrue( es_optimizer_comments_filter_open( true, $post_id ) );
			$this->assertFalse( es_optimizer_comments_filter_open( false, $post_id ), 'A closed product stays closed.' );
			$this->assertSame( '3', es_optimizer_comments_filter_number( '3', $post_id ) );
		}
	}

	/**
	 * Without a post, the question is about the site, and not about the post that WordPress shows.
	 *
	 * @return void
	 */
	public function test_without_a_post_the_answer_is_for_the_site(): void {
		foreach ( array( 0, '0', '', null, false, -1, 'x', array( self::PRODUCT ) ) as $nothing ) {
			$this->assertTrue( es_optimizer_comments_are_off_on( $nothing ), var_export( $nothing, true ) );
		}
		$this->assertFalse( es_optimizer_comments_filter_open( true ) );
		$this->assertSame( '0', es_optimizer_comments_filter_number( '3' ) );
		$this->assertFalse( es_optimizer_comments_are_off_on( (string) self::PRODUCT ) );
	}

	/**
	 * A theme that asks for the comments of a post gets a template that exists and prints nothing.
	 *
	 * @return void
	 */
	public function test_the_template_is_empty(): void {
		$GLOBALS['es_optimizer_test']['the_id'] = self::POST;
		$template                               = es_optimizer_comments_filter_template( '/theme/comments.php' );
		$this->assertSame( realpath( dirname( __DIR__, 2 ) . '/includes/comments-template.php' ), realpath( $template ) );
		$this->assertSame( '', $this->capture( static fn () => require $template ) );

		$GLOBALS['es_optimizer_test']['the_id'] = self::PRODUCT;
		$this->assertSame( '/shop/reviews.php', es_optimizer_comments_filter_template( '/shop/reviews.php' ) );
	}

	/**
	 * The widget and the blocks with comments print nothing. Other widgets, and the number of reviews, stay.
	 *
	 * @return void
	 */
	public function test_widget_and_blocks_are_left_out(): void {
		$settings = array( 'number' => 5 );
		$this->assertFalse( es_optimizer_comments_filter_widget( $settings, new WP_Widget_Recent_Comments() ) );
		$this->assertSame( $settings, es_optimizer_comments_filter_widget( $settings, new stdClass() ) );
		$this->assertSame( $settings, es_optimizer_comments_filter_widget( $settings ) );

		$this->assertSame( '', es_optimizer_comments_filter_block( '<ol></ol>', array(), new WP_Block() ), 'The latest comments belong to no post.' );
		$this->assertSame( '', es_optimizer_comments_filter_block( '<div>3</div>', array(), new WP_Block( array( 'postId' => self::POST ) ) ) );
		$this->assertSame( '', es_optimizer_comments_filter_block( '<ol></ol>' ) );
		$this->assertSame( '<div>3</div>', es_optimizer_comments_filter_block( '<div>3</div>', array(), new WP_Block( array( 'postId' => self::PRODUCT ) ) ) );
	}

	/**
	 * A heading with nothing but the latest comments below it goes with them. Any other group stays.
	 *
	 * @return void
	 */
	public function test_the_heading_of_the_latest_comments_goes_with_them(): void {
		$group = static fn ( string ...$names ): array => array( 'innerBlocks' => array_map( static fn ( string $name ): array => array( 'blockName' => $name ), $names ) );
		$html  = '<div><h2>Recent Comments</h2></div>';

		$this->assertSame( '', es_optimizer_comments_filter_group( $html, $group( 'core/heading', 'core/latest-comments' ) ) );
		foreach ( array( $group(), $group( 'core/heading' ), $group( 'core/latest-comments' ), $group( 'core/heading', 'core/latest-posts' ), $group( 'core/heading', 'core/latest-comments', 'core/paragraph' ), array(), array( 'innerBlocks' => 'other' ), 'other' ) as $other ) {
			$this->assertSame( $html, es_optimizer_comments_filter_group( $html, $other ) );
		}
		$this->assertSame( $html, es_optimizer_comments_filter_group( $html ) );

		$this->store_options( array() );
		$this->assertSame( $html, es_optimizer_comments_filter_group( $html, $group( 'core/heading', 'core/latest-comments' ) ) );
	}

	/**
	 * The page head names no feed of comments, except the one of a product for its reviews.
	 *
	 * @return void
	 */
	public function test_feed_links(): void {
		$this->assertFalse( es_optimizer_comments_filter_feed_link( true ) );
		foreach ( array( '' => false, 'post' => false, 'product' => true, 'sensei_message' => true ) as $shown => $expected ) {
			$GLOBALS['es_optimizer_test']['singular'] = $shown;
			$this->assertSame( $expected, es_optimizer_comments_filter_post_feed_link( false ), $shown );
		}
	}

	/**
	 * Feeds that are asked for, and whether they are refused.
	 *
	 * @return array<string, array{0: bool, 1: string, 2: int, 3: bool}> Comment feed, post type, post ID, refused.
	 */
	public static function feeds(): array {
		return array(
			'all comments'          => array( true, '', 0, true ),
			'a category page'       => array( true, '', self::PRODUCT, true ),
			'one post'              => array( true, 'post', self::POST, true ),
			'one product'           => array( true, 'product', self::PRODUCT, false ),
			'the posts of the site' => array( false, '', 0, false ),
			'an ordinary page'      => array( false, 'post', self::POST, false ),
		);
	}

	/**
	 * A feed of comments is "not found"; the feed of posts and of the reviews of a product work.
	 *
	 * @param bool   $feed    Whether it is a feed of comments.
	 * @param string $shown   Post type of the page; empty for a list.
	 * @param int    $queried ID of what is shown. In a category it is the one of the category, which can be the same as of a product.
	 * @param bool   $refused Whether it is refused.
	 * @return void
	 */
	#[DataProvider( 'feeds' )]
	public function test_comment_feeds_are_not_found( bool $feed, string $shown, int $queried, bool $refused ): void {
		$GLOBALS['es_optimizer_test'] = array( 'comment_feed' => $feed, 'singular' => $shown, 'queried_id' => $queried ) + $GLOBALS['es_optimizer_test'];

		try {
			es_optimizer_comments_refuse_feed();
			$this->assertFalse( $refused );
		} catch ( Es_Optimizer_Test_Die $stop ) {
			$this->assertTrue( $refused );
			$this->assertSame( 'Comments are turned off on this site.', $stop->getMessage() );
			$this->assertSame( 404, $stop->getCode() );
		}
	}

	/**
	 * Visitors get an empty list of comments. People who write posts, lists of notes, and lists for products stay.
	 *
	 * @return void
	 */
	public function test_the_rest_list_is_empty_for_visitors(): void {
		foreach ( array( array(), array( 'type' => 'comment' ), array( 'post__in' => array() ), array( 'post__in' => array( self::POST ) ), array( 'post__in' => array( self::PRODUCT, self::POST ) ), array( 'comment__in' => array( 1 ) ) ) as $asked ) {
			$this->assertSame( array_merge( $asked, array( 'comment__in' => array( 0 ) ) ), es_optimizer_comments_filter_rest_list( $asked ) );
		}

		foreach ( array( array( 'post__in' => array( self::PRODUCT ) ), array( 'post__in' => array( (string) self::PRODUCT, self::MESSAGE ) ), array( 'type' => 'note' ), array( 'type' => 'reaction' ) ) as $asked ) {
			$this->assertSame( $asked, es_optimizer_comments_filter_rest_list( $asked ) );
		}
		$this->assertSame( 'other', es_optimizer_comments_filter_rest_list( 'other' ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'edit_posts' );
		$this->assertSame( array( 'type' => 'comment' ), es_optimizer_comments_filter_rest_list( array( 'type' => 'comment' ) ) );
	}

	/**
	 * For a visitor there is no comment with this ID, as WordPress says it. Reviews and notes stay.
	 *
	 * @return void
	 */
	public function test_one_comment_in_the_rest_api(): void {
		$answer = es_optimizer_comments_filter_rest_item( null, array(), new WP_REST_Request( 'GET', '/wp/v2/comments/1' ) );
		$this->assertInstanceOf( WP_Error::class, $answer );
		$this->assertSame( array( 'rest_comment_invalid_id', 'Invalid comment ID.', array( 'status' => 404 ) ), array( $answer->get_error_code(), $answer->get_error_message(), $answer->get_error_data() ) );
		foreach ( array( '/wp/v2/comments/1/', '/WP/v2/Comments/1', '/wp/v2/comments/5' ) as $route ) {
			$this->assertSame( 'rest_comment_invalid_id', self::rest( $route ), $route );
		}

		foreach ( array( '/wp/v2/comments/2', '/wp/v2/comments/3', '/wp/v2/comments/4', '/wp/v2/comments/99', '/wp/v2/comments', '/wp/v2/comments/1/more', '/other/wp/v2/comments/1', '/wp/v2/posts/1' ) as $route ) {
			$this->assertNull( self::rest( $route ), $route );
		}

		$earlier = new WP_Error( 'earlier', 'No.' );
		$this->assertSame( $earlier, es_optimizer_comments_filter_rest_item( $earlier, array(), new WP_REST_Request( 'GET', '/wp/v2/comments/2' ) ) );
		$this->assertNull( es_optimizer_comments_filter_rest_item( null, array(), null ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'edit_posts' );
		$this->assertNull( self::rest( '/wp/v2/comments/1' ) );
	}

	/**
	 * The menu, the item in the toolbar, and the box with the comments of a post are gone. The Discussion box stays.
	 *
	 * @return void
	 */
	public function test_the_admin_area_shows_no_comments(): void {
		$toolbar = new WP_Admin_Bar();
		es_optimizer_comments_remove_toolbar_item( $toolbar );
		es_optimizer_comments_remove_toolbar_item( null );
		$this->assertSame( array( 'comments' ), $toolbar->removed );

		es_optimizer_comments_remove_menu();
		foreach ( array( 'post', 'product', 'page', 'sensei_message', null ) as $type ) {
			es_optimizer_comments_remove_meta_box( $type );
		}
		$this->assertSame( array( 'edit-comments.php', 'commentsdiv post normal', 'commentsdiv page normal' ), $GLOBALS['es_optimizer_test']['gone'] );

		$columns = array( 'title' => 'Title', 'comments' => 'Comments', 'date' => 'Date' );
		$without = array( 'title' => 'Title', 'date' => 'Date' );
		$this->assertSame( $without, es_optimizer_comments_filter_columns( $columns, 'post' ) );
		$this->assertSame( $without, es_optimizer_comments_filter_columns( $columns ), 'The list of pages.' );
		$this->assertSame( $without, es_optimizer_comments_filter_columns( $columns, true ), 'The list of media files passes something else.' );
		$this->assertSame( $columns, es_optimizer_comments_filter_columns( $columns, 'product' ) );
		$this->assertSame( 'other', es_optimizer_comments_filter_columns( 'other', 'post' ) );
	}

	/**
	 * On the dashboard, the question for any comments finds none, and definite ones are answered.
	 *
	 * @return void
	 */
	public function test_the_dashboard_shows_no_comments(): void {
		es_optimizer_comments_init_dashboard();
		$this->assertSame( PHP_INT_MAX, es_optimizer_test_hook_priority( 'comments_pre_query', 'es_optimizer_comments_filter_dashboard_list' ) );
		$this->assertSame( PHP_INT_MAX, es_optimizer_test_hook_priority( 'wp_count_comments', 'es_optimizer_comments_filter_dashboard_numbers' ) );
		foreach ( array( 'comments_pre_query', 'wp_count_comments' ) as $hook ) {
			$this->assertSame( 2, $GLOBALS['es_optimizer_test']['hooks'][ $hook ][ PHP_INT_MAX ][0]['args'] );
		}

		$this->assertSame( array(), es_optimizer_comments_filter_dashboard_list( null, new WP_Comment_Query( array( 'number' => 25, 'status' => 'approve' ) ) ) );
		foreach ( array( 'count' => true, 'type' => 'review', 'type__in' => array( 'review' ), 'post_type' => 'product', 'post_id' => 5, 'post__in' => array( 5 ), 'comment__in' => array( 5 ) ) as $name => $value ) {
			$this->assertNull( es_optimizer_comments_filter_dashboard_list( null, new WP_Comment_Query( array( $name => $value ) ) ), $name );
		}
		$this->assertSame( array( 1 ), es_optimizer_comments_filter_dashboard_list( array( 1 ), new WP_Comment_Query( array( 'type' => 'review' ) ) ) );
		$this->assertNull( es_optimizer_comments_filter_dashboard_list( null ) );

		$zeros = array( 'approved' => 0, 'moderated' => 0, 'spam' => 0, 'trash' => 0, 'post-trashed' => 0, 'total_comments' => 0, 'all' => 0 );
		$this->assertEquals( (object) $zeros, es_optimizer_comments_filter_dashboard_numbers( array() ) );
		$this->assertEquals( (object) $zeros, es_optimizer_comments_filter_dashboard_numbers( (object) array( 'approved' => 4 ), 0 ) );
		$this->assertSame( array( 'approved' => 4 ), es_optimizer_comments_filter_dashboard_numbers( array( 'approved' => 4 ), self::POST ) );
	}

	/**
	 * The help says that nothing is deleted, what stays, and what can stop.
	 *
	 * @return void
	 */
	public function test_the_help_says_what_stays(): void {
		es_optimizer_load_admin_files();
		$effect = es_optimizer_get_option_help()['disable_comments']['effect'];

		foreach ( array( 'Nothing is deleted', 'Product reviews and order notes of WooCommerce', 'private messages of Sensei LMS', 'notes in the block editor', 'can stop working', 'page cache', 'Settings > Discussion' ) as $part ) {
			$this->assertStringContainsString( $part, $effect );
		}
	}
}
