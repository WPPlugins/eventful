<?php
/**
 * Static analysis: find calls into The Events Calendar (TEC) in a folder of
 * PHP files and classify whether each one is guarded.
 *
 * Pure PHP (no WordPress calls), read-only: files are only read. Uses PHP's
 * tokenizer, so mentions in comments and strings never count as calls.
 *
 * A call is classified as:
 *  - guarded_function_exists  the file checks function_exists() for that function;
 *  - guarded_nearby           a TEC function_exists()/class_exists() check sits on the same
 *                             line or up to NEARBY_LINES above (e.g. one check guarding a chain);
 *  - file_tec_check           the file checks for TEC itself (class_exists('Tribe__…'),
 *                             defined('TRIBE_EVENTS_FILE'), the plugin path, …). This is a
 *                             heuristic: the check may not wrap this particular call;
 *  - conditional_include      the file is only included right after a TEC check
 *                             in another file of the same folder;
 *  - tec_template             the file is a TEC template override (tribe-events/,
 *                             tribe/events/, tribe/tickets/), which TEC itself loads;
 *  - template_part_review     a template part (template-parts/, parts/, partials/) that no
 *                             file includes by name: it is loaded dynamically
 *                             (get_template_part()), so whether it can run without TEC
 *                             cannot be told statically. Shown for review, not as unguarded;
 *  - unguarded                none of the above: likely to fatal if TEC is absent.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Compat;

if ( ! defined( 'ABSPATH' ) ) {
	// The unit tests in tools/tests load this file without WordPress.
	if ( ! defined( 'EVENTFUL_CORE_TESTING' ) ) {
		exit;
	}
}

final class Tec_Call_Analyzer {

	/** Files larger than this are skipped (bytes). */
	const MAX_FILE_SIZE = 2097152;

	/** At most this many PHP files are read per folder. */
	const MAX_FILES = 5000;

	/** Lines above a call searched for a nearby TEC guard. */
	const NEARBY_LINES = 3;

	/** Lines before an include statement searched for a TEC check. */
	const INCLUDE_WINDOW = 8;

	/** Regex fragments that indicate a check for TEC being present. */
	const TEC_CHECKS = array(
		'class_exists\s*\(\s*[\'"]\\\\?Tribe__',
		'defined\s*\(\s*[\'"]TRIBE_EVENTS_FILE',
		'function_exists\s*\(\s*[\'"]tribe_get_events[\'"]',
		'the-events-calendar/the-events-calendar\.php',
		'class_exists\s*\(\s*[\'"]\\\\?TEC\\\\',
	);

	/**
	 * Analyze every PHP file under a folder.
	 *
	 * @param string $dir Absolute folder path.
	 * @return array{files_scanned:int, truncated:bool, findings:array<int,array>}
	 */
	public static function analyze_dir( $dir ) {
		$dir   = rtrim( (string) $dir, '/\\' );
		$files = self::php_files( $dir );
		$truncated = count( $files ) > self::MAX_FILES;
		$files     = array_slice( $files, 0, self::MAX_FILES );

		$sources = array();
		foreach ( $files as $file ) {
			$size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- unreadable files are skipped.
			if ( false === $size || $size > self::MAX_FILE_SIZE ) {
				continue;
			}
			$code = @file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors -- local read-only scan.
			if ( false !== $code ) {
				$sources[ $file ] = $code;
			}
		}

		$findings = array();
		foreach ( $sources as $file => $code ) {
			if ( false === stripos( $code, 'tribe_' ) && false === stripos( $code, 'tec_' ) && false === strpos( $code, 'Tribe__' ) ) {
				continue;
			}
			$calls = self::find_calls( $code );
			if ( ! $calls ) {
				continue;
			}
			$relative = ltrim( substr( $file, strlen( $dir ) ), '/\\' );
			$relative = str_replace( '\\', '/', $relative );
			$file_check  = self::has_tec_check( $code );
			$conditional = null;
			$lines       = preg_split( '/\R/', $code );
			foreach ( $calls as $call ) {
				if ( self::is_tec_template( $relative ) ) {
					$status = 'tec_template';
				} elseif ( 'function' === $call['kind'] && preg_match( '/function_exists\s*\(\s*[\'"]\\\\?' . preg_quote( $call['symbol'], '/' ) . '[\'"]/i', $code ) ) {
					$status = 'guarded_function_exists';
				} elseif ( self::has_nearby_guard( $lines, $call['line'] ) ) {
					$status = 'guarded_nearby';
				} elseif ( $file_check ) {
					$status = 'file_tec_check';
				} else {
					if ( null === $conditional ) {
						$conditional = self::include_state( $relative, $sources );
					}
					if ( 'conditional' === $conditional ) {
						$status = 'conditional_include';
					} elseif ( 'not_included' === $conditional && self::is_template_part( $relative ) ) {
						$status = 'template_part_review';
					} else {
						$status = 'unguarded';
					}
				}
				$findings[] = array(
					'file'   => $relative,
					'line'   => $call['line'],
					'symbol' => $call['symbol'],
					'kind'   => $call['kind'],
					'status' => $status,
				);
			}
		}

		return array(
			'files_scanned' => count( $sources ),
			'truncated'     => $truncated,
			'findings'      => $findings,
		);
	}

	/**
	 * Find calls to tribe_* / tec_* functions and static uses / instantiations
	 * of Tribe__* classes in PHP source.
	 *
	 * @param string $code PHP source.
	 * @return array<int,array{symbol:string,kind:string,line:int}>
	 */
	public static function find_calls( $code ) {
		$tokens = @token_get_all( $code ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- tolerate broken files.
		$calls  = array();
		$skip   = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$name_types = array( T_STRING );
		foreach ( array( 'T_NAME_FULLY_QUALIFIED', 'T_NAME_QUALIFIED' ) as $const ) {
			if ( defined( $const ) ) {
				$name_types[] = constant( $const );
			}
		}
		$before = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST );
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$before[] = constant( 'T_NULLSAFE_OBJECT_OPERATOR' );
		}
		$count = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			if ( ! is_array( $t ) || ! in_array( $t[0], $name_types, true ) ) {
				continue;
			}
			$name = ltrim( $t[1], '\\' );
			$next = self::significant( $tokens, $i, 1, $skip );
			$prev = self::significant( $tokens, $i, -1, $skip );

			// Classes first: `Tribe__X` would also match the case-insensitive
			// function pattern below.
			if ( preg_match( '/^Tribe__[A-Za-z0-9_]+$/', $name ) ) {
				$static = is_array( $next ) && T_DOUBLE_COLON === $next[0];
				$new    = is_array( $prev ) && T_NEW === $prev[0];
				if ( $static || $new ) {
					$calls[] = array( 'symbol' => $name, 'kind' => 'class', 'line' => $t[2] );
				}
			} elseif ( preg_match( '/^(tribe|tec)_[a-z0-9_]+$/i', $name ) ) {
				$is_call = '(' === $next && ! ( is_array( $prev ) && in_array( $prev[0], $before, true ) ) && ! ( is_array( $prev ) && T_NEW === $prev[0] );
				if ( $is_call ) {
					$calls[] = array( 'symbol' => strtolower( $name ), 'kind' => 'function', 'line' => $t[2] );
				}
			}
		}
		return $calls;
	}

	/**
	 * Whether the source contains a check for TEC being present.
	 *
	 * @param string $code PHP source.
	 * @return bool
	 */
	public static function has_tec_check( $code ) {
		foreach ( self::TEC_CHECKS as $re ) {
			if ( preg_match( '#' . $re . '#i', $code ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a TEC function_exists()/class_exists() check appears on the call's
	 * line or the NEARBY_LINES lines above it.
	 *
	 * @param string[] $lines File lines (0-based).
	 * @param int      $line  1-based line of the call.
	 * @return bool
	 */
	private static function has_nearby_guard( array $lines, $line ) {
		$start  = max( 0, $line - 1 - self::NEARBY_LINES );
		$window = implode( "\n", array_slice( $lines, $start, $line - $start ) );
		return (bool) preg_match( '#(function_exists\s*\(\s*[\'"]\\\\?(tribe|tec)_|class_exists\s*\(\s*[\'"]\\\\?Tribe__)#i', $window );
	}

	/**
	 * Whether a relative path is a TEC template override inside a theme.
	 *
	 * @param string $relative Path relative to the scanned folder.
	 * @return bool
	 */
	public static function is_tec_template( $relative ) {
		// TEC, TEC Pro and Event Tickets load overrides from {theme}/tribe/… and
		// {theme}/tribe-events/… themselves.
		return (bool) preg_match( '#(^|/)(tribe-events|tribe-events-pro|tribe)/#', $relative );
	}

	/**
	 * Whether a relative path is in a template-part folder.
	 *
	 * @param string $relative Path relative to the scanned folder.
	 * @return bool
	 */
	public static function is_template_part( $relative ) {
		return (bool) preg_match( '#(^|/)(template-parts|parts|partials)/#', $relative );
	}

	/**
	 * How this file is included by other files of the folder:
	 * 'conditional'   every include comes right after a TEC check;
	 * 'unconditional' at least one include has no TEC check before it;
	 * 'not_included'  no file includes it by name (loaded some other way).
	 *
	 * @param string $relative Relative path of the file.
	 * @param array  $sources  path => code of the folder.
	 * @return string
	 */
	private static function include_state( $relative, array $sources ) {
		$base  = basename( $relative );
		$found = 0;
		foreach ( $sources as $file => $code ) {
			if ( false === strpos( $code, $base ) ) {
				continue;
			}
			$lines = preg_split( '/\R/', $code );
			foreach ( $lines as $n => $line ) {
				if ( false === strpos( $line, $base ) || ! preg_match( '/\b(require|include)(_once)?\b/', $line ) ) {
					continue;
				}
				// Prefer a match on the path tail (inc/foo.php), fall back to the base name.
				$tail = substr( $relative, -min( strlen( $relative ), 40 ) );
				if ( false === strpos( $line, $base ) && false === strpos( $line, $tail ) ) {
					continue;
				}
				++$found;
				// The lines before the include, up to and including it.
				$start  = max( 0, $n - self::INCLUDE_WINDOW );
				$window = implode( "\n", array_slice( $lines, $start, $n - $start + 1 ) );
				if ( ! self::has_tec_check( $window ) ) {
					return 'unconditional';
				}
			}
		}
		return $found > 0 ? 'conditional' : 'not_included';
	}

	/**
	 * The next/previous non-whitespace, non-comment token.
	 *
	 * @param array $tokens Tokens.
	 * @param int   $i      Start index.
	 * @param int   $dir    +1 or -1.
	 * @param array $skip   Token ids to skip.
	 * @return mixed Token or null.
	 */
	private static function significant( array $tokens, $i, $dir, array $skip ) {
		for ( $j = $i + $dir; $j >= 0 && $j < count( $tokens ); $j += $dir ) {
			if ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], $skip, true ) ) {
				continue;
			}
			return $tokens[ $j ];
		}
		return null;
	}

	/**
	 * PHP files under a folder (sorted; skips vendor and node_modules).
	 *
	 * @param string $dir Folder.
	 * @return string[]
	 */
	private static function php_files( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$out = array();
		$it  = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
				static function ( $current ) {
					if ( $current->isDir() ) {
						return ! in_array( $current->getFilename(), array( 'node_modules', 'vendor', '.git' ), true );
					}
					return 'php' === strtolower( $current->getExtension() );
				}
			)
		);
		foreach ( $it as $file ) {
			$out[] = $file->getPathname();
		}
		sort( $out );
		return $out;
	}
}
