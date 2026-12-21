<?php
/**
 * Language-independent SMTP diagnostic error hints.
 *
 * Matches numeric RFC 5321/4954 SMTP status codes, SMTP command context, and
 * socket/TLS markers rather than localized PHPMailer prose.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return an actionable, translated hint for a failed test email.
 *
 * @param string $error_message Primary error message from wp_mail_failed or connector.
 * @param string $debug_log     Optional SMTP debug transcript.
 * @param array  $context       Optional context: { connector?: string, host?: string, port?: int, encryption?: string }.
 * @return string Actionable hint, or empty string when no specific hint matches.
 */
function pmpro_smtp_get_error_hint( $error_message, $debug_log = '', array $context = array() ) {
	$error_message = (string) $error_message;
	$debug_log     = (string) $debug_log;
	$connector     = isset( $context['connector'] ) ? (string) $context['connector'] : 'generic';
	$host          = isset( $context['host'] ) ? (string) $context['host'] : '';

	$parsed     = pmpro_smtp_parse_smtp_diagnostics( $error_message, $debug_log );
	$codes      = $parsed['codes'];
	$error_text = $parsed['error_text'];
	$command    = $parsed['failed_command'];

	// For API connectors, only evaluate transport-level DNS/TLS/connection hints
	// so HTTP status codes or provider prose do not trigger SMTP status code rules.
	if ( 'generic' !== $connector ) {
		return pmpro_smtp_match_network_tls_hint( $error_text );
	}

	// 1. Authentication failure (534, 535, 538) or PHPMailer auth fallback.
	if ( in_array( 538, $codes, true ) ) {
		return __( 'The mail server requires an encrypted connection before authenticating (SMTP 538). Enable TLS (port 587) or SSL (port 465) in your Custom SMTP settings.', 'pmpro-smtp' );
	}

	$is_auth_failure = in_array( 534, $codes, true )
		|| in_array( 535, $codes, true )
		|| 'AUTH' === $command
		|| false !== stripos( $error_message, 'could not authenticate' )
		|| false !== stripos( $error_message, 'authentication failed' );

	if ( $is_auth_failure ) {
		$is_gmail = ( '' !== $host && ( false !== stripos( $host, 'gmail.com' ) || false !== stripos( $host, 'googlemail.com' ) ) )
			|| false !== stripos( $error_text, 'gsmtp' )
			|| false !== stripos( $error_text, 'accounts.google.com' );

		if ( $is_gmail ) {
			return __( 'Gmail and Google Workspace usually require an app password here, not your normal account password. If the account is managed by Google Workspace, app passwords may also need to be enabled by the Workspace admin.', 'pmpro-smtp' );
		}

		return __( 'SMTP authentication failed (SMTP 534/535). Double-check your username and password (or app password) and confirm that SMTP Authentication is enabled.', 'pmpro-smtp' );
	}

	// 2. Authentication or STARTTLS required (530).
	if ( in_array( 530, $codes, true ) ) {
		if ( false !== stripos( $error_text, 'starttls' ) || false !== stripos( $error_text, 'tls' ) ) {
			return __( 'The mail server requires a secure TLS connection before sending (SMTP 530). Set Encryption to TLS (port 587) or SSL (port 465).', 'pmpro-smtp' );
		}

		return __( 'The mail server requires authentication before sending (SMTP 530). Enable SMTP Authentication and enter your username and password.', 'pmpro-smtp' );
	}

	// 3. Sender (MAIL FROM) or Recipient (RCPT TO) rejections (550 / 553 / command).
	$has_550_553 = in_array( 550, $codes, true ) || in_array( 553, $codes, true );

	if ( 'MAIL FROM' === $command || ( $has_550_553 && preg_match( '/\b(MAIL\s+FROM|sender|from\s+address|not\s+owned|envelope\s+sender)\b/i', $error_text ) ) || preg_match( '/\b(MAIL\s+FROM\s+command\s+failed|from\s+address\s+failed)\b/i', $error_text ) ) {
		return __( 'The mail server rejected the sender (From) address (MAIL FROM / SMTP 550/553). Make sure the From address is authorized on your SMTP account, or enable "Sender Address Compatibility" to send from your SMTP username.', 'pmpro-smtp' );
	}

	if ( 'RCPT TO' === $command || ( $has_550_553 && preg_match( '/\b(RCPT\s+TO|recipient|relay\s+access\s+denied|relaying\s+denied)\b/i', $error_text ) ) || preg_match( '/\b(RCPT\s+TO\s+command\s+failed|recipients?\s+failed)\b/i', $error_text ) ) {
		return __( 'The mail server rejected the recipient address (RCPT TO). Verify the recipient email address exists and that your SMTP account is allowed to relay mail to external domains.', 'pmpro-smtp' );
	}

	if ( $has_550_553 ) {
		return __( 'The mail server rejected the sender or recipient address (SMTP 550/553). Confirm the From address is authorized for this SMTP account (or enable "Sender Address Compatibility") and verify the recipient address.', 'pmpro-smtp' );
	}

	// 4. Message content / DATA rejection (554 or failed DATA command).
	if ( in_array( 554, $codes, true ) || 'DATA' === $command || preg_match( '/\b(DATA\s+(?:command|end)?\s*not\s+accepted|DATA\s+command\s+failed)\b/i', $error_text ) ) {
		return __( 'The mail server rejected the message during delivery (DATA / SMTP 554). Check your domain SPF, DKIM, and DMARC records, sender reputation, or provider message policies.', 'pmpro-smtp' );
	}

	// 5. Temporary error / rate limit (421, 450, 451, 452).
	if ( array_intersect( array( 421, 450, 451, 452 ), $codes ) ) {
		return __( 'The mail server returned a temporary error or rate limit (SMTP 4xx). Wait a few minutes and try again, or check your provider sending limits.', 'pmpro-smtp' );
	}

	// 6. Transport-level TLS/SSL, DNS, and socket connection errors.
	$network_hint = pmpro_smtp_match_network_tls_hint( $error_text );
	if ( '' !== $network_hint ) {
		return $network_hint;
	}

	return '';
}

/**
 * Match transport-level DNS, TLS/SSL, and TCP connection hints from error text.
 *
 * @param string $error_text Error message plus failure-only transcript lines.
 * @return string
 */
function pmpro_smtp_match_network_tls_hint( $error_text ) {
	if ( '' === trim( $error_text ) ) {
		return '';
	}

	// DNS resolution failures.
	if ( preg_match( '/\b(getaddrinfo|php_network_getaddresses|could\s+not\s+resolve|name\s+resolution|name\s+or\s+service\s+not\s+known|no\s+address\s+associated|temporary\s+failure\s+in\s+name\s+resolution)\b/i', $error_text ) ) {
		return __( 'The mail server hostname could not be resolved via DNS. Double-check the SMTP Host spelling for typos or extra spaces.', 'pmpro-smtp' );
	}

	// TLS / SSL / certificate handshake errors (avoid matching hostnames like ssl.example.com or ssl:// URIs).
	if ( preg_match( '/\b(starttls|ssl3_get_record|wrong\s+version\s+number|certificate|peer_certificate|enable_crypto|crypto|handshake|openssl|tlsv\d|sslv\d)\b|(?<![.\w-])(?:ssl|tls)(?![.\w:-])/i', $error_text ) ) {
		return __( 'The TLS/SSL handshake failed. Make sure Encryption matches your port (TLS on port 587, SSL on port 465) and that the mail server presents a valid certificate for this hostname.', 'pmpro-smtp' );
	}

	// TCP connection refused, timed out, or blocked port.
	if ( preg_match( '/\b(connection\s+refused|connection\s+timed\s+out|failed\s+to\s+connect|timed\s+out|network\s+is\s+unreachable|no\s+route\s+to\s+host|stream_socket_client|smtp\s+connect\(\)\s+failed)\b/i', $error_text ) ) {
		return __( 'Could not connect to the mail server. Verify the host and port (587 or 465), or check whether your web host blocks outbound SMTP ports — if blocked, switch to an HTTPS API provider such as SendGrid, Postmark, Mailgun, Brevo, Resend, or MailerSend.', 'pmpro-smtp' );
	}

	return '';
}

/**
 * Extract 4xx/5xx SMTP reply codes, failing command, and failure-only text.
 *
 * Ignores benign 2xx capability lines (such as "250-STARTTLS" or "220 Ready to
 * start TLS") so they do not trigger false TLS hints when a later stage fails.
 *
 * @param string $error_message Primary error message.
 * @param string $debug_log     SMTP debug transcript.
 * @return array { codes: int[], failed_command: string, error_text: string }
 */
function pmpro_smtp_parse_smtp_diagnostics( $error_message, $debug_log ) {
	$codes          = array();
	$failed_command = '';
	$error_lines    = array();

	if ( '' !== trim( $error_message ) ) {
		$error_lines[] = $error_message;
		if ( preg_match_all( '/(?<![0-9.:])([45]\d{2})(?![0-9.])/', $error_message, $msg_codes ) ) {
			foreach ( $msg_codes[1] as $code ) {
				$codes[] = (int) $code;
			}
		}
	}

	if ( '' !== trim( $debug_log ) ) {
		$lines        = preg_split( "/\r\n|\n|\r/", $debug_log );
		$last_command = '';

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );
			if ( '' === $trimmed ) {
				continue;
			}

			// Track client commands to associate a subsequent 4xx/5xx failure with the right stage.
			if ( preg_match( '/CLIENT\s*->\s*SERVER:\s*(MAIL\s+FROM|RCPT\s+TO|DATA|STARTTLS|AUTH)\b/i', $trimmed, $cmd_match ) ) {
				$last_command = strtoupper( preg_replace( '/\s+/', ' ', $cmd_match[1] ) );
				continue;
			}

			// Track explicit PHPMailer SMTP ERROR lines (e.g. "SMTP ERROR: MAIL FROM command failed: ...").
			if ( false !== stripos( $trimmed, 'SMTP ERROR:' ) ) {
				$error_lines[] = $trimmed;
				if ( preg_match( '/SMTP\s+ERROR:\s*(MAIL\s+FROM|RCPT\s+TO|DATA|STARTTLS|AUTH|Password|Username)\b/i', $trimmed, $err_cmd ) ) {
					$cmd            = strtoupper( preg_replace( '/\s+/', ' ', $err_cmd[1] ) );
					$failed_command = in_array( $cmd, array( 'PASSWORD', 'USERNAME' ), true ) ? 'AUTH' : $cmd;
				}
				if ( preg_match_all( '/(?<![0-9.:])([45]\d{2})(?![0-9.])/', $trimmed, $err_codes ) ) {
					foreach ( $err_codes[1] as $code ) {
						$codes[] = (int) $code;
					}
				}
				continue;
			}

			// Server reply lines: record 4xx/5xx errors, skip 2xx/3xx normal replies.
			if ( preg_match( '/(?:^|SERVER\s*->\s*CLIENT:\s*)(\d{3})(?:[\s-]|$)/i', $trimmed, $srv_match ) ) {
				$code = (int) $srv_match[1];
				if ( $code >= 400 && $code <= 599 ) {
					$codes[]       = $code;
					$error_lines[] = $trimmed;
					if ( '' !== $last_command ) {
						$failed_command = $last_command;
					}
				}
				continue;
			}

			// Socket/connection failure lines emitted by PHPMailer debug output.
			if ( preg_match( '/\b(error|failed|refused|timed\s+out|getaddrinfo|certificate|ssl|tls|unable\s+to\s+connect)\b/i', $trimmed ) ) {
				$error_lines[] = $trimmed;
			}
		}
	}

	return array(
		'codes'          => array_values( array_unique( $codes ) ),
		'failed_command' => $failed_command,
		'error_text'     => implode( "\n", $error_lines ),
	);
}
