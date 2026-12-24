/**
 * Eventful: the event details panel in the block editor (D-53).
 *
 * Plain wp.element (no build step). Reads and writes the `eventful_details`
 * REST field of the event post type (Records_Rest::details_field()), so the
 * details save together with the post through WordPress's own save. Every
 * field is also in Eventful → Events → Edit (React), linked at the bottom.
 */
( function ( wp ) {
	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data ) {
		return;
	}
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var C = wp.components;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var cfg = window.eventfulEventPanel || {};
	if ( ! Panel ) {
		return;
	}

	function Details() {
		var details = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'eventful_details' );
		}, [] );
		var postId = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostId();
		}, [] );
		var editPost = wp.data.useDispatch( 'core/editor' ).editPost;
		var lookupsState = useState( null );
		var lookups = lookupsState[ 0 ];

		useEffect( function () {
			if ( ! cfg.lookupUrl ) {
				return;
			}
			wp.apiFetch( { url: cfg.lookupUrl } ).then( lookupsState[ 1 ] ).catch( function () {} );
		}, [] );

		if ( ! details ) {
			return el( C.Spinner );
		}
		function set( patch ) {
			editPost( { eventful_details: Object.assign( {}, details, patch ) } );
		}
		function text( label, key, type ) {
			return el( C.TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: label,
				type: type || 'text',
				value: details[ key ] || '',
				onChange: function ( v ) {
					var p = {};
					p[ key ] = v;
					set( p );
				},
			} );
		}
		function toggle( label, key ) {
			return el( C.ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: label,
				checked: !! details[ key ],
				onChange: function ( v ) {
					var p = {};
					p[ key ] = v;
					set( p );
				},
			} );
		}
		var venues = ( lookups && lookups.venues ) || [];
		var orgs = ( lookups && lookups.organizers ) || [];
		var zones = ( lookups && lookups.timezones ) || [];
		var gap = { display: 'flex', flexDirection: 'column', gap: '12px' };
		var row = { display: 'flex', gap: '8px' };

		return el(
			'div',
			{ style: gap },
			toggle( __( 'All-day event', 'eventful' ), 'all_day' ),
			el( 'div', { style: row }, text( __( 'Start date', 'eventful' ), 'start_date', 'date' ), details.all_day ? null : text( __( 'Time', 'eventful' ), 'start_time', 'time' ) ),
			el( 'div', { style: row }, text( __( 'End date', 'eventful' ), 'end_date', 'date' ), details.all_day ? null : text( __( 'Time', 'eventful' ), 'end_time', 'time' ) ),
			el( C.SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Time zone', 'eventful' ),
				value: details.timezone || '',
				options: [ { value: '', label: __( 'Site time zone', 'eventful' ) } ].concat(
					zones.map( function ( z ) {
						return { value: z.value, label: z.group + ' / ' + z.label };
					} )
				),
				onChange: function ( v ) {
					set( { timezone: v || ( lookups && lookups.site_timezone ) || '' } );
				},
			} ),
			el( C.SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Venue', 'eventful' ),
				value: String( details.venue_id || 0 ),
				options: [ { value: '0', label: __( 'No venue', 'eventful' ) } ].concat(
					venues.map( function ( v ) {
						return { value: String( v.id ), label: v.title };
					} )
				),
				onChange: function ( v ) {
					set( { venue_id: parseInt( v, 10 ) || 0 } );
				},
			} ),
			orgs.length
				? el(
						'fieldset',
						null,
						el( 'legend', { style: { fontWeight: 500, marginBottom: '6px' } }, __( 'Organizers', 'eventful' ) ),
						orgs.map( function ( o ) {
							var ids = details.organizer_ids || [];
							return el( C.CheckboxControl, {
								key: o.id,
								__nextHasNoMarginBottom: true,
								label: o.title,
								checked: ids.indexOf( o.id ) !== -1,
								onChange: function ( on ) {
									set( {
										organizer_ids: on
											? ids.concat( [ o.id ] )
											: ids.filter( function ( x ) {
													return x !== o.id;
											  } ),
									} );
								},
							} );
						} )
				  )
				: null,
			text( __( 'Cost', 'eventful' ), 'cost' ),
			text( __( 'Event website', 'eventful' ), 'url', 'url' ),
			el( C.SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Event status', 'eventful' ),
				value: details.status || '',
				options: [
					{ value: '', label: __( 'Scheduled', 'eventful' ) },
					{ value: 'postponed', label: __( 'Postponed', 'eventful' ) },
					{ value: 'canceled', label: __( 'Canceled', 'eventful' ) },
				],
				onChange: function ( v ) {
					set( { status: v } );
				},
			} ),
			details.status ? text( __( 'Reason', 'eventful' ), 'status_reason' ) : null,
			toggle( __( 'Featured event', 'eventful' ), 'featured' ),
			toggle( __( 'Hide from event lists', 'eventful' ), 'hide_from_listings' ),
			toggle( __( 'Sticky in month view', 'eventful' ), 'sticky' ),
			details.venue_id ? toggle( __( 'Show a map', 'eventful' ), 'show_map' ) : null,
			details.venue_id ? toggle( __( 'Show a map link', 'eventful' ), 'show_map_link' ) : null,
			postId && cfg.formUrl
				? el( C.ExternalLink, { href: cfg.formUrl + postId }, __( 'All details in Eventful', 'eventful' ) )
				: null
		);
	}

	wp.plugins.registerPlugin( 'eventful-event-details', {
		render: function () {
			return el(
				Panel,
				{ name: 'eventful-event-details', title: __( 'Event details', 'eventful' ), className: 'eventful-event-details', initialOpen: true },
				el( Details )
			);
		},
	} );
} )( window.wp );
