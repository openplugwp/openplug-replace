<?php
/**
 * What an AI, or any other program, can do with the plugin. How it is reached is in actions.php.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

/**
 * The actions of this plugin, besides those every plugin has.
 *
 * @return array[]
 */
function actions() {
	$places = array();
	foreach ( places() as $name => $place ) {
		if ( 0 !== strpos( $name, 'table:' ) ) {
			$places[] = $name . ' = ' . $place['label'] . ( $place['on'] ? ' (looked in if you do not say)' : '' );
		}
	}
	$run = array(
		'type'        => 'string',
		'description' => 'Which one, from search or list-replacements.',
	);
	return array(
		'search'            => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Look for a text everywhere', 'openplug-replace' ),
			'description' => 'Finds a text or an address in the whole database, to replace it. It changes nothing on the site. It works some seconds each time: while state is "searching", repeat it with only "run". Then read some results with get-matches, leave out what is wrong with choose-matches, and use replace. Read them really: a short word is often part of others, and then "whole_words" helps. A new search takes the place of the one before, if it was not replaced.',
			'kind'        => 'change',
			'input'       => array(
				'run'         => array( 'description' => 'To go on with a search already started. Without the other fields.' ) + $run,
				'find'        => array(
					'type'        => 'string',
					'maxLength'   => 5000,
					'description' => 'What to look for, as people read it. It is found also where it is written with the signs of HTML or JSON, and in the lists of PHP.',
				),
				'replace'     => array(
					'type'        => 'string',
					'maxLength'   => 5000,
					'description' => 'What takes its place. An empty text deletes it: only if the person asks.',
				),
				'any_capitals' => array(
					'type'        => 'boolean',
					'description' => 'true: finds it also with other capital letters. What takes its place is written as you sent it.',
				),
				'whole_words' => array(
					'type'        => 'boolean',
					'description' => 'true: only whole words.',
				),
				'regex'       => array(
					'type'        => 'boolean',
					'description' => 'true: "find" is a regular expression of PHP, without signs at the ends. $1 is its first group.',
				),
				'places'      => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => 'Where to look: ' . implode( '; ', $places ) . '. For a table of a plugin, table: and its name; list-replacements says which there are.',
				),
			),
			'returns'     => 'run, state (searching or found), progress, and when found: times, spots, by_place (place, name, spots), and unread (tables that could not be read whole).',
			'example'     => array(
				'find'    => '02 1234567',
				'replace' => '02 7654321',
			),
			'run'         => __NAMESPACE__ . '\\act_search',
		),
		'get-matches'       => array(
			'label'       => __( 'What was found, before and after', 'openplug-replace' ),
			'description' => 'Each spot of a search or of a replacement, with the words around, what is there and what takes its place.',
			'input'       => array(
				'run'   => $run,
				'place' => array(
					'type'        => 'string',
					'description' => 'Only one place, such as content.',
				),
				'page'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => '50 for each page.',
				),
			),
			'required'    => array( 'run' ),
			'returns'     => 'more, and matches: id, name, what, page (where a person can open it), times, state (to_replace, left_out, replaced, not_changed, put_back or not_put_back), note, and samples: before, old, new, after.',
			'run'         => __NAMESPACE__ . '\\act_matches',
		),
		'choose-matches'    => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Leave something out of a replacement', 'openplug-replace' ),
			'description' => 'Says which spots found are left as they are, or takes them again. Before replace.',
			'kind'        => 'change',
			'input'       => array(
				'run'   => $run,
				'ids'   => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'maxItems'    => 1000,
					'description' => 'Spots, from get-matches.',
				),
				'place' => array(
					'type'        => 'string',
					'description' => 'Instead of ids: all those of a place.',
				),
				'take'  => array(
					'type'        => 'boolean',
					'description' => 'false: they are left out. true: they are taken again.',
				),
			),
			'required'    => array( 'run', 'take' ),
			'returns'     => 'changed (how many), to_replace (how many are left).',
			'run'         => __NAMESPACE__ . '\\act_choose',
		),
		'replace'           => array(
			'label'       => __( 'Replace what was found', 'openplug-replace' ),
			'told'        => __( 'Text replaced', 'openplug-replace' ),
			'description' => 'Replaces the text in all the spots of a search that were not left out. Show the person some of them first. It works some seconds each time: while state is "replacing", repeat it. The values of before are kept, and undo-replacement puts them back.',
			'kind'        => 'delete',
			'warning'     => static function ( $input ) {
				$runs = runs();
				if ( ! may_replace() || ! isset( $runs[ $input['run'] ] ) ) {
					return no_run();
				}
				$todo = count_rows( $input['run'] )[ FOUND ];
				$days = (int) settings()->get( 'keep' );
				return sprintf( '%1$s. Times: %2$d, in %3$d spots of the site. It can be undone%4$s. For a big change, a backup first is a good idea.', in_words( $runs[ $input['run'] ]['ask'] ), $todo['texts'], $todo['rows'], $days ? " for $days days" : '' );
			},
			'input'       => array( 'run' => $run ),
			'required'    => array( 'run' ),
			'returns'     => 'state (replacing or done), progress, replaced, not_changed (get-matches says why), and undo.',
			'run'         => __NAMESPACE__ . '\\act_replace',
		),
		'undo-replacement'  => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Undo a replacement', 'openplug-replace' ),
			'description' => 'Puts back what was there before a replacement. What somebody has changed since stays as it is. It works some seconds each time: while state is "undoing", repeat it.',
			'kind'        => 'change',
			'input'       => array( 'run' => $run ),
			'required'    => array( 'run' ),
			'returns'     => 'state (undoing or undone), progress, put_back, not_put_back.',
			'run'         => __NAMESPACE__ . '\\act_undo',
		),
		'list-replacements' => array(
			'label'       => __( 'What was replaced', 'openplug-replace' ),
			'description' => 'The searches and replacements still kept, the newest first, and the places where a text can be looked for.',
			'returns'     => 'replacements: run, what, state, when, changed; places: place, name; not_searchable (tables whose rows can\'t be told apart).',
			'run'         => __NAMESPACE__ . '\\act_list',
		),
		'stop-replacement'  => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Stop the work in progress', 'openplug-replace' ),
			'description' => 'Stops a search or a replacement. What is already replaced stays so, and can be undone.',
			'kind'        => 'change',
			'returns'     => 'done.',
			'run'         => static function () {
				if ( ! may_replace() ) {
					return no_run();
				}
				stop();
				return array( 'done' => true );
			},
		),
	);
}

/**
 * The answer when there is no such run, or who asks may not use it.
 *
 * @return \WP_Error
 */
function no_run() {
	return may_replace()
		? new \WP_Error( 'openplug_no_run', 'There is no search or replacement with this name: it may have been forgotten. list-replacements says which there are. Nothing has changed.', array( 'status' => 404 ) )
		: new \WP_Error( 'openplug_not_allowed', 'It takes an administrator who may write HTML without limits (unfiltered_html). Nothing has changed.', array( 'status' => 403 ) );
}

/**
 * Works for some seconds, and says how far it is.
 *
 * @param string $id Run.
 * @return array
 */
function work_on( $id ) {
	$end = microtime( true ) + 20;
	$job = job();
	while ( $job && $job['run'] === $id && microtime( true ) < $end ) {
		$seen = $job['touched'];
		$job  = step( 8 );
		if ( $job && $job['touched'] === $seen ) {
			sleep( 1 ); // Another request is at it.
		}
	}
	$runs = runs();
	return array(
		'run'      => $id,
		'state'    => isset( $runs[ $id ] ) ? $runs[ $id ]['state'] : 'stopped',
		'progress' => $job && $job['run'] === $id ? progress( $job )['progress'] : 100,
	);
}

/**
 * Action: looks for a text.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_search( array $input ) {
	if ( ! may_replace() ) {
		return no_run();
	}
	if ( isset( $input['run'] ) ) {
		$id = $input['run'];
		if ( ! isset( runs()[ $id ] ) ) {
			return no_run();
		}
	} else {
		if ( ! isset( $input['find'], $input['replace'] ) ) {
			return new \WP_Error( 'openplug_ask', 'Send both "find" and "replace". Nothing has changed.', array( 'status' => 400 ) );
		}
		$places = isset( $input['places'] ) ? $input['places'] : array_keys( wp_list_filter( places(), array( 'on' => true ) ) );
		$wrong  = array_diff( $places, array_map( 'strval', array_keys( places() ) ) );
		if ( $wrong ) {
			return new \WP_Error( 'openplug_places', sprintf( 'There are no such places: %s. list-replacements says which there are.', implode( ', ', $wrong ) ), array( 'status' => 400 ) );
		}
		$id = start_search(
			array(
				'find'     => $input['find'],
				'replace'  => $input['replace'],
				'capitals' => empty( $input['any_capitals'] ) ? 1 : 0,
				'words'    => empty( $input['whole_words'] ) ? 0 : 1,
				'regex'    => empty( $input['regex'] ) ? 0 : 1,
				'places'   => $places,
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
	}
	$now = work_on( $id );
	if ( 'searching' === $now['state'] ) {
		return $now;
	}
	$todo  = count_rows( $id )[ FOUND ];
	$names = places();
	$by    = array();
	foreach ( count_places( $id ) as $place => $many ) {
		$by[] = array(
			'place' => $place,
			'name'  => isset( $names[ $place ] ) ? $names[ $place ]['label'] : $place,
			'spots' => $many,
		);
	}
	$run = runs()[ $id ];
	return $now + array(
		'times'    => $todo['texts'],
		'spots'    => $todo['rows'],
		'by_place' => $by,
		'unread'   => isset( $run['unread'] ) ? $run['unread'] : array(),
	);
}

/**
 * Action: what was found.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_matches( array $input ) {
	$runs = runs();
	if ( ! may_replace() || ! isset( $runs[ $input['run'] ] ) ) {
		return no_run();
	}
	$states  = array(
		FOUND   => 'to_replace',
		LEFT    => 'left_out',
		CHANGED => 'replaced',
		SKIPPED => 'not_changed',
		BACK    => 'put_back',
		KEPT    => 'not_put_back',
	);
	$rows    = read_rows( $input['run'], isset( $input['place'] ) ? $input['place'] : '', isset( $input['page'] ) ? $input['page'] : 1, SHOWN );
	$matches = array();
	foreach ( $rows as $row ) {
		$where     = where_is( $row );
		$samples   = array_map(
			static function ( $sample ) {
				return array_combine( array( 'before', 'old', 'new', 'after' ), $sample );
			},
			samples( $row, $runs[ $input['run'] ]['ask'] )
		);
		$matches[] = array(
			'id'      => (int) $row->id,
			'name'    => $where[0],
			'what'    => $where[1],
			'page'    => $where[2],
			'times'   => (int) $row->amount,
			'state'   => $states[ (int) $row->state ],
			'note'    => $row->note,
			'samples' => $samples,
		);
	}
	return array(
		'more'    => count( $rows ) === SHOWN,
		'matches' => $matches,
	);
}

/**
 * Action: leaves something out, or takes it again.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_choose( array $input ) {
	if ( ! may_replace() || ! isset( runs()[ $input['run'] ] ) ) {
		return no_run();
	}
	if ( job() ) {
		return is_busy();
	}
	if ( empty( $input['ids'] ) && empty( $input['place'] ) ) {
		return new \WP_Error( 'openplug_which', 'Say which: "ids" or "place". Nothing has changed.', array( 'status' => 400 ) );
	}
	return array(
		'changed'    => pick( $input['run'], isset( $input['ids'] ) ? $input['ids'] : array(), $input['take'], isset( $input['place'] ) ? $input['place'] : '' ),
		'to_replace' => count_rows( $input['run'] )[ FOUND ]['rows'],
	);
}

/**
 * Action: replaces.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_replace( array $input ) {
	$runs = runs();
	if ( ! may_replace() || ! isset( $runs[ $input['run'] ] ) ) {
		return no_run();
	}
	if ( ! in_array( $runs[ $input['run'] ]['state'], array( 'replacing', 'done' ), true ) ) {
		$done = start_replace( $input['run'] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
	}
	$now    = work_on( $input['run'] );
	$counts = count_rows( $input['run'] );
	return $now + array(
		'replaced'    => $counts[ CHANGED ]['rows'],
		'not_changed' => $counts[ SKIPPED ]['rows'],
		'undo'        => array(
			'action' => 'openplug-replace/undo-replacement',
			'input'  => array( 'run' => $input['run'] ),
		),
	);
}

/**
 * Action: undoes a replacement.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_undo( array $input ) {
	$runs = runs();
	if ( ! may_replace() || ! isset( $runs[ $input['run'] ] ) ) {
		return no_run();
	}
	if ( ! in_array( $runs[ $input['run'] ]['state'], array( 'undoing', 'undone' ), true ) ) {
		$done = start_undo( $input['run'] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
	}
	$now    = work_on( $input['run'] );
	$counts = count_rows( $input['run'] );
	return $now + array(
		'put_back'     => $counts[ BACK ]['rows'],
		'not_put_back' => $counts[ KEPT ]['rows'],
	);
}

/**
 * Action: what was replaced, and where one can look.
 *
 * @return array|\WP_Error
 */
function act_list() {
	if ( ! may_replace() ) {
		return no_run();
	}
	$list   = array();
	$places = array();
	foreach ( runs() as $id => $run ) {
		$list[] = array(
			'run'     => $id,
			'what'    => in_words( $run['ask'] ),
			'state'   => $run['state'],
			'when'    => wp_date( 'c', $run['time'] ),
			'changed' => $run['changed'],
		);
	}
	foreach ( places() as $name => $place ) {
		$places[] = array(
			'place' => $name,
			'name'  => $place['label'],
		);
	}
	return array(
		'replacements'   => $list,
		'places'         => $places,
		'not_searchable' => unreadable_tables(),
	);
}
