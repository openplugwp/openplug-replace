<?php
/**
 * What the page asks for: looking, replacing, undoing, stopping, choosing.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_replace_search', __NAMESPACE__ . '\\handle_search' );
add_action( 'admin_post_openplug_replace_go', __NAMESPACE__ . '\\handle_go' );
add_action( 'admin_post_openplug_replace_undo', __NAMESPACE__ . '\\handle_undo' );
add_action( 'admin_post_openplug_replace_stop', __NAMESPACE__ . '\\handle_stop' );
add_action( 'admin_post_openplug_replace_pick', __NAMESPACE__ . '\\handle_pick' );
add_action( 'admin_post_openplug_replace_pick_all', __NAMESPACE__ . '\\handle_pick_all' );
add_action( 'wp_ajax_openplug_replace_pick', __NAMESPACE__ . '\\handle_pick' );
add_action( 'wp_ajax_openplug_replace_step', __NAMESPACE__ . '\\ajax_step' );

/**
 * Checks who asks.
 *
 * @param string $action Name of the request.
 */
function check_request( $action ) {
	check_admin_referer( $action );
	if ( ! may_replace() ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-replace' ), '', array( 'response' => 403 ) );
	}
}

// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Every handler starts with check_request(). The two texts are taken as they are written: they are shown escaped and go to the database prepared.

/**
 * A text that was sent.
 *
 * @param string $name Name.
 * @return string
 */
function sent( $name ) {
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? str_replace( "\r\n", "\n", wp_unslash( $_POST[ $name ] ) ) : '';
}

/**
 * Starts a search.
 */
function handle_search() {
	check_request( 'openplug_replace_search' );
	$ask = array(
		'find'     => sent( 'find' ),
		'replace'  => sent( 'replace' ),
		'capitals' => '' === sent( 'capitals' ) ? 0 : 1,
		'words'    => '' === sent( 'words' ) ? 0 : 1,
		'regex'    => '' === sent( 'regex' ) ? 0 : 1,
		'places'   => isset( $_POST['places'] ) && is_array( $_POST['places'] ) ? array_filter( wp_unslash( $_POST['places'] ), 'is_string' ) : array(),
	);
	$run = start_search( $ask );
	if ( is_wp_error( $run ) ) {
		set_transient( 'openplug_replace_typed_' . get_current_user_id(), $ask, 5 * MINUTE_IN_SECONDS );
		settings()->finish( 'replace', $run->get_error_message(), 'error' );
	}
	settings()->finish( 'replace', '', 'success', array( 'run' => $run ) );
}

/**
 * Starts the replacement.
 */
function handle_go() {
	check_request( 'openplug_replace_go' );
	$done = start_replace( sent( 'run' ) );
	settings()->finish( 'replace', is_wp_error( $done ) ? $done->get_error_message() : '', 'error', array( 'run' => rawurlencode( sent( 'run' ) ) ) );
}

/**
 * Starts the undo.
 */
function handle_undo() {
	check_request( 'openplug_replace_undo' );
	$done = start_undo( sent( 'run' ) );
	settings()->finish( 'replace', is_wp_error( $done ) ? $done->get_error_message() : '', 'error', array( 'run' => rawurlencode( sent( 'run' ) ) ) );
}

/**
 * Stops the work.
 */
function handle_stop() {
	check_request( 'openplug_replace_stop' );
	$job = job();
	stop();
	settings()->finish( 'replace', $job && 'search' === $job['phase'] ? __( 'Stopped. Nothing has changed.', 'openplug-replace' ) : __( 'Stopped.', 'openplug-replace' ), 'success', $job ? array( 'run' => $job['run'] ) : array() );
}

/**
 * Leaves some rows out, or takes them again.
 *
 * @param string $run   Run.
 * @param int[]  $ids   Rows, or empty with $place for all those of a place.
 * @param bool   $take  Whether to take them.
 * @param string $place Place, when there are no rows. Empty: everywhere.
 * @return int How many have changed.
 */
function pick( $run, array $ids, $take, $place = '' ) {
	global $wpdb;
	if ( job() ) {
		return 0;
	}
	$where = $ids ? 'id IN ( ' . implode( ', ', array_map( 'absint', $ids ) ) . ' )' : $wpdb->prepare( "( %s = '' OR place = %s )", $place, $place );
	return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET state = %d WHERE run = %s AND state = %d AND $where", rows_table(), $take ? FOUND : LEFT, $run, $take ? LEFT : FOUND ) ); // phpcs:ignore WordPress.DB -- Our table; numbers and prepared texts.
}

/**
 * Saves the ticks of a page.
 */
function handle_pick() {
	check_request( 'openplug_replace_pick' );
	$shown  = isset( $_POST['shown'] ) ? array_filter( array_map( 'absint', (array) $_POST['shown'] ) ) : array();
	$picked = isset( $_POST['picked'] ) ? array_filter( array_map( 'absint', (array) $_POST['picked'] ) ) : array();
	foreach ( array( true, false ) as $take ) {
		$ids = $take ? array_intersect( $shown, $picked ) : array_diff( $shown, $picked );
		$ids && pick( sent( 'run' ), $ids, $take );
	}
	if ( wp_doing_ajax() ) {
		wp_send_json_success();
	}
	settings()->finish( 'replace', __( 'Saved.', 'openplug-replace' ), 'success', array( 'run' => rawurlencode( sent( 'run' ) ) ) );
}

/**
 * Leaves out, or takes, everything of a place.
 */
function handle_pick_all() {
	check_request( 'openplug_replace_pick_all' );
	pick( sent( 'run' ), array(), 'on' === sent( 'pick' ), sent( 'place' ) );
	settings()->finish( 'replace', '', 'success', array_filter( array( 'run' => rawurlencode( sent( 'run' ) ), 'place' => rawurlencode( sent( 'place' ) ) ) ) );
}

/**
 * Goes on with the work, while the page is open.
 */
function ajax_step() {
	check_ajax_referer( 'openplug_replace_step' );
	if ( ! may_replace() ) {
		wp_send_json_error( array( 'progress' => 0, 'message' => __( 'You are not allowed to do this.', 'openplug-replace' ), 'done' => false ), 403 );
	}
	wp_send_json_success( progress( step() ) );
}
