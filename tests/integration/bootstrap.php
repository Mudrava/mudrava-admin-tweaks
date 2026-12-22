<?php
/**
 * Shared assertions for isolated integration cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['mudrava_mt_test_failures'] = 0;
$GLOBALS['mudrava_mt_test_passes']   = 0;

function mudrava_mt_test_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		++$GLOBALS['mudrava_mt_test_passes'];
		echo 'PASS ' . $message . PHP_EOL;
		return;
	}

	++$GLOBALS['mudrava_mt_test_failures'];
	echo 'FAIL ' . $message . PHP_EOL;
}

function mudrava_mt_test_same( mixed $expected, mixed $actual, string $message ): void {
	mudrava_mt_test_assert(
		$expected === $actual,
		$message . ' expected=' . var_export( $expected, true ) . ' actual=' . var_export( $actual, true ),
	);
}

function mudrava_mt_test_finish(): void {
	$failures = $GLOBALS['mudrava_mt_test_failures'];
	$passes   = $GLOBALS['mudrava_mt_test_passes'];
	echo 'RESULT passes=' . $passes . ' failures=' . $failures . PHP_EOL;
	exit( $failures > 0 ? 1 : 0 );
}
