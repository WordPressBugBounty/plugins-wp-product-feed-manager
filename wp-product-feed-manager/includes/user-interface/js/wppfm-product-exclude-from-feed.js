/**
 * Syncs the variable-product "Exclude from Feed" parent control with per-variation checkboxes.
 *
 * @package WP Product Feed Manager/User Interface/JS
 * @since 3.16.0
 */
( function ( $ ) {
	'use strict';

	var parentSelector = '#wppfm-exclude-from-feed-checkbox-variable';
	var variationSelector = '.variable_exclude_from_feed';
	var bulkSyncSelector = '#wppfm-exclude-from-feed-parent-bulk-sync';
	var bulkIntentSelector = '#wppfm-exclude-from-feed-parent-bulk-intent';
	var summarySelector = '#wppfm-exclude-from-feed-variation-summary';
	var variationsWrapperSelector = '#variable_product_options .woocommerce_variations';

	/**
	 * Returns persisted variation exclusion stats from the server (used before the Variations tab loads).
	 *
	 * @return {{ total: number, excluded: number }}
	 */
	function getServerVariationStats() {
		if ( wppfmExcludeFromFeed && wppfmExcludeFromFeed.variationStats ) {
			return {
				total: parseInt( wppfmExcludeFromFeed.variationStats.total, 10 ) || 0,
				excluded: parseInt( wppfmExcludeFromFeed.variationStats.excluded, 10 ) || 0,
			};
		}

		return { total: 0, excluded: 0 };
	}

	/**
	 * Persists stats in the localized object so the Product Feed tab stays accurate before variations load.
	 *
	 * @param {{ total: number, excluded: number }} counts Variation exclusion counts.
	 */
	function setServerVariationStats( counts ) {
		if ( wppfmExcludeFromFeed && wppfmExcludeFromFeed.variationStats ) {
			wppfmExcludeFromFeed.variationStats.total    = counts.total;
			wppfmExcludeFromFeed.variationStats.excluded = counts.excluded;
		}
	}

	/**
	 * Returns the total variation count reported by WooCommerce (may exceed loaded DOM rows).
	 *
	 * @return {number}
	 */
	function getExpectedVariationTotal() {
		var serverTotal = getServerVariationStats().total;
		var $wrapper    = $( variationsWrapperSelector );
		var wcTotal     = parseInt( $wrapper.attr( 'data-total' ), 10 );

		if ( ! isNaN( wcTotal ) && wcTotal > 0 ) {
			return wcTotal;
		}

		return serverTotal;
	}

	/**
	 * Returns all variation exclude checkboxes currently in the DOM.
	 *
	 * @return {jQuery}
	 */
	function getVariationCheckboxes() {
		return $( variationSelector );
	}

	/**
	 * Marks loaded variation rows so WooCommerce persists them on product update.
	 *
	 * @param {jQuery} $checkboxes Variation checkbox collection.
	 */
	function markVariationRowsNeedsUpdate( $checkboxes ) {
		$checkboxes.each( function () {
			$( this ).closest( '.woocommerce_variation' ).addClass( 'variation-needs-update' );
		} );
	}

	/**
	 * Counts how many variation checkboxes are checked.
	 *
	 * @param {jQuery} $checkboxes Variation checkbox collection.
	 * @return {{ total: number, excluded: number }}
	 */
	function countExcludedVariations( $checkboxes ) {
		var total = $checkboxes.length;
		var excluded = $checkboxes.filter( ':checked' ).length;

		return { total: total, excluded: excluded };
	}

	/**
	 * Whether every variation row is present in the DOM (WooCommerce loads them in pages).
	 *
	 * @return {boolean}
	 */
	function areAllVariationsLoadedInDom() {
		var domCounts     = countExcludedVariations( getVariationCheckboxes() );
		var expectedTotal = getExpectedVariationTotal();

		return expectedTotal > 0 && domCounts.total >= expectedTotal;
	}

	/**
	 * Whether a bulk parent toggle is pending application to loaded variation rows.
	 *
	 * @return {boolean}
	 */
	function isBulkParentSyncPending() {
		return '1' === $( bulkSyncSelector ).val();
	}

	/**
	 * Applies a pending bulk parent selection to loaded variation rows.
	 */
	function applyPendingParentBulkStateToVariations() {
		if ( ! isBulkParentSyncPending() ) {
			return;
		}

		var $checkboxes = getVariationCheckboxes();

		if ( ! $checkboxes.length ) {
			return;
		}

		var excludeAll = $( parentSelector ).is( ':checked' );

		$checkboxes.prop( 'checked', excludeAll );
	}

	/**
	 * Resolves exclusion counts when the parent bulk-sync flag is active.
	 *
	 * @param {number} totalCount Total variation count for the product.
	 * @return {{ total: number, excluded: number }}
	 */
	function resolveCountsFromBulkSync( totalCount ) {
		applyPendingParentBulkStateToVariations();

		var counts = {
			total: totalCount,
			excluded: $( parentSelector ).is( ':checked' ) ? totalCount : 0,
		};

		setServerVariationStats( counts );

		return counts;
	}

	/**
	 * Resolves exclusion counts from loaded variation rows or from server-side stats.
	 *
	 * @return {{ total: number, excluded: number }}
	 */
	function resolveExclusionCounts() {
		var serverStats = getServerVariationStats();
		var domCounts   = countExcludedVariations( getVariationCheckboxes() );
		var totalCount  = getExpectedVariationTotal() || serverStats.total;

		if ( domCounts.total > 0 && isBulkParentSyncPending() ) {
			return resolveCountsFromBulkSync( totalCount );
		}

		if ( domCounts.total > 0 && areAllVariationsLoadedInDom() ) {
			setServerVariationStats( domCounts );
			return domCounts;
		}

		if ( totalCount > 0 ) {
			return {
				total: totalCount,
				excluded: serverStats.excluded,
			};
		}

		return serverStats;
	}

	/**
	 * Updates the partial-exclusion summary visibility and text.
	 *
	 * @param {{ total: number, excluded: number }} counts Variation exclusion counts.
	 */
	function updatePartialSummary( counts ) {
		var $summary = $( summarySelector );

		if ( counts.excluded > 0 && counts.excluded < counts.total ) {
			if ( wppfmExcludeFromFeed && wppfmExcludeFromFeed.partialSummaryTemplate ) {
				$summary.text(
					wppfmExcludeFromFeed.partialSummaryTemplate
						.replace( '%1$d', counts.excluded )
						.replace( '%2$d', counts.total )
				);
			}
			$summary.css( 'display', 'inline' );
		} else {
			$summary.text( '' );
			$summary.css( 'display', 'none' );
		}
	}

	/**
	 * Updates the parent checkbox label and summary for the given counts.
	 *
	 * @param {{ total: number, excluded: number }} counts Variation exclusion counts.
	 */
	function applyParentStateFromCounts( counts ) {
		var $parent = $( parentSelector );

		if ( ! $parent.length ) {
			return;
		}

		updatePartialSummary( counts );

		if ( 0 === counts.total || 0 === counts.excluded ) {
			$parent.prop( 'checked', false );
			$parent.prop( 'indeterminate', false );

			return;
		}

		$parent.prop( 'checked', true );

		if ( counts.excluded < counts.total ) {
			$parent.prop( 'indeterminate', true );
		} else {
			$parent.prop( 'indeterminate', false );
		}
	}

	/**
	 * Updates the parent checkbox and summary text from variation checkbox states.
	 */
	function syncParentFromVariations() {
		if ( ! $( parentSelector ).length ) {
			return;
		}

		applyParentStateFromCounts( resolveExclusionCounts() );
	}

	/**
	 * Applies the parent checkbox state to every variation checkbox (bulk toggle).
	 *
	 * @param {boolean} excludeAll Whether all variations should be excluded.
	 */
	function syncVariationsFromParent( excludeAll ) {
		var totalCount  = getExpectedVariationTotal() || getServerVariationStats().total;
		var $checkboxes = getVariationCheckboxes();

		$checkboxes.prop( 'checked', excludeAll );
		$( bulkSyncSelector ).val( '1' );
		$( bulkIntentSelector ).val( excludeAll ? 'yes' : 'no' );
		// Do not mark variation-needs-update here: WooCommerce would AJAX-save only the loaded page
		// before the main product save applies bulk sync to all variation IDs in PHP.

		var counts = {
			total: totalCount,
			excluded: excludeAll ? totalCount : 0,
		};

		setServerVariationStats( counts );
		applyParentStateFromCounts( counts );
	}

	/**
	 * Re-syncs when the Product Feed tab becomes visible.
	 */
	function syncWhenProductFeedTabVisible() {
		if ( $( '#wppfm_product_feed_tab' ).is( ':visible' ) ) {
			syncParentFromVariations();
		}
	}

	/**
	 * Syncs after WooCommerce loads variation rows without overwriting stats with a partial page.
	 */
	function syncAfterVariationsLoaded() {
		applyPendingParentBulkStateToVariations();

		if ( isBulkParentSyncPending() || areAllVariationsLoadedInDom() ) {
			syncParentFromVariations();
		}
	}

	$( function () {
		syncWhenProductFeedTabVisible();

		// Partial parent checkboxes: first click excludes all variations (not include all).
		$( document.body ).on( 'click', parentSelector, function ( event ) {
			if ( ! this.indeterminate ) {
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();

			this.indeterminate = false;
			$( this ).prop( 'checked', true );
			syncVariationsFromParent( true );
		} );

		$( document.body ).on( 'change', parentSelector, function () {
			if ( this.indeterminate ) {
				return;
			}

			syncVariationsFromParent( $( this ).is( ':checked' ) );
		} );

		$( 'form#post' ).on( 'submit', function () {
			// Hidden Product Feed tab fields must POST with the main product save.
			$( '#wppfm_product_feed_tab :input' ).prop( 'disabled', false );
		} );

		$( document.body ).on( 'change', variationSelector, function () {
			$( bulkSyncSelector ).val( '0' );
			markVariationRowsNeedsUpdate( $( this ) );

			if ( areAllVariationsLoadedInDom() ) {
				syncParentFromVariations();
				return;
			}

			var serverStats   = getServerVariationStats();
			var expectedTotal = getExpectedVariationTotal() || serverStats.total;
			var delta         = $( this ).is( ':checked' ) ? 1 : -1;
			var nextExcluded  = Math.max( 0, Math.min( expectedTotal, serverStats.excluded + delta ) );

			setServerVariationStats( {
				total: expectedTotal,
				excluded: nextExcluded,
			} );

			applyParentStateFromCounts( getServerVariationStats() );
		} );

		$( 'ul.wc-tabs' ).on( 'click', 'a[href="#wppfm_product_feed_tab"]', function () {
			window.setTimeout( syncWhenProductFeedTabVisible, 0 );
		} );

		$( '#woocommerce-product-data' ).on(
			'woocommerce_variations_added woocommerce_variations_loaded',
			function () {
				syncAfterVariationsLoaded();
			}
		);
	} );
}( jQuery ) );
