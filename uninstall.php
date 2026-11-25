<?php
/**
 * Uninstall cleanup.
 *
 * Settings and rules are kept unless the merchant switched off
 * "Keep data when the plugin is deleted". Order data written by the plugin
 * is part of the store's financial records and is never removed.
 *
 * @package Beziworld\PaymentRules
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin options of the current site when the merchant asked for it.
 */
function bwpr_uninstall_site() {
	$settings = get_option( 'bwpr_settings', array() );
	$keep     = ! is_array( $settings ) || ! array_key_exists( 'keep_data', $settings ) || ! empty( $settings['keep_data'] );
	if ( $keep ) {
		return;
	}
	foreach ( array( 'bwpr_rules', 'bwpr_matrix', 'bwpr_settings', 'bwpr_revision', 'bwpr_version', 'bwpr_stats' ) as $bwpr_option ) {
		delete_option( $bwpr_option );
	}
}

if ( is_multisite() ) {
	$bwpr_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $bwpr_sites as $bwpr_site_id ) {
		switch_to_blog( (int) $bwpr_site_id );
		bwpr_uninstall_site();
		restore_current_blog();
	}
} else {
	bwpr_uninstall_site();
}
