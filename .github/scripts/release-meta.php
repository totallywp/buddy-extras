<?php
/**
 * Release helper, run by build.sh and the Release workflow (not part of the plugin, not shipped).
 *
 *   php release-meta.php check   <tag>                    Checks every version string matches the tag, the
 *                                                         requirements in readme.txt match the plugin header,
 *                                                         and readme.txt has a changelog entry for the version.
 *   php release-meta.php notes   <version>                Prints this version's changelog entry from readme.txt.
 *   php release-meta.php update  <version> <repo> <tag>   Prints update.json, the file the updater reads.
 *   php release-meta.php files                           Lists the files that ship: the repo minus .distignore.
 *
 * Exits with an error (and a GitHub Actions "::error::" line) when a check fails.
 *
 * The same file, with its own settings below, is in the Buddy Classic theme repo. Keep the two in step.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

/*
 * Settings for this repo.
 */

// Folder name and zip name. Part of the updater contract (AGENTS.md).
const RELEASE_SLUG = 'communitykit-for-buddypress';

// Every place the version is written: label => [file, regex whose group 1 is the version].
const RELEASE_VERSIONS = array(
	'Version in communitykit-for-buddypress.php'           => array( 'communitykit-for-buddypress.php', '/^[ \t\/*#@]*Version:\s*(\S+)/m' ),
	'COMMUNITYKIT_VERSION in communitykit-for-buddypress.php' => array( 'communitykit-for-buddypress.php', "/define\(\s*'COMMUNITYKIT_VERSION',\s*'([^']+)'/" ),
	'Stable tag in readme.txt'                      => array( 'readme.txt', '/^Stable tag:\s*(\S+)/mi' ),
);

// The file whose "Requires at least" and "Requires PHP" readme.txt must repeat.
const RELEASE_HEADER_FILE = 'communitykit-for-buddypress.php';

/*
 * End of settings.
 */

$root = dirname( __DIR__, 2 );
$mode = $argv[1] ?? '';

/**
 * Prints an error the way GitHub Actions shows it, and exits.
 *
 * @param string $message Message.
 */
function release_fail( $message ) {
	fwrite( STDERR, '::error::' . $message . "\n" );
	exit( 1 );
}

/**
 * Reads a file of the repo.
 *
 * @param string $file Path relative to the repo root.
 * @return string
 */
function release_read( $file ) {
	$path = dirname( __DIR__, 2 ) . '/' . $file;
	if ( ! is_readable( $path ) ) {
		release_fail( "$file is missing." );
	}
	return str_replace( "\r", '', (string) file_get_contents( $path ) );
}

/**
 * A "Label: value" header line from a file's text.
 *
 * @param string $text  Text.
 * @param string $label Header label.
 * @return string
 */
function release_header( $text, $label ) {
	return preg_match( '/^[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':\s*(.+)$/mi', $text, $m ) ? trim( $m[1] ) : '';
}

/**
 * The version a tag stands for: "v1.2.0-beta.1" gives "1.2.0".
 *
 * @param string $tag Tag.
 * @return string
 */
function release_version_of( $tag ) {
	$version = preg_replace( '/^v/', '', $tag );
	$version = explode( '-', (string) $version )[0];
	if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
		release_fail( "Tag \"$tag\" is not vX.Y.Z or vX.Y.Z-something." );
	}
	return $version;
}

/**
 * The "== Section ==" blocks of readme.txt, keyed like the updater keys them.
 *
 * @param string $readme Readme text.
 * @return array<string, string>
 */
function release_sections( $readme ) {
	$sections = array();
	$parts    = preg_split( '/^==\s*(.+?)\s*==\s*$/m', $readme, -1, PREG_SPLIT_DELIM_CAPTURE );
	$parts    = is_array( $parts ) ? $parts : array();
	for ( $i = 1, $n = count( $parts ); $i < $n; $i += 2 ) {
		if ( '=' === $parts[ $i ][0] ) {
			continue; // The "=== Name ===" title line.
		}
		$key              = (string) preg_replace( '/[^a-z0-9_\-]/', '', str_replace( ' ', '_', strtolower( $parts[ $i ] ) ) );
		$sections[ $key ] = trim( $parts[ $i + 1 ] ?? '' );
	}
	return $sections;
}

/**
 * This version's "= x.y.z =" changelog entry, or '' when there is none.
 *
 * @param string $readme  Readme text.
 * @param string $version Version.
 * @return string
 */
function release_notes( $readme, $version ) {
	$changelog = release_sections( $readme )['changelog'] ?? '';
	if ( preg_match( '/^=\s*' . preg_quote( $version, '/' ) . '\s*=\s*$(.*?)(?=^=\s*[^=]+?\s*=\s*$|\z)/ms', $changelog, $m ) ) {
		return trim( $m[1] );
	}
	return '';
}

/**
 * Whether a path relative to the repo root matches a .distignore pattern.
 *
 * The patterns follow .gitignore rules, without "!": a leading "/" (or a "/"
 * inside the pattern) anchors it to the repo root, otherwise it matches a file
 * or folder of that name at any depth; a trailing "/" matches folders only.
 *
 * @param string $path    Path, e.g. "assets/js/vendor".
 * @param bool   $is_dir  Whether the path is a folder.
 * @param string $pattern Pattern.
 * @return bool
 */
function release_ignored( $path, $is_dir, $pattern ) {
	if ( '/' === substr( $pattern, -1 ) ) {
		if ( ! $is_dir ) {
			return false;
		}
		$pattern = rtrim( $pattern, '/' );
	}
	if ( false !== strpos( $pattern, '/' ) ) {
		return fnmatch( ltrim( $pattern, '/' ), $path, FNM_PATHNAME | FNM_PERIOD );
	}
	return fnmatch( $pattern, basename( $path ), FNM_PERIOD );
}

/**
 * Lists the files that ship, relative to the repo root.
 *
 * @param string $root Repo root.
 * @return string[]
 */
function release_files( $root ) {
	$patterns = array();
	foreach ( explode( "\n", release_read( '.distignore' ) ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		if ( '!' === $line[0] ) {
			release_fail( '.distignore: "!" patterns are not supported.' );
		}
		$patterns[] = $line;
	}

	$files = array();
	$walk  = static function ( $dir ) use ( &$walk, &$files, $root, $patterns ) {
		$names = scandir( $root . ( '' === $dir ? '' : '/' . $dir ) );
		foreach ( is_array( $names ) ? $names : array() as $name ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$path   = '' === $dir ? $name : $dir . '/' . $name;
			$is_dir = is_dir( $root . '/' . $path );
			foreach ( $patterns as $pattern ) {
				if ( release_ignored( $path, $is_dir, $pattern ) ) {
					continue 2;
				}
			}
			if ( $is_dir ) {
				$walk( $path );
			} else {
				$files[] = $path;
			}
		}
	};
	$walk( '' );
	sort( $files );
	return $files;
}

$readme = release_read( 'readme.txt' );

if ( 'check' === $mode ) {
	$tag     = $argv[2] ?? '';
	$version = release_version_of( $tag );
	$errors  = array();
	foreach ( RELEASE_VERSIONS as $label => list( $file, $regex ) ) {
		$found = preg_match( $regex, release_read( $file ), $m ) ? $m[1] : '(not found)';
		echo "$label: $found\n";
		if ( $found !== $version ) {
			$errors[] = "$label is $found, the tag $tag needs $version.";
		}
	}
	$header = release_read( RELEASE_HEADER_FILE );
	foreach ( array( 'Requires at least', 'Requires PHP' ) as $label ) {
		if ( release_header( $readme, $label ) !== release_header( $header, $label ) ) {
			$errors[] = "\"$label\" differs between readme.txt and " . RELEASE_HEADER_FILE . '.';
		}
	}
	if ( '' === release_notes( $readme, $version ) ) {
		$errors[] = "readme.txt has no changelog entry \"= $version =\".";
	}
	if ( $errors ) {
		release_fail( implode( ' ', $errors ) );
	}
	echo "OK: every version string is $version and the changelog has an entry for it.\n";
	exit( 0 );
}

if ( 'notes' === $mode || 'update' === $mode ) {
	$version = $argv[2] ?? '';
	$notes   = release_notes( $readme, $version );
	if ( '' === $notes ) {
		release_fail( "readme.txt has no changelog entry \"= $version =\"." );
	}
	if ( 'notes' === $mode ) {
		echo $notes, "\n";
		exit( 0 );
	}

	$repo = $argv[3] ?? '';
	$tag  = $argv[4] ?? '';
	if ( '' === $repo || '' === $tag ) {
		release_fail( 'Usage: php release-meta.php update <version> <repo> <tag>' );
	}
	// The fields are part of the updater contract: only ever add new ones.
	echo json_encode(
		array(
			'version'      => $version,
			'tag'          => $tag,
			'package'      => "https://github.com/$repo/releases/download/$tag/" . RELEASE_SLUG . '.zip',
			'requires'     => release_header( $readme, 'Requires at least' ),
			'tested'       => release_header( $readme, 'Tested up to' ),
			'requires_php' => release_header( $readme, 'Requires PHP' ),
			'published'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'notes'        => $notes,
			'sections'     => release_sections( $readme ),
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	), "\n";
	exit( 0 );
}

if ( 'files' === $mode ) {
	echo implode( "\n", release_files( $root ) ), "\n";
	exit( 0 );
}

fwrite( STDERR, "Usage: php release-meta.php check <tag> | notes <version> | update <version> <repo> <tag> | files\n" );
exit( 1 );
