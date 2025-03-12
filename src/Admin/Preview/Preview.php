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

use ThemeAtelier\Eventful\Frontend\Frontend;
use ThemeAtelier\Eventful\Helpers\EventfulFunctions;
use ThemeAtelier\Eventful\Helpers\EventfulLoopHtml;
use ThemeAtelier\Eventful\Helpers\EventfulQueryInside;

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
		add_action('wp_ajax_post_admin_grid_ajax', array($this, 'post_admin_grid_ajax'));
		add_action('wp_ajax_nopriv_post_admin_grid_ajax', array($this, 'post_admin_grid_ajax'));

		add_action('wp_ajax_eventful_admin_post_eventfulup', array($this, 'eventful_admin_post_eventfulup'));
		add_action('wp_ajax_nopriv_eventful_admin_post_eventfulup', array($this, 'eventful_admin_post_eventfulup'));

		add_action('wp_ajax_post_admin_pagination_bar', array($this, 'post_admin_pagination_bar'));
		add_action('wp_ajax_nopriv_post_admin_pagination_bar', array($this, 'post_admin_pagination_bar'));

		add_action('wp_ajax_post_admin_pagination_bar_mobile', array($this, 'post_admin_pagination_bar_mobile'));
		add_action('wp_ajax_nopriv_post_admin_pagination_bar_mobile', array($this, 'post_admin_pagination_bar_mobile'));

		add_action('wp_ajax_eventful_admin_post_order', array($this, 'eventful_admin_post_order'));
		add_action('wp_ajax_nopriv_eventful_admin_post_order', array($this, 'eventful_admin_post_order'));

		// Admin Preview.
		add_action('wp_ajax_eventful_preview_meta_box', array($this, 'eventful_backend_preview'));
	}

	/**
	 * Post Ajax Pagination.
	 */
	public static function post_admin_grid_ajax()
	{
		if (isset($_POST['nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'ta_eventful_nonce')) {
			return false;
		}
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$orderby             = isset($_POST['orderby']) ? sanitize_text_field(wp_unslash($_POST['orderby'])) : '';
		$order               = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$author_id           = isset($_POST['author_id']) ? sanitize_text_field(wp_unslash($_POST['author_id'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		$selected_term_list  = isset($_POST['term_list']) ? rest_sanitize_array(wp_unslash($_POST['term_list'])) : '';
		$settings            = array();
		parse_str($_POST['data'], $settings); // phpcs:ignore
		$layout                 = $settings['eventful_layouts'];
		$view_options           = $settings['eventful_view_options'];
		$layout_preset = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';

		// Post display settings.
		if ('filter_layout' === $layout_preset) {
			$pagination_type        = isset($view_options['filter_pagination_type']) ? $view_options['filter_pagination_type'] : '';
			$pagination_type_mobile = isset($view_options['filter_pagination_type']) ? $view_options['filter_pagination_type'] : '';
		} else {
			$pagination_type        = isset($view_options['post_pagination_type']) ? $view_options['post_pagination_type'] : '';
			$pagination_type_mobile = isset($view_options['post_pagination_type_mobile']) ? $view_options['post_pagination_type_mobile'] : '';
		}

		if ('ajax_number' === $pagination_type) {
			if (empty($paged)) {
				$paged = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
			}
		}
		$post_content_sorter              = isset($view_options['post_content_sorter']) ? $view_options['post_content_sorter'] : '';
		$query_args                       = EventfulQueryInside::eventful_get_filtered_content($view_options, $views_id, $layout_preset);
		$post_limit                       = isset($view_options['eventful_post_limit']) && !empty($view_options['eventful_post_limit']) ? $view_options['eventful_post_limit'] : 10000;
		$post_offset                      = isset($view_options['eventful_post_offset']) ? $view_options['eventful_post_offset'] : 0;
		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$new_query_args['posts_per_page'] = $post_limit;
		$query_post_ids                   = get_posts($new_query_args);
		$relation                         = isset($view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation']) ? $view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation'] : 'AND';
		$query_args                       = EventfulFunctions::eventful_modify_query_params($query_args, $keyword, $author_id, $orderby, $order, $selected_term_list, $post_offset, $relation, $query_post_ids, $eventful_lang);
		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$new_query_args['posts_per_page'] = $post_limit;
		$total_posts                      = count(get_posts($new_query_args));
		$post_limit                       = $total_posts;
		if ($post_limit > 0) {
			$post_per_page = isset($view_options['post_per_page']) ? $view_options['post_per_page'] : 12;

			$post_per_page = ($post_per_page > $post_limit) ? $post_limit : $post_per_page;
			if ($post_limit < 1) {
				$total_page = 0;
			} else {
				$total_page = EventfulFunctions::eventful_max_pages($post_limit, $post_per_page);
			}
			$eventful_last_page_post   = EventfulFunctions::eventful_last_page_post($post_limit, $post_per_page, $total_page);
			$offset               = (int) $post_per_page * ($paged - 1);
			$query_args['offset'] = (int) $offset + (int) $post_offset;
			if ($total_page == $paged) {
				$query_args['posts_per_page'] = $eventful_last_page_post;
			}
			if ($paged > $total_page) {
				return false;
			}
		}
		$query_args['paged'] = $paged;
		$eventful_query           = new \WP_Query($query_args);
		EventfulLoopHtml::eventful_get_posts($view_options, $layout_preset, $post_content_sorter, $eventful_query, $views_id);
		die();
	}

	/**
	 * Post Ajax Pagination.
	 */
	public static function post_admin_pagination_bar()
	{
		if (!current_user_can('manage_options')) {
			return;
		}

		if (isset($_POST['nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'ta_eventful_nonce')) {
			return false;
		}
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$orderby             = isset($_POST['orderby']) ? sanitize_text_field(wp_unslash($_POST['orderby'])) : '';
		$order               = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$author_id           = isset($_POST['author_id']) ? sanitize_text_field(wp_unslash($_POST['author_id'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		$selected_term_list  = isset($_POST['term_list']) ? rest_sanitize_array(wp_unslash($_POST['term_list'])) : '';
		$settings            = array();
		parse_str($_POST['data'], $settings); // phpcs:ignore
		$layout                 = $settings['eventful_layouts'];
		$view_options           = $settings['eventful_view_options'];
		$layout_preset       = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$pagination_type     = isset($view_options['post_pagination_type']) ? $view_options['post_pagination_type'] : '';
		$pagination_type     = isset($view_options['post_pagination_type_mobile']) ? $view_options['post_pagination_type_mobile'] : '';
		$query_args          = EventfulQueryInside::eventful_get_filtered_content($view_options, $views_id, $layout_preset);

		$post_offset                      = isset($view_options['eventful_post_offset']) ? $view_options['eventful_post_offset'] : 0;
		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$post_limit                       = isset($view_options['eventful_post_limit']) && !empty($view_options['eventful_post_limit']) ? $view_options['eventful_post_limit'] : 10000;
		$new_query_args['posts_per_page'] = $post_limit;
		$query_post_ids                   = get_posts($new_query_args);

		$relation           = isset($view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation']) ? $view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation'] : 'AND';
		$query_args         = EventfulFunctions::eventful_modify_query_params($query_args, $keyword, $author_id, $orderby, $order, $selected_term_list, $post_offset, $relation, $query_post_ids, $eventful_lang);
		$query_args['lang'] = '';
		$eventful_query          = new \WP_Query($query_args);
		EventfulLoopHtml::eventful_pagination_bar($eventful_query, $view_options, $layout, $views_id, $paged);
		die();
	}

	/**
	 * Post Ajax mobile Pagination.
	 */
	public static function post_admin_pagination_bar_mobile()
	{
		if (isset($_POST['nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'ta_eventful_nonce')) {
			return false;
		}
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$orderby             = isset($_POST['orderby']) ? sanitize_text_field(wp_unslash($_POST['orderby'])) : '';
		$order               = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$author_id           = isset($_POST['author_id']) ? sanitize_text_field(wp_unslash($_POST['author_id'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		$selected_term_list  = isset($_POST['term_list']) ? rest_sanitize_array(wp_unslash($_POST['term_list'])) : '';
		$settings            = array();
		parse_str($_POST['data'], $settings); // phpcs:ignore
		$layout                 = $settings['eventful_layouts'];
		$view_options           = $settings['eventful_view_options'];
		$layout_preset       = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$pagination_type     = isset($view_options['post_pagination_type']) ? $view_options['post_pagination_type'] : '';
		$pagination_type     = isset($view_options['post_pagination_type_mobile']) ? $view_options['post_pagination_type_mobile'] : '';
		$query_args          = EventfulQueryInside::eventful_get_filtered_content($view_options, $views_id, $layout_preset, 'on_mobile');
		$tax_settings        = array();
		$post_offset         = isset($view_options['eventful_post_offset']) ? $view_options['eventful_post_offset'] : 0;

		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$post_limit                       = isset($view_options['eventful_post_limit']) && !empty($view_options['eventful_post_limit']) ? $view_options['eventful_post_limit'] : 10000;
		$new_query_args['posts_per_page'] = $post_limit;
		$query_post_ids                   = get_posts($new_query_args);
		$query_post_ids                   = array('');

		$relation   = isset($view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation']) ? $view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation'] : 'AND';
		$query_args = EventfulFunctions::eventful_modify_query_params($query_args, $keyword, $author_id, $orderby, $order, $selected_term_list, $post_offset, $relation, $query_post_ids, $eventful_lang);
		$eventful_query  = new \WP_Query($query_args);
		EventfulLoopHtml::eventful_pagination_bar($eventful_query, $view_options, $layout, $views_id, $paged, 'on_mobile');
		die();
	}

	/**
	 * Post Ajax filter.
	 */
	public static function eventful_admin_post_order()
	{
		if (isset($_POST['nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'ta_eventful_nonce')) {
			return false;
		}
		$views_id               = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword                = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$orderby                = isset($_POST['orderby']) ? sanitize_text_field(wp_unslash($_POST['orderby'])) : '';
		$order                  = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
		$taxonomy               = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id                = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang               = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$author_id              = isset($_POST['author_id']) ? sanitize_text_field(wp_unslash($_POST['author_id'])) : '';
		$selected_term_list     = isset($_POST['term_list']) ? rest_sanitize_array(wp_unslash($_POST['term_list'])) : '';
		$settings            = array();
		parse_str($_POST['data'], $settings); // phpcs:ignore
		$layout                 = $settings['eventful_layouts'];
		$view_options           = $settings['eventful_view_options'];
		$layout_preset          = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$pagination_type        = isset($view_options['post_pagination_type']) ? $view_options['post_pagination_type'] : '';
		$pagination_type_mobile = isset($view_options['post_pagination_type_mobile']) ? $view_options['post_pagination_type_mobile'] : '';
		$post_content_sorter    = isset($view_options['post_content_sorter']) ? $view_options['post_content_sorter'] : '';
		$query_args             = EventfulQueryInside::eventful_get_filtered_content($view_options, $views_id, $layout_preset);
		$post_offset            = isset($view_options['eventful_post_offset']) ? $view_options['eventful_post_offset'] : 0;

		$new_query_args                   = $query_args;
		$new_query_args['fields']         = 'ids';
		$post_limit                       = isset($view_options['eventful_post_limit']) && !empty($view_options['eventful_post_limit']) ? $view_options['eventful_post_limit'] : 10000;
		$new_query_args['posts_per_page'] = $post_limit;
		$query_post_ids                   = get_posts($new_query_args);
		$relation                         = isset($view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation']) ? $view_options['eventful_filter_by_taxonomy']['eventful_taxonomies_relation'] : 'AND';
		$query_args                       = EventfulFunctions::eventful_modify_query_params($query_args, $keyword, $author_id, $orderby, $order, $selected_term_list, $post_offset, $relation, $query_post_ids, $eventful_lang);
		$eventful_query                        = new \WP_Query($query_args);
		EventfulLoopHtml::eventful_get_posts($view_options, $layout_preset, $post_content_sorter, $eventful_query, $views_id);
		die();
	}

	/**
	 * Function Backed preview.
	 *
	 * @since 2.4.0
	 */
	public function eventful_backend_preview()
	{
		$nonce = isset($_POST['ajax_nonce']) ? sanitize_text_field(wp_unslash($_POST['ajax_nonce'])) : ''; // phpcs:ignore
		if (! wp_verify_nonce($nonce, 'eventful_metabox_nonce')) {
			return;
		}
		$settings = array();
		// XSS ok.
		// No worries, This "POST" requests is sanitizing in the below array map.
		$data = ! empty($_POST['data']) ? wp_unslash($_POST['data'])  : ''; // phpcs:ignore
		parse_str($data, $settings);

		$post_id            = $settings['post_ID'];
		// Preset Layouts.
		$view_options  = $settings['eventful_view_options'];
		$layouts       = $settings['eventful_layouts'];

		$custom_css = Frontend::load_dynamic_style($post_id, $view_options, $layouts);
		echo '<style id="eventful_css' . $post_id . '">' . wp_strip_all_tags($custom_css) . '</style>'; // phpcs:ignore

		$enqueue_fonts             = array();
		// Google fonts.
		$section_title_typography              = isset($view_options['section_title_typography']) ? $view_options['section_title_typography'] : '';
		$thumb_archive_typography                  = isset($view_options['thumb_archive_typography']) ? $view_options['thumb_archive_typography'] : '';
		$post_title_typography                   = isset($view_options['post_title_typography']) ? $view_options['post_title_typography'] : '';
		$post_meta_typography                   = isset($view_options['post_meta_typography']) ? $view_options['post_meta_typography'] : '';
		$event_fildes_typography         = isset($view_options['event_fildes_typography']) ? $view_options['event_fildes_typography'] : '';
		$post_content_typography   = isset($view_options['post_content_typography']) ? $view_options['post_content_typography'] : '';
		$custom_fields_typography   = isset($view_options['custom_fields_typography']) ? $view_options['custom_fields_typography'] : '';
		$all_fonts                        = array();
		$eventful_typography   = array();
		$eventful_typography[] = $section_title_typography;
		$eventful_typography[] = $thumb_archive_typography;
		$eventful_typography[] = $post_title_typography;
		$eventful_typography[] = $post_meta_typography;
		$eventful_typography[] = $event_fildes_typography;
		$eventful_typography[] = $post_content_typography;
		$eventful_typography[] = $custom_fields_typography;
		$eventful_typography[] = isset($view_options['read_more_typography']) ? $view_options['read_more_typography'] : array(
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
			echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=' . implode('|', array_merge(...$enqueue_fonts)) . '" media="all">';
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
		$section_title = get_the_title($post_id);
		EventfulLoopHtml::eventful_html_show($view_options, $layouts, $post_id, $section_title);

		?>
		<script src="<?php echo esc_url(EVENTFUL_PLUGINS_URL . '/src/Admin/assets/js/preview' . $this->main . '.js'); ?>" id="eventful-script-js"></script>
		<script src="<?php echo esc_url(EVENTFUL_PLUGINS_URL . '/src/Admin/assets/js/admin-preview' . $this->main . '.js'); ?>" id="admin-preview-js"></script>
<?php
		die();
	}
}
