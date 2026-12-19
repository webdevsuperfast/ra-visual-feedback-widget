<?php
/**
 * Uninstall RA Visual Feedback Widget.
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One-time removal of custom visual-feedback tables requires $wpdb.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

global $wpdb;

$ra_visual_feedback_widget_feedback_table = $wpdb->prefix . 'visual_feedbacks';
$ra_visual_feedback_widget_replies_table  = $wpdb->prefix . 'visual_feedback_replies';

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $ra_visual_feedback_widget_replies_table ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $ra_visual_feedback_widget_feedback_table ) );

delete_option( 'ra_visual_feedback_widget_settings' );
delete_option( 'ra_visual_feedback_widget_db_version' );
