<?php
/**
 * Where a text can be: which tables and columns, in the words people use for them, and what is never touched.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

/**
 * Places to look in.
 *
 * Left out of all of them: passwords and sessions, names of files and addresses of pages, what decides which plugins and
 * theme are on, the words with which WordPress says what something is, what it makes again by itself, and the address of
 * the site.
 *
 * @return array[] By name: label, text, on (chosen in advance), and tables: each with name, columns and skip (SQL condition of the rows left out).
 */
function places() {
	global $wpdb;
	static $places = null;
	static $site   = null;
	if ( null !== $places && $wpdb->prefix === $site ) {
		return $places;
	}
	$site   = $wpdb->prefix;
	$fields = "'_edit_lock', '_edit_last', '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_wp_old_slug', '_wp_old_date', '_wp_page_template', '_wp_trash_meta_status', '_wp_trash_meta_time', '_thumbnail_id', '_menu_item_type', '_menu_item_object', '_menu_item_object_id', '_menu_item_menu_item_parent'";
	$no     = "post_type IN ( 'revision', 'customize_changeset', 'oembed_cache' ) OR post_status = 'auto-draft'";
	$places = array(
		'content'    => array(
			'label'  => __( 'Pages, posts and other content', 'openplug-replace' ),
			'text'   => __( 'Titles, texts and excerpts. Menus, templates and synced patterns too.', 'openplug-replace' ),
			'on'     => true,
			'tables' => array(
				array(
					'name'    => $wpdb->posts,
					'columns' => array( 'post_title', 'post_content' ),
					'skip'    => $no,
				),
				array(
					'name'    => $wpdb->posts,
					'columns' => array( 'post_excerpt' ),
					'skip'    => "$no OR post_type = 'acf-field'", // There it is the name of a custom field: with another, its values would not be found.
				),
			),
		),
		'fields'     => array(
			'label'  => __( 'Custom fields', 'openplug-replace' ),
			'text'   => __( 'What page builders, SEO plugins and others keep about each page.', 'openplug-replace' ),
			'on'     => true,
			'tables' => array(
				array(
					'name'    => $wpdb->postmeta,
					'columns' => array( 'meta_value' ),
					'skip'    => "meta_key IN ( $fields )",
				),
			),
		),
		'categories' => array(
			'label'  => __( 'Categories and tags', 'openplug-replace' ),
			'text'   => __( 'Names, descriptions and their fields.', 'openplug-replace' ),
			'on'     => true,
			'tables' => array(
				array(
					'name'    => $wpdb->terms,
					'columns' => array( 'name' ),
				),
				array(
					'name'    => $wpdb->term_taxonomy,
					'columns' => array( 'description' ),
				),
				array(
					'name'    => $wpdb->termmeta,
					'columns' => array( 'meta_value' ),
				),
			),
		),
		'settings'   => array(
			'label'  => __( 'Settings of the site, theme and plugins', 'openplug-replace' ),
			'text'   => __( 'Widgets and the name of the site are here too.', 'openplug-replace' ),
			'on'     => true,
			'tables' => array(
				array(
					'name'    => $wpdb->options,
					'columns' => array( 'option_value' ),
					'skip'    => "option_name IN ( 'siteurl', 'home', 'active_plugins', 'template', 'stylesheet', 'current_theme', 'cron', 'rewrite_rules', 'recently_activated', 'admin_email', 'new_admin_email', 'upload_path', 'upload_url_path', 'auth_key', 'auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'uninstall_plugins', '{$wpdb->prefix}user_roles', 'default_role', 'permalink_structure', 'category_base', 'tag_base', 'woocommerce_permalinks', 'sidebars_widgets', 'show_on_front', 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy', 'site_icon', 'WPLANG', 'timezone_string', 'blog_charset', 'html_type', 'db_version', 'initial_db_version' ) OR option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%' OR option_name LIKE 'openplug\\_replace%'",
				),
			),
		),
		'comments'   => array(
			'label'  => __( 'Comments', 'openplug-replace' ),
			'text'   => __( 'What visitors wrote, their names and addresses of their sites.', 'openplug-replace' ),
			'on'     => false,
			'tables' => array(
				array(
					'name'    => $wpdb->comments,
					'columns' => array( 'comment_content', 'comment_author', 'comment_author_url' ),
				),
				array(
					'name'    => $wpdb->commentmeta,
					'columns' => array( 'meta_value' ),
				),
			),
		),
	);
	if ( ! is_multisite() ) { // In a network people belong to all the sites.
		$places['people'] = array(
			'label'  => __( 'Profiles of the users', 'openplug-replace' ),
			'text'   => __( 'Names shown, sites and biographies. Never logins, emails and passwords.', 'openplug-replace' ),
			'on'     => false,
			'tables' => array(
				array(
					'name'    => $wpdb->users,
					'columns' => array( 'display_name', 'user_url' ),
				),
				array(
					'name'    => $wpdb->usermeta,
					'columns' => array( 'meta_value' ),
					'skip'    => "meta_key NOT IN ( 'nickname', 'first_name', 'last_name', 'description' )",
				),
			),
		);
	}
	$places['guid'] = array(
		'label'  => __( 'Identifiers of the posts (GUID)', 'openplug-replace' ),
		'text'   => __( 'They look like addresses, but nobody opens them. Only for a site that is not online yet: feed readers would show every post as new.', 'openplug-replace' ),
		'on'     => false,
		'tables' => array(
			array(
				'name'    => $wpdb->posts,
				'columns' => array( 'guid' ),
			),
		),
	);
	$known = array_merge( array_values( $wpdb->tables( 'all' ) ), array( rows_table() ) );
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) as $table ) { // phpcs:ignore WordPress.DB -- The list of the tables.
		if ( in_array( $table, $known, true ) || ! preg_match( '/^[A-Za-z0-9_$-]+$/D', $table ) || ( is_multisite() && is_main_site() && preg_match( '/^' . preg_quote( $wpdb->prefix, '/' ) . '\d+_/', $table ) ) ) {
			continue; // Of another site of the network.
		}
		$places[ 'table:' . $table ] = array(
			/* translators: %s: name of a table of the database. */
			'label'  => sprintf( __( 'Table %s', 'openplug-replace' ), $table ),
			'text'   => '',
			'on'     => false,
			'tables' => array(
				array(
					'name'    => $table,
					'columns' => null, // Every text. See describe().
				),
			),
		);
	}

	/**
	 * Filters where a text can be looked for.
	 *
	 * @param array[] $places Places, by name.
	 */
	$places = (array) apply_filters( 'openplug_replace_places', $places );
	return $places;
}

/**
 * What must be known to read a table: the columns that tell its rows apart, and those with a text.
 *
 * @param string $table Table.
 * @return array|null key, texts, exact and whole (whether what is written halfway goes back by itself). Null when it is not there, or its rows can't be told apart.
 */
function describe( $table ) {
	global $wpdb;
	static $known = array();
	if ( ! array_key_exists( $table, $known ) ) {
		$key    = array();
		$texts  = array();
		$exact  = array(); // Those where the database tells capitals apart, whatever is asked.
		$hidden = $wpdb->suppress_errors();
		foreach ( (array) $wpdb->get_results( 'SHOW FULL COLUMNS FROM ' . quoted( $table ) ) as $column ) { // phpcs:ignore WordPress.DB -- A name of the list, with its quotes.
			if ( 'PRI' === $column->Key ) {
				$key[] = $column->Field;
			} elseif ( preg_match( '/^(?:var)?char|text|^json/i', $column->Type ) && ! preg_match( '/VIRTUAL|STORED|PERSISTENT/i', $column->Extra ) ) {
				$texts[] = $column->Field;
				if ( ! preg_match( '/_ci$/', (string) $column->Collation ) ) {
					$exact[] = $column->Field;
				}
			}
		}
		$wpdb->suppress_errors( $hidden );
		$known[ $table ] = $key ? array(
			'key'   => $key,
			'texts' => $texts,
			'exact' => $exact,
			'whole' => 'innodb' === strtolower( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ) ), // phpcs:ignore WordPress.DB -- Asked once for each table.
		) : null;
	}
	return $known[ $table ];
}

/**
 * A name between the quotes of the database.
 *
 * @param string $name Table or column.
 * @return string
 */
function quoted( $name ) {
	return '`' . str_replace( '`', '``', $name ) . '`';
}

/**
 * The tables of some places, one after the other, as a job goes through them.
 *
 * @param string[] $names Places.
 * @return array[] Each with place, name, columns, key, exact and skip. Those that can't be read are left out.
 */
function tables_of( array $names ) {
	$tables = array();
	foreach ( array_intersect_key( places(), array_flip( $names ) ) as $place => $about ) {
		foreach ( $about['tables'] as $table ) {
			$has = describe( $table['name'] );
			if ( ! $has ) {
				continue;
			}
			$columns = null === $table['columns'] ? $has['texts'] : array_values( array_intersect( $table['columns'], $has['texts'] ) );
			if ( $columns ) {
				$tables[] = array(
					'place'   => $place,
					'name'    => $table['name'],
					'columns' => $columns,
					'key'     => $has['key'],
					'exact'   => $has['exact'],
					'skip'    => isset( $table['skip'] ) ? $table['skip'] : '',
				);
			}
		}
	}
	return $tables;
}

/**
 * Tables that can't be searched, because nothing tells their rows apart.
 *
 * @return string[]
 */
function unreadable_tables() {
	$bad = array();
	foreach ( places() as $name => $place ) {
		if ( 0 === strpos( $name, 'table:' ) && ! describe( $place['tables'][0]['name'] ) ) {
			$bad[] = $place['tables'][0]['name'];
		}
	}
	return $bad;
}
