<?php
/**
 * Admin list table column hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait ColumnsHooks {

	/**
	 * Enqueue list-table CSS for the custom admin columns.
	 */
	private function enqueueAdminColumnStyles(): void {
		add_action(
			'admin_enqueue_scripts',
			function ( string $hookSuffix ): void {
				if ( ! in_array( $hookSuffix, [ 'edit.php', 'upload.php', 'users.php', 'edit-tags.php' ], true ) ) {
					return;
				}

				$this->enqueueStyle( 'admin-tweaks-columns', 'admin-tweaks-columns.css' );
			},
		);
	}

	/**
	 * Add ID column to Posts, Pages, Media, Categories, Users.
	 */
	private function addIdColumns(): void {
		add_action( 'admin_init', static function (): void {
			/* Posts & Pages */
			foreach ( get_post_types( [ 'public' => true ] ) as $type ) {
				if ( 'attachment' === $type ) {
					continue; // Media Library has its own list-table hooks below.
				}

				add_filter( "manage_{$type}_posts_columns", static function ( array $cols ): array {
					return [ 'mdkit_id' => 'ID' ] + $cols;
				} );
				add_action( "manage_{$type}_posts_custom_column", static function ( string $col, int $postId ): void {
					if ( $col === 'mdkit_id' ) {
						echo (int) $postId;
					}
				}, 10, 2 );
				add_filter( "manage_edit-{$type}_sortable_columns", static function ( array $cols ): array {
					$cols['mdkit_id'] = 'ID';
					return $cols;
				} );
			}

			/* Media Library */
			add_filter( 'manage_upload_columns', static function ( array $cols ): array {
				return [ 'mdkit_id' => 'ID' ] + $cols;
			} );
			add_action( 'manage_media_custom_column', static function ( string $col, int $postId ): void {
				if ( $col === 'mdkit_id' ) {
					echo (int) $postId;
				}
			}, 10, 2 );
			add_filter( 'manage_upload_sortable_columns', static function ( array $cols ): array {
				$cols['mdkit_id'] = 'ID';
				return $cols;
			} );

			/* Categories & Tags */
			foreach ( get_taxonomies( [ 'public' => true ] ) as $tax ) {
				add_filter( "manage_edit-{$tax}_columns", static function ( array $cols ): array {
					return [ 'mdkit_id' => 'ID' ] + $cols;
				} );
				add_filter( "manage_{$tax}_custom_column", static function ( string $content, string $col, int $termId ): string {
					return $col === 'mdkit_id' ? (string) $termId : $content;
				}, 10, 3 );
			}

			/* Users */
			add_filter( 'manage_users_columns', static function ( array $cols ): array {
				return [ 'mdkit_id' => 'ID' ] + $cols;
			} );
			add_filter( 'manage_users_custom_column', static function ( string $content, string $col, int $userId ): string {
				return $col === 'mdkit_id' ? (string) $userId : $content;
			}, 10, 3 );
		} );
	}

	/**
	 * Add featured image thumbnail column to selected post types.
	 */
	private function addFeaturedImageColumns( array $postTypes ): void {
		foreach ( $postTypes as $type ) {
			add_filter( "manage_{$type}_posts_columns", static function ( array $cols ): array {
				$newCols = [];
				foreach ( $cols as $key => $label ) {
					if ( $key === 'title' ) {
						$newCols['mdkit_thumb'] = __( 'Image', 'mudrava-admin-tweaks' );
					}
					$newCols[ $key ] = $label;
				}
				return $newCols;
			} );

			add_action( "manage_{$type}_posts_custom_column", static function ( string $col, int $postId ): void {
				if ( $col === 'mdkit_thumb' ) {
					$thumb = get_the_post_thumbnail( $postId, [ 40, 40 ], [ 'style' => 'border-radius:4px;' ] );
					echo $thumb !== '' ? wp_kses_post( $thumb ) : '-';
				}
			}, 10, 2 );
		}
	}

	/**
	 * Add "Last Modified" date column to post list tables.
	 */
	private function addModifiedDateColumn(): void {
		add_action( 'admin_init', static function (): void {
			foreach ( get_post_types( [ 'public' => true ] ) as $type ) {
				add_filter( "manage_{$type}_posts_columns", static function ( array $cols ): array {
					$cols['mdkit_modified'] = __( 'Modified', 'mudrava-admin-tweaks' );
					return $cols;
				} );

				add_action( "manage_{$type}_posts_custom_column", static function ( string $col, int $postId ): void {
					if ( $col === 'mdkit_modified' ) {
						$post = get_post( $postId );
						echo $post ? esc_html( get_the_modified_date( 'Y/m/d', $post ) ) : '-';
					}
				}, 10, 2 );

				add_filter( "manage_edit-{$type}_sortable_columns", static function ( array $cols ): array {
					$cols['mdkit_modified'] = 'modified';
					return $cols;
				} );
			}

			/* Media Library list uses upload-specific hooks, not {$type}_posts. */
			add_filter( 'manage_upload_columns', static function ( array $cols ): array {
				$cols['mdkit_modified'] = __( 'Modified', 'mudrava-admin-tweaks' );
				return $cols;
			} );
			add_action( 'manage_media_custom_column', static function ( string $col, int $postId ): void {
				if ( $col === 'mdkit_modified' ) {
					$post = get_post( $postId );
					echo $post ? esc_html( get_the_modified_date( 'Y/m/d', $post ) ) : '-';
				}
			}, 10, 2 );
			add_filter( 'manage_upload_sortable_columns', static function ( array $cols ): array {
				$cols['mdkit_modified'] = 'modified';
				return $cols;
			} );
		} );
	}
}
