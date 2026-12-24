<?php

/**
 * Tools REST controller for the React admin SPA.
 *
 * Backs the Tools screen: exporting and importing Eventful views (the
 * `eventful` post type and its meta) and backing up / restoring the settings
 * option.
 *
 * Every operation delegates to {@see \ThemeAtelier\Eventful\Includes\Import_Export},
 * the same class the legacy admin-ajax endpoints call. Those endpoints are left
 * registered and untouched, so an export file produced by an older release
 * imports here unchanged and any integration posting to `wp_ajax_eventful_*`
 * keeps working.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Rest
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Rest;

use ThemeAtelier\Eventful\Includes\Import_Export;
use ThemeAtelier\EventfulCore\Standalone\Transfer;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    die;
}

class ToolsRest extends AbstractRestController
{
    /**
     * Register the tools routes.
     *
     * @return void
     */
    public function register_routes(): void
    {
        \register_rest_route(self::NS, '/tools/views', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'list_views'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/tools/export-views', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_views'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/tools/import-views', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_views'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // "Add Dummy Layouts" on All Layouts: imports the sample file bundled
        // with the plugin, so a new install has something to look at.
        \register_rest_route(self::NS, '/tools/import-sample', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_sample'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/tools/export-settings', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'export_settings'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/tools/import-settings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_settings'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // One file for everything (D-62): layouts, settings, and Eventful's own
        // events, venues, organizers, categories and tags.
        \register_rest_route(self::NS, '/tools/transfer', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'transfer_summary'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/tools/export', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'export_all'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, '/tools/import', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import_all'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Read-only compatibility scan (Eventful Core). GET only; writes nothing.
        \register_rest_route(self::NS, '/tools/compat-scan', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'compat_scan'],
            'permission_callback' => [$this, 'can_manage'],
        ]);
    }

    /**
     * GET /tools/compat-scan: the read-only compatibility report.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function compat_scan(WP_REST_Request $request): WP_REST_Response
    {
        if (! \class_exists('ThemeAtelier\\EventfulCore\\Compat\\Scanner')) {
            return new WP_REST_Response(['message' => \__('The compatibility scanner is not available.', 'eventful')], 501);
        }

        return \rest_ensure_response(\ThemeAtelier\EventfulCore\Compat\Scanner::run());
    }

    /**
     * GET /tools/views — the views available to export, as id + title.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function list_views(WP_REST_Request $request): WP_REST_Response
    {
        $posts = \get_posts([
            'post_type'      => 'eventful',
            'post_status'    => ['publish', 'draft', 'pending', 'private', 'inherit'],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        $items = [];
        foreach ($posts as $post) {
            $items[] = [
                'id'    => (int) $post->ID,
                'title' => ('' !== $post->post_title)
                    ? $post->post_title
                    /* translators: %d: post ID of an untitled view. */
                    : \sprintf(\__('(no title) #%d', 'eventful'), $post->ID),
            ];
        }

        return \rest_ensure_response(['items' => $items]);
    }

    /**
     * The layouts a selection refers to, or null for "everything".
     *
     * Mirrors how the export UI states its selection: an empty list, or one
     * containing "all", means the whole catalogue.
     *
     * @param WP_REST_Request $request The request.
     * @param string          $param   The parameter holding the selection.
     * @return int[]|null
     */
    private function selected_ids(WP_REST_Request $request, string $param): ?array
    {
        $raw = $request->get_param($param);

        if (\is_string($raw)) {
            $decoded = \json_decode($raw, true);
            $raw = \is_array($decoded) ? $decoded : [];
        }

        if (! \is_array($raw) || \in_array('all', $raw, true)) {
            return null;
        }

        $ids = \array_values(\array_filter(\array_map('intval', $raw)));

        return $ids ?: null;
    }

    /**
     * Build the export payload for a selection of layouts.
     *
     * Split out from the route so the format can be exercised without the
     * streaming response, which ends the request.
     *
     * @param int[]|null $ids Layout ids, or null for every layout.
     * @return array
     */
    public function export_payload(?array $ids): array
    {
        // 'all_shortcodes' is the sentinel Import_Export::export() understands
        // for "everything". It is what the previous screen sent and what export
        // files are compared against, so it is kept verbatim.
        $selection = $ids === null ? 'all_shortcodes' : $ids;

        $export = (new Import_Export())->export($selection);

        return \is_array($export) ? $export : [];
    }

    /**
     * POST /tools/export-views — stream the export file as a download.
     *
     * The file is streamed with its own Content-Disposition rather than
     * returned as JSON for the browser to reassemble: that way the download is
     * a real file with a real name, the whole catalogue never has to sit in a
     * JavaScript string on its way to disk, and the same URL works if it is
     * ever called by something that is not this admin.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|void Only returns on failure; otherwise exits.
     */
    public function export_views(WP_REST_Request $request)
    {
        $export = $this->export_payload($this->selected_ids($request, 'views'));

        if (empty($export)) {
            return new WP_REST_Response([
                'message' => \__('There are no Eventful layouts to export.', 'eventful'),
            ], 404);
        }

        $this->stream_json($export, 'eventful-layouts-' . \gmdate('d-m-Y'));
    }

    /**
     * Send an array as a downloadable JSON file and end the request.
     *
     * JSON is the only format offered because it is the only one the importer
     * has ever read: a layout's settings are deeply nested arrays, which no
     * flat CSV column can carry back without losing them. Offering a format the
     * importer cannot read would be a worse trade than offering one.
     *
     * @param array  $data     The payload.
     * @param string $filename File name, without extension.
     * @return void
     */
    private function stream_json(array $data, string $filename): void
    {
        // Anything another plugin has already buffered would land inside the
        // file and make it invalid JSON.
        while (\ob_get_level()) {
            \ob_end_clean();
        }

        \header('Content-Type: application/json; charset=utf-8');
        \header('Content-Disposition: attachment; filename="' . $filename . '.json"');

        echo \wp_json_encode($data);
        exit;
    }

    /**
     * Read the payload of an import request.
     *
     * Accepts an uploaded file (what the admin sends, so the browser streams
     * the file straight up rather than the page reading it into a string first)
     * and, as a fallback, a JSON body — which is how this endpoint was first
     * written and may still be how something else calls it.
     *
     * @param WP_REST_Request $request The request.
     * @return array|WP_REST_Response The decoded payload, or an error response.
     */
    private function import_payload(WP_REST_Request $request)
    {
        $files = $request->get_file_params();

        if (! empty($files['file']['tmp_name'])) {
            // Only ever read a path PHP itself wrote as part of this upload.
            // Without this, a caller able to influence the file array could
            // point the reader at an arbitrary path on disk.
            if (! \is_uploaded_file($files['file']['tmp_name'])) {
                return new WP_REST_Response([
                    'message' => \__('The uploaded file could not be read.', 'eventful'),
                ], 400);
            }

            $extension = \strtolower(\pathinfo((string) $files['file']['name'], PATHINFO_EXTENSION));

            if ('json' !== $extension) {
                return new WP_REST_Response([
                    'message' => \__('Unsupported file type. Please upload a JSON file exported from Eventful.', 'eventful'),
                ], 400);
            }

            $raw = \file_get_contents($files['file']['tmp_name']);
        } else {
            $raw = $request->get_param('payload');
        }

        if (\is_string($raw)) {
            $raw = \json_decode($raw, true);
        }

        if (! \is_array($raw) || empty($raw)) {
            return new WP_REST_Response([
                'message' => \__('That file is not a valid Eventful export.', 'eventful'),
            ], 400);
        }

        return $raw;
    }

    /**
     * POST /tools/import-views — create layouts from an export file.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function import_views(WP_REST_Request $request): WP_REST_Response
    {
        $payload = $this->import_payload($request);

        if ($payload instanceof WP_REST_Response) {
            return $payload;
        }

        return $this->import_layout_list($payload);
    }

    /**
     * POST /tools/import-sample — import the demo layouts shipped with the plugin.
     *
     * Read from disk and run through the same core as a user's own import, so
     * the demo gets identical handling: the same meta rewriting, the same
     * failure cleanup, the same counts in the response. The file never makes a
     * round trip through the browser — Domain For Sale fetches its sample and
     * uploads it back because its importer takes one file at a time; this one
     * already takes a list.
     *
     * @return WP_REST_Response
     */
    public function import_sample(): WP_REST_Response
    {
        $path = EVENTFUL_DIR_PATH . 'src/Admin/assets/eventful-demo.json';

        if (! \is_readable($path)) {
            return new WP_REST_Response([
                'message' => \__('The sample layouts file is missing from this installation.', 'eventful'),
            ], 404);
        }

        $payload = \json_decode((string) \file_get_contents($path), true);

        if (! \is_array($payload)) {
            return new WP_REST_Response([
                'message' => \__('The sample layouts file could not be read.', 'eventful'),
            ], 500);
        }

        return $this->import_layout_list($payload);
    }

    /**
     * Import a parsed export payload and report what the site actually gained.
     *
     * Shared by import_views() and import_sample().
     *
     * @param array $payload A decoded export file.
     * @return WP_REST_Response
     */
    private function import_layout_list(array $payload): WP_REST_Response
    {
        // Both the wrapped ({shortcode: […]}) and bare-array shapes are
        // accepted, because both have been produced by shipped versions.
        $layouts = null;
        if (isset($payload['shortcode']) && \is_array($payload['shortcode'])) {
            $layouts = $payload['shortcode'];
        } elseif (isset($payload[0]) && \is_array($payload[0])) {
            $layouts = $payload;
        }

        if (empty($layouts)) {
            return new WP_REST_Response([
                'message' => \__('No Eventful layouts were found in that file.', 'eventful'),
            ], 400);
        }

        // An export carries the editing state of the site it came from along
        // with the layout itself. `_edit_lock` is "user N has this open", which
        // can mark a freshly imported layout as being edited by someone else;
        // `_edit_last` credits it to whoever that user ID happens to be here;
        // `_wp_old_slug` makes WordPress redirect from slugs this site never
        // used. None of it describes the layout, so none of it is imported.
        foreach ($layouts as $i => $layout) {
            if (isset($layout['meta']) && \is_array($layout['meta'])) {
                unset(
                    $layouts[$i]['meta']['_edit_lock'],
                    $layouts[$i]['meta']['_edit_last'],
                    $layouts[$i]['meta']['_wp_old_slug']
                );
            }
        }

        $before = $this->layout_count();

        $result = (new Import_Export())->import($layouts);

        if (\is_wp_error($result)) {
            return new WP_REST_Response(['message' => $result->get_error_message()], 400);
        }

        // Counted rather than assumed: the importer trashes a layout it could
        // not finish, so "how many rows were in the file" is not the same as
        // "how many layouts the site gained".
        $imported = \max(0, $this->layout_count() - $before);
        $failed   = \max(0, \count($layouts) - $imported);

        return \rest_ensure_response([
            'ok'       => true,
            'imported' => $imported,
            'failed'   => $failed,
            'total'    => \count($layouts),
            'message'  => $failed
                ? \sprintf(
                    /* translators: 1: number imported, 2: number that failed. */
                    \__('%1$d layout(s) imported, %2$d could not be read.', 'eventful'),
                    $imported,
                    $failed
                )
                : \sprintf(
                    /* translators: %d: number of layouts imported. */
                    \__('%d layout(s) imported successfully.', 'eventful'),
                    $imported
                ),
        ]);
    }

    /**
     * How many layouts exist right now, across every status.
     *
     * @return int
     */
    private function layout_count(): int
    {
        $counts = (array) \wp_count_posts('eventful');
        $total  = 0;

        foreach (['publish', 'draft', 'pending', 'private', 'future', 'inherit'] as $status) {
            $total += isset($counts[$status]) ? (int) $counts[$status] : 0;
        }

        return $total;
    }

    /**
     * The option keys a settings backup covers.
     *
     * Runs through the same filter the legacy tools screen used, so any add-on
     * that extended the backup keeps extending it.
     *
     * @return string[]
     */
    private function settings_option_keys(): array
    {
        // Replace Layout is a section of the Settings screen, so it is part of
        // a settings backup too.
        return (array) \apply_filters(
            'eventful_pro_settings_backup_options',
            [self::SETTINGS_KEY, self::REPLACE_LAYOUT_KEY]
        );
    }

    /**
     * GET /tools/export-settings — stream the settings backup as a download.
     *
     * @param WP_REST_Request $request The request.
     * @return void Ends the request.
     */
    public function export_settings(WP_REST_Request $request)
    {
        $export = [
            'options'  => [],
            'metadata' => [
                'type'    => 'eventful_settings',
                'version' => EVENTFUL_VERSION,
                'date'    => \gmdate('Y/m/d'),
            ],
        ];

        $export['options'] = $this->settings_export_options();

        $this->stream_json($export, 'eventful-settings-' . \gmdate('d-m-Y'));
    }

    /**
     * POST /tools/import-settings — restore a settings backup.
     *
     * Only keys the backup filter allows are written, so a hand-edited file
     * cannot reach arbitrary options.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function import_settings(WP_REST_Request $request): WP_REST_Response
    {
        $payload = $this->import_payload($request);

        if ($payload instanceof WP_REST_Response) {
            return $payload;
        }

        // A file exported before the wrapper existed is the settings array
        // itself, so it is treated as the settings option's value.
        $options = (isset($payload['options']) && \is_array($payload['options']))
            ? $payload['options']
            : [self::SETTINGS_KEY => $payload];

        $updated = $this->restore_settings($options);

        if (! $updated) {
            return new WP_REST_Response([
                'message' => \__('No Eventful settings were found in the file.', 'eventful'),
            ], 400);
        }

        return \rest_ensure_response([
            'ok'      => true,
            'message' => \__('Settings imported successfully.', 'eventful'),
        ]);
    }

    /**
     * The settings a backup holds: every option of the backup, as stored,
     * except the licence key (it belongs to this site's licence, and a file
     * is easily passed around).
     *
     * @return array option => value.
     */
    private function settings_export_options(): array
    {
        $out = [];
        foreach ($this->settings_option_keys() as $option) {
            $value = \get_option($option);
            $value = \is_array($value) ? $value : [];
            if (self::SETTINGS_KEY === $option) {
                unset($value['license_key']);
            }
            $out[$option] = $value;
        }
        return $out;
    }

    /**
     * Restore settings from a backup, the way the Settings screen saves them.
     *
     * Each value is cleaned by its field's type (the Settings screen's own
     * sanitizer), so Custom CSS and JS, HTML fields and multi-line text arrive
     * as they left; a key no field declares is cleaned as text. The backup
     * replaces the option: a setting the backup does not hold goes back to its
     * default, as on the site it came from. This site's licence key is kept.
     * Layout ids in Replace Layout are rewritten when the same import created
     * the layouts.
     *
     * @param array $options    option => value.
     * @param array $layout_map Old layout id => new, from the same import.
     * @return int Options written.
     */
    private function restore_settings(array $options, array $layout_map = []): int
    {
        $allowed = $this->settings_option_keys();
        $updated = 0;

        foreach ($options as $option => $value) {
            if (! \in_array($option, $allowed, true) || ! \is_array($value)) {
                continue;
            }

            $types = $this->collect_field_types($this->get_registered_sections((string) $option));
            $clean = $types ? $this->sanitize_values($value, $types) : $this->sanitize_deep($value);

            if ($layout_map) {
                $clean = Transfer::remap_ids($clean, ['layouts' => $layout_map]);
            }

            if (self::SETTINGS_KEY === $option) {
                unset($clean['license_key']);
                $current = \get_option($option, []);
                if (\is_array($current) && isset($current['license_key'])) {
                    $clean['license_key'] = $current['license_key'];
                }
            }

            \update_option($option, $clean);

            /** This action is documented in src/Admin/Rest/SettingsRest.php */
            \do_action('eventful_settings_saved', $clean, $option);
            $updated++;
        }

        if ($updated) {
            /**
             * Fires after a settings backup is restored.
             *
             * Kept firing with the same name and payload the admin-ajax importer
             * used, so anything listening keeps working.
             *
             * @param array $options The imported option map.
             */
            \do_action('eventful_pro_settings_imported', $options);
        }

        return $updated;
    }

    /** What the Tools export can hold, in the order the screen lists it. */
    const PARTS = ['layouts', 'settings', 'events', 'venues', 'organizers', 'categories', 'tags'];

    /**
     * GET /tools/transfer: what this site has to export.
     *
     * @return WP_REST_Response
     */
    public function transfer_summary(): WP_REST_Response
    {
        return \rest_ensure_response([
            'counts'  => ['layouts' => $this->layout_count()] + Transfer::counts(),
            // Events and the rest are Eventful's only in Standalone mode.
            'records' => Transfer::available(),
        ]);
    }

    /**
     * The parts a request chose (`types`: a list, JSON or comma-separated).
     *
     * @param WP_REST_Request $request The request.
     * @return string[]
     */
    private function selected_parts(WP_REST_Request $request): array
    {
        $raw = $request->get_param('types');
        if (\is_string($raw)) {
            $decoded = \json_decode($raw, true);
            $raw     = \is_array($decoded) ? $decoded : \explode(',', $raw);
        }
        $raw = \array_map('strval', (array) $raw);
        return \array_values(\array_intersect(self::PARTS, \array_map('trim', $raw)));
    }

    /**
     * Every layout, in the layouts export's format (which older releases
     * import), with its status as well.
     *
     * @return array
     */
    private function export_layouts(): array
    {
        $ids = \get_posts([
            'post_type'        => 'eventful',
            'post_status'      => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page'   => -1,
            'orderby'          => 'ID',
            'order'            => 'ASC',
            'fields'           => 'ids',
            'no_found_rows'    => true,
        ]);
        $out = [];
        foreach ($ids as $id) {
            $item = [
                'title'       => \get_post_field('post_title', $id),
                'original_id' => (int) $id,
                'status'      => \get_post_status($id),
                'meta'        => [],
            ];
            foreach ((array) \get_post_meta($id) as $key => $values) {
                if (\in_array($key, ['_edit_lock', '_edit_last', '_wp_old_slug'], true)) {
                    continue;
                }
                $item['meta'][$key] = $values[0];
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * The export file for the chosen parts.
     *
     * The layouts go under `shortcode` and the settings under `options`, the
     * keys of the layouts and settings exports, so a site on an older release
     * can still import them from this file.
     *
     * @param string[] $parts Parts.
     * @return array
     */
    public function export_everything(array $parts): array
    {
        $out = [
            'metadata' => [
                'type'     => 'eventful_export',
                'format'   => Transfer::FORMAT,
                'version'  => EVENTFUL_VERSION,
                'date'     => \gmdate('Y/m/d'),
                'site'     => \home_url('/'),
                'contains' => [],
            ],
        ];
        if (\in_array('layouts', $parts, true)) {
            $layouts = $this->export_layouts();
            if ($layouts) {
                $out['shortcode']              = $layouts;
                $out['metadata']['contains'][] = 'layouts';
            }
        }
        if (\in_array('settings', $parts, true)) {
            $out['options']                = $this->settings_export_options();
            $out['metadata']['contains'][] = 'settings';
        }
        $kinds = \array_values(\array_intersect(Transfer::KINDS, $parts));
        if ($kinds && Transfer::available()) {
            $records  = Transfer::export($kinds);
            $contents = Transfer::contents($records);
            if ($contents) {
                $out['records']              = $records;
                $out['metadata']['contains'] = \array_merge($out['metadata']['contains'], \array_keys($contents));
            }
        }
        return $out;
    }

    /**
     * POST /tools/export: download one file with the chosen parts.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response|void Only returns on failure; otherwise exits.
     */
    public function export_all(WP_REST_Request $request)
    {
        $parts = $this->selected_parts($request);
        if (! $parts) {
            return new WP_REST_Response(['message' => \__('Choose what to export.', 'eventful')], 400);
        }
        $data = $this->export_everything($parts);
        if (! $data['metadata']['contains']) {
            return new WP_REST_Response(['message' => \__('There is nothing to export.', 'eventful')], 404);
        }
        $this->stream_json($data, 'eventful-export-' . \gmdate('d-m-Y'));
    }

    /**
     * The sections of an export file: layouts, settings and records, from
     * this export or from the older layouts and settings exports.
     *
     * @param array $payload Decoded file.
     * @return array{layouts:array,options:array,records:array}
     */
    public static function file_sections(array $payload): array
    {
        $layouts = [];
        if (isset($payload['shortcode']) && \is_array($payload['shortcode'])) {
            $layouts = $payload['shortcode'];
        } elseif (isset($payload[0]) && \is_array($payload[0])) {
            $layouts = $payload;
        }
        $options = [];
        if (isset($payload['options']) && \is_array($payload['options'])) {
            $options = $payload['options'];
        } elseif (! $layouts && ! isset($payload['records']) && ! isset($payload[0]) && ! isset($payload['metadata'])) {
            // A settings backup from before the wrapper: the option itself.
            $options = [self::SETTINGS_KEY => $payload];
        }
        $records = isset($payload['records']) && \is_array($payload['records']) ? $payload['records'] : [];
        return ['layouts' => $layouts, 'options' => $options, 'records' => $records];
    }

    /**
     * POST /tools/import: import the chosen parts of a file.
     *
     * Params: `file` (upload), `types` (parts; all in the file when empty),
     * `existing` (skip|update: an event, venue, organizer, category or tag
     * whose address is already used here), `images` (download featured
     * images that are not in this site's Media Library).
     *
     * Order: categories and tags, venues, organizers, events, then layouts
     * (their event, category, tag, venue and organizer ids rewritten to this
     * site's), then settings (Replace Layout's layout ids rewritten).
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function import_all(WP_REST_Request $request): WP_REST_Response
    {
        $payload = $this->import_payload($request);
        if ($payload instanceof WP_REST_Response) {
            return $payload;
        }
        $file  = self::file_sections($payload);
        $parts = $this->selected_parts($request);
        if (! $parts) {
            $parts = self::PARTS;
        }
        $opts = [
            'existing' => 'update' === $request->get_param('existing') ? 'update' : 'skip',
            'images'   => \rest_sanitize_boolean($request->get_param('images')),
        ];

        $report   = [];
        $problems = [];
        $maps     = \array_fill_keys(Transfer::KINDS, []);
        $kinds    = \array_values(\array_intersect(Transfer::KINDS, $parts));

        if ($kinds && Transfer::contents($file['records'])) {
            $r        = Transfer::import($file['records'], $kinds, $opts);
            $report   = $r['report'];
            $problems = $r['problems'];
            $maps     = $r['maps'];
        }

        $layout_map = [];
        if (\in_array('layouts', $parts, true) && $file['layouts']) {
            $layout_map = $this->import_layouts($file['layouts'], $maps, $report, $problems);
        }

        if (\in_array('settings', $parts, true) && $file['options']) {
            $n                  = $this->restore_settings($file['options'], $layout_map);
            $report['settings'] = ['created' => 0, 'updated' => $n ? 1 : 0, 'skipped' => 0, 'failed' => $n ? 0 : 1];
            if (! $n) {
                $problems[] = \__('No Eventful settings were found in the file.', 'eventful');
            }
        }

        if (! $report) {
            return new WP_REST_Response([
                'message' => \__('Nothing in that file matched what you chose to import.', 'eventful'),
            ], 400);
        }

        $failed = 0;
        foreach ($report as $row) {
            $failed += (int) $row['failed'];
        }

        return \rest_ensure_response([
            'ok'       => true,
            'report'   => $report,
            'problems' => $problems,
            'message'  => $failed
                ? \__('Import finished, but some items could not be imported. See the details below.', 'eventful')
                : \__('Import complete.', 'eventful'),
        ]);
    }

    /**
     * Create layouts from a file. Each layout is added (layouts have no
     * address to match). Ids inside their settings are rewritten through the
     * maps of the same import.
     *
     * Values are unserialized without objects, before `{#ID#}` (the new
     * layout's id) is filled in, so a serialized value keeps its lengths.
     *
     * @param array $layouts  Layouts, as exported.
     * @param array $maps     Import maps (kind => old => new).
     * @param array $report   Report, added to.
     * @param array $problems Problems, added to.
     * @return array Old layout id => new.
     */
    private function import_layouts(array $layouts, array $maps, array &$report, array &$problems): array
    {
        $map               = [];
        $report['layouts'] = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($layouts as $layout) {
            if (! \is_array($layout)) {
                $report['layouts']['failed']++;
                continue;
            }
            $status = isset($layout['status']) && \in_array($layout['status'], ['publish', 'draft', 'pending', 'private'], true)
                ? $layout['status']
                : 'publish';
            $title  = isset($layout['title']) ? (string) $layout['title'] : '';
            $id     = \wp_insert_post(\wp_slash([
                'post_title'  => $title,
                'post_status' => $status,
                'post_type'   => 'eventful',
            ]), true);
            if (\is_wp_error($id) || ! $id) {
                $report['layouts']['failed']++;
                $problems[] = \sprintf('%1$s: %2$s', $title, \is_wp_error($id) ? $id->get_error_message() : '');
                continue;
            }
            foreach (isset($layout['meta']) && \is_array($layout['meta']) ? $layout['meta'] : [] as $key => $value) {
                if (! \is_string($key) || \in_array($key, ['_edit_lock', '_edit_last', '_wp_old_slug'], true)) {
                    continue;
                }
                if (\is_string($value) && \is_serialized($value)) {
                    $plain = @\unserialize(\trim($value), ['allowed_classes' => false]); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- no objects; a broken value stays text.
                    if (Transfer::has_object($plain)) {
                        /* translators: 1: layout title, 2: setting name. */
                        $problems[] = \sprintf(\__('%1$s: the setting "%2$s" was left out (it is not plain data).', 'eventful'), $title, $key);
                        continue;
                    }
                    if (false !== $plain || 'b:0;' === \trim($value)) {
                        $value = $plain;
                    }
                }
                $value = $this->fill_layout_id($value, (int) $id);
                $value = Transfer::remap_ids($value, $maps);
                \update_post_meta($id, $key, \wp_slash($value));
            }
            /** This action is documented in src/Includes/Import_Export.php */
            \do_action('eventful_imported', $id);
            if (isset($layout['original_id'])) {
                $map[(int) $layout['original_id']] = (int) $id;
            }
            $report['layouts']['created']++;
        }
        return $map;
    }

    /**
     * Replace the `{#ID#}` placeholder in every string of a value.
     *
     * @param mixed $value Value.
     * @param int   $id    Layout id.
     * @return mixed
     */
    private function fill_layout_id($value, int $id)
    {
        if (\is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->fill_layout_id($v, $id);
            }
            return $value;
        }
        return \is_string($value) ? \str_replace('{#ID#}', (string) $id, $value) : $value;
    }

    /**
     * Recursively sanitize an imported settings array.
     *
     * Scalars only ever become text: the shape of the array is preserved, its
     * leaves are not trusted.
     *
     * @param mixed $value The value.
     * @return mixed
     */
    private function sanitize_deep($value)
    {
        if (\is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[\sanitize_text_field((string) $k)] = $this->sanitize_deep($v);
            }
            return $out;
        }

        if (\is_bool($value) || \is_int($value) || \is_float($value)) {
            return $value;
        }

        return \sanitize_textarea_field((string) $value);
    }
}
