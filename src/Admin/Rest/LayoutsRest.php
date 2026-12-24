<?php

/**
 * Layouts (Eventful views) REST controller for the React admin SPA.
 *
 * Serves the `eventful` post type — the saved views the `[eventful]` shortcode
 * renders — as list, read, create, update, trash, restore and duplicate
 * operations, plus the schema the editor draws its fields from.
 *
 * Every value read and written here lives in the meta keys the framework
 * metaboxes used: `eventful_layouts`, `eventful_view_options` and
 * `eventful_display_shortcode`. The React editor is a new way to edit the same
 * blobs; a view saved before the rewrite opens with its settings intact, and a
 * view saved after it renders identically on the front end.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Rest
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Rest;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

class LayoutsRest extends AbstractRestController
{
    /**
     * How long an unsaved preview payload survives, in seconds.
     */
    const PREVIEW_TTL = 900;

    /**
     * Register the layout routes.
     *
     * @return void
     */
    public function register_routes(): void
    {
        $type = '(?P<type>[a-z_]+)';

        \register_rest_route(self::NS, "/schema/{$type}", [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_post_schema'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}", [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_posts'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/bulk", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'bulk_posts'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)", [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_post_item'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)/restore", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'restore_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)/duplicate", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'duplicate_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)/preview", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Preview for a layout that has not been saved yet (id 0 in the
        // preview screen). A route of its own: it takes no post, so the guards
        // in preview_post() stay as they are.
        \register_rest_route(self::NS, "/preview/{$type}", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_unsaved'],
            'permission_callback' => [$this, 'can_manage'],
        ]);
    }

    // ─── Reads ──────────────────────────────────────────────────────────────

    /**
     * GET /schema/{type} — the editor schema for a type that has no post yet.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_post_schema(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        return \rest_ensure_response($this->full_schema($cfg));
    }

    /**
     * GET /posts/{type} — a page of views, with search, status filter and sort.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function list_posts(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        $page     = \max(1, (int) $request->get_param('page'));
        $per_page = (int) $request->get_param('per_page');
        $per_page = $per_page > 0 ? \min($per_page, 100) : 20;
        $search   = \sanitize_text_field((string) $request->get_param('search'));
        $status   = \sanitize_key((string) $request->get_param('status'));
        $orderby  = \sanitize_key((string) $request->get_param('orderby'));
        $order    = \strtoupper((string) $request->get_param('order')) === 'ASC' ? 'ASC' : 'DESC';

        $statuses = ['publish', 'draft', 'pending', 'private', 'future'];
        if ('trash' === $status) {
            $statuses = ['trash'];
        } elseif ($status && 'all' !== $status && \in_array($status, $statuses, true)) {
            $statuses = [$status];
        }

        $allowed_orderby = ['date', 'title', 'modified', 'ID'];
        if (! \in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'date';
        }

        $query = new \WP_Query([
            'post_type'      => $cfg['post_type'],
            'post_status'    => $statuses,
            'posts_per_page' => $per_page,
            'paged'          => $page,
            's'              => $search,
            'orderby'        => $orderby,
            'order'          => $order,
        ]);

        $items = [];
        foreach ($query->posts as $post) {
            $items[] = $this->row($post, $cfg);
        }

        return \rest_ensure_response([
            'items'    => $items,
            'total'    => (int) $query->found_posts,
            'pages'    => (int) $query->max_num_pages,
            'page'     => $page,
            'per_page' => $per_page,
            'counts'   => $this->status_counts($cfg),
        ]);
    }

    /**
     * One row of the list screen.
     *
     * @param \WP_Post $post The post.
     * @param array    $cfg  Type config.
     * @return array
     */
    protected function row(\WP_Post $post, array $cfg): array
    {
        $layouts = \get_post_meta($post->ID, $cfg['layouts'], true);
        $layouts = \is_array($layouts) ? $layouts : [];
        $layouts = $this->normalize_legacy_layouts($layouts);

        $preset = isset($layouts['eventful_layout_preset'])
            ? (string) $layouts['eventful_layout_preset']
            : '';

        // The variant of the chosen layout, where it has one. Carousel and
        // Timeline each keep theirs in their own key, so which one applies
        // follows from the preset rather than from whichever happens to be set
        // — a layout switched away from leaves its old style behind.
        $style = '';
        if ('carousel_layout' === $preset && ! empty($layouts['carousel_style'])) {
            $style = (string) $layouts['carousel_style'];
        } elseif ('timeline' === $preset && ! empty($layouts['timeline_style'])) {
            $style = (string) $layouts['timeline_style'];
        }

        return [
            'id'        => (int) $post->ID,
            'title'     => $post->post_title,
            'status'    => $post->post_status,
            'date'      => \get_the_date('c', $post),
            'modified'  => \get_post_modified_time('c', true, $post),
            'author'    => \get_the_author_meta('display_name', (int) $post->post_author),
            // The chosen preset and its variant, so the list can say what each
            // layout is without opening it. Read from the same keys the front
            // end reads.
            'preset'    => $preset,
            'style'     => $style,
            'shortcode' => $this->shortcode_for((int) $post->ID),
            // Where the row's eye icon goes: the same preview screen the editor
            // frames and "open in a new tab" opens. Omitted for a trashed
            // layout — there is nothing to look at until it is restored, and an
            // eye that opened an error is worse than no eye.
            'preview_url' => 'trash' === $post->post_status
                ? ''
                : \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url((int) $post->ID),
        ];
    }

    /**
     * Post counts per status, for the list screen's filter tabs.
     *
     * @param array $cfg Type config.
     * @return array<string,int>
     */
    protected function status_counts(array $cfg): array
    {
        $counts = (array) \wp_count_posts($cfg['post_type']);
        $out    = [];
        foreach (['publish', 'draft', 'pending', 'private', 'future', 'trash'] as $status) {
            $out[$status] = isset($counts[$status]) ? (int) $counts[$status] : 0;
        }
        $out['all'] = $out['publish'] + $out['draft'] + $out['pending'] + $out['private'] + $out['future'];
        return $out;
    }

    /**
     * The shortcode that embeds a view.
     *
     * Unchanged from what the framework's side metabox displayed, because it is
     * what is already pasted into thousands of posts and pages.
     *
     * @param int $id Post id.
     * @return string
     */
    protected function shortcode_for(int $id): string
    {
        return \sprintf('[eventful id="%d"]', $id);
    }

    /**
     * GET /posts/{type}/{id} — post fields, meta values merged with defaults,
     * the schema and the shortcode.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_post_item(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $schema  = $this->full_schema($cfg);
        $layouts = \get_post_meta($id, $cfg['layouts'], true);
        $options = \get_post_meta($id, $cfg['options'], true);
        $layouts = \is_array($layouts) ? $layouts : [];
        $options = \is_array($options) ? $options : [];

        $layouts = $this->normalize_legacy_layouts($layouts);

        return \rest_ensure_response([
            'post'      => [
                'id'     => (int) $post->ID,
                'title'  => $post->post_title,
                'status' => $post->post_status,
                'slug'   => $post->post_name,
            ],
            'values'    => [
                'layouts' => \array_merge($schema['layouts']['defaults'], $layouts),
                'options' => \array_merge($schema['options']['defaults'], $options),
            ],
            'schema'      => $schema,
            'shortcode'   => $this->shortcode_for((int) $post->ID),
            'preview_url' => \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url((int) $post->ID),
        ]);
    }

    /**
     * Collapse the legacy single-value carousel presets into the
     * (carousel_layout, carousel_style) pair the current schema expects.
     *
     * The same normalization the admin already performed through a
     * `get_post_metadata` filter, applied here so the React editor sees the
     * shape its dependency rules are written against. Read-side only: the
     * stored meta is left exactly as it is until the view is next saved, and
     * `carousel_style` is only filled when the view does not already state one.
     *
     * @param array $layouts The stored layouts blob.
     * @return array
     */
    protected function normalize_legacy_layouts(array $layouts): array
    {
        $legacy_map = [
            'ticker'     => 'ticker',
            'center'     => 'center',
            'multi-rows' => 'multi_row',
        ];

        $preset = isset($layouts['eventful_layout_preset']) ? $layouts['eventful_layout_preset'] : '';

        if (! \is_string($preset) || ! isset($legacy_map[$preset])) {
            return $layouts;
        }

        $layouts['eventful_layout_preset'] = 'carousel_layout';
        if (empty($layouts['carousel_style'])) {
            $layouts['carousel_style'] = $legacy_map[$preset];
        }

        return $layouts;
    }

    // ─── Writes ─────────────────────────────────────────────────────────────

    /**
     * POST /posts/{type} — create a view and return its id.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function create_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        $title = \sanitize_text_field((string) $request->get_param('title'));
        if ('' === $title) {
            $title = \__('Untitled view', 'eventful');
        }

        $status = \sanitize_key((string) $request->get_param('status'));
        $status = \in_array($status, ['publish', 'draft'], true) ? $status : 'publish';

        $id = \wp_insert_post([
            'post_type'   => $cfg['post_type'],
            'post_title'  => $title,
            'post_status' => $status,
        ], true);

        if (\is_wp_error($id)) {
            return new WP_REST_Response(['message' => $id->get_error_message()], 500);
        }

        $this->write_meta((int) $id, $cfg, $request);

        return \rest_ensure_response(['id' => (int) $id]);
    }

    /**
     * PUT /posts/{type}/{id} — update title, status and both meta blobs.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function update_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $update = ['ID' => $id];

        $title = $request->get_param('title');
        if (null !== $title) {
            $update['post_title'] = \sanitize_text_field((string) $title);
        }

        $status = $request->get_param('status');
        if (null !== $status) {
            $status = \sanitize_key((string) $status);
            if (\in_array($status, ['publish', 'draft', 'pending', 'private'], true)) {
                $update['post_status'] = $status;
            }
        }

        if (\count($update) > 1) {
            \wp_update_post($update);
        }

        $this->write_meta($id, $cfg, $request);

        return \rest_ensure_response(['saved' => true, 'id' => $id]);
    }

    /**
     * Sanitize and store whichever meta blobs the request carried.
     *
     * A blob the request did not send is left completely alone, so a partial
     * save (the editor sending only the tab it changed) cannot wipe the other
     * half of a view's configuration.
     *
     * @param int             $id      Post id.
     * @param array           $cfg     Type config.
     * @param WP_REST_Request $request The request.
     * @return void
     */
    protected function write_meta(int $id, array $cfg, WP_REST_Request $request): void
    {
        foreach (['layouts', 'options'] as $slot) {
            $incoming = $request->get_param($slot);
            if (! \is_array($incoming)) {
                continue;
            }

            $meta_key = $cfg[$slot];
            $types    = $this->collect_field_types($this->get_registered_sections($meta_key));
            $clean    = $this->sanitize_values($incoming, $types);
            $clean    = $this->preserve_retired_keys($id, $meta_key, $clean, $types);

            \update_post_meta($id, $meta_key, $clean);
        }
    }

    /**
     * Re-attach stored keys the current schema no longer declares.
     *
     * Retiring a field from a schema should stop it being *edited*, not delete
     * what it already holds. Without this, the first save of a view created
     * under an older release would quietly drop every setting whose field has
     * since been removed or renamed — the exact data an install upgrading into
     * the React admin is relying on us to keep.
     *
     * Only keys absent from both the schema and the incoming payload are
     * carried over, so a field the editor did send — including one deliberately
     * cleared — still wins.
     *
     * @param int    $id       Post id.
     * @param string $meta_key The meta key being written.
     * @param array  $clean    The sanitized incoming blob.
     * @param array  $types    id => field type for every field in the schema.
     * @return array
     */
    protected function preserve_retired_keys(int $id, string $meta_key, array $clean, array $types): array
    {
        $stored = \get_post_meta($id, $meta_key, true);
        if (! \is_array($stored)) {
            return $clean;
        }

        foreach ($stored as $key => $value) {
            if (! \array_key_exists($key, $types) && ! \array_key_exists($key, $clean)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * DELETE /posts/{type}/{id} — trash, or delete permanently with ?force=1.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function delete_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $force = \filter_var($request->get_param('force'), FILTER_VALIDATE_BOOLEAN);

        if ($force || 'trash' === $post->post_status) {
            \wp_delete_post($id, true);
            return \rest_ensure_response(['deleted' => true, 'id' => $id]);
        }

        \wp_trash_post($id);
        return \rest_ensure_response(['trashed' => true, 'id' => $id]);
    }

    /**
     * POST /posts/{type}/{id}/restore — bring a trashed view back.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function restore_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        \wp_untrash_post($id);

        // WordPress restores to 'draft' on modern versions; publish it back
        // only when that is where it came from.
        $previous = \get_post_meta($id, '_wp_trash_meta_status', true);
        if ($previous) {
            \wp_update_post(['ID' => $id, 'post_status' => \sanitize_key($previous)]);
        }

        return \rest_ensure_response(['restored' => true, 'id' => $id]);
    }

    /**
     * POST /posts/{type}/{id}/duplicate — copy a view, meta and all.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function duplicate_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $new_id = $this->copy_post($post, $cfg);

        if (\is_wp_error($new_id)) {
            return new WP_REST_Response(['message' => $new_id->get_error_message()], 500);
        }

        return \rest_ensure_response(['id' => $new_id]);
    }

    /**
     * Copy one view, meta and all, and return the new id.
     *
     * Shared by the duplicate route and the bulk action so the two cannot
     * produce different copies of the same layout.
     *
     * @param \WP_Post $post The view to copy.
     * @param array    $cfg  Type config.
     * @return int|\WP_Error The new id, or the insert's error.
     */
    protected function copy_post(\WP_Post $post, array $cfg)
    {
        $new_id = \wp_insert_post([
            'post_type'   => $post->post_type,
            /* translators: %s: the title of the view being copied. */
            'post_title'  => \sprintf(\__('%s (copy)', 'eventful'), $post->post_title),
            'post_status' => 'draft',
            'post_author' => \get_current_user_id(),
        ], true);

        if (\is_wp_error($new_id)) {
            return $new_id;
        }

        // Every meta key, not just the two the editor knows about: a view may
        // carry keys written by an add-on, and a copy that silently lost them
        // would not be a copy.
        foreach (\get_post_meta((int) $post->ID) as $key => $values) {
            if ('_' === \substr($key, 0, 1)) {
                continue;
            }
            foreach ($values as $value) {
                \update_post_meta((int) $new_id, $key, \maybe_unserialize($value));
            }
        }

        return (int) $new_id;
    }

    /**
     * POST /posts/{type}/bulk — apply one action to several views at once.
     *
     * Every action here is one a single row can already be given from its own
     * menu; this is the same work done to a selection. Each id is checked
     * against the post type before anything happens to it, so an id from
     * somewhere else on the site cannot be trashed through this route.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function bulk_posts(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        $action = \sanitize_key((string) $request->get_param('action'));
        $ids    = \array_map('intval', (array) $request->get_param('ids'));

        $allowed = ['trash', 'restore', 'delete', 'publish', 'draft', 'duplicate'];

        if (! \in_array($action, $allowed, true)) {
            return new WP_REST_Response(['message' => \__('Unknown action.', 'eventful')], 400);
        }

        $done = 0;
        foreach ($ids as $id) {
            $post = \get_post($id);
            if (! $post || $post->post_type !== $cfg['post_type']) {
                continue;
            }

            switch ($action) {
                case 'trash':
                    \wp_trash_post($id);
                    break;
                case 'restore':
                    \wp_untrash_post($id);
                    break;
                case 'delete':
                    \wp_delete_post($id, true);
                    break;
                case 'publish':
                case 'draft':
                    // Nothing to do if it is already there — and skipping the
                    // write keeps the modified date, which the list sorts on,
                    // from moving for a change that did not happen.
                    if ($post->post_status === $action) {
                        continue 2;
                    }
                    \wp_update_post(['ID' => $id, 'post_status' => $action]);
                    break;
                case 'duplicate':
                    if (\is_wp_error($this->copy_post($post, $cfg))) {
                        continue 2;
                    }
                    break;
            }

            $done++;
        }

        return \rest_ensure_response(['action' => $action, 'affected' => $done]);
    }

    // ─── Preview ────────────────────────────────────────────────────────────

    /**
     * POST /preview/{type} — preview a layout that has not been saved yet.
     *
     * The values are parked under the same per-user transient the saved path
     * uses, with id 0 (Preview::UNSAVED_ID) standing for "the layout being
     * composed", and the preview screen renders from them. Nothing is created:
     * an auto-draft would leave a layout behind every time someone opened Add
     * New Layout, looked at the preview and closed the tab.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function preview_unsaved(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $layouts = $request->get_param('layouts');
        $options = $request->get_param('options');

        $layout_types = $this->collect_field_types($this->get_registered_sections($cfg['layouts']));
        $option_types = $this->collect_field_types($this->get_registered_sections($cfg['options']));

        $layouts = \is_array($layouts) ? $this->sanitize_values($layouts, $layout_types) : [];
        $options = \is_array($options) ? $this->sanitize_values($options, $option_types) : [];
        $layouts = $this->normalize_legacy_layouts($layouts);

        $title = \sanitize_text_field((string) $request->get_param('title'));

        \set_transient(
            \ThemeAtelier\Eventful\Admin\Preview\Preview::draft_key(\ThemeAtelier\Eventful\Admin\Preview\Preview::UNSAVED_ID, \get_current_user_id()),
            ['layouts' => $layouts, 'options' => $options, 'title' => $title],
            self::PREVIEW_TTL
        );

        return \rest_ensure_response([
            'parked'      => true,
            'preview_url' => \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url(\ThemeAtelier\Eventful\Admin\Preview\Preview::UNSAVED_ID),
        ]);
    }

    /**
     * POST /posts/{type}/{id}/preview — park the editor's current, unsaved
     * state where the preview screen can pick it up, and say where that is.
     *
     * The preview itself is a document of its own, loaded in an iframe (and
     * openable in a tab), not an HTML fragment injected into the admin page.
     * That is what makes it a preview rather than an outline: the layout's own
     * scripts run, its stylesheet is not competing with the admin's, and the
     * markup is laid out at a real viewport width instead of whatever is left
     * beside the sidebar. A fragment could never do the first of those — markup
     * assigned through innerHTML does not execute the script tags in it, so the
     * carousel, accordion, popup and filter bar all stayed inert.
     *
     * Nothing is persisted to the layout: the values go into a short-lived,
     * per-user transient and the preview screen reads them from there.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function preview_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $layouts = $request->get_param('layouts');
        $options = $request->get_param('options');

        $layout_types = $this->collect_field_types($this->get_registered_sections($cfg['layouts']));
        $option_types = $this->collect_field_types($this->get_registered_sections($cfg['options']));

        $layouts = \is_array($layouts) ? $this->sanitize_values($layouts, $layout_types) : [];
        $options = \is_array($options) ? $this->sanitize_values($options, $option_types) : [];

        $layouts = $this->normalize_legacy_layouts($layouts);

        // Parked for the preview screen, so both the pane and "open in a new
        // tab" show what the editor is showing rather than what was last saved.
        // Short-lived on purpose: it is a scratch copy of one editing session,
        // not a second place a layout is stored.
        \set_transient(
            \ThemeAtelier\Eventful\Admin\Preview\Preview::draft_key($id, \get_current_user_id()),
            ['layouts' => $layouts, 'options' => $options],
            self::PREVIEW_TTL
        );

        return \rest_ensure_response([
            'parked'      => true,
            // Returned so the caller need not have loaded the layout to know
            // where its preview is. Stable for a given layout.
            'preview_url' => \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url($id),
        ]);
    }
}
