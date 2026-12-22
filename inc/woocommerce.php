<?php
/**
 * WooCommerce integration: theme support, the custom "Brand" taxonomy
 * (WooCommerce has no built-in brand taxonomy), and search config.
 *
 * archive-product.php and single-product.php in the theme root replace
 * WooCommerce's catalog markup. Cart and checkout stay off unless
 * Site-Wide Settings → Commerce is enabled.
 */

function vss_woocommerce_setup() {
	add_theme_support( 'woocommerce' );
}
add_action( 'after_setup_theme', 'vss_woocommerce_setup' );

function vss_register_brand_taxonomy() {
	register_taxonomy(
		'product_brand',
		'product',
		array(
			'label'             => 'Brands',
			'labels'            => array(
				'name'          => 'Brands',
				'singular_name' => 'Brand',
			),
			'hierarchical'      => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_nav_menus' => true,
			'show_in_rest'      => true,
			'public'            => true,
			'rewrite'           => array( 'slug' => 'brand' ),
		)
	);
}
add_action( 'init', 'vss_register_brand_taxonomy' );

/**
 * WooCommerce's product search widget/box normally posts to the shop page;
 * the header search in the design just needs to hit WP's own search with
 * post_type=product so results stay within the catalog.
 */
function vss_product_search_url() {
	return home_url( '/' );
}

/**
 * Site-Wide Settings → Commerce. Off by default so the site stays a showroom.
 */
function vss_ecommerce_enabled() {
	return (bool) get_theme_mod( 'vss_enable_ecommerce', false );
}

/**
 * Header cart link. Also the markup replaced by WooCommerce's cart
 * fragments, so the count updates after an Add to cart click.
 */
function vss_cart_link() {
	if ( ! vss_ecommerce_enabled() || ! function_exists( 'wc_get_cart_url' ) ) {
		return;
	}

	$count = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0;
	$label = $count ? sprintf( 'Cart, %d items', $count ) : 'Cart';
	?>
	<a class="tw-cart-link" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
		<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
			<path d="M6 6h15l-1.5 9h-12z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
			<path d="M6 6L5 3H2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
			<circle cx="9" cy="20" r="1.4" fill="currentColor"/>
			<circle cx="18" cy="20" r="1.4" fill="currentColor"/>
		</svg>
		<span class="screen-reader-text">Cart</span>
		<?php if ( $count ) : ?>
			<span class="tw-cart-count"><?php echo (int) $count; ?></span>
		<?php endif; ?>
	</a>
	<?php
}

/**
 * Keep the header count in sync with ajax Add to cart.
 */
function vss_cart_fragments( $fragments ) {
	if ( ! vss_ecommerce_enabled() ) {
		return $fragments;
	}
	ob_start();
	vss_cart_link();
	$fragments['a.tw-cart-link'] = ob_get_clean();
	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'vss_cart_fragments' );

/**
 * Cart scripts stay off unless Commerce is enabled. With it on, ajax Add
 * to cart (including the homepage catalog) and the header count need them.
 */
function vss_dequeue_woocommerce_cart_scripts() {
	if ( vss_ecommerce_enabled() ) {
		wp_enqueue_script( 'wc-add-to-cart' );
		wp_enqueue_script( 'wc-cart-fragments' );
		return;
	}
	wp_dequeue_script( 'wc-cart-fragments' );
	wp_dequeue_script( 'wc-add-to-cart' );
}
add_action( 'wp_enqueue_scripts', 'vss_dequeue_woocommerce_cart_scripts', 20 );

/**
 * Cart and Checkout are only reachable while Commerce is on. My Account
 * is unused, so it always goes to the shop.
 */
function vss_redirect_unused_woocommerce_pages() {
	if ( is_admin() || ! function_exists( 'is_cart' ) ) {
		return;
	}
	$blocked = array( is_account_page() );
	if ( ! vss_ecommerce_enabled() ) {
		$blocked[] = is_cart();
		$blocked[] = is_checkout();
	}
	if ( in_array( true, $blocked, true ) ) {
		wp_safe_redirect( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) );
		exit;
	}
}
add_action( 'template_redirect', 'vss_redirect_unused_woocommerce_pages' );

/**
 * Product IDs matching normal product text plus SKU, variation SKU, brand,
 * category, tag, global attributes, and custom product attributes.
 */
function vss_product_search_ids( $term ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$term = trim( sanitize_text_field( $term ) );
	if ( '' === $term ) {
		return array();
	}

	$ids = wc_get_products(
		array(
			'status' => 'publish',
			's'      => $term,
			'limit'  => -1,
			'return' => 'ids',
		)
	);

	global $wpdb;
	$like = '%' . $wpdb->esc_like( $term ) . '%';
	$meta_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT CASE WHEN p.post_type = 'product_variation' THEN p.post_parent ELSE p.ID END
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key IN ('_sku', '_product_attributes')
			AND pm.meta_value LIKE %s
			AND p.post_type IN ('product', 'product_variation')",
			$like
		)
	);
	$ids = array_merge( $ids, $meta_ids );

	$taxonomies = array_filter(
		get_object_taxonomies( 'product', 'names' ),
		static function ( $taxonomy ) {
			return in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true )
				|| 0 === strpos( $taxonomy, 'pa_' );
		}
	);
	if ( $taxonomies ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => true,
				'name__like' => $term,
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $matched_term ) {
				$ids = array_merge( $ids, get_objects_in_term( $matched_term->term_id, $matched_term->taxonomy ) );
			}
		}
	}

	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * Live search-as-you-type suggestions for the header search box (behind
 * Customizer > Header > "Show search suggestions while typing"). Returns
 * up to 6 matching products as JSON: name, price, thumbnail, stock badge,
 * and permalink -- everything the dropdown in assets/js/frontend.js needs
 * to render without a second request.
 */
function vss_ajax_search_suggest() {
	check_ajax_referer( 'vss_search', 'nonce' );

	if ( ! function_exists( 'wc_get_products' ) ) {
		wp_send_json( array() );
	}

	$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
	if ( '' === trim( $term ) ) {
		wp_send_json( array() );
	}

	$limit       = 6;
	$matched_ids = vss_product_search_ids( $term );
	$products    = wc_get_products(
		array(
			'status'  => 'publish',
			'include' => $matched_ids ? $matched_ids : array( 0 ),
			'limit'   => $limit,
			'orderby' => 'include',
		)
	);

	$results = array();
	foreach ( $products as $product ) {
		$image_id = $product->get_image_id();
		$results[] = array(
			'name'    => $product->get_name(),
			// wc_price() encodes the currency symbol as an HTML entity (e.g.
			// &#36;) for safe HTML output; decode it back to a real
			// character since this goes out as plain-text JSON, not markup.
			'price'   => html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ), ENT_QUOTES, 'UTF-8' ),
			'image'   => $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
			'badge'   => vss_stock_badge( $product )['text'],
			'url'     => get_permalink( $product->get_id() ),
		);
	}

	wp_send_json( $results );
}
add_action( 'wp_ajax_vss_search_suggest', 'vss_ajax_search_suggest' );
add_action( 'wp_ajax_nopriv_vss_search_suggest', 'vss_ajax_search_suggest' );

/**
 * "Recently Viewed" tracking -- a plain cookie of product IDs, most recent
 * first, capped at 12. Has to run on template_redirect (before any output)
 * since setcookie() cannot follow headers already sent.
 */
function vss_track_recently_viewed() {
	if ( ! is_singular( 'product' ) ) {
		return;
	}
	$id  = get_the_ID();
	$ids = isset( $_COOKIE['vss_recently_viewed'] ) ? array_map( 'absint', explode( ',', wp_unslash( $_COOKIE['vss_recently_viewed'] ) ) ) : array();
	$ids = array_values( array_diff( $ids, array( $id ) ) );
	array_unshift( $ids, $id );
	$ids = array_slice( $ids, 0, 12 );
	setcookie( 'vss_recently_viewed', implode( ',', $ids ), time() + MONTH_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN );
}
add_action( 'template_redirect', 'vss_track_recently_viewed' );

/**
 * Reads the vss_recently_viewed cookie back into real, still-published
 * WC_Product objects (most recent first), skipping the product currently
 * being viewed and anything deleted/unpublished since it was viewed.
 */
function vss_get_recently_viewed_products( $exclude_id, $limit = 4 ) {
	if ( empty( $_COOKIE['vss_recently_viewed'] ) ) {
		return array();
	}
	$ids = array_map( 'absint', explode( ',', wp_unslash( $_COOKIE['vss_recently_viewed'] ) ) );
	$ids = array_values( array_diff( array_filter( $ids ), array( absint( $exclude_id ) ) ) );
	if ( ! $ids ) {
		return array();
	}

	$products = wc_get_products(
		array(
			'status'  => 'publish',
			'include' => $ids,
			'limit'   => -1,
		)
	);

	// wc_get_products() with 'include' doesn't preserve the given order --
	// re-sort by the cookie's own most-recent-first order.
	$by_id = array();
	foreach ( $products as $product ) {
		$by_id[ $product->get_id() ] = $product;
	}
	$ordered = array();
	foreach ( $ids as $id ) {
		if ( isset( $by_id[ $id ] ) ) {
			$ordered[] = $by_id[ $id ];
		}
	}
	return array_slice( $ordered, 0, $limit );
}

/**
 * Product categories excluded from the sidebar "Product Lines" filter list.
 * Extend via the 'vss_excluded_product_lines' filter in a child theme.
 *
 * @return string[]
 */
function vss_excluded_product_lines() {
	$excluded = array(
		'featured',
		'equipment',
		'parts',
		'service',
		'uncategorized',
	);
	return array_values( array_unique( array_map( 'strtolower', (array) apply_filters( 'vss_excluded_product_lines', $excluded ) ) ) );
}

/**
 * Lowest and highest published product price in the current shop/category view.
 *
 * @return array{min:int,max:int}
 */
function vss_price_bounds() {
	static $bounds = null;
	if ( null !== $bounds ) {
		return $bounds;
	}
	global $wpdb;
	$bounds = array( 'min' => 0, 'max' => 0 );
	$args   = array(
		'post_type'              => 'product',
		'post_status'            => 'publish',
		'fields'                 => 'ids',
		'posts_per_page'         => -1,
		'no_found_rows'          => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	);
	if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term && taxonomy_exists( $term->taxonomy ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => $term->taxonomy,
					'field'    => 'term_id',
					'terms'    => array( $term->term_id ),
				),
			);
		}
	}
	$ids = array_map( 'intval', ( new WP_Query( $args ) )->posts );
	if ( ! $ids ) {
		return $bounds;
	}
	$min = null;
	$max = null;
	foreach ( array_chunk( $ids, 2000 ) as $chunk ) {
		$in  = implode( ',', $chunk );
		$row = $wpdb->get_row(
			"SELECT MIN(CAST(meta_value AS DECIMAL(18,2))) AS min_p,
			        MAX(CAST(meta_value AS DECIMAL(18,2))) AS max_p
			 FROM {$wpdb->postmeta}
			 WHERE meta_key = '_price' AND meta_value <> '' AND post_id IN ($in)"
		);
		if ( ! $row || null === $row->min_p || null === $row->max_p ) {
			continue;
		}
		$cmin = (float) $row->min_p;
		$cmax = (float) $row->max_p;
		if ( null === $min || $cmin < $min ) {
			$min = $cmin;
		}
		if ( null === $max || $cmax > $max ) {
			$max = $cmax;
		}
	}
	if ( null !== $min && null !== $max ) {
		$bounds['min'] = max( 0, (int) floor( $min ) );
		$bounds['max'] = max( 0, (int) ceil( $max ) );
	}
	return $bounds;
}

function vss_products_price_range_query( $wp_query_args, $query_vars ) {
	unset( $wp_query_args['vss_price_range'] );
	if ( empty( $query_vars['vss_price_range'] ) || ! is_array( $query_vars['vss_price_range'] ) ) {
		return $wp_query_args;
	}
	$min = isset( $query_vars['vss_price_range']['min'] ) ? $query_vars['vss_price_range']['min'] : null;
	$max = isset( $query_vars['vss_price_range']['max'] ) ? $query_vars['vss_price_range']['max'] : null;
	if ( null === $min && null === $max ) {
		return $wp_query_args;
	}
	if ( ! isset( $wp_query_args['meta_query'] ) || ! is_array( $wp_query_args['meta_query'] ) ) {
		$wp_query_args['meta_query'] = array();
	}
	if ( null !== $min && null !== $max ) {
		$wp_query_args['meta_query'][] = array( 'key' => '_price', 'value' => array( $min, $max ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' );
	} elseif ( null !== $min ) {
		$wp_query_args['meta_query'][] = array( 'key' => '_price', 'value' => $min, 'compare' => '>=', 'type' => 'NUMERIC' );
	} else {
		$wp_query_args['meta_query'][] = array( 'key' => '_price', 'value' => $max, 'compare' => '<=', 'type' => 'NUMERIC' );
	}
	return $wp_query_args;
}
add_filter( 'woocommerce_product_data_store_cpt_get_products_query', 'vss_products_price_range_query', 10, 2 );
