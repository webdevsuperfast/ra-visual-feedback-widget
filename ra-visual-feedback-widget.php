<?php
/**
 * Plugin Name: Collaborative Visual Feedback Widget
 * Plugin URI: https://github.com/webdevsuperfast/ra-visual-feedback-widget
 * Description: Turn WordPress pages into collaborative visual feedback workspaces with anchored threaded comments.
 * Version: 1.1.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Rotsen Mark Acob
 * Text Domain: ra-visual-feedback-widget
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

define( 'RA_VISUAL_FEEDBACK_WIDGET_VERSION', '1.1.0' );
define( 'RA_VISUAL_FEEDBACK_WIDGET_FILE', __FILE__ );
define( 'RA_VISUAL_FEEDBACK_WIDGET_PATH', plugin_dir_path( __FILE__ ) );
define( 'RA_VISUAL_FEEDBACK_WIDGET_URL', plugin_dir_url( __FILE__ ) );

require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-activator.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-plugin.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-rest-controller.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-admin.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-threads-admin.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-threads-list-table.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-frontend.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-storage-manager.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-notifier.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-clickup.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-spam-guard.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-importer.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-exporter.php';
require_once RA_VISUAL_FEEDBACK_WIDGET_PATH .
	'includes/class-ra-visual-feedback-widget-asset-loader.php';

$ra_visual_feedback_widget_autoload = RA_VISUAL_FEEDBACK_WIDGET_PATH . 'vendor/autoload.php';

if ( file_exists( $ra_visual_feedback_widget_autoload ) ) {
	require_once $ra_visual_feedback_widget_autoload;
}

register_activation_hook(
	RA_VISUAL_FEEDBACK_WIDGET_FILE,
	array(
		'RA_Visual_Feedback_Widget_Activator',
		'activate',
	)
);

add_action( 'plugins_loaded', array( 'RA_Visual_Feedback_Widget_Plugin', 'init' ) );
