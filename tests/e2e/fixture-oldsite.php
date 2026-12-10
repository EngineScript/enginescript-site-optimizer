<?php
/**
 * Fixture for the post meta browser tests: an "old site" whose products get meta from
 * field groups made for a theme that is long gone. Run with `wp eval-file`; idempotent.
 *
 * - Field group "Old theme product fields" (active), on products: text, text, repeater, group.
 * - Field group "Retired fields" (inactive), on products.
 * - 12 existing products created through WooCommerce, with values in the old fields.
 * - WooCommerce set up enough to skip its setup screens.
 */

if ( ! function_exists( 'acf_import_field_group' ) || ! class_exists( 'WooCommerce' ) ) {
	WP_CLI::error( 'Secure Custom Fields and WooCommerce must be active.' );
}

foreach ( [ 'group_es_old_theme', 'group_es_retired' ] as $key ) {
	$existing = acf_get_field_group( $key );
	if ( $existing ) {
		acf_delete_field_group( $existing['ID'] );
	}
}

$location = [ [ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'product' ] ] ];

acf_import_field_group(
	[
		'key'      => 'group_es_old_theme',
		'title'    => 'Old theme product fields',
		'active'   => true,
		'location' => $location,
		'fields'   => [
			[ 'key' => 'field_es_old_subtitle', 'label' => 'Subtitle', 'name' => 'old_subtitle', 'type' => 'text' ],
			[ 'key' => 'field_es_old_badge', 'label' => 'Badge', 'name' => 'old_badge', 'type' => 'text' ],
			[
				'key'        => 'field_es_old_specs',
				'label'      => 'Specs',
				'name'       => 'old_specs',
				'type'       => 'repeater',
				'sub_fields' => [ [ 'key' => 'field_es_old_spec', 'label' => 'Spec', 'name' => 'spec', 'type' => 'text' ] ],
			],
			[
				'key'        => 'field_es_old_box',
				'label'      => 'Box',
				'name'       => 'old_box',
				'type'       => 'group',
				'sub_fields' => [ [ 'key' => 'field_es_old_box_title', 'label' => 'Box title', 'name' => 'title', 'type' => 'text' ] ],
			],
		],
	]
);

acf_import_field_group(
	[
		'key'      => 'group_es_retired',
		'title'    => 'Retired fields',
		'active'   => false,
		'location' => $location,
		'fields'   => [ [ 'key' => 'field_es_retired_note', 'label' => 'Retired note', 'name' => 'retired_note', 'type' => 'text' ] ],
	]
);

// Existing products, made the way the old site made them, with values in the old fields.
$made = get_posts( [ 'post_type' => 'product', 'title' => 'Existing product 1', 'fields' => 'ids', 'post_status' => 'any' ] );
if ( [] === $made ) {
	for ( $i = 1; $i <= 12; $i++ ) {
		$product = new WC_Product_Simple();
		$product->set_name( "Existing product {$i}" );
		$product->set_regular_price( (string) ( 10 + $i ) );
		$product->set_status( 'publish' );
		$id = $product->save();
		update_field( 'field_es_old_subtitle', "Old subtitle {$i}", $id );
		update_field( 'field_es_old_badge', 0 === $i % 3 ? '' : 'Sale', $id );
		update_field( 'field_es_old_specs', [ [ 'field_es_old_spec' => "Spec {$i}" ] ], $id );
		update_field( 'field_es_old_box', [ 'field_es_old_box_title' => "Box {$i}" ], $id );
	}
}

// Let the dashboard open on the product screens without WooCommerce's setup flow.
update_option( 'woocommerce_onboarding_profile', [ 'skipped' => true ] );
update_option( 'woocommerce_task_list_hidden', 'yes' );
update_option( 'woocommerce_show_marketplace_suggestions', 'no' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_feature_product_block_editor_enabled', 'no' );

WP_CLI::success( 'Old site fixture ready: ' . count( get_posts( [ 'post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids' ] ) ) . ' products.' );
