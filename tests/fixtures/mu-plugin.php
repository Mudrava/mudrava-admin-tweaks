<?php
/**
 * Test-only WordPress must-use fixture. Never included in release archives.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_mudrava_mt_test_nonce', static function (): void {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( [ 'message' => 'Login required.' ], 403 );
	}

	wp_send_json_success( [ 'nonce' => wp_create_nonce( 'mudrava_mt_admin' ) ] );
} );

add_filter( 'pre_wp_mail', static function ( $shortCircuit, $atts ) {
	$mode = get_option( 'mudrava_mt_test_mail_mode' );

	if ( 'success' === $mode || 'fail' === $mode ) {
		file_put_contents( '/tmp/mudrava-mt-test-mail.log', wp_json_encode( $atts ) . "\n", FILE_APPEND );
		return 'success' === $mode;
	}

	return $shortCircuit;
}, 10, 2 );

add_filter( 'pre_update_option_mudrava_mt_admin-tweaks_settings', static function ( $value, $oldValue ) {
	if ( get_option( 'mudrava_mt_test_fail_save' ) ) {
		return $oldValue;
	}

	return $value;
}, 10, 2 );
