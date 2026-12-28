<?php
/**
 * Integration test for Link Previews (roadmap CMP-06, CMP-07): the
 * registration, the module off, the address checks against a table of
 * hostile inputs (private, loopback, link-local and metadata addresses in
 * IPv4 and IPv6, decimal, octal and hexadecimal forms, other schemes,
 * credentials, ports, names resolving to private addresses, the deny list),
 * redirects (checked again, at most three), the size cap, content types,
 * failures, the parser (Open Graph, Twitter, <title>, malformed HTML, script
 * in titles, lengths), the cache and its negative side, the rate limit,
 * storage on a post with the picture copy and its cleanup, removal, edits,
 * oEmbed URLs left to BuddyPress, and the responsive embed box.
 *
 * No real network: every request is answered by a pre_http_request stub and
 * every DNS answer by the communitykit_link_previews_resolve filter.
 *
 * Run through tests/integration/run.sh (wp eval-file). It creates its own
 * members and posts and removes them at the end (also after a fatal error);
 * the settings are restored.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $t_failures, $t_passes, $t_backup, $t_created, $t_restored, $tlp_http, $tlp_calls, $tlp_dns;

$t_failures = array();
$t_passes   = 0;
$tlp_http   = array();
$tlp_calls  = array();
$tlp_dns    = array();
$t_created  = array(
	'users'      => array(),
	'activities' => array(),
);

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function t_assert( $condition, $message ) {
	global $t_failures, $t_passes;
	if ( $condition ) {
		++$t_passes;
	} else {
		$t_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What is being checked.
 */
function t_equals( $expected, $actual, $message ) {
	t_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * A stubbed answer.
 *
 * @param int    $code    Status.
 * @param string $body    Body.
 * @param array  $headers Headers.
 * @return array
 */
function tlp_response( $code, $body = '', $headers = array() ) {
	return array(
		'headers'  => $headers,
		'body'     => $body,
		'response' => array(
			'code'    => $code,
			'message' => '',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

/**
 * A page with Open Graph tags.
 *
 * @param string $title Title.
 * @param string $image Picture URL.
 * @return array
 */
function tlp_page( $title, $image = '' ) {
	$head = '<meta property="og:title" content="' . esc_attr( $title ) . '"><meta property="og:description" content="About ' . esc_attr( $title ) . '"><meta property="og:site_name" content="Test Site">';
	if ( '' !== $image ) {
		$head .= '<meta property="og:image" content="' . esc_attr( $image ) . '">';
	}
	return tlp_response( 200, '<!doctype html><html><head><title>Fallback</title>' . $head . '</head><body>Body</body></html>', array( 'content-type' => 'text/html; charset=utf-8' ) );
}

/**
 * A 2 by 1 PNG.
 *
 * @return string
 */
function tlp_png() {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A test picture.
	return base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAEUlEQVR42mP8z8DAwMDAAAAHBAEAQZ8f5wAAAABJRU5ErkJggg==' );
}

/**
 * Creates a member.
 *
 * @param string $name Login suffix.
 * @return int
 */
function tlp_user( $name ) {
	global $t_created;
	$login = 'bcx-lp-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id                   = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.org',
			'role'       => 'subscriber',
		)
	);
	$t_created['users'][] = $id;
	return (int) $id;
}

/**
 * Creates a post (no preview hook involved).
 *
 * @param int    $user_id Author.
 * @param string $content Text.
 * @return int
 */
function tlp_post( $user_id, $content ) {
	global $t_created;
	$id                        = bp_activity_add(
		array(
			'user_id'   => $user_id,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => $content,
			'action'    => 'test',
		)
	);
	$t_created['activities'][] = (int) $id;
	return (int) $id;
}

/**
 * Settings change.
 *
 * @param array $changes Keys.
 */
function tlp_settings( $changes = array() ) {
	global $t_backup;
	$settings                  = is_array( $t_backup['settings'] ) ? $t_backup['settings'] : array();
	$settings['link_previews'] = true;
	update_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( $settings, $changes ) );
}

/**
 * Deletes the transients of the URLs used here.
 */
function tlp_flush() {
	global $tlp_http;
	foreach ( array_keys( $tlp_http ) as $url ) {
		delete_transient( communitykit_link_previews_cache_key( $url ) );
	}
}

/**
 * Restores everything (also after a fatal error).
 */
function t_restore() {
	global $t_backup, $t_created, $t_restored;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;
	tlp_flush();
	foreach ( $t_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $t_created['users'] as $id ) {
		delete_transient( 'communitykit_lp_rate_' . $id );
		wp_delete_user( $id );
	}
	update_option( COMMUNITYKIT_SETTINGS_OPTION, $t_backup['settings'] );
	wp_set_current_user( 0 );
}

$t_backup = array( 'settings' => get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ) );
register_shutdown_function( 't_restore' );

// No network: answers by URL, everything else refused (and recorded).
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		global $tlp_http, $tlp_calls;
		$tlp_calls[] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( isset( $tlp_http[ $url ] ) ) {
			return is_callable( $tlp_http[ $url ] ) ? call_user_func( $tlp_http[ $url ], $args ) : $tlp_http[ $url ];
		}
		return new WP_Error( 'tlp_no_network', 'No network in tests: ' . $url );
	},
	1,
	3
);
add_filter(
	'communitykit_link_previews_resolve',
	function ( $addresses, $host ) {
		global $tlp_dns;
		return isset( $tlp_dns[ $host ] ) ? $tlp_dns[ $host ] : array();
	},
	10,
	2
);

$tlp_dns = array(
	'public.test'      => array( '93.184.216.34' ),
	'img.public.test'  => array( '93.184.216.35' ),
	'v6.public.test'   => array( '2606:2800:220:1:248:1893:25c8:1946' ),
	'evil.test'        => array( '10.0.0.5' ),
	'mixed.test'       => array( '93.184.216.34', '127.0.0.1' ),
	'rebind6.test'     => array( '93.184.216.34', 'fd00::1' ),
	'meta.test'        => array( '169.254.169.254' ),
	'mapped.test'      => array( '::ffff:192.168.1.1' ),
	'sub.blocked.test' => array( '93.184.216.36' ),
);

try {
	require_once ABSPATH . 'wp-admin/includes/user.php';

	/*
	 * Registration.
	 */
	$module = communitykit_get_module( 'link_previews' );
	t_assert( is_array( $module ), 'registration: the module is registered' );
	t_equals( false, $module['default'], 'registration: off by default' );
	t_equals( true, $module['experimental'], 'registration: experimental' );
	t_equals( array( 'link_previews_images', 'link_previews_deny', 'link_previews_rate_limit' ), array_keys( $module['settings'] ), 'registration: its settings' );
	t_equals( array(), $module['options'], 'registration: no option of its own (caches are transients)' );
	t_equals( null, $module['tables'], 'registration: no table' );
	$defaults = communitykit_default_settings();
	t_equals( false, $defaults['link_previews'], 'registration: the switch defaults to off' );
	t_equals( 'local', $defaults['link_previews_images'], 'registration: pictures are copied by default' );
	t_equals( "a.example\nb.example", communitykit_sanitize_setting( 'link_previews_deny', " https://A.example/path\n*.b.example, ,bad_host!" ), 'settings: the deny list keeps host names only' );
	t_equals( 'local', communitykit_sanitize_setting( 'link_previews_images', 'elsewhere' ), 'settings: an unknown picture mode falls back' );

	/*
	 * The module off: nothing hooked.
	 */
	$loaded_active = function_exists( 'communitykit_link_previews_setup' );
	tlp_settings( array( 'link_previews' => false ) );
	t_equals( false, communitykit_is_module_active( 'link_previews' ), 'off: not active' );
	if ( ! $loaded_active ) {
		t_equals( false, has_action( 'bp_activity_add', 'communitykit_link_previews_on_add' ), 'off: nothing fetched on save' );
		t_equals( false, has_action( 'bp_activity_entry_content', 'communitykit_link_previews_print_card' ), 'off: no card printed' );
		t_equals( false, has_filter( 'bp_embed_oembed_html', 'communitykit_link_previews_responsive_embed' ), 'off: embeds untouched' );
		t_equals( false, has_action( 'wp_ajax_communitykit_link_preview' ), 'off: no endpoint' );
		t_equals( false, isset( communitykit_composer_tools()['link-preview'] ), 'off: no composer tool' );
	}
	t_equals( 10, has_action( 'bp_activity_after_delete', 'communitykit_link_previews_after_delete' ), 'off: the picture cleanup still runs' );

	tlp_settings();
	if ( ! $loaded_active ) {
		require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-front.php';
		require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-embeds.php';
		communitykit_link_previews_setup();
		communitykit_link_previews_embeds_setup();
	}

	/*
	 * Addresses.
	 */
	$public = array( '93.184.216.34', '8.8.8.8', '2606:2800:220:1:248:1893:25c8:1946', '2a00:1450:4001::1' );
	foreach ( $public as $ip ) {
		t_equals( true, communitykit_link_previews_ip_is_public( $ip ), 'address public: ' . $ip );
	}
	$private = array( '127.0.0.1', '127.255.0.1', '10.1.2.3', '172.16.0.1', '172.31.255.255', '192.168.0.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '255.255.255.255', '224.0.0.1', '198.18.0.1', '::1', '::', 'fe80::1', 'fd00::1', 'fc00::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::a9fe:a9fe', '2002:7f00:1::', '2001:db8::1', 'not an ip', '' );
	foreach ( $private as $ip ) {
		t_equals( false, communitykit_link_previews_ip_is_public( $ip ), 'address refused: ' . $ip );
	}

	$hostile = array(
		'file:///etc/passwd'                       => 'communitykit_url_scheme',
		'gopher://public.test:70/_x'               => 'communitykit_url_scheme',
		'ftp://public.test/'                       => 'communitykit_url_scheme',
		'javascript:alert(1)'                      => 'communitykit_url_scheme',
		'dict://public.test:11211/'                => 'communitykit_url_scheme',
		'http://user:pass@public.test/'            => 'communitykit_url_credentials',
		'http://user@public.test/'                 => 'communitykit_url_credentials',
		'http://public.test:22/'                   => 'communitykit_url_port',
		'http://public.test:6379/'                 => 'communitykit_url_port',
		'http://127.0.0.1/'                        => 'communitykit_url_private',
		'http://[::1]/'                            => 'communitykit_url_private',
		'http://[::ffff:127.0.0.1]/'               => 'communitykit_url_private',
		'http://[fe80::1]/'                        => 'communitykit_url_private',
		'http://169.254.169.254/latest/meta-data/' => 'communitykit_url_private',
		'http://10.0.0.1/'                         => 'communitykit_url_private',
		'http://0.0.0.0/'                          => 'communitykit_url_private',
		'http://2130706433/'                       => 'communitykit_url_host',
		'http://0177.0.0.1/'                       => 'communitykit_url_numeric',
		'http://0x7f.0.0.1/'                       => 'communitykit_url_numeric',
		'http://0x7f000001/'                       => 'communitykit_url_host',
		'http://127.1/'                            => 'communitykit_url_numeric',
		'http://017700000001/'                     => 'communitykit_url_host',
		'http://localhost/'                        => 'communitykit_url_host',
		'http://app.localhost/'                    => 'communitykit_url_private',
		'http://metadata.google.internal/'         => 'communitykit_url_private',
		'http://evil.test/'                        => 'communitykit_url_private',
		'http://mixed.test/'                       => 'communitykit_url_private',
		'http://rebind6.test/'                     => 'communitykit_url_private',
		'http://meta.test/'                        => 'communitykit_url_private',
		'http://mapped.test/'                      => 'communitykit_url_private',
		'http://nowhere.test/'                     => 'communitykit_url_dns',
		'http://pub lic.test/'                     => 'communitykit_url_invalid',
		"http://public.test/\r\nHost: x"           => 'communitykit_url_invalid',
		'http://_bad_.test/'                       => 'communitykit_url_host',
		'//public.test/'                           => 'communitykit_url_invalid',
	);
	foreach ( $hostile as $url => $code ) {
		$result = communitykit_link_previews_validate_url( $url );
		t_equals( $code, is_wp_error( $result ) ? $result->get_error_code() : 'accepted', 'hostile URL refused: ' . wp_json_encode( $url ) );
	}
	$ok = communitykit_link_previews_validate_url( 'https://public.test/page?a=1' );
	t_assert( ! is_wp_error( $ok ) && '93.184.216.34' === $ok['ip'] && 443 === $ok['port'], 'a public URL is accepted, pinned to its address' );
	t_assert( ! is_wp_error( communitykit_link_previews_validate_url( 'http://public.test:8080/' ) ), 'port 8080 (allowed by WordPress) is accepted' );
	t_assert( ! is_wp_error( communitykit_link_previews_validate_url( 'http://v6.public.test/' ) ), 'a public IPv6 host is accepted' );
	t_assert( ! is_wp_error( communitykit_link_previews_validate_url( 'http://93.184.216.34/' ) ), 'a public address is accepted' );

	tlp_settings( array( 'link_previews_deny' => 'blocked.test' ) );
	$denied = communitykit_link_previews_validate_url( 'https://sub.blocked.test/' );
	t_equals( 'communitykit_url_denied', is_wp_error( $denied ) ? $denied->get_error_code() : 'accepted', 'the deny list covers subdomains' );
	tlp_settings();
	$filter = function ( $allowed, $url ) {
		return false === strpos( $url, 'nope' );
	};
	add_filter( 'communitykit_link_previews_url_allowed', $filter, 10, 2 );
	t_assert( is_wp_error( communitykit_link_previews_validate_url( 'https://public.test/nope' ) ), 'the filter can refuse a URL' );
	remove_filter( 'communitykit_link_previews_url_allowed', $filter, 10 );

	/*
	 * Requests: redirects, sizes, types, failures.
	 */
	$html_types = array( 'text/html' );
	$max        = COMMUNITYKIT_LINK_PREVIEWS_PAGE_MAX;

	$tlp_http['https://public.test/to-private'] = tlp_response( 302, '', array( 'location' => 'http://127.0.0.1/admin' ) );
	$result                                     = communitykit_link_previews_request( 'https://public.test/to-private', $html_types, $max );
	t_equals( 'communitykit_url_private', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'a redirect to a private address is refused' );
	t_equals( false, in_array( 'http://127.0.0.1/admin', wp_list_pluck( $tlp_calls, 'url' ), true ), 'the private address was never requested' );

	$tlp_http['https://public.test/to-evil'] = tlp_response( 301, '', array( 'location' => 'http://evil.test/' ) );
	$result                                  = communitykit_link_previews_request( 'https://public.test/to-evil', $html_types, $max );
	t_equals( 'communitykit_url_private', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'a redirect to a name resolving privately is refused' );

	$tlp_http['https://public.test/to-file'] = tlp_response( 302, '', array( 'location' => 'file:///etc/passwd' ) );
	$result                                  = communitykit_link_previews_request( 'https://public.test/to-file', $html_types, $max );
	t_equals( 'communitykit_url_scheme', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'a redirect to file: is refused' );

	for ( $i = 1; $i <= 5; $i++ ) {
		$tlp_http[ 'https://public.test/hop' . $i ] = tlp_response( 302, '', array( 'location' => '/hop' . ( $i + 1 ) ) );
	}
	$tlp_http['https://public.test/hop6'] = tlp_page( 'Hop' );
	$result                               = communitykit_link_previews_request( 'https://public.test/hop1', $html_types, $max );
	t_equals( 'communitykit_fetch_redirects', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'more than three redirects are refused' );
	$result = communitykit_link_previews_request( 'https://public.test/hop3', $html_types, $max );
	t_assert( ! is_wp_error( $result ) && 'https://public.test/hop6' === $result['url'], 'three redirects (relative, each checked) are followed' );

	$tlp_calls                            = array();
	$tlp_http['https://public.test/huge'] = tlp_response( 200, '<html><head><title>Huge</title></head>' . str_repeat( 'x', 2 * $max ), array( 'content-type' => 'text/html' ) );
	$result                               = communitykit_link_previews_request( 'https://public.test/huge', $html_types, $max );
	t_assert( ! is_wp_error( $result ) && strlen( $result['body'] ) === $max, 'a huge page is cut at 512 KB' );
	$args = isset( $GLOBALS['tlp_calls'][0] ) ? $GLOBALS['tlp_calls'][0]['args'] : array();
	t_equals( $max, (int) $args['limit_response_size'], 'the transport is asked to stop at 512 KB' );
	t_equals( 5, (int) $args['timeout'], 'a slow server gets 5 seconds' );
	t_equals( 0, (int) $args['redirection'], 'the transport follows no redirect itself' );
	t_equals( true, (bool) $args['reject_unsafe_urls'], 'WordPress\'s own URL check runs too' );

	$tlp_http['https://public.test/slow'] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 5001 milliseconds' );
	$result                               = communitykit_link_previews_request( 'https://public.test/slow', $html_types, $max );
	t_equals( 'communitykit_fetch_failed', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'a timeout is a failure' );

	$tlp_http['https://public.test/json'] = tlp_response( 200, '{"a":1}', array( 'content-type' => 'application/json' ) );
	$result                               = communitykit_link_previews_request( 'https://public.test/json', $html_types, $max );
	t_equals( 'communitykit_fetch_type', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'a wrong content type is refused' );
	$tlp_http['https://public.test/notype'] = tlp_response( 200, '<title>x</title>', array() );
	$result                                 = communitykit_link_previews_request( 'https://public.test/notype', $html_types, $max );
	t_equals( 'communitykit_fetch_type', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'a missing content type is refused' );
	$tlp_http['https://public.test/404'] = tlp_response( 404, 'Not found', array( 'content-type' => 'text/html' ) );
	$result                              = communitykit_link_previews_request( 'https://public.test/404', $html_types, $max );
	t_equals( 'communitykit_fetch_status', is_wp_error( $result ) ? $result->get_error_code() : 'fetched', 'an error status is a failure' );

	// The pin: cURL is told the checked address.
	$pin_target = communitykit_link_previews_validate_url( 'https://public.test/' );
	communitykit_link_previews_pin( $pin_target );
	$socket = 'tcp://public.test:80';
	communitykit_link_previews_pin_socket( $socket );
	t_equals( 'tcp://93.184.216.34:443', $socket, 'the socket transport connects to the checked address' );
	communitykit_link_previews_pin( null );

	/*
	 * The parser.
	 */
	$parsed = communitykit_link_previews_parse( '<html><head><title>Plain &amp; simple</title><meta name="description" content="A  page.  "><meta property="og:image" content="/img/a.png"></head><body><meta property="og:title" content="Body meta"></body></html>', 'https://www.public.test/a/b' );
	t_equals( 'Plain & simple', $parsed['title'], 'parser: <title> when there is no og:title (entities decoded)' );
	t_equals( 'A page.', $parsed['description'], 'parser: meta description, whitespace collapsed' );
	t_equals( 'public.test', $parsed['site'], 'parser: the host as the site name' );
	t_equals( 'https://www.public.test/img/a.png', $parsed['image'], 'parser: a relative picture address made absolute' );
	$parsed = communitykit_link_previews_parse( '<head><meta name="twitter:title" content="Tw"><meta name="twitter:description" content="TD"><meta name="twitter:image" content="javascript:alert(1)"><meta property="og:site_name" content="Site"></head>', 'https://public.test/' );
	t_assert( 'Tw' === $parsed['title'] && 'TD' === $parsed['description'] && 'Site' === $parsed['site'], 'parser: the Twitter card' );
	t_equals( '', $parsed['image'], 'parser: a javascript: picture is dropped' );
	$parsed = communitykit_link_previews_parse( '<head><title><script>alert(1)</script>Safe <b>title</b></title><meta property="og:description" content="&lt;img src=x onerror=alert(1)&gt;Text"></head>', 'https://public.test/' );
	t_equals( 'Safe title', $parsed['title'], 'parser: script and tags in a title are dropped' );
	t_equals( 'Text', $parsed['description'], 'parser: encoded markup in a description is dropped' );
	$parsed = communitykit_link_previews_parse( '<head><meta property="og:title" content="' . str_repeat( 'Long ', 100 ) . '"><meta property="og:description" content="Broken', 'https://public.test/' );
	t_assert( ! is_wp_error( $parsed ) && mb_strlen( $parsed['title'] ) <= 200, 'parser: malformed HTML still reads, the title capped at 200 characters' );
	t_assert( is_wp_error( communitykit_link_previews_parse( '<<<>>> not html', 'https://public.test/' ) ), 'parser: no title, no card' );
	t_assert( is_wp_error( communitykit_link_previews_parse( '', 'https://public.test/' ) ), 'parser: an empty page, no card' );

	/*
	 * URLs of a post.
	 */
	t_equals( array( 'https://public.test/a', 'http://x.test/b?c=1&d=2' ), communitykit_link_previews_urls( 'See https://public.test/a, and <a href="http://x.test/b?c=1&amp;d=2">this</a>.' ), 'urls: in order, punctuation and entities handled' );
	t_equals( true, communitykit_link_previews_is_embed( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ), 'oEmbed: YouTube is an embed' );
	t_equals( true, communitykit_link_previews_is_embed( 'https://vimeo.com/76979871' ), 'oEmbed: Vimeo is an embed' );
	// The patterns the script gets say the same as the server, for each kind.
	wp_oembed_add_provider( 'http://player.public.test/*', 'https://player.public.test/oembed' );
	$tlp_patterns = communitykit_link_previews_embed_patterns();
	wp_oembed_remove_provider( 'http://player.public.test/*' );
	$tlp_matches = function ( $url ) use ( $tlp_patterns ) {
		foreach ( $tlp_patterns as $pattern ) {
			if ( preg_match( $pattern, $url ) ) {
				return true;
			}
		}
		return false;
	};
	t_equals( true, $tlp_matches( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ), 'embed patterns: a provider' );
	t_equals( true, $tlp_matches( 'https://public.test/song.mp3' ), 'embed patterns: an embed handler' );
	t_equals( true, $tlp_matches( 'https://player.public.test/7' ), 'embed patterns: a provider given with an asterisk' );
	t_equals( false, $tlp_matches( 'https://public.test/card' ), 'embed patterns: not an ordinary page' );
	t_equals( array(), array_values( preg_grep( '/^#.*#i?$/', $tlp_patterns, PREG_GREP_INVERT ) ), 'embed patterns: all in the form the script reads' );
	t_equals( 'https://public.test/card', communitykit_link_previews_first_url( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ then https://public.test/card' ), 'oEmbed URLs are skipped for the card' );

	/*
	 * Cache, negative cache.
	 */
	$tlp_http['https://public.test/card']        = tlp_page( 'Card <b>One</b>', 'https://img.public.test/one.png' );
	$tlp_http['https://img.public.test/one.png'] = tlp_response( 200, tlp_png(), array( 'content-type' => 'image/png' ) );
	tlp_flush();
	$tlp_calls    = array();
	$card_preview = communitykit_link_previews_get( 'https://public.test/card' );
	t_assert( ! is_wp_error( $card_preview ) && 'Card One' === $card_preview['title'], 'cache: fetched and read' );
	t_assert( ! is_wp_error( $card_preview ) && '' !== $card_preview['file'] && file_exists( communitykit_link_previews_file_path( $card_preview['file'] ) ), 'picture: copied into the uploads folder' );
	t_assert( ! is_wp_error( $card_preview ) && 0 === strpos( $card_preview['file'], 'communitykit/link-previews/' ), 'picture: in the plugin\'s folder' );
	t_equals( 2, count( $tlp_calls ), 'cache: the page and the picture were fetched once each' );
	communitykit_link_previews_get( 'https://public.test/card' );
	t_equals( 2, count( $tlp_calls ), 'cache: the second time nothing is fetched' );
	$tlp_calls = array();
	communitykit_link_previews_get( 'https://public.test/404' );
	communitykit_link_previews_get( 'https://public.test/404' );
	t_equals( 1, count( $tlp_calls ), 'negative cache: a failure is fetched once' );
	t_equals( true, communitykit_link_previews_is_cached( 'https://public.test/404' ), 'negative cache: remembered' );

	// A picture that is not one.
	$tlp_http['https://img.public.test/fake.png'] = tlp_response( 200, '<?php echo 1; ?>', array( 'content-type' => 'image/png' ) );
	$fake = communitykit_link_previews_store_image( 'https://img.public.test/fake.png' );
	t_equals( 'communitykit_image_invalid', is_wp_error( $fake ) ? $fake->get_error_code() : 'stored', 'picture: bytes that are not a picture are refused' );
	$tlp_http['https://img.public.test/svg'] = tlp_response( 200, '<svg onload="alert(1)"/>', array( 'content-type' => 'image/svg+xml' ) );
	$svg                                     = communitykit_link_previews_store_image( 'https://img.public.test/svg' );
	t_equals( 'communitykit_fetch_type', is_wp_error( $svg ) ? $svg->get_error_code() : 'stored', 'picture: SVG is refused' );

	/*
	 * Rate limit.
	 */
	$ann = tlp_user( 'Ann' );
	$ben = tlp_user( 'Ben' );
	tlp_settings( array( 'link_previews_rate_limit' => 2 ) );
	t_equals( array( true, true, false ), array( communitykit_link_previews_rate_ok( $ann ), communitykit_link_previews_rate_ok( $ann ), communitykit_link_previews_rate_ok( $ann ) ), 'rate limit: two, then refused' );
	t_equals( true, communitykit_link_previews_rate_ok( $ben ), 'rate limit: per member' );
	tlp_settings();

	/*
	 * Storage on posts, pictures and cleanup.
	 */
	$first  = tlp_post( $ann, 'Look https://public.test/card' );
	$second = tlp_post( $ben, 'Me too https://public.test/card' );
	$stored = communitykit_link_previews_attach( $first, 'Look https://public.test/card' );
	communitykit_link_previews_attach( $second, 'Me too https://public.test/card' );
	t_assert( is_array( $stored ) && 'Card One' === $stored['title'], 'storage: the preview is stored on the post' );
	$meta = bp_activity_get_meta( $first, 'communitykit_link_preview', true );
	t_assert( is_array( $meta ) && 'https://public.test/card' === $meta['url'], 'storage: in activity meta communitykit_link_preview' );
	$file = $stored['file'];
	t_equals( $file, bp_activity_get_meta( $second, 'communitykit_link_preview_file', true ), 'storage: both posts share the one picture' );

	$html = communitykit_link_previews_card_html( $stored );
	t_equals( 1, substr_count( $html, '<a ' ), 'card: one link' );
	t_assert( false !== strpos( $html, 'alt=""' ) && false !== strpos( $html, 'loading="lazy"' ), 'card: a decorative, lazy picture' );
	$evil = communitykit_link_previews_card_html(
		array(
			'url'         => 'javascript:alert(1)',
			'title'       => '"><script>alert(1)</script>',
			'description' => '<img src=x onerror=alert(1)>',
			'site'        => '',
			'image'       => '',
			'file'        => '',
		)
	);
	t_assert( false === strpos( $evil, '<script' ) && false === strpos( $evil, '<img src=x' ) && false === strpos( $evil, 'javascript:' ), 'card: everything escaped' );

	bp_activity_delete( array( 'id' => $first ) );
	t_equals( true, file_exists( communitykit_link_previews_file_path( $file ) ), 'cleanup: the picture stays while another post shows it' );
	bp_activity_delete( array( 'id' => $second ) );
	t_equals( false, file_exists( communitykit_link_previews_file_path( $file ) ), 'cleanup: the picture goes with the last post' );
	$again = communitykit_link_previews_get( 'https://public.test/card' );
	t_assert( ! is_wp_error( $again ) && file_exists( communitykit_link_previews_file_path( $again['file'] ) ), 'cleanup: a cached preview whose picture went fetches it again' );

	/*
	 * Removing, editing, oEmbed.
	 */
	$edit_post = tlp_post( $ann, 'https://public.test/card' );
	communitykit_link_previews_attach( $edit_post, 'https://public.test/card', true );
	t_equals( null, communitykit_link_previews_for_activity( $edit_post ), 'removed while writing: no card' );
	t_equals( 'https://public.test/card', bp_activity_get_meta( $edit_post, 'communitykit_link_preview_removed', true ), 'removed while writing: remembered' );
	communitykit_link_previews_attach( $edit_post, 'https://public.test/card edited' );
	t_equals( null, communitykit_link_previews_for_activity( $edit_post ), 'an edit keeps a removed card removed' );

	$tlp_http['https://public.test/two'] = tlp_page( 'Two' );
	communitykit_link_previews_attach( $edit_post, 'now https://public.test/two' );
	t_equals( 'Two', ( communitykit_link_previews_for_activity( $edit_post ) ?? array( 'title' => '' ) )['title'], 'an edit with a new link gets its card' );
	communitykit_link_previews_attach( $edit_post, 'no link any more' );
	t_equals( null, communitykit_link_previews_for_activity( $edit_post ), 'an edit without a link removes the card' );

	$video     = tlp_post( $ann, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' );
	$tlp_calls = array();
	t_equals( null, communitykit_link_previews_attach( $video, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ), 'oEmbed: no card' );
	t_equals( 0, count( $tlp_calls ), 'oEmbed: nothing fetched' );

	// Saving through BuddyPress, as the member.
	wp_set_current_user( $ann );
	$posted                    = bp_activity_post_update(
		array(
			'content' => 'Posted https://public.test/two',
			'user_id' => $ann,
		)
	);
	$t_created['activities'][] = (int) $posted;
	t_assert( null !== communitykit_link_previews_for_activity( (int) $posted ), 'save: a member\'s update gets its card' );
	wp_set_current_user( 0 );
	$other                     = bp_activity_post_update(
		array(
			'content' => 'By CLI https://public.test/two',
			'user_id' => $ben,
		)
	);
	$t_created['activities'][] = (int) $other;
	t_equals( null, communitykit_link_previews_for_activity( (int) $other ), 'save: an update not posted by its author (an import) fetches nothing' );

	/*
	 * The Rich Text Editor's stored form: links are <a href="…">, and at
	 * bp_activity_add the content is still slashed (href=\"…\"), as both
	 * packs send it. The address found must be the bare address.
	 */
	t_equals( array( 'https://public.test/two' ), communitykit_link_previews_urls( wp_slash( 'Read <a href="https://public.test/two">this page</a>' ) ), 'stored form: a slashed link\'s href, without a backslash' );
	t_equals( array( 'https://public.test/two' ), communitykit_link_previews_urls( "Read <a href='https://public.test/two'>this</a>" ), 'stored form: single quotes' );
	t_equals( array( 'https://public.test/card', 'https://public.test/two' ), communitykit_link_previews_urls( wp_slash( 'Typed https://public.test/card and <a href="https://public.test/two">a link</a>' ) ), 'stored form: a typed address and a link, in order' );
	t_equals( array( 'https://public.test/card' ), communitykit_link_previews_urls( '<strong>https://public.test/card</strong> and <em>more</em>' ), 'stored form: an address followed by </strong>' );
	t_equals( array( 'https://public.test/card' ), communitykit_link_previews_urls( wp_slash( '<ul>' . "\n" . '<li>see https://public.test/card\\</li>' . "\n" . '</ul>' ) ), 'stored form: a backslash after an address in a list item is not part of it' );
	t_equals( array( 'https://public.test/b?c=1&d=2' ), communitykit_link_previews_urls( wp_slash( '<a href="https://public.test/b?c=1&amp;d=2">x</a>' ) ), 'stored form: entities in a slashed href' );

	wp_set_current_user( $ann );
	$rich_posts = array(
		'only a link\'s href'   => array( 'Only <a href="https://public.test/two">words</a> here', 'https://public.test/two' ),
		'typed, then a link'    => array( 'https://public.test/card first, then <a href="https://public.test/two">a link</a>', 'https://public.test/card' ),
		'followed by </strong>' => array( 'Bold <strong>https://public.test/two</strong> ok', 'https://public.test/two' ),
	);
	foreach ( $rich_posts as $rich_label => $rich_case ) {
		$rich_id                   = bp_activity_post_update(
			array(
				'content' => wp_slash( $rich_case[0] ),
				'user_id' => $ann,
			)
		);
		$t_created['activities'][] = (int) $rich_id;
		$rich_preview              = communitykit_link_previews_for_activity( (int) $rich_id );
		t_equals( $rich_case[1], is_array( $rich_preview ) ? $rich_preview['url'] : null, 'save, stored form (' . $rich_label . '): the card of the right address' );
		$rich_saved = new BP_Activity_Activity( (int) $rich_id );
		// The preview never rewrites the post (kses may, without the editor's link filter).
		t_assert( false !== strpos( $rich_saved->content, substr( $rich_case[1], 8 ) ) && false === strpos( $rich_saved->content, 'communitykit-link-preview' ), 'save, stored form (' . $rich_label . '): the post content is left alone' );
	}
	wp_set_current_user( 0 );

	// Who may remove.
	$activity = new BP_Activity_Activity( (int) $posted );
	t_equals( true, communitykit_link_previews_user_can_remove( $activity, $ann ), 'remove: the author may' );
	wp_set_current_user( $ben );
	t_equals( false, communitykit_link_previews_user_can_remove( $activity, $ben ), 'remove: another member may not' );
	wp_set_current_user( 0 );
	communitykit_link_previews_remove( (int) $posted, 'https://public.test/two' );
	t_equals( null, communitykit_link_previews_for_activity( (int) $posted ), 'remove: gone' );

	/*
	 * Remote pictures.
	 */
	tlp_settings( array( 'link_previews_images' => 'remote' ) );
	$tlp_http['https://public.test/remote'] = tlp_page( 'Remote', 'https://img.public.test/one.png' );
	$remote                                 = communitykit_link_previews_get( 'https://public.test/remote' );
	t_assert( ! is_wp_error( $remote ) && 'https://img.public.test/one.png' === $remote['image'] && '' === $remote['file'], 'remote pictures: the address is kept, nothing copied' );
	t_assert( ! is_wp_error( $remote ) && false !== strpos( communitykit_link_previews_card_html( $remote ), 'referrerpolicy="no-referrer"' ), 'remote pictures: shown without a referrer' );
	tlp_settings( array( 'link_previews_images' => 'none' ) );
	$tlp_http['https://public.test/none'] = tlp_page( 'None', 'https://img.public.test/one.png' );
	$none                                 = communitykit_link_previews_get( 'https://public.test/none' );
	t_assert( ! is_wp_error( $none ) && '' === $none['image'] && '' === $none['file'], 'no pictures: none' );
	tlp_settings();

	/*
	 * CMP-07: the responsive box.
	 */
	$player = '<iframe title="Video" width="500" height="281" src="https://www.youtube.com/embed/x" allowfullscreen></iframe>';
	$boxed  = communitykit_link_previews_responsive_embed( $player, 'https://www.youtube.com/watch?v=x' );
	t_assert( 0 === strpos( $boxed, '<div class="communitykit-embed" style="aspect-ratio: 500 / 281">' ), 'embed: a player gets a box of its ratio' );
	t_equals( $boxed, communitykit_link_previews_responsive_embed( $boxed ), 'embed: not boxed twice' );
	$post_embed = '<blockquote class="wp-embedded-content">x</blockquote><iframe class="wp-embedded-content" width="500" height="200"></iframe>';
	t_equals( $post_embed, communitykit_link_previews_responsive_embed( $post_embed ), 'embed: WordPress post embeds are left alone' );
	t_equals( '<a href="x">x</a>', communitykit_link_previews_responsive_embed( '<a href="x">x</a>' ), 'embed: no iframe, no box' );
	add_filter(
		'pre_oembed_result',
		function ( $result, $url ) {
			return false !== strpos( $url, 'youtube.com' ) ? '<iframe width="500" height="281" src="https://www.youtube.com/embed/x"></iframe>' : $result;
		},
		10,
		2
	);
	$player_post  = tlp_post( $ann, 'https://www.youtube.com/watch?v=tlp' . wp_rand() );
	$player_reply = bp_activity_new_comment(
		array(
			'activity_id' => $player_post,
			'content'     => 'https://www.youtube.com/watch?v=tlpr' . wp_rand(),
			'user_id'     => $ben,
		)
	);
	$content      = '';
	$reply        = '';
	if ( bp_has_activities(
		array(
			'include'          => $player_post,
			'display_comments' => 'threaded',
			'show_hidden'      => true,
		)
	) ) {
		while ( bp_activities() ) {
			bp_the_activity();
			$content = bp_get_activity_content_body();
			if ( bp_activity_get_comment_count() ) {
				ob_start();
				bp_activity_comments();
				$reply = (string) ob_get_clean();
			}
		}
	}
	t_assert( false !== strpos( $content, 'communitykit-embed' ) && false !== strpos( $content, 'loading="lazy"' ), 'embed: a post in the stream shows a boxed, lazy player' );
	t_assert( false !== strpos( (string) $reply, 'communitykit-embed' ), 'embed: replies too' );
	t_assert( $player_reply > 0, 'embed: the reply was posted' );

	/*
	 * The settings tab: a card like every other module tab, same fields.
	 */
	ob_start();
	communitykit_link_previews_render_tab( 'link_previews' );
	$tlp_tab = (string) ob_get_clean();
	t_assert( false !== strpos( $tlp_tab, 'class="communitykit-admin-card"' ) && false === strpos( $tlp_tab, 'form-table' ), 'tab: the settings are in a card, not a form table' );
	t_assert( false !== strpos( $tlp_tab, 'value="Save changes"' ) && false !== strpos( $tlp_tab, 'Saves the Link Previews settings.' ), 'tab: Save changes and what it saves' );
	t_assert( false !== strpos( $tlp_tab, 'Good to know' ), 'tab: a Good to know list' );
	t_assert( false !== strpos( $tlp_tab, 'name="communitykit_settings[_tab]" value="link-previews"' ), 'tab: saves only its own keys' );
	foreach ( array( 'link_previews_images', 'link_previews_deny', 'link_previews_rate_limit' ) as $tlp_field ) {
		t_assert( false !== strpos( $tlp_tab, 'name="communitykit_settings[' . $tlp_field . ']"' ), 'tab: the field ' . $tlp_field );
	}
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();
t_equals( $t_backup['settings'], get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ), 'cleanup: settings restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Link Previews tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Link Previews tests: %d passed.', $t_passes ) );
