<?php
/**
 * Random upload filename cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

$result = apply_filters( 'wp_handle_upload_prefilter', [ 'name' => 'Photo.JPG' ] );
mudrava_mt_test_assert( (bool) preg_match( '/^[a-f0-9]{32}\.jpg$/', $result['name'] ), 'random filename keeps a safe lowercase extension' );

$result = apply_filters( 'wp_handle_upload_prefilter', [ 'name' => 'README' ] );
mudrava_mt_test_assert( (bool) preg_match( '/^[a-f0-9]{32}$/', $result['name'] ), 'extensionless upload does not gain a trailing dot' );

$result = apply_filters( 'wp_handle_upload_prefilter', [ 'name' => 'archive.tar.gz' ] );
mudrava_mt_test_assert( str_ends_with( $result['name'], '.gz' ), 'random filename uses the final extension' );

$invalid = [ 'name' => [ 'bad' ] ];
mudrava_mt_test_same( $invalid, apply_filters( 'wp_handle_upload_prefilter', $invalid ), 'malformed upload name is left untouched' );
