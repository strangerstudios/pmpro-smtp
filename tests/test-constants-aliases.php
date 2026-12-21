<?php
/**
 * Isolated subprocess test for alias constants (PMPRO_SMTP_ACTIVE_CONNECTOR,
 * PMPRO_SMTP_BACKUP_CONNECTOR), boolean false override (PMPRO_SMTP_TEST_MODE),
 * and PMPRO_SMTP_RESEND_API_KEY.
 *
 * @package PMProSMTP
 */

define( 'PMPRO_SMTP_ACTIVE_CONNECTOR', 'resend' );
define( 'PMPRO_SMTP_BACKUP_CONNECTOR', 'postmark' );
define( 'PMPRO_SMTP_TEST_MODE', false );
define( 'PMPRO_SMTP_RESEND_API_KEY', 're_const_resend_secret_7890' );
define( 'PMPRO_SMTP_ENCRYPTION', 'none' );

require_once __DIR__ . '/bootstrap.php';

$t = 'PMPRO_SMTP_Test_Assertions';

// DB has test_mode='1' and active='brevo' — constants must override both (including false!).
update_option( 'pmpro_smtp_active_connector', 'brevo' );
update_option( 'pmpro_smtp_backup_connector', 'sendgrid' );
update_option( 'pmpro_smtp_test_mode', '1' );

$t::assert_same( 'resend', pmpro_smtp_get_active_connector_key(), 'PMPRO_SMTP_ACTIVE_CONNECTOR alias overrides DB' );
$t::assert_same( 'PMPRO_SMTP_ACTIVE_CONNECTOR', pmpro_smtp_get_option_constant( 'active_connector' ), 'Reports PMPRO_SMTP_ACTIVE_CONNECTOR constant name' );
$t::assert_same( 'postmark', pmpro_smtp_get_backup_connector_key(), 'PMPRO_SMTP_BACKUP_CONNECTOR alias overrides DB' );
$t::assert_same( false, pmpro_smtp_is_test_mode(), 'PMPRO_SMTP_TEST_MODE=false overrides DB test_mode=1' );
$t::assert_same( 're_const_resend_secret_7890', pmpro_smtp_get_connectors()['resend']->get_setting( 'api_key' ), 'PMPRO_SMTP_RESEND_API_KEY overrides DB' );

ob_start();
pmpro_smtp_render_connection_tab();
$html = ob_get_clean();
$t::assert_not_contains( 're_const_resend_secret_7890', $html, 'CRITICAL: Constant Resend API key NEVER echoed into HTML' );
$t::assert_contains( 'PMPRO_SMTP_RESEND_API_KEY', $html, 'Settings UI shows PMPRO_SMTP_RESEND_API_KEY badge' );
$t::assert_contains( '<option value="none" selected="selected">none</option>', $html, 'Unmatched constant select value renders a selected option instead of silently falling back' );

if ( $t::$failed > 0 ) {
	exit( 1 );
}
echo "Constants alias & false-override tests passed ({$t::$passed} assertions)\n";
