<?php
/**
 * Trash cleanup semantics cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

$timestamp = time() - ( 20 * DAY_IN_SECONDS );
$publishId = wp_insert_post(
	[
		'post_title'  => 'Audit published post',
		'post_status' => 'publish',
	],
	true
);
$trashId = wp_insert_post(
	[
		'post_title'  => 'Audit trashed post',
		'post_status' => 'trash',
	],
	true
);

if ( is_wp_error( $publishId ) || is_wp_error( $trashId ) ) {
	mudrava_mt_test_assert( false, 'could not create trash post fixtures' );
	return;
}

$spamComment = 0;
$trashComment = 0;

try {
	add_post_meta( $publishId, '_wp_trash_meta_time', $timestamp );
	add_post_meta( $publishId, '_wp_trash_meta_status', 'publish' );
	add_post_meta( $trashId, '_wp_trash_meta_time', $timestamp );
	add_post_meta( $trashId, '_wp_trash_meta_status', 'trash' );

	$spamComment = wp_insert_comment(
		[
			'comment_post_ID'      => $publishId,
			'comment_author'       => 'Audit',
			'comment_author_email' => 'audit@example.test',
			'comment_content'      => 'Spam fixture',
			'comment_approved'     => 'spam',
		]
	);
	$trashComment = wp_insert_comment(
		[
			'comment_post_ID'      => $publishId,
			'comment_author'       => 'Audit',
			'comment_author_email' => 'audit@example.test',
			'comment_content'      => 'Trash fixture',
			'comment_approved'     => 'trash',
		]
	);

	mudrava_mt_test_assert( is_int( $spamComment ) && $spamComment > 0, 'created spam comment fixture' );
	mudrava_mt_test_assert( is_int( $trashComment ) && $trashComment > 0, 'created trashed comment fixture' );

	foreach ( [ $spamComment, $trashComment ] as $commentId ) {
		add_comment_meta( $commentId, '_wp_trash_meta_time', $timestamp );
		add_comment_meta( $commentId, '_wp_trash_meta_status', 'trash' );
	}

	do_action( 'wp_scheduled_delete' );

	mudrava_mt_test_same( 'publish', get_post_status( $publishId ), 'published post with stale meta is preserved' );
	mudrava_mt_test_same( '', (string) get_post_meta( $publishId, '_wp_trash_meta_time', true ), 'stale post meta is removed' );
	mudrava_mt_test_same( false, get_post_status( $trashId ), 'expired trashed post is deleted' );

	$spam = get_comment( $spamComment );
	mudrava_mt_test_assert( $spam instanceof WP_Comment, 'spam comment is preserved' );
	mudrava_mt_test_same( '', (string) get_comment_meta( $spamComment, '_wp_trash_meta_time', true ), 'stale spam comment meta is removed' );
	mudrava_mt_test_same( null, get_comment( $trashComment ), 'expired trashed comment is deleted' );
} finally {
	if ( $spamComment ) {
		wp_delete_comment( $spamComment, true );
	}
	if ( $trashComment && get_comment( $trashComment ) ) {
		wp_delete_comment( $trashComment, true );
	}
	wp_delete_post( $publishId, true );
	if ( get_post( $trashId ) ) {
		wp_delete_post( $trashId, true );
	}
}
