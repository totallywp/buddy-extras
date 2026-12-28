<?php
/**
 * Link Previews: safe retrieval of a page or a picture (docs/features/link-previews.md,
 * "Safe retrieval").
 *
 * Every URL is checked before each request and after each redirect: http or
 * https only, a standard port, no credentials, a host name (no IP address in
 * a decimal, octal or hexadecimal disguise) whose every DNS address is
 * public; the connection is then pinned to the checked address, so a second
 * DNS answer (DNS rebinding) cannot send it elsewhere. Short timeout, a size
 * cap, the expected content type only.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seconds a request may take.
 */
const COMMUNITYKIT_LINK_PREVIEWS_TIMEOUT = 5;

/**
 * Bytes read of a page.
 */
const COMMUNITYKIT_LINK_PREVIEWS_PAGE_MAX = 524288;

/**
 * Bytes read of a picture.
 */
const COMMUNITYKIT_LINK_PREVIEWS_IMAGE_MAX = 2097152;

/**
 * Redirects followed (each one checked again).
 */
const COMMUNITYKIT_LINK_PREVIEWS_MAX_REDIRECTS = 3;

/**
 * Whether an IP address (v4 or v6) is a public one: not private, loopback,
 * link-local (cloud metadata), shared, documentation, multicast, reserved,
 * or a v6 form that carries such a v4 address.
 *
 * @since 1.5.0
 *
 * @param string $ip Address.
 * @return bool
 */
function communitykit_link_previews_ip_is_public( $ip ) {
	$ip = trim( (string) $ip, '[] ' );
	if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}
	$bin = inet_pton( $ip );
	if ( false === $bin ) {
		return false;
	}

	if ( 16 === strlen( $bin ) ) {
		$zero10 = str_repeat( "\0", 10 );
		// IPv4-mapped (::ffff:a.b.c.d) and NAT64 (64:ff9b::a.b.c.d): judge the v4 address.
		$head = substr( $bin, 0, 12 );
		if ( in_array( $head, array( $zero10 . "\xff\xff", "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) ), true ) ) {
			return communitykit_link_previews_ip_is_public( (string) inet_ntop( substr( $bin, 12 ) ) );
		}
		// 6to4 (2002:aabb:ccdd::): the v4 address it tunnels to.
		if ( "\x20\x02" === substr( $bin, 0, 2 ) && ! communitykit_link_previews_ip_is_public( (string) inet_ntop( substr( $bin, 2, 4 ) ) ) ) {
			return false;
		}
		$blocked = array(
			'::/96',          // Unspecified, loopback, IPv4-compatible.
			'100::/64',       // Discard.
			'2001::/23',      // IETF protocol assignments (Teredo, ORCHID, ...).
			'2001:db8::/32',  // Documentation.
			'fc00::/7',       // Unique local.
			'fe80::/10',      // Link-local.
			'fec0::/10',      // Site-local (deprecated).
			'ff00::/8',       // Multicast.
		);
	} else {
		$blocked = array(
			'0.0.0.0/8',
			'10.0.0.0/8',
			'100.64.0.0/10',   // Shared address space (carrier-grade NAT).
			'127.0.0.0/8',
			'169.254.0.0/16',  // Link-local, cloud metadata (169.254.169.254).
			'172.16.0.0/12',
			'192.0.0.0/24',
			'192.0.2.0/24',
			'192.88.99.0/24',
			'192.168.0.0/16',
			'198.18.0.0/15',
			'198.51.100.0/24',
			'203.0.113.0/24',
			'224.0.0.0/4',     // Multicast.
			'240.0.0.0/4',     // Reserved, broadcast.
		);
	}

	foreach ( $blocked as $range ) {
		list( $net, $bits ) = explode( '/', $range );
		$net_bin            = inet_pton( $net );
		if ( false === $net_bin || strlen( $net_bin ) !== strlen( $bin ) ) {
			continue;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			continue;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return false;
		}
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
		if ( ( ord( $bin[ $bytes ] ) & $mask ) === ( ord( $net_bin[ $bytes ] ) & $mask ) ) {
			return false;
		}
	}

	return true;
}

/**
 * The host's addresses (A and AAAA).
 *
 * @since 1.5.0
 *
 * @param string $host Host name.
 * @return string[]
 */
function communitykit_link_previews_resolve( $host ) {
	/**
	 * Short-circuits DNS: return an array of addresses to use them instead
	 * (tests; a site with its own resolver). Every address is still checked.
	 *
	 * @since 1.5.0
	 *
	 * @param string[]|null $addresses Null to ask DNS.
	 * @param string        $host      Host name.
	 */
	$addresses = apply_filters( 'communitykit_link_previews_resolve', null, $host );
	if ( is_array( $addresses ) ) {
		return array_values( array_filter( array_map( 'strval', $addresses ) ) );
	}

	$addresses = array();
	$v4        = gethostbynamel( $host . '.' );
	if ( is_array( $v4 ) ) {
		$addresses = $v4;
	}
	if ( function_exists( 'dns_get_record' ) ) {
		$v6 = @dns_get_record( $host . '.', DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed lookup warns; an empty answer is the result.
		foreach ( is_array( $v6 ) ? $v6 : array() as $record ) {
			if ( ! empty( $record['ipv6'] ) ) {
				$addresses[] = (string) $record['ipv6'];
			}
		}
	}
	return $addresses;
}

/**
 * The domains the site owner keeps from being fetched.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function communitykit_link_previews_denied_hosts() {
	$list = function_exists( 'communitykit_get_setting' ) ? (string) communitykit_get_setting( 'link_previews_deny' ) : '';
	return array_values( array_filter( array_map( 'trim', explode( "\n", $list ) ) ) );
}

/**
 * Checks a URL before it is fetched.
 *
 * @since 1.5.0
 *
 * @param string $url URL.
 * @return array|WP_Error `url`, `host`, `port`, `ip` (the address to connect to).
 */
function communitykit_link_previews_validate_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
		return new WP_Error( 'communitykit_url_invalid', 'Not a URL.' );
	}
	if ( preg_match( '#^([a-z][a-z0-9+.-]*):#i', $url, $scheme ) && ! in_array( strtolower( $scheme[1] ), array( 'http', 'https' ), true ) ) {
		return new WP_Error( 'communitykit_url_scheme', 'Only http and https.' );
	}
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return new WP_Error( 'communitykit_url_invalid', 'Not a URL.' );
	}
	$scheme = strtolower( $parts['scheme'] );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return new WP_Error( 'communitykit_url_scheme', 'Only http and https.' );
	}
	if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return new WP_Error( 'communitykit_url_credentials', 'No credentials in URLs.' );
	}

	$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
	/** This filter is documented in wp-includes/http.php (wp_http_validate_url()). */
	$ports = (array) apply_filters( 'http_allowed_safe_ports', array( 80, 443, 8080 ), $parts['host'], $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, applied as wp_http_validate_url() does.
	if ( ! in_array( $port, array_map( 'intval', $ports ), true ) ) {
		return new WP_Error( 'communitykit_url_port', 'Not a standard port.' );
	}

	$host = strtolower( rtrim( $parts['host'], '.' ) );
	$ip   = trim( $host, '[]' );
	if ( false !== filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		// An address written as the host: checked as it is, nothing to resolve.
		if ( ! communitykit_link_previews_ip_is_public( $ip ) ) {
			return new WP_Error( 'communitykit_url_private', 'Not a public address.' );
		}
		$addresses = array( $ip );
	} else {
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host ) ) {
			return new WP_Error( 'communitykit_url_host', 'Not a host name.' );
		}
		// 2130706433, 0177.0.0.1, 0x7f.1 ...: numbers that resolvers read as addresses.
		$labels = explode( '.', $host );
		if ( preg_match( '/^(?:0x[0-9a-f]*|[0-9]+)$/', (string) end( $labels ) ) ) {
			return new WP_Error( 'communitykit_url_numeric', 'An address in disguise.' );
		}
		if ( preg_match( '/(?:^|\.)(?:localhost|local|localdomain|internal|intranet|home\.arpa|arpa)$/', $host ) ) {
			return new WP_Error( 'communitykit_url_private', 'Not a public host.' );
		}
		$addresses = communitykit_link_previews_resolve( $host );
		if ( ! $addresses ) {
			return new WP_Error( 'communitykit_url_dns', 'The host does not resolve.' );
		}
		foreach ( $addresses as $address ) {
			if ( ! communitykit_link_previews_ip_is_public( $address ) ) {
				return new WP_Error( 'communitykit_url_private', 'The host resolves to a private address.' );
			}
		}
	}

	foreach ( communitykit_link_previews_denied_hosts() as $denied ) {
		$suffix = '.' . $denied;
		if ( $denied === $host || substr( $host, -strlen( $suffix ) ) === $suffix ) {
			return new WP_Error( 'communitykit_url_denied', 'The site does not fetch this domain.' );
		}
	}

	/**
	 * Whether a URL may be fetched for a preview (after every check above).
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $allowed True.
	 * @param string $url     URL.
	 * @param string $host    Host.
	 */
	if ( ! apply_filters( 'communitykit_link_previews_url_allowed', true, $url, $host ) ) {
		return new WP_Error( 'communitykit_url_denied', 'The site does not fetch this URL.' );
	}

	return array(
		'url'  => $url,
		'host' => $host,
		'port' => $port,
		'ip'   => (string) reset( $addresses ),
	);
}

/**
 * The address a running request is pinned to (`host`, `port`, `ip`), or null.
 *
 * @since 1.5.0
 *
 * @param array|null|false $set Array or null to set it, false to read.
 * @return array|null
 */
function communitykit_link_previews_pin( $set = false ) {
	static $pin = null;
	if ( false !== $set ) {
		$pin = $set;
	}
	return $pin;
}

/**
 * cURL: connect to the checked address, not to a new DNS answer.
 *
 * A security measure against DNS rebinding (server-side request forgery).
 * communitykit_link_previews_validate_url() resolves the host of a link a
 * member posted and refuses private, reserved and local addresses. Without
 * pinning, cURL would resolve the host a second time when it connects, and
 * a hostile DNS server could then answer with an internal address (the
 * site's own network, a cloud metadata service). The request itself is
 * still made with wp_safe_remote_get(); this runs only on WordPress's own
 * http_api_curl action, only for the duration of one link preview request
 * (added and removed around it), and changes only that handle: it resolves
 * the host to the checked address (CURLOPT_RESOLVE), turns off redirects
 * inside the transport, since every hop is checked here, and allows only
 * http and https. WordPress has no API for this, so curl_setopt() is used
 * directly on the handle WordPress passes in.
 *
 * @since 1.5.0
 *
 * @param resource|object $handle cURL handle, from the http_api_curl action.
 */
function communitykit_link_previews_pin_curl( $handle ) {
	$pin = communitykit_link_previews_pin();
	if ( ! $pin || ! defined( 'CURLOPT_RESOLVE' ) ) {
		return;
	}
	$ip = false !== strpos( $pin['ip'], ':' ) ? '[' . $pin['ip'] . ']' : $pin['ip'];
	curl_setopt( $handle, CURLOPT_RESOLVE, array( $pin['host'] . ':' . $pin['port'] . ':' . $ip ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- DNS pinning on WordPress's own handle (http_api_curl); see the function's description.
	// No redirects inside the transport: each hop is checked here.
	curl_setopt( $handle, CURLOPT_FOLLOWLOCATION, false ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- DNS pinning, as above.
	if ( defined( 'CURLOPT_PROTOCOLS' ) && defined( 'CURLPROTO_HTTP' ) && defined( 'CURLPROTO_HTTPS' ) ) {
		curl_setopt( $handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- DNS pinning, as above.
	}
}

/**
 * The socket transport (without cURL): plain http connects to the checked
 * address; for https (the certificate is checked against the host name) the
 * host is resolved again just before the connection and refused unless every
 * address is still public.
 *
 * @since 1.5.0
 *
 * @param string $remote_socket Socket address, by reference.
 */
function communitykit_link_previews_pin_socket( &$remote_socket ) {
	$pin = communitykit_link_previews_pin();
	if ( ! $pin ) {
		return;
	}
	if ( 0 === strpos( $remote_socket, 'tcp://' ) ) {
		$ip            = false !== strpos( $pin['ip'], ':' ) ? '[' . $pin['ip'] . ']' : $pin['ip'];
		$remote_socket = 'tcp://' . $ip . ':' . $pin['port'];
		return;
	}
	if ( false === filter_var( $pin['host'], FILTER_VALIDATE_IP ) ) {
		foreach ( communitykit_link_previews_resolve( $pin['host'] ) as $address ) {
			if ( ! communitykit_link_previews_ip_is_public( $address ) ) {
				$remote_socket = 'tcp://0.0.0.0:0';
				return;
			}
		}
	}
}

/**
 * Fetches a URL under the rules above, following at most three redirects,
 * each checked again.
 *
 * @since 1.5.0
 *
 * @param string   $url   URL.
 * @param string[] $types Accepted content types (`text/html`, `image/png`, ...).
 * @param int      $max   Bytes read at most.
 * @return array|WP_Error `url` (after redirects), `type`, `body`.
 */
function communitykit_link_previews_request( $url, array $types, $max ) {
	$hops = 0;

	while ( true ) {
		$target = communitykit_link_previews_validate_url( $url );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		communitykit_link_previews_pin( $target );
		add_action( 'http_api_curl', 'communitykit_link_previews_pin_curl', 99 );
		add_action( 'requests-fsockopen.remote_socket', 'communitykit_link_previews_pin_socket', 99 );
		$response = wp_safe_remote_get(
			$target['url'],
			array(
				'timeout'             => COMMUNITYKIT_LINK_PREVIEWS_TIMEOUT,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => (int) $max,
				'user-agent'          => 'Mozilla/5.0 (compatible; CommunityKitLinkPreview/1.0; +' . home_url( '/' ) . ')',
				'headers'             => array( 'Accept' => implode( ', ', $types ) . ';q=0.9, */*;q=0.1' ),
			)
		);
		remove_action( 'http_api_curl', 'communitykit_link_previews_pin_curl', 99 );
		remove_action( 'requests-fsockopen.remote_socket', 'communitykit_link_previews_pin_socket', 99 );
		communitykit_link_previews_pin( null );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'communitykit_fetch_failed', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && $code < 400 ) {
			$location = wp_remote_retrieve_header( $response, 'location' );
			$location = is_array( $location ) ? (string) end( $location ) : (string) $location;
			if ( '' === $location ) {
				return new WP_Error( 'communitykit_fetch_status', 'A redirect without a target.' );
			}
			if ( ++$hops > COMMUNITYKIT_LINK_PREVIEWS_MAX_REDIRECTS ) {
				return new WP_Error( 'communitykit_fetch_redirects', 'Too many redirects.' );
			}
			$url = WP_Http::make_absolute_url( $location, $target['url'] );
			continue;
		}
		if ( 200 !== $code ) {
			return new WP_Error( 'communitykit_fetch_status', 'HTTP ' . $code );
		}

		$type = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $response, 'content-type' ) )[0] ) );
		if ( ! in_array( $type, $types, true ) ) {
			return new WP_Error( 'communitykit_fetch_type', 'Unexpected content type.' );
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > $max ) {
			// A transport (or a stub) that ignored the limit: cut it here.
			$body = substr( $body, 0, (int) $max );
		}

		return array(
			'url'  => $target['url'],
			'type' => $type,
			'body' => $body,
		);
	}
}
