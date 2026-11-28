<?php
/**
 * Public PHP API (stable functions for themes and other plugins).
 *
 * @package Memberkin
 */

defined( 'ABSPATH' ) || exit;

use Memberkin\Core\Money;
use Memberkin\Core\Plugin;

/**
 * The plugin instance (service container access).
 */
function memberkin(): Plugin {
	return Plugin::instance();
}

/**
 * Formats an amount in minor units.
 *
 * @param int         $amount   Minor units.
 * @param string|null $currency Currency (site default when null).
 */
function memberkin_format_price( int $amount, ?string $currency = null ): string {
	return Money::of( $amount, $currency ?? \Memberkin\Core\Currency::default() )->format();
}

/**
 * Whether a user currently has access through one of the given levels.
 *
 * @param int|int[]|string|string[]|null $levels  Level id(s) or slug(s); null = any level.
 * @param int|null                       $user_id User id (current user when null).
 */
function memberkin_has_level( int|array|string|null $levels = null, ?int $user_id = null ): bool {
	$user_id = $user_id ?? get_current_user_id();
	if ( ! $user_id ) {
		return false;
	}
	$service = memberkin()->get( \Memberkin\Service\MembershipService::class );
	return $service->user_has_level( $user_id, $levels );
}

/**
 * A level by id or slug.
 *
 * @param int|string $id_or_slug Id or slug.
 */
function memberkin_get_level( int|string $id_or_slug ): ?\Memberkin\Domain\Level {
	$repo = memberkin()->get( \Memberkin\Repository\LevelRepository::class );
	return is_numeric( $id_or_slug ) ? $repo->find( (int) $id_or_slug ) : $repo->find_by_slug( (string) $id_or_slug );
}

/**
 * Current memberships of a user that grant access.
 *
 * @param int|null $user_id User id (current user when null).
 * @return \Memberkin\Domain\Membership[]
 */
function memberkin_get_memberships( ?int $user_id = null ): array {
	$user_id = $user_id ?? get_current_user_id();
	if ( ! $user_id ) {
		return array();
	}
	return memberkin()->get( \Memberkin\Service\MembershipService::class )->active_for_user( $user_id );
}

/**
 * Grants a membership (admin/API use).
 *
 * @param int   $user_id  User id.
 * @param int   $level_id Level id.
 * @param array $args     See MembershipService::grant().
 */
function memberkin_grant_membership( int $user_id, int $level_id, array $args = array() ): \Memberkin\Domain\Membership {
	return memberkin()->get( \Memberkin\Service\MembershipService::class )->grant( $user_id, $level_id, $args );
}

/**
 * Ends a membership.
 *
 * @param int    $membership_id Membership id.
 * @param string $reason        End reason (admin, cancelled, expired …).
 */
function memberkin_end_membership( int $membership_id, string $reason = 'admin' ): void {
	memberkin()->get( \Memberkin\Service\MembershipService::class )->end( $membership_id, $reason );
}

/**
 * URL of a plugin page (levels, checkout, confirmation, account, login, profile, invoice), or '' if not set up.
 *
 * @param string $page Page key.
 * @param array  $args Query args.
 */
function memberkin_page_url( string $page, array $args = array() ): string {
	$page_id = (int) \Memberkin\Core\Settings::get( 'pages', $page, 0 );
	$url     = $page_id ? get_permalink( $page_id ) : '';
	if ( ! $url ) {
		return '';
	}
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * Checkout URL for a level.
 *
 * @param \Memberkin\Domain\Level $level Level.
 * @param array                   $args  Extra query args (e.g. coupon).
 */
function memberkin_checkout_url( \Memberkin\Domain\Level $level, array $args = array() ): string {
	$base = memberkin_page_url( 'checkout' );
	if ( '' === $base ) {
		$base = home_url( '/' );
	}
	return add_query_arg( array_merge( array( 'level' => $level->slug ), $args ), $base );
}

/**
 * Allowed HTML for markup the plugin builds and prints (admin screens, templates, gateway fields): the post tags
 * plus forms, inputs and the data/ARIA attributes the plugin's scripts use. Pass it to wp_kses() at output.
 *
 * @return array<string, array<string, bool>>
 */
function memberkin_allowed_html(): array {
	static $allowed = null;
	if ( null !== $allowed ) {
		return $allowed;
	}
	$global  = array(
		'class'            => true,
		'id'               => true,
		'style'            => true,
		'title'            => true,
		'role'             => true,
		'hidden'           => true,
		'tabindex'         => true,
		'lang'             => true,
		'aria-describedby' => true,
		'aria-invalid'     => true,
		'aria-hidden'      => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'aria-live'        => true,
		'aria-expanded'    => true,
		'aria-controls'    => true,
		'aria-current'     => true,
		'aria-busy'        => true,
		'data-*'           => true,
	);
	$field   = array(
		'name'         => true,
		'value'        => true,
		'disabled'     => true,
		'required'     => true,
		'readonly'     => true,
		'autocomplete' => true,
		'form'         => true,
	);
	$tags    = array(
		'form'     => array(
			'action'     => true,
			'method'     => true,
			'enctype'    => true,
			'target'     => true,
			'novalidate' => true,
		),
		'input'    => $field + array(
			'type'        => true,
			'checked'     => true,
			'placeholder' => true,
			'min'         => true,
			'max'         => true,
			'step'        => true,
			'minlength'   => true,
			'maxlength'   => true,
			'size'        => true,
			'pattern'     => true,
			'inputmode'   => true,
			'accept'      => true,
			'multiple'    => true,
		),
		'button'   => $field + array( 'type' => true ),
		'select'   => $field + array(
			'multiple' => true,
			'size'     => true,
		),
		'option'   => array(
			'value'    => true,
			'selected' => true,
			'disabled' => true,
			'label'    => true,
		),
		'optgroup' => array(
			'label'    => true,
			'disabled' => true,
		),
		'textarea' => $field + array(
			'rows'        => true,
			'cols'        => true,
			'placeholder' => true,
			'maxlength'   => true,
		),
		'label'    => array( 'for' => true ),
		'fieldset' => array(),
		'legend'   => array(),
		'output'   => array( 'for' => true ),
		'noscript' => array(),
		'time'     => array( 'datetime' => true ),
	);
	$allowed = wp_kses_allowed_html( 'post' );
	foreach ( $tags as $tag => $attributes ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $attributes );
	}
	foreach ( $allowed as $tag => $attributes ) {
		$allowed[ $tag ] = array_merge( is_array( $attributes ) ? $attributes : array(), $global );
	}
	/**
	 * Filters the HTML allowed in markup the plugin prints (add-ons that print extra form controls can add theirs).
	 *
	 * @param array $allowed Allowed tags and attributes, as for wp_kses().
	 */
	$allowed = (array) apply_filters( 'memberkin_allowed_html', $allowed );
	return $allowed;
}

/**
 * Allowed HTML for member-only content the plugin returns ([memberkin_restrict], the Members Content block):
 * memberkin_allowed_html() plus embeds (iframes) and responsive media, so videos and embeds keep working.
 *
 * @return array<string, array<string, bool>>
 */
function memberkin_content_allowed_html(): array {
	$allowed            = memberkin_allowed_html();
	$allowed['iframe']  = array(
		'src'             => true,
		'width'           => true,
		'height'          => true,
		'title'           => true,
		'name'            => true,
		'allow'           => true,
		'allowfullscreen' => true,
		'frameborder'     => true,
		'loading'         => true,
		'referrerpolicy'  => true,
		'sandbox'         => true,
		'class'           => true,
		'id'              => true,
		'style'           => true,
		'data-*'          => true,
	);
	$allowed['source']  = array(
		'src'    => true,
		'srcset' => true,
		'sizes'  => true,
		'type'   => true,
		'media'  => true,
	);
	$allowed['picture'] = array( 'class' => true );
	/**
	 * Filters the HTML allowed in member-only content returned by [memberkin_restrict] and the Members Content block.
	 *
	 * @param array $allowed Allowed tags and attributes, as for wp_kses().
	 */
	return (array) apply_filters( 'memberkin_content_allowed_html', $allowed );
}
