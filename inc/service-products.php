<?php
/**
 * Service products: catalog products tagged Service or Services.
 *
 * When the catalog has any, the Service page shows them instead of the sample
 * cards. Each card has a Contact us button that opens a modal with the full
 * description and the TargetWeb lead form. The lead-form plugin is not edited.
 *
 * @package TargetWeb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Service page uses the slug "service". "services" loads the same template.
 *
 * @param string[] $templates Template hierarchy for the page.
 * @return string[]
 */
function vss_service_page_template( $templates ) {
	if ( is_page( 'services' ) && ! in_array( 'page-service.php', $templates, true ) ) {
		array_splice( $templates, max( 0, count( $templates ) - 1 ), 0, 'page-service.php' );
	}
	return $templates;
}
add_filter( 'page_template_hierarchy', 'vss_service_page_template' );

/**
 * Published products tagged Service or Services (tag name or slug, either spelling).
 *
 * @return WC_Product[]
 */
function vss_service_catalog_products() {
	if ( ! function_exists( 'wc_get_product' ) || ! taxonomy_exists( 'product_tag' ) ) {
		return array();
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_tag',
			'hide_empty' => true,
		)
	);
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}
	$term_ids = array();
	foreach ( $terms as $term ) {
		$name = strtolower( trim( $term->name ) );
		$slug = strtolower( trim( $term->slug ) );
		if ( in_array( $name, array( 'service', 'services' ), true ) || in_array( $slug, array( 'service', 'services' ), true ) ) {
			$term_ids[] = (int) $term->term_id;
		}
	}
	if ( ! $term_ids ) {
		return array();
	}
	$query    = new WP_Query(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_tag',
					'field'    => 'term_id',
					'terms'    => $term_ids,
				),
			),
			'no_found_rows'  => true,
		)
	);
	$products = array();
	foreach ( $query->posts as $post ) {
		$product = wc_get_product( $post );
		if ( $product ) {
			$products[] = $product;
		}
	}
	return $products;
}

/**
 * Service products as plain arrays for the Service page.
 * "short" is the card text (about 140 characters); "full" is the modal text.
 *
 * @return array[]
 */
function vss_service_catalog_items() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$items = array();
	foreach ( vss_service_catalog_products() as $product ) {
		$full = $product->get_description();
		if ( '' === trim( wp_strip_all_tags( $full ) ) ) {
			$full = $product->get_short_description();
		}
		$short = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $product->get_short_description() ) ) );
		if ( '' === $short ) {
			$short = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $full ) ) );
		}
		if ( strlen( $short ) > 140 ) {
			$short = rtrim( wp_html_excerpt( $short, 137 ) ) . '...';
		}
		$price = '';
		if ( '' !== $product->get_price() ) {
			$price = trim( html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ) );
		}
		$items[] = array(
			'id'    => $product->get_id(),
			'title' => $product->get_name(),
			'short' => $short,
			'full'  => wp_kses_post( wpautop( $full ) ),
			'price' => $price,
		);
	}
	$cache = $items;
	return $items;
}

/**
 * Whether the TargetWeb lead-form plugin is on, so Contact us can open its form.
 */
function vss_service_crm_enabled() {
	if ( ! class_exists( 'TW_CRM_Settings' ) ) {
		return false;
	}
	$settings = TW_CRM_Settings::get_settings();
	return ! empty( $settings['enabled'] );
}
