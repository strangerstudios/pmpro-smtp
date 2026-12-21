<?php
/**
 * Minimal WordPress & PHPMailer stub bootstrap for PMPro SMTP standalone unit tests.
 *
 * @package PMProSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', rtrim( sys_get_temp_dir(), '/\\' ) . '/pmpro-smtp-test-' . getmypid() . '/' );
}
if ( ! defined( 'WPINC' ) ) {
	define( 'WPINC', 'wp-includes' );
}
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
}
if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
	define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
}
if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
	define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
}

$GLOBALS['pmpro_smtp_test_options']       = array();
$GLOBALS['pmpro_smtp_test_http_requests'] = array();
$GLOBALS['pmpro_smtp_test_http_response'] = array(
	'response' => array( 'code' => 200 ),
	'body'     => '{}',
);
$GLOBALS['wp_filter']                     = array();

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors     = array();
		public $error_data = array();

		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->errors[ $code ][] = $message;
				if ( '' !== $data ) {
					$this->error_data[ $code ] = $data;
				}
			}
		}

		public function get_error_code() {
			$codes = array_keys( $this->errors );
			return empty( $codes ) ? '' : $codes[0];
		}

		public function get_error_message( $code = '' ) {
			if ( '' === $code ) {
				$code = $this->get_error_code();
			}
			return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : '';
		}
	}
}

if ( ! class_exists( 'WP_Hook' ) ) {
	class WP_Hook {
		public $callbacks = array();
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) {
		echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $display = true ) {
		$result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
		if ( $display ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $display = true ) {
		$result = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
		if ( $display ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'disabled' ) ) {
	function disabled( $disabled, $current = true, $display = true ) {
		$result = ( (string) $disabled === (string) $current ) ? ' disabled="disabled"' : '';
		if ( $display ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="test-nonce" />';
	}
}

if ( ! function_exists( 'submit_button' ) ) {
	function submit_button( $text = 'Save Changes' ) {
		echo '<button type="submit">' . esc_html( $text ) . '</button>';
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.com/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url ) {
		return $url . '?' . http_build_query( $args );
	}
}

if ( ! function_exists( 'network_home_url' ) ) {
	function network_home_url( $path = '' ) {
		return 'https://example.com/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $str ) ) );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return true;
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return false;
	}
}

if ( ! function_exists( 'plugin_basename' ) ) {
	function plugin_basename( $file ) {
		return 'pmpro-smtp/' . basename( $file );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['pmpro_smtp_test_options'] ) ? $GLOBALS['pmpro_smtp_test_options'][ $name ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value ) {
		$GLOBALS['pmpro_smtp_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		if ( ! isset( $GLOBALS['wp_filter'][ $hook ] ) ) {
			$GLOBALS['wp_filter'][ $hook ] = new WP_Hook();
		}
		$GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ][] = array(
			'function'      => $callback,
			'accepted_args' => $accepted_args,
		);
		ksort( $GLOBALS['wp_filter'][ $hook ]->callbacks );
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		return add_filter( $hook, $callback, $priority, $accepted_args );
	}
}

if ( ! function_exists( 'remove_all_filters' ) ) {
	function remove_all_filters( $hook ) {
		unset( $GLOBALS['wp_filter'][ $hook ] );
	}
}

if ( ! function_exists( 'has_filter' ) ) {
	function has_filter( $hook, $callback = false ) {
		if ( empty( $GLOBALS['wp_filter'][ $hook ]->callbacks ) ) {
			return false;
		}
		if ( false === $callback ) {
			return true;
		}
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $priority => $entries ) {
			foreach ( $entries as $entry ) {
				if ( $entry['function'] === $callback ) {
					return $priority;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		if ( empty( $GLOBALS['wp_filter'][ $hook ]->callbacks ) ) {
			return $value;
		}
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $entries ) {
			foreach ( $entries as $entry ) {
				$call_args = array_merge( array( $value ), array_slice( $args, 0, max( 0, $entry['accepted_args'] - 1 ) ) );
				$value     = call_user_func_array( $entry['function'], $call_args );
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) {
		if ( empty( $GLOBALS['wp_filter'][ $hook ]->callbacks ) ) {
			return;
		}
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $entries ) {
			foreach ( $entries as $entry ) {
				$call_args = array_slice( $args, 0, $entry['accepted_args'] );
				call_user_func_array( $entry['function'], $call_args );
			}
		}
	}
}

if ( ! function_exists( 'wp_safe_remote_post' ) ) {
	function wp_safe_remote_post( $url, $args = array() ) {
		$GLOBALS['pmpro_smtp_test_http_requests'][] = array(
			'url'  => $url,
			'args' => $args,
		);
		$resp = $GLOBALS['pmpro_smtp_test_http_response'];
		if ( is_callable( $resp ) ) {
			return call_user_func( $resp, $url, $args );
		}
		return $resp;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		return isset( $response['body'] ) ? (string) $response['body'] : '';
	}
}

// Lightweight PHPMailer/SMTP doubles for unit tests.
require_once __DIR__ . '/stubs-phpmailer.php';

// Load plugin files.
require_once dirname( __DIR__ ) . '/pmpro-smtp.php';
pmpro_smtp_includes();
require_once dirname( __DIR__ ) . '/adminpages/settings.php';

/**
 * Simple assertion helpers for standalone test runner.
 */
class PMPRO_SMTP_Test_Assertions {
	public static $passed = 0;
	public static $failed = 0;

	public static function assert_same( $expected, $actual, $label ) {
		if ( $expected === $actual ) {
			self::$passed++;
			return;
		}
		self::$failed++;
		fwrite( STDERR, "FAIL: {$label}\n  Expected: " . var_export( $expected, true ) . "\n  Actual:   " . var_export( $actual, true ) . "\n" );
	}

	public static function assert_true( $condition, $label ) {
		self::assert_same( true, (bool) $condition, $label );
	}

	public static function assert_false( $condition, $label ) {
		self::assert_same( false, (bool) $condition, $label );
	}

	public static function assert_contains( $needle, $haystack, $label ) {
		if ( is_string( $haystack ) && false !== strpos( $haystack, $needle ) ) {
			self::$passed++;
			return;
		}
		self::$failed++;
		fwrite( STDERR, "FAIL: {$label}\n  Expected to contain: " . var_export( $needle, true ) . "\n  Actual: " . var_export( $haystack, true ) . "\n" );
	}

	public static function assert_not_contains( $needle, $haystack, $label ) {
		if ( is_string( $haystack ) && false === strpos( $haystack, $needle ) ) {
			self::$passed++;
			return;
		}
		self::$failed++;
		fwrite( STDERR, "FAIL: {$label}\n  Expected NOT to contain: " . var_export( $needle, true ) . "\n  Actual: " . var_export( $haystack, true ) . "\n" );
	}
}
