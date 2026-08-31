<?php

/**
 * The admin backend preview.
 *
 * @link        https://themeatelier.com/
 * @since      2.4.0
 *
 * @package    eventful
 * @subpackage eventful/Admin
 */

namespace ThemeAtelier\Eventful\Admin\Preview;

use ThemeAtelier\Eventful\Frontend\Helpers\EventfulQueryInside;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulLoopHtml;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The admin preview.
 */
class Preview
{

	/**
	 * Script and style suffix
	 *
	 * @since 2.4.0
	 * @access protected
	 * @var string
	 */
	protected $main;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    2.4.0
	 */
	public function __construct()
	{
		$this->eventful_preview_action();
		$this->main      = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG || defined('WP_DEBUG') && WP_DEBUG ? '' : '.min';
	}

	/**
	 * Public Action
	 *
	 * @return void
	 */
	private function eventful_preview_action()
	{
		add_action('wp_ajax_admin_event_grid_ajax', array($this, 'admin_event_grid_ajax'));

		add_action('wp_ajax_admin_event_pagination_bar', array($this, 'admin_event_pagination_bar'));

		add_action('wp_ajax_admin_event_pagination_bar_mobile', array($this, 'admin_event_pagination_bar_mobile'));

		add_action('wp_ajax_admin_event_order', array($this, 'admin_event_order'));

		add_shortcode('eventful', array($this, 'eventful_shortcode_render'));

		// Admin Preview.
		add_action('wp_ajax_eventful_admin_preview', array($this, 'eventful_admin_preview'));
	}

	/**
	 * Event Ajax Pagination.
	 */
	public static function admin_event_grid_ajax()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		EventfulFunctions::eventful_verify_admin_capability();
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang       = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list  = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';

		$settings = array();
		// `data` is absent whenever this endpoint is reached outside the admin
		// preview. Reading it unguarded raises "Undefined array key" on PHP 8 and
		// passing null to parse_str() is deprecated on 8.1.
		$posted_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : ''; // phpcs:ignore
		parse_str($posted_data, $settings); // phpcs:ignore
		$view_options       = isset($settings['eventful_view_options']) ? $settings['eventful_view_options'] : array();
		$layout         	= isset($settings['eventful_layouts']) ? $settings['eventful_layouts'] : array();
		$layout_preset 		= isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$event_content_sorter              = isset($view_options['event_content_sorter']) ? $view_options['event_content_sorter'] : '';
		$query_args                       = EventfulQueryInside::get_filtered_content($view_options, $views_id, $layout_preset);
		$event_limit                       = isset($view_options['eventful_event_limit']) && !empty($view_options['eventful_event_limit']) ? $view_options['eventful_event_limit'] : 10000;
		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = get_posts($new_query_args);
		$query_args                       = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$new_query_args['posts_per_page'] = $event_limit;
		$total_posts                      = count(tribe_get_events($new_query_args));
		$event_offset   = 0;

		$event_limit                       = $total_posts;
		if ($event_limit > 0) {
			$event_per_page = isset($view_options['post_per_page']) ? $view_options['post_per_page'] : '';
			$event_per_page = ($event_per_page > $event_limit) ? $event_limit : $event_per_page;
			if ($event_limit < 1) {
				$total_page = 0;
			} else {
				$total_page = EventfulFunctions::eventful_max_pages($event_limit, $event_per_page);
			}
			$eventful_last_page_post   = EventfulFunctions::eventful_last_page_post($event_limit, $event_per_page, $total_page);
			$offset               = (int) $event_per_page * ($paged - 1);
			$query_args['offset'] = (int) $offset + (int) 0;
			if ($total_page == $paged) {
				$query_args['posts_per_page'] = $eventful_last_page_post;
			}
			if ($paged > $total_page) {
				return false;
			}
		}
		$query_args['paged'] = $paged;
		$event_filter = isset($view_options['event_filter']) ? $view_options['event_filter'] : 'latest';
		if ($event_filter === 'feature') {
			if (!isset($query_args['meta_query']) || !is_array($query_args['meta_query'])) {
				$query_args['meta_query'] = array();
			}
			$query_args['meta_query'][] = array(
				'key'   => '_tribe_featured',
				'value' => '1',
			);
		}
		$eventful_query           = new \WP_Query($query_args);

		EventfulLoopHtml::eventful_get_posts($view_options, $layout_preset, $event_content_sorter, $eventful_query->posts, $views_id);
		die();
	}

	/**
	 * Admin Event Ajax Pagination.
	 */
	public static function admin_event_pagination_bar()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		EventfulFunctions::eventful_verify_admin_capability();
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list  = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';
		$settings 			 = array();
		// `data` is absent whenever this endpoint is reached outside the admin
		// preview. Reading it unguarded raises "Undefined array key" on PHP 8 and
		// passing null to parse_str() is deprecated on 8.1.
		$posted_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : ''; // phpcs:ignore
		parse_str($posted_data, $settings); // phpcs:ignore
		$view_options         = isset($settings['eventful_view_options']) ? $settings['eventful_view_options'] : array();
		$layout         	= isset($settings['eventful_layouts']) ? $settings['eventful_layouts'] : array();
		$layout_preset       = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$pagination_type     = isset($view_options['event_pagination_type']) ? $view_options['event_pagination_type'] : '';
		$pagination_type     = isset($view_options['event_pagination_type_mobile']) ? $view_options['event_pagination_type_mobile'] : '';
		$query_args          = EventfulQueryInside::get_filtered_content($view_options, $views_id, $layout_preset);

		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$event_limit                       = isset($view_options['eventful_event_limit']) && !empty($view_options['eventful_event_limit']) ? $view_options['eventful_event_limit'] : 10000;
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = get_posts($new_query_args);
		$query_args         = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$query_args['lang'] = '';
		$query_args['posts_per_page'] = -1;
		$events_found          = count(tribe_get_events($query_args));
		EventfulLoopHtml::eventful_pagination_bar($events_found, $view_options, $layout, $views_id, $paged);
		die();
	}

	/**
	 * Admin Event Ajax Pagination Mobile.
	 */
	public static function admin_event_pagination_bar_mobile()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		EventfulFunctions::eventful_verify_admin_capability();
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list  = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';
		$settings = array();
		// `data` is absent whenever this endpoint is reached outside the admin
		// preview. Reading it unguarded raises "Undefined array key" on PHP 8 and
		// passing null to parse_str() is deprecated on 8.1.
		$posted_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : ''; // phpcs:ignore
		parse_str($posted_data, $settings); // phpcs:ignore
		$view_options         = isset($settings['eventful_view_options']) ? $settings['eventful_view_options'] : array();
		$layout         	= isset($settings['eventful_layouts']) ? $settings['eventful_layouts'] : array();
		$layout_preset       = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$pagination_type     = isset($view_options['event_pagination_type']) ? $view_options['event_pagination_type'] : '';
		$pagination_type     = isset($view_options['event_pagination_type_mobile']) ? $view_options['event_pagination_type_mobile'] : '';
		$query_args          = EventfulQueryInside::get_filtered_content($view_options, $views_id, $layout_preset, 'on_mobile');
		$tax_settings        = array();
		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$event_limit                       = isset($view_options['eventful_event_limit']) && !empty($view_options['eventful_event_limit']) ? $view_options['eventful_event_limit'] : 10000;
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = get_posts($new_query_args);
		$query_event_ids                   = array('');
		$query_args = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$query_args['posts_per_page'] = -1;
		$events_found  = count(tribe_get_events($query_args));
		EventfulLoopHtml::eventful_pagination_bar($events_found, $view_options, $layout, $views_id, $paged, 'on_mobile');
		die();
	}

	/**
	 * Admin Event Ajax filter.
	 */
	public static function admin_event_order()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		EventfulFunctions::eventful_verify_admin_capability();
		$views_id               = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword                = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$taxonomy               = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id                = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang               = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list     = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';

		$settings = array();
		// `data` is absent whenever this endpoint is reached outside the admin
		// preview. Reading it unguarded raises "Undefined array key" on PHP 8 and
		// passing null to parse_str() is deprecated on 8.1.
		$posted_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : ''; // phpcs:ignore
		parse_str($posted_data, $settings); // phpcs:ignore
		$view_options         = isset($settings['eventful_view_options']) ? $settings['eventful_view_options'] : array();
		$layout         = isset($settings['eventful_layouts']) ? $settings['eventful_layouts'] : array();
		$layout_preset          = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$pagination_type        = isset($view_options['event_pagination_type']) ? $view_options['event_pagination_type'] : '';
		$pagination_type_mobile = isset($view_options['event_pagination_type_mobile']) ? $view_options['event_pagination_type_mobile'] : '';
		$event_content_sorter    = isset($view_options['event_content_sorter']) ? $view_options['event_content_sorter'] : '';
		$query_args             = EventfulQueryInside::get_filtered_content($view_options, $views_id, $layout_preset);

		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$event_limit                       = isset($view_options['eventful_event_limit']) && !empty($view_options['eventful_event_limit']) ? $view_options['eventful_event_limit'] : 10000;
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = get_posts($new_query_args);
		$query_args                       = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$eventful_query                        = new \WP_Query($query_args);

		EventfulLoopHtml::eventful_get_posts($view_options, $layout_preset, $event_content_sorter, $eventful_query->posts, $views_id);
		die();
	}

	/**
	 * Eventful Admin Preview.
	 *
	 * @since 2.4.0
	 */
	public function eventful_admin_preview()
	{
		$nonce = isset($_POST['ajax_nonce']) ? sanitize_text_field(wp_unslash($_POST['ajax_nonce'])) : ''; // phpcs:ignore
		if (! wp_verify_nonce($nonce, 'eventful_metabox_nonce')) {
			return;
		}
		// A valid nonce alone is not enough: this renders a preview out of
		// view settings taken straight from the request body.
		if (! current_user_can(EventfulFunctions::eventful_dashboard_capability())) {
			return;
		}

		$settings = array();
		// `data` is absent whenever this endpoint is reached outside the admin
		// preview. Reading it unguarded raises "Undefined array key" on PHP 8 and
		// passing null to parse_str() is deprecated on 8.1.
		$posted_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : ''; // phpcs:ignore
		parse_str($posted_data, $settings); // phpcs:ignore
		$event_id            = isset($settings['post_ID']) ? $settings['post_ID'] : '';
		// Preset Layouts.
		$options  			= isset($settings['eventful_view_options']) ? $settings['eventful_view_options'] : array();
		$layouts            = isset($settings['eventful_layouts']) ? $settings['eventful_layouts'] : array();
		$enqueue_fonts             = array();
		// Google fonts.
		$section_title_typography           = isset($options['section_title_typography']) ? $options['section_title_typography'] : '';
		$thumb_archive_typography           = isset($options['thumb_archive_typography']) ? $options['thumb_archive_typography'] : '';
		$event_title_typography             = isset($options['event_title_typography']) ? $options['event_title_typography'] : '';
		$event_fildes_typography         	= isset($options['event_fildes_typography']) ? $options['event_fildes_typography'] : '';
		$event_content_typography   		= isset($options['event_content_typography']) ? $options['event_content_typography'] : '';
		$all_fonts                        	= array();
		$eventful_typography   = array();
		$eventful_typography[] = $section_title_typography;
		$eventful_typography[] = $thumb_archive_typography;
		$eventful_typography[] = $event_title_typography;
		$eventful_typography[] = $event_fildes_typography;
		$eventful_typography[] = $event_content_typography;
		$eventful_typography[] = isset($options['read_more_typography']) ? $options['read_more_typography'] : array(
			'font-family'        => '',
			'font-weight'        => '600',
			'subset'             => '',
			'font-size'          => '12',
			'tablet-font-size'   => '12',
			'mobile-font-size'   => '10',
			'line-height'        => '18',
			'tablet-line-height' => '18',
			'mobile-line-height' => '16',
			'letter-spacing'     => '0',
			'text-align'         => 'left',
			'text-transform'     => 'uppercase',
			'type'               => '',
			'unit'               => 'px',
		);

		if (! empty($eventful_typography)) {
			foreach ($eventful_typography as $font) {
				if (isset($font['font-family']) && isset($font['type']) && 'google' === $font['type']) {
					$variant     = (isset($font['font-weight']) && '' !== $font['font-weight']) ? ':' . $font['font-weight'] : '';
					$all_fonts[] = $font['font-family'] . $variant;
				}
			}
		}
		if ($all_fonts) {
			$enqueue_fonts[] = $all_fonts;
		}

		// Enqueue Google fonts.
		if (! empty($enqueue_fonts)) {
			// Registered and printed rather than echoed, so the handle goes through
			// the normal styles API. wp_enqueue_style() alone cannot be used here:
			// this is an AJAX fragment, so there is no wp_head() to print it.
			$eventful_fonts_url = add_query_arg(
				'family',
				implode('|', array_merge(...$enqueue_fonts)),
				'https://fonts.googleapis.com/css'
			);
			wp_register_style('eventful-preview-fonts', $eventful_fonts_url, array(), EVENTFUL_VERSION, 'all');
			wp_print_styles('eventful-preview-fonts');
		}
?>
		<div class="eventful_preview_header">
			<div class="eventful_dot_wrap">
				<span class="dot dot-red"></span>
				<span class="dot dot-yellow"></span>
				<span class="dot dot-success"></span>
			</div>
		</div>
		<?php
		$section_title = get_the_title($event_id);
		EventfulLoopHtml::eventful_html_show($options, $layouts, $event_id, $section_title);

		?>
		<?php
		// Printed rather than enqueued: this is an AJAX fragment, so there is no
		// wp_footer() for wp_enqueue_script() to hook into.
		//
		// Registered with NO dependencies on purpose. In an admin-ajax request
		// nothing is marked done yet, so declaring 'jquery' here would make
		// wp_print_scripts() emit jQuery into this fragment as well. The response
		// is injected with .html(), which runs those tags, so a second jQuery would
		// replace the page's instance and take every jQuery plugin registered
		// against it with it -- that is what stopped $.fn.bxSlider (ticker mode)
		// from existing by the time preview.js ran. jQuery is already on the page.
		wp_register_script('eventful-preview', EVENTFUL_PLUGINS_URL . '/src/Admin/assets/js/preview' . $this->main . '.js', array(), EVENTFUL_VERSION, true);
		wp_print_scripts('eventful-preview');
		?>

<?php
		die();
	}
}
