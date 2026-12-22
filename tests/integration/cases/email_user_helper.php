<?php
/**
 * Shared user email confirmation test flow.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

function mudrava_mt_test_user_email_flow( bool $enabled, string $login, string $newEmail ): void {
	$existing = get_user_by( 'login', $login );
	if ( $existing ) {
		wp_delete_user( $existing->ID );
	}

	$userId = wp_insert_user(
		[
			'user_login'   => $login,
			'user_pass'    => 'audit-pass-123',
			'user_email'   => $login . '@example.test',
			'role'         => 'subscriber',
			'display_name' => 'Audit Email',
			'nickname'     => 'audit',
		]
	);

	if ( is_wp_error( $userId ) ) {
		mudrava_mt_test_assert( false, 'could not create user email fixture' );
		return;
	}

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
		wp_set_current_user( $userId );
		do_action( 'admin_init' );
		$originalEmail = get_userdata( $userId )->user_email;
		$_POST = [
			'user_id'         => $userId,
			'email'           => $newEmail,
			'nickname'        => 'audit',
			'display_name'    => 'Audit Email',
			'user_login'      => $login,
			'admin_bar_front' => 'true',
		];
		$_REQUEST = $_POST;

		do_action( 'personal_options_update', $userId );
		$result = edit_user( $userId );
		mudrava_mt_test_same( $userId, $result, 'user email profile update completes' );

		$pending = get_user_meta( $userId, '_new_email', true );
		$confirmationSent = false;
		foreach ( $mail as $item ) {
			if ( str_contains( $item['subject'] ?? '', 'Email Change Request' ) ) {
				$confirmationSent = true;
			}
		}

		if ( $enabled ) {
			mudrava_mt_test_same( $newEmail, get_userdata( $userId )->user_email, 'enabled user email changes immediately' );
			mudrava_mt_test_same( '', (string) $pending, 'enabled user email leaves no pending confirmation' );
			mudrava_mt_test_assert( ! $confirmationSent, 'enabled user email sends no confirmation request' );
		} else {
			mudrava_mt_test_same( $originalEmail, get_userdata( $userId )->user_email, 'disabled user email keeps core confirmation flow' );
			mudrava_mt_test_assert( is_array( $pending ) && ( $pending['newemail'] ?? '' ) === $newEmail, 'disabled user email stores pending confirmation' );
			mudrava_mt_test_assert( $confirmationSent, 'disabled user email sends confirmation request' );
		}
	} finally {
		wp_set_current_user( 1 );
		wp_delete_user( $userId );
		unset( $_POST, $_REQUEST );
	}
}
