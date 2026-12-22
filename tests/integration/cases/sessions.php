<?php
/**
 * Force logout batch integration case.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/user.php';

$existing = get_user_by( 'login', 'audit_batch_user' );
if ( $existing ) {
	wp_delete_user( $existing->ID );
}

$userId = wp_insert_user(
	[
		'user_login'    => 'audit_batch_user',
		'user_pass'     => 'audit-pass-123',
		'user_email'    => 'audit-batch@example.test',
		'role'          => 'subscriber',
		'display_name'  => 'Audit Batch',
	]
);

if ( is_wp_error( $userId ) ) {
	mudrava_mt_test_assert( false, 'could not create session fixture user' );
	return;
}

$countSessions = static function ( int $id ): int {
	$sessions = get_user_meta( $id, 'session_tokens', true );
	return is_array( $sessions ) ? count( $sessions ) : 0;
};

try {
	$adminManager = WP_Session_Tokens::get_instance( 1 );
	$keep = $adminManager->create( time() + HOUR_IN_SECONDS );
	$adminManager->create( time() + HOUR_IN_SECONDS );
	$otherManager = WP_Session_Tokens::get_instance( $userId );
	$otherManager->create( time() + HOUR_IN_SECONDS );

	$module = new Mudrava\AdminTweaks\Modules\AdminTweaks\AdminTweaks();
	$method = new ReflectionMethod( $module, 'destroyUserSessions' );
	$method->setAccessible( true );
	$method->invoke( $module, 1, $keep, 1 );

	mudrava_mt_test_same( 1, $countSessions( 1 ), 'current admin keeps only the current session' );
	mudrava_mt_test_same( 0, $countSessions( $userId ), 'other user sessions are destroyed across batches' );
} finally {
	WP_Session_Tokens::get_instance( 1 )->destroy_all();
	WP_Session_Tokens::get_instance( $userId )->destroy_all();
	wp_delete_user( $userId );
}
