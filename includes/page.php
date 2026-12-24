<?php
/**
 * The page of the plugin: the search, what was replaced before, and the settings.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_page' );

/**
 * Loads the scripts and the style of our page.
 */
function enqueue_page() {
	if ( ! settings()->is_here() ) {
		return;
	}
	wp_enqueue_style( 'openplug-replace', plugins_url( 'assets/replace.css', __DIR__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-replace-progress', plugins_url( 'includes/progress.js', __DIR__ ), array(), VERSION, true );
	wp_enqueue_script( 'openplug-replace', plugins_url( 'assets/replace.js', __DIR__ ), array(), VERSION, true );
}

/**
 * Describes the page.
 *
 * @return array
 */
function settings_page() {
	return array(
		'name'     => 'OPReplace',
		'title'    => __( 'Replace', 'openplug-replace' ),
		'menu'     => __( 'Replace', 'openplug-replace' ),
		'intro'    => esc_html__( 'Finds a text or an address everywhere on the site and replaces it. First you see what would change.', 'openplug-replace' ),
		'overview' => __NAMESPACE__ . '\\overview',
		'tabs'     => array(
			'replace'  => array(
				'title'  => __( 'Replace', 'openplug-replace' ),
				'render' => __NAMESPACE__ . '\\render_replace',
			),
			'history'  => array(
				'title'  => __( 'History', 'openplug-replace' ),
				'render' => __NAMESPACE__ . '\\render_history',
			),
			'settings' => array(
				'title'    => __( 'Settings', 'openplug-replace' ),
				'sections' => array(
					array(
						'title'  => __( 'Undo', 'openplug-replace' ),
						'text'   => __( 'Before each change, the old value is kept in the database.', 'openplug-replace' ),
						'fields' => array(
							'keep' => array(
								'type'    => 'radio',
								'label'   => __( 'How long you can undo', 'openplug-replace' ),
								'options' => array(
									'7'  => __( '7 days', 'openplug-replace' ),
									'30' => __( '30 days', 'openplug-replace' ),
									'90' => __( '90 days', 'openplug-replace' ),
									'0'  => array( __( 'Always', 'openplug-replace' ), __( 'The database grows with each replacement.', 'openplug-replace' ) ),
								),
							),
						),
					),
				),
			),
		),
	);
}

/**
 * What was asked, in words.
 *
 * @param array $ask See start_search().
 * @return string
 */
function in_words( array $ask ) {
	/* translators: 1: a text, 2: what takes its place. */
	return '' === $ask['replace'] ? sprintf( __( 'Delete “%s”', 'openplug-replace' ), $ask['find'] ) : sprintf( __( '“%1$s” becomes “%2$s”', 'openplug-replace' ), $ask['find'], $ask['replace'] );
}

/**
 * The beginning of a text, with its signs of HTML if it has any.
 *
 * @param string $text Text.
 * @param int    $most Letters.
 * @return string
 */
function cut( $text, $most ) {
	return mb_strlen( $text ) > $most ? mb_substr( $text, 0, $most ) . '…' : $text;
}

/**
 * How things are, for Home and for our page.
 *
 * @return array
 */
function overview() {
	$runs = runs();
	$todo = array();
	foreach ( $runs as $id => $run ) {
		if ( 'stopped' === $run['state'] ) {
			$todo[] = array(
				'state'  => 'warning',
				'title'  => __( 'A replacement was stopped halfway', 'openplug-replace' ),
				'text'   => in_words( $run['ask'] ),
				'url'    => run_url( $id ),
				'button' => __( 'Go on or undo', 'openplug-replace' ),
			);
		}
	}
	$done = count( wp_list_filter( $runs, array( 'state' => 'done' ) ) );
	return array(
		'state'  => $todo ? 'warning' : 'good',
		'title'  => $todo ? $todo[0]['title'] : ( job() ? __( 'At work', 'openplug-replace' ) : __( 'Ready to use', 'openplug-replace' ) ),
		'text'   => $todo ? $todo[0]['text'] : __( 'Write a text and what takes its place. Nothing changes until you have seen it.', 'openplug-replace' ),
		'number' => $done ? number_format_i18n( $done ) : '',
		'label'  => _n( 'replacement that can be undone', 'replacements that can be undone', $done, 'openplug-replace' ),
		'todo'   => $todo,
	);
}

/**
 * Address of what a search has found.
 *
 * @param string $id   Run.
 * @param array  $more Other arguments.
 * @return string
 */
function run_url( $id, array $more = array() ) {
	return settings()->url( 'replace', array( 'run' => $id ) + $more );
}

/**
 * Prints the first tab: the form, the work in progress, or what was found.
 */
function render_replace() {
	if ( ! may_replace() ) {
		settings()->status( 'off', __( 'Not for your role', 'openplug-replace' ), esc_html__( 'This tool writes everywhere, scripts included. It takes an administrator who may write HTML without limits: on a network, only who runs it.', 'openplug-replace' ) );
		return;
	}
	$runs = runs();
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only chooses what to show, among what we have.
	$id = isset( $_GET['run'] ) && is_string( $_GET['run'] ) ? $_GET['run'] : '';
	// phpcs:enable
	if ( job() ) {
		render_work( job() );
		return;
	}
	if ( isset( $runs[ $id ] ) ) {
		render_results( $id, $runs[ $id ] );
		return;
	}
	settings()->todo( overview()['todo'] );
	render_form();
}

/**
 * Prints the work in progress.
 *
 * @param array $job Work.
 */
function render_work( array $job ) {
	$titles = array(
		'search'  => __( 'Looking everywhere…', 'openplug-replace' ),
		'replace' => __( 'Replacing…', 'openplug-replace' ),
		'undo'    => __( 'Putting everything back…', 'openplug-replace' ),
	);
	$run  = runs()[ $job['run'] ];
	$now  = progress( $job );
	$data = array(
		'url'     => admin_url( 'admin-ajax.php' ),
		'action'  => 'openplug_replace_step',
		'nonce'   => wp_create_nonce( 'openplug_replace_step' ),
		'back'    => run_url( $job['run'] ),
		'button'  => '#openplug-replace-none', // There is none: it starts by itself.
		'stopped' => __( 'The server does not answer. The work goes on in the background: load the page again in a minute.', 'openplug-replace' ),
	);
	settings()->open_panel( $titles[ $job['phase'] ], esc_html( cut( in_words( $run['ask'] ), 300 ) . '. ' . __( 'You can close this page: it goes on.', 'openplug-replace' ) ) );
	echo '<div class="openplug-body"><div data-openplug-job="' . esc_attr( wp_json_encode( $data ) ) . '"><progress max="100" value="' . (int) $now['progress'] . '"></progress><p role="status">' . esc_html( $now['message'] ) . '</p></div>';
	settings()->open_form( 'openplug_replace_stop' );
	if ( 'search' === $job['phase'] ) {
		submit_button( __( 'Stop looking', 'openplug-replace' ), 'secondary', 'submit', false );
	} else {
		echo '<button type="submit" class="button" data-openplug-confirm="' . esc_attr__( 'What is already done stays, and the rest does not change. You can go on or undo later.', 'openplug-replace' ) . '" data-openplug-yes="' . esc_attr__( 'Stop here', 'openplug-replace' ) . '">' . esc_html__( 'Stop', 'openplug-replace' ) . '</button>';
	}
	echo '</form></div>';
	settings()->close_panel();
}

/**
 * What the form starts from: what was sent and refused, a search made before, an example, or nothing.
 *
 * @return array See start_search().
 */
function first_ask() {
	$empty  = array(
		'find'     => '',
		'replace'  => '',
		'capitals' => 1,
		'words'    => 0,
		'regex'    => 0,
		'places'   => array_keys( wp_list_filter( places(), array( 'on' => true ) ) ),
	);
	$memory = 'openplug_replace_typed_' . get_current_user_id();
	$typed  = get_transient( $memory );
	if ( is_array( $typed ) ) {
		delete_transient( $memory );
		return $typed + $empty;
	}
	$runs = runs();
	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only fills the form.
	$again = isset( $_GET['again'] ) && is_string( $_GET['again'] ) ? $_GET['again'] : '';
	$https = isset( $_GET['https'] );
	// phpcs:enable
	if ( isset( $runs[ $again ] ) ) {
		return $runs[ $again ]['ask'] + $empty;
	}
	if ( $https ) {
		$empty['find']    = 'http://' . site_host() . '/';
		$empty['replace'] = 'https://' . site_host() . '/';
	}
	return $empty;
}

/**
 * Name of the site on the web, with its port.
 *
 * @return string
 */
function site_host() {
	return (string) preg_replace( '~^https?://([^/]+).*$~', '$1', home_url() );
}

/**
 * Prints the form.
 */
function render_form() {
	$ask    = first_ask();
	$groups = array( array(), array() );
	foreach ( places() as $name => $place ) {
		$groups[ 0 === strpos( $name, 'table:' ) || 'guid' === $name ? 1 : 0 ][ $name ] = $place;
	}
	$tick = static function ( $name, $place ) use ( $ask ) {
		echo '<label class="openplug-replace-place"><input type="checkbox" name="places[]" value="' . esc_attr( $name ) . '"' . checked( in_array( (string) $name, $ask['places'], true ), true, false ) . '> <span>' . esc_html( $place['label'] ) . ( '' !== $place['text'] ? '<br><span class="description">' . esc_html( $place['text'] ) . '</span>' : '' ) . '</span></label>';
	};
	settings()->open_panel( __( 'What to replace', 'openplug-replace' ), esc_html__( 'The search changes nothing. You choose what to replace after you have seen it.', 'openplug-replace' ) );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_replace_search' );
	echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="openplug-find">' . esc_html__( 'Find', 'openplug-replace' ) . '</label></th><td><textarea id="openplug-find" name="find" rows="1" class="large-text" required maxlength="5000">' . esc_textarea( $ask['find'] ) . '</textarea><p class="description">' . esc_html__( 'A word, a sentence, a phone number, an address of a page or of a site.', 'openplug-replace' ) . ( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) ? ' <a href="' . esc_url( settings()->url( 'replace', array( 'https' => 1 ) ) ) . '">' . esc_html__( 'Find addresses of this site still with http://', 'openplug-replace' ) . '</a>' : '' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="openplug-with">' . esc_html__( 'Replace with', 'openplug-replace' ) . '</label></th><td><textarea id="openplug-with" name="replace" rows="1" class="large-text" maxlength="5000">' . esc_textarea( $ask['replace'] ) . '</textarea><p class="description">' . esc_html__( 'Empty: what you look for is deleted.', 'openplug-replace' ) . '</p></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'What counts as the same', 'openplug-replace' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'What counts as the same', 'openplug-replace' ) . '</legend>';
	echo '<label><input type="checkbox" name="capitals" value="1"' . checked( ! empty( $ask['capitals'] ), true, false ) . '> ' . esc_html__( 'Only with the same capital letters', 'openplug-replace' ) . '</label><br>';
	echo '<label><input type="checkbox" name="words" value="1"' . checked( ! empty( $ask['words'] ), true, false ) . '> ' . esc_html__( 'Only whole words: “art” is not found in “party”', 'openplug-replace' ) . '</label></fieldset></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Where', 'openplug-replace' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Where', 'openplug-replace' ) . '</legend>';
	array_map( $tick, array_keys( $groups[0] ), $groups[0] );
	echo '</fieldset></td></tr></table>';
	$bad = unreadable_tables();
	echo '<details class="openplug-more"' . ( ! empty( $ask['regex'] ) || array_intersect( $ask['places'], array_map( 'strval', array_keys( $groups[1] ) ) ) ? ' open' : '' ) . '><summary>' . esc_html__( 'Advanced: tables of plugins, regular expressions', 'openplug-replace' ) . '</summary><fieldset><legend class="screen-reader-text">' . esc_html__( 'Other tables', 'openplug-replace' ) . '</legend>';
	array_map( $tick, array_keys( $groups[1] ), $groups[1] );
	echo '</fieldset>';
	if ( $bad ) {
		/* translators: %s: names of tables. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Not searched, because nothing tells their rows apart: %s.', 'openplug-replace' ), implode( ', ', $bad ) ) ) . '</p>';
	}
	echo '<p><label><input type="checkbox" name="regex" value="1"' . checked( ! empty( $ask['regex'] ), true, false ) . '> ' . esc_html__( 'It is a regular expression. Write it without signs at the ends; $1 is its first group', 'openplug-replace' ) . '</label></p></details>';
	submit_button( __( 'Look for it', 'openplug-replace' ) );
	echo '</form></div>';
	settings()->close_panel();
	settings()->open_panel( __( 'What is never touched', 'openplug-replace' ), '', true );
	echo '<div class="openplug-body"><ul class="ul-disc"><li>' . esc_html__( 'The address of the site: change it in Settings, General, when the new one is ready.', 'openplug-replace' ) . '</li><li>' . esc_html__( 'Logins, passwords, emails and permissions of the users.', 'openplug-replace' ) . '</li><li>' . esc_html__( 'Addresses of pages and names of files: links to them would stop working.', 'openplug-replace' ) . '</li><li>' . esc_html__( 'Which plugins and theme are on, and what is in the files of the server.', 'openplug-replace' ) . '</li><li>' . esc_html__( 'Older versions of the pages (revisions).', 'openplug-replace' ) . '</li></ul></div>';
	settings()->close_panel( true );
}

/**
 * Prints what was replaced before.
 */
function render_history() {
	$runs = array_filter(
		runs(),
		static function ( $run ) {
			return ! in_array( $run['state'], array( 'searching', 'found' ), true );
		}
	);
	if ( ! $runs || ! may_replace() ) {
		settings()->nothing( __( 'Nothing replaced yet', 'openplug-replace' ), __( 'Each replacement will be here, with a button to undo it.', 'openplug-replace' ), settings()->url( 'replace' ), __( 'Look for a text', 'openplug-replace' ) );
		return;
	}
	$states = array(
		'replacing' => array( 'warning', __( 'Going on', 'openplug-replace' ) ),
		'undoing'   => array( 'warning', __( 'Being undone', 'openplug-replace' ) ),
		'stopped'   => array( 'warning', __( 'Stopped halfway', 'openplug-replace' ) ),
		'done'      => array( 'good', __( 'Done', 'openplug-replace' ) ),
		'undone'    => array( 'off', __( 'Undone', 'openplug-replace' ) ),
	);
	settings()->open_panel( __( 'What was replaced', 'openplug-replace' ), esc_html__( 'Open one to see each change, or to undo it.', 'openplug-replace' ) );
	echo '<div class="openplug-body"><ul class="openplug-records">';
	foreach ( $runs as $id => $run ) {
		$user = get_userdata( $run['user'] );
		$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $run['time'] );
		echo '<li><div><strong><a href="' . esc_url( run_url( $id ) ) . '">' . esc_html( cut( in_words( $run['ask'] ), 160 ) ) . '</a></strong> <span class="openplug-mood openplug-' . esc_attr( $states[ $run['state'] ][0] ) . '">' . esc_html( $states[ $run['state'] ][1] ) . '</span><p>';
		/* translators: %s: number of places. */
		echo esc_html( sprintf( _n( 'Changed in %s place.', 'Changed in %s places.', $run['changed'], 'openplug-replace' ), number_format_i18n( $run['changed'] ) ) );
		/* translators: 1: date and time, 2: name of a person. */
		echo ' <span class="openplug-from">' . esc_html( $user ? sprintf( __( '%1$s, by %2$s', 'openplug-replace' ), $when, $user->display_name ) : $when ) . '</span></p></div></li>';
	}
	echo '</ul></div>';
	settings()->close_panel();
}
