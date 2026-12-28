<?php
/**
 * Plugin Name:       OPReplace
 * Description:       Find a text or an address everywhere on the site and replace it. You see each change before, and you can undo it.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-replace
 * Update URI:        https://openplugwp.com/plugins/openplug-replace/
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const JOB     = 'openplug_replace_job';   // The work in progress.
const RUNS    = 'openplug_replace_runs';  // What was looked for and replaced, the newest first.
const GO_ON   = 'openplug_replace_go_on'; // Goes on with the work when nobody has the page open.
const TIDY    = 'openplug_replace_tidy';  // Forgets the old values, every day.
const FORM    = 1;                        // Shape of our table.

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/places.php';
require_once __DIR__ . '/includes/swapper.php';
require_once __DIR__ . '/includes/rows.php';
require_once __DIR__ . '/includes/job.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/page.php';
	require_once __DIR__ . '/includes/results.php';
	require_once __DIR__ . '/includes/requests.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_replace',
			array( 'keep' => '30' ),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

register_deactivation_hook(
	__FILE__,
	static function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			wp_clear_scheduled_hook( GO_ON );
			wp_clear_scheduled_hook( TIDY );
			$site && restore_current_blog();
		}
	}
);
