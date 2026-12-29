<?php
/**
 * Behaviour added for the WordPress.org review: no locked features, sanitised input, escaped output, tighter REST.
 *
 * @package Memberkin
 */

namespace Memberkin\Tests\Integration;

use Memberkin\Core\Capabilities;
use Memberkin\Core\Clock;
use Memberkin\Core\Input;
use Memberkin\Modules\Access\Admin\ContentMetaBox;
use Memberkin\Repository\AccessRepository;
use Memberkin\Service\AccessService;
use Memberkin\Service\LevelService;
use Memberkin\Tests\TestCase;

/**
 * Review fixes.
 */
final class ReviewFixesTest extends TestCase {

	/**
	 * Level id.
	 *
	 * @var int
	 */
	private int $gold;

	/**
	 * Set up.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->gold = memberkin()->get( LevelService::class )->save(
			array(
				'name'         => 'Gold',
				'billing_type' => 'free',
			)
		)->id;
		do_action( 'rest_api_init', rest_get_server() );
	}

	/**
	 * Tear down.
	 */
	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		$_POST          = array();
		$_GET           = array();
		unregister_post_type( 'mk_course' );
		unregister_taxonomy( 'mk_topic' );
		parent::tear_down();
	}

	/**
	 * REST request helper.
	 *
	 * @param string $route  Route.
	 * @param array  $params Query params.
	 * @param int    $user   User.
	 */
	private function get( string $route, array $params, int $user ): \WP_REST_Response {
		wp_set_current_user( $user );
		$request = new \WP_REST_Request( 'GET', '/memberkin/v1' . $route );
		$request->set_query_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	public function test_custom_post_types_and_taxonomies_are_restrictable_without_add_ons(): void {
		register_post_type( 'mk_course', array( 'public' => true ) );
		register_taxonomy( 'mk_topic', 'mk_course', array( 'public' => true ) );
		$this->assertContains( 'mk_course', AccessService::restrictable_post_types() );
		$this->assertContains( 'page', AccessService::restrictable_post_types() );
		$this->assertNotContains( 'attachment', AccessService::restrictable_post_types() );
		$this->assertContains( 'mk_topic', AccessService::restrictable_taxonomies() );
		$this->assertNotContains( 'post_format', AccessService::restrictable_taxonomies() );

		$course = self::factory()->post->create( array( 'post_type' => 'mk_course' ) );
		memberkin()->get( AccessRepository::class )->set_levels( 'post', $course, array( $this->gold => null ) );
		memberkin()->get( AccessService::class )->flush();
		$this->assertFalse( memberkin()->get( AccessService::class )->decide_post( $course, 0 )->granted );
	}

	public function test_meta_box_shows_and_saves_the_drip_delay(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$post = self::factory()->post->create();
		$box  = new ContentMetaBox( memberkin() );
		ob_start();
		$box->render( get_post( $post ) );
		$this->assertStringContainsString( 'name="memberkin_access_delay[' . $this->gold . ']"', (string) ob_get_clean() );

		$_POST = array(
			'memberkin_access_present' => '1',
			'_memberkin_access_nonce'  => wp_create_nonce( 'memberkin_access_post_' . $post ),
			'memberkin_access_levels'  => array( (string) $this->gold ),
			'memberkin_access_delay'   => array( $this->gold => '5' ),
		);
		$box->save( $post, get_post( $post ) );
		$this->assertSame( array( $this->gold => 5 ), memberkin()->get( AccessRepository::class )->levels_for( 'post', $post ) );
	}

	public function test_bulk_edit_needs_the_core_nonce(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$post     = self::factory()->post->create();
		$box      = new ContentMetaBox( memberkin() );
		$_REQUEST = array(
			'bulk_edit'             => '1',
			'memberkin_bulk_access' => 'add',
			'memberkin_bulk_level'  => (string) $this->gold,
		);
		$box->save( $post, get_post( $post ) );
		$this->assertSame( array(), memberkin()->get( AccessRepository::class )->levels_for( 'post', $post ), 'no nonce: ignored' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'bulk-posts' );
		$box->save( $post, get_post( $post ) );
		$_REQUEST = array();
		$this->assertSame( array( $this->gold => null ), memberkin()->get( AccessRepository::class )->levels_for( 'post', $post ) );
	}

	public function test_restrict_shortcode_delay_and_filtered_content(): void {
		Clock::freeze( '2026-03-01 12:00:00' );
		$member = self::factory()->user->create();
		memberkin_grant_membership( $member, $this->gold );
		wp_set_current_user( $member );
		$this->assertStringNotContainsString( 'Secret', do_shortcode( '[memberkin_restrict delay="7"]Secret[/memberkin_restrict]' ) );
		Clock::freeze( '2026-03-09 12:00:00' );
		$this->assertStringContainsString( 'Secret', do_shortcode( '[memberkin_restrict delay="7"]Secret[/memberkin_restrict]' ) );

		$html = do_shortcode( '[memberkin_restrict]<p>Hi</p><script>alert(1)</script><iframe src="https://www.youtube.com/embed/x"></iframe>[/memberkin_restrict]' );
		$this->assertStringContainsString( '<p>Hi</p>', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '<iframe', $html, 'embeds keep working' );
	}

	public function test_members_content_block_delay_and_filtered_content(): void {
		Clock::freeze( '2026-03-01 12:00:00' );
		$member = self::factory()->user->create();
		memberkin_grant_membership( $member, $this->gold );
		wp_set_current_user( $member );
		$block = '<!-- wp:memberkin/members-content {"delay":3} --><!-- wp:html --><p>Later</p><script>alert(1)</script><!-- /wp:html --><!-- /wp:memberkin/members-content -->';
		$this->assertStringNotContainsString( 'Later', do_blocks( $block ) );
		Clock::freeze( '2026-03-05 12:00:00' );
		$html = do_blocks( $block );
		$this->assertStringContainsString( 'Later', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_input_sanitises_by_type(): void {
		$_POST = array(
			'name'     => addslashes( "Ada <b>Lovelace</b>\n" ),
			'notes'    => addslashes( "line 1\nline 2 <script>x</script>" ),
			'html'     => addslashes( '<p onclick="x()">Hi</p>' ),
			'url'      => 'javascript:alert(1)',
			'password' => addslashes( 'p<a>ss "word"' ),
			'nested'   => array( 'a' => array( '<i>deep</i>' ) ),
			'_wpnonce' => 'abc',
		);
		$this->assertSame( 'Ada Lovelace', Input::post( 'name' ) );
		$this->assertSame( "line 1\nline 2", Input::post( 'notes', Input::TEXTAREA ) );
		$this->assertSame( '<p>Hi</p>', Input::post( 'html', Input::HTML ) );
		$this->assertSame( '', Input::post( 'url', Input::URL ) );
		$this->assertSame( 'p<a>ss "word"', Input::post( 'password', Input::PASSWORD ) );
		$this->assertSame( 'deep', Input::post( array( 'nested', 'a', 0 ) ) );
		$this->assertNull( Input::post( 'missing' ) );

		$all = Input::all_post( array( 'password' ) );
		$this->assertArrayNotHasKey( '_wpnonce', $all );
		$this->assertSame( 'p<a>ss "word"', $all['password'] );
		$this->assertSame( array( 'a' => array( 'deep' ) ), $all['nested'] );
	}

	public function test_member_endpoint_only_returns_members(): void {
		$manager = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $manager )->add_cap( Capabilities::VIEW_MEMBERS ); // Member access without core "list_users".
		$other   = self::factory()->user->create();
		$member  = self::factory()->user->create();
		memberkin_grant_membership( $member, $this->gold );
		$this->assertSame( 404, $this->get( '/members/' . $other, array(), $manager )->get_status(), 'not a member' );
		$this->assertSame( 200, $this->get( '/members/' . $member, array(), $manager )->get_status() );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->assertSame( 200, $this->get( '/members/' . $other, array(), $admin )->get_status(), 'list_users may see any user' );
		$this->assertSame( 200, $this->get( '/members/' . $other, array(), self::factory()->user->create( array( 'role' => Capabilities::MANAGER_ROLE ) ) )->get_status(), 'the manager role has list_users' );
	}

	public function test_access_check_hides_private_posts_from_members(): void {
		$member  = self::factory()->user->create();
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$draft   = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$public  = self::factory()->post->create();
		$this->assertSame( 404, $this->get( '/access/check', array( 'post_id' => $private ), $member )->get_status() );
		$this->assertSame( 404, $this->get( '/access/check', array( 'post_id' => $draft ), $member )->get_status() );
		$this->assertSame( 200, $this->get( '/access/check', array( 'post_id' => $public ), $member )->get_status() );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertSame( 200, $this->get( '/access/check', array( 'post_id' => $private ), $admin )->get_status() );
	}

	public function test_member_endpoint_shows_subscriptions_only_to_order_managers(): void {
		$viewer = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $viewer )->add_cap( Capabilities::VIEW_MEMBERS );
		$member = self::factory()->user->create();
		memberkin_grant_membership( $member, $this->gold );
		$data = $this->get( '/members/' . $member, array(), $viewer )->get_data();
		$this->assertNotEmpty( $data['memberships'] );
		$this->assertArrayNotHasKey( 'subscriptions', $data, 'billing data needs memberkin_manage_orders' );
		wp_get_current_user()->add_cap( Capabilities::MANAGE_ORDERS ); // The viewer is the current user here.
		$this->assertArrayHasKey( 'subscriptions', $this->get( '/members/' . $member, array(), $viewer )->get_data() );
	}

	public function test_content_access_requires_editing_the_object(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		get_userdata( $author )->add_cap( Capabilities::MANAGE_RULES );
		$own    = self::factory()->post->create( array( 'post_author' => $author ) );
		$others = self::factory()->post->create( array( 'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ) ) );
		$term   = self::factory()->category->create();
		$this->assertSame( 200, $this->get( '/content-access/post/' . $own, array(), $author )->get_status() );
		$this->assertSame( 403, $this->get( '/content-access/post/' . $others, array(), $author )->get_status() );
		$this->assertSame( 403, $this->get( '/content-access/term/' . $term, array(), $author )->get_status() );
		$this->assertSame( 404, $this->get( '/content-access/post/999999', array(), $author )->get_status() );
		$this->assertSame( 403, $this->get( '/content-access/post/' . $own, array(), self::factory()->user->create( array( 'role' => 'editor' ) ) )->get_status(), 'memberkin_manage_rules is still required' );

		wp_set_current_user( $author );
		$request = new \WP_REST_Request( 'PUT', '/memberkin/v1/content-access/post/' . $others );
		$request->set_body_params( array( 'levels' => array( array( 'level_id' => $this->gold ) ) ) );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertSame( array(), memberkin()->get( AccessRepository::class )->levels_for( 'post', $others ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		$this->assertSame( 200, $this->get( '/content-access/term/' . $term, array(), $admin )->get_status() );
	}

	public function test_blocks_escape_shortcode_output(): void {
		$inject = static fn( $html, $tag ) => 'memberkin_levels' === $tag ? $html . '<script>alert(1)</script><p onclick="x()">ok</p>' : $html;
		add_filter( 'do_shortcode_tag', $inject, 10, 2 );
		$html = ( new \Memberkin\Blocks\Blocks() )->render( 'levels', array() );
		remove_filter( 'do_shortcode_tag', $inject, 10 );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertStringContainsString( '<p>ok</p>', $html );
	}

	public function test_input_drops_invalid_nested_keys(): void {
		$_POST = array(
			'billing'           => array(
				'city'                         => 'Paris',
				'<img src=x onerror=alert(1)>' => 'bad',
				'meta'                         => array(
					'ok_key-1'     => 'yes',
					'bad key"'     => 'no',
					7              => 'seven',
				),
			),
			'<b>top</b>'        => 'bad',
			'flags'             => array( 'a' => '1', 'b c' => '1' ),
		);
		$this->assertSame(
			array(
				'city' => 'Paris',
				'meta' => array(
					'ok_key-1' => 'yes',
					7          => 'seven',
				),
			),
			Input::post( 'billing' )
		);
		$this->assertSame( array( 'a' => true ), Input::post( 'flags', Input::BOOL ) );
		$all = Input::all_post();
		$this->assertArrayNotHasKey( '<b>top</b>', $all );
		$this->assertSame( array( 'ok_key-1' => 'yes', 7 => 'seven' ), $all['billing']['meta'] );
	}
}
