<?php
/**
 * Notification hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait NotificationsHooks {

	/**
	 * Disable Site Health status notification emails.
	 *
	 * Core hooks the check as array( $instance, 'wp_cron_scheduled_check' )
	 * and builds the instance on `init` (priority 10), so both the action
	 * detach and the cron clear must run AFTER that - on a cron request,
	 * not only after an admin page load.
	 */
	private function disableSiteHealthEmails(): void {
		add_action(
			'init',
			static function (): void {
				if ( class_exists( \WP_Site_Health::class ) ) {
					remove_action(
						'wp_site_health_scheduled_check',
						array( \WP_Site_Health::get_instance(), 'wp_cron_scheduled_check' ),
					);
				}
				if ( wp_next_scheduled( 'wp_site_health_scheduled_check' ) ) {
					wp_clear_scheduled_hook( 'wp_site_health_scheduled_check' );
				}
			},
			20,
		);
	}

	/**
	 * Disable all auto-update email notifications.
	 */
	private function disableUpdateEmails(): void {
		add_filter( 'auto_core_update_send_email', '__return_false' );
		add_filter( 'auto_plugin_update_send_email', '__return_false' );
		add_filter( 'auto_theme_update_send_email', '__return_false' );
	}

	/**
	 * Prevent admin from receiving new-user registration emails.
	 *
	 * Uses the core notification switch so user notifications remain intact.
	 */
	private function disableNewUserAdminEmail(): void {
		add_filter( 'wp_send_new_user_notification_to_admin', '__return_false' );
	}
}
