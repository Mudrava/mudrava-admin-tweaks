<?php
/**
 * Media and upload hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait MediaHooks {

	/**
	 * Rename uploaded files to an MD5 hash.
	 */
	private function randomizeFilenames(): void {
		add_filter( 'wp_handle_upload_prefilter', static function ( array $file ): array {
			if ( ! isset( $file['name'] ) || ! is_string( $file['name'] ) || $file['name'] === '' ) {
				return $file;
			}

			$extension = sanitize_key( pathinfo( $file['name'], PATHINFO_EXTENSION ) );

			try {
				$hash = bin2hex( random_bytes( 16 ) );
			} catch ( \Throwable $error ) {
				$hash = md5( $file['name'] . wp_generate_password( 32, false ) );
			}

			$file['name'] = $hash . ( $extension !== '' ? '.' . $extension : '' );

			return $file;
		} );
	}

	/**
	 * Rename uploaded file to the parent post slug.
	 */
	private function renameToPostTitle(): void {
		add_filter( 'wp_handle_upload_prefilter', function ( array $file ): array {
			if ( ! isset( $file['name'] ) || ! is_string( $file['name'] ) || $file['name'] === '' ) {
				return $file;
			}

			try {
				$postId = absint( $this->postString( 'post_id' ) );
			} catch ( \InvalidArgumentException $error ) {
				return $file;
			}

			if ( $postId <= 0 ) {
				return $file;
			}

			$post = get_post( $postId );

			if ( ! $post || $post->post_name === '' ) {
				return $file;
			}

			$base      = sanitize_title( $post->post_name );
			$extension = sanitize_key( pathinfo( $file['name'], PATHINFO_EXTENSION ) );

			if ( $base === '' ) {
				return $file;
			}

			$file['name'] = $base . ( $extension !== '' ? '.' . $extension : '' );

			return $file;
		} );
	}

	/**
	 * Disable Gravatar requests.
	 */
	private function disableAvatars(): void {
		add_filter( 'pre_option_show_avatars', '__return_zero' );
		add_filter( 'pre_get_avatar', '__return_empty_string' );
	}
}
