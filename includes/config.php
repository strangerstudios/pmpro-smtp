<?php
/**
 * Centralized configuration helpers with wp-config.php constant overrides.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Convert a constant or option value to a boolean.
 *
 * Handles native booleans as well as string/numeric forms ('1', '0', 'true', 'false').
 *
 * @param mixed $value Value to evaluate.
 * @return bool
 */
function pmpro_smtp_to_bool( $value ) {
	if ( is_bool( $value ) ) {
		return $value;
	}

	if ( is_int( $value ) || is_float( $value ) ) {
		return 0 !== (int) $value;
	}

	if ( is_string( $value ) ) {
		$filtered = filter_var( trim( $value ), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		if ( null !== $filtered ) {
			return $filtered;
		}
	}

	return (bool) $value;
}

/**
 * Get the constant name controlling a core plugin option, if defined.
 *
 * @param string $option_key Logical key: 'active_connector', 'backup_connector', 'test_mode', or 'timeout'.
 * @return string|null Defined constant name, or null if not controlled by a constant.
 */
function pmpro_smtp_get_option_constant( $option_key ) {
	$map = array(
		'active_connector' => array( 'PMPRO_SMTP_PROVIDER', 'PMPRO_SMTP_ACTIVE_CONNECTOR' ),
		'backup_connector' => array( 'PMPRO_SMTP_BACKUP_PROVIDER', 'PMPRO_SMTP_BACKUP_CONNECTOR' ),
		'test_mode'        => array( 'PMPRO_SMTP_TEST_MODE' ),
		'timeout'          => array( 'PMPRO_SMTP_TIMEOUT' ),
	);

	if ( empty( $map[ $option_key ] ) ) {
		return null;
	}

	foreach ( $map[ $option_key ] as $constant_name ) {
		if ( defined( $constant_name ) ) {
			return $constant_name;
		}
	}

	return null;
}

/**
 * Check whether a core plugin option is controlled by a wp-config.php constant.
 *
 * @param string $option_key Logical key: 'active_connector', 'backup_connector', 'test_mode', or 'timeout'.
 * @return bool
 */
function pmpro_smtp_is_option_constant( $option_key ) {
	return null !== pmpro_smtp_get_option_constant( $option_key );
}

/**
 * Get the candidate constant names for a connector setting field.
 *
 * Canonical form is PMPRO_SMTP_<CONNECTOR>_<FIELD>. Generic SMTP also accepts
 * short aliases (e.g. PMPRO_SMTP_HOST, PMPRO_SMTP_PORT) when the prefixed form
 * is not defined.
 *
 * @param string $connector_slug Connector slug (e.g. 'generic', 'sendgrid').
 * @param string $field_key      Field key (e.g. 'host', 'api_key').
 * @return string[]
 */
function pmpro_smtp_get_connector_setting_constants( $connector_slug, $field_key ) {
	$slug  = strtoupper( preg_replace( '/[^a-zA-Z0-9_]/', '_', (string) $connector_slug ) );
	$field = strtoupper( preg_replace( '/[^a-zA-Z0-9_]/', '_', (string) $field_key ) );

	$candidates = array( 'PMPRO_SMTP_' . $slug . '_' . $field );

	if ( 'generic' === $connector_slug ) {
		$generic_aliases = array(
			'host'             => 'PMPRO_SMTP_HOST',
			'port'             => 'PMPRO_SMTP_PORT',
			'encryption'       => 'PMPRO_SMTP_ENCRYPTION',
			'auth'             => 'PMPRO_SMTP_AUTH',
			'username'         => 'PMPRO_SMTP_USERNAME',
			'password'         => 'PMPRO_SMTP_PASSWORD',
			'force_from_email' => 'PMPRO_SMTP_FORCE_FROM_EMAIL',
		);

		if ( isset( $generic_aliases[ $field_key ] ) ) {
			$candidates[] = $generic_aliases[ $field_key ];
		}
	}

	return $candidates;
}

/**
 * Get the defined constant name controlling a connector field, if any.
 *
 * @param string $connector_slug Connector slug.
 * @param string $field_key      Field key.
 * @return string|null Defined constant name, or null if not defined.
 */
function pmpro_smtp_get_connector_setting_constant( $connector_slug, $field_key ) {
	foreach ( pmpro_smtp_get_connector_setting_constants( $connector_slug, $field_key ) as $constant_name ) {
		if ( defined( $constant_name ) ) {
			return $constant_name;
		}
	}

	return null;
}

/**
 * Check whether a connector field is controlled by a wp-config.php constant.
 *
 * @param string $connector_slug Connector slug.
 * @param string $field_key      Field key.
 * @return bool
 */
function pmpro_smtp_is_connector_setting_constant( $connector_slug, $field_key ) {
	return null !== pmpro_smtp_get_connector_setting_constant( $connector_slug, $field_key );
}

/**
 * Get the effective active (primary) connector slug.
 *
 * @return string Connector slug, or empty string for WordPress default.
 */
function pmpro_smtp_get_active_connector_key() {
	$constant = pmpro_smtp_get_option_constant( 'active_connector' );
	if ( null !== $constant ) {
		$active = sanitize_key( (string) constant( $constant ) );
	} else {
		$active = sanitize_key( (string) get_option( 'pmpro_smtp_active_connector', '' ) );
	}

	if ( '' === $active ) {
		return '';
	}

	$connectors = pmpro_smtp_get_connectors();
	return isset( $connectors[ $active ] ) ? $active : '';
}

/**
 * Get the effective backup connector slug.
 *
 * Rejects Generic SMTP and any value identical to the active connector.
 *
 * @return string Connector slug, or empty string if none is active.
 */
function pmpro_smtp_get_backup_connector_key() {
	$constant = pmpro_smtp_get_option_constant( 'backup_connector' );
	if ( null !== $constant ) {
		$backup = sanitize_key( (string) constant( $constant ) );
	} else {
		$backup = sanitize_key( (string) get_option( 'pmpro_smtp_backup_connector', '' ) );
	}

	if ( '' === $backup || 'generic' === $backup ) {
		return '';
	}

	$active     = pmpro_smtp_get_active_connector_key();
	$connectors = pmpro_smtp_get_connectors();

	if ( ! isset( $connectors[ $backup ] ) || $backup === $active ) {
		return '';
	}

	return $backup;
}

/**
 * Get the effective value of a connector setting, honoring wp-config.php constants.
 *
 * @param string $connector_slug Connector slug.
 * @param string $field_key      Field key.
 * @param mixed  $default        Default value if neither constant nor option is set.
 * @return mixed
 */
function pmpro_smtp_get_connector_setting( $connector_slug, $field_key, $default = '' ) {
	$constant = pmpro_smtp_get_connector_setting_constant( $connector_slug, $field_key );
	if ( null !== $constant ) {
		return pmpro_smtp_normalize_constant_field_value( $connector_slug, $field_key, constant( $constant ) );
	}

	$settings = get_option( 'pmpro_smtp_connector_' . $connector_slug, array() );
	if ( is_array( $settings ) && array_key_exists( $field_key, $settings ) ) {
		return $settings[ $field_key ];
	}

	return $default;
}

/**
 * Normalize a constant value to match the storage shape expected by connectors and UI.
 *
 * @param string $connector_slug Connector slug.
 * @param string $field_key      Field key.
 * @param mixed  $raw_value      Constant value.
 * @return string
 */
function pmpro_smtp_normalize_constant_field_value( $connector_slug, $field_key, $raw_value ) {
	$field_def  = null;
	$connectors = pmpro_smtp_get_connectors();
	if ( isset( $connectors[ $connector_slug ] ) ) {
		foreach ( $connectors[ $connector_slug ]->get_settings_fields() as $field ) {
			if ( isset( $field['key'] ) && $field['key'] === $field_key ) {
				$field_def = $field;
				break;
			}
		}
	}

	$type = ( is_array( $field_def ) && isset( $field_def['type'] ) ) ? $field_def['type'] : 'text';

	if ( 'checkbox' === $type ) {
		return pmpro_smtp_to_bool( $raw_value ) ? '1' : '0';
	}

	$value = is_scalar( $raw_value ) ? (string) $raw_value : '';

	if ( 'password' === $type && ! empty( $field_def['sensitive'] ) ) {
		// Strip CR/LF and surrounding whitespace without altering valid secret bytes.
		return str_replace( array( "\r", "\n" ), '', trim( $value ) );
	}

	if ( 'select' === $type ) {
		return strtolower( trim( $value ) );
	}

	return trim( $value );
}

/**
 * Get the connection timeout in seconds for SMTP and API requests.
 *
 * Uses PMPRO_SMTP_TIMEOUT when defined as a numeric value, otherwise defaults to
 * 15 seconds, then passes through the pmpro_smtp_timeout filter. Always coerced
 * to a positive integer (>= 1).
 *
 * @return int Timeout in seconds.
 */
function pmpro_smtp_get_timeout() {
	$default = 15;

	if ( defined( 'PMPRO_SMTP_TIMEOUT' ) && is_numeric( constant( 'PMPRO_SMTP_TIMEOUT' ) ) ) {
		$default = max( 1, (int) constant( 'PMPRO_SMTP_TIMEOUT' ) );
	}

	/**
	 * Filter the SMTP and API connection timeout in seconds.
	 *
	 * @param int $timeout Timeout in seconds. Default 15 (or PMPRO_SMTP_TIMEOUT).
	 */
	$timeout = apply_filters( 'pmpro_smtp_timeout', $default );

	return max( 1, (int) $timeout );
}
