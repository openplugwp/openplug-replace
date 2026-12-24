<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

/**
 * Plugins that replace texts in the database.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	return Move::same(
		array(
			'Better Search Replace' => array( 'better-search-replace/better-search-replace.php' ),
			'Search Regex' => array( 'search-regex/search-regex.php' ),
		),
		__( 'There is nothing to copy: what it replaced stays.', 'openplug-replace' )
	);
}
