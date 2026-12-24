<?php
/**
 * Our table: where each text was found and, once replaced, what was there before.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

// What became of each place found.
const FOUND   = 0; // To be replaced.
const LEFT    = 1; // The person left it out.
const CHANGED = 2;
const SKIPPED = 3; // It could not be changed: the note says why.
const BACK    = 4; // Undone.
const KEPT    = 5; // Not undone: somebody has changed it since.

add_action( TIDY, __NAMESPACE__ . '\\tidy' );

/**
 * Name of the table.
 *
 * @return string
 */
function rows_table() {
	return $GLOBALS['wpdb']->prefix . 'openplug_replace_rows';
}

/**
 * Makes the table, when it is needed.
 */
function make_table() {
	global $wpdb;
	if ( FORM === (int) get_option( 'openplug_replace_form' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = rows_table();
	dbDelta(
		"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run varchar(20) NOT NULL,
			place varchar(80) NOT NULL,
			source varchar(80) NOT NULL,
			field varchar(80) NOT NULL,
			row_key text NOT NULL,
			amount int(10) unsigned NOT NULL DEFAULT 0,
			state tinyint(3) unsigned NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			after_print char(32) NOT NULL DEFAULT '',
			before_value longblob,
			PRIMARY KEY  (id),
			KEY run_state (run,state,id),
			KEY run_place (run,place,id)
		) {$wpdb->get_charset_collate()};"
	);
	update_option( 'openplug_replace_form', FORM, false );
}

/**
 * What was looked for and replaced, the newest first.
 *
 * @return array[] By id: ask (find, replace, capitals, words, regex, places), state (searching, found, replacing, done, undoing, undone
 *                 or stopped), time, user, found, spots, changed, skipped, kept.
 */
function runs() {
	$runs = get_option( RUNS );
	return is_array( $runs ) ? $runs : array();
}

/**
 * Saves something about a run.
 *
 * @param string $id     Run.
 * @param array  $values New values.
 */
function save_run( $id, array $values ) {
	$runs        = runs();
	$runs[ $id ] = array_merge( isset( $runs[ $id ] ) ? $runs[ $id ] : array(), $values );
	uasort(
		$runs,
		static function ( $a, $b ) {
			return $b['time'] <=> $a['time'];
		}
	);
	update_option( RUNS, $runs, false );
}

/**
 * Forgets a run, with its old values.
 *
 * @param string $id Run.
 */
function forget_run( $id ) {
	global $wpdb;
	$runs = runs();
	unset( $runs[ $id ] );
	update_option( RUNS, $runs, false );
	do {
		$gone = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run = %s LIMIT 5000', rows_table(), $id ) ); // phpcs:ignore WordPress.DB -- Our table.
	} while ( 5000 === $gone );
}

/**
 * How many rows a run has in each state.
 *
 * @param string $id Run.
 * @return array State => rows, texts.
 */
function count_rows( $id ) {
	global $wpdb;
	$counts = array_fill( 0, 6, array( 'rows' => 0, 'texts' => 0 ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT state, COUNT(*) AS many, SUM( amount ) AS texts FROM %i WHERE run = %s GROUP BY state', rows_table(), $id ) ) as $row ) { // phpcs:ignore WordPress.DB -- Our table.
		$counts[ (int) $row->state ] = array(
			'rows'  => (int) $row->many,
			'texts' => (int) $row->texts,
		);
	}
	return $counts;
}

/**
 * Forgets old searches after a day, and old values after the time chosen.
 */
function tidy() {
	$days = (int) settings()->get( 'keep' );
	foreach ( runs() as $id => $run ) {
		if ( current_run() === $id ) {
			continue;
		}
		$age = time() - $run['time'];
		if ( in_array( $run['state'], array( 'found', 'searching' ), true ) ? $age > DAY_IN_SECONDS : $days && $age > $days * DAY_IN_SECONDS ) {
			forget_run( $id );
		}
	}
	if ( ! runs() ) {
		wp_clear_scheduled_hook( TIDY );
	}
}
