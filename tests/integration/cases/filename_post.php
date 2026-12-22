<?php
/**
 * Post slug upload filename cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

$postId = wp_insert_post(
	[
		'post_title'  => 'Filename Post',
		'post_name'   => 'filename-post',
		'post_status' => 'publish',
	],
	true
);

if ( is_wp_error( $postId ) ) {
	mudrava_mt_test_assert( false, 'could not create filename fixture' );
	return;
}

try {
	$_POST['post_id'] = $postId;
	$result = apply_filters( 'wp_handle_upload_prefilter', [ 'name' => 'photo.JPG' ] );
	mudrava_mt_test_same( 'filename-post.jpg', $result['name'], 'upload uses the parent post slug' );

	$result = apply_filters( 'wp_handle_upload_prefilter', [ 'name' => 'README' ] );
	mudrava_mt_test_same( 'filename-post', $result['name'], 'post slug rename handles missing extension' );

	$_POST['post_id'] = [ 'bad' ];
	$invalid = [ 'name' => 'photo.JPG' ];
	mudrava_mt_test_same( $invalid, apply_filters( 'wp_handle_upload_prefilter', $invalid ), 'malformed post id leaves filename unchanged' );
} finally {
	unset( $_POST['post_id'] );
	wp_delete_post( $postId, true );
}
