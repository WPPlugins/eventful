<?php
/**
 * Read-only request context handed to `eventful_standalone_pre_view_html`
 * filters, with the same get( $key, $default ) shape as The Events
 * Calendar's context, so code like Replace Layout reads both alike.
 *
 * Keys: view, keyword, event_category (term ID), post_tag (term ID),
 * term_id, featured, event_date, page_key (the Replace Layout page key).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Frontend;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class View_Context {

	/** @var array */
	private $data;

	/**
	 * @param View $view View.
	 */
	public function __construct( View $view ) {
		$term = $view->category ? $view->category : $view->tag;
		if ( $view->category ) {
			// Replace Layout page keys are saved configuration and always use The
			// Events Calendar's names (D-15, D-38).
			$page = 'tax-' . Ids::tec( 'CATEGORY' );
		} elseif ( $view->tag ) {
			$page = Ids::tec( 'TAG' );
		} elseif ( '' !== $view->keyword ) {
			$page = Ids::tec( 'EVENT' ) . '_search';
		} else {
			$page = 'post_type-' . Ids::tec( 'EVENT' );
		}
		$this->data = array(
			'view'           => $view->slug,
			'keyword'        => $view->keyword,
			'event_category' => $view->category ? (int) $view->category->term_id : 0,
			Ids::eventful( 'TAG' )         => $view->tag ? (int) $view->tag->term_id : 0,
			'term_id'        => $term ? (int) $term->term_id : 0,
			'featured'       => $view->featured,
			'event_date'     => $view->date,
			'page_key'       => $page,
			'view_object'    => $view,
		);
	}

	/**
	 * A context value.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $default;
	}
}
