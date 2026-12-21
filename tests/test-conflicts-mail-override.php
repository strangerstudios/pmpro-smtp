<?php
/**
 * Isolated subprocess test for wp_mail() override conflict detection via ReflectionFunction.
 *
 * Pass argv[1] = "override" to define wp_mail() in a fake third-party plugin file,
 * or "core" to define wp_mail() in fake-wp/wp-includes/pluggable.php.
 *
 * @package PMProSMTP
 */

$mode = isset( $argv[1] ) ? $argv[1] : 'override';

require_once __DIR__ . '/bootstrap.php';

$t = 'PMPRO_SMTP_Test_Assertions';

if ( 'core' === $mode ) {
	$core_file = ABSPATH . WPINC . '/pluggable.php';
	if ( ! is_dir( dirname( $core_file ) ) ) {
		mkdir( dirname( $core_file ), 0777, true );
	}
	file_put_contents( $core_file, "<?php\nfunction wp_mail( \$to, \$subject, \$message ) { return true; }\n" );
	require_once $core_file;

	$conflicts = pmpro_smtp_detect_conflicts();
	$t::assert_same( 0, count( $conflicts ), 'Core wp-includes/pluggable.php wp_mail() produces zero conflicts' );
} elseif ( 'override' === $mode ) {
	$plugin_file = WP_PLUGIN_DIR . '/fluent-smtp/fluent-smtp.php';
	if ( ! is_dir( dirname( $plugin_file ) ) ) {
		mkdir( dirname( $plugin_file ), 0777, true );
	}
	file_put_contents( $plugin_file, "<?php\nfunction wp_mail( \$to, \$subject, \$message ) { return true; }\n" );
	require_once $plugin_file;

	$conflicts = pmpro_smtp_detect_conflicts();
	$t::assert_same( 1, count( $conflicts ), 'Overridden wp_mail() detected as conflict' );
	$t::assert_same( 'FluentSMTP', $conflicts[0]['name'], 'Identifies FluentSMTP from plugin directory' );
	$t::assert_same( 'fluent-smtp/fluent-smtp.php', $conflicts[0]['source'], 'Reports clean plugin basename' );
	$t::assert_same( 'wp_mail_override', $conflicts[0]['type'], 'Marks conflict type as wp_mail_override' );
} elseif ( 'mu' === $mode ) {
	$mu_file = WPMU_PLUGIN_DIR . '/custom-mailer.php';
	if ( ! is_dir( dirname( $mu_file ) ) ) {
		mkdir( dirname( $mu_file ), 0777, true );
	}
	file_put_contents( $mu_file, "<?php\nfunction wp_mail( \$to, \$subject, \$message ) { return true; }\n" );
	require_once $mu_file;

	$conflicts = pmpro_smtp_detect_conflicts();
	$t::assert_same( 1, count( $conflicts ), 'MU-plugin wp_mail() override detected' );
	$t::assert_same( 'mu-plugins/custom-mailer.php', $conflicts[0]['name'], 'Reports mu-plugins/ relative path cleanly' );
	$t::assert_not_contains( ABSPATH, $conflicts[0]['name'], 'Never exposes full server path' );
}

if ( $t::$failed > 0 ) {
	exit( 1 );
}

// Clean up this subprocess's temp fixture dir.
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

echo "mail override test ({$mode}) passed ({$t::$passed} assertions)\n";
