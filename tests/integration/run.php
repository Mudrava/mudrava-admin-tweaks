<?php
/**
 * Isolated integration case runner.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$case = getenv( 'MT_CASE' ) ?: '';
$cases = [ 'core', 'settings', 'filenames', 'filename_post', 'hooks', 'branding', 'trash', 'sessions', 'username', 'email_admin', 'email_user_on', 'email_user_off', 'uninstall' ];

if ( ! in_array( $case, $cases, true ) ) {
	echo 'Unknown integration case: ' . $case . PHP_EOL;
	exit( 2 );
}

require __DIR__ . '/cases/' . $case . '.php';

mudrava_mt_test_finish();
