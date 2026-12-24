<?php
/**
 * Groups in the WordPress menu (owner, 2026-12-19; D-86), as Academy LMS
 * does: Events opens Event Categories and Event Tags under it (Eventful Pro
 * adds Venues → Venue Categories and Organizers → Organizer Categories).
 *
 * On Eventful's own page the open group is the one the current screen
 * belongs to: clicking Events shows "└ All Events", "└ Event Categories",
 * "└ Event Tags" (a small connector before each), and going to any other item closes it again. Pointing at
 * (or focusing) any other group opens its items in a flyout beside it, on
 * Eventful's page and on every other admin page.
 *
 * The items stay registered as ordinary submenu items (their addresses,
 * capabilities and the app's highlighting are unchanged); a small script,
 * printed right after the sidebar so nothing jumps, moves a group's items into
 * a list under the group's item and adds the "All …" link. Without the script
 * the menu is the flat list it was.
 *
 * @package Eventful_Core
 */

namespace ThemeAtelier\EventfulCore\Standalone\Admin;

use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Menu_Groups {

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'adminmenu', array( __CLASS__, 'print_script' ) );
	}

	/**
	 * The groups: parent route => [ 'all' => label of the "All …" link,
	 * 'children' => child routes, in order ]. Filter
	 * `eventful_calendar_admin_menu_groups` (Eventful Pro adds Venues and
	 * Organizers). A group whose children are not in the menu is left flat.
	 *
	 * @return array<string,array{all:string,children:string[]}>
	 */
	public static function groups() {
		$groups = array(
			'events' => array(
				'all'      => __( 'All Events', 'eventful' ),
				'children' => array( 'categories', 'tags' ),
			),
		);
		/**
		 * Groups in the WordPress menu (Standalone): parent route => [ 'all' =>
		 * the "All …" link's label, 'children' => child routes ].
		 *
		 * @param array $groups Groups.
		 */
		$groups = (array) apply_filters( 'eventful_calendar_admin_menu_groups', $groups );
		$out    = array();
		foreach ( $groups as $route => $group ) {
			if ( ! is_array( $group ) || empty( $group['children'] ) ) {
				continue;
			}
			$out[ sanitize_key( (string) $route ) ] = array(
				'all'      => isset( $group['all'] ) ? wp_strip_all_tags( (string) $group['all'] ) : '',
				'children' => array_values( array_map( 'sanitize_key', array_map( 'strval', (array) $group['children'] ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Print the style and the script right after the sidebar.
	 *
	 * @return void
	 */
	public static function print_script() {
		$parent = Spa::parent();
		if ( '' === $parent || ! Spa::ready() || ! Mode::standalone_owns_data() ) {
			return;
		}
		$groups = self::groups();
		if ( ! $groups ) {
			return;
		}
		$menu = '#toplevel_page_' . sanitize_html_class( $parent );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- a static stylesheet; the only dynamic part is the menu's ID, made safe above.
		// A group opens under its item while it is the open group (Eventful's page,
		// the current screen in it); otherwise pointing at it (or focusing it)
		// opens its items in a flyout beside it, on every admin page.
		$open = $menu . '.wp-has-current-submenu li.evf-menu-group.evf-open';
		$fly  = array( $menu . '.wp-not-current-submenu li.evf-menu-group', $menu . '.wp-has-current-submenu li.evf-menu-group:not(.evf-open)' );
		$list = static function ( $suffix ) use ( $fly ) {
			return implode( ',', array_map( static function ( $s ) use ( $suffix ) {
				return $s . $suffix;
			}, $fly ) );
		};
		echo '<style id="eventful-menu-groups">'
			. $menu . ' .evf-menu-sub{margin:0;padding:0}'
			. $menu . ' li.evf-menu-group{position:relative}'
			// Open group: the items under the group's item, each after a small
			// "└" connector drawn with two borders (the "↳" glyph was too big).
			. $open . '>.evf-menu-sub li>a{padding-left:24px}'
			. '.rtl ' . $open . '>.evf-menu-sub li>a{padding-left:12px;padding-right:24px}'
			. $open . '>.evf-menu-sub li>a::before{content:"";display:inline-block;width:6px;height:7px;border-left:1px solid currentColor;border-bottom:1px solid currentColor;border-bottom-left-radius:2px;margin-inline-end:8px;vertical-align:.2em;opacity:.55}'
			. '.rtl ' . $open . '>.evf-menu-sub li>a::before{transform:scaleX(-1)}'
			// The group's item is a heading with a chevron, turned down when open.
			. $menu . ' li.evf-menu-group>a::after{content:"\203A";float:right;opacity:.6;transition:transform .15s}'
			. '.rtl ' . $menu . ' li.evf-menu-group>a::after{float:left;transform:scaleX(-1)}'
			. $open . '>a::after{transform:rotate(90deg)}'
			. $open . '>a{color:#72aee6;font-weight:400}'
			// Any other group: a flyout beside it on hover or keyboard focus.
			. $list( '>.evf-menu-sub' ) . '{display:none;position:absolute;top:0;left:100%;z-index:10000;min-width:180px;padding:7px 0 8px;background:var(--evf-menu-bg,#2c3338);box-shadow:0 3px 5px rgba(0,0,0,.2)}'
			. implode( ',', array_map( static function ( $s ) {
				return '.rtl ' . $s . '>.evf-menu-sub';
			}, $fly ) ) . '{left:auto;right:100%}'
			. $list( ':hover>.evf-menu-sub' ) . ',' . $list( ':focus-within>.evf-menu-sub' ) . '{display:block}'
			// Narrow screens (the menu fills the width): the items open inline instead.
			. '@media screen and (max-width:782px){' . $list( '>.evf-menu-sub' ) . '{position:static;box-shadow:none;padding:0}}'
			. '</style>';
		// phpcs:enable
		ob_start();
		?>
		( function () {
			var groups = <?php echo wp_json_encode( $groups ); ?>;
			var menu = document.getElementById( <?php echo wp_json_encode( 'toplevel_page_' . $parent ); ?> );
			var list = menu && menu.querySelector( ':scope > ul.wp-submenu' );
			if ( ! list ) {
				return;
			}
			var route = function ( href ) {
				var i = ( href || '' ).indexOf( '#/' );
				return i < 0 ? null : href.slice( i + 2 ).split( /[/?]/ )[ 0 ];
			};
			var item = function ( r ) {
				var found = null;
				list.querySelectorAll( ':scope > li > a' ).forEach( function ( a ) {
					if ( ! found && route( a.getAttribute( 'href' ) ) === r ) {
						found = a.parentNode;
					}
				} );
				return found;
			};
			var built = [];
			Object.keys( groups ).forEach( function ( parent ) {
				var head = item( parent );
				var kids = groups[ parent ].children.map( item ).filter( Boolean );
				if ( ! head || ! kids.length ) {
					return;
				}
				var ul = document.createElement( 'ul' );
				ul.className = 'evf-menu-sub';
				ul.id = 'evf-menu-sub-' + parent;
				var all = null;
				if ( groups[ parent ].all ) {
					var li = document.createElement( 'li' );
					all = li;
					var a = head.querySelector( 'a' ).cloneNode( false );
					a.removeAttribute( 'aria-current' );
					a.textContent = groups[ parent ].all;
					li.appendChild( a );
					ul.appendChild( li );
				}
				kids.forEach( function ( kid ) {
					ul.appendChild( kid );
				} );
				head.classList.add( 'evf-menu-group' );
				head.querySelector( 'a' ).setAttribute( 'aria-controls', ul.id );
				head.appendChild( ul );
				built.push( { parent: parent, head: head, all: all, routes: [ parent ].concat( groups[ parent ].children ) } );
			} );
			if ( ! built.length ) {
				return;
			}
			// On Eventful's page the app may make the sidebar scroll on its own
			// (AdminMenuScrollFix), which cuts off anything beside it: then a
			// group's flyout is placed on the screen (position: fixed) next to
			// its item each time it opens, as the app does for WordPress's flyouts.
			var wrap = document.getElementById( 'adminmenuwrap' );
			var rtl = document.body.classList.contains( 'rtl' );
			var clear = function ( ul ) {
				ul.style.position = '';
				ul.style.top = '';
				ul.style.left = '';
			};
			var place = function ( g ) {
				var ul = g.head.querySelector( ':scope > .evf-menu-sub' );
				var inline = g.head.classList.contains( 'evf-open' ) && menu.classList.contains( 'wp-has-current-submenu' );
				if ( inline || ! wrap || window.innerWidth < 783 || 'visible' === window.getComputedStyle( wrap ).overflowY ) {
					clear( ul );
					return;
				}
				var row = g.head.getBoundingClientRect();
				ul.style.position = 'fixed';
				ul.style.left = Math.round( rtl ? row.left - ul.offsetWidth : row.right ) + 'px';
				var top = Math.min( Math.max( row.top, 32 ), Math.max( 32, window.innerHeight - ul.offsetHeight ) );
				ul.style.top = Math.round( top ) + 'px';
			};
			built.forEach( function ( g ) {
				var ul = g.head.querySelector( ':scope > .evf-menu-sub' );
				g.head.addEventListener( 'mouseenter', function () {
					place( g );
				} );
				g.head.addEventListener( 'focusin', function () {
					place( g );
				} );
				g.head.addEventListener( 'mouseleave', function () {
					if ( ! g.head.contains( document.activeElement ) ) {
						clear( ul );
					}
				} );
				g.head.addEventListener( 'focusout', function ( e ) {
					if ( ! g.head.contains( e.relatedTarget ) && ! g.head.matches( ':hover' ) ) {
						clear( ul );
					}
				} );
			} );
			var bg = window.getComputedStyle( list ).backgroundColor;
			if ( bg ) {
				menu.style.setProperty( '--evf-menu-bg', bg );
			}
			// The open group: the one the current screen of Eventful's page belongs to.
			var onPage = new URLSearchParams( window.location.search ).get( 'page' ) === <?php echo wp_json_encode( $parent ); ?>;
			var sync = function () {
				var current = onPage ? route( window.location.hash ) : null;
				built.forEach( function ( g ) {
					var open = null !== current && g.routes.indexOf( current ) > -1;
					if ( g.head.classList.contains( 'evf-open' ) !== open ) {
						g.head.classList.toggle( 'evf-open', open );
						if ( open ) {
							clear( g.head.querySelector( ':scope > .evf-menu-sub' ) );
						}
					}
					// The group's item is a heading: its "All …" link is the one marked
					// current (the app marks every link to the current screen).
					if ( g.head.classList.contains( 'current' ) ) {
						g.head.classList.remove( 'current' );
					}
					if ( g.all && onPage && g.all.classList.contains( 'current' ) !== ( current === g.parent ) ) {
						g.all.classList.toggle( 'current', current === g.parent );
					}
					var a = g.head.querySelector( ':scope > a' );
					if ( a.getAttribute( 'aria-expanded' ) !== String( open ) && onPage ) {
						a.setAttribute( 'aria-expanded', String( open ) );
					}
				} );
			};
			sync();
			if ( onPage ) {
				// The app changes the address with pushState (no hashchange), and
				// marks the current item as it does: follow both.
				window.addEventListener( 'hashchange', sync );
				window.addEventListener( 'popstate', sync );
				new MutationObserver( sync ).observe( list, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
			}
		} )();
		<?php
		wp_print_inline_script_tag( (string) ob_get_clean(), array( 'id' => 'eventful-menu-groups-js' ) );
	}
}
