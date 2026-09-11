<?php

/**
 * Version-based database/schema update runner.
 *
 * Compares the version recorded on the site against the version of the code now
 * running, and includes each update file in between, in order. Every update is
 * responsible for being safe to run twice — they guard on `eventful_db_version`
 * — so an interrupted upgrade resumes rather than half-applying.
 *
 * @link       https://themeatelier.net
 * @since      1.0.0
 *
 * @package eventful
 * @subpackage eventful/Admin
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin;

if (! defined('ABSPATH')) {
	die;
} // Cannot access directly.

/**
 * The update runner.
 */
class DBUpdates
{
    /**
     * The version stamped on an install that predates this runner.
     *
     * Used as the floor for a site that clearly has Eventful data but no
     * recorded version, so the whole ladder runs for it rather than being
     * skipped.
     */
    const BASELINE_VERSION = '1.0.0';

    /**
     * DB updates that need to be run, oldest first.
     *
     * @var array<string,string>
     */
    private static $updates = array(
        '2.0.0' => 'updates/update-2.0.0.php',
        '2.2.0' => 'updates/update-2.2.0.php',
        '2.3.0' => 'updates/update-2.3.0.php',
    );

    /**
     * The class constructor.
     *
     * Hooked to `admin_init` at priority 5, not `plugins_loaded`.
     *
     * Migrations only ever touch admin data, so running them on `admin_init`
     * keeps them out of every front-end request rather than asking each one to
     * decide whether it has work to do.
     *
     * Priority 5 rather than the default, because update files register their
     * own heavier work on `admin_init` at priority 10 (update-2.2.0.php does).
     * Running the ladder first means those registrations land on a later
     * priority of the same hook, which WordPress does pick up — so the version
     * stamp and the data conversion it stands for happen in the same request,
     * and a stamp can never outrun the work it claims is done.
     */
    public function __construct()
    {
        add_action('admin_init', array($this, 'perform_updates'), 5);
    }

    /**
     * Whether this site has Eventful data from a previous release.
     *
     * Checked without loading anything: the settings option existing, or a
     * single `eventful` post existing, is enough to know the install is not
     * brand new.
     *
     * @return bool
     */
    private function has_existing_data()
    {
        if (is_array(get_option('eventful_settings'))) {
            return true;
        }

        $existing = get_posts(array(
            'post_type'        => 'eventful',
            'post_status'      => 'any',
            'posts_per_page'   => 1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'suppress_filters' => true,
        ));

        return ! empty($existing);
    }

    /**
     * Seed the bookkeeping options and report whether updates are due.
     *
     * @return bool
     */
    public function is_needs_update()
    {
        $installed_version = get_option('eventful_version');
        $first_version     = get_option('eventful_first_version');
        $activation_date   = get_option('eventful_activation_date');

        if (false === $installed_version) {
            // A site with no recorded version is either brand new — in which
            // case it is already at the current schema and nothing should run —
            // or an install old enough to predate this bookkeeping, which needs
            // the whole ladder. The presence of its own data tells the two
            // apart. Previously this seeded a hard-coded '2.0.6' for both, and
            // left $installed_version holding the stale false it had just
            // replaced, so the comparison below ran against an empty string:
            // a brand-new site was told it had migrations to run, and a
            // genuinely old install silently skipped every step below 2.0.6.
            $installed_version = $this->has_existing_data()
                ? self::BASELINE_VERSION
                : EVENTFUL_VERSION;

            update_option('eventful_version', $installed_version);
        }

        if (false === get_option('eventful_db_version')) {
            update_option('eventful_db_version', $installed_version);
        }

        if (false === $first_version) {
            update_option('eventful_first_version', EVENTFUL_VERSION);
        }

        if (false === $activation_date) {
            update_option('eventful_activation_date', time());
        }

        return version_compare($installed_version, EVENTFUL_VERSION, '<');
    }

    /**
     * Run every update this site is due, in order.
     *
     * @return void
     */
    public function perform_updates()
    {
        if (! $this->is_needs_update()) {
            return;
        }

        $installed_version = get_option('eventful_version');

        // Whether every update this site was due actually ran. The version is
        // only allowed to move to the current release if it did — stopping
        // short must leave the site resumable, not mark the missing step done.
        $ran_every_update = true;

        foreach (self::$updates as $version => $path) {
            if (! version_compare($installed_version, $version, '<')) {
                continue;
            }

            // Resolved against this file's directory rather than left relative.
            // A bare `include 'updates/…'` relies on PHP falling back to the
            // calling script's directory once the include_path misses, which an
            // open_basedir or a custom include_path defeats: the include then
            // fails with a warning while the version is still recorded as done,
            // permanently skipping that migration.
            $file = __DIR__ . '/' . $path;

            if (! is_readable($file)) {
                $ran_every_update = false;
                break;
            }

            include $file;

            update_option('eventful_version', $version);
        }

        if (! $ran_every_update) {
            return;
        }

        update_option('eventful_version', EVENTFUL_VERSION);

        // The schema stamp is deliberately deferred to the end of this same
        // request rather than written here. An update file may register its
        // own heavier work on a later `admin_init` priority — update-2.2.0.php
        // does, and writes its own `eventful_db_version` when it finishes.
        // Stamping inline would be overwritten by that, leaving the recorded
        // schema version behind the code that is running. Stamping last means
        // the version only moves once every migration in the ladder has
        // actually finished, which is the whole point of recording it.
        add_action('admin_init', array($this, 'stamp_db_version'), 99);
    }

    /**
     * Record the schema version, once every migration in this request is done.
     *
     * @return void
     */
    public function stamp_db_version()
    {
        update_option('eventful_db_version', EVENTFUL_VERSION);
    }
}
