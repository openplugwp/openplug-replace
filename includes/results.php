<?php
/**
 * What a search has found, each with before and after; and how a replacement went.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

const SHOWN = 50; // Places on one page.

/**
 * Prints a run.
 *
 * @param string $id  Run.
 * @param array  $run Run.
 */
function render_results( $id, array $run ) {
	$counts = count_rows( $id );
	$places = count_places( $id );
	$todo   = $counts[ FOUND ];
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only chooses what to show, among what we have.
	$place = isset( $_GET['place'] ) && is_string( $_GET['place'] ) && isset( $places[ $_GET['place'] ] ) ? $_GET['place'] : '';
	$page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable

	echo '<p><a href="' . esc_url( settings()->url( 'replace', array( 'again' => $id ) ) ) . '">&larr; ' . esc_html__( 'Another search', 'openplug-replace' ) . '</a></p>';
	render_state( $id, $run, $counts );
	foreach ( isset( $run['unread'] ) ? array( $run['unread'] ) : array() as $tables ) {
		/* translators: %s: names of tables. */
		echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'The database did not let us read all of: %s. There may be more there.', 'openplug-replace' ), implode( ', ', $tables ) ) ) . '</p></div>';
	}
	if ( ! $places ) {
		return;
	}
	$names = places();
	$open  = in_array( $run['state'], array( 'found', 'stopped' ), true );
	settings()->open_panel( $open ? __( 'What would change', 'openplug-replace' ) : __( 'What has changed', 'openplug-replace' ), $open && $todo['rows'] ? esc_html__( 'Take the tick away from what must stay as it is.', 'openplug-replace' ) : '' );
	echo '<div class="openplug-body"><ul class="openplug-pills"><li><a href="' . esc_url( run_url( $id ) ) . '"' . ( '' === $place ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Everything', 'openplug-replace' ) . ' <span>' . esc_html( number_format_i18n( array_sum( $places ) ) ) . '</span></a></li>';
	foreach ( $places as $name => $many ) {
		echo '<li><a href="' . esc_url( run_url( $id, array( 'place' => $name ) ) ) . '"' . ( $name === $place ? ' aria-current="page"' : '' ) . '>' . esc_html( isset( $names[ $name ] ) ? $names[ $name ]['label'] : $name ) . ' <span>' . esc_html( number_format_i18n( $many ) ) . '</span></a></li>';
	}
	echo '</ul>';
	if ( $open ) {
		foreach ( array(
			array( 'off', __( 'Leave all of these out', 'openplug-replace' ) ),
			array( 'on', __( 'Take all of these', 'openplug-replace' ) ),
		) as $button ) {
			settings()->open_form( 'openplug_replace_pick_all' );
			echo '<input type="hidden" name="run" value="' . esc_attr( $id ) . '"><input type="hidden" name="place" value="' . esc_attr( $place ) . '"><button type="submit" class="button button-small" name="pick" value="' . esc_attr( $button[0] ) . '">' . esc_html( $button[1] ) . '</button></form> ';
		}
	}
	render_rows( $id, $run, read_rows( $id, $place, $page ), $open );
	echo '<p class="openplug-replace-pages">' . wp_kses_post( (string) paginate_links(
		array(
			'base'    => add_query_arg( 'paged', '%#%', run_url( $id, '' !== $place ? array( 'place' => $place ) : array() ) ),
			'format'  => '',
			'current' => $page,
			'total'   => (int) ceil( ( '' !== $place ? $places[ $place ] : array_sum( $places ) ) / SHOWN ),
		)
	) ) . '</p></div>';
	settings()->close_panel();
}

/**
 * Prints how a run is, with its main button.
 *
 * @param string  $id     Run.
 * @param array   $run    Run.
 * @param array[] $counts From count_rows().
 */
function render_state( $id, array $run, array $counts ) {
	$ask   = esc_html( cut( in_words( $run['ask'] ), 300 ) ) . '.';
	$todo  = $counts[ FOUND ];
	$all   = array_sum( array_column( $counts, 'rows' ) );
	$facts = array();
	foreach ( array(
		LEFT    => __( 'Left out by you', 'openplug-replace' ),
		CHANGED => __( 'Places changed', 'openplug-replace' ),
		SKIPPED => __( 'Can\'t be changed', 'openplug-replace' ),
		BACK    => __( 'Put back', 'openplug-replace' ),
		KEPT    => __( 'Not put back', 'openplug-replace' ),
	) as $state => $name ) {
		if ( $counts[ $state ]['rows'] ) {
			$facts[ $name ] = number_format_i18n( $counts[ $state ]['rows'] );
		}
	}
	$form = static function ( $action, $question, $yes, $words, $main ) use ( $id ) {
		settings()->open_form( $action );
		echo '<input type="hidden" name="run" value="' . esc_attr( $id ) . '"><button type="submit" class="button' . ( $main ? ' button-primary' : '' ) . '" data-openplug-confirm="' . esc_attr( $question ) . '" data-openplug-yes="' . esc_attr( $yes ) . '">' . esc_html( $words ) . '</button></form>';
	};
	$undo = static function () use ( $form, $counts ) {
		/* translators: %s: number of places. */
		$form( 'openplug_replace_undo', sprintf( _n( '%s place goes back as it was. If somebody has changed it since, their version stays.', '%s places go back as they were. Where somebody has changed something since, their version stays.', $counts[ CHANGED ]['rows'], 'openplug-replace' ), number_format_i18n( $counts[ CHANGED ]['rows'] ) ), __( 'Undo', 'openplug-replace' ), __( 'Undo the replacement', 'openplug-replace' ), false );
	};
	$go   = static function () use ( $form, $run, $todo ) {
		$days = (int) settings()->get( 'keep' );
		/* translators: 1: number of times, 2: number of places. */
		$text = sprintf( __( 'Times: %1$s, in %2$s places.', 'openplug-replace' ), number_format_i18n( $todo['texts'] ), number_format_i18n( $todo['rows'] ) );
		$text .= '' === $run['ask']['replace'] ? ' ' . __( 'The text is deleted, because “Replace with” is empty.', 'openplug-replace' ) : '';
		/* translators: %s: number of days. */
		$text .= ' ' . ( $days ? sprintf( __( 'You can undo it for %s days. For a big change, make a backup too.', 'openplug-replace' ), number_format_i18n( $days ) ) : __( 'You can undo it. For a big change, make a backup too.', 'openplug-replace' ) );
		$form( 'openplug_replace_go', $text, __( 'Replace', 'openplug-replace' ), __( 'Replace', 'openplug-replace' ), true );
	};
	if ( 'found' === $run['state'] ) {
		if ( ! $all ) {
			$host = site_host();
			$text = $ask . ' ' . esc_html__( 'Check the spelling and the capital letters, or look in more places.', 'openplug-replace' );
			$text = false !== stripos( $run['ask']['find'], $host ) ? $text . ' ' . esc_html__( 'The address of the site itself is in Settings, General, and is not touched here.', 'openplug-replace' ) : $text;
			settings()->status( 'off', __( 'Not found', 'openplug-replace' ), $text );
			return;
		}
		$title = $todo['rows']
			/* translators: 1: number of times, 2: number of places. */
			? sprintf( __( 'Found %1$s times, in %2$s places', 'openplug-replace' ), number_format_i18n( $todo['texts'] ), number_format_i18n( $todo['rows'] ) )
			: __( 'Nothing left to replace', 'openplug-replace' );
		settings()->status( $todo['rows'] ? 'good' : 'off', $title, $ask . ' ' . esc_html__( 'Nothing has changed yet.', 'openplug-replace' ), $facts, $todo['rows'] ? $go : null );
	} elseif ( 'stopped' === $run['state'] ) {
		settings()->status(
			'warning',
			__( 'Stopped halfway', 'openplug-replace' ),
			$ask . ' ' . esc_html__( 'Some places have the new text and others the old one. Go on, or undo what was done.', 'openplug-replace' ),
			$facts,
			static function () use ( $go, $undo, $todo, $counts ) {
				$todo['rows'] && $go();
				$counts[ CHANGED ]['rows'] && $undo();
			}
		);
	} elseif ( 'done' === $run['state'] ) {
		/* translators: %s: number of places. */
		settings()->status( $counts[ SKIPPED ]['rows'] ? 'warning' : 'good', sprintf( _n( 'Replaced in %s place', 'Replaced in %s places', $counts[ CHANGED ]['rows'], 'openplug-replace' ), number_format_i18n( $counts[ CHANGED ]['rows'] ) ), $ask . ( $counts[ SKIPPED ]['rows'] ? ' ' . esc_html__( 'Some could not be changed: each says why, below.', 'openplug-replace' ) : ' ' . esc_html__( 'Open the site and look at a page or two.', 'openplug-replace' ) ), $facts, $counts[ CHANGED ]['rows'] ? $undo : null );
	} else {
		settings()->status( $counts[ KEPT ]['rows'] ? 'warning' : 'good', __( 'Undone', 'openplug-replace' ), $ask . ' ' . ( $counts[ KEPT ]['rows'] ? esc_html__( 'Some were changed by somebody after the replacement, and stay as they are: they are below.', 'openplug-replace' ) : esc_html__( 'Everything is as it was before.', 'openplug-replace' ) ), $facts );
	}
}

/**
 * How many rows each place has.
 *
 * @param string $id Run.
 * @return int[]
 */
function count_places( $id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT place, COUNT(*) AS many FROM %i WHERE run = %s GROUP BY place ORDER BY MIN( id )', rows_table(), $id ) ); // phpcs:ignore WordPress.DB -- Our table.
	return array_map( 'intval', (array) wp_list_pluck( (array) $rows, 'many', 'place' ) );
}

/**
 * Rows of a run, one page of them.
 *
 * @param string $id    Run.
 * @param string $place Place, or empty for all.
 * @param int    $page  Page.
 * @param int    $many  How many.
 * @return object[]
 */
function read_rows( $id, $place = '', $page = 1, $many = SHOWN ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB -- Our table.
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run = %s AND ( %s = \'\' OR place = %s ) ORDER BY id LIMIT %d OFFSET %d', rows_table(), $id, $place, $place, $many, ( $page - 1 ) * $many ) );
}

/**
 * The first changes of a row: before, old, new and after.
 *
 * @param object $row Row.
 * @param array  $ask See start_search().
 * @return array[]
 */
function samples( $row, array $ask ) {
	global $wpdb;
	if ( null !== $row->before_value ) {
		$value = $row->before_value;
	} else {
		$target = in_array( (int) $row->state, array( FOUND, LEFT ), true ) ? target( $row ) : null;
		$value  = $target ? $wpdb->get_var( "SELECT {$target[1]} FROM {$target[0]} WHERE {$target[2]}" ) : null; // phpcs:ignore WordPress.DB -- Made by target().
	}
	$swapper = new Swapper( $ask );
	try {
		$swapper->swap( (string) $value );
	} catch ( Unsafe $error ) {
		return array();
	}
	return $swapper->samples;
}

/**
 * Where a row is, for people.
 *
 * @param object $row Row.
 * @return string[] Name, what it is, and the address where it can be opened, if there is one.
 */
function where_is( $row ) {
	global $wpdb;
	$key    = json_decode( $row->row_key, true );
	$key    = is_array( $key ) ? $key : array();
	$id     = (string) reset( $key );
	$titled = static function ( $post, $what ) use ( $id ) {
		$title = $post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';
		$type  = $post ? get_post_type_object( $post->post_type ) : null;
		return array( '' !== $title ? $title : '#' . ( $post ? $post->ID : $id ), ( $type ? $type->labels->singular_name : ( $post ? $post->post_type : '' ) ) . ', ' . $what, $post ? (string) get_edit_post_link( $post->ID, 'raw' ) : '' );
	};
	$parts = array(
		'post_title'   => __( 'title', 'openplug-replace' ),
		'post_content' => __( 'text', 'openplug-replace' ),
		'post_excerpt' => __( 'excerpt', 'openplug-replace' ),
		'guid'         => __( 'identifier', 'openplug-replace' ),
	);
	/* translators: %s: name of a custom field. */
	$field = __( 'field %s', 'openplug-replace' );
	switch ( $row->source ) {
		case $wpdb->posts:
			return $titled( get_post( (int) $id ), $parts[ $row->field ] );
		case $wpdb->postmeta:
			$meta = get_metadata_by_mid( 'post', (int) $id );
			return $meta ? $titled( get_post( (int) $meta->post_id ), sprintf( $field, $meta->meta_key ) ) : array( '#' . $id, __( 'Custom field', 'openplug-replace' ), '' );
		case $wpdb->terms:
		case $wpdb->term_taxonomy:
		case $wpdb->termmeta:
			$meta = $wpdb->termmeta === $row->source ? get_metadata_by_mid( 'term', (int) $id ) : null;
			$term = $wpdb->term_taxonomy === $row->source ? get_term_by( 'term_taxonomy_id', (int) $id ) : get_term( $meta ? (int) $meta->term_id : (int) $id );
			$tax  = $term instanceof \WP_Term ? get_taxonomy( $term->taxonomy ) : null;
			return $tax ? array( $term->name, $tax->labels->singular_name . ( $meta ? ', ' . sprintf( $field, $meta->meta_key ) : '' ), (string) get_edit_term_link( $term ) ) : array( '#' . $id, __( 'Category', 'openplug-replace' ), '' );
		case $wpdb->options:
			$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_id = %d", $id ) ); // phpcs:ignore WordPress.DB -- By its number.
			return array( $name, 0 === strpos( $name, 'widget_' ) ? __( 'Widgets', 'openplug-replace' ) : __( 'Setting', 'openplug-replace' ), '' );
		case $wpdb->comments:
			$comment = get_comment( (int) $id );
			/* translators: %s: name of who wrote a comment. */
			return array( $comment ? sprintf( __( 'Comment by %s', 'openplug-replace' ), $comment->comment_author ) : '#' . $id, __( 'Comment', 'openplug-replace' ), $comment ? (string) get_edit_comment_link( $comment ) : '' );
		case $wpdb->users:
		case $wpdb->usermeta:
			$meta = $wpdb->usermeta === $row->source ? get_metadata_by_mid( 'user', (int) $id ) : null;
			$user = get_userdata( $meta ? (int) $meta->user_id : (int) $id );
			return $user ? array( $user->display_name, __( 'Profile', 'openplug-replace' ) . ', ' . ( $meta ? $meta->meta_key : $row->field ), (string) get_edit_user_link( $user->ID ) ) : array( '#' . $id, __( 'Profile', 'openplug-replace' ), '' );
	}
	/* translators: 1: name of a table, 2: name of a column. */
	return array( '#' . implode( ', ', $key ), sprintf( __( 'Table %1$s, %2$s', 'openplug-replace' ), $row->source, $row->field ), '' );
}

/**
 * Prints the rows.
 *
 * @param string   $id   Run.
 * @param array    $run  Run.
 * @param object[] $rows Rows.
 * @param bool     $open Whether they can still be chosen.
 */
function render_rows( $id, array $run, array $rows, $open ) {
	$words = array(
		CHANGED => array( 'good', __( 'Replaced', 'openplug-replace' ) ),
		SKIPPED => array( 'warning', __( 'Not changed', 'openplug-replace' ) ),
		BACK    => array( 'off', __( 'Put back', 'openplug-replace' ) ),
		KEPT    => array( 'warning', __( 'Not put back', 'openplug-replace' ) ),
	);
	settings()->open_form( 'openplug_replace_pick' );
	echo '<input type="hidden" name="run" value="' . esc_attr( $id ) . '"><ul class="openplug-replace-rows" data-openplug-picks="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-failed="' . esc_attr__( 'Not saved. Check the connection and try again.', 'openplug-replace' ) . '">';
	$ticks = false;
	foreach ( $rows as $row ) {
		$state = (int) $row->state;
		$where = where_is( $row );
		$pick  = $open && in_array( $state, array( FOUND, LEFT ), true );
		$title = '<strong>' . esc_html( cut( $where[0], 90 ) ) . '</strong>';
		$ticks = $ticks || $pick;
		echo '<li>';
		if ( $pick ) {
			echo '<input type="hidden" name="shown[]" value="' . (int) $row->id . '"><label><input type="checkbox" name="picked[]" value="' . (int) $row->id . '"' . checked( FOUND, $state, false ) . '> ' . $title . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		} else {
			echo $title; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		}
		echo ' <span class="openplug-from">' . esc_html( trim( $where[1], ', ' ) ) . '</span>';
		if ( isset( $words[ $state ] ) ) {
			echo ' <span class="openplug-mood openplug-' . esc_attr( $words[ $state ][0] ) . '">' . esc_html( $words[ $state ][1] ) . '</span>';
		}
		if ( '' !== $where[2] ) {
			echo ' <a href="' . esc_url( $where[2] ) . '" target="_blank">' . esc_html__( 'Open', 'openplug-replace' ) . '<span class="screen-reader-text"> ' . esc_html__( '(in a new tab)', 'openplug-replace' ) . '</span></a>';
		}
		if ( '' !== $row->note ) {
			echo '<p>' . esc_html( $row->note ) . '</p>';
		}
		$samples = samples( $row, $run['ask'] );
		foreach ( $samples as $sample ) {
			echo '<p class="openplug-replace-sample">' . esc_html( $sample[0] ) . '<del>' . esc_html( $sample[1] ) . '</del>' . ( '' !== $sample[2] ? '<ins>' . esc_html( $sample[2] ) . '</ins>' : '' ) . esc_html( $sample[3] ) . '</p>';
		}
		if ( $samples && $row->amount > count( $samples ) ) {
			/* translators: %s: number of times. */
			echo '<p class="description">' . esc_html( sprintf( _n( 'and %s more time here', 'and %s more times here', $row->amount - count( $samples ), 'openplug-replace' ), number_format_i18n( $row->amount - count( $samples ) ) ) ) . '</p>';
		}
		echo '</li>';
	}
	echo '</ul>';
	if ( $ticks ) {
		echo '<p class="hide-if-js"><button type="submit" class="button">' . esc_html__( 'Save the ticks of this page', 'openplug-replace' ) . '</button></p>';
	}
	echo '</form>';
}
