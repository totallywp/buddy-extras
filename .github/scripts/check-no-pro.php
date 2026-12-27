<?php
/**
 * Checks that a copy of CommunityKit holds no code of CommunityKit Pro (not part of the plugin, not shipped).
 *
 *   php check-no-pro.php [<folder>]    The folder to check; by default the repository.
 *
 * Run by `composer check`, `composer ci` and build.sh, which runs it on what it zipped. The Pro modules are in
 * their own private repository, totallywp/communitykit-pro (docs/pro.md): nothing of them may come back here, not in a
 * release and not in a commit.
 *
 * It fails on a file or folder of a Pro module, on a module of that id being registered, on a function, class or
 * constant in a Pro module's name, and on Pro's text domain. With Pro's checkout next to this repository
 * (../communitykit-pro) it also compares both: no file of Pro by its contents, and no function or class by its name.
 * Pro code that CommunityKit calls behind function_exists() is fine; PHPStan finds a call without it.
 *
 * Exits with an error (and a GitHub Actions "::error::" line) when it finds something.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

// The same as communitykit_pro_modules() in includes/pro-modules.php.
const PRO_MODULES = array( 'moderation', 'posting_rules', 'feature_roles', 'hashtags', 'polls', 'gifs', 'rich_text', 'sharing', 'trending', 'points', 'paid_groups' );

$repo   = dirname( __DIR__, 2 );
$folder = rtrim( (string) realpath( $argv[1] ?? $repo ), '/' );
if ( '' === $folder || ! is_file( "$folder/communitykit-for-buddypress.php" ) ) {
	fwrite( STDERR, "::error::check-no-pro.php: no copy of CommunityKit in " . ( $argv[1] ?? $repo ) . "\n" );
	exit( 1 );
}

/**
 * The code of a folder that could ship: without tools and their settings, tests, docs and text files.
 *
 * @param string $folder Folder.
 * @return string[] Path in the folder => full path.
 */
function no_pro_files( $folder ) {
	$files = array();
	$walk  = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ),
			function ( $file ) use ( $folder ) {
				$path = substr( $file->getPathname(), strlen( $folder ) + 1 );
				return ! preg_match( '#^(\.[^/]+|vendor|node_modules|build|bin|tests|docs|test-results|playwright-report|[^/]+\.(md|txt|json|lock|neon|dist))$#', $path );
			}
		)
	);
	foreach ( $walk as $file ) {
		$files[ substr( $file->getPathname(), strlen( $folder ) + 1 ) ] = $file->getPathname();
	}
	ksort( $files );

	return $files;
}

/**
 * The names of the functions, classes, interfaces and constants a PHP file defines.
 *
 * @param string $code PHP code.
 * @return string[]
 */
function no_pro_names( $code ) {
	preg_match_all( '/^\s*(?:(?:final|abstract)\s+)*(?:function|class|interface|trait)\s+&?\s*(communitykit_\w+)/mi', $code, $named );
	preg_match_all( '/^\s*(?:const\s+|define\(\s*[\'"])(COMMUNITYKIT_\w+)/m', $code, $constants );

	return array_merge( $named[1], $constants[1] );
}

$found  = array();
$names  = implode( '|', PRO_MODULES );
$stems  = implode( '|', array_map( function ( $id ) { return str_replace( '_', '-', $id ); }, PRO_MODULES ) );
$defined = array();
$hashes  = array();

foreach ( no_pro_files( $folder ) as $path => $file ) {
	if ( preg_match( "#^(pro/|communitykit-pro|includes/($stems)/|assets/(js|css)/(admin-)?($stems|approval)[.-])#", $path ) ) {
		$found[] = "$path: a file of Pro";
		continue;
	}
	$code = (string) file_get_contents( $file );
	if ( filesize( $file ) > 0 ) {
		$hashes[ md5( $code ) ] = $path;
	}
	if ( ! preg_match( '/\.(php|js|css)$/', $path ) ) {
		continue;
	}
	// As a text domain; a link or a folder name in a comment is fine.
	if ( preg_match( '/,\s*[\'"]communitykit-pro[\'"]\s*\)/', $code ) ) {
		$found[] = "$path: a text of Pro (text domain communitykit-pro)";
	}
	if ( preg_match( "/communitykit_register_module\(\s*['\"]($names)['\"]/", $code, $match ) ) {
		$found[] = "$path: registers the Pro module $match[1]";
	}
	foreach ( no_pro_names( $code ) as $name ) {
		$defined[ strtolower( $name ) ] = $path;
		// Moderation is left out: what the safety layer does without Pro has that name too.
		if ( preg_match( '/^communitykit_(posting_rules|feature_roles|hashtags|polls|gifs?|rich_text|sharing|trending|points|reportable|paid_groups|paid_members)_/i', $name ) ) {
			$found[] = "$path: defines $name, a name of a Pro module";
		}
	}
}

// Against Pro itself, where it is at hand.
$pro = dirname( $repo ) . '/communitykit-pro';
if ( is_file( "$pro/communitykit-pro.php" ) ) {
	foreach ( no_pro_files( $pro ) as $path => $file ) {
		$code = (string) file_get_contents( $file );
		if ( isset( $hashes[ md5( $code ) ] ) && 'license.txt' !== $path ) {
			$found[] = $hashes[ md5( $code ) ] . ": the same file as Pro's $path";
		}
		foreach ( preg_match( '/\.php$/', $path ) ? no_pro_names( $code ) : array() as $name ) {
			if ( isset( $defined[ strtolower( $name ) ] ) ) {
				$found[] = $defined[ strtolower( $name ) ] . ": defines $name, which Pro's $path defines too";
			}
		}
	}
	$with = ', compared with ../communitykit-pro';
} else {
	$with = '';
}

if ( $found ) {
	fwrite( STDERR, "::error::Code of CommunityKit Pro in CommunityKit (docs/pro.md):\n  " . implode( "\n  ", array_unique( $found ) ) . "\n" );
	exit( 1 );
}
echo 'No code of CommunityKit Pro' . $with . ".\n";
