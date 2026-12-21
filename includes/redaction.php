<?php
/**
 * Secret and SMTP AUTH debug transcript redaction helpers.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redact known secrets and their common encoded forms from a text string.
 *
 * Handles raw secrets, base64, rawurlencode, urlencode, JSON-escaped strings,
 * user:secret pairs, and base64 blobs whose decoded payload contains any secret
 * (such as HTTP Basic Auth or SASL PLAIN tokens). Strings shorter than 4 bytes
 * are skipped so ordinary words are not mangled.
 *
 * @param string   $text    Text to sanitize.
 * @param string[] $secrets Secret strings to redact.
 * @return string
 */
function pmpro_smtp_redact_secrets( $text, array $secrets ) {
	if ( ! is_string( $text ) || '' === $text || empty( $secrets ) ) {
		return (string) $text;
	}

	$valid_secrets = array();
	$needles       = array();

	foreach ( $secrets as $secret ) {
		if ( ! is_string( $secret ) || strlen( $secret ) < 4 ) {
			continue;
		}

		$valid_secrets[] = $secret;
		$candidates      = array(
			$secret,
			base64_encode( $secret ),
			rawurlencode( $secret ),
			urlencode( $secret ),
		);

		$json_encoded = json_encode( $secret );
		if ( is_string( $json_encoded ) && strlen( $json_encoded ) >= 2 ) {
			$candidates[] = substr( $json_encoded, 1, -1 );
		}

		$json_unescaped = json_encode( $secret, JSON_UNESCAPED_SLASHES );
		if ( is_string( $json_unescaped ) && strlen( $json_unescaped ) >= 2 ) {
			$candidates[] = substr( $json_unescaped, 1, -1 );
		}

		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && strlen( $candidate ) >= 4 ) {
				$needles[ $candidate ] = strlen( $candidate );
			}
		}
	}

	if ( empty( $valid_secrets ) ) {
		return $text;
	}

	// Replace longest variants first so compound forms (e.g. user:secret or
	// URL-encoded values) are redacted cleanly as a single placeholder.
	arsort( $needles );
	$redacted = str_replace( array_keys( $needles ), '[REDACTED]', $text );

	// Catch base64-encoded credentials that wrap a secret with another value
	// (e.g. Basic Auth "user:secret" or SASL PLAIN "\0user\0secret").
	$callback_redacted = preg_replace_callback(
		'/[A-Za-z0-9+\/]{8,}={0,2}/',
		static function ( $matches ) use ( $valid_secrets ) {
			$decoded = base64_decode( $matches[0], true );
			if ( false === $decoded || '' === $decoded ) {
				return $matches[0];
			}

			foreach ( $valid_secrets as $secret ) {
				if ( false !== strpos( $decoded, $secret ) ) {
					return '[REDACTED]';
				}
			}

			return $matches[0];
		},
		$redacted
	);

	return is_string( $callback_redacted ) ? $callback_redacted : $redacted;
}

/**
 * Redact SMTP AUTH exchanges and secret credentials from an SMTP debug transcript.
 *
 * Strips inline tokens on AUTH commands (PLAIN, LOGIN, CRAM-MD5, XOAUTH2,
 * OAUTHBEARER), redacts client challenge-response lines following AUTH or 334
 * server prompts, and runs pmpro_smtp_redact_secrets() across the result.
 *
 * @param string   $transcript Raw SMTP debug output.
 * @param string[] $secrets    Optional secrets to redact (including credentials and SASL strings).
 * @return string
 */
function pmpro_smtp_redact_smtp_debug( $transcript, array $secrets = array() ) {
	if ( ! is_string( $transcript ) || '' === $transcript ) {
		return '';
	}

	$lines              = preg_split( "/\r\n|\n|\r/", $transcript );
	$sanitized          = array();
	$in_auth_exchange   = false;
	$awaiting_challenge = false;

	foreach ( $lines as $line ) {
		// Server status code lines (e.g. "SERVER -> CLIENT: 334 ..." or "235 ...").
		if ( preg_match( '/(?:^|SERVER\s*->\s*CLIENT:\s*)(\d{3})(?:[\s-]|$)/i', $line, $code_match ) ) {
			$code = (int) $code_match[1];
			if ( 334 === $code ) {
				$in_auth_exchange   = true;
				$awaiting_challenge = true;
			} else {
				$in_auth_exchange   = false;
				$awaiting_challenge = false;
			}
			$sanitized[] = $line;
			continue;
		}

		// Client AUTH command line, with or without an inline credential payload.
		if ( preg_match( '/^(.*?\bAUTH\s+(?:PLAIN|LOGIN|CRAM-MD5|XOAUTH2|OAUTHBEARER|EXTERNAL))(?:\s+(.+))?$/i', $line, $auth_match ) ) {
			$in_auth_exchange   = true;
			$awaiting_challenge = false;
			if ( isset( $auth_match[2] ) && '' !== trim( $auth_match[2] ) ) {
				$sanitized[] = $auth_match[1] . ' [REDACTED]';
			} else {
				$sanitized[] = $line;
			}
			continue;
		}

		// Redact client responses inside an active AUTH exchange or after a 334 prompt.
		if ( $in_auth_exchange || $awaiting_challenge ) {
			$awaiting_challenge = false;
			if ( preg_match( '/^(\[\d+\]\s*)?(CLIENT\s*->\s*SERVER:\s*).+$/i', $line, $client_match ) ) {
				$sanitized[] = $client_match[1] . $client_match[2] . '[REDACTED]';
				continue;
			}

			// Standalone client payload line without a PHPMailer direction prefix.
			if ( '' !== trim( $line ) && false === stripos( $line, 'SERVER -> CLIENT:' ) && false === stripos( $line, 'SMTP ERROR:' ) && false === stripos( $line, 'Connection:' ) ) {
				$sanitized[] = '[REDACTED]';
				continue;
			}
		}

		$sanitized[] = $line;
	}

	$result = implode( "\n", $sanitized );

	return pmpro_smtp_redact_secrets( $result, $secrets );
}

/**
 * Collect all configured secrets across registered connectors for redaction.
 *
 * Includes both effective values (constant-overridden or saved) and raw saved
 * database values, plus Basic Auth and SASL PLAIN credential combinations.
 *
 * @return string[]
 */
function pmpro_smtp_collect_secrets() {
	$secrets    = array();
	$connectors = pmpro_smtp_get_connectors();

	foreach ( $connectors as $slug => $connector ) {
		foreach ( $connector->get_secrets() as $secret ) {
			if ( is_string( $secret ) && strlen( $secret ) >= 4 ) {
				$secrets[ $secret ] = true;
			}
		}

		// Also include raw DB values in case a constant overrides a previously saved secret.
		$raw_settings = get_option( 'pmpro_smtp_connector_' . $slug, array() );
		if ( is_array( $raw_settings ) ) {
			foreach ( $connector->get_settings_fields() as $field ) {
				if ( empty( $field['sensitive'] ) || empty( $field['key'] ) ) {
					continue;
				}
				$key = $field['key'];
				if ( isset( $raw_settings[ $key ] ) && is_string( $raw_settings[ $key ] ) && strlen( $raw_settings[ $key ] ) >= 4 ) {
					$secrets[ $raw_settings[ $key ] ] = true;
				}
			}
		}
	}

	return array_keys( $secrets );
}

/**
 * Redact secrets from wp_mail_failed errors before other listeners log them.
 *
 * Hooked at priority 1 so PMPro's Email Log and debug capture receive sanitized
 * messages even on the native PHPMailer path.
 *
 * @param WP_Error $error Mail failure object.
 * @return void
 */
function pmpro_smtp_redact_wp_mail_failed( $error ) {
	if ( ! is_wp_error( $error ) || empty( $error->errors ) ) {
		return;
	}

	$secrets = pmpro_smtp_collect_secrets();
	if ( empty( $secrets ) ) {
		return;
	}

	foreach ( $error->errors as $code => $messages ) {
		if ( ! is_array( $messages ) ) {
			continue;
		}
		foreach ( $messages as $index => $message ) {
			if ( is_string( $message ) ) {
				$error->errors[ $code ][ $index ] = pmpro_smtp_redact_secrets( $message, $secrets );
			}
		}
	}
}
add_action( 'wp_mail_failed', 'pmpro_smtp_redact_wp_mail_failed', 1 );
