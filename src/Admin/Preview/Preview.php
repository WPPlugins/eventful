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


use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Events;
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

		// The standalone preview screen, framed by the React editor and
		// opened by "open in a new tab". Served from admin-post.php: an
		// `admin.php?page=` URL has to name a registered menu page, and
		// wp-admin's menu.php rejects anything else before `admin_init`
		// ever runs — see the same note in Eventful Pro.
		add_action('admin_post_' . self::ACTION, array($this, 'render_standalone_preview'));

		// Admin Preview.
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
		$settings = self::ajax_settings($views_id, $posted_data);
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
		$total_posts                      = count(Events::query($new_query_args));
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
				$query_args['meta_query'] = array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Event dates and options live in post meta; the query is paginated.
			}
			$query_args['meta_query'][] = array(
				'key'   => Ids::META_FEATURED(),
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
		$settings = self::ajax_settings($views_id, $posted_data);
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
		$events_found          = count(Events::query($query_args));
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
		$settings = self::ajax_settings($views_id, $posted_data);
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
		$events_found  = count(Events::query($query_args));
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
		$settings = self::ajax_settings($views_id, $posted_data);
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
	 * The view settings an admin AJAX request should render with.
	 *
	 * These endpoints were written for the previous admin, where the preview
	 * sat inside the classic edit screen and `preview.js` could serialize
	 * `form#post` and post it as `data`. The preview is now a document of its
	 * own, so there is no form to serialize and `data` arrives empty — which
	 * left filtering, pagination and the popup re-rendering with no
	 * configuration at all. That is what made them appear broken while the
	 * front end was fine.
	 *
	 * So when `data` carries nothing, fall back to the draft the editor parked
	 * for this user — the very values the preview was rendered from — and then
	 * to what is saved. A filter click now returns the same view the preview
	 * already shows, which is the whole point of previewing.
	 *
	 * @param int    $views_id    The layout being previewed.
	 * @param string $posted_data The serialized form, when there is one.
	 * @return array
	 */
	/**
	 * Carry the active theme's stylesheets into the preview.
	 *
	 * The preview loads the plugin's own CSS and the layout's Google fonts, but
	 * nothing from the theme — so every string the plugin does not style itself
	 * fell back to the browser default, which is a serif. On the site those same
	 * strings inherit the theme's font stack, so the event meta and excerpts
	 * rendered in Times here and in the theme's sans-serif there: the same
	 * layout in two typefaces.
	 *
	 * The theme only registers its stylesheet during `wp_enqueue_scripts`, which
	 * a standalone preview never fires, so the hook is run here and the result
	 * filtered down to the theme's own handles. Everything else that hook
	 * enqueued — WooCommerce, page builders, whatever else is installed — is put
	 * back exactly as it was: this is a preview of a layout, not of the site.
	 *
	 * @return void
	 */
	protected static function enqueue_theme_styles()
	{
		$styles  = wp_styles();
		$scripts = wp_scripts();

		// What the preview itself asked for, before anything else joins in.
		$own_styles  = $styles->queue;
		$own_scripts = $scripts->queue;

		// Front-end territory: third-party callbacks may assume a main query or
		// a template context that does not exist here. A failure in one of them
		// must not take the preview down, so nothing past this point is trusted.
		try {
			do_action('wp_enqueue_scripts'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invokes a core / third-party hook, or a public hook kept unchanged for backward compatibility.
		} catch (\Throwable $e) {
			$styles->queue  = $own_styles;
			$scripts->queue = $own_scripts;
			return;
		}

		$slugs = array_unique(array(get_template(), get_stylesheet()));
		$sheet = get_stylesheet_uri();
		$keep  = $own_styles;

		foreach ($styles->queue as $handle) {
			$src = isset($styles->registered[$handle]) ? $styles->registered[$handle]->src : '';

			foreach ($slugs as $slug) {
				if ($handle === $slug || 0 === strpos($handle, $slug . '-')) {
					$keep[] = $handle;
				}
			}

			// A classic theme that ships everything in style.css registers it
			// under a handle that need not resemble the theme slug.
			if ($src && $src === $sheet) {
				$keep[] = $handle;
			}
		}

		// A kept stylesheet is only complete with whatever it was registered
		// against; dropping a dependency would stop it printing at all.
		$resolve = static function ($handles) use ($styles) {
			$out  = array();
			$seen = array();
			$walk = static function ($list) use (&$walk, $styles, &$out, &$seen) {
				foreach ($list as $handle) {
					if (isset($seen[$handle])) {
						continue;
					}
					$seen[$handle] = true;
					$out[]         = $handle;
					if (isset($styles->registered[$handle])) {
						$walk($styles->registered[$handle]->deps);
					}
				}
			};
			$walk($handles);
			return $out;
		};

		$keep = $resolve(array_unique($keep));

		foreach ($styles->queue as $handle) {
			if (! in_array($handle, $keep, true)) {
				wp_dequeue_style($handle);
			}
		}

		// Scripts are restored wholesale. Nothing about typography needs them,
		// and the preview runs its own script whose front-end twin must not be
		// loaded alongside it.
		$scripts->queue = $own_scripts;
	}

	public static function ajax_settings($views_id, $posted_data)
	{
		$settings = array();

		if ('' !== (string) $posted_data) {
			parse_str((string) $posted_data, $settings);
		}

		if (! empty($settings['eventful_layouts']) || ! empty($settings['eventful_view_options'])) {
			return $settings;
		}

		$views_id = (int) $views_id;

		$draft = get_transient(self::draft_key($views_id, get_current_user_id()));
		if (is_array($draft) && isset($draft['layouts'], $draft['options'])) {
			return array(
				'eventful_layouts'      => (array) $draft['layouts'],
				'eventful_view_options' => (array) $draft['options'],
			);
		}

		$layouts = get_post_meta($views_id, 'eventful_layouts', true);
		$options = get_post_meta($views_id, 'eventful_view_options', true);

		return array(
			'eventful_layouts'      => is_array($layouts) ? $layouts : array(),
			'eventful_view_options' => is_array($options) ? $options : array(),
		);
	}

	/**
	 * The admin-post action the standalone preview is served on.
	 */
	const ACTION = 'eventful_preview';

	/**
	 * The id the preview uses for a layout that has not been saved yet. Its
	 * values exist only as the parked draft (LayoutsRest::preview_unsaved()).
	 */
	const UNSAVED_ID = 0;

	/**
	 * Where an editor's unsaved state is parked for the preview to pick up.
	 *
	 * Per layout and per user: two people editing the same layout must not see
	 * each other's half-finished changes.
	 *
	 * @param int $layout_id The layout being previewed.
	 * @param int $user_id   The editor.
	 * @return string
	 */
	public static function draft_key($layout_id, $user_id)
	{
		return 'eventful_preview_' . (int) $layout_id . '_' . (int) $user_id;
	}

	/**
	 * The URL of the standalone preview for a layout.
	 *
	 * @param int $layout_id The layout.
	 * @return string
	 */
	public static function preview_url($layout_id)
	{
		// Built with add_query_arg() rather than wp_nonce_url(), which returns
		// an esc_html()'d URL. That is right for printing into markup and wrong
		// for handing to JavaScript: React assigns href as a DOM property, so
		// the `&amp;` entities would survive verbatim and every parameter after
		// the first would arrive named "amp;layout" and "amp;_wpnonce".
		return esc_url_raw(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'layout'   => (int) $layout_id,
					'_wpnonce' => wp_create_nonce(self::ACTION . '_' . (int) $layout_id),
				),
				admin_url('admin-post.php')
			)
		);
	}


	/**
	 * Render the layout on a page of its own, then end the request.
	 *
	 * Shows the editor's unsaved state when there is some parked for this user,
	 * and the saved layout otherwise — so the tab agrees with what the editor
	 * is showing rather than with what was last written to the database.
	 *
	 * @since 2.4.0
	 * @return void
	 */
	public function render_standalone_preview()
	{
		$layout_id = isset($_GET['layout']) ? (int) $_GET['layout'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if (! current_user_can(EventfulFunctions::eventful_dashboard_capability())) {
			wp_die(esc_html__('You are not allowed to preview Eventful layouts.', 'eventful'), 403);
		}

		// The capability check above is the access control; the nonce is what
		// stops the screen being opened from somewhere else on the reader's
		// behalf. The editor re-mints it on every refresh, so the URL it holds
		// cannot go stale while the pane is open.
		$nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
		if (! wp_verify_nonce($nonce, self::ACTION . '_' . $layout_id)) {
			wp_die(esc_html__('This preview link has expired. Reopen it from the layout editor.', 'eventful'), 403);
		}

		$draft = get_transient(self::draft_key($layout_id, get_current_user_id()));

		if (self::UNSAVED_ID === $layout_id) {
			// A layout that has not been saved: there is no post, so everything
			// comes from the draft the editor parked. Without one the link is
			// simply stale (the draft lives for 15 minutes).
			if (! is_array($draft) || ! isset($draft['layouts'], $draft['options'])) {
				wp_die(esc_html__('This preview has expired. Reopen it from the layout editor.', 'eventful'), 410);
			}
			$title = isset($draft['title']) && '' !== (string) $draft['title'] ? (string) $draft['title'] : __('Untitled layout', 'eventful');
		} else {
			$post = get_post($layout_id);
			if (! $post || 'eventful' !== $post->post_type) {
				wp_die(esc_html__('That layout no longer exists.', 'eventful'), 404);
			}
			$title = $post->post_title;
		}

		if (is_array($draft) && isset($draft['layouts'], $draft['options'])) {
			$layouts = (array) $draft['layouts'];
			$options = (array) $draft['options'];
		} else {
			$layouts = get_post_meta($layout_id, 'eventful_layouts', true);
			$options = get_post_meta($layout_id, 'eventful_view_options', true);
			$layouts = is_array($layouts) ? $layouts : array();
			$options = is_array($options) ? $options : array();
		}

		// The same styles and scripts the front end renders this with, so the
		// tab shows the layout rather than an unstyled outline of it.
		wp_enqueue_style('eventful-icofont');
		wp_enqueue_style('eventful-swiper-bundle');
		wp_enqueue_style('eventful-grid');
		wp_enqueue_style('eventful-style');

		// The behaviour the rendered markup needs — carousel and accordion
		// setup, the filter bar, the popup. `eventful-preview` is
		// registered here with its real dependencies, rather than printed
		// inside the fragment: this is a whole document, and a
		// fragment-printed tag would sit above jQuery in the body and throw
		// before any of it ran.
		$suffix = ( defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ) || ( defined('WP_DEBUG') && WP_DEBUG ) ? '' : '.min';
		wp_register_script(
			'eventful-preview',
			EVENTFUL_PLUGINS_URL . '/src/Admin/assets/js/preview' . $suffix . '.js',
			array('jquery'),
			EVENTFUL_VERSION,
			true
		);

		wp_enqueue_script('jquery');
		wp_enqueue_script('eventful-swiper-bundle');
		wp_enqueue_script('eventful-lazy');
		wp_enqueue_script('jquery-masonry');
		wp_enqueue_script('eventful-preview');

		// preview.js reads the same object scripts.js does. It is localized on
		// this handle because the front-end script — which normally carries it —
		// is deliberately not loaded here.
		wp_localize_script(
			'eventful-preview',
			'ta_eventful',
			array(
				'ajaxurl' => admin_url('admin-ajax.php'),
				'nonce'   => wp_create_nonce('eventful_nonce'),
			)
		);

		$html = self::render_preview_html($options, $layouts, $layout_id, false);

		// The renderer enqueues the front-end script itself (EventfulLoopHtml),
		// so dropping it above is not enough — it has to come back out after the
		// render. Loading both binds two handlers to every filter button and
		// pagination link, and the front-end one posts `event_grid_ajax`, which
		// re-renders from *saved* meta and ignores the draft being previewed.
		// That is what made filtering and pagination misbehave here.
		wp_dequeue_script('eventful-script');


		while (ob_get_level()) {
			ob_end_clean();
		}

		nocache_headers();
		header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html(sprintf(
		/* translators: %s: the layout's title. */
		__('Preview: %s', 'eventful'),
		$title
	)); ?></title>
	<?php
	// Print exactly the way a page does. An earlier attempt named the handles
	// instead, to avoid firing `wp_print_styles` — which still carries core's
	// deprecated print_emoji_styles() and wrote a deprecation notice into the
	// preview. Naming them also skipped whatever else the enqueued assets rely
	// on being printed alongside, and the preview came back unstyled and inert.
	//
	// So: the standard calls, and the one offending callback removed. That
	// keeps the notice away without changing how anything is printed.
	remove_action('wp_print_styles', 'print_emoji_styles');

	// This runs through admin-post.php, so WordPress has enqueued the admin
	// bar's stylesheet — and that sheet reserves room for a bar this document
	// never renders: `html { margin-top: 32px !important }`, or 46px on a
	// narrow viewport. It was pushing the whole layout down inside the iframe
	// and reading as an unexplained gap. Dashicons goes with it; it is loaded
	// for the bar, and the preview draws its icons from icofont.
	wp_dequeue_style('admin-bar');
	wp_dequeue_style('dashicons');

	// The typography the layout is configured with, enqueued from the same
	// place the front end gets it. The markup was rendered further up, which is
	// what fills the font list, so by here there is something to enqueue; on the
	// front end `wp_footer` does this, and that hook never runs in a standalone
	// preview. Without it the preview drew every heading in the theme's font
	// while the site drew the configured one.
	// The theme's stylesheet first, so its font stack is the base the
	// layout's own typography sits on top of — the order the front end
	// prints them in.
	self::enqueue_theme_styles();

	\ThemeAtelier\Eventful\Frontend\Frontend::load_font_family();

	wp_print_styles();
	?>
	<style>
		body { margin: 0; padding: 24px; background: #fff; }
	</style>
</head>
<body class="eventful-standalone-preview">
	<?php
	// The plugin's own renderer output, produced above.
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	wp_print_scripts();
	?>
</body>
</html>
<?php
		exit;
	}

	/**
	 * Render an Eventful view to HTML from a set of layout/option values.
	 *
	 * Extracted from the admin-ajax handler above so the React editor's REST
	 * preview endpoint and the legacy AJAX action render through exactly the
	 * same code. Two renderers would drift, and a preview that disagrees with
	 * the front end is worse than no preview.
	 *
	 * Nothing is persisted: the values are rendered as given.
	 *
	 * @since 2.4.0
	 * @param array      $options       The `eventful_view_options` values.
	 * @param array      $layouts       The `eventful_layouts` values.
	 * @param int|string $event_id      The view (post) id being previewed.
	 * @param bool       $print_script  Whether to print `preview.js` into the
	 *   fragment. True for the admin-ajax path, whose response is injected with
	 *   jQuery's `.html()` and so has no other way to load it. False when the
	 *   caller is building a whole document and will print its scripts itself —
	 *   printing here would put `preview.js` above jQuery in the markup, and it
	 *   would throw before anything on the page had a chance to initialise.
	 * @return string The rendered HTML fragment.
	 */
	public static function render_preview_html($options, $layouts, $event_id, $print_script = true)
	{
		$suffix = ( defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ) || ( defined('WP_DEBUG') && WP_DEBUG ) ? '' : '.min';

		ob_start();
		$enqueue_fonts             = array();
		// Google fonts.
		$section_title_typography              = isset($options['section_title_typography']) ? $options['section_title_typography'] : '';
		$thumb_archive_typography                  = isset($options['thumb_archive_typography']) ? $options['thumb_archive_typography'] : '';
		$event_title_typography                   = isset($options['event_title_typography']) ? $options['event_title_typography'] : '';
		$event_fildes_typography         = isset($options['event_fildes_typography']) ? $options['event_fildes_typography'] : '';
		$event_content_typography   = isset($options['event_content_typography']) ? $options['event_content_typography'] : '';
		$all_fonts                        = array();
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

		if ($print_script) {
			// Printed rather than enqueued: this is an AJAX fragment, so there is
			// no wp_footer() for wp_enqueue_script() to hook into.
			//
			// Registered with NO dependencies on purpose. In an admin-ajax request
			// nothing is marked done yet, so declaring 'jquery' here would make
			// wp_print_scripts() emit jQuery into this fragment as well. The
			// response is injected with .html(), which runs those tags, so a second
			// jQuery would replace the page's instance and take every jQuery plugin
			// registered against it with it -- that is what stopped $.fn.bxSlider
			// (ticker mode) from existing by the time preview.js ran. jQuery is
			// already on the page.
			wp_register_script('eventful-preview', EVENTFUL_PLUGINS_URL . '/src/Admin/assets/js/preview' . $suffix . '.js', array(), EVENTFUL_VERSION, true);
			wp_print_scripts('eventful-preview');
		}

		return (string) ob_get_clean();
	}
}
