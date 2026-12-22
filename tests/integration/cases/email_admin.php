<?php
/**
 * Site admin email confirmation integration cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/admin.php';

$originalEmail = get_option( 'admin_email' );
$mail = [];
add_filter(
	'pre_wp_mail',
	static function ( $shortCircuit, $atts ) use ( &$mail ) {
		$mail[] = $atts;
		return true;
	},
	10,
	2
);

try {
	wp_set_current_user( 1 );
	do_action( 'admin_init' );
	delete_option( 'new_admin_email' );
	delete_option( 'adminhash' );
	add_option( 'new_admin_email', 'audit-admin-confirm@example.test' );

	mudrava_mt_test_same( 'audit-admin-confirm@example.test', get_option( 'admin_email' ), 'enabled admin email changes immediately' );
	mudrava_mt_test_same( false, get_option( 'new_admin_email' ), 'pending admin email is cleared' );
	mudrava_mt_test_same( false, get_option( 'adminhash' ), 'admin confirmation hash is cleared' );

	$confirmationSent = false;
	foreach ( $mail as $item ) {
		if ( str_contains( $item['subject'] ?? '', 'New Admin Email Address' ) ) {
			$confirmationSent = true;
		}
	}
	mudrava_mt_test_assert( ! $confirmationSent, 'admin confirmation email is not sent' );

	update_option( 'admin_email', $originalEmail );
	delete_option( 'new_admin_email' );
	delete_option( 'adminhash' );
	wp_set_current_user( 0 );
	add_option( 'new_admin_email', 'audit-logged-out@example.test' );
	mudrava_mt_test_same( $originalEmail, get_option( 'admin_email' ), 'logged out code cannot change admin email' );
	mudrava_mt_test_same( 'audit-logged-out@example.test', get_option( 'new_admin_email' ), 'logged out request leaves pending email untouched' );
} finally {
	update_option( 'admin_email', $originalEmail );
	delete_option( 'new_admin_email' );
	delete_option( 'adminhash' );
}
