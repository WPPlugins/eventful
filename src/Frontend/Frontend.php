<?php

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package eventful
 * @subpackage eventful/Frontend
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Frontend;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulLiveFilter;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulQueryInside;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulLoopHtml;
if (!defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The Frontend class to manage all public facing stuffs.
 *
 * @since 1.0.0
 */
class Frontend
{
	/**
	 * Script and style suffix
	 *
	 * @since 2.2.0
	 * @access protected
	 * @var string
	 */
	protected $suffix;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct()
	{
		$this->load_public_dependencies();
		$this->eventful_public_action();
	}

	private function load_public_dependencies()
	{
		new EventfulLiveFilter();
	}

	private function eventful_public_action()
	{
		add_action('wp_ajax_event_grid_ajax', array($this, 'event_grid_ajax'));
		add_action('wp_ajax_nopriv_event_grid_ajax', array($this, 'event_grid_ajax'));

		add_action('wp_ajax_event_pagination_bar', array($this, 'event_pagination_bar'));
		add_action('wp_ajax_nopriv_event_pagination_bar', array($this, 'event_pagination_bar'));

		add_action('wp_ajax_event_pagination_bar_mobile', array($this, 'event_pagination_bar_mobile'));
		add_action('wp_ajax_nopriv_event_pagination_bar_mobile', array($this, 'event_pagination_bar_mobile'));

		add_action('wp_ajax_event_order', array($this, 'event_order'));
		add_action('wp_ajax_nopriv_event_order', array($this, 'event_order'));

		add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
		add_action('wp_loaded', array($this, 'register_all_scripts'));

		add_shortcode('eventful', array($this, 'eventful_shortcode_render'));

		$this->suffix = (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) || (defined('WP_DEBUG') && WP_DEBUG) ? '' : '.min';

		add_action('wp_footer', [self::class, 'load_font_family']);
	}

	/**
	 * Enqueue the Google Fonts stylesheet for the typography this render used.
	 *
	 * Was an anonymous closure on `wp_footer`, which meant only that hook could
	 * ever reach it. The admin preview builds its own document and never fires
	 * `wp_footer`, so its headings fell back to the theme's font while the front
	 * end showed the configured one — the same layout rendered in two typefaces.
	 * A named static method is callable from both.
	 *
	 * Timing is the whole trick: the global is filled while the templates
	 * render, so this only has anything to enqueue once that has happened. On
	 * the front end `wp_footer` guarantees it; in the preview the markup is
	 * rendered before the document's <head> is printed, which gives the same
	 * ordering.
	 *
	 * @return void
	 */
	public static function load_font_family()
	{
		global $eventful_google_fonts;

		if (empty($eventful_google_fonts)) {
			return;
		}

		// Remove duplicates.
		$fonts = array_unique($eventful_google_fonts);

		// Build the Google Fonts URL.
		$google_fonts_url = add_query_arg(
			array(
				'family'  => implode('|', $fonts),
				'display' => 'swap', // optional, but recommended.
			),
			'https://fonts.googleapis.com/css'
		);

		wp_enqueue_style(
			'eventful-google-fonts',
			// esc_url_raw, not esc_url: this URL is handed to WordPress, which
			// escapes it itself when it prints the <link>. esc_url() encodes the
			// separators as &#038; first, so the printed href came out doubled —
			// "…:700&#038;&#038;ver=2.4.0#038;display=swap" — with the stray #
			// turning the rest into a fragment and dropping display=swap.
			esc_url_raw($google_fonts_url),
			array(),
			EVENTFUL_VERSION
		);
	}

	/**
	 * Live preview Scripts and Styles.
	 */
	public function admin_scripts()
	{
		$current_screen        = get_current_screen();
		$the_current_post_type = is_object($current_screen) ? $current_screen->post_type : '';

		// The React admin is a single top-level page, so its screen carries no
		// post type — the `eventful` check alone left the layout editor without
		// the styles it renders with on the front end. That is what made the
		// icon picker draw 2,106 empty boxes: the glyphs need the icofont
		// stylesheet enqueued below, and it was never reaching this screen.
		// The classic screens still match on post type.
		$is_react_admin = is_object($current_screen)
			&& \ThemeAtelier\Eventful\Admin\Assets::PAGE_SLUG === $current_screen->id
			|| ( is_object($current_screen)
				&& 'toplevel_page_' . \ThemeAtelier\Eventful\Admin\Assets::PAGE_SLUG === $current_screen->id );

		if ('eventful' === $the_current_post_type || $is_react_admin) {
			// CSS Files.
			wp_enqueue_style('eventful-icofont');
			wp_enqueue_style('eventful-swiper-bundle');
			wp_enqueue_style('eventful-grid');
			wp_enqueue_style('eventful-style');

			// JS Files.
			wp_enqueue_script('eventful-swiper-bundle');
			wp_enqueue_script('eventful-lazy');
			wp_enqueue_script('eventful-script');
		}
	}

	/**
	 * Register the All scripts for the public-facing side of the site.
	 *
	 * @since    2.2.0
	 */
	public function register_all_scripts()
	{
		wp_register_style('eventful-icofont', EVENTFUL_DIR_URL . 'src/Frontend/assets/css/icofont.min.css', array(), EVENTFUL_VERSION, 'all');
		wp_register_style('eventful-swiper-bundle', EVENTFUL_DIR_URL . 'src/Frontend/assets/css/swiper-bundle' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');

		wp_register_style('eventful-grid', EVENTFUL_DIR_URL . 'src/Frontend/assets/css/ta-grid' . $this->suffix . '.css', array(), EVENTFUL_VERSION, 'all');
		wp_register_style('eventful-style', EVENTFUL_DIR_URL . 'src/Frontend/assets/css/eventful' . $this->suffix . '.css', array('eventful-swiper-bundle'), EVENTFUL_VERSION, 'all');

		$g_option         = get_option('eventful_settings');
		$eventful_custom_css  = isset($g_option['eventful_custom_css']) ? $g_option['eventful_custom_css'] : '';
		if (!empty($eventful_custom_css)) {
			wp_add_inline_style('eventful-style', $eventful_custom_css);
		}

		wp_register_script('eventful-swiper-bundle', EVENTFUL_DIR_URL . 'src/Frontend/assets/js/swiper-bundle' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
		wp_register_script('eventful-lazy', EVENTFUL_DIR_URL . 'src/Frontend/assets/js/eventful-lazyload' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
		wp_register_script('eventful-script', EVENTFUL_DIR_URL . 'src/Frontend/assets/js/scripts' . $this->suffix . '.js', array('jquery'), EVENTFUL_VERSION, true);
		wp_localize_script(
			'eventful-script',
			'ta_eventful',
			array(
				'ajaxurl' => admin_url('admin-ajax.php'),
				'nonce'   => wp_create_nonce('eventful_nonce'),
			)
		);

		$eventful_custom_js = isset($g_option['eventful_custom_js']) ? $g_option['eventful_custom_js'] : '';
		if (!empty($eventful_custom_js)) {
			wp_add_inline_script('eventful-script', $eventful_custom_js);
		}
	}

	/**
	 * Event Ajax Pagination.
	 */
	public static function event_grid_ajax()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$taxonomy            = isset($_POST['taxonomy']) ? sanitize_text_field(wp_unslash($_POST['taxonomy'])) : '';
		$term_id             = isset($_POST['term_id']) ? sanitize_text_field(wp_unslash($_POST['term_id'])) : '';
		$eventful_lang       = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		// A missing or non-numeric page means the first page; the arithmetic below needs an int.
		$paged               = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list  = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';
		if (!$views_id || 'eventful' !== get_post_type($views_id)) {
			wp_send_json_error(array('message' => esc_html__('Layout not found.', 'eventful')), 400);
		}
		$layout        		 = get_post_meta($views_id, 'eventful_layouts', true);
		$layout_preset 		 = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$options  			 = get_post_meta($views_id, 'eventful_view_options', true);
		// Event display settings.
		$event_content_sorter              = isset($options['event_content_sorter']) ? $options['event_content_sorter'] : '';
		$query_args                       = EventfulQueryInside::get_filtered_content($options, $views_id, $layout_preset);
		$event_limit                       = isset($options['eventful_event_limit']) && !empty($options['eventful_event_limit']) ? $options['eventful_event_limit'] : 10000;
		$new_query_args                   = $query_args;
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = EventfulFunctions::eventful_get_ids($new_query_args);
		$query_args                       = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$new_query_args                   = $query_args;
		$new_query_args['posts_per_page'] = $event_limit;
		$total_posts                      = EventfulFunctions::eventful_count_events($new_query_args);
		$event_offset   = 0;

		$event_limit                       = $total_posts;
		if ($event_limit > 0) {
			// No per-page setting (older layouts): show everything on one page rather than divide by zero.
			$event_per_page = !empty($options['post_per_page']) ? absint($options['post_per_page']) : $event_limit;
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
		$event_filter = isset($options['event_filter']) ? $options['event_filter'] : 'latest';
		if ($event_filter === 'feature') {
			if (!isset($query_args['meta_query']) || !is_array($query_args['meta_query'])) {
				$query_args['meta_query'] = array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Event dates and options live in post meta; the query is paginated.
			}
			$query_args['meta_query'][] = array(
				'key'   => Ids::META_FEATURED(),
				'value' => '1',
			);
		}
		$eventful_query           = new \WP_Query($query_args);
		$start_count = isset($offset) ? (int) $offset + 1 : 1;
		EventfulLoopHtml::eventful_get_posts($options, $layout_preset, $event_content_sorter, $eventful_query->posts, $views_id, $start_count);
		die();
	}

	/**
	 * Event Ajax Pagination.
	 */
	public static function event_pagination_bar()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list  = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';
		$options        	 = get_post_meta($views_id, 'eventful_view_options', true);
		$layout              = get_post_meta($views_id, 'eventful_layouts', true);
		$layout_preset       = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$query_args          = EventfulQueryInside::get_filtered_content($options, $views_id, $layout_preset);
		$new_query_args                   = $query_args;
		$event_limit                       = isset($options['eventful_event_limit']) && !empty($options['eventful_event_limit']) ? $options['eventful_event_limit'] : 10000;
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = EventfulFunctions::eventful_get_ids($new_query_args);
		$query_args         = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$query_args['lang'] = '';
		$query_args['posts_per_page'] = -1;
		$events_found          = EventfulFunctions::eventful_count_events($query_args);
		EventfulLoopHtml::eventful_pagination_bar($events_found, $options, $layout, $views_id, $paged);
		die();
	}

	/**
	 * Event Ajax mobile Pagination.
	 */
	public static function event_pagination_bar_mobile()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		$views_id            = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword             = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$eventful_lang            = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		$paged               = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list  = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';
		$options        	 = get_post_meta($views_id, 'eventful_view_options', true);
		$layout              = get_post_meta($views_id, 'eventful_layouts', true);
		$layout_preset       = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$query_args          = EventfulQueryInside::get_filtered_content($options, $views_id, $layout_preset, 'on_mobile');
		$query_event_ids                   = array('');
		$query_args = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);
		$query_args['posts_per_page'] = -1;
		$events_found  = EventfulFunctions::eventful_count_events($query_args);
		EventfulLoopHtml::eventful_pagination_bar($events_found, $options, $layout, $views_id, $paged, 'on_mobile');
		die();
	}

	/**
	 * Event Ajax filter.
	 */
	public static function event_order()
	{
		if (! check_ajax_referer('eventful_nonce', 'nonce', false)) {
			EventfulFunctions::eventful_ajax_denied();
		}
		$views_id               = isset($_POST['id']) ? absint($_POST['id']) : '';
		$keyword                = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
		$eventful_lang               = isset($_POST['lang']) ? sanitize_text_field(wp_unslash($_POST['lang'])) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized leaf by leaf by eventful_pro_sanitize_term_list().
		$selected_term_list     = isset($_POST['term_list']) ? EventfulFunctions::eventful_sanitize_term_list(wp_unslash($_POST['term_list'])) : '';
		$layout                 = get_post_meta($views_id, 'eventful_layouts', true);
		$layout_preset          = isset($layout['eventful_layout_preset']) ? $layout['eventful_layout_preset'] : '';
		$options           		= get_post_meta($views_id, 'eventful_view_options', true);
		$event_content_sorter    = isset($options['event_content_sorter']) ? $options['event_content_sorter'] : '';
		$query_args             = EventfulQueryInside::get_filtered_content($options, $views_id, $layout_preset);

		$new_query_args                   = $query_args;
		$event_limit                       = isset($options['eventful_event_limit']) && !empty($options['eventful_event_limit']) ? $options['eventful_event_limit'] : 10000;
		$new_query_args['posts_per_page'] = $event_limit;
		$query_event_ids                   = EventfulFunctions::eventful_get_ids($new_query_args);
		$query_args                       = EventfulFunctions::modify_query_params($query_args, $keyword, $selected_term_list, $query_event_ids, $eventful_lang);

		$eventful_query                        = new \WP_Query($query_args);
		EventfulLoopHtml::eventful_get_posts($options, $layout_preset, $event_content_sorter, $eventful_query->posts, $views_id);
		die();
	}

	/**
	 * Function get layout from atts and create class depending on it.
	 *
	 * @since 2.0
	 * @param array $attribute attribute of this shortcode.
	 */
	public function eventful_shortcode_render($attribute)
	{
		if (empty($attribute['id'])) {
			return;
		}
		$eventful_gl_id = $attribute['id']; // Eventful global ID for Shortcode meta boxes.
		// Only a real layout renders. A wrong or deleted ID used to render every event with
		// default settings (and Event schema); now visitors get nothing and editors a note.
		$layout_post = get_post(absint($eventful_gl_id));
		if (!$layout_post || 'eventful' !== $layout_post->post_type
			|| ('publish' !== $layout_post->post_status && !current_user_can('edit_post', $layout_post->ID))) {
			return current_user_can('edit_posts')
				/* translators: %s: the id attribute given to the shortcode. */
				? '<!-- ' . esc_html(sprintf(__('Eventful: no published layout with ID %s.', 'eventful'), (string) $eventful_gl_id)) . ' -->'
				: '';
		}
		// Preset Layouts.
		$layout        	= get_post_meta($eventful_gl_id, 'eventful_layouts', true);
		$options  		= get_post_meta($eventful_gl_id, 'eventful_view_options', true);
		$options		= apply_filters('eventful_view_options', $options, $eventful_gl_id);

		$section_title 	= get_the_title($eventful_gl_id);
		ob_start();
		EventfulLoopHtml::eventful_html_show($options, $layout, $eventful_gl_id, $section_title);
		return ob_get_clean();
	}
}
