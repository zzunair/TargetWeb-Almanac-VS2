<?php
/**
 * Product details (Model, Part Number, Brand, Category) for the product card
 * on shop, category, brand and product search pages.
 *
 * Stock status is not part of this block: the card already shows it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True on the pages where cards show the details block.
 */
function tw_card_details_enabled() {
	return function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() || is_search() || ( function_exists( 'is_product' ) && is_product() ) );
}

/**
 * First non-empty value from the product's meta keys.
 */
function tw_card_details_meta( $product_id, $keys ) {
	foreach ( $keys as $key ) {
		$value = get_post_meta( $product_id, $key, true );
		if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
			return trim( (string) $value );
		}
	}
	return '';
}

/**
 * Value of the first attribute whose label contains $needle ("Model", "Model Number").
 */
function tw_card_details_attribute( $product, $needle ) {
	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! $attribute instanceof WC_Product_Attribute ) {
			continue;
		}
		if ( false === stripos( wc_attribute_label( $attribute->get_name() ), $needle ) ) {
			continue;
		}
		$value = trim( (string) $product->get_attribute( $attribute->get_name() ) );
		if ( '' !== $value ) {
			return $value;
		}
	}
	return '';
}

/**
 * Details as label => value. Empty values are left out.
 *
 * @param WC_Product $product Product.
 * @param string     $brand   Brand name when the theme has already resolved it.
 * @return array<string,string>
 */
function tw_card_details( $product, $brand = '' ) {
	$id = $product->get_id();

	$model = tw_card_details_attribute( $product, 'model' );
	if ( '' === $model ) {
		$model = tw_card_details_meta( $id, array( '_model', 'model', 'tw_model' ) );
	}

	$part = trim( (string) $product->get_sku() );
	if ( '' === $part ) {
		$part = tw_card_details_attribute( $product, 'part number' );
	}
	if ( '' === $part ) {
		$part = tw_card_details_meta( $id, array( '_part_number', 'part_number' ) );
	}

	if ( '' === $brand ) {
		foreach ( array( 'product_brand', 'pa_brand', 'pwb-brand', 'brand', 'yith_product_brand' ) as $taxonomy ) {
			$terms = taxonomy_exists( $taxonomy ) ? get_the_terms( $id, $taxonomy ) : false;
			if ( $terms && ! is_wp_error( $terms ) ) {
				$brand = implode( ', ', wp_list_pluck( $terms, 'name' ) );
				break;
			}
		}
	}
	if ( '' === $brand ) {
		$brand = tw_card_details_attribute( $product, 'brand' );
	}

	$categories = array();
	$terms      = get_the_terms( $id, 'product_cat' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			if ( (int) get_option( 'default_product_cat' ) !== (int) $term->term_id ) {
				$categories[] = $term->name;
			}
		}
	}

	return array_filter(
		array(
			'Model'       => $model,
			'Part Number' => $part,
			'Brand'       => $brand,
			'Category'    => implode( ', ', $categories ),
		),
		'strlen'
	);
}

/**
 * Details markup. Uses only spans because some cards wrap it in a link.
 *
 * @param array<string,string> $details Output of tw_card_details().
 */
function tw_card_details_html( $details ) {
	if ( ! $details ) {
		return '';
	}
	$html = '<span class="tw-card-details">';
	foreach ( $details as $label => $value ) {
		$html .= '<span class="tw-card-details__row"><span class="tw-card-details__label">' . esc_html( $label ) . ':</span> <span class="tw-card-details__value">' . esc_html( $value ) . '</span></span>';
	}
	return $html . '</span>';
}
