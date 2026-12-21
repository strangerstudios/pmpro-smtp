<?php
/**
 * Admin: menu registration, asset enqueueing, and AJAX handlers.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ============================================================================
// Menu
// ============================================================================

/**
 * Register admin pages under the Memberships (PMPro) menu.
 */
function pmpro_smtp_admin_menu() {
	// Primary settings page — appears as a submenu item.
	add_submenu_page(
		'pmpro-dashboard',
		__( 'SMTP Settings', 'pmpro-smtp' ),
		__( 'SMTP', 'pmpro-smtp' ),
		'manage_options',
		'pmpro-smtp',
		'pmpro_smtp_render_settings_page',
		999
	);
}
add_action( 'admin_menu', 'pmpro_smtp_admin_menu' );

/**
 * Render the settings page (delegates to adminpages/settings.php).
 */
function pmpro_smtp_render_settings_page() {
	require_once PMPRO_SMTP_DIR . '/adminpages/settings.php';
	pmpro_smtp_settings_page();
}

// ============================================================================
// Assets
// ============================================================================

/**
 * Enqueue admin CSS and JS on our pages only.
 */
function pmpro_smtp_admin_enqueue_scripts() {
	// Only on our admin page. Gate on the page query arg (as PMPro core does)
	// rather than the screen ID, which embeds PMPro's translated "Memberships"
	// menu title and so differs on non-English admins.
	if ( ! isset( $_REQUEST['page'] ) || 'pmpro-smtp' !== $_REQUEST['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check to decide whether to enqueue assets.
		return;
	}

	wp_enqueue_style(
		'pmpro-smtp-admin',
		plugins_url( 'assets/css/admin.css', PMPRO_SMTP_BASE_FILE ),
		array(),
		PMPRO_SMTP_VERSION
	);

	wp_enqueue_script(
		'pmpro-smtp-admin',
		plugins_url( 'assets/js/admin.js', PMPRO_SMTP_BASE_FILE ),
		array( 'jquery' ),
		PMPRO_SMTP_VERSION,
		true
	);

	wp_localize_script( 'pmpro-smtp-admin', 'pmproSMTP', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'pmpro_smtp_admin' ),
		'i18n'    => array(
			'sending'       => __( 'Sending...', 'pmpro-smtp' ),
			'testFailed'    => __( 'Test email failed: ', 'pmpro-smtp' ),
			'sendButton'    => __( 'Send Test Email', 'pmpro-smtp' ),
			'requestFailed' => __( 'Request failed.', 'pmpro-smtp' ),
			'hintLabel'     => __( 'Hint:', 'pmpro-smtp' ),
			'showDebug'     => __( 'Show debug details', 'pmpro-smtp' ),
		),
	) );
}
add_action( 'admin_enqueue_scripts', 'pmpro_smtp_admin_enqueue_scripts' );

// ============================================================================
// AJAX: Send test email
// ============================================================================

/**
 * Handle AJAX request to send a test email.
 */
function pmpro_smtp_ajax_send_test() {
	check_ajax_referer( 'pmpro_smtp_admin', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( __( 'Permission denied.', 'pmpro-smtp' ) );
	}

	$to = isset( $_POST['test_email'] ) ? sanitize_email( wp_unslash( $_POST['test_email'] ) ) : '';
	if ( empty( $to ) ) {
		$to = get_option( 'admin_email' );
	}

	$connector = pmpro_smtp_get_active_connector();
	if ( null === $connector ) {
		wp_send_json_error( __( 'No SMTP connector is configured. Please save your settings first.', 'pmpro-smtp' ) );
	}

	$atts = array(
		'to'      => $to,
		/* translators: %s: site name */
		'subject' => sprintf( __( '[%s] PMPro SMTP Test Email', 'pmpro-smtp' ), get_option( 'blogname' ) ),
		'message' => sprintf(
			/* translators: 1: connector title, 2: site URL, 3: date and time */
			__( "This is a test email sent from your site to confirm that PMPro SMTP is configured correctly.\n\nConnector: %1\$s\nSite: %2\$s\nDate: %3\$s", 'pmpro-smtp' ),
			$connector->get_title(),
			home_url(),
			current_time( 'Y-m-d H:i:s' )
		),
		'headers'     => array( 'Content-Type: text/plain; charset=UTF-8' ),
		'attachments' => array(),
	);

	pmpro_smtp_debug_data( array( 'active' => true ) );

	$result = wp_mail(
		$atts['to'],
		$atts['subject'],
		$atts['message'],
		$atts['headers'],
		$atts['attachments']
	);

	$debug = pmpro_smtp_debug_data();
	pmpro_smtp_debug_data( false );

	if ( pmpro_smtp_is_test_mode() ) {
		wp_send_json_success( __( 'Sandbox mode is active. The test email was not delivered.', 'pmpro-smtp' ) );
	}

	if ( ! $result ) {
		$secrets = pmpro_smtp_collect_secrets();
		$message = ! empty( $debug['error'] ) ? $debug['error'] : __( 'WordPress could not send the test email.', 'pmpro-smtp' );
		$details = ! empty( $debug['log'] ) ? implode( "\n", $debug['log'] ) : '';

		$message = pmpro_smtp_redact_secrets( $message, $secrets );
		$details = pmpro_smtp_redact_smtp_debug( $details, $secrets );

		$hint_context = array(
			'connector' => $connector->get_name(),
		);
		if ( 'generic' === $connector->get_name() ) {
			$hint_context['host']       = $connector->get_setting( 'host' );
			$hint_context['port']       = (int) $connector->get_setting( 'port' );
			$hint_context['encryption'] = $connector->get_setting( 'encryption', '' );
		}

		$hint = pmpro_smtp_get_error_hint( $message, $details, $hint_context );

		wp_send_json_error(
			array(
				'message' => $message,
				'details' => $details,
				'hint'    => $hint,
			)
		);
	}

	/* translators: %s: recipient email address (escaped client-side at render time) */
	wp_send_json_success( sprintf( __( 'Test email sent to %s.', 'pmpro-smtp' ), $to ) );
}
add_action( 'wp_ajax_pmpro_smtp_send_test', 'pmpro_smtp_ajax_send_test' );

// ============================================================================
// Settings link on Plugins page
// ============================================================================

/**
 * Add a Settings link to the plugin row on the Plugins page.
 *
 * @param array $links
 * @return array
 */
function pmpro_smtp_plugin_action_links( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=pmpro-smtp' ) ) . '">' . __( 'Settings', 'pmpro-smtp' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . PMPRO_SMTP_BASENAME, 'pmpro_smtp_plugin_action_links' );
