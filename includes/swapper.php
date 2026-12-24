<?php
/**
 * Replaces a text inside a value, knowing how the value is made.
 *
 * WordPress and its plugins keep lists in three ways: written by PHP, where each text says how long it is; in JSON; and in
 * the comments of the blocks. In all of them only the texts change: never the names of the fields, the classes, the lengths.
 * Nothing is ever turned into an object of PHP.
 *
 * @package OpenPlug\Replace
 */

namespace OpenPlug\Replace;

defined( 'ABSPATH' ) || exit;

/**
 * A value that can't be changed with safety. The message says why.
 */
final class Unsafe extends \Exception {}

/**
 * One text to find and what takes its place.
 */
final class Swapper {

	/**
	 * How many were found since the last value.
	 *
	 * @var int
	 */
	public $count = 0;

	/**
	 * The first ones: before, old, new and after.
	 *
	 * @var string[][]
	 */
	public $samples = array();

	/**
	 * What to look for, as a regular expression.
	 *
	 * @var string
	 */
	private $pattern;

	/**
	 * What takes its place, for each way in which it can be written.
	 *
	 * @var string[]
	 */
	private $news;

	/**
	 * Whether the person wrote a regular expression.
	 *
	 * @var bool
	 */
	private $regex;

	/**
	 * Constructor.
	 *
	 * @param array $ask find, replace, capitals (whether they count), words (only whole ones) and regex.
	 */
	public function __construct( array $ask ) {
		$this->regex = ! empty( $ask['regex'] );
		$flags       = empty( $ask['capitals'] ) ? 'iu' : 'u';
		if ( $this->regex ) {
			$this->pattern = '~' . self::closed( $ask['find'] ) . '~' . $flags;
			$this->news    = array( $ask['replace'] );
			return;
		}
		$ways = self::ways( $ask['find'], $ask['replace'] );
		uksort(
			$ways,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a ); // The longest first: one can begin like another.
			}
		);
		$this->news = array_values( $ways );
		$any        = implode(
			'|',
			array_map(
				static function ( $text ) {
					return '(' . str_replace( "\n", '\r?\n', preg_quote( $text, '~' ) ) . ')'; // Older pages have both signs at the end of a line.
				},
				array_map( 'strval', array_keys( $ways ) )
			)
		);
		$this->pattern = empty( $ask['words'] ) ? "~$any~$flags" : "~(?<![\\p{L}\\p{N}_])(?:$any)(?![\\p{L}\\p{N}_])~$flags";
	}

	/**
	 * An expression that can stay between our signs.
	 *
	 * @param string $find Expression.
	 * @return string
	 */
	private static function closed( $find ) {
		return preg_replace( '/((?:^|[^\\\\])(?:\\\\\\\\)*)~/', '$1\\~', $find );
	}

	/**
	 * The ways in which a text can be written in a page: as it is, with the signs of HTML, with the slashes of a script.
	 *
	 * @param string $find    Text.
	 * @param string $replace What takes its place.
	 * @return string[] Way => what takes its place, written in the same way.
	 */
	public static function ways( $find, $replace ) {
		$html  = array(
			'&' => '&amp;',
			'<' => '&lt;',
			'>' => '&gt;',
		);
		$ways  = array( $find => $replace );
		$ways += array( strtr( $find, $html ) => strtr( $replace, $html ) );
		$html += array(
			'"' => '&quot;',
			"'" => '&#039;',
		);
		$ways += array( strtr( $find, $html ) => strtr( $replace, $html ) );
		foreach ( $ways as $one => $new ) {
			$ways += array( str_replace( '/', '\\/', $one ) => str_replace( '/', '\\/', $new ) );
		}
		return $ways;
	}

	/**
	 * Why what was asked can't be done.
	 *
	 * @param array $ask See the constructor.
	 * @return string Empty when it can.
	 */
	public static function problem( array $ask ) {
		if ( '' === trim( $ask['find'] ) || ( empty( $ask['regex'] ) && mb_strlen( $ask['find'] ) < 2 ) ) {
			return __( 'Write at least two characters to look for.', 'openplug-replace' );
		}
		if ( $ask['find'] === $ask['replace'] ) {
			return __( 'The two texts are the same: there is nothing to change.', 'openplug-replace' );
		}
		if ( ! preg_match( '//u', $ask['find'] . $ask['replace'] ) ) {
			return __( 'The text has characters that can\'t be read. Write it again.', 'openplug-replace' );
		}
		if ( ! empty( $ask['regex'] ) ) {
			$pattern = '~' . self::closed( $ask['find'] ) . '~u';
			$empty   = @preg_match( $pattern, '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- A wrong one gives a warning: we say it with words.
			if ( false === $empty ) {
				return __( 'The regular expression has a mistake. Write it without signs at the ends, and check its brackets.', 'openplug-replace' );
			}
			if ( $empty ) {
				return __( 'This regular expression matches also nothing at all, so it would write everywhere. Make it more precise.', 'openplug-replace' );
			}
		}
		return '';
	}

	/**
	 * Replaces in a value.
	 *
	 * @param string $value Value, as the database keeps it.
	 * @return string
	 * @throws Unsafe When it can't be changed with safety.
	 */
	public function swap( $value ) {
		$this->count   = 0;
		$this->samples = array();
		return $this->any( $value, 0 );
	}

	/**
	 * Replaces in a value, whatever it is.
	 *
	 * @param string $value Value.
	 * @param int    $depth How deep it is inside others.
	 * @return string
	 * @throws Unsafe When it can't be changed with safety.
	 */
	private function any( $value, $depth ) {
		if ( '' === $value ) {
			return $value;
		}
		if ( $depth > 50 ) {
			throw new Unsafe( esc_html__( 'It is inside too many lists, one in the other.', 'openplug-replace' ) );
		}
		if ( preg_match( '/^\s*C:\d{1,5}:"[^"]*":\d{1,10}:\{/', $value ) ) { // WordPress does not take it for a list, but it has its lengths too.
			throw new Unsafe( esc_html__( 'A plugin wrote it in its own way, so it can\'t be changed with safety.', 'openplug-replace' ) );
		}
		if ( is_serialized( $value ) ) {
			$at  = 0;
			$raw = trim( $value );
			$new = $this->from_php( $raw, $at, true, $depth );
			if ( null === $new || strlen( $raw ) !== $at ) {
				throw new Unsafe( esc_html__( 'This list was already damaged: the lengths it declares are not the real ones.', 'openplug-replace' ) );
			}
			return $new === $raw ? $value : $new;
		}
		if ( preg_match( '/^\s*(?:a:\d{1,10}:\{|O:\d{1,5}:"|s:\d{1,10}:")/', $value ) ) {
			throw new Unsafe( esc_html__( 'This list was already damaged: its end is missing.', 'openplug-replace' ) );
		}
		if ( preg_match( '/^\s*[{\[]/', $value ) && is_array( json_decode( $value, true ) ) ) {
			return $this->in_json( $value, false, $depth );
		}
		return false !== strpos( $value, '<!-- wp:' ) ? $this->in_blocks( $value, $depth ) : $this->in_text( $value );
	}

	/**
	 * Replaces in a list written by PHP, one piece at a time.
	 *
	 * @param string $all    The whole list.
	 * @param int    $at     Where the piece begins. It moves to its end.
	 * @param bool   $change Whether its text can change: not when it is the name of a field.
	 * @param int    $depth  How deep it is.
	 * @return string|null Null when the list is damaged.
	 * @throws Unsafe When it can't be changed with safety.
	 */
	private function from_php( $all, &$at, $change, $depth ) {
		if ( $depth > 200 || ! isset( $all[ $at ] ) ) {
			return null;
		}
		$start = $at;
		if ( preg_match( '/\G(?:N;|[bidrR]:[^;"{}]{1,64};)/', $all, $found, 0, $at ) ) {
			$at += strlen( $found[0] );
			return $found[0];
		}
		if ( preg_match( '/\G([sE]):(\d{1,10}):"/', $all, $found, 0, $at ) ) {
			$body = $at + strlen( $found[0] );
			$size = (int) $found[2];
			if ( '";' !== substr( $all, $body + $size, 2 ) ) {
				return null;
			}
			$at = $body + $size + 2;
			if ( ! $change || 'E' === $found[1] ) {
				return substr( $all, $start, $at - $start );
			}
			$new = $this->any( substr( $all, $body, $size ), $depth + 1 );
			return 's:' . strlen( $new ) . ':"' . $new . '";';
		}
		if ( preg_match( '/\Ga:(\d{1,10}):\{/', $all, $found, 0, $at ) ) {
			$many = (int) $found[1];
		} elseif ( preg_match( '/\GO:(\d{1,5}):"([^"]*)":(\d{1,10}):\{/', $all, $found, 0, $at ) && strlen( $found[2] ) === (int) $found[1] ) {
			$many = (int) $found[3];
		} elseif ( preg_match( '/\GC:(\d{1,5}):"([^"]*)":(\d{1,10}):\{/', $all, $found, 0, $at ) && strlen( $found[2] ) === (int) $found[1] ) {
			$at += strlen( $found[0] ) + (int) $found[3] + 1; // Written by a class in its own way: nobody else can read it.
			return '}' === substr( $all, $at - 1, 1 ) ? substr( $all, $start, $at - $start ) : null;
		} else {
			return null;
		}
		$at += strlen( $found[0] );
		$out = $found[0];
		for ( $i = 0; $i < $many; $i++ ) {
			$name = $this->from_php( $all, $at, false, $depth + 1 );
			$new  = null === $name ? null : $this->from_php( $all, $at, true, $depth + 1 );
			if ( null === $new ) {
				return null;
			}
			$out .= $name . $new;
		}
		if ( '}' !== substr( $all, $at, 1 ) ) {
			return null;
		}
		++$at;
		return $out . '}';
	}

	/**
	 * Replaces in the texts of a JSON, and leaves all the rest as it was written: names of the fields too, and those with
	 * which page builders say what each piece is. A heading that became a "title" would not be shown any more.
	 *
	 * @param string $json  JSON.
	 * @param bool   $block Whether it is in the comment of a block, where some signs are written in another way.
	 * @param int    $depth How deep it is.
	 * @return string
	 * @throws Unsafe When it can't be changed with safety.
	 */
	private function in_json( $json, $block, $depth ) {
		$ascii = ! preg_match( '/[\x80-\xff]/', $json ) && preg_match( '/\\\\u0[0-9a-f]{3}/i', $json );
		$new   = preg_replace_callback(
			'/"(?:elType|widgetType)"\s*+:\s*+"[^"\\\\]*+"|(?<=")(className|anchor|_?css_classes|_element_id)("\s*+:\s*+)("(?:[^"\\\\]++|\\\\.)*+")|"(?!(?:className|anchor|_?css_classes|_element_id)"\s*+:)(?:[^"\\\\]++|\\\\.)*+"(\s*+:)?/s',
			function ( $found ) use ( $block, $ascii, $depth ) {
				$old = isset( $found[4] ) ? null : json_decode( empty( $found[3] ) ? $found[0] : $found[3] ); // Before a colon there is the name of a field.
				if ( ! is_string( $old ) ) {
					return $found[0];
				}
				if ( ! empty( $found[3] ) ) {
					// The same classes are in the HTML too: they change there and here, or in neither.
					$new      = substr( $this->in_text( '<i class="' . $old ), 10 );
					$name     = $found[1] . $found[2];
					$found[0] = $found[3];
				} else {
					$new  = $this->any( $old, $depth + 1 );
					$name = '';
				}
				if ( $new === $old ) {
					return $name . $found[0];
				}
				$flags = ( false === strpos( $found[0], '\\/' ) ? JSON_UNESCAPED_SLASHES : 0 ) | ( $ascii && ! $block ? 0 : JSON_UNESCAPED_UNICODE );
				$text  = wp_json_encode( $new, $flags );
				if ( false === $text ) {
					throw new Unsafe( esc_html__( 'It has characters that can\'t be read.', 'openplug-replace' ) );
				}
				// As serialize_block_attributes() of WordPress does.
				return $name . ( $block ? '"' . strtr(
					substr( $text, 1, -1 ),
					array(
						'\\\\' => '\\u005c',
						'--'   => '\\u002d\\u002d',
						'<'    => '\\u003c',
						'>'    => '\\u003e',
						'&'    => '\\u0026',
						'\\"'  => '\\u0022',
					)
				) . '"' : $text );
			},
			$json
		);
		if ( null === $new || ( $new !== $json && null === json_decode( $new, true ) ) ) {
			throw new Unsafe( esc_html__( 'It is too large or too complex to be changed with safety.', 'openplug-replace' ) );
		}
		return $new;
	}

	/**
	 * Replaces in a page made of blocks: their settings are in a comment, in JSON.
	 *
	 * @param string $content Content.
	 * @param int    $depth   How deep it is.
	 * @return string
	 * @throws Unsafe When it can't be changed with safety.
	 */
	private function in_blocks( $content, $depth ) {
		$parts = preg_split( '/(<!--\s+\/?wp:.*?-->)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			throw new Unsafe( esc_html__( 'It is too large or too complex to be changed with safety.', 'openplug-replace' ) );
		}
		$out = '';
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$out .= $this->in_text( $part );
				continue;
			}
			$from = strpos( $part, '{' );
			$to   = strrpos( $part, '}' );
			$json = false !== $from && $to > $from ? substr( $part, $from, $to - $from + 1 ) : '';
			$out .= '' !== $json && is_array( json_decode( $json, true ) ) ? substr( $part, 0, $from ) . $this->in_json( $json, true, $depth ) . substr( $part, $to + 1 ) : $part;
		}
		return $out;
	}

	/**
	 * Replaces in a text that is only a text.
	 *
	 * @param string $text Text.
	 * @return string
	 * @throws Unsafe When it can't be changed with safety.
	 */
	private function in_text( $text ) {
		if ( '' === $text ) {
			return $text;
		}
		$new = preg_replace_callback(
			$this->pattern,
			function ( $found ) use ( $text ) {
				$old = $found[0][0];
				$new = $this->regex ? $this->filled( $found ) : $this->news[ count( $found ) - 2 ]; // The last group is the one found.
				if ( $new === $old || ( ! $this->regex && self::is_name( $text, $found[0][1], $old ) ) ) {
					return $old;
				}
				++$this->count;
				if ( count( $this->samples ) < 3 ) {
					$at              = $found[0][1];
					$this->samples[] = array(
						self::end_of( substr( $text, max( 0, $at - 300 ), min( 300, $at ) ) ),
						$old,
						$new,
						self::start_of( substr( $text, $at + strlen( $old ), 300 ) ),
					);
				}
				return $new;
			},
			$text,
			-1,
			$count,
			PREG_OFFSET_CAPTURE
		);
		if ( null === $new ) {
			throw new Unsafe( PREG_BAD_UTF8_ERROR === preg_last_error() ? esc_html__( 'It has characters that can\'t be read.', 'openplug-replace' ) : esc_html__( 'It is too large or too complex to be changed with safety.', 'openplug-replace' ) );
		}
		return $new;
	}

	/**
	 * Whether a word is part of a name that is not for people: a tag of HTML or one of its attributes, a shortcode, a class or a
	 * folder of WordPress, a class or an anchor of this site, or the address of a file, of a page of this site or of a mailbox. With another word in it, the
	 * page would lose its look, its pictures or its links. Who wants that writes more than a word: <strong>, or logo.png.
	 *
	 * @param string $text Text.
	 * @param int    $at   Where the word is.
	 * @param string $word Word, or words.
	 * @return bool
	 */
	private static function is_name( $text, $at, $word ) {
		static $names = '';
		if ( preg_match( '/[^\p{L}\p{M}\p{N} _-]/u', $word ) ) {
			return false;
		}
		if ( '' === $names ) {
			$host  = preg_quote( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '~' );
			$names = '~(?:</?[a-z0-9-]*|(?<![a-z0-9_-])wp-[a-z0-9_-]*|/uploads/[^\s"\'<>]*|//' . $host . '[:/][^\s"\'<>]*|(?:^|["\'(=])/(?!/)[^\s"\'<>]*|<[a-z][^<>]*\s(?:class|id|for)\s*=\s*(?:"[^"]*|\'[^\']*)|href\s*=\s*["\']\#[^"\']*|[a-z0-9._+-]@[a-z0-9.-]*)$~i';
		}
		$before = substr( $text, max( 0, $at - 300 ), min( 300, $at ) );
		if ( preg_match( $names, $before ) ) {
			return true;
		}
		$after = substr( $text, $at + strlen( $word ), 300 );
		if ( preg_match( '~^[a-z0-9._+-]*@[a-z0-9]~i', $after ) ) {
			return true;
		}
		if ( preg_match( '~[.#][a-z0-9_-]*$~i', $before ) && preg_match( '~^[^<>{}]*\{~', $after ) ) {
			return true; // In a style: the class it is for has not changed either.
		}
		if ( preg_match( '~\[/?([\w-]*)$~', $before, $start ) && preg_match( '~^[\w-]*~', $after, $end ) && shortcode_exists( $start[1] . $word . $end[0] ) ) {
			return true;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( preg_match( '~//([a-z0-9.-]*)$~i', $before, $start ) && preg_match( '~^[a-z0-9.-]*~i', $after, $end ) && 0 === strcasecmp( $start[1] . $word . $end[0], $host ) ) {
			return true; // The name of the site is often in its address too.
		}
		return preg_match( '~<[a-z][^<>]*\s[a-z0-9:_-]*$~i', $before ) && preg_match( '~^[a-z0-9:_-]*\s*=\s*["\']~i', $after );
	}

	/**
	 * What takes the place of a regular expression, with the parts it asks for: $1, ${1} or \1.
	 *
	 * @param array[] $found What was found.
	 * @return string
	 */
	private function filled( array $found ) {
		return preg_replace_callback(
			'/\$\{(\d{1,2})\}|\$(\d{1,2})|\\\\(\d)/',
			static function ( $ask ) use ( $found ) {
				$group = (int) end( $ask );
				return isset( $found[ $group ] ) && $found[ $group ][1] >= 0 ? $found[ $group ][0] : '';
			},
			$this->news[0]
		);
	}

	/**
	 * The last words of a text, for the preview.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function end_of( $text ) {
		$text = (string) preg_replace( array( '/^[\x80-\xBF]+/', '/\s+/' ), array( '', ' ' ), $text ); // It may begin in the middle of a letter.
		return mb_strlen( $text ) > 60 ? '…' . mb_substr( $text, -60 ) : $text;
	}

	/**
	 * The first words of a text, for the preview.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function start_of( $text ) {
		$text = strlen( $text ) < 300 ? $text : preg_replace( '/[\xC0-\xFF][\x80-\xBF]*$/', '', $text ); // It may end in the middle of a letter.
		$text = (string) preg_replace( '/\s+/', ' ', $text );
		return mb_strlen( $text ) > 60 ? mb_substr( $text, 0, 60 ) . '…' : $text;
	}

	/**
	 * Whether a value that can't be changed has the text. When it is too complex to know, it may.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public function is_in( $value ) {
		$found = preg_match( $this->pattern, $value );
		if ( false === $found && PREG_BAD_UTF8_ERROR === preg_last_error() ) {
			$found = preg_match( substr( $this->pattern, 0, -1 ), $value ); // Without the last sign, any character can be read.
		}
		return 0 !== $found;
	}

	/**
	 * What the database looks for, to give us only the rows that may have the text.
	 *
	 * Only the pieces that are always written in the same way: what is between them changes from place to place, and
	 * more than once where a list is inside another.
	 *
	 * @param array $ask See the constructor.
	 * @return string[][] Pieces, one after the other, for each way to write the letters with accents. Empty: every row has to be read.
	 */
	public static function hints( array $ask ) {
		if ( ! empty( $ask['regex'] ) ) {
			return array();
		}
		$signs = '[^\p{L}\p{M}\p{N} .,:;=?@()_]+';
		$codes = empty( $ask['capitals'] ) ? '\\\\u[0-9a-f]{4}|' : ''; // The code of a capital letter is another.
		$hints = array(
			preg_split( "~$signs~u", $ask['find'], -1, PREG_SPLIT_NO_EMPTY ),
			preg_split( "~$codes$signs~u", substr( (string) wp_json_encode( $ask['find'] ), 1, -1 ), -1, PREG_SPLIT_NO_EMPTY ),
		);
		return $hints[0] && $hints[1] ? array_values( array_unique( $hints, SORT_REGULAR ) ) : array();
	}
}
