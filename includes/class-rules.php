<?php
/**
 * Decisions without WordPress: addresses, masking, redirect targets, links and report input.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions.parse_url_parse_url -- loaded without WordPress by the tests.

/**
 * Pure functions, covered by tests/RulesTest.php.
 */
class Rules {

	const MAX_PATH = 1000;

	const TYPES = array( 'broken_link', 'page_error', 'broken_image', 'wrong_price', 'wrong_info', 'download', 'other' );

	const STATUSES = array( 'open', 'progress', 'resolved', 'spam', 'duplicate' );

	const MIN_MESSAGE = 10;

	const MAX_MESSAGE = 1000;

	/**
	 * Remove control characters and invalid UTF-8.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = (string) $text;

		if ( 1 !== preg_match( '//u', $text ) ) {
			$text = (string) preg_replace( '/[^\x20-\x7E]+/', '', $text );
		}

		return (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $text );
	}

	/**
	 * Lower case.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Cut to a number of characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	public static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max, 'UTF-8' ) : substr( $text, 0, $max );
	}

	/**
	 * Split a request URI into a normalized path, relative to the home folder, and the raw query.
	 *
	 * Repeated slashes collapse and the trailing slash is dropped, so that one address is counted once.
	 *
	 * @param string $uri       Request URI, starting with a slash.
	 * @param string $home_path Path of the home address, such as "/shop".
	 * @return array Path (starting with a slash) and query.
	 */
	public static function split( $uri, $home_path = '' ) {
		$uri   = self::clean( trim( (string) $uri ) );
		$uri   = explode( '#', $uri, 2 )[0];
		$parts = explode( '?', $uri, 2 );
		$path  = self::clean( rawurldecode( $parts[0] ) );
		$path  = '/' . ltrim( (string) preg_replace( '#[/\\\\]{1,}#', '/', $path ), '/' );
		$home  = rtrim( (string) $home_path, '/' );

		if ( '' !== $home && ( 0 === strpos( $path, $home . '/' ) || $path === $home ) ) {
			$path = '/' . ltrim( (string) substr( $path, strlen( $home ) ), '/' );
		}

		if ( '/' !== $path ) {
			$path = rtrim( $path, '/' );
		}

		return array( self::cut( $path, self::MAX_PATH ), isset( $parts[1] ) ? self::cut( $parts[1], self::MAX_PATH ) : '' );
	}

	/**
	 * Replace a value that identifies a person or grants access.
	 *
	 * @param string $value One path segment or query value, already decoded.
	 * @return string The value, or a placeholder.
	 */
	public static function mask_value( $value ) {
		$value = (string) $value;

		if ( preg_match( '/[^\s@\/]+(@|%40)[^\s@\/]+\.[a-z]{2,}/i', $value ) ) {
			return '{email}';
		}

		// Phone numbers, card-like and identity-like numbers.
		if ( preg_match( '/^\+?[\d\s().-]{9,}$/', $value ) && preg_match_all( '/\d/', $value ) >= 9 ) {
			return '{number}';
		}

		$name = (string) preg_replace( '/\.(html?|php|aspx?|jpe?g|png|gif|webp|svg|pdf|zip)$/i', '', $value );

		// UUID, long hexadecimal strings and signed tokens (three long parts joined by dots).
		if ( preg_match( '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $name )
			|| preg_match( '/(?<![0-9a-z])(?=[a-f]*\d)[0-9a-f]{16,}(?![0-9a-z])/i', $name )
			|| preg_match( '/^[\w-]{10,}\.[\w-]{10,}\.[\w-]{10,}$/', $name ) ) {
			return '{token}';
		}

		// Random strings: long, letters and digits mixed, not a readable slug of words.
		foreach ( preg_split( '/[-_.\s,+]+/', $name ) as $word ) {
			$mixed = preg_match( '/\d/', $word ) && preg_match( '/[a-z]/i', $word );

			if ( ( strlen( $word ) >= 20 && $mixed ) || ( strlen( $word ) >= 12 && $mixed && preg_match( '/[a-z]/', $word ) && preg_match( '/[A-Z]/', $word ) ) ) {
				return '{token}';
			}
		}

		return $value;
	}

	/**
	 * Mask the segments of a path.
	 *
	 * @param string $path Decoded path.
	 * @return string
	 */
	public static function mask_path( $path ) {
		$parts  = explode( '/', (string) $path );
		$secret = false;

		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}

			// What follows "reset", "token" and the like is a key, whatever it looks like.
			$parts[ $i ] = $secret && strlen( $part ) >= 6 && preg_match( '/\d/', $part ) ? '{token}' : self::mask_value( $part );
			$secret      = (bool) preg_match( '/^(reset|reset-password|lost-password|token|key|activate|verify|confirm|unsubscribe|session)$/i', $part );
		}

		return self::cut( implode( '/', $parts ), self::MAX_PATH );
	}

	/**
	 * Query string without advertising parameters and with personal values hidden.
	 *
	 * @param string $query Raw query without "?".
	 * @return string
	 */
	public static function mask_query( $query ) {
		$out = array();

		foreach ( array_slice( explode( '&', (string) $query ), 0, 20 ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}

			$bits  = explode( '=', $pair, 2 );
			$name  = self::clean( urldecode( $bits[0] ) );
			$value = isset( $bits[1] ) ? self::clean( urldecode( $bits[1] ) ) : null;

			if ( preg_match( '/^(utm_|fbclid$|gclid$|gbraid$|wbraid$|msclkid$|mc_cid$|mc_eid$|_ga|_gl$)/i', $name ) ) {
				continue;
			}

			$name = self::mask_value( $name );

			if ( null === $value ) {
				$out[] = $name;
				continue;
			}

			$sensitive = preg_match( '/(e-?mail|token|key|auth|pass|pwd|secret|sig|nonce|session|sid$|hash|phone|tel$|name|user|login|code|otp|address|^s$|search)/i', $name );
			$out[]     = $name . '=' . ( $sensitive && '' !== $value ? '{hidden}' : self::mask_value( $value ) );
		}

		return self::cut( implode( '&', $out ), 500 );
	}

	/**
	 * Whether a path matches one of the "never log" patterns.
	 *
	 * A pattern that starts with a slash is matched against the whole path, any other against its end.
	 *
	 * @param string   $path     Path.
	 * @param string[] $patterns Patterns with "*".
	 * @return bool
	 */
	public static function ignored( $path, array $patterns ) {
		foreach ( $patterns as $pattern ) {
			$pattern = trim( (string) $pattern );

			if ( '' === $pattern ) {
				continue;
			}

			$regex = str_replace( '\*', '.*', preg_quote( $pattern, '#' ) );
			$regex = '/' === $pattern[0] ? '#^' . $regex . '$#i' : '#' . $regex . '$#i';

			if ( preg_match( $regex, $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a user agent is a robot. The agent is only looked at, never stored.
	 *
	 * @param string $agent User agent.
	 * @return bool
	 */
	public static function is_bot( $agent ) {
		return '' === trim( (string) $agent )
			|| (bool) preg_match( '/bot\b|bot[\/;_-]|crawl|spider|slurp|curl|wget|python|java\/|go-http|libwww|scan|monitor|headless|facebookexternalhit|preview|feedfetcher|httpclient/i', (string) $agent );
	}

	/**
	 * Host and port of an http(s) address, lower case, default ports left out.
	 *
	 * @param string $url Address.
	 * @return string Empty when it is not an http(s) address or carries a user name.
	 */
	public static function host( $url ) {
		$parts = parse_url( (string) $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}

		$port = isset( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) ? ':' . (int) $parts['port'] : '';

		return strtolower( $parts['host'] ) . $port;
	}

	/**
	 * Turn what the shop manager typed into a path on this site, or nothing.
	 *
	 * The result is relative to the home address and is only ever appended to it, so a redirect
	 * cannot lead to another site.
	 *
	 * @param string $input Path or full address.
	 * @param string $home  Home address.
	 * @return string Starts with one slash; empty when refused.
	 */
	public static function internal_target( $input, $home ) {
		$input = trim( self::clean( $input ) );
		$home  = rtrim( (string) $home, '/' );
		$parts = parse_url( $home );
		$base  = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';

		if ( '' === $input || false !== strpos( $input, '\\' ) || preg_match( '/\s/', $input ) || strlen( $input ) > self::MAX_PATH ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $input ) ) {
			if ( '' === self::host( $input ) || self::host( $input ) !== self::host( $home ) ) {
				return '';
			}

			$url  = parse_url( $input );
			$path = isset( $url['path'] ) ? $url['path'] : '/';

			if ( '' !== $base ) {
				if ( 0 !== strpos( $path . '/', $base . '/' ) ) {
					return '';
				}

				$path = (string) substr( $path, strlen( $base ) );
			}

			$input = '/' . ltrim( $path, '/' ) . ( isset( $url['query'] ) ? '?' . $url['query'] : '' );
		}

		if ( '/' !== $input[0] || 0 === strpos( $input, '//' ) ) {
			return '';
		}

		$path = rawurldecode( explode( '?', $input, 2 )[0] );

		if ( 0 === strpos( $path, '//' ) || false !== strpos( $path, '\\' ) || preg_match( '#/(wp-admin|wp-login\.php)#i', $path ) || preg_match( '#(^|/)\.\.?(/|$)#', $path ) ) {
			return '';
		}

		return $input;
	}

	/**
	 * Comparison form of a path: decoded, no trailing slash, lower case.
	 *
	 * @param string $path Path with an optional query.
	 * @return string
	 */
	public static function key( $path ) {
		$split = self::split( $path );

		return self::lower( $split[0] . ( '' !== $split[1] ? '?' . $split[1] : '' ) );
	}

	/**
	 * Why a redirect cannot be saved.
	 *
	 * Targets that are redirected themselves are refused, so chains and loops cannot be built.
	 *
	 * @param string $source Source path.
	 * @param string $target Target from internal_target().
	 * @param array  $keys   Comparison keys of the existing sources, as array keys.
	 * @return string "", "home", "masked", "target", "same" or "chain".
	 */
	public static function redirect_problem( $source, $target, array $keys ) {
		if ( '/' !== substr( (string) $source, 0, 1 ) || '/' === self::key( $source ) ) {
			return 'home';
		}

		if ( preg_match( '/\{(email|token|number|hidden)\}/', (string) $source ) ) {
			return 'masked';
		}

		if ( '' === $target ) {
			return 'target';
		}

		$from = self::key( $source );
		$to   = self::key( $target );

		if ( $from === $to || self::key( explode( '?', $target, 2 )[0] ) === $from ) {
			return 'same';
		}

		return isset( $keys[ $to ] ) || isset( $keys[ self::key( explode( '?', $target, 2 )[0] ) ] ) ? 'chain' : '';
	}

	/**
	 * Links and images of a piece of HTML.
	 *
	 * @param string $html HTML.
	 * @return string[] Addresses as written, without repeats.
	 */
	public static function links( $html ) {
		preg_match_all( '/<(?:a|img|source|video|audio|iframe)\b[^>]*?\s(?:href|src)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', (string) $html, $found, PREG_SET_ORDER );

		$out = array();

		foreach ( $found as $match ) {
			$url = trim( html_entity_decode( (string) end( $match ), ENT_QUOTES, 'UTF-8' ) );

			if ( '' === $url || '#' === $url[0] || false !== strpos( $url, '{' ) || false !== strpos( $url, '[' ) ) {
				continue;
			}

			// Only web addresses: no mailto, tel, javascript or data.
			if ( preg_match( '/^([a-z][a-z0-9+.-]*):/i', $url, $scheme ) && ! in_array( strtolower( $scheme[1] ), array( 'http', 'https' ), true ) ) {
				continue;
			}

			$out[ $url ] = $url;
		}

		return array_values( $out );
	}

	/**
	 * Full address of a link found in a page.
	 *
	 * @param string $url  Link.
	 * @param string $home Home address.
	 * @param string $page Address of the page that carries the link.
	 * @return string
	 */
	public static function absolute( $url, $home, $page ) {
		$url = explode( '#', (string) $url, 2 )[0];

		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}

		$parts  = parse_url( (string) $home );
		$origin = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . ( isset( $parts['host'] ) ? $parts['host'] : '' )
			. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $url, '//' ) ) {
			return ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . ':' . $url;
		}

		if ( 0 === strpos( $url, '/' ) ) {
			return $origin . $url;
		}

		return rtrim( explode( '?', (string) $page, 2 )[0], '/' ) . '/' . $url;
	}

	/**
	 * What an HTTP status says about a link.
	 *
	 * @param int $code Status code; 0 when there was no answer.
	 * @return string "ok", "missing", "error", "silent" or "unchecked".
	 */
	public static function verdict( $code ) {
		$code = (int) $code;

		if ( 0 === $code ) {
			return 'silent';
		}

		if ( 404 === $code || 410 === $code ) {
			return 'missing';
		}

		if ( $code >= 500 ) {
			return 'error';
		}

		return $code >= 400 ? 'unchecked' : 'ok';
	}

	/**
	 * Check the fields of a report.
	 *
	 * @param array $input   Keys type, message, email, consent.
	 * @param bool  $consent Whether an e-mail address needs a ticked box.
	 * @return string "", or the first field that is wrong: "type", "short", "long", "links", "email" or "consent".
	 */
	public static function report_problem( array $input, $consent = true ) {
		$type    = isset( $input['type'] ) && is_string( $input['type'] ) ? $input['type'] : '';
		$message = isset( $input['message'] ) && is_string( $input['message'] ) ? trim( $input['message'] ) : '';
		$email   = isset( $input['email'] ) && is_string( $input['email'] ) ? trim( $input['email'] ) : '';

		if ( ! in_array( $type, self::TYPES, true ) ) {
			return 'type';
		}

		if ( self::length( $message ) < self::MIN_MESSAGE ) {
			return 'short';
		}

		if ( self::length( $message ) > self::MAX_MESSAGE ) {
			return 'long';
		}

		if ( preg_match_all( '#https?://|www\.#i', $message ) > 3 ) {
			return 'links';
		}

		if ( '' !== $email ) {
			if ( strlen( $email ) > 100 || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
				return 'email';
			}

			if ( $consent && empty( $input['consent'] ) ) {
				return 'consent';
			}
		}

		return '';
	}

	/**
	 * A posted record number: digits only, anything else is 0.
	 *
	 * @param mixed $value Input.
	 * @return int
	 */
	public static function id( $value ) {
		return is_scalar( $value ) && preg_match( '/^[1-9]\d{0,17}$/D', (string) $value ) ? (int) $value : 0;
	}

	/**
	 * What makes two reports the same: where and who, and the words apart from case and spacing.
	 *
	 * @param array  $where   Type, page, product, order, user, e-mail.
	 * @param string $message Message.
	 * @return string
	 */
	public static function fingerprint( array $where, $message ) {
		$words = trim( (string) preg_replace( '/\s+/', ' ', self::lower( (string) $message ) ) );

		return md5( implode( "\n", $where ) . "\n" . $words );
	}

	/**
	 * Text written by a visitor, with web addresses that e-mail programs do not turn into links.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function unlink_text( $text ) {
		return (string) preg_replace( array( '#://#', '#\bwww\.#i' ), array( '[:]//', 'www[.]' ), (string) $text );
	}

	/**
	 * A mailto address that cannot carry further fields such as cc or body.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	public static function mailto( $email ) {
		return 'mailto:' . str_replace( '%40', '@', rawurlencode( (string) $email ) );
	}

	/**
	 * A number setting inside its limits.
	 *
	 * @param mixed $value    Input.
	 * @param int   $min      Lowest.
	 * @param int   $max      Highest.
	 * @param int   $fallback Used for anything that is not a plain whole number.
	 * @return int
	 */
	public static function bounded( $value, $min, $max, $fallback ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( ! preg_match( '/^\d{1,9}$/D', $value ) ) {
			return $fallback;
		}

		return max( $min, min( $max, (int) $value ) );
	}
}
