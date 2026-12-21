<?php
/**
 * Standalone unit test suite for PMPro SMTP hardening & diagnostic features.
 *
 * Run with: php tests/run-tests.php
 *
 * @package PMProSMTP
 */

require_once __DIR__ . '/bootstrap.php';

$t = 'PMPRO_SMTP_Test_Assertions';

// ============================================================================
// 1. Timeout + Timelimit (default, filter, clamping)
// ============================================================================

$t::assert_same( 15, pmpro_smtp_get_timeout(), 'Default timeout is 15 seconds' );

update_option( 'pmpro_smtp_connector_generic', array(
	'host'       => 'smtp.example.com',
	'port'       => '587',
	'encryption' => 'tls',
	'auth'       => '1',
	'username'   => 'user@example.com',
	'password'   => 'MySmtpSecret#42',
) );

$generic = pmpro_smtp_get_connectors()['generic'];
$mailer  = new PHPMailer\PHPMailer\PHPMailer( true );
$generic->configure_phpmailer( $mailer );

$t::assert_same( 15, $mailer->Timeout, 'Generic SMTP sets PHPMailer->Timeout to 15s by default' );
$t::assert_same( 15, $mailer->getSMTPInstance()->Timelimit, 'Generic SMTP sets SMTP->Timelimit to 15s by default' );

add_filter( 'pmpro_smtp_timeout', function () {
	return 30;
} );
$mailer2 = new PHPMailer\PHPMailer\PHPMailer( true );
$generic->configure_phpmailer( $mailer2 );
$t::assert_same( 30, $mailer2->Timeout, 'pmpro_smtp_timeout filter adjusts PHPMailer->Timeout' );
$t::assert_same( 30, $mailer2->getSMTPInstance()->Timelimit, 'pmpro_smtp_timeout filter adjusts SMTP->Timelimit' );
remove_all_filters( 'pmpro_smtp_timeout' );

foreach ( array( 0, -5, 'not-a-number', null ) as $bad_timeout ) {
	add_filter( 'pmpro_smtp_timeout', function () use ( $bad_timeout ) {
		return $bad_timeout;
	} );
	$t::assert_same( 1, pmpro_smtp_get_timeout(), 'Invalid timeout clamped to >= 1 for ' . var_export( $bad_timeout, true ) );
	remove_all_filters( 'pmpro_smtp_timeout' );
}

// ============================================================================
// 2. Language-independent SMTP Error Hints + AUTH debug redaction
// ============================================================================

// Non-English PHPMailer error + 535 from Gmail must trigger Gmail app-password hint.
$gmail_transcript = implode( "\n", array(
	'[2] SERVER -> CLIENT: 220 smtp.gmail.com ESMTP ready',
	'[2] SERVER -> CLIENT: 250-smtp.gmail.com at your service',
	'[2] SERVER -> CLIENT: 250-STARTTLS',
	'[2] SERVER -> CLIENT: 250-AUTH LOGIN PLAIN XOAUTH2',
	'[2] SERVER -> CLIENT: 220 2.0.0 Ready to start TLS',
	'[2] SERVER -> CLIENT: 535-5.7.8 Username and Password not accepted. gsmtp',
) );
$hint = pmpro_smtp_get_error_hint( 'SMTP-Fehler: Authentifizierung fehlgeschlagen.', $gmail_transcript, array( 'host' => 'smtp.gmail.com' ) );
$t::assert_contains( 'app password', strtolower( $hint ), 'Gmail 535 in German locale yields Gmail app-password hint (and ignores 250-STARTTLS)' );

// Non-Gmail 535/534 auth error.
$hint = pmpro_smtp_get_error_hint( 'Erreur SMTP', '[2] SERVER -> CLIENT: 535 5.7.8 Authentication credentials invalid', array( 'host' => 'smtp.fastmail.com' ) );
$t::assert_contains( '534/535', $hint, 'Non-Gmail 535 gives generic SMTP auth hint' );

$hint = pmpro_smtp_get_error_hint( 'Error', '[2] SERVER -> CLIENT: 534 5.7.9 Application-specific password required', array( 'host' => 'mail.example.com' ) );
$t::assert_contains( '534/535', $hint, '534 triggers auth hint' );

// 538 encryption required for auth.
$hint = pmpro_smtp_get_error_hint( 'Error', '[2] SERVER -> CLIENT: 538 5.7.11 Encryption required for requested authentication mechanism' );
$t::assert_contains( '538', $hint, '538 triggers encryption-required auth hint' );

// 530 auth required vs 530 STARTTLS required.
$hint = pmpro_smtp_get_error_hint( 'Error', '[2] SERVER -> CLIENT: 530 5.7.0 Authentication Required' );
$t::assert_contains( '530', $hint, '530 triggers authentication-required hint' );
$t::assert_contains( 'Authentication', $hint, '530 auth message mentions enabling authentication' );

$hint = pmpro_smtp_get_error_hint( 'Error', '[2] SERVER -> CLIENT: 530 5.7.0 Must issue a STARTTLS command first' );
$t::assert_contains( 'TLS', $hint, '530 STARTTLS message mentions TLS encryption' );

// 421 / 450 / 451 / 452 temporary/rate-limit errors.
foreach ( array( 421, 450, 451, 452 ) as $temp_code ) {
	$hint = pmpro_smtp_get_error_hint( 'Error', "[2] SERVER -> CLIENT: {$temp_code} Temporary failure" );
	$t::assert_contains( '4xx', $hint, "SMTP {$temp_code} triggers temporary/rate-limit hint" );
}

// DNS resolution failures.
foreach ( array( 'php_network_getaddresses: getaddrinfo failed', 'Could not resolve host: smtp.typo.invalid', 'Temporary failure in name resolution' ) as $dns_err ) {
	$hint = pmpro_smtp_get_error_hint( $dns_err );
	$t::assert_contains( 'DNS', $hint, "DNS error matches DNS hint: {$dns_err}" );
}

// Connection refused / timed out / failed to connect (including ssl:// URI without false TLS match!).
foreach ( array(
	'Connection refused',
	'Connection timed out',
	'Failed to connect to server',
	'stream_socket_client(): unable to connect to ssl://smtp.example.com:465 (Connection refused)',
) as $conn_err ) {
	$hint = pmpro_smtp_get_error_hint( $conn_err );
	$t::assert_contains( 'blocks outbound SMTP ports', $hint, "Connection error gives TCP/port hint: {$conn_err}" );
}

// TLS / SSL / certificate errors.
foreach ( array(
	'SMTP Error: STARTTLS failed',
	'SSL operation failed with code 1: error:1408F10B:SSL routines:ssl3_get_record:wrong version number',
	'Peer certificate CN did not match expected CN',
	'TLS negotiation failed',
) as $tls_err ) {
	$hint = pmpro_smtp_get_error_hint( $tls_err );
	$t::assert_contains( 'TLS/SSL', $hint, "TLS error gives TLS/SSL hint: {$tls_err}" );
}

// MAIL FROM / 550 / 553 / Sender rejection.
$mail_from_log = "[3] CLIENT -> SERVER: MAIL FROM:<wordpress@example.com>\n[2] SERVER -> CLIENT: 550 5.7.1 Sender address rejected: not owned by user";
$hint          = pmpro_smtp_get_error_hint( 'SMTP Error: The following From address failed', $mail_from_log );
$t::assert_contains( 'Sender Address Compatibility', $hint, 'MAIL FROM 550 triggers sender address hint' );

$hint = pmpro_smtp_get_error_hint( 'SMTP ERROR: MAIL FROM command failed: 553 5.7.1 Sender mismatch' );
$t::assert_contains( 'Sender Address Compatibility', $hint, '553 MAIL FROM triggers sender address hint' );

// RCPT TO rejection.
$rcpt_log = "[3] CLIENT -> SERVER: RCPT TO:<bad@example.com>\n[2] SERVER -> CLIENT: 550 5.1.1 User unknown";
$hint     = pmpro_smtp_get_error_hint( 'SMTP Error', $rcpt_log );
$t::assert_contains( 'RCPT TO', $hint, 'RCPT TO 550 triggers recipient hint' );

// DATA / 554 rejection.
$hint = pmpro_smtp_get_error_hint( 'Error', '[2] SERVER -> CLIENT: 554 5.7.1 Message rejected as spam' );
$t::assert_contains( '554', $hint, '554 triggers DATA/policy hint' );

$data_log = "[3] CLIENT -> SERVER: DATA\n[2] SERVER -> CLIENT: 503 DATA command failed";
$hint     = pmpro_smtp_get_error_hint( 'SMTP ERROR: DATA not accepted from server', $data_log );
$t::assert_contains( 'DATA', $hint, 'DATA rejection triggers DATA/policy hint' );

// API connector errors should NOT trigger SMTP 530/550 hints, only transport errors.
$hint = pmpro_smtp_get_error_hint( 'Brevo error (400): code 530 invalid param', '', array( 'connector' => 'brevo' ) );
$t::assert_same( '', $hint, 'API connector ignores SMTP status code hints' );
$hint = pmpro_smtp_get_error_hint( 'cURL error 28: Connection timed out after 15000 milliseconds', '', array( 'connector' => 'brevo' ) );
$t::assert_contains( 'Could not connect', $hint, 'API connector still returns network hint on cURL timeout' );

// AUTH debug transcript redaction (AUTH PLAIN, AUTH LOGIN 334 exchange, AUTH XOAUTH2, SASL \0user\0pass).
$sasl_raw    = "\0user@example.com\0MySmtpSecret#42";
$sasl_b64    = base64_encode( $sasl_raw );
$user_b64    = base64_encode( 'user@example.com' );
$pass_b64    = base64_encode( 'MySmtpSecret#42' );
$xoauth2_b64 = base64_encode( "user=user@example.com\x01auth=Bearer TopSecretOAuthToken99\x01\x01" );

$raw_transcript = implode( "\n", array(
	'[2] SERVER -> CLIENT: 220 smtp.example.com ESMTP',
	'[3] CLIENT -> SERVER: EHLO example.com',
	'[2] SERVER -> CLIENT: 250-AUTH LOGIN PLAIN XOAUTH2',
	'[3] CLIENT -> SERVER: AUTH PLAIN ' . $sasl_b64,
	'[2] SERVER -> CLIENT: 535 Authentication failed',
	'[3] CLIENT -> SERVER: AUTH LOGIN',
	'[2] SERVER -> CLIENT: 334 VXNlcm5hbWU6',
	'[3] CLIENT -> SERVER: ' . $user_b64,
	'[2] SERVER -> CLIENT: 334 UGFzc3dvcmQ6',
	'[3] CLIENT -> SERVER: ' . $pass_b64,
	'[2] SERVER -> CLIENT: 535 Authentication failed (echoed ' . $sasl_raw . ')',
	'[3] CLIENT -> SERVER: AUTH XOAUTH2 ' . $xoauth2_b64,
	'[2] SERVER -> CLIENT: 235 Authentication succeeded',
	'[3] CLIENT -> SERVER: MAIL FROM:<from@example.com>',
) );

$redacted_debug = pmpro_smtp_redact_smtp_debug( $raw_transcript, $generic->get_secrets() );
$t::assert_not_contains( $sasl_b64, $redacted_debug, 'Redacts AUTH PLAIN base64 SASL credential' );
$t::assert_not_contains( $user_b64, $redacted_debug, 'Redacts AUTH LOGIN base64 username response' );
$t::assert_not_contains( $pass_b64, $redacted_debug, 'Redacts AUTH LOGIN base64 password response' );
$t::assert_not_contains( 'MySmtpSecret#42', $redacted_debug, 'Redacts raw password / SASL string from server line' );
$t::assert_not_contains( $xoauth2_b64, $redacted_debug, 'Redacts AUTH XOAUTH2 bearer token' );
$t::assert_contains( 'AUTH PLAIN [REDACTED]', $redacted_debug, 'Preserves AUTH PLAIN command verb with [REDACTED]' );
$t::assert_contains( 'CLIENT -> SERVER: MAIL FROM:<from@example.com>', $redacted_debug, 'Preserves non-AUTH SMTP commands after 235' );
$t::assert_contains( '535 Authentication failed', $redacted_debug, 'Preserves SMTP error codes for diagnostics' );

// ============================================================================
// 3. Brevo List-Unsubscribe + AltBody (textContent) & MailerSend text parity
// ============================================================================

update_option( 'pmpro_smtp_connector_brevo', array( 'api_key' => 'xkeysib-test-secret-key-9999' ) );
$brevo = pmpro_smtp_get_connectors()['brevo'];

// 3a. Brevo HTML + AltBody + List-Unsubscribe headers.
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$GLOBALS['pmpro_smtp_test_http_response'] = array(
	'response' => array( 'code' => 201 ),
	'body'     => '{"messageId":"<123@brevo>"}',
);

$res = $brevo->send( array(
	'to'       => 'member@example.com',
	'subject'  => 'Membership Expiring',
	'message'  => '<p>Your membership is expiring soon.</p>',
	'alt_body' => 'Your membership is expiring soon.',
	'headers'  => array(
		'Content-Type: text/html; charset=UTF-8',
		'List-Unsubscribe: <https://example.com/unsub?token=abc>',
		'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
	),
) );

$t::assert_same( true, $res, 'Brevo HTML send returns true on 201' );
$brevo_payload = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( '<p>Your membership is expiring soon.</p>', $brevo_payload['htmlContent'], 'Brevo sets htmlContent' );
$t::assert_same( 'Your membership is expiring soon.', $brevo_payload['textContent'], 'Brevo sends textContent alongside htmlContent when alt_body provided' );
$t::assert_same( '<https://example.com/unsub?token=abc>', $brevo_payload['headers']['List-Unsubscribe'], 'Brevo forwards List-Unsubscribe header' );
$t::assert_same( 'List-Unsubscribe=One-Click', $brevo_payload['headers']['List-Unsubscribe-Post'], 'Brevo forwards List-Unsubscribe-Post header' );
$t::assert_same( 15, $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['timeout'], 'Brevo uses centralized timeout' );

// 3b. Brevo HTML without alt_body or List-Unsubscribe keeps payload clean.
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$brevo->send( array(
	'to'      => 'member@example.com',
	'subject' => 'Welcome',
	'message' => '<p>Hello</p>',
	'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
) );
$brevo_payload2 = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( '<p>Hello</p>', $brevo_payload2['htmlContent'], 'Brevo HTML-only sets htmlContent' );
$t::assert_false( isset( $brevo_payload2['textContent'] ), 'Brevo omits textContent when no alt_body provided' );
$t::assert_false( isset( $brevo_payload2['headers'] ), 'Brevo omits headers when no List-Unsubscribe headers present' );

// 3c. Brevo plain-text-only email unchanged.
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$brevo->send( array(
	'to'      => 'member@example.com',
	'subject' => 'Plain Text',
	'message' => 'Hello plain world',
	'headers' => array( 'Content-Type: text/plain; charset=UTF-8' ),
) );
$brevo_payload3 = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( 'Hello plain world', $brevo_payload3['textContent'], 'Brevo plain-text sets textContent' );
$t::assert_false( isset( $brevo_payload3['htmlContent'] ), 'Brevo plain-text omits htmlContent' );

// 3d. MailerSend: sends text alongside html when alt_body provided, omits list_unsubscribe/headers (422 on free tiers).
update_option( 'pmpro_smtp_connector_mailersend', array( 'api_token' => 'mlsn.test-token-7777' ) );
$mailersend                               = pmpro_smtp_get_connectors()['mailersend'];
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$mailersend->send( array(
	'to'       => 'member@example.com',
	'subject'  => 'Newsletter',
	'message'  => '<p>Hello HTML</p>',
	'alt_body' => 'Hello Plain',
	'headers'  => array(
		'Content-Type: text/html; charset=UTF-8',
		'List-Unsubscribe: <https://example.com/unsub>',
		'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
	),
) );
$ms_payload = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( '<p>Hello HTML</p>', $ms_payload['html'], 'MailerSend sets html' );
$t::assert_same( 'Hello Plain', $ms_payload['text'], 'MailerSend sets text fallback alongside html' );
$t::assert_false( isset( $ms_payload['list_unsubscribe'] ), 'MailerSend omits list_unsubscribe (422 on lower plans)' );
$t::assert_false( isset( $ms_payload['headers'] ), 'MailerSend omits custom headers (422 on lower plans)' );

// 3d-2. HTML-to-plain-text AltBody normalization (plain preserved, HTML stripped cleanly, empty omitted, dead keys ignored).
$t::assert_same(
	"Hello member,\n\nVisit <https://example.com> now.",
	pmpro_smtp_html_to_plain_text( "Hello member,\n\nVisit <https://example.com> now." ),
	'Clean plain text with angle-bracket URL is preserved unchanged'
);

$html_alt = '<style>body{color:red;}</style><script>alert(1)</script><p>Hello <strong>Jane &amp; Co</strong>,</p><p>Line 1<br>Line 2</p><ul><li>Item A</li><li>Item B</li></ul>';
$clean_alt = pmpro_smtp_html_to_plain_text( $html_alt );
$t::assert_not_contains( '<p>', $clean_alt, 'Strips paragraph tags from HTML AltBody' );
$t::assert_not_contains( 'color:red', $clean_alt, 'Strips <style> block contents from HTML AltBody' );
$t::assert_not_contains( 'alert(1)', $clean_alt, 'Strips <script> block contents from HTML AltBody' );
$t::assert_contains( 'Hello Jane & Co,', $clean_alt, 'Decodes HTML entities in AltBody' );
$t::assert_contains( "Line 1\nLine 2", $clean_alt, 'Converts <br> to newline in AltBody' );
$t::assert_contains( "Item A\nItem B", $clean_alt, 'Converts </li> to newline in AltBody' );

$t::assert_same( '', pmpro_smtp_html_to_plain_text( '<style>p{margin:0}</style>  <div><br/></div> ' ), 'Style/whitespace-only HTML normalizes to empty string' );

// Brevo + MailerSend normalize HTML-in-alt_body and omit empty result.
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$brevo->send( array(
	'to'       => 'member@example.com',
	'subject'  => 'HTML AltBody',
	'message'  => '<p>Full HTML</p>',
	'alt_body' => $html_alt,
	'headers'  => array( 'Content-Type: text/html; charset=UTF-8' ),
) );
$brevo_html_alt = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( $clean_alt, $brevo_html_alt['textContent'], 'Brevo normalizes HTML-in-alt_body to clean plain text' );

$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$mailersend->send( array(
	'to'       => 'member@example.com',
	'subject'  => 'HTML AltBody',
	'message'  => '<p>Full HTML</p>',
	'alt_body' => $html_alt,
	'headers'  => array( 'Content-Type: text/html; charset=UTF-8' ),
) );
$ms_html_alt = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( $clean_alt, $ms_html_alt['text'], 'MailerSend normalizes HTML-in-alt_body to clean plain text' );

$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$brevo->send( array(
	'to'       => 'member@example.com',
	'subject'  => 'Empty AltBody',
	'message'  => '<p>Full HTML</p>',
	'alt_body' => '<style>body{}</style>   <br> ',
	'headers'  => array( 'Content-Type: text/html; charset=UTF-8' ),
) );
$brevo_empty_alt = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_false( isset( $brevo_empty_alt['textContent'] ), 'Brevo omits textContent when normalized alt_body is empty' );

$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$mailersend->send( array(
	'to'       => 'member@example.com',
	'subject'  => 'Empty AltBody',
	'message'  => '<p>Full HTML</p>',
	'alt_body' => '   ',
	'headers'  => array( 'Content-Type: text/html; charset=UTF-8' ),
) );
$ms_empty_alt = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_false( isset( $ms_empty_alt['text'] ), 'MailerSend omits text when normalized alt_body is empty' );

// Dead AltBody / text keys are ignored; only alt_body is read.
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$brevo->send( array(
	'to'      => 'member@example.com',
	'subject' => 'Dead Keys Ignored',
	'message' => '<p>HTML</p>',
	'AltBody' => 'Should be ignored',
	'text'    => 'Also ignored',
	'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
) );
$brevo_dead_keys = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_false( isset( $brevo_dead_keys['textContent'] ), 'Dead AltBody/text keys are not read by get_alt_body()' );

// 3e. pmpro_smtp_pre_wp_mail() preserves and normalizes HTML AltBody from pmpro_send_html() without mutating $atts.
if ( ! function_exists( 'pmpro_send_html' ) ) {
	function pmpro_send_html( $phpmailer ) {
		$phpmailer->AltBody = $phpmailer->Body;
		$phpmailer->Body    = '<div class="wrapper">' . $phpmailer->Body . '</div>';
	}
}
if ( ! function_exists( 'pmpro_wp_mail_content_type' ) ) {
	function pmpro_wp_mail_content_type() {
		return 'text/html';
	}
}
add_filter( 'wp_mail_content_type', 'pmpro_wp_mail_content_type' );
update_option( 'pmpro_smtp_active_connector', 'brevo' );
update_option( 'pmpro_smtp_test_mode', '0' );
$GLOBALS['pmpro_smtp_test_http_requests'] = array();

$succeeded_atts = null;
add_action( 'wp_mail_succeeded', function ( $a ) use ( &$succeeded_atts ) {
	$succeeded_atts = $a;
} );

$pre_result = pmpro_smtp_pre_wp_mail( null, array(
	'to'      => 'member@example.com',
	'subject' => 'Reset Password',
	'message' => '<p>Click here to reset &amp; sign in.</p>',
	'headers' => array(),
) );
$t::assert_same( true, $pre_result, 'pmpro_smtp_pre_wp_mail succeeds via Brevo' );
$pre_payload = json_decode( $GLOBALS['pmpro_smtp_test_http_requests'][0]['args']['body'], true );
$t::assert_same( '<div class="wrapper"><p>Click here to reset &amp; sign in.</p></div>', $pre_payload['htmlContent'], 'pre_wp_mail passes formatted HTML to Brevo' );
$t::assert_same( 'Click here to reset & sign in.', $pre_payload['textContent'], 'pre_wp_mail strips raw HTML from pmpro_send_html AltBody before Brevo textContent' );
$t::assert_same( '<p>Click here to reset &amp; sign in.</p>', $succeeded_atts['message'], 'wp_mail_succeeded keeps original unformatted message' );
remove_all_filters( 'wp_mail_content_type' );
remove_all_filters( 'wp_mail_succeeded' );

// ============================================================================
// 4. Secret redaction across raw, base64, URL, JSON, Basic, SASL, and tiny strings
// ============================================================================

$secret     = 'sk_live/a+b=c&d"e f';
$basic_b64  = base64_encode( 'api:' . $secret );
$user_b64_2 = base64_encode( 'admin@example.com:' . $secret );
$sasl_b64_2 = base64_encode( "\0admin@example.com\0" . $secret );
$json_esc   = substr( json_encode( $secret ), 1, -1 );

$leak_text = implode( ' | ', array(
	'raw=' . $secret,
	'b64=' . base64_encode( $secret ),
	'rawurl=' . rawurlencode( $secret ),
	'url=' . urlencode( $secret ),
	'json=' . $json_esc,
	'basic=Basic ' . $basic_b64,
	'userbasic=Basic ' . $user_b64_2,
	'sasl=' . $sasl_b64_2,
	'normal=hello world foo bar',
) );

$cleaned = pmpro_smtp_redact_secrets( $leak_text, array( $secret, '', 'a', 'ab', 'abc' ) );
$t::assert_not_contains( $secret, $cleaned, 'Redacts raw secret' );
$t::assert_not_contains( base64_encode( $secret ), $cleaned, 'Redacts base64 secret' );
$t::assert_not_contains( rawurlencode( $secret ), $cleaned, 'Redacts rawurlencode secret' );
$t::assert_not_contains( urlencode( $secret ), $cleaned, 'Redacts urlencode secret' );
$t::assert_not_contains( $json_esc, $cleaned, 'Redacts JSON-escaped secret' );
$t::assert_not_contains( $basic_b64, $cleaned, 'Redacts Basic auth api:secret base64' );
$t::assert_not_contains( $user_b64_2, $cleaned, 'Redacts Basic auth user:secret base64 even without username' );
$t::assert_not_contains( $sasl_b64_2, $cleaned, 'Redacts SASL PLAIN base64 even without username' );
$t::assert_contains( 'normal=hello world foo bar', $cleaned, 'Skips empty/tiny (<4 char) secrets and preserves normal text' );

// Tiny secrets must NOT mangle words containing them.
$t::assert_same( 'cat sat on mat', pmpro_smtp_redact_secrets( 'cat sat on mat', array( '', 'a', 'at', 'cat' ) ), 'Strings shorter than 4 bytes are never redacted' );

// API connector error redaction (HTTP 401 echoing API key + WP_Error echoing Basic auth).
update_option( 'pmpro_smtp_connector_mailgun', array(
	'region'  => 'us',
	'api_key' => 'key-mailgun-topsecret-5555',
	'domain'  => 'mg.example.com',
) );
$mailgun = pmpro_smtp_get_connectors()['mailgun'];

$mg_basic                                 = base64_encode( 'api:key-mailgun-topsecret-5555' );
$GLOBALS['pmpro_smtp_test_http_response'] = array(
	'response' => array( 'code' => 401 ),
	'body'     => json_encode( array( 'message' => 'Invalid credentials key-mailgun-topsecret-5555 header Basic ' . $mg_basic ) ),
);
$mg_err = $mailgun->send( array(
	'to'      => 'u@example.com',
	'subject' => 'Test',
	'message' => 'Hi',
	'headers' => array(),
) );
$t::assert_true( is_wp_error( $mg_err ), 'Mailgun 401 returns WP_Error' );
$t::assert_not_contains( 'key-mailgun-topsecret-5555', $mg_err->get_error_message(), 'Mailgun 401 error redacts raw API key' );
$t::assert_not_contains( $mg_basic, $mg_err->get_error_message(), 'Mailgun 401 error redacts Basic auth base64' );

// WP_Error transport failure redaction.
$GLOBALS['pmpro_smtp_test_http_response'] = new WP_Error( 'http_request_failed', 'cURL failed with api-key xkeysib-test-secret-key-9999' );
$brevo_transport_err                      = $brevo->send( array(
	'to'      => 'u@example.com',
	'subject' => 'Test',
	'message' => 'Hi',
	'headers' => array(),
) );
$t::assert_true( is_wp_error( $brevo_transport_err ), 'Brevo transport failure returns WP_Error' );
$t::assert_not_contains( 'xkeysib-test-secret-key-9999', $brevo_transport_err->get_error_message(), 'Transport WP_Error redacts Brevo API key' );

// wp_mail_failed priority-1 hook redacts secrets BEFORE downstream listeners (e.g. PMPro Email Log).
$logged_error_msg = '';
add_action( 'wp_mail_failed', function ( $error ) use ( &$logged_error_msg ) {
	$logged_error_msg = $error->get_error_message();
}, 10 );

$native_err = new WP_Error( 'wp_mail_failed', 'SMTP failed with password MySmtpSecret#42 and key xkeysib-test-secret-key-9999' );
do_action( 'wp_mail_failed', $native_err );
$t::assert_not_contains( 'MySmtpSecret#42', $logged_error_msg, 'wp_mail_failed hook redacts SMTP password before priority-10 listeners' );
$t::assert_not_contains( 'xkeysib-test-secret-key-9999', $logged_error_msg, 'wp_mail_failed hook redacts API key before priority-10 listeners' );
$t::assert_contains( '[REDACTED]', $logged_error_msg, 'wp_mail_failed replaces secret with [REDACTED]' );

// ============================================================================
// 5. Dual-SMTP plugin conflict detection (hooks + ignoring core & PMPro core)
// ============================================================================

$saved_filters = $GLOBALS['wp_filter'];

// Reset phpmailer_init & pre_wp_mail to clean baseline (only PMPro SMTP + PMPro core + PMPro Hosting MU-plugin).
$GLOBALS['wp_filter']['phpmailer_init'] = new WP_Hook();
$GLOBALS['wp_filter']['pre_wp_mail']    = new WP_Hook();

add_action( 'phpmailer_init', 'pmpro_smtp_phpmailer_init' );
add_action( 'phpmailer_init', 'pmpro_smtp_capture_phpmailer_debug', 5 );
add_action( 'phpmailer_init', 'pmpro_send_html' );
add_action( 'phpmailer_init', 'pmpro_capture_phpmailer_from', 9999 );
add_action( 'phpmailer_init', 'pmpro_email_custom_formatter' );
add_filter( 'pre_wp_mail', 'pmpro_smtp_pre_wp_mail', 10, 2 );

// PMPro Hosting MU-plugin hooks (class prefix AND /pmpro-hosting/ path without prefix).
add_filter( 'pre_wp_mail', array( 'PMPro_Hosting_Noreply_Mail', 'filter_pre_wp_mail' ) );
add_action( 'phpmailer_init', array( 'PMPro_Hosting_Noreply_Mail', 'configure_noreply' ) );

$hosting_file = WPMU_PLUGIN_DIR . '/pmpro-hosting/hosting/includes/class-transactional-emails.php';
if ( ! is_dir( dirname( $hosting_file ) ) ) {
	mkdir( dirname( $hosting_file ), 0777, true );
}
file_put_contents(
	$hosting_file,
	"<?php\nclass Transactional_Emails { public static function force_smtp( \$p ) {} }\nclass Staging_Mail_Sink { public static function sink( \$r, \$a ) { return \$r; } }\n"
);
require_once $hosting_file;
add_action( 'phpmailer_init', array( 'Transactional_Emails', 'force_smtp' ) );
add_filter( 'pre_wp_mail', array( 'Staging_Mail_Sink', 'sink' ), 10, 2 );

$t::assert_same( 0, count( pmpro_smtp_detect_conflicts() ), 'Ignores PMPro SMTP, PMPro core, and PMPro Hosting MU-plugin callbacks' );
$t::assert_true(
	pmpro_smtp_is_ignored_mail_callback( 'Custom_Class::hook', 'C:\\site\\wp-content\\mu-plugins\\pmpro-hosting\\hosting\\includes\\class-noreply-mail.php' ),
	'Exempts /pmpro-hosting/ paths even with Windows backslashes'
);

ob_start();
pmpro_smtp_render_conflict_notice();
$t::assert_same( '', trim( ob_get_clean() ), 'No warning notice rendered when no conflicts exist' );

// First test ONLY an unrecognized custom plugin hook to verify softened copy.
$custom_plugin_file = WP_PLUGIN_DIR . '/acme-custom-mailer/acme-mailer.php';
if ( ! is_dir( dirname( $custom_plugin_file ) ) ) {
	mkdir( dirname( $custom_plugin_file ), 0777, true );
}
file_put_contents( $custom_plugin_file, "<?php\nfunction acme_custom_phpmailer_hook( \$p ) {}\n" );
require_once $custom_plugin_file;
add_action( 'phpmailer_init', 'acme_custom_phpmailer_hook' );

ob_start();
pmpro_smtp_render_conflict_notice();
$generic_only_notice = ob_get_clean();
$t::assert_contains( 'Other Email Hook Detected', $generic_only_notice, 'Unrecognized hook uses softened heading' );
$t::assert_contains( 'email logger, formatter, or queue plugin', $generic_only_notice, 'Unrecognized hook uses softened description distinguishing loggers/queues' );
$t::assert_not_contains( 'Another SMTP plugin or wp_mail() override is active', $generic_only_notice, 'Unrecognized hook does not assert a known SMTP plugin conflict' );

// Now add known conflicting SMTP plugin callbacks on phpmailer_init & pre_wp_mail.
add_action( 'phpmailer_init', array( 'WPMailSMTP\Processor', 'phpmailer_init' ) );
add_filter( 'pre_wp_mail', array( 'SureMails\Inc\Emails\Handler\ProcessEmailData', 'send' ) );
add_action( 'phpmailer_init', 'swpsmtp_init_smtp' );

// Duplicate hook from WP Mail SMTP should be deduplicated into a single entry.
add_filter( 'pre_wp_mail', array( 'WPMailSMTP\Processor', 'pre_wp_mail' ) );

$conflicts      = pmpro_smtp_detect_conflicts();
$conflict_names = array_column( $conflicts, 'name' );

$t::assert_same( 4, count( $conflicts ), 'Detects 4 distinct conflicts and deduplicates multi-hook plugins' );
$t::assert_true( in_array( 'WP Mail SMTP', $conflict_names, true ), 'Maps WPMailSMTP\\ to WP Mail SMTP' );
$t::assert_true( in_array( 'SureMail', $conflict_names, true ), 'Maps SureMails\\ to SureMail' );
$t::assert_true( in_array( 'Easy WP SMTP', $conflict_names, true ), 'Maps swpsmtp_ to Easy WP SMTP' );
$t::assert_true( in_array( 'acme-custom-mailer/acme-mailer.php', $conflict_names, true ), 'Reports unknown plugin relative path cleanly' );

ob_start();
pmpro_smtp_render_conflict_notice();
$notice_html = ob_get_clean();
$t::assert_contains( 'notice notice-warning', $notice_html, 'Conflict notice uses WordPress notice-warning class' );
$t::assert_contains( 'Potential Email Conflict Detected', $notice_html, 'Known SMTP plugin triggers primary conflict heading' );
$t::assert_contains( 'WP Mail SMTP', $notice_html, 'Conflict notice lists WP Mail SMTP' );
$t::assert_contains( 'SureMail', $notice_html, 'Conflict notice lists SureMail' );
$t::assert_contains( 'acme-custom-mailer/acme-mailer.php', $notice_html, 'Conflict notice lists custom plugin basename' );

// Restore filters.
$GLOBALS['wp_filter'] = $saved_filters;

// ============================================================================
// 6. Run isolated subprocess tests (wp-config constants + wp_mail Reflection)
// ============================================================================

$sub_tests = array(
	array( __DIR__ . '/test-constants-case.php' ),
	array( __DIR__ . '/test-constants-aliases.php' ),
	array( __DIR__ . '/test-conflicts-mail-override.php', 'core' ),
	array( __DIR__ . '/test-conflicts-mail-override.php', 'override' ),
	array( __DIR__ . '/test-conflicts-mail-override.php', 'mu' ),
);

foreach ( $sub_tests as $cmd_parts ) {
	$escaped = array_map( 'escapeshellarg', $cmd_parts );
	$cmd     = escapeshellarg( PHP_BINARY ) . ' ' . implode( ' ', $escaped ) . ' 2>&1';
	$output  = array();
	$code    = 0;
	exec( $cmd, $output, $code );
	if ( 0 !== $code ) {
		$t::$failed++;
		fwrite( STDERR, "FAIL subprocess (" . implode( ' ', $cmd_parts ) . "):\n" . implode( "\n", $output ) . "\n" );
	} else {
		$t::$passed++;
		echo implode( "\n", $output ) . "\n";
	}
}

// Clean up generated temp fixtures.
if ( is_dir( ABSPATH ) && 0 === strpos( ABSPATH, rtrim( sys_get_temp_dir(), '/\\' ) . '/pmpro-smtp-test-' ) ) {
	$iter = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( ABSPATH, RecursiveDirectoryIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $iter as $item ) {
		if ( $item->isDir() ) {
			rmdir( $item->getPathname() );
		} else {
			unlink( $item->getPathname() );
		}
	}
	rmdir( ABSPATH );
}

if ( $t::$failed > 0 ) {
	fwrite( STDERR, "\nFAILED: {$t::$failed} assertion(s) failed, {$t::$passed} passed.\n" );
	exit( 1 );
}

$sub_count = count( $sub_tests );
echo "\nALL TESTS PASSED ({$t::$passed} main assertions + {$sub_count} isolated subprocess suites)\n";
