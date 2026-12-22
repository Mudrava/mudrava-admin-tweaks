<?php
/**
 * Branding and admin bar hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait BrandingHooks {

	/**
	 * Replace admin footer text (optionally with a small logo).
	 */
	private function customFooterText( array $opts ): void {
		add_filter( 'admin_footer_text', static function ( string $text ) use ( $opts ): string {
			$html = '';
			$logoUrl = false;
			$logoId = (int) $opts['footer_logo_id'];
			if ( $logoId > 0 ) {
				$logoUrl = wp_get_attachment_image_url( $logoId, 'thumbnail' );
				if ( $logoUrl ) {
					$html .= '<img src="' . esc_url( $logoUrl ) . '" alt="" style="height:20px;vertical-align:middle;margin-right:6px;">';
				}
			}

			$footerText = wp_kses_post( $opts['footer_text'] );
			if ( $footerText === '' && ! $logoUrl ) {
				return $text;
			}

			$html .= $footerText;
			return $html;
		}, 999 );
	}

	/**
	 * Hide or replace the WordPress logo in the admin bar.
	 */
	private function customizeAdminBarLogo( array $opts ): void {
		add_action( 'admin_bar_menu', static function ( \WP_Admin_Bar $bar ) use ( $opts ): void {
			$logoId = (int) $opts['admin_bar_logo_id'];
			$logoUrl = $logoId > 0 ? wp_get_attachment_image_url( $logoId, 'thumbnail' ) : false;

			if ( $opts['hide_wp_logo_admin_bar'] && ! $logoUrl ) {
				$bar->remove_node( 'wp-logo' );
				return;
			}

			if ( $logoUrl ) {
				/*
				 * Remove the core node first so core children are not retained.
				 */
				$bar->remove_node( 'wp-logo' );
				$customUrl = $opts['admin_bar_logo_url'] !== '' ? esc_url( $opts['admin_bar_logo_url'] ) : '';
				$bar->add_node( [
					'id'    => 'mudrava-logo',
					'title' => '<img src="' . esc_url( $logoUrl )
						. '" alt="" style="height:20px;width:auto;vertical-align:middle;padding:6px 0;">',
					'href'  => $customUrl !== '' ? $customUrl : admin_url(),
				] );
			}
		}, 11 );
	}

	/**
	 * Open the "Visit Site" admin-bar link in a new tab.
	 */
	private function visitSiteNewTab(): void {
		add_action( 'admin_bar_menu', static function ( \WP_Admin_Bar $bar ): void {
			$node = $bar->get_node( 'view-site' );
			if ( $node ) {
				$meta           = (array) $node->meta;
				$meta['target'] = '_blank';
				$rel            = preg_split( '/\s+/', (string) ( $meta['rel'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [];
				$meta['rel']    = implode( ' ', array_unique( array_merge( $rel, [ 'noopener', 'noreferrer' ] ) ) );
				$bar->add_node( [
					'id'   => 'view-site',
					'meta' => $meta,
				] );
			}
		}, 999 );
	}
}
