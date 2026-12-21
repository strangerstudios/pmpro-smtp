<?php
/**
 * Settings admin page.
 *
 * From name/email and email log settings are managed by PMPro core.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the settings page.
 */
function pmpro_smtp_settings_page() {
	$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'connection';
	$tabs       = array(
		'connection' => __( 'Connection', 'pmpro-smtp' ),
		'test'       => __( 'Test Email', 'pmpro-smtp' ),
	);

	$saved = false;
	if (
		isset( $_POST['pmpro_smtp_settings_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pmpro_smtp_settings_nonce'] ) ), 'pmpro_smtp_settings_' . $active_tab )
	) {
		if ( 'connection' === $active_tab ) {
			$saved = pmpro_smtp_save_connection_settings();
		}
	}
	?>

	<div class="wrap pmpro_admin">

		<h1><?php esc_html_e( 'SMTP Settings', 'pmpro-smtp' ); ?></h1>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'pmpro-smtp' ); ?></p></div>
		<?php endif; ?>

		<?php if ( pmpro_smtp_is_test_mode() ) : ?>
			<div class="notice notice-warning">
				<p><strong><?php esc_html_e( 'Sandbox Mode Active', 'pmpro-smtp' ); ?></strong> &mdash; <?php esc_html_e( 'Emails are not being delivered. Disable sandbox mode when you are ready to send.', 'pmpro-smtp' ); ?></p>
			</div>
		<?php endif; ?>

		<?php pmpro_smtp_render_conflict_notice(); ?>

		<nav class="pmpro-nav-primary" aria-labelledby="pmpro-smtp-menu">
			<h2 id="pmpro-smtp-menu" class="screen-reader-text"><?php esc_html_e( 'Settings Sections', 'pmpro-smtp' ); ?></h2>
			<ul>
				<?php foreach ( $tabs as $tab_key => $tab_label ) :
					$url = add_query_arg( array( 'page' => 'pmpro-smtp', 'tab' => $tab_key ), admin_url( 'admin.php' ) );
					?>
					<li>
						<a href="<?php echo esc_url( $url ); ?>"<?php echo ( $tab_key === $active_tab ) ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $tab_label ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>

		<hr class="wp-header-end" />

		<div class="tab-content">
			<?php
			if ( 'connection' === $active_tab ) {
				pmpro_smtp_render_connection_tab();
			} else {
				pmpro_smtp_render_test_tab();
			}
			?>
		</div>
	
	</div>
	<?php
}

/**
 * Render a badge/note indicating a setting is controlled by a wp-config.php constant.
 *
 * @param string $constant_name Defined PHP constant name.
 * @return void
 */
function pmpro_smtp_render_constant_badge( $constant_name ) {
	?>
	<p class="description pmpro-smtp-constant-note">
		<span class="pmpro-smtp-constant-badge"><?php esc_html_e( 'Defined in wp-config.php', 'pmpro-smtp' ); ?></span>
		<code><?php echo esc_html( $constant_name ); ?></code>
	</p>
	<?php
}

// ============================================================================
// Connection tab
// ============================================================================

function pmpro_smtp_render_connection_tab() {
	$active_connector_key = pmpro_smtp_get_active_connector_key();
	$backup_connector_key = pmpro_smtp_get_backup_connector_key();
	$test_mode            = pmpro_smtp_is_test_mode();
	$active_const         = pmpro_smtp_get_option_constant( 'active_connector' );
	$backup_const         = pmpro_smtp_get_option_constant( 'backup_connector' );
	$test_mode_const      = pmpro_smtp_get_option_constant( 'test_mode' );
	$connectors           = pmpro_smtp_get_connectors();
	// Seed the filters with the same defaults WordPress core uses so the
	// displayed sender matches what is actually sent (and so PMPro's
	// wp_mail_from override, which only fires on the core default, applies here
	// too). The default address is derived by the shared connector helper, which
	// mirrors wp-includes/pluggable.php, so this display cannot drift from what
	// the connectors actually send.
	$effective_from_email = apply_filters( 'wp_mail_from', PMPRO_SMTP_Connector_Base::default_from_email() );
	$effective_from_name  = apply_filters( 'wp_mail_from_name', 'WordPress' );
	$pmpro_active         = defined( 'PMPRO_VERSION' );
	$sender_settings_url  = $pmpro_active
		? admin_url( 'admin.php?page=pmpro-emailsettings' )
		: admin_url( 'options-general.php' );
	$sender_settings_text = $pmpro_active
		? __( 'Edit sender settings in PMPro Email Settings', 'pmpro-smtp' )
		: __( 'Edit sender settings in WordPress General Settings', 'pmpro-smtp' );
	?>
	<form method="post">
		<?php wp_nonce_field( 'pmpro_smtp_settings_connection', 'pmpro_smtp_settings_nonce' ); ?>

		<div id="pmpro-smtp-connection" class="pmpro_section" data-visibility="shown">
			<div class="pmpro_section_toggle">
				<button class="pmpro_section-toggle-button" type="button" aria-expanded="true">
					<span class="dashicons dashicons-arrow-up-alt2"></span>
					<?php esc_html_e( 'Email Provider', 'pmpro-smtp' ); ?>
				</button>
			</div>
			<div class="pmpro_section_inside">
				<p><?php esc_html_e( 'Choose the service you want to use to send your site\'s emails. Select a provider and enter its credentials below.', 'pmpro-smtp' ); ?></p>

				<table class="form-table">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Current Sender', 'pmpro-smtp' ); ?></th>
							<td>
								<p>
									<strong><?php echo esc_html( $effective_from_name ); ?></strong>
									&lt;<?php echo esc_html( $effective_from_email ); ?>&gt;
								</p>
								<p class="description">
									<?php esc_html_e( 'By default, PMPro SMTP uses your existing WordPress or Paid Memberships Pro sender settings.', 'pmpro-smtp' ); ?>
									<a href="<?php echo esc_url( $sender_settings_url ); ?>"><?php echo esc_html( $sender_settings_text ); ?></a>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<div class="pmpro-smtp-connector-grid">
					<?php foreach ( $connectors as $key => $connector ) : ?>
						<label class="pmpro-smtp-connector-card <?php echo ( $key === $active_connector_key ) ? 'is-selected' : ''; ?><?php echo ( null !== $active_const ) ? ' is-disabled' : ''; ?>">
							<input type="radio" name="pmpro_smtp_active_connector" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $active_connector_key ); ?> <?php disabled( null !== $active_const ); ?> />
							<span class="pmpro-smtp-connector-title"><?php echo esc_html( $connector->get_title() ); ?></span>
						</label>
					<?php endforeach; ?>
					<label class="pmpro-smtp-connector-card <?php echo empty( $active_connector_key ) ? 'is-selected' : ''; ?><?php echo ( null !== $active_const ) ? ' is-disabled' : ''; ?>">
						<input type="radio" name="pmpro_smtp_active_connector" value="" <?php checked( '', $active_connector_key ); ?> <?php disabled( null !== $active_const ); ?> />
						<span class="pmpro-smtp-connector-title"><?php esc_html_e( 'None (WordPress default)', 'pmpro-smtp' ); ?></span>
					</label>
				</div>

				<?php if ( null !== $active_const ) : ?>
					<?php pmpro_smtp_render_constant_badge( $active_const ); ?>
				<?php endif; ?>

				<?php foreach ( $connectors as $key => $connector ) :
					$fields = $connector->get_settings_fields();
					?>
					<div class="pmpro-smtp-connector-fields" id="pmpro-smtp-fields-<?php echo esc_attr( $key ); ?>" <?php echo ( $key !== $active_connector_key ) ? 'style="display:none;"' : ''; ?>>
						<hr />
						<h3><?php echo esc_html( $connector->get_title() ); ?> <?php esc_html_e( 'Settings', 'pmpro-smtp' ); ?></h3>
						<?php if ( $connector->get_description() ) : ?>
							<p class="description"><?php echo esc_html( $connector->get_description() ); ?></p>
						<?php endif; ?>
						<table class="form-table">
							<tbody>
								<?php foreach ( $fields as $field ) :
									$field_key   = 'pmpro_smtp_connector_' . $key . '_' . $field['key'];
									$field_const = pmpro_smtp_get_connector_setting_constant( $key, $field['key'] );
									$is_const    = ( null !== $field_const );
									$saved_val   = pmpro_smtp_get_connector_setting( $key, $field['key'], '' );
									?>
									<tr>
										<th scope="row">
											<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
										</th>
										<td>
											<?php if ( 'select' === $field['type'] ) : ?>
												<select name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" <?php disabled( $is_const ); ?>>
													<?php if ( $is_const && '' !== $saved_val && ! array_key_exists( $saved_val, $field['options'] ) ) : ?>
														<option value="<?php echo esc_attr( $saved_val ); ?>" selected="selected"><?php echo esc_html( $saved_val ); ?></option>
													<?php endif; ?>
													<?php foreach ( $field['options'] as $opt_val => $opt_label ) : ?>
														<option value="<?php echo esc_attr( $opt_val ); ?>" <?php selected( $saved_val, $opt_val ); ?>><?php echo esc_html( $opt_label ); ?></option>
													<?php endforeach; ?>
												</select>
											<?php elseif ( 'checkbox' === $field['type'] ) : ?>
												<label>
													<input type="checkbox" name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" value="1" <?php checked( '1', $saved_val ); ?> <?php disabled( $is_const ); ?> />
													<?php echo isset( $field['desc'] ) ? esc_html( $field['desc'] ) : ''; ?>
												</label>
											<?php elseif ( 'password' === $field['type'] && $is_const ) : ?>
												<input
													type="password"
													name="<?php echo esc_attr( $field_key ); ?>"
													id="<?php echo esc_attr( $field_key ); ?>"
													value=""
													placeholder="<?php echo esc_attr( str_repeat( "\xE2\x80\xA2", 12 ) ); ?>"
													class="regular-text code"
													autocomplete="off"
													disabled="disabled"
												/>
											<?php elseif ( 'password' === $field['type'] ) : ?>
												<input
													type="text"
													name="<?php echo esc_attr( $field_key ); ?>"
													id="<?php echo esc_attr( $field_key ); ?>"
													value="<?php echo esc_attr( $saved_val ); ?>"
													class="regular-text code pmpro-smtp-secure-key"
													autocomplete="off"
												/>
											<?php else : ?>
												<input
													type="<?php echo esc_attr( $field['type'] ); ?>"
													name="<?php echo esc_attr( $field_key ); ?>"
													id="<?php echo esc_attr( $field_key ); ?>"
													value="<?php echo esc_attr( $saved_val ); ?>"
													placeholder="<?php echo isset( $field['placeholder'] ) ? esc_attr( $field['placeholder'] ) : ''; ?>"
													class="regular-text"
													<?php disabled( $is_const ); ?>
												/>
											<?php endif; ?>
											<?php if ( $is_const ) : ?>
												<?php pmpro_smtp_render_constant_badge( $field_const ); ?>
											<?php endif; ?>
											<?php if ( ! empty( $field['desc'] ) && 'checkbox' !== $field['type'] ) : ?>
												<p class="description"><?php echo esc_html( $field['desc'] ); ?></p>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div id="pmpro-smtp-backup" class="pmpro_section" data-visibility="shown">
			<div class="pmpro_section_toggle">
				<button class="pmpro_section-toggle-button" type="button" aria-expanded="true">
					<span class="dashicons dashicons-arrow-up-alt2"></span>
					<?php esc_html_e( 'Backup Provider', 'pmpro-smtp' ); ?>
				</button>
			</div>
			<div class="pmpro_section_inside">
				<p><?php esc_html_e( 'Optionally configure a secondary provider. If your primary provider fails, PMPro SMTP will automatically retry with the backup.', 'pmpro-smtp' ); ?></p>
				<p class="description"><?php esc_html_e( 'Automatic failover applies only when your primary provider is an API connector. When the primary provider is Custom SMTP, WordPress sends through PHPMailer directly and the backup is not used.', 'pmpro-smtp' ); ?></p>
				<table class="form-table">
					<tbody>
						<tr>
							<th scope="row"><label for="pmpro_smtp_backup_connector"><?php esc_html_e( 'Backup Provider', 'pmpro-smtp' ); ?></label></th>
							<td>
								<select name="pmpro_smtp_backup_connector" id="pmpro_smtp_backup_connector" <?php disabled( null !== $backup_const ); ?>>
									<option value=""><?php esc_html_e( '— None —', 'pmpro-smtp' ); ?></option>
									<?php foreach ( $connectors as $key => $connector ) :
										if ( $key === $active_connector_key || 'generic' === $key ) {
											continue;
										}
										?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $backup_connector_key, $key ); ?>><?php echo esc_html( $connector->get_title() ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php if ( null !== $backup_const ) : ?>
									<?php pmpro_smtp_render_constant_badge( $backup_const ); ?>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Custom SMTP cannot be used as a backup provider.', 'pmpro-smtp' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<div id="pmpro-smtp-sandbox" class="pmpro_section" data-visibility="shown">
			<div class="pmpro_section_toggle">
				<button class="pmpro_section-toggle-button" type="button" aria-expanded="true">
					<span class="dashicons dashicons-arrow-up-alt2"></span>
					<?php esc_html_e( 'Sandbox Mode', 'pmpro-smtp' ); ?>
				</button>
			</div>
			<div class="pmpro_section_inside">
				<table class="form-table">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable Sandbox Mode', 'pmpro-smtp' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="pmpro_smtp_test_mode" value="1" <?php checked( true, $test_mode ); ?> <?php disabled( null !== $test_mode_const ); ?> />
									<?php esc_html_e( 'Prevent all emails from being delivered.', 'pmpro-smtp' ); ?>
								</label>
								<?php if ( null !== $test_mode_const ) : ?>
									<?php pmpro_smtp_render_constant_badge( $test_mode_const ); ?>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'When enabled, emails are intercepted and discarded — nothing is sent. Useful for staging and development environments. Disable before going live.', 'pmpro-smtp' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<?php submit_button( __( 'Save Settings', 'pmpro-smtp' ) ); ?>
	</form>
	<?php
}

function pmpro_smtp_save_connection_settings() {
	// Explicit capability check — do not rely solely on the menu registration
	// gate so authorization survives any future change to how this runs.
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only called from pmpro_smtp_settings_page() after wp_verify_nonce() on pmpro_smtp_settings_nonce.
	$connectors = pmpro_smtp_get_connectors();

	// Active connector (preserve DB value when overridden in wp-config.php).
	if ( pmpro_smtp_is_option_constant( 'active_connector' ) ) {
		$effective_active = pmpro_smtp_get_active_connector_key();
	} else {
		$active = isset( $_POST['pmpro_smtp_active_connector'] ) ? sanitize_key( wp_unslash( $_POST['pmpro_smtp_active_connector'] ) ) : '';
		if ( ! empty( $active ) && ! isset( $connectors[ $active ] ) ) {
			$active = '';
		}
		update_option( 'pmpro_smtp_active_connector', $active );
		$effective_active = $active;
	}

	// Backup connector (preserve DB value when overridden in wp-config.php).
	// The UI already hides Generic and the active connector, but enforce both
	// here so a crafted POST cannot select them.
	if ( ! pmpro_smtp_is_option_constant( 'backup_connector' ) ) {
		$backup = isset( $_POST['pmpro_smtp_backup_connector'] ) ? sanitize_key( wp_unslash( $_POST['pmpro_smtp_backup_connector'] ) ) : '';
		if ( ! empty( $backup ) && ( ! isset( $connectors[ $backup ] ) || 'generic' === $backup || $backup === $effective_active ) ) {
			$backup = '';
		}
		update_option( 'pmpro_smtp_backup_connector', $backup );
	}

	// Sandbox mode (preserve DB value when overridden in wp-config.php).
	if ( ! pmpro_smtp_is_option_constant( 'test_mode' ) ) {
		update_option( 'pmpro_smtp_test_mode', isset( $_POST['pmpro_smtp_test_mode'] ) ? '1' : '0' );
	}

	// Per-connector settings.
	foreach ( $connectors as $key => $connector ) {
		$fields         = $connector->get_settings_fields();
		$existing       = get_option( 'pmpro_smtp_connector_' . $key, array() );
		$connector_data = is_array( $existing ) ? $existing : array();

		foreach ( $fields as $field ) {
			// Skip constant-controlled fields so disabled inputs never wipe DB values
			// and constant secrets are never persisted into the database.
			if ( pmpro_smtp_is_connector_setting_constant( $key, $field['key'] ) ) {
				continue;
			}

			$post_key = 'pmpro_smtp_connector_' . $key . '_' . $field['key'];

			if ( 'checkbox' === $field['type'] ) {
				$connector_data[ $field['key'] ] = isset( $_POST[ $post_key ] ) ? '1' : '0';
				continue;
			}

			if ( ! isset( $_POST[ $post_key ] ) ) {
				continue;
			}

			$raw_value = wp_unslash( $_POST[ $post_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below by field type; secrets keep their exact bytes (trimmed, CR/LF stripped).

			if ( 'password' === $field['type'] && ! empty( $field['sensitive'] ) ) {
				// Store the secret with surrounding whitespace and any embedded
				// CR/LF removed (the latter would otherwise allow header injection
				// when the value is used in an HTTP Authorization header), but
				// without sanitize_text_field(), which would mangle characters that
				// are legitimate in passwords/tokens. Mirrors how PMPro core stores
				// gateway secrets. The field shows its saved value, so an empty
				// submission means the admin cleared it.
				$connector_data[ $field['key'] ] = str_replace( array( "\r", "\n" ), '', trim( $raw_value ) );
			} else {
				$connector_data[ $field['key'] ] = sanitize_text_field( $raw_value );
			}
		}

		update_option( 'pmpro_smtp_connector_' . $key, $connector_data );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	return true;
}

// ============================================================================
// Test Email tab
// ============================================================================

function pmpro_smtp_render_test_tab() {
	$connector = pmpro_smtp_get_active_connector();
	?>
	<div id="pmpro-smtp-test" class="pmpro_section" data-visibility="shown">
		<div class="pmpro_section_toggle">
			<button class="pmpro_section-toggle-button" type="button" aria-expanded="true">
				<span class="dashicons dashicons-arrow-up-alt2"></span>
				<?php esc_html_e( 'Send a Test Email', 'pmpro-smtp' ); ?>
			</button>
		</div>
		<div class="pmpro_section_inside">
			<?php if ( null === $connector ) : ?>
				<p><?php printf(
					/* translators: %s: link to Connection tab */
					esc_html__( 'No provider is configured. %s to set up an email provider before sending a test.', 'pmpro-smtp' ),
					'<a href="' . esc_url( add_query_arg( array( 'page' => 'pmpro-smtp', 'tab' => 'connection' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Go to the Connection tab', 'pmpro-smtp' ) . '</a>'
				); ?></p>
			<?php else : ?>
				<p>
					<?php printf(
						/* translators: %s: connector title */
						esc_html__( 'Send a test email using your configured provider: %s.', 'pmpro-smtp' ),
						'<strong>' . esc_html( $connector->get_title() ) . '</strong>'
					); ?>
				</p>
				<table class="form-table">
					<tbody>
						<tr>
							<th scope="row"><label for="pmpro-smtp-test-email"><?php esc_html_e( 'Send To', 'pmpro-smtp' ); ?></label></th>
							<td>
								<input type="email" id="pmpro-smtp-test-email" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="regular-text" />
							</td>
						</tr>
					</tbody>
				</table>
				<p>
					<button type="button" id="pmpro-smtp-send-test" class="button button-primary"><?php esc_html_e( 'Send Test Email', 'pmpro-smtp' ); ?></button>
				</p>
				<div id="pmpro-smtp-test-result" class="notice inline" role="status" aria-live="polite" style="display:none;"></div>
			<?php endif; ?>
		</div>
	</div>
	<?php
}
