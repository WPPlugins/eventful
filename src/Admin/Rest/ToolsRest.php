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
        return (array) \apply_filters(
            'eventful_pro_settings_backup_options',
            [self::SETTINGS_KEY]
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

        foreach ($this->settings_option_keys() as $option) {
            $value = \get_option($option);
            $export['options'][$option] = \is_array($value) ? $value : [];
        }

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

        $allowed = $this->settings_option_keys();
        $updated = 0;

        foreach ($options as $option => $value) {
            if (! \in_array($option, $allowed, true) || ! \is_array($value)) {
                continue;
            }

            \update_option($option, $this->sanitize_deep($value));
            $updated++;
        }

        if (! $updated) {
            return new WP_REST_Response([
                'message' => \__('No Eventful settings were found in the file.', 'eventful'),
            ], 400);
        }

        /**
         * Fires after a settings backup is restored.
         *
         * Kept firing with the same name and payload the admin-ajax importer
         * used, so anything listening keeps working.
         *
         * @param array $options The imported option map.
         */
        \do_action('eventful_pro_settings_imported', $options);

        return \rest_ensure_response([
            'ok'      => true,
            'message' => \__('Settings imported successfully.', 'eventful'),
        ]);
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
