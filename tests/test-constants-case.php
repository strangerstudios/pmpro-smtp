<?php
/**
 * Isolated subprocess test for wp-config.php constant overrides, UI rendering,
 * secret non-disclosure, and DB preservation on save.
 *
 * @package PMProSMTP
 */

// Define core + connector constants BEFORE bootstrap loads the plugin.
define( 'PMPRO_SMTP_PROVIDER', 'generic' );
define( 'PMPRO_SMTP_BACKUP_PROVIDER', 'brevo' );
define( 'PMPRO_SMTP_TEST_MODE', true );
define( 'PMPRO_SMTP_TIMEOUT', 22 );

// Generic: test prefixed precedence over short alias + short alias fallback.
define( 'PMPRO_SMTP_GENERIC_HOST', 'smtp.const-prefixed.example.com' );
define( 'PMPRO_SMTP_HOST', 'smtp.short-alias.example.com' );
define( 'PMPRO_SMTP_PORT', 465 );
define( 'PMPRO_SMTP_ENCRYPTION', 'SSL' );
define( 'PMPRO_SMTP_GENERIC_AUTH', true );
define( 'PMPRO_SMTP_USERNAME', 'mailer@example.com' );
define( 'PMPRO_SMTP_GENERIC_PASSWORD', 'ConstSuperSecretPass!99' );
define( 'PMPRO_SMTP_FORCE_FROM_EMAIL', 'false' );

// API connectors (leave Resend unset in constants to verify mixed constant + editable save).
define( 'PMPRO_SMTP_SENDGRID_API_KEY', 'SG.const-sendgrid-key-1234' );
define( 'PMPRO_SMTP_MAILGUN_REGION', 'EU' );
define( 'PMPRO_SMTP_MAILGUN_API_KEY', 'key-const-mailgun-5678' );
define( 'PMPRO_SMTP_MAILGUN_DOMAIN', 'mg.const.example.com' );
define( 'PMPRO_SMTP_POSTMARK_SERVER_TOKEN', 'pm-const-token-9012' );
define( 'PMPRO_SMTP_BREVO_API_KEY', 'xkeysib-const-brevo-3456' );
define( 'PMPRO_SMTP_MAILERSEND_API_TOKEN', 'mlsn.const-mailersend-abcd' );

require_once __DIR__ . '/bootstrap.php';

$t = 'PMPRO_SMTP_Test_Assertions';

// Seed DB with DIFFERENT values to prove constants override DB AND save preserves DB.
update_option( 'pmpro_smtp_active_connector', 'sendgrid' );
update_option( 'pmpro_smtp_backup_connector', 'postmark' );
update_option( 'pmpro_smtp_test_mode', '0' );
update_option( 'pmpro_smtp_connector_generic', array(
	'host'             => 'smtp.db-old.example.com',
	'port'             => '587',
	'encryption'       => 'tls',
	'auth'             => '0',
	'username'         => 'dbuser@example.com',
	'password'         => 'DbOldPassword123',
	'force_from_email' => '1',
) );
update_option( 'pmpro_smtp_connector_brevo', array(
	'api_key' => 'xkeysib-db-old-brevo',
) );
update_option( 'pmpro_smtp_connector_mailgun', array(
	'region'  => 'us',
	'api_key' => 'key-db-old-mailgun',
	'domain'  => 'mg.db-old.example.com',
) );

// 1. Core constant resolution.
$t::assert_same( 'generic', pmpro_smtp_get_active_connector_key(), 'PMPRO_SMTP_PROVIDER overrides DB active_connector' );
$t::assert_same( 'PMPRO_SMTP_PROVIDER', pmpro_smtp_get_option_constant( 'active_connector' ), 'Identifies PMPRO_SMTP_PROVIDER constant name' );
$t::assert_same( 'brevo', pmpro_smtp_get_backup_connector_key(), 'PMPRO_SMTP_BACKUP_PROVIDER overrides DB backup_connector' );
$t::assert_same( true, pmpro_smtp_is_test_mode(), 'PMPRO_SMTP_TEST_MODE overrides DB test_mode' );
$t::assert_same( 22, pmpro_smtp_get_timeout(), 'PMPRO_SMTP_TIMEOUT sets default timeout before filter' );

// Filter can still override PMPRO_SMTP_TIMEOUT.
add_filter( 'pmpro_smtp_timeout', function () {
	return 9;
} );
$t::assert_same( 9, pmpro_smtp_get_timeout(), 'pmpro_smtp_timeout filter overrides PMPRO_SMTP_TIMEOUT' );
remove_all_filters( 'pmpro_smtp_timeout' );

// 2. Generic connector constant resolution + prefixed precedence over short alias.
$generic = pmpro_smtp_get_connectors()['generic'];
$t::assert_same( 'smtp.const-prefixed.example.com', $generic->get_setting( 'host' ), 'PMPRO_SMTP_GENERIC_HOST takes precedence over PMPRO_SMTP_HOST' );
$t::assert_same( 'PMPRO_SMTP_GENERIC_HOST', pmpro_smtp_get_connector_setting_constant( 'generic', 'host' ), 'Reports prefixed constant name when both defined' );
$t::assert_same( '465', $generic->get_setting( 'port' ), 'PMPRO_SMTP_PORT short alias works' );
$t::assert_same( 'PMPRO_SMTP_PORT', pmpro_smtp_get_connector_setting_constant( 'generic', 'port' ), 'Reports short alias constant name' );
$t::assert_same( 'ssl', $generic->get_setting( 'encryption' ), 'Encryption constant normalized to lowercase' );
$t::assert_same( '1', $generic->get_setting( 'auth' ), 'Boolean true checkbox constant normalized to "1"' );
$t::assert_same( 'mailer@example.com', $generic->get_setting( 'username' ), 'PMPRO_SMTP_USERNAME short alias works' );
$t::assert_same( 'ConstSuperSecretPass!99', $generic->get_setting( 'password' ), 'PMPRO_SMTP_GENERIC_PASSWORD overrides DB' );
$t::assert_same( '0', $generic->get_setting( 'force_from_email' ), 'String "false" checkbox constant normalized to "0"' );

// Verify configure_phpmailer picks up constant values + timeout.
$mailer = new PHPMailer\PHPMailer\PHPMailer( true );
$generic->configure_phpmailer( $mailer );
$t::assert_same( 'smtp.const-prefixed.example.com', $mailer->Host, 'PHPMailer receives constant host' );
$t::assert_same( 465, $mailer->Port, 'PHPMailer receives constant port' );
$t::assert_same( 'ssl', $mailer->SMTPSecure, 'PHPMailer receives constant SSL encryption' );
$t::assert_same( true, $mailer->SMTPAuth, 'PHPMailer receives constant auth=true' );
$t::assert_same( 'ConstSuperSecretPass!99', $mailer->Password, 'PHPMailer receives constant password' );
$t::assert_same( 22, $mailer->Timeout, 'PHPMailer Timeout receives PMPRO_SMTP_TIMEOUT' );
$t::assert_same( 22, $mailer->getSMTPInstance()->Timelimit, 'SMTP Timelimit receives PMPRO_SMTP_TIMEOUT' );

// 3. All 6 API connectors honor constants.
$connectors = pmpro_smtp_get_connectors();
$t::assert_same( 'SG.const-sendgrid-key-1234', $connectors['sendgrid']->get_setting( 'api_key' ), 'SendGrid constant' );
$t::assert_same( 'eu', $connectors['mailgun']->get_setting( 'region' ), 'Mailgun region constant normalized' );
$t::assert_same( 'key-const-mailgun-5678', $connectors['mailgun']->get_setting( 'api_key' ), 'Mailgun api_key constant' );
$t::assert_same( 'mg.const.example.com', $connectors['mailgun']->get_setting( 'domain' ), 'Mailgun domain constant' );
$t::assert_same( 'pm-const-token-9012', $connectors['postmark']->get_setting( 'server_token' ), 'Postmark constant' );
$t::assert_same( 'xkeysib-const-brevo-3456', $connectors['brevo']->get_setting( 'api_key' ), 'Brevo constant' );
$t::assert_same( 'mlsn.const-mailersend-abcd', $connectors['mailersend']->get_setting( 'api_token' ), 'MailerSend constant' );

// 4. Admin UI: badges shown, disabled inputs, NEVER echo constant secrets into HTML!
ob_start();
pmpro_smtp_render_connection_tab();
$html = ob_get_clean();

$t::assert_contains( 'Defined in wp-config.php', $html, 'Settings UI renders Defined in wp-config.php badge' );
$t::assert_contains( 'PMPRO_SMTP_PROVIDER', $html, 'Settings UI shows active provider constant name' );
$t::assert_contains( 'PMPRO_SMTP_GENERIC_PASSWORD', $html, 'Settings UI shows password constant name' );
$t::assert_contains( 'disabled="disabled"', $html, 'Settings UI disables constant-controlled inputs' );
$t::assert_not_contains( 'ConstSuperSecretPass!99', $html, 'CRITICAL: Constant SMTP password NEVER echoed into HTML' );
$t::assert_not_contains( 'SG.const-sendgrid-key-1234', $html, 'CRITICAL: Constant SendGrid API key NEVER echoed into HTML' );
$t::assert_not_contains( 'key-const-mailgun-5678', $html, 'CRITICAL: Constant Mailgun API key NEVER echoed into HTML' );
$t::assert_not_contains( 'pm-const-token-9012', $html, 'CRITICAL: Constant Postmark token NEVER echoed into HTML' );
$t::assert_not_contains( 'xkeysib-const-brevo-3456', $html, 'CRITICAL: Constant Brevo API key NEVER echoed into HTML' );
$t::assert_not_contains( 'mlsn.const-mailersend-abcd', $html, 'CRITICAL: Constant MailerSend token NEVER echoed into HTML' );

// 5. Save preservation: disabled/omitted or forged POST fields NEVER overwrite DB for constant fields,
//    while non-constant fields (Resend API key) ARE saved normally.
$_POST = array(
	'pmpro_smtp_active_connector'           => 'resend',
	'pmpro_smtp_backup_connector'           => 'mailgun',
	// pmpro_smtp_test_mode omitted (like a disabled checkbox).
	'pmpro_smtp_connector_generic_host'     => 'forged.example.com',
	'pmpro_smtp_connector_generic_password' => '',
	'pmpro_smtp_connector_brevo_api_key'    => 'forged-brevo-key',
	'pmpro_smtp_connector_resend_api_key'   => 're_saved_editable_key_1234',
);

$saved = pmpro_smtp_save_connection_settings();
$t::assert_true( $saved, 'Save returns true' );

$t::assert_same( 'sendgrid', get_option( 'pmpro_smtp_active_connector' ), 'DB active_connector preserved when constant-defined' );
$t::assert_same( 'postmark', get_option( 'pmpro_smtp_backup_connector' ), 'DB backup_connector preserved when constant-defined' );
$t::assert_same( '0', get_option( 'pmpro_smtp_test_mode' ), 'DB test_mode preserved when constant-defined' );

$db_generic = get_option( 'pmpro_smtp_connector_generic' );
$t::assert_same( 'smtp.db-old.example.com', $db_generic['host'], 'DB generic host preserved when constant-defined' );
$t::assert_same( 'DbOldPassword123', $db_generic['password'], 'DB generic password preserved (not cleared, not overwritten with constant)' );
$t::assert_same( '0', $db_generic['auth'], 'DB generic auth checkbox preserved when disabled/constant' );
$t::assert_same( '1', $db_generic['force_from_email'], 'DB generic force_from_email preserved when disabled/constant' );

$db_brevo = get_option( 'pmpro_smtp_connector_brevo' );
$t::assert_same( 'xkeysib-db-old-brevo', $db_brevo['api_key'], 'DB brevo api_key preserved when constant-defined' );

$db_resend = get_option( 'pmpro_smtp_connector_resend' );
$t::assert_same( 're_saved_editable_key_1234', $db_resend['api_key'], 'Non-constant field still saves normally alongside constant-controlled fields' );

if ( $t::$failed > 0 ) {
	exit( 1 );
}
echo "Constants subprocess tests passed ({$t::$passed} assertions)\n";
