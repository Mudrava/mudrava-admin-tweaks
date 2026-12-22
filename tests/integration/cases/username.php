<?php
/**
 * Username lifecycle integration cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

foreach ( [ 'audit-account@example.test', 'audit-duplicate@example.test' ] as $email ) {
	$existing = get_user_by( 'email', $email );
	if ( $existing ) {
		wp_delete_user( $existing->ID );
	}
}

$userId = wp_insert_user(
	[
		'user_login'    => 'audit_account_user',
		'user_pass'     => 'audit-pass-123',
		'user_email'    => 'audit-account@example.test',
		'role'          => 'subscriber',
		'display_name'  => 'Audit Account',
		'nickname'      => 'audit',
	]
);

if ( is_wp_error( $userId ) ) {
	mudrava_mt_test_assert( false, 'could not create username fixture' );
	return;
}

$duplicateId = wp_insert_user(
	[
		'user_login'   => 'audit_duplicate_user',
		'user_pass'    => 'audit-pass-123',
		'user_email'   => 'audit-duplicate@example.test',
		'role'         => 'subscriber',
		'display_name' => 'Audit Duplicate',
		'nickname'     => 'audit',
	]
);

if ( is_wp_error( $duplicateId ) ) {
	$duplicateId = 0;
	wp_delete_user( $userId );
	mudrava_mt_test_assert( false, 'could not create duplicate username fixture' );
	return;
}

add_filter( 'pre_wp_mail', static function () {
	return true;
} );

$attempt = static function ( int $id, string $login, bool $validNonce = true ) {
	$user = get_userdata( $id );
	$_POST = [
		'user_id'         => $id,
		'user_login'      => $login,
		'email'           => $user->user_email,
		'nickname'        => 'audit',
		'display_name'    => 'Audit Account',
		'admin_bar_front' => 'true',
	];
	$_REQUEST = $_POST;
	$_REQUEST['_wpnonce'] = $validNonce ? wp_create_nonce( 'update-user_' . $id ) : 'invalid';
	$_POST['_wpnonce'] = $_REQUEST['_wpnonce'];

	if ( get_current_user_id() === $id ) {
		do_action( 'personal_options_update', $id );
	} else {
		do_action( 'edit_user_profile_update', $id );
	}

	return edit_user( $id );
};

try {
	wp_set_current_user( 1 );
	do_action( 'admin_init' );

	$result = $attempt( $userId, 'audit_account_renamed' );
	mudrava_mt_test_same( $userId, $result, 'valid username rename completes core update' );
	mudrava_mt_test_same( 'audit_account_renamed', get_userdata( $userId )->user_login, 'valid username is stored' );
	mudrava_mt_test_same( 'audit_account_renamed', get_userdata( $userId )->user_nicename, 'valid nicename is stored' );

	$result = $attempt( $userId, 'audit_duplicate_user' );
	mudrava_mt_test_assert( is_wp_error( $result ), 'duplicate username returns an error' );
	if ( is_wp_error( $result ) ) {
		mudrava_mt_test_same( 'Username already exists.', $result->get_error_message(), 'duplicate username error is explicit' );
	}
	mudrava_mt_test_same( 'audit_account_renamed', get_userdata( $userId )->user_login, 'duplicate does not change login' );

	$result = $attempt( $userId, 'bad login!' );
	mudrava_mt_test_assert( is_wp_error( $result ), 'illegal username returns an error' );
	mudrava_mt_test_same( 'audit_account_renamed', get_userdata( $userId )->user_login, 'illegal username does not change login' );

	$result = $attempt( $userId, 'audit_bad_nonce', false );
	mudrava_mt_test_assert( is_wp_error( $result ), 'invalid nonce returns an error' );
	mudrava_mt_test_same( 'audit_account_renamed', get_userdata( $userId )->user_login, 'invalid nonce does not change login' );

	wp_set_current_user( $userId );
	$result = $attempt( $userId, 'audit_subscriber_rename' );
	mudrava_mt_test_assert( is_wp_error( $result ), 'non administrator cannot rename' );
	mudrava_mt_test_same( 'audit_account_renamed', get_userdata( $userId )->user_login, 'non administrator login remains unchanged' );
} finally {
	wp_set_current_user( 1 );
	wp_delete_user( $userId );
	if ( $duplicateId ) {
		wp_delete_user( $duplicateId );
	}
	unset( $_POST, $_REQUEST );
}
