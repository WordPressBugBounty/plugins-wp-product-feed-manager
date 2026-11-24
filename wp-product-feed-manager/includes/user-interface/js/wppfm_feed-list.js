/*global wppfm_feed_list_form_vars */
function wppfm_fillFeedList() {
	var listHtml         = '';
	var feedListSelector = jQuery( '#wppfm-feed-list' );

	wppfm_getFeedList(
		function( result ) {
			var feedList = JSON.parse( result );
			var list     = feedList[ 'list' ];

			if ( '0' !== list ) {
				// convert the data to html code
				listHtml = wppfm_feedListTable( list );
			} else {
				listHtml = wppfm_emptyListTable();
			}

			feedListSelector.empty(); // first clear the feed list

			feedListSelector.append( listHtml );

			console.log( 'Feed List refreshed' );
		}
	);
}

function appendCategoryLists( channelId, language, isNew ) {
	var levelZeroSelector     = jQuery( '#lvl_0' );
	var categoryLevelSelector = jQuery( '#category-selector-lvl' );

	if ( isNew ) {
		wppfm_getCategoryListsFromString(
			channelId,
			'',
			language,
			function( categories ) {

				var list = JSON.parse( categories )[ 0 ];

				if ( list && list.length > 0 ) {
					levelZeroSelector.html( wppfm_categorySelectCntrl( list ) );
					levelZeroSelector.prop( 'disabled', false );
				} else {
					// as the user selected a free format, just show a text input control
					categoryLevelSelector.html( wppfm_freeCategoryInputCntrl( 'default', '0', false ) );
					categoryLevelSelector.prop( 'disabled', false );
				}
			}
		);
	}
}

function wppfm_resetFeedList() {
	wppfm_fillFeedList();
}

function wppfm_resetFeedStatus( feedData ) {
	wppfm_checkNextFeedInQueue(
		function() {
			if ( feedData[ 'validation_failure_message' ] ) {
				wppfm_showErrorMessage( feedData[ 'validation_failure_message' ] );
			}
			wppfm_updateFeedRowStatus( feedData[ 'product_feed_id' ], parseInt( feedData[ 'status_id' ] ) );
			wppfm_updateFeedRowData( feedData );
		}
	);
}

function wppfm_feedListTable( list ) {
	var htmlCode = '';

	if ( ! list ) {
		return htmlCode;
	}

	for ( var i = 0; i < list.length; i ++ ) {
		var status       = list [ i ] [ 'status' ];
		var feedId       = list [ i ] [ 'product_feed_id' ];
		var feedUrl      = list [ i ] [ 'url' ];
		var feedReady    = 'on_hold' === status || 'ok' === status;
		var nrProducts   = '';
		var statusString = wppfm_list_status_text( status );

		if ( feedReady ) {
			nrProducts = list [ i ] [ 'products' ];
		} else if ( 'processing' === status ) {
			nrProducts = wppfm_feed_list_form_vars.processing_the_feed;
		} else if ( 'failed_processing' === status || 'in_processing_queue' === status ) {
			nrProducts = wppfm_feed_list_form_vars.unknown_text;
		}

		// Stored feed data is escaped like the esc_html() output of the server-rendered list in WPPFM_List_Table.
		htmlCode += '<tr id="feed-row">';
		htmlCode += '<td id="title-' + feedId + '">' + wppfm_escapeFeedListValue( list [ i ] [ 'title' ] ) + '</td>';
		htmlCode += '<td id="url">' + wppfm_escapeFeedListValue( feedUrl ) + '</td>';
		htmlCode += '<td id="updated-' + feedId + '">' + wppfm_escapeFeedListValue( list [ i ] [ 'updated' ] ) + '</td>';
		htmlCode += '<td id="products-' + feedId + '">' + wppfm_escapeFeedListValue( nrProducts ) + '</td>';
		htmlCode += '<td id="type-' + feedId + '">' + wppfm_escapeFeedListValue( list [ i ] [ 'feed_type_name' ] ) + '</td>';
		htmlCode += '<td id="feed-status-' + feedId + '" style="color: ' + list [ i ] [ 'color' ] + '"><strong>';
		htmlCode += statusString;
		htmlCode += '</strong></td>';
		htmlCode += '<td id="wppfm-feed-list-actions-for-feed-' + feedId + '">';

		if ( feedReady ) {
			htmlCode += feedReadyActions( feedId, feedUrl, status, list [ i ] [ 'title' ], list [ i ] [ 'feed_type_name' ], list [ i ] [ 'feed_type' ] );
		} else {
			htmlCode += feedNotReadyActions( feedId, feedUrl, list [ i ] [ 'title' ], list [ i ] [ 'feed_type' ] );
		}

		htmlCode += '</td>';
	}


	return htmlCode;
}

/**
 * Converts a feed type label to the URL-safe slug used by the feed editor.
 *
 * @param {string} feedType Feed type label.
 * @returns {string} Lowercase, dash-separated feed type slug.
 */
function wppfm_getFeedTypeSlug( feedType ) {
	return ( feedType || '' ).toString().trim().replace( /\s+/g, '-' ).toLowerCase();
}

/**
 * Escapes a feed list value for use as html text or inside a double-quoted attribute.
 *
 * Non-string values such as numbers are converted first, because wppfm_escapeHtml() only handles strings.
 *
 * @param {*} value Value to escape.
 * @returns {string} The escaped value, or an empty string for null and undefined.
 */
function wppfm_escapeFeedListValue( value ) {
	return null === value || undefined === value ? '' : wppfm_escapeHtml( String( value ) );
}

/**
 * Converts a feed title to the html-escaped part used in the ids of the action links of that feed.
 *
 * @param {string} title Title of the feed.
 * @returns {string} Lowercase, dash-separated and html-escaped title.
 */
function wppfm_feedActionId( title ) {
	return wppfm_escapeFeedListValue( ( title || '' ).toString().replace( / /g, '-' ).toLowerCase() );
}

function feedReadyActions( feedId, feedUrl, status, title, feedTypeName, feedType ) {
	var fileExists   = 'No feed generated' !== feedUrl;
	var fileName     = feedUrl.lastIndexOf( '/' ) > 0 ? feedUrl.slice( feedUrl.lastIndexOf( '/' ) - feedUrl.length + 1 ) : title;
	var tabTitle     = wppfm_getFeedTypeSlug( feedType );
	var actionId     = wppfm_feedActionId( title );
	var changeStatus = 'ok' === status ? wppfm_feed_list_form_vars.list_deactivate : wppfm_feed_list_form_vars.list_activate;

	var htmlCode = '<strong>' + wppfm_feedEditActionLink( feedId, actionId, tabTitle, wppfm_feed_list_form_vars.list_edit + ' ' );
	htmlCode    += fileExists ? ' | ' + wppfm_feedViewActionLink( actionId, feedUrl ) : '';
	htmlCode    += ' | ' + wppfm_feedDeleteActionLink( feedId, actionId, fileName, wppfm_feed_list_form_vars.list_delete );
	htmlCode    += fileExists ? wppfm_feedDeactivateActionLink( feedId, actionId, ' | ' + changeStatus ) : '';
	htmlCode    += wppfmEndOfActionsCode( feedId, actionId, title, feedType );
	return htmlCode;
}

function feedNotReadyActions( feedId, feedUrl, title, feedType ) {
	var fileName     = feedUrl.lastIndexOf( '/' ) > 0 ? feedUrl.slice( feedUrl.lastIndexOf( '/' ) - feedUrl.length + 1 ) : title;
	var tabTitle     = wppfm_getFeedTypeSlug( feedType );
	var actionId     = wppfm_feedActionId( title );

	var htmlCode = '<strong>';
	htmlCode    += wppfm_feedEditActionLink( feedId, actionId, tabTitle, wppfm_feed_list_form_vars.list_edit );
	htmlCode    += ' | ' + wppfm_feedDeleteActionLink( feedId, actionId, fileName, ' ' + wppfm_feed_list_form_vars.list_delete );
	htmlCode    += wppfmEndOfActionsCode( feedId, actionId, title, feedType );
	htmlCode    += wppfm_addFeedStatusChecker( feedId );
	return htmlCode;
}

/**
 * Builds the Edit action link of a feed list row.
 *
 * Uses data attributes and a delegated click listener for the same reason as wppfm_feedDeleteActionLink().
 *
 * @param {string|number} feedId       Id of the feed.
 * @param {string}        actionId     Html-escaped, feed-name based part of the link id (see wppfm_feedActionId()).
 * @param {string}        feedTypeSlug Feed type slug used for the feed-type parameter of the feed editor url.
 * @param {string}        label        Link text.
 * @returns {string} Html code of the link.
 */
function wppfm_feedEditActionLink( feedId, actionId, feedTypeSlug, label ) {
	return '<a href="javascript:void(0);" id="wppfm-edit-' + actionId + '-action" class="wppfm-feed-edit-action" data-feed-id="' + wppfm_escapeFeedListValue( feedId ) + '" data-feed-type="' + wppfm_escapeFeedListValue( feedTypeSlug ) + '">' + label + '</a>';
}

/**
 * Builds the View action link of a feed list row.
 *
 * Uses data attributes and a delegated click listener for the same reason as wppfm_feedDeleteActionLink().
 *
 * @param {string} actionId Html-escaped, feed-name based part of the link id (see wppfm_feedActionId()).
 * @param {string} feedUrl  Url of the feed file.
 * @returns {string} Html code of the link.
 */
function wppfm_feedViewActionLink( actionId, feedUrl ) {
	return '<a href="javascript:void(0);" id="wppfm-view-' + actionId + '-action" class="wppfm-feed-view-action" data-feed-url="' + wppfm_escapeFeedListValue( feedUrl ) + '">' + wppfm_feed_list_form_vars.list_view + '</a>';
}

/**
 * Builds the Delete action link of a feed list row.
 *
 * The feed id and name are stored in data attributes and handled by a delegated click listener, because
 * concatenating stored feed data into an inline onclick handler allows a quote in the name to inject script.
 *
 * @param {string|number} feedId   Id of the feed.
 * @param {string}        actionId Html-escaped, feed-name based part of the link id (see wppfm_feedActionId()).
 * @param {string}        feedName File name or title of the feed, used in the confirmation and removal.
 * @param {string}        label    Link text.
 * @returns {string} Html code of the link.
 */
function wppfm_feedDeleteActionLink( feedId, actionId, feedName, label ) {
	return '<a href="javascript:void(0);" id="wppfm-delete-' + actionId + '-action" class="wppfm-feed-delete-action" data-feed-id="' + wppfm_escapeFeedListValue( feedId ) + '" data-feed-name="' + wppfm_escapeFeedListValue( feedName ) + '">' + label + '</a>';
}

/**
 * Builds the Duplicate action link of a feed list row.
 *
 * Uses data attributes and a delegated click listener for the same reason as wppfm_feedDeleteActionLink().
 *
 * @param {string|number} feedId   Id of the feed.
 * @param {string}        actionId Html-escaped, feed-name based part of the link id (see wppfm_feedActionId()).
 * @param {string}        title    Title of the feed, used in the success message.
 * @returns {string} Html code of the link.
 */
function wppfm_feedDuplicateActionLink( feedId, actionId, title ) {
	return '<a href="javascript:void(0);" id="wppfm-duplicate-' + actionId + '-action" class="wppfm-feed-duplicate-action" data-feed-id="' + wppfm_escapeFeedListValue( feedId ) + '" data-feed-name="' + wppfm_escapeFeedListValue( title ) + '">' + wppfm_feed_list_form_vars.list_duplicate + '</a>';
}

/**
 * Builds the Auto-on/Auto-off action link of a feed list row.
 *
 * Uses data attributes and a delegated click listener for the same reason as wppfm_feedDeleteActionLink().
 *
 * @param {string|number} feedId   Id of the feed.
 * @param {string}        actionId Html-escaped, feed-name based part of the link id (see wppfm_feedActionId()).
 * @param {string}        label    Link text, including the leading separator.
 * @returns {string} Html code of the link.
 */
function wppfm_feedDeactivateActionLink( feedId, actionId, label ) {
	var escapedFeedId = wppfm_escapeFeedListValue( feedId );
	return '<a href="javascript:void(0);" id="wppfm-deactivate-' + actionId + '-action" class="wppfm-feed-deactivate-action" data-feed-id="' + escapedFeedId + '" id="feed-status-switch-' + escapedFeedId + '">' + label + '</a>';
}

/**
 * Builds the Regenerate action link of a feed list row.
 *
 * Uses data attributes and a delegated click listener for the same reason as wppfm_feedDeleteActionLink().
 *
 * @param {string|number} feedId   Id of the feed.
 * @param {string}        actionId Html-escaped, feed-name based part of the link id (see wppfm_feedActionId()).
 * @returns {string} Html code of the link.
 */
function wppfm_feedRegenerateActionLink( feedId, actionId ) {
	return '<a href="javascript:void(0);" id="wppfm-regenerate-' + actionId + '-action" class="wppfm-feed-regenerate-action" data-feed-id="' + wppfm_escapeFeedListValue( feedId ) + '">' + wppfm_feed_list_form_vars.list_regenerate + '</a>';
}

function wppfmEndOfActionsCode( feedId, actionId, title, feedType ) {
	var htmlCode = ' | ' + wppfm_feedDuplicateActionLink( feedId, actionId, title );
	htmlCode += 'product-feed' === wppfm_getFeedTypeSlug( feedType ) ? ' | ' + wppfm_feedRegenerateActionLink( feedId, actionId ) : '';
	htmlCode += '</strong>';

	return htmlCode;
}

function wppfm_emptyListTable() {
	var htmlCode = '';

	htmlCode += '<tr>';
	htmlCode += '<td colspan = 4>' + wppfm_feed_list_form_vars.no_data_found + '</td>';
	htmlCode += '</tr>';

	return htmlCode;
}

function wppfm_updateFeedRowData( rowData ) {
	if ( rowData[ 'status_id' ] === '1' || rowData[ 'status_id' ] === '2' ) {
		var feedId = rowData[ 'product_feed_id' ];
		var status = rowData[ 'status_id' ] === '1' ? wppfm_feed_list_form_vars.ok : wppfm_feed_list_form_vars.other;

		jQuery( '#updated-' + feedId ).html( rowData[ 'updated' ] );
		jQuery( '#products-' + feedId ).html( rowData[ 'products' ] );
		jQuery( '#wppfm-feed-list-actions-for-feed-' + feedId ).html( feedReadyActions( feedId, rowData[ 'url' ], status, rowData[ 'title' ], rowData[ 'feed_type_name' ], rowData[ 'feed_type' ] ) );
	}
}

/**
 * Sorts a selected column.
 *
 * @since 2.38.0.
 * @since 3.2.0. reformatted to the new layout.
 * @param columnId Column id of the selected column.
 */
function wppfm_sortOnColumn( columnId ) {
	var tbody = jQuery( 'tbody#wppfm-feed-list' );
	var dataStorageElement = jQuery( '#wppfm-feed-list-page-data-storage' );
	var sortedColumn = dataStorageElement.data('wppfmSortColumn');
	var sortDirection = dataStorageElement.data('wppfmSortDirection');
	var sortedColumns = dataStorageElement.data('wppfmSortableColumns').split('-')

	// Reset the not selected columns to the starting position
	for ( var i=0; i<sortedColumns.length; i++) {
		if ( columnId.toString() !== sortedColumns[ i ] ) {
			wppfm_resetSortableColumns( sortedColumns[ i ] );
		}
	}

	// Sort the table rows
	tbody.find('tr').sort( function( a, b ) {
		var aElement = jQuery('td:nth-child(' + columnId + ')', a)
		var bElement = jQuery('td:nth-child(' + columnId + ')', b)
		dataStorageElement.data('wppfmSortColumn', columnId);

		if ( sortedColumn === columnId && ( 'asc' === sortDirection || 'none' === sortDirection ) ) {
			// Sort descending
			dataStorageElement.data('wppfmSortDirection', 'desc');
			return bElement.text().localeCompare( aElement.text(),false, { numeric: true } );
		} else {
			// Sort ascending
			dataStorageElement.data('wppfmSortDirection', 'asc');
			return aElement.text().localeCompare( bElement.text(), false, { numeric: true } );
		}

	}).appendTo( tbody );

	wppfm_setSortedColumn( columnId );

	wppfm_redrawAlternateRowBackground();
}

/**
 * Redraws the alternating light and dark table rows after sorting.
 */
function wppfm_redrawAlternateRowBackground() {
	jQuery( 'tbody#wppfm-feed-list tr:odd' ).removeClass('alternate');
	jQuery( 'tbody#wppfm-feed-list tr:even' ).addClass('alternate');
}

/**
 * Sets the correct classes for the column that has been selected to be sorted.
 *
 * @param columnId
 */
function wppfm_setSortedColumn( columnId ) {
	var sortColumnHeader = jQuery( 'table thead tr th:nth-child(' + columnId + ')' );

	if ( sortColumnHeader.hasClass( 'asc' ) ) {
		sortColumnHeader.removeClass( 'asc').addClass( 'desc' );
	} else {
		sortColumnHeader.removeClass( 'desc').addClass( 'asc' );
	}
	sortColumnHeader.removeClass( 'sortable' ).addClass( 'sorted' );
}

function wppfm_resetSortableColumns( columnId ) {
	var columnHeader = jQuery( 'table thead tr th:nth-child(' + columnId + ')' );
	columnHeader.removeClass('sorted' ).addClass( 'sortable' );
	columnHeader.removeClass('asc' ).addClass( 'desc' );
}

function wppfm_switchStatusAction( feedId, status ) {
	var feedName = jQuery( '#title-' + feedId ).html();
	var actionText = '';

	feedName = feedName.replace(/\s+/g, '-').toLowerCase(); // Replace spaces in the feed name by a dash.

	if ( status !== undefined && status !== null ) {
		status = status.toString().trim();
	} else {
		status = '';
	}

	switch ( status ) {
		case '1':
			actionText = ' | Auto-off ';
			break;

		case '2':
			actionText = ' | Auto-on ';
			break;
	}

	jQuery( '#wppfm-deactivate-' + feedName + '-action' ).html( actionText );
}

function wppfm_list_status_text( status ) {
	switch ( status ) {
		case 'unknown':
			return wppfm_feed_list_form_vars.unknown;

		case 'ok':
			return wppfm_feed_list_form_vars.status_ok;

		case 'on_hold':
			return wppfm_feed_list_form_vars.on_hold;

		case 'processing':
			return wppfm_feed_list_form_vars.processing;

		case 'in_processing_queue':
			return wppfm_feed_list_form_vars.processing_queue;

		case 'has_errors':
			return wppfm_feed_list_form_vars.has_errors;

		case 'failed_processing':
			return wppfm_feed_list_form_vars.failed_processing;
	}
}

function wppfm_updateFeedRowStatus( feedId, status ) {
	var feedStatusSelector       = jQuery( '#feed-status-' + feedId );
	var feedStatusSwitchSelector = jQuery( '#feed-status-switch-' + feedId );
	var productsSelector         = jQuery( '#products-' + feedId );

	switch ( status ) {
		case 0: // unknown
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.unknown + '</strong>' );
			feedStatusSelector.css( 'color', '#6549F7' );
			feedStatusSwitchSelector.html( '' );
			break;

		case 1: // OK
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.ok + '</strong>' );
			feedStatusSelector.css( 'color', '#0073AA' );
			feedStatusSwitchSelector.html( ' | ' + wppfm_feed_list_form_vars.list_deactivate + ' ' );
			break;

		case 2: // On hold
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.on_hold + '</strong>' );
			feedStatusSelector.css( 'color', '#0173AA' );
			feedStatusSwitchSelector.html( ' | ' + wppfm_feed_list_form_vars.list_activate + ' ' );
			break;

		case 3: // Processing
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.processing + '</strong>' );
			feedStatusSelector.css( 'color', '#0000FF' );
			feedStatusSwitchSelector.html( '' );
			productsSelector.html( wppfm_feed_list_form_vars.processing_the_feed );
			break;

		case 4: // In queue
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.processing_queue + '</strong>' );
			feedStatusSelector.css( 'color', '#00CCFF' );
			feedStatusSwitchSelector.html( wppfm_feed_list_form_vars.list_activate + ' ' );
			break;

		case 5: // Has errors
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.has_errors + '</strong>' );
			feedStatusSelector.css( 'color', '#FF0000' );
			productsSelector.html( wppfm_feed_list_form_vars.unknown_text );
			feedStatusSwitchSelector.html( wppfm_feed_list_form_vars.list_activate + ' ' );
			break;

		case 6: // Failed processing
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.processing_failed + '</strong>' );
			feedStatusSelector.css( 'color', '#FF3300' );
			productsSelector.html( wppfm_feed_list_form_vars.unknown_text );
			feedStatusSwitchSelector.html( '' );
			break;

		case 7: // Channel not installed
			feedStatusSelector.html( '<strong>' + wppfm_feed_list_form_vars.no_channel + '</strong>' );
			feedStatusSelector.css( 'color', '#FF3300' );
			productsSelector.html( wppfm_feed_list_form_vars.unknown_text );
			feedStatusSwitchSelector.html( '' );
			break;
	}
}

/**
 * Document ready actions
 */
jQuery( function() {
	/**
	 * Handles the action links (Edit, View, Delete, Auto-on/off, Duplicate and Regenerate) of the feed list.
	 *
	 * Delegated to the document so it covers both the server-rendered rows and the rows rebuilt by wppfm_feedListTable().
	 * attr() is used instead of data() so jQuery does not convert the values to numbers or JSON.
	 */
	jQuery( document ).on(
		'click',
		'a.wppfm-feed-edit-action',
		function( event ) {
			event.preventDefault();
			var link = jQuery( this );
			// Encoded so the attribute values cannot add or change query parameters of the feed editor url.
			parent.location = 'admin.php?page=wppfm-feed-editor-page&feed-type=' + encodeURIComponent( link.attr( 'data-feed-type' ) || '' ) + '&id=' + encodeURIComponent( link.attr( 'data-feed-id' ) || '' );
		}
	);

	jQuery( document ).on(
		'click',
		'a.wppfm-feed-view-action',
		function( event ) {
			event.preventDefault();
			wppfm_viewFeed( jQuery( this ).attr( 'data-feed-url' ) );
		}
	);

	jQuery( document ).on(
		'click',
		'a.wppfm-feed-delete-action',
		function( event ) {
			event.preventDefault();
			var link = jQuery( this );
			wppfm_deleteSpecificFeed( link.attr( 'data-feed-id' ), link.attr( 'data-feed-name' ) );
		}
	);

	jQuery( document ).on(
		'click',
		'a.wppfm-feed-deactivate-action',
		function( event ) {
			event.preventDefault();
			wppfm_deactivateFeed( jQuery( this ).attr( 'data-feed-id' ) );
		}
	);

	jQuery( document ).on(
		'click',
		'a.wppfm-feed-regenerate-action',
		function( event ) {
			event.preventDefault();
			wppfm_regenerateFeed( jQuery( this ).attr( 'data-feed-id' ) );
		}
	);

	jQuery( document ).on(
		'click',
		'a.wppfm-feed-duplicate-action',
		function( event ) {
			event.preventDefault();
			var link = jQuery( this );
			wppfm_duplicateFeed( link.attr( 'data-feed-id' ), link.attr( 'data-feed-name' ) );
		}
	);
} );
