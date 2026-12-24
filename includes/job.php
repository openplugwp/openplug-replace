<?php
/**
 * The work: looking for a text, replacing it, undoing it. A few seconds at a time, going on from where it was.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

const SPAN  = 5000; // Rows the database looks at, each time.
const BATCH = 50;   // Rows read, or changed, together.

add_action( GO_ON, __NAMESPACE__ . '\\go_on' );

/**
 * The work in progress.
 *
 * @return array Empty when there is none.
 */
function job() {
	$job = get_option( JOB );
	return is_array( $job ) ? $job : array();
}

/**
 * The run being worked on.
 *
 * @return string Empty when there is none.
 */
function current_run() {
	$job = job();
	return $job ? $job['run'] : '';
}

/**
 * Whether who is signed in may use the plugin. It writes everywhere, scripts included: it takes who may write them by hand.
 *
 * @return bool
 */
function may_replace() {
	return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
}

/**
 * Starts to look for a text. It changes nothing.
 *
 * @param array $ask find, replace, capitals, words, regex, places.
 * @return string|\WP_Error The run.
 */
function start_search( array $ask ) {
	if ( job() ) {
		return is_busy();
	}
	$problem = Swapper::problem( $ask );
	if ( '' !== $problem ) {
		return new \WP_Error( 'openplug_ask', $problem, array( 'status' => 400 ) );
	}
	$ask['places'] = array_values( array_intersect( $ask['places'], array_map( 'strval', array_keys( places() ) ) ) );
	$tables        = tables_of( $ask['places'] );
	if ( ! $tables ) {
		return new \WP_Error( 'openplug_places', __( 'Choose at least one place to look in.', 'openplug-replace' ), array( 'status' => 400 ) );
	}
	make_table();
	foreach ( runs() as $id => $run ) {
		if ( 'found' === $run['state'] ) {
			forget_run( $id ); // One search at a time: what was found before may be old.
		}
	}
	$id = strtolower( wp_generate_password( 16, false ) );
	save_run(
		$id,
		array(
			'ask'     => $ask,
			'state'   => 'searching',
			'time'    => time(),
			'user'    => get_current_user_id(),
			'found'   => 0,
			'spots'   => 0,
			'changed' => 0,
			'skipped' => 0,
			'kept'    => 0,
		)
	);
	begin(
		array(
			'run'    => $id,
			'phase'  => 'search',
			'tables' => $tables,
			'table'  => 0,
			'last'   => array(),
		)
	);
	return $id;
}

/**
 * Starts to replace what was found and not left out.
 *
 * @param string $id Run.
 * @return true|\WP_Error
 */
function start_replace( $id ) {
	$runs = runs();
	if ( job() ) {
		return is_busy();
	}
	if ( ! isset( $runs[ $id ] ) || ! in_array( $runs[ $id ]['state'], array( 'found', 'stopped' ), true ) || ! count_rows( $id )[ FOUND ]['rows'] ) {
		return new \WP_Error( 'openplug_nothing', __( 'There is nothing to replace. Look for the text again. Nothing has changed.', 'openplug-replace' ), array( 'status' => 409 ) );
	}
	save_run( $id, array( 'state' => 'replacing', 'time' => time(), 'user' => get_current_user_id() ) );
	begin( array( 'run' => $id, 'phase' => 'replace', 'last' => 0 ) );
	return true;
}

/**
 * Starts to put back what was there before.
 *
 * @param string $id Run.
 * @return true|\WP_Error
 */
function start_undo( $id ) {
	$runs = runs();
	if ( job() ) {
		return is_busy();
	}
	if ( ! isset( $runs[ $id ] ) || ! count_rows( $id )[ CHANGED ]['rows'] ) {
		return new \WP_Error( 'openplug_nothing', __( 'There is nothing to undo here: the values of before are no longer kept, or they were already put back. Nothing has changed.', 'openplug-replace' ), array( 'status' => 409 ) );
	}
	save_run( $id, array( 'state' => 'undoing' ) );
	begin( array( 'run' => $id, 'phase' => 'undo', 'last' => 0 ) );
	return true;
}

/**
 * The answer when something is already being done.
 *
 * @return \WP_Error
 */
function is_busy() {
	return new \WP_Error( 'openplug_busy', __( 'Another replacement is going on. Wait until it ends, or stop it. Nothing has changed.', 'openplug-replace' ), array( 'status' => 409 ) );
}

/**
 * Saves a new work, and makes sure that it goes on alone.
 *
 * @param array $job Work.
 */
function begin( array $job ) {
	update_option( JOB, $job + array( 'id' => wp_generate_password( 12, false ), 'started' => time(), 'touched' => time() ), false );
	if ( ! wp_next_scheduled( GO_ON ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GO_ON );
	}
	if ( ! wp_next_scheduled( TIDY ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', TIDY );
	}
}

/**
 * Goes on in the background, when nobody has the page open.
 */
function go_on() {
	$job = job();
	if ( ! $job ) {
		return;
	}
	wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GO_ON ); // Before working: if the server stops us, the next one starts.
	if ( time() - $job['touched'] >= 30 ) {
		step( 20 );
	}
	if ( ! job() ) {
		wp_clear_scheduled_hook( GO_ON );
	}
}

/**
 * Stops the work. What is done stays done, and can be undone.
 */
function stop() {
	$job = job();
	if ( ! $job ) {
		return;
	}
	delete_option( JOB );
	wp_clear_scheduled_hook( GO_ON );
	if ( 'search' === $job['phase'] ) {
		forget_run( $job['run'] );
		return;
	}
	end_run( $job['run'], 'undo' === $job['phase'] ? 'done' : 'stopped' );
}

/**
 * Works for some seconds.
 *
 * @param int $seconds How long.
 * @return array The work, or empty when it is over.
 */
function step( $seconds = 8 ) {
	global $wpdb;
	$lock = substr( md5( $wpdb->prefix . DB_NAME ), 0, 16 ) . '_openplug_replace';
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB -- Two at once would do the same rows.
		return job();
	}
	wp_cache_delete( JOB, 'options' );
	$job = job();
	$end = microtime( true ) + $seconds;
	try {
		while ( $job && microtime( true ) < $end ) {
			$run = isset( runs()[ $job['run'] ] ) ? runs()[ $job['run'] ] : null;
			if ( ! $run ) {
				delete_option( JOB );
				$job = array();
				break;
			}
			if ( 'search' === $job['phase'] ) {
				$job = search_some( $job, $run );
			} else {
				$job = change_some( $job, $run );
			}
			$over           = ! empty( $job['over'] );
			$job['touched'] = time();
			wp_cache_delete( JOB, 'options' );
			$now = job();
			if ( ! $now || $now['id'] !== $job['id'] ) { // Somebody has stopped it meanwhile, and maybe begun something else.
				if ( 'search' === $job['phase'] ) {
					forget_run( $job['run'] );
				} elseif ( ! $now || $now['run'] !== $job['run'] ) {
					end_run( $job['run'], 'undo' === $job['phase'] ? 'done' : 'stopped', true ); // What was done in the last moment counts too.
				}
				$job = $now;
			} elseif ( $over ) {
				delete_option( JOB );
				wp_clear_scheduled_hook( GO_ON );
				end_run( $job['run'], array( 'search' => 'found', 'replace' => 'done', 'undo' => 'undone' )[ $job['phase'] ] );
				$job = array();
			} else {
				// Not update_option(): it would bring back a work stopped in this very moment.
				$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $job ) ), array( 'option_name' => JOB ) ); // phpcs:ignore WordPress.DB
				wp_cache_delete( JOB, 'options' );
			}
		}
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB
	}
	return $job;
}

/**
 * Writes how a run went and, if something has changed, empties the caches.
 *
 * @param string $id    Run.
 * @param string $state New state.
 * @param bool   $again Whether it had been written already, a moment ago.
 */
function end_run( $id, $state, $again = false ) {
	settle_last( $id );
	$counts = count_rows( $id );
	$told   = $again && ! empty( runs()[ $id ]['changed'] );
	save_run(
		$id,
		array(
			'state'   => $state,
			'found'   => array_sum( array_column( $counts, 'texts' ) ),
			'spots'   => array_sum( array_column( $counts, 'rows' ) ),
			'changed' => $counts[ CHANGED ]['rows'],
			'skipped' => $counts[ SKIPPED ]['rows'],
			'kept'    => $counts[ KEPT ]['rows'],
		)
	);
	if ( 'found' === $state ) {
		return;
	}
	if ( 'undone' === $state ) {
		History::settle( 'run-' . $id );
	} elseif ( $counts[ CHANGED ]['rows'] && ! $told ) {
		$run = runs()[ $id ];
		if ( ! get_current_user_id() && ! empty( $run['user'] ) ) {
			wp_set_current_user( $run['user'] ); // The end of the work, in the background: the line has the name of who began it.
		}
		History::way( 'openplug-replace/undo-replacement', array( 'run' => $id ), array(), array( 'run-' . $id => in_words( $run['ask'] ) ) );
		History::note_message( __( 'Text replaced', 'openplug-replace' ), run_url( $id ) );
	}
	delete_option( 'rewrite_rules' ); // Made again at the next visit: the address of a kind of content may be among what has changed.
	wp_cache_flush(); // The rows were written behind the back of WordPress.
	if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache(); // Its styles have the old addresses.
	}
	foreach ( array( '\\OpenPlug\\Cache\\purge_all', 'wp_cache_clear_cache', 'w3tc_flush_all', 'rocket_clean_domain', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', 'wphb_clear_page_cache' ) as $function ) {
		if ( function_exists( $function ) ) {
			call_user_func( $function );
		}
	}
	foreach ( array( 'cache_enabler_clear_complete_cache', 'litespeed_purge_all', 'breeze_clear_all_cache' ) as $action ) {
		do_action( $action ); // phpcs:ignore WordPress.NamingConventions -- Actions the page caches listen to.
	}

	/**
	 * Fires when a replacement, or its undo, has ended.
	 *
	 * @param string $id    Run.
	 * @param string $state done, stopped or undone.
	 */
	do_action( 'openplug_replaced', $id, $state );
}

// phpcs:disable WordPress.DB -- Tables and columns come from describe(), between their quotes; values are prepared.

/**
 * Condition for the rows after a given one, in the order of their key.
 *
 * @param string[] $key  Columns.
 * @param string[] $last Their values.
 * @param string   $sign > or <=.
 * @return string
 */
function beyond( array $key, array $last, $sign ) {
	global $wpdb;
	return $wpdb->prepare( '( ' . implode( ', ', array_map( __NAMESPACE__ . '\\quoted', $key ) ) . " ) $sign ( " . implode( ', ', array_fill( 0, count( $key ), '%s' ) ) . ' )', $last );
}

/**
 * Looks at the next rows of a table.
 *
 * @param array $job Work.
 * @param array $run Run.
 * @return array
 */
function search_some( array $job, array $run ) {
	global $wpdb;
	static $begun = '';
	if ( $begun !== $job['id'] ) { // A server that stopped in the middle: what it had just found is found again, once.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run = %s AND id > %d', rows_table(), $job['run'], isset( $job['top'] ) ? $job['top'] : 0 ) );
		$begun = $job['id'];
	}
	if ( ! isset( $job['tables'][ $job['table'] ] ) ) {
		return array( 'over' => true ) + $job;
	}
	$table = $job['tables'][ $job['table'] ];
	$name  = quoted( $table['name'] );
	$key   = implode( ', ', array_map( __NAMESPACE__ . '\\quoted', $table['key'] ) );
	$after = $job['last'] ? beyond( $table['key'], $job['last'], '>' ) : '1 = 1';
	// Up to where the database looks this time: a large table, read at once, would keep the site waiting.
	$edge  = $wpdb->get_row( "SELECT $key FROM $name WHERE $after ORDER BY $key LIMIT 1 OFFSET " . ( SPAN - 1 ), ARRAY_N );
	$upto  = $edge ? ' AND ' . beyond( $table['key'], $edge, '<=' ) : '';
	$hints = Swapper::hints( $run['ask'] );
	$may   = array();
	foreach ( $table['columns'] as $column ) {
		if ( ! $hints || ( empty( $run['ask']['capitals'] ) && in_array( $column, $table['exact'], true ) ) ) {
			$may[] = quoted( $column ) . " <> ''";
			continue;
		}
		foreach ( $hints as $pieces ) {
			$may[] = $wpdb->prepare( quoted( $column ) . ' LIKE %s', '%' . implode( '%', array_map( array( $wpdb, 'esc_like' ), $pieces ) ) . '%' );
		}
	}
	$skip = '' !== $table['skip'] ? " AND NOT ( {$table['skip']} )" : '';
	$rows = $wpdb->get_results( "SELECT $key, " . implode( ', ', array_map( __NAMESPACE__ . '\\quoted', $table['columns'] ) ) . " FROM $name WHERE $after$upto$skip AND ( " . implode( ' OR ', $may ) . " ) ORDER BY $key LIMIT " . BATCH, ARRAY_A );
	if ( null === $rows || '' !== $wpdb->last_error ) {
		$job['unread'][] = $table['name']; // Said with the results: a search that is not whole must not look so.
		$job['table']++;
		$job['last'] = array();
		save_run( $job['run'], array( 'unread' => $job['unread'] ) );
		return $job;
	}
	$swapper = new Swapper( $run['ask'] );
	$wpdb->query( 'START TRANSACTION' ); // Much faster than one at a time.
	foreach ( $rows as $row ) {
		$which = array_map( 'strval', array_values( array_intersect_key( $row, array_flip( $table['key'] ) ) ) );
		$told  = array_combine( $table['key'], $which );
		$text  = (string) wp_json_encode( $told );
		$known = json_decode( $text, true ) === $told; // Not when the key is made of bytes that are not letters.
		foreach ( $table['columns'] as $column ) {
			$note  = '';
			$count = 0;
			try {
				$swapper->swap( (string) $row[ $column ] );
				$count = $swapper->count;
			} catch ( Unsafe $error ) {
				// Only where the text is: elsewhere a damaged list is none of our business.
				$count = (int) $swapper->is_in( (string) $row[ $column ] );
				$note  = $error->getMessage();
			}
			$note = $known || '' !== $note ? $note : __( 'What tells this row apart from the others can\'t be written down, so it is left alone.', 'openplug-replace' );
			if ( $count ) {
				$wpdb->insert(
					rows_table(),
					array(
						'run'     => $job['run'],
						'place'   => $table['place'],
						'source'  => $table['name'],
						'field'   => $column,
						'row_key' => $text,
						'amount'  => $count,
						'state'   => '' === $note ? FOUND : SKIPPED,
						'note'    => mb_substr( $note, 0, 255 ),
					)
				);
				$job['top'] = $wpdb->insert_id;
			}
		}
	}
	$wpdb->query( 'COMMIT' );
	if ( count( $rows ) === BATCH ) {
		$job['last'] = $which;
	} elseif ( $edge ) {
		$job['last'] = array_map( 'strval', $edge );
	} else {
		$job['table']++;
		$job['last'] = array();
	}
	return $job;
}

/**
 * Replaces, or puts back, the next rows.
 *
 * @param array $job Work.
 * @param array $run Run.
 * @return array
 */
function change_some( array $job, array $run ) {
	global $wpdb;
	static $begun = '';
	$undo = 'undo' === $job['phase'];
	if ( $begun !== $job['id'] ) { // Once: it looks at all those that are left.
		settle_last( $job['run'] );
		$begun = $job['id'];
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, place, source, field, row_key, after_print' . ( $undo ? ', before_value' : '' ) . ' FROM %i WHERE run = %s AND state = %d AND id > %d ORDER BY id LIMIT %d', rows_table(), $job['run'], $undo ? CHANGED : FOUND, $job['last'], $undo ? 10 : BATCH ) );
	if ( ! $rows ) {
		return array( 'over' => true ) + $job;
	}
	$swapper = $undo ? null : new Swapper( $run['ask'] );
	foreach ( $rows as $row ) {
		$job['last'] = (int) $row->id;
		// All or nothing. Some tables, such as the MyISAM ones, have no transactions: see put_new() and settle_last().
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->update( rows_table(), $undo ? put_back( $row ) : put_new( $row, $swapper ), array( 'id' => $row->id ) );
		$wpdb->query( 'COMMIT' );
	}
	return $job;
}

/**
 * After a server that stopped in the middle: says whether the row it was working on has the new value or not.
 *
 * @param string $id Run.
 */
function settle_last( $id ) {
	global $wpdb;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, field, row_key, after_print FROM %i WHERE run = %s AND state = %d AND after_print <> ''", rows_table(), $id, FOUND ) ) as $row ) {
		$target = target( $row );
		$now    = $target ? value_now( $target ) : null;
		$wpdb->update( rows_table(), null !== $now && md5( $now ) === $row->after_print ? array( 'state' => CHANGED ) : array( 'after_print' => '', 'before_value' => null ), array( 'id' => $row->id ) );
	}
}

/**
 * Condition for one row of a table of the site.
 *
 * @param object $row Row of ours.
 * @return array|null table, column, where. Null when the table is no longer as it was.
 */
function target( $row ) {
	global $wpdb;
	$has = describe( $row->source );
	$key = json_decode( $row->row_key, true );
	if ( ! $has || ! is_array( $key ) || array_keys( $key ) !== $has['key'] || ! in_array( $row->field, $has['texts'], true ) ) {
		return null;
	}
	$where = array();
	foreach ( $key as $column => $value ) {
		$where[] = $wpdb->prepare( quoted( $column ) . ' = %s', $value );
	}
	return array( quoted( $row->source ), quoted( $row->field ), implode( ' AND ', $where ), $key );
}

/**
 * The value of now. The database keeps it still until we have finished.
 *
 * @param array $target From target().
 * @return string|null
 */
function value_now( array $target ) {
	global $wpdb;
	return $wpdb->get_var( "SELECT {$target[1]} FROM {$target[0]} WHERE {$target[2]} FOR UPDATE" );
}

/**
 * Writes a value, and reads it again: the database may cut it or change its signs without a word.
 *
 * @param object $row    Row of ours.
 * @param array  $target From target().
 * @param string $value  Value.
 * @param string $old    What was there.
 * @return bool
 */
function write_value( $row, array $target, $value, $old ) {
	global $wpdb;
	$done = $wpdb->update( $row->source, array( $row->field => $value ), $target[3] );
	if ( false !== $done && value_now( $target ) === $value ) {
		return true;
	}
	if ( false !== $done ) {
		$wpdb->update( $row->source, array( $row->field => $old ), $target[3] );
	}
	return false;
}

/**
 * Replaces in one row.
 *
 * @param object  $row     Row of ours.
 * @param Swapper $swapper Swapper.
 * @return array What to remember.
 */
function put_new( $row, Swapper $swapper ) {
	global $wpdb;
	$no     = static function ( $why ) {
		return array(
			'state' => SKIPPED,
			'note'  => mb_substr( $why, 0, 255 ),
		);
	};
	$target = target( $row );
	$old    = $target ? value_now( $target ) : null;
	if ( null === $old ) {
		return $no( __( 'It is no longer there.', 'openplug-replace' ) );
	}
	try {
		$new = $swapper->swap( $old );
	} catch ( Unsafe $error ) {
		return $no( $error->getMessage() );
	}
	if ( ! $swapper->count || $new === $old ) {
		return $no( __( 'Somebody has changed it after the search, and the text is no longer there.', 'openplug-replace' ) );
	}
	$kept = array(
		'amount'       => $swapper->count,
		'after_print'  => md5( $new ),
		'before_value' => $old,
	);
	if ( false === $wpdb->update( rows_table(), $kept, array( 'id' => $row->id ) ) ) {
		return $no( __( 'The old value could not be kept, so nothing was changed.', 'openplug-replace' ) );
	}
	if ( ! describe( $row->source )['whole'] ) {
		$wpdb->query( 'COMMIT' ); // The new value will be there at once, whatever happens: the old one must be safe before.
		$wpdb->query( 'START TRANSACTION' );
	}
	if ( ! write_value( $row, $target, $new, $old ) ) {
		return $no( __( 'The database refused the new text: it may be too long for this place.', 'openplug-replace' ) ) + array( 'after_print' => '', 'before_value' => null );
	}
	return array( 'state' => CHANGED ) + $kept;
}

/**
 * Puts one row back as it was.
 *
 * @param object $row Row of ours.
 * @return array What to remember.
 */
function put_back( $row ) {
	$target = target( $row );
	$now    = $target ? value_now( $target ) : null;
	if ( null === $now ) {
		return array( 'state' => KEPT, 'note' => __( 'It is no longer there.', 'openplug-replace' ) );
	}
	if ( md5( $now ) !== $row->after_print ) {
		return array( 'state' => KEPT, 'note' => __( 'Somebody has changed it after the replacement: their version stays.', 'openplug-replace' ) );
	}
	if ( ! write_value( $row, $target, (string) $row->before_value, $now ) ) {
		return array( 'state' => KEPT, 'note' => __( 'The database refused the old text.', 'openplug-replace' ) );
	}
	return array( 'state' => BACK, 'before_value' => null );
}
// phpcs:enable

/**
 * How far the work is, in words.
 *
 * @param array $job Work, or empty when it is over.
 * @return array progress (0 to 100), message, done.
 */
function progress( array $job ) {
	if ( ! $job ) {
		return array(
			'progress' => 100,
			'message'  => __( 'Finished.', 'openplug-replace' ),
			'done'     => true,
		);
	}
	if ( 'search' === $job['phase'] ) {
		$all   = max( 1, count( $job['tables'] ) );
		$names = places();
		$place = isset( $job['tables'][ $job['table'] ] ) ? $job['tables'][ $job['table'] ]['place'] : '';
		return array(
			'progress' => min( 99, (int) ( $job['table'] / $all * 100 ) ),
			/* translators: %s: place, such as Pages and posts. */
			'message'  => sprintf( __( 'Looking in: %s. Nothing is being changed.', 'openplug-replace' ), isset( $names[ $place ] ) ? $names[ $place ]['label'] : '' ),
			'done'     => false,
		);
	}
	$counts = count_rows( $job['run'] );
	$undo   = 'undo' === $job['phase'];
	$left   = $counts[ $undo ? CHANGED : FOUND ]['rows'];
	$made   = $undo ? $counts[ BACK ]['rows'] + $counts[ KEPT ]['rows'] : $counts[ CHANGED ]['rows'] + $counts[ SKIPPED ]['rows'];
	return array(
		'progress' => (int) ( $made / max( 1, $left + $made ) * 100 ),
		/* translators: 1: number done, 2: number in all. */
		'message'  => sprintf( $undo ? __( 'Put back: %1$s of %2$s.', 'openplug-replace' ) : __( 'Replaced: %1$s of %2$s.', 'openplug-replace' ), number_format_i18n( $made ), number_format_i18n( $left + $made ) ),
		'done'     => false,
	);
}
