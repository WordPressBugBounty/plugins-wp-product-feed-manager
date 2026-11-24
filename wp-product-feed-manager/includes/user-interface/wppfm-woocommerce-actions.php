<?php

/**
 * @package WP Product Feed Manager/User Interface/Functions.
 * @since 3.11.0.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Post meta key: product or variation excluded from feeds when set to "yes". */
const WPPFM_EXCLUDE_FROM_FEED_META_KEY = 'wppfm_exclude_from_feed';

/** POST field: simple product exclude checkbox. */
const WPPFM_EXCLUDE_FROM_FEED_SIMPLE_FIELD = 'wppfm_exclude_from_feed';

/** POST field: variable product parent exclude checkbox. */
const WPPFM_EXCLUDE_FROM_FEED_PARENT_FIELD = 'wppfm_exclude_from_feed_parent';

/** POST field: per-variation exclude checkboxes (variation ID keys). */
const WPPFM_EXCLUDE_FROM_FEED_VARIATION_FIELD = 'wppfm_exclude_from_feed_variation';

/** POST field: signals a bulk parent toggle that should sync all variations. */
const WPPFM_EXCLUDE_FROM_FEED_BULK_SYNC_FIELD = 'wppfm_exclude_from_feed_parent_bulk_sync';

/** POST field: baseline exclude state for all variations after a parent bulk toggle (before per-row overrides). */
const WPPFM_EXCLUDE_FROM_FEED_BULK_INTENT_FIELD = 'wppfm_exclude_from_feed_parent_bulk_intent';

/** Nonce action/name for Product Feed tab and related product meta saves. */
const WPPFM_EXCLUDE_FROM_FEED_NONCE_ACTION = 'wppfm_exclude_from_feed_nonce_action';
const WPPFM_EXCLUDE_FROM_FEED_NONCE_NAME   = 'wppfm_exclude_from_feed_nonce';

/** Stored meta values for the exclude flag. */
const WPPFM_EXCLUDE_FROM_FEED_VALUE_YES = 'yes';
const WPPFM_EXCLUDE_FROM_FEED_VALUE_NO  = 'no';

/**
 * Request-scoped cache for variation exclusion stats.
 *
 * @return array<int, array{total: int, excluded: int}>
 */
function &wppfm_excluded_variation_stats_cache() {
	static $cache = array();

	return $cache;
}

/**
 * Clears cached variation exclusion stats for one or all products.
 *
 * @param int|null $product_id Variable product ID, or null to clear all.
 */
function wppfm_clear_excluded_variation_stats_cache( $product_id = null ) {
	$cache = &wppfm_excluded_variation_stats_cache();

	if ( null === $product_id ) {
		$cache = array();
		return;
	}

	unset( $cache[ (int) $product_id ] );
}

/**
 * Adds a custom Product Feed tab to the Product Data on the WooCommerce product edit page. Triggered by the 'woocommerce_product_data_tabs' filter.
 */
function wppfm_product_feed_tab( $tabs ) {
	$tabs['wppfm_product_feed'] = array(
		'label'    => esc_html__( 'Product Feed', 'wp-product-feed-manager' ),
		'target'   => 'wppfm_product_feed_tab',
		'priority' => 55,
	);

	return $tabs;
}

add_filter( 'woocommerce_product_data_tabs', 'wppfm_product_feed_tab' );

/**
 * Returns how many variations of a variable product are excluded from feeds.
 *
 * @param int $product_id Variable product ID.
 *
 * @return array{total: int, excluded: int}
 */
function wppfm_get_excluded_variation_stats( $product_id ) {
	$product_id = (int) $product_id;
	$cache      = &wppfm_excluded_variation_stats_cache();

	if ( isset( $cache[ $product_id ] ) ) {
		return $cache[ $product_id ];
	}

	$product = wc_get_product( $product_id );

	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		$cache[ $product_id ] = array(
			'total'    => 0,
			'excluded' => 0,
		);

		return $cache[ $product_id ];
	}

	$children = $product->get_children();

	if ( ! empty( $children ) ) {
		update_meta_cache( 'post', $children );
	}

	$excluded = 0;

	foreach ( $children as $child_id ) {
		if ( WPPFM_EXCLUDE_FROM_FEED_VALUE_YES === get_post_meta( (int) $child_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, true ) ) {
			++$excluded;
		}
	}

	$cache[ $product_id ] = array(
		'total'    => count( $children ),
		'excluded' => $excluded,
	);

	return $cache[ $product_id ];
}

/**
 * Updates the parent product exclude meta to reflect variation exclusion counts.
 *
 * @param int $product_id Variable product ID.
 */
function wppfm_sync_parent_exclude_meta_from_variations( $product_id ) {
	wppfm_clear_excluded_variation_stats_cache( $product_id );

	$stats = wppfm_get_excluded_variation_stats( $product_id );
	$value = $stats['excluded'] > 0 ? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES : WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;

	update_post_meta( $product_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, $value );
}

/**
 * Queues a single parent meta sync at shutdown (avoids N full rescans during variation batch saves).
 *
 * @param int $product_id Variable product ID.
 */
function wppfm_queue_parent_exclude_meta_sync( $product_id ) {
	$product_id = (int) $product_id;

	if ( $product_id <= 0 ) {
		return;
	}

	$queue = &wppfm_parent_exclude_meta_sync_queue();
	$queue[ $product_id ] = true;

	if ( ! has_action( 'shutdown', 'wppfm_process_queued_parent_exclude_meta_sync' ) ) {
		add_action( 'shutdown', 'wppfm_process_queued_parent_exclude_meta_sync', 5 );
	}
}

/**
 * Product IDs queued for parent exclude meta sync on shutdown.
 *
 * @return array<int, bool>
 */
function &wppfm_parent_exclude_meta_sync_queue() {
	static $queue = array();

	return $queue;
}

/**
 * Runs queued parent exclude meta syncs once per request.
 */
function wppfm_process_queued_parent_exclude_meta_sync() {
	$queue = &wppfm_parent_exclude_meta_sync_queue();

	foreach ( array_keys( $queue ) as $product_id ) {
		wppfm_sync_parent_exclude_meta_from_variations( (int) $product_id );
	}

	$queue = array();
}

/**
 * Checks whether a variation exclude checkbox was posted for a given variation.
 *
 * WooCommerce may submit variation data through AJAX (only changed rows) or through a full
 * product save. Keys may be numeric strings depending on the serializer.
 *
 * @param int $variation_id Variation post ID.
 *
 * @return bool
 */
function wppfm_is_variation_marked_excluded_in_post( $variation_id ) {
	$variation_id = (int) $variation_id;

	if ( ! wppfm_verify_wc_product_exclude_post_context( $variation_id ) ) {
		return false;
	}

	$variation_input = filter_input_array(
		INPUT_POST,
		array(
			WPPFM_EXCLUDE_FROM_FEED_VARIATION_FIELD => array(
				'filter' => FILTER_DEFAULT,
				'flags'  => FILTER_REQUIRE_ARRAY,
			),
		)
	);

	$posted = $variation_input[ WPPFM_EXCLUDE_FROM_FEED_VARIATION_FIELD ] ?? null;

	if ( ! is_array( $posted ) ) {
		return false;
	}

	return array_key_exists( $variation_id, $posted ) || array_key_exists( (string) $variation_id, $posted );
}

/**
 * Verifies the exclude-from-feed nonce and edit capability for a post.
 *
 * @param int $post_id Post ID.
 *
 * @return bool
 */
function wppfm_verify_exclude_from_feed_save_request( $post_id ) {
	return wp_verify_nonce(
		filter_input( INPUT_POST, WPPFM_EXCLUDE_FROM_FEED_NONCE_NAME, FILTER_SANITIZE_FULL_SPECIAL_CHARS ),
		WPPFM_EXCLUDE_FROM_FEED_NONCE_ACTION
	) && current_user_can( 'edit_post', $post_id );
}

/**
 * Whether the current request is an authenticated WooCommerce product save that may carry exclude fields.
 *
 * Accepts the Product Feed nonce, WooCommerce product meta nonce, or the AJAX save-variations nonce.
 *
 * @param int $post_id Optional post ID to require edit capability (0 to skip).
 *
 * @return bool
 */
function wppfm_verify_wc_product_exclude_post_context( $post_id = 0 ) {
	$post_id = (int) $post_id;

	if ( wp_verify_nonce(
		filter_input( INPUT_POST, WPPFM_EXCLUDE_FROM_FEED_NONCE_NAME, FILTER_SANITIZE_FULL_SPECIAL_CHARS ),
		WPPFM_EXCLUDE_FROM_FEED_NONCE_ACTION
	) ) {
		return 0 === $post_id || current_user_can( 'edit_post', $post_id );
	}

	$woocommerce_meta_nonce = filter_input( INPUT_POST, 'woocommerce_meta_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

	if ( is_string( $woocommerce_meta_nonce ) && wp_verify_nonce( $woocommerce_meta_nonce, 'woocommerce_save_data' ) ) {
		return 0 === $post_id || current_user_can( 'edit_post', $post_id );
	}

	$ajax_security = filter_input( INPUT_POST, 'security', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

	if ( is_string( $ajax_security ) && wp_verify_nonce( $ajax_security, 'save-variations' ) ) {
		return 0 === $post_id || current_user_can( 'edit_post', $post_id );
	}

	return false;
}

/**
 * Whether the current request is a variable-product bulk exclude sync from the Product Feed tab.
 *
 * @return bool
 */
function wppfm_is_exclude_from_feed_bulk_sync_request() {
	$bulk_sync_input = filter_input( INPUT_POST, WPPFM_EXCLUDE_FROM_FEED_BULK_SYNC_FIELD, FILTER_SANITIZE_FULL_SPECIAL_CHARS );

	return '1' === $bulk_sync_input;
}

/**
 * Reads the persisted bulk exclude baseline from POST (set when the parent checkbox is toggled).
 *
 * @return string WPPFM_EXCLUDE_FROM_FEED_VALUE_YES, VALUE_NO, or empty string when unset.
 */
function wppfm_get_exclude_from_feed_bulk_intent_post_value() {
	$intent = filter_input( INPUT_POST, WPPFM_EXCLUDE_FROM_FEED_BULK_INTENT_FIELD, FILTER_SANITIZE_FULL_SPECIAL_CHARS );

	if ( WPPFM_EXCLUDE_FROM_FEED_VALUE_YES === $intent || WPPFM_EXCLUDE_FROM_FEED_VALUE_NO === $intent ) {
		return $intent;
	}

	return '';
}

/**
 * Variation IDs included in the current product or variation save request.
 *
 * @return int[]
 */
function wppfm_get_variation_ids_from_product_save_post() {
	if ( ! wppfm_verify_wc_product_exclude_post_context() ) {
		return array();
	}

	$variable_ids_input = filter_input_array(
		INPUT_POST,
		array(
			'variable_post_id' => array(
				'filter' => FILTER_VALIDATE_INT,
				'flags'  => FILTER_REQUIRE_ARRAY,
			),
		)
	);

	$raw_ids = $variable_ids_input['variable_post_id'] ?? null;

	if ( ! is_array( $raw_ids ) || empty( $raw_ids ) ) {
		return array();
	}

	return array_values( array_filter( array_map( 'absint', $raw_ids ) ) );
}

/**
 * Applies posted per-variation exclude checkbox values for the given variation IDs.
 *
 * @param int[] $variation_ids Variation post IDs to update from POST.
 */
function wppfm_apply_posted_variation_exclude_meta_for_ids( array $variation_ids ) {
	foreach ( $variation_ids as $variation_id ) {
		$variation_id = (int) $variation_id;

		if ( $variation_id <= 0 ) {
			continue;
		}

		$exclude_variation = wppfm_is_variation_marked_excluded_in_post( $variation_id )
			? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES
			: WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;

		update_post_meta( $variation_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, $exclude_variation );
	}
}

/**
 * Applies a bulk exclude baseline to every child variation, then POST overrides for rows in the request.
 *
 * @param WC_Product          $product  Variable product.
 * @param string              $baseline WPPFM_EXCLUDE_FROM_FEED_VALUE_YES or VALUE_NO.
 */
function wppfm_apply_variable_exclude_bulk_intent_with_post_overrides( $product, $baseline ) {
	foreach ( $product->get_children() as $child_id ) {
		update_post_meta( (int) $child_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, $baseline );
	}

	$posted_variation_ids = wppfm_get_variation_ids_from_product_save_post();

	if ( ! empty( $posted_variation_ids ) ) {
		wppfm_apply_posted_variation_exclude_meta_for_ids( $posted_variation_ids );
	}

	wppfm_sync_parent_exclude_meta_from_variations( $product->get_id() );
	wppfm_clear_excluded_variation_stats_cache( $product->get_id() );
}

/**
 * Reads the variable-product parent exclude checkbox from POST (hidden "no" + optional checked "yes").
 *
 * @return string WPPFM_EXCLUDE_FROM_FEED_VALUE_YES or WPPFM_EXCLUDE_FROM_FEED_VALUE_NO.
 */
function wppfm_get_parent_exclude_from_feed_post_value() {
	if ( ! wppfm_verify_wc_product_exclude_post_context() ) {
		return WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;
	}

	$posted = filter_input(
		INPUT_POST,
		WPPFM_EXCLUDE_FROM_FEED_PARENT_FIELD,
		FILTER_DEFAULT,
		FILTER_REQUIRE_ARRAY
	);

	if ( false === $posted || null === $posted ) {
		$posted = filter_input( INPUT_POST, WPPFM_EXCLUDE_FROM_FEED_PARENT_FIELD, FILTER_DEFAULT );
	}

	if ( null === $posted || false === $posted ) {
		return WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;
	}

	if ( is_array( $posted ) ) {
		return in_array( WPPFM_EXCLUDE_FROM_FEED_VALUE_YES, $posted, true )
			? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES
			: WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;
	}

	return WPPFM_EXCLUDE_FROM_FEED_VALUE_YES === $posted
		? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES
		: WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;
}

/**
 * Enqueues the product edit script that syncs parent and variation exclude controls.
 *
 * @param string $hook_suffix Current admin page hook suffix.
 */
function wppfm_enqueue_product_exclude_from_feed_script( $hook_suffix ) {
	if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'product' !== $screen->post_type ) {
		return;
	}

	$script_suffix = defined( 'WP_DEBUG' ) && WP_DEBUG ? '' : '.min';

	wp_enqueue_script(
		'wppfm-product-exclude-from-feed',
		WPPFM_PLUGIN_URL . '/includes/user-interface/js/wppfm-product-exclude-from-feed' . $script_suffix . '.js',
		array( 'jquery' ),
		WPPFM_VERSION_NUM,
		true
	);

	$variation_stats = array(
		'excluded' => 0,
		'total'    => 0,
	);

	if ( 'post.php' === $hook_suffix ) {
		global $post;

		if ( $post && 'product' === $post->post_type ) {
			$product = wc_get_product( $post->ID );

			if ( $product && $product->is_type( 'variable' ) ) {
				$variation_stats = wppfm_get_excluded_variation_stats( $post->ID );
			}
		}
	}

	wp_localize_script(
		'wppfm-product-exclude-from-feed',
		'wppfmExcludeFromFeed',
		array(
			/* translators: 1: Number of excluded variations, 2: Total number of variations. */
			'partialSummaryTemplate' => __( '%1$d of %2$d variations are excluded from the feed.', 'wp-product-feed-manager' ),
			'variationStats'         => $variation_stats,
		)
	);

	wp_enqueue_style(
		'wppfm-product-exclude-from-feed-admin',
		WPPFM_PLUGIN_URL . '/includes/user-interface/css/wppfm-product-exclude-from-feed-admin.css',
		array(),
		WPPFM_VERSION_NUM
	);
}

add_action( 'admin_enqueue_scripts', 'wppfm_enqueue_product_exclude_from_feed_script' );

/**
 * Outputs hidden Product Feed save fields on the admin product edit screen (General tab).
 *
 * The storefront `woocommerce_product_meta_start` hook does not run in admin, so these fields
 * must live on a product-data panel that is always part of the post form.
 */
function wppfm_product_edit_exclude_from_feed_hidden_fields() {
	echo '<input type="hidden" name="' . esc_attr( WPPFM_EXCLUDE_FROM_FEED_NONCE_NAME ) . '" value="' . esc_attr( wp_create_nonce( WPPFM_EXCLUDE_FROM_FEED_NONCE_ACTION ) ) . '" />';
	echo '<input type="hidden" id="wppfm-exclude-from-feed-parent-bulk-sync" name="' . esc_attr( WPPFM_EXCLUDE_FROM_FEED_BULK_SYNC_FIELD ) . '" value="0" />';
	echo '<input type="hidden" id="wppfm-exclude-from-feed-parent-bulk-intent" name="' . esc_attr( WPPFM_EXCLUDE_FROM_FEED_BULK_INTENT_FIELD ) . '" value="" />';
}

add_action( 'woocommerce_product_options_general_product_data', 'wppfm_product_edit_exclude_from_feed_hidden_fields', 5 );

/**
 * Renders the variable-product exclude checkbox with a two-line clickable label next to the input.
 *
 * @param string $checked_value Stored checkbox value.
 * @param string $description   Primary label description line.
 */
function wppfm_render_variable_exclude_from_feed_checkbox( $checked_value, $description ) {
	$checkbox_id = 'wppfm-exclude-from-feed-checkbox-variable';
	?>
	<p class="form-field <?php echo esc_attr( $checkbox_id ); ?>_field show_if_variable">
		<label for="<?php echo esc_attr( $checkbox_id ); ?>">
			<?php esc_html_e( 'Exclude from Feed', 'wp-product-feed-manager' ); ?>
		</label>
		<input type="hidden" name="<?php echo esc_attr( WPPFM_EXCLUDE_FROM_FEED_PARENT_FIELD ); ?>" value="<?php echo esc_attr( WPPFM_EXCLUDE_FROM_FEED_VALUE_NO ); ?>" />
		<input
			type="checkbox"
			class="checkbox"
			name="<?php echo esc_attr( WPPFM_EXCLUDE_FROM_FEED_PARENT_FIELD ); ?>"
			id="<?php echo esc_attr( $checkbox_id ); ?>"
			value="<?php echo esc_attr( WPPFM_EXCLUDE_FROM_FEED_VALUE_YES ); ?>"
			<?php checked( $checked_value, WPPFM_EXCLUDE_FROM_FEED_VALUE_YES ); ?>
		/>
		<label class="description wppfm-exclude-from-feed-description-label" for="<?php echo esc_attr( $checkbox_id ); ?>">
			<?php echo esc_html( $description ); ?>
			<br />
			<span id="wppfm-exclude-from-feed-variation-summary" class="wppfm-exclude-from-feed-variation-summary" aria-live="polite"></span>
		</label>
	</p>
	<?php
}

/**
 * Renders the Product Feed tab content. Triggered by the 'woocommerce_product_data_panels' action.
 *
 * @since 3.12.0. - Added a nonce field to the checkbox form.
 */
function wppfm_render_product_feed_tab() {
	$product_id = get_the_ID();
	$stats      = wppfm_get_excluded_variation_stats( $product_id );

	$variable_parent_checked = $stats['excluded'] > 0 ? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES : WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;
	$variable_description    = esc_html__( 'Activate this option to exclude all variations from the feed. Use the Feed Manager Product Filter to remove marked products from feeds.', 'wp-product-feed-manager' );

	?>
	<div id="wppfm_product_feed_tab" class="panel woocommerce_options_panel">
		<?php
		woocommerce_wp_checkbox(
			array(
				'id'            => 'wppfm-exclude-from-feed-checkbox',
				'name'          => WPPFM_EXCLUDE_FROM_FEED_SIMPLE_FIELD,
				'wrapper_class' => 'show_if_simple',
				'value'         => get_post_meta( $product_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, true ),
				'label'         => esc_html__( 'Exclude from Feed', 'wp-product-feed-manager' ),
				'description'   => esc_html__( 'Activate this option to mark this product for exclusion. Use the Feed Manager Product Filter to remove marked products from feeds', 'wp-product-feed-manager' ),
				'default'       => '0',
				'desc_tip'      => false,
			)
		);

		wppfm_render_variable_exclude_from_feed_checkbox( $variable_parent_checked, $variable_description );

		do_action( 'wppfm_woocommerce_product_feed_panel' );
		?>
	</div>
	<?php
}

add_action( 'woocommerce_product_data_panels', 'wppfm_render_product_feed_tab' );

/**
 * Saves the checkbox value for products. Triggered by the 'woocommerce_process_product_meta' action.
 *
 * @param int $post_id the ID of the product.
 *
 * @since 3.12.0. - Added a nonce verification check.
 */
function wppfm_save_custom_product_feed_exclusion_checkbox( $post_id ) {
	if ( ! wppfm_verify_exclude_from_feed_save_request( $post_id ) ) {
		return;
	}

	$product = wc_get_product( $post_id );

	if ( ! $product ) {
		return;
	}

	if ( $product->is_type( 'variable' ) ) {
		if ( wppfm_is_exclude_from_feed_bulk_sync_request() ) {
			$exclude_all = wppfm_get_parent_exclude_from_feed_post_value();

			foreach ( $product->get_children() as $child_id ) {
				update_post_meta( (int) $child_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, $exclude_all );
			}

			update_post_meta( $post_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, $exclude_all );
			wppfm_clear_excluded_variation_stats_cache( $post_id );

			return;
		}

		$bulk_intent = wppfm_get_exclude_from_feed_bulk_intent_post_value();

		if ( '' !== $bulk_intent ) {
			wppfm_apply_variable_exclude_bulk_intent_with_post_overrides( $product, $bulk_intent );

			return;
		}

		// Per-variation values are saved in wppfm_process_variation_exclude_from_feed_object().
		return;
	}

	$exclude_product = null !== filter_input( INPUT_POST, WPPFM_EXCLUDE_FROM_FEED_SIMPLE_FIELD, FILTER_DEFAULT )
		? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES
		: WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;

	update_post_meta( $post_id, WPPFM_EXCLUDE_FROM_FEED_META_KEY, $exclude_product );
}

add_action( 'woocommerce_process_product_meta', 'wppfm_save_custom_product_feed_exclusion_checkbox' );

/**
 * Adds a checkbox to the WooCommerce product variation edit page in the option row. Triggered by the 'woocommerce_variation_options' action.
 *
 * @param int     $loop           iteration count of the variations.
 * @param array   $variation_data the variation data.
 * @param WP_Post $variation      the variation object.
 *
 * @since 3.12.0. - Added a nonce field to the checkbox form.
 * @noinspection PhpUnusedParameterInspection
 */
function wppfm_add_custom_select_to_variations( $loop, $variation_data, $variation ) {
	unset( $loop, $variation_data );

	if ( empty( $variation->ID ) ) {
		return;
	}

	$exclude_variation_checked = get_post_meta( $variation->ID, WPPFM_EXCLUDE_FROM_FEED_META_KEY, true );

	?>
	<label class="tips" data-tip="<?php esc_attr_e( 'Activate this option to mark this product variation for exclusion. Use the Feed Manager Product Filter to remove marked products from feeds', 'wp-product-feed-manager' ); ?>">
		<?php esc_html_e( 'Exclude from Feed', 'wp-product-feed-manager' ); ?>
		<input
			type="checkbox"
			class="checkbox variable_exclude_from_feed"
			name="<?php echo esc_attr( WPPFM_EXCLUDE_FROM_FEED_VARIATION_FIELD . '[' . (string) $variation->ID . ']' ); ?>"
			value="1"
			<?php checked( $exclude_variation_checked, WPPFM_EXCLUDE_FROM_FEED_VALUE_YES ); ?>
		/>
	</label>
	<?php
}

add_action( 'woocommerce_variation_options', 'wppfm_add_custom_select_to_variations', 10, 3 );

/**
 * Saves variation exclude meta during WooCommerce's variation save routine.
 *
 * Uses woocommerce_admin_process_variation_object so saves work for AJAX variation updates
 * (which do not include the Product Feed tab nonce in the request payload).
 *
 * @param WC_Product_Variation $variation Variation product object.
 * @param int                  $loop      Variation loop index in the current save request.
 *
 * @since 3.16.0
 */
function wppfm_process_variation_exclude_from_feed_object( $variation, $loop ) {
	unset( $loop );

	if ( ! $variation instanceof WC_Product_Variation ) {
		return;
	}

	// Bulk parent sync updates every variation in wppfm_save_custom_product_feed_exclusion_checkbox().
	if ( wppfm_is_exclude_from_feed_bulk_sync_request() ) {
		return;
	}

	// Main product save applies bulk intent (all children + POST overrides) in one pass.
	if ( '' !== wppfm_get_exclude_from_feed_bulk_intent_post_value() ) {
		return;
	}

	$variation_id = $variation->get_id();

	if ( ! $variation_id || ! current_user_can( 'edit_post', $variation_id ) ) {
		return;
	}

	$exclude_variation = wppfm_is_variation_marked_excluded_in_post( $variation_id )
		? WPPFM_EXCLUDE_FROM_FEED_VALUE_YES
		: WPPFM_EXCLUDE_FROM_FEED_VALUE_NO;

	$variation->update_meta_data( WPPFM_EXCLUDE_FROM_FEED_META_KEY, $exclude_variation );
}

add_action( 'woocommerce_admin_process_variation_object', 'wppfm_process_variation_exclude_from_feed_object', 10, 2 );

/**
 * Schedules a deferred parent meta sync after a variation save completes.
 *
 * @param int $variation_id Variation post ID.
 * @param int $loop         Variation loop index.
 */
function wppfm_schedule_parent_exclude_meta_sync( $variation_id, $loop ) {
	unset( $loop );

	$parent_id = wp_get_post_parent_id( $variation_id );

	if ( $parent_id ) {
		wppfm_queue_parent_exclude_meta_sync( (int) $parent_id );
	}
}

add_action( 'woocommerce_save_product_variation', 'wppfm_schedule_parent_exclude_meta_sync', 99, 2 );
