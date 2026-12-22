<?php
/**
 * AJAX endpoints and session batch processing.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait AjaxHooks {



	public function ajaxSave(): void {
		check_ajax_referer( 'mudrava_mt_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to do this.', 'mudrava-admin-tweaks' ) ], 403 );
		}

		$current = $this->getSettings();

		try {
			$tab   = sanitize_key( $this->postString( 'tab' ) );
			$fields = match ( $tab ) {
				'general' => [
					'change_admin_email_without_confirm' => $this->postBool( 'change_admin_email_without_confirm' ),
					'change_user_email_without_confirm'  => $this->postBool( 'change_user_email_without_confirm' ),
					'allow_username_change'              => $this->postBool( 'allow_username_change' ),
					'disable_fullscreen_editor'          => $this->postBool( 'disable_fullscreen_editor' ),
					'redirect_after_login'               => esc_url_raw( $this->postString( 'redirect_after_login' ) ),
					'redirect_after_logout'              => esc_url_raw( $this->postString( 'redirect_after_logout' ) ),
				],
				'branding' => [
					'footer_text'            => wp_kses_post( $this->postString( 'footer_text' ) ),
					'footer_logo_id'         => $this->postInteger( 'footer_logo_id', 0, 0 ),
					'admin_bar_logo_id'      => $this->postInteger( 'admin_bar_logo_id', 0, 0 ),
					'admin_bar_logo_url'     => esc_url_raw( $this->postString( 'admin_bar_logo_url' ) ),
					'hide_wp_logo_admin_bar' => $this->postBool( 'hide_wp_logo_admin_bar' ),
					'visit_site_new_tab'     => $this->postBool( 'visit_site_new_tab' ),
				],
				'columns' => $this->sanitizeColumnsTab(),
				'media' => [
					'disable_big_image_scaling'  => $this->postBool( 'disable_big_image_scaling' ),
					'disable_year_month_folders' => $this->postBool( 'disable_year_month_folders' ),
					'randomize_upload_filenames' => $this->postBool( 'randomize_upload_filenames' ),
					'rename_file_to_post_title'  => $this->postBool( 'rename_file_to_post_title' ),
					'disable_avatars'            => $this->postBool( 'disable_avatars' ),
				],
				'security' => [
					'hide_wp_version'              => $this->postBool( 'hide_wp_version' ),
					'disable_file_editing'         => $this->postBool( 'disable_file_editing' ),
					'disable_rest_users_endpoint'  => $this->postBool( 'disable_rest_users_endpoint' ),
					'remove_rest_api_link'         => $this->postBool( 'remove_rest_api_link' ),
					'remove_x_pingback_header'     => $this->postBool( 'remove_x_pingback_header' ),
					'disable_search_frontend'      => $this->postBool( 'disable_search_frontend' ),
				],
				'notifications' => [
					'disable_site_health_emails'          => $this->postBool( 'disable_site_health_emails' ),
					'disable_update_emails'               => $this->postBool( 'disable_update_emails' ),
					'disable_email_verification_screen'   => $this->postBool( 'disable_email_verification_screen' ),
					'disable_new_user_admin_email'        => $this->postBool( 'disable_new_user_admin_email' ),
					'disable_password_change_admin_email' => $this->postBool( 'disable_password_change_admin_email' ),
				],
				'cleanup' => [
					'limit_post_revisions'    => $this->postInteger( 'limit_post_revisions', -1, -1 ),
					'trash_auto_delete_days'  => $this->postInteger( 'trash_auto_delete_days', 30, 0, 365 ),
					'hide_admin_bar_frontend' => $this->postString( 'hide_admin_bar_frontend' ),
					'disable_rss_feeds'       => $this->postBool( 'disable_rss_feeds' ),
					'remove_category_prefix'  => $this->postBool( 'remove_category_prefix' ),
					'remove_tag_prefix'       => $this->postBool( 'remove_tag_prefix' ),
					'remove_author_prefix'    => $this->postBool( 'remove_author_prefix' ),
				],
				default => [],
			};
		} catch ( \InvalidArgumentException $error ) {
			wp_send_json_error( [ 'message' => __( 'Invalid request data.', 'mudrava-admin-tweaks' ) ], 400 );
			return;
		}

		if ( $fields === [] ) {
			wp_send_json_error( [ 'message' => __( 'Invalid tab.', 'mudrava-admin-tweaks' ) ], 400 );
			return;
		}

		if ( $tab === 'cleanup' ) {
			$fields['hide_admin_bar_frontend'] = sanitize_key( $fields['hide_admin_bar_frontend'] );
			if ( ! in_array( $fields['hide_admin_bar_frontend'], [ 'none', 'all', 'non_admins' ], true ) ) {
				$fields['hide_admin_bar_frontend'] = 'none';
			}
		}

		$newOptions = array_merge( $current, $fields );
		$this->saveOptions( $newOptions );

		if ( $this->getOptions() !== $newOptions ) {
			wp_send_json_error( [ 'message' => __( 'Settings could not be saved.', 'mudrava-admin-tweaks' ) ], 500 );
			return;
		}

		wp_send_json_success( [ 'message' => __( 'Settings saved.', 'mudrava-admin-tweaks' ) ] );
	}

	/**
	 * Sanitize the Columns tab fields.
	 */
	private function sanitizeColumnsTab(): array {
		$selectedTypes = [];
		$publicTypes   = get_post_types( [ 'public' => true ] );

		foreach ( $publicTypes as $type ) {
			if ( post_type_supports( $type, 'thumbnail' ) && $this->postBool( 'feat_' . $type ) ) {
				$selectedTypes[] = $type;
			}
		}

		$existingTypes = $this->getOption( 'featured_image_post_types', [] );
		if ( is_array( $existingTypes ) ) {
			$privateTypes = array_filter(
				$existingTypes,
				static function ( $type ) use ( $publicTypes ): bool {
					return is_string( $type ) && ! in_array( $type, $publicTypes, true ) && post_type_exists( $type );
				}
			);
			$selectedTypes = array_values( array_unique( array_merge( $selectedTypes, $privateTypes ) ) );
		}

		return [
			'show_id_column'            => $this->postBool( 'show_id_column' ),
			'featured_image_post_types' => $selectedTypes,
			'show_modified_date_column' => $this->postBool( 'show_modified_date_column' ),
		];
	}

	public function ajaxForceLogout(): void {
		check_ajax_referer( 'mudrava_mt_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to do this.', 'mudrava-admin-tweaks' ) ], 403 );
		}

		$currentUserId = get_current_user_id();
		$currentToken  = wp_get_session_token();

		/*
		 * Destroy sessions through the token API (per user): raw usermeta
		 * deletes hit every site in a multisite network (usermeta is
		 * global) and wp_cache_flush() hammers persistent caches.
		 * The acting admin keeps the current token only.
		 */
		$this->destroyUserSessions( $currentUserId, $currentToken, self::USER_BATCH_SIZE );

		wp_send_json_success( [
			'message' => __( 'All other users have been logged out.', 'mudrava-admin-tweaks' ),
		] );
	}

	/**
	 * Destroy sessions in deterministic batches.
	 */
	private function destroyUserSessions( int $currentUserId, string $currentToken, int $batchSize ): void {
		$batchSize = max( 1, $batchSize );
		$offset    = 0;

		do {
			$userIds = get_users( [
				'fields'  => 'ID',
				'number'  => $batchSize,
				'offset'  => $offset,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'blog_id' => get_current_blog_id(),
			] );

			if ( ! is_array( $userIds ) || $userIds === [] ) {
				break;
			}

			foreach ( $userIds as $userId ) {
				$manager = \WP_Session_Tokens::get_instance( (int) $userId );
				if ( (int) $userId === $currentUserId ) {
					$manager->destroy_others( $currentToken );
				} else {
					$manager->destroy_all();
				}
			}

			$offset += count( $userIds );
		} while ( count( $userIds ) === $batchSize );
	}

	public function ajaxSendTestEmail(): void {
		check_ajax_referer( 'mudrava_mt_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to do this.', 'mudrava-admin-tweaks' ) ], 403 );
		}

		try {
			$to = sanitize_email( $this->postString( 'test_email' ) );
		} catch ( \InvalidArgumentException $error ) {
			wp_send_json_error( [ 'message' => __( 'Invalid email address.', 'mudrava-admin-tweaks' ) ], 400 );
			return;
		}

		if ( ! is_email( $to ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid email address.', 'mudrava-admin-tweaks' ) ], 400 );
		}

		$siteName = get_bloginfo( 'name' );
		$subject  = sprintf(
			/* translators: %s = site name */
			__( '[%s] Test Email', 'mudrava-admin-tweaks' ),
			$siteName,
		);
		$body = sprintf(
			/* translators: %1$s site name, %2$s timestamp */
			__( "This is a test email sent from %1\$s.\n\nTimestamp: %2\$s\nSent by: MUDRAVA Admin Tweaks", 'mudrava-admin-tweaks' ),
			$siteName,
			current_time( 'Y-m-d H:i:s' ),
		);

		$sent = wp_mail( $to, $subject, $body );

		if ( $sent ) {
			wp_send_json_success( [
				'message' => sprintf(
					/* translators: %s = recipient email */
					__( 'Test email sent successfully to %s.', 'mudrava-admin-tweaks' ),
					$to,
				),
			] );
		} else {
			wp_send_json_error( [
				'message' => __( 'Failed to send email. Check your server mail configuration.', 'mudrava-admin-tweaks' ),
			] );
		}
	}
}
