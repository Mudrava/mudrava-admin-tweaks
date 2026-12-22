<?php
/**
 * Cleanup, trash and archive hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait CleanupHooks {

	/**
	 * Override trash auto-delete interval.
	 */
	private function setupTrashDays( int $days ): void {
		remove_action( 'wp_scheduled_delete', 'wp_scheduled_delete' );

		if ( $days <= 0 ) {
			return;
		}

		add_action( 'wp_scheduled_delete', function () use ( $days ): void {
			$this->deleteExpiredTrash( $days );
		} );
	}

	/**
	 * Delete expired trash using core status and metadata semantics.
	 */
	private function deleteExpiredTrash( int $days ): void {
		global $wpdb;

		$timestamp = time() - ( DAY_IN_SECONDS * $days );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk trash cleanup requires direct query.
		$posts = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}"
				. " WHERE meta_key = '_wp_trash_meta_time' AND meta_value < %d"
				. ' ORDER BY meta_id ASC LIMIT ' . self::TRASH_BATCH_SIZE,
				$timestamp,
			),
		);

		foreach ( $posts as $postId ) {
			$post = get_post( (int) $postId );

			if ( ! $post || $post->post_status !== 'trash' ) {
				delete_post_meta( (int) $postId, '_wp_trash_meta_status' );
				delete_post_meta( (int) $postId, '_wp_trash_meta_time' );
				continue;
			}

			wp_delete_post( (int) $postId );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk comment cleanup requires direct query.
		$comments = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT comment_id FROM {$wpdb->commentmeta}"
				. " WHERE meta_key = '_wp_trash_meta_time' AND meta_value < %d"
				. ' ORDER BY meta_id ASC LIMIT ' . self::TRASH_BATCH_SIZE,
				$timestamp,
			),
		);

		foreach ( $comments as $commentId ) {
			$comment = get_comment( (int) $commentId );

			if ( ! $comment || $comment->comment_approved !== 'trash' ) {
				delete_comment_meta( (int) $commentId, '_wp_trash_meta_status' );
				delete_comment_meta( (int) $commentId, '_wp_trash_meta_time' );
				continue;
			}

			wp_delete_comment( $comment );
		}

		if ( count( $posts ) >= self::TRASH_BATCH_SIZE || count( $comments ) >= self::TRASH_BATCH_SIZE ) {
			wp_schedule_single_event( time() + 60, 'wp_scheduled_delete' );
		}
	}

	/**
	 * Hide admin bar on the frontend.
	 */
	private function setupHideAdminBar( string $mode ): void {
		add_filter( 'show_admin_bar', static function ( bool $show ) use ( $mode ): bool {
			if ( $mode === 'all' ) {
				return false;
			}
			if ( $mode === 'non_admins' && ! current_user_can( 'manage_options' ) ) {
				return false;
			}
			return $show;
		} );
	}

	/**
	 * Completely disable RSS/Atom feeds.
	 */
	private function disableRssFeeds(): void {
		$redirect = static function (): void {
			wp_safe_redirect( home_url(), 302 );
			exit;
		};

		add_action( 'do_feed', $redirect, 1 );
		add_action( 'do_feed_rss', $redirect, 1 );
		add_action( 'do_feed_rss2', $redirect, 1 );
		add_action( 'do_feed_atom', $redirect, 1 );
		add_action( 'do_feed_rdf', $redirect, 1 );

		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	/**
	 * Remove Category: / Tag: / Author: prefixes from archive titles.
	 */
	private function removeArchivePrefixes( array $opts ): void {
		add_filter( 'get_the_archive_title', static function ( string $title ) use ( $opts ): string {
			if ( $opts['remove_category_prefix'] && is_category() ) {
				return single_cat_title( '', false ) ?: $title;
			}
			if ( $opts['remove_tag_prefix'] && is_tag() ) {
				return single_tag_title( '', false ) ?: $title;
			}
			if ( $opts['remove_author_prefix'] && is_author() ) {
				return get_the_author() ?: $title;
			}
			return $title;
		} );
	}
}
