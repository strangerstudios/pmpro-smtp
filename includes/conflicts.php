<?php
/**
 * Dual-SMTP plugin and wp_mail() conflict detection.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detect other plugins or overrides competing for WordPress mail delivery.
 *
 * Checks whether wp_mail() is overridden outside wp-includes/pluggable.php and
 * inspects phpmailer_init and pre_wp_mail hooks for non-core, non-PMPro,
 * non-PMPro-SMTP callbacks.
 *
 * @return array[] List of conflicts: { name: string, source: string, hooks: string[], type: string }.
 */
function pmpro_smtp_detect_conflicts() {
	$conflicts = array();

	// 1. Check if wp_mail() itself has been overridden outside core pluggable.php.
	if ( function_exists( 'wp_mail' ) ) {
		try {
			$ref  = new ReflectionFunction( 'wp_mail' );
			$file = pmpro_smtp_normalize_path( (string) $ref->getFileName() );
			if ( '' !== $file && ! pmpro_smtp_is_core_pluggable_file( $file ) ) {
				$identified = pmpro_smtp_identify_conflict_source( $file, 'wp_mail' );
				pmpro_smtp_add_conflict( $conflicts, $identified['name'], $identified['source'], 'wp_mail', 'wp_mail_override', $identified['known'] );
			}
		} catch ( ReflectionException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Ignore if wp_mail cannot be reflected.
		}
	}

	// 2. Inspect phpmailer_init and pre_wp_mail hooks for other active mailers.
	global $wp_filter;
	if ( ! is_array( $wp_filter ) ) {
		return array_values( $conflicts );
	}

	foreach ( array( 'phpmailer_init', 'pre_wp_mail' ) as $hook_name ) {
		if ( empty( $wp_filter[ $hook_name ] ) ) {
			continue;
		}

		$callbacks_by_priority = array();
		if ( is_object( $wp_filter[ $hook_name ] ) && isset( $wp_filter[ $hook_name ]->callbacks ) && is_array( $wp_filter[ $hook_name ]->callbacks ) ) {
			$callbacks_by_priority = $wp_filter[ $hook_name ]->callbacks;
		} elseif ( is_array( $wp_filter[ $hook_name ] ) ) {
			$callbacks_by_priority = $wp_filter[ $hook_name ];
		}

		foreach ( $callbacks_by_priority as $priority_callbacks ) {
			if ( ! is_array( $priority_callbacks ) ) {
				continue;
			}
			foreach ( $priority_callbacks as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['function'] ) ) {
					continue;
				}

				$callback = $entry['function'];
				$info     = pmpro_smtp_inspect_hook_callback( $callback );
				if ( pmpro_smtp_is_ignored_mail_callback( $info['name'], $info['file'] ) ) {
					continue;
				}

				$identified = pmpro_smtp_identify_conflict_source( $info['file'], $info['name'] );
				pmpro_smtp_add_conflict( $conflicts, $identified['name'], $identified['source'], $hook_name, $hook_name, $identified['known'] );
			}
		}
	}

	return array_values( $conflicts );
}

/**
 * Add or merge a detected conflict entry into the list, deduplicated by display name.
 *
 * @param array  $conflicts Conflict map passed by reference.
 * @param string $name      Human-readable plugin name or relative path.
 * @param string $source    Relative file path or callback name.
 * @param string $hook      Hook or override name ('wp_mail', 'phpmailer_init', 'pre_wp_mail').
 * @param string $type      Conflict type identifier.
 * @param bool   $known     Whether this matched a known SMTP/mail plugin.
 * @return void
 */
function pmpro_smtp_add_conflict( array &$conflicts, $name, $source, $hook, $type, $known = false ) {
	$key = strtolower( $name );

	if ( isset( $conflicts[ $key ] ) ) {
		if ( ! in_array( $hook, $conflicts[ $key ]['hooks'], true ) ) {
			$conflicts[ $key ]['hooks'][] = $hook;
		}
		// Prefer wp_mail_override as the primary type when a plugin overrides both.
		if ( 'wp_mail_override' === $type ) {
			$conflicts[ $key ]['type'] = $type;
		}
		if ( $known ) {
			$conflicts[ $key ]['known'] = true;
		}
		return;
	}

	$conflicts[ $key ] = array(
		'name'   => $name,
		'source' => $source,
		'hooks'  => array( $hook ),
		'type'   => $type,
		'known'  => (bool) $known,
	);
}

/**
 * Normalize filesystem path separators to forward slashes.
 *
 * @param string $path Raw path.
 * @return string
 */
function pmpro_smtp_normalize_path( $path ) {
	return str_replace( '\\', '/', (string) $path );
}

/**
 * Check whether a file path is WordPress core's wp-includes/pluggable.php.
 *
 * @param string $normalized_path Normalized path.
 * @return bool
 */
function pmpro_smtp_is_core_pluggable_file( $normalized_path ) {
	$wpinc = defined( 'WPINC' ) ? trim( pmpro_smtp_normalize_path( WPINC ), '/' ) : 'wp-includes';
	return (bool) preg_match( '#/' . preg_quote( $wpinc, '#' ) . '/pluggable\.php$#', $normalized_path );
}

/**
 * Reflect a WordPress hook callback to obtain its printable name and source file.
 *
 * @param mixed $callback WordPress hook callback.
 * @return array { name: string, file: string }
 */
function pmpro_smtp_inspect_hook_callback( $callback ) {
	$name = '';
	$file = '';

	try {
		if ( is_string( $callback ) ) {
			$name = $callback;
			if ( false !== strpos( $callback, '::' ) ) {
				list( $class, $method ) = explode( '::', $callback, 2 );
				if ( method_exists( $class, $method ) ) {
					$ref  = new ReflectionMethod( $class, $method );
					$file = (string) $ref->getFileName();
				}
			} elseif ( function_exists( $callback ) ) {
				$ref  = new ReflectionFunction( $callback );
				$file = (string) $ref->getFileName();
			}
		} elseif ( is_array( $callback ) && 2 === count( $callback ) ) {
			$class  = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
			$method = (string) $callback[1];
			$name   = $class . '::' . $method;
			if ( method_exists( $callback[0], $method ) ) {
				$ref  = new ReflectionMethod( $callback[0], $method );
				$file = (string) $ref->getFileName();
			}
		} elseif ( $callback instanceof Closure ) {
			$ref  = new ReflectionFunction( $callback );
			$file = (string) $ref->getFileName();
			$name = 'Closure';
		} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
			$name = get_class( $callback ) . '::__invoke';
			$ref  = new ReflectionMethod( $callback, '__invoke' );
			$file = (string) $ref->getFileName();
		}
	} catch ( ReflectionException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		// Fall back to whatever name we already resolved.
	}

	return array(
		'name' => $name,
		'file' => pmpro_smtp_normalize_path( $file ),
	);
}

/**
 * Determine whether a phpmailer_init / pre_wp_mail callback belongs to
 * WordPress core, PMPro core, or PMPro SMTP itself and should be ignored.
 *
 * @param string $callback_name Printable callback name.
 * @param string $normalized_file Normalized source file path.
 * @return bool
 */
function pmpro_smtp_is_ignored_mail_callback( $callback_name, $normalized_file ) {
	$normalized_file = pmpro_smtp_normalize_path( $normalized_file );

	// Ignore PMPro SMTP's own callbacks and files.
	if ( 0 === strpos( $callback_name, 'pmpro_smtp_' ) || 0 === strpos( $callback_name, 'PMPRO_SMTP_' ) ) {
		return true;
	}

	if ( defined( 'PMPRO_SMTP_DIR' ) && '' !== $normalized_file ) {
		$our_dir = rtrim( pmpro_smtp_normalize_path( PMPRO_SMTP_DIR ), '/' ) . '/';
		if ( 0 === strpos( $normalized_file, $our_dir ) ) {
			return true;
		}
	}

	// Ignore PMPro Hosting MU-plugin mail infrastructure.
	if ( 0 === stripos( $callback_name, 'PMPro_Hosting_' ) ) {
		return true;
	}

	// Ignore PMPro core's known email formatting and logging callbacks.
	if (
		'pmpro_send_html' === $callback_name ||
		'pmpro_capture_phpmailer_from' === $callback_name ||
		0 === strpos( $callback_name, 'pmpro_email_' )
	) {
		return true;
	}

	if ( '' !== $normalized_file ) {
		if ( defined( 'PMPRO_DIR' ) ) {
			$pmpro_dir = rtrim( pmpro_smtp_normalize_path( PMPRO_DIR ), '/' ) . '/';
			if ( 0 === strpos( $normalized_file, $pmpro_dir ) ) {
				return true;
			}
		}

		// Ignore WordPress core files under wp-includes/ or wp-admin/.
		$wpinc = defined( 'WPINC' ) ? trim( pmpro_smtp_normalize_path( WPINC ), '/' ) : 'wp-includes';
		if ( false !== strpos( $normalized_file, '/' . $wpinc . '/' ) || false !== strpos( $normalized_file, '/wp-admin/' ) ) {
			return true;
		}

		if ( preg_match( '#/paid-memberships-pro/#', $normalized_file ) || false !== stripos( $normalized_file, '/pmpro-hosting/' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Map a file path or callback name to a known SMTP plugin title or clean relative path.
 *
 * @param string $normalized_file Normalized file path (may be empty).
 * @param string $callback_name   Printable callback name (may be empty).
 * @return array { name: string, source: string }
 */
function pmpro_smtp_identify_conflict_source( $normalized_file, $callback_name = '' ) {
	$source = pmpro_smtp_relative_conflict_path( $normalized_file );

	$known_plugins = array(
		'WP Mail SMTP'           => array(
			'dirs'      => array( 'wp-mail-smtp', 'wp-mail-smtp-pro' ),
			'callbacks' => array( 'WPMailSMTP\\', 'wp_mail_smtp' ),
		),
		'FluentSMTP'             => array(
			'dirs'      => array( 'fluent-smtp' ),
			'callbacks' => array( 'FluentMail\\', 'fluentMail' ),
		),
		'Gravity SMTP'           => array(
			'dirs'      => array( 'gravitysmtp' ),
			'callbacks' => array( 'Gravity_Forms\\Gravity_SMTP\\' ),
		),
		'Post SMTP'              => array(
			'dirs'      => array( 'post-smtp' ),
			'callbacks' => array( 'PostmanSmtp', 'PostmanMailEngine', 'Postman' ),
		),
		'SureMail'               => array(
			'dirs'      => array( 'suremails' ),
			'callbacks' => array( 'SureMails\\' ),
		),
		'WordPress SMTP'         => array(
			'dirs'      => array( 'smtp' ),
			'callbacks' => array( 'WordPress\\SMTP\\' ),
		),
		'Easy WP SMTP'           => array(
			'dirs'      => array( 'easy-wp-smtp' ),
			'callbacks' => array( 'EasyWPSMTP\\', 'swpsmtp_' ),
		),
		'WP SMTP'                => array(
			'dirs'      => array( 'wp-smtp' ),
			'callbacks' => array( 'WPSMTP\\' ),
		),
		'SMTP Mailer'            => array(
			'dirs'      => array( 'smtp-mailer' ),
			'callbacks' => array( 'smtp_mailer_' ),
		),
		'WP Offload SES'         => array(
			'dirs'      => array( 'wp-ses', 'wp-offload-ses' ),
			'callbacks' => array( 'DeliciousBrains\\WP_Offload_SES\\' ),
		),
		'Brevo (Sendinblue)'     => array(
			'dirs'      => array( 'mailin' ),
			'callbacks' => array( 'Sendinblue\\', 'Brevo\\' ),
		),
		'Mailgun for WordPress'  => array(
			'dirs'      => array( 'mailgun' ),
			'callbacks' => array( 'Mailgun\\', 'mg_api_' ),
		),
		'Postmark for WordPress' => array(
			'dirs'      => array( 'postmark-approved-wordpress-plugin' ),
			'callbacks' => array( 'Postmark_Mail' ),
		),
		'SendGrid'               => array(
			'dirs'      => array( 'sendgrid-email-delivery-simplified' ),
			'callbacks' => array( 'Sendgrid_' ),
		),
		'MailPoet'               => array(
			'dirs'      => array( 'mailpoet' ),
			'callbacks' => array( 'MailPoet\\' ),
		),
	);

	foreach ( $known_plugins as $label => $rules ) {
		foreach ( $rules['dirs'] as $dir ) {
			if (
				0 === stripos( $source, $dir . '/' ) ||
				false !== stripos( $normalized_file, '/plugins/' . $dir . '/' )
			) {
				return array(
					'name'   => $label,
					'source' => '' !== $source ? $source : $callback_name,
					'known'  => true,
				);
			}
		}

		if ( '' !== $callback_name ) {
			foreach ( $rules['callbacks'] as $prefix ) {
				if ( 0 === stripos( $callback_name, $prefix ) ) {
					return array(
						'name'   => $label,
						'source' => '' !== $source ? $source : $callback_name,
						'known'  => true,
					);
				}
			}
		}
	}

	if ( '' !== $source ) {
		return array(
			'name'   => $source,
			'source' => $source,
			'known'  => false,
		);
	}

	$fallback = '' !== $callback_name ? $callback_name : __( 'Unknown plugin or custom code', 'pmpro-smtp' );
	return array(
		'name'   => $fallback,
		'source' => $fallback,
		'known'  => false,
	);
}

/**
 * Strip local server directory prefixes to produce a clean plugin/mu-plugin basename.
 *
 * @param string $normalized_file Normalized absolute file path.
 * @return string Relative path (e.g. 'some-plugin/mail.php' or 'mu-plugins/smtp.php').
 */
function pmpro_smtp_relative_conflict_path( $normalized_file ) {
	if ( '' === $normalized_file ) {
		return '';
	}

	if ( defined( 'WP_PLUGIN_DIR' ) ) {
		$plugin_dir = rtrim( pmpro_smtp_normalize_path( WP_PLUGIN_DIR ), '/' ) . '/';
		if ( 0 === strpos( $normalized_file, $plugin_dir ) ) {
			return substr( $normalized_file, strlen( $plugin_dir ) );
		}
	}

	if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
		$mu_dir = rtrim( pmpro_smtp_normalize_path( WPMU_PLUGIN_DIR ), '/' ) . '/';
		if ( 0 === strpos( $normalized_file, $mu_dir ) ) {
			return 'mu-plugins/' . substr( $normalized_file, strlen( $mu_dir ) );
		}
	}

	if ( defined( 'WP_CONTENT_DIR' ) ) {
		$content_dir = rtrim( pmpro_smtp_normalize_path( WP_CONTENT_DIR ), '/' ) . '/';
		if ( 0 === strpos( $normalized_file, $content_dir ) ) {
			return substr( $normalized_file, strlen( $content_dir ) );
		}
	}

	if ( preg_match( '#/wp-content/(?:plugins|mu-plugins)/(.+)$#', $normalized_file, $matches ) ) {
		$is_mu = false !== strpos( $normalized_file, '/wp-content/mu-plugins/' );
		return $is_mu ? 'mu-plugins/' . $matches[1] : $matches[1];
	}

	if ( defined( 'ABSPATH' ) ) {
		$abspath = rtrim( pmpro_smtp_normalize_path( ABSPATH ), '/' ) . '/';
		if ( 0 === strpos( $normalized_file, $abspath ) ) {
			return substr( $normalized_file, strlen( $abspath ) );
		}
	}

	return basename( $normalized_file );
}

/**
 * Render an admin warning notice when email delivery conflicts are detected.
 *
 * @return void
 */
function pmpro_smtp_render_conflict_notice() {
	$conflicts = pmpro_smtp_detect_conflicts();
	if ( empty( $conflicts ) ) {
		return;
	}

	$confirmed_items = array();
	$generic_items   = array();

	foreach ( $conflicts as $conflict ) {
		$label = $conflict['name'];
		if ( ! empty( $conflict['source'] ) && $conflict['source'] !== $label ) {
			$label .= ' (' . $conflict['source'] . ')';
		}

		if ( ! empty( $conflict['known'] ) || 'wp_mail_override' === $conflict['type'] ) {
			$confirmed_items[] = $label;
		} else {
			$generic_items[] = $label;
		}
	}
	?>
	<div class="notice notice-warning">
		<?php if ( ! empty( $confirmed_items ) ) : ?>
			<p>
				<strong><?php esc_html_e( 'Potential Email Conflict Detected', 'pmpro-smtp' ); ?></strong> &mdash;
				<?php
				printf(
					/* translators: %s: comma-separated list of conflicting SMTP plugins or wp_mail overrides */
					esc_html__( 'Another SMTP plugin or wp_mail() override is active (%s). Running multiple SMTP plugins at the same time can cause duplicate sends, ignored settings, or delivery failures. Deactivate the other mail plugin or remove the override if it is not needed.', 'pmpro-smtp' ),
					esc_html( implode( ', ', $confirmed_items ) )
				);
				?>
			</p>
		<?php endif; ?>
		<?php if ( ! empty( $generic_items ) ) : ?>
			<p>
				<?php if ( empty( $confirmed_items ) ) : ?>
					<strong><?php esc_html_e( 'Other Email Hook Detected', 'pmpro-smtp' ); ?></strong> &mdash;
				<?php endif; ?>
				<?php
				printf(
					/* translators: %s: comma-separated list of plugins or custom callbacks hooking WordPress email delivery */
					esc_html__( 'Another plugin or custom code is hooking into WordPress email delivery (%s). This may be an email logger, formatter, or queue plugin, or it may override your PMPro SMTP settings. If emails do not deliver as expected, check whether it also manages SMTP sending.', 'pmpro-smtp' ),
					esc_html( implode( ', ', $generic_items ) )
				);
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}
