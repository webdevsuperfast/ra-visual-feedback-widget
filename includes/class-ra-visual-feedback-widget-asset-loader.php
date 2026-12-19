<?php
/**
 * Local asset loading for the visual feedback widget.
 *
 * All JavaScript and CSS is bundled with the plugin; no remote code is loaded.
 *
 * @package RA_Visual_Feedback_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Enqueues bundled widget assets.
 */
class RA_Visual_Feedback_Widget_Asset_Loader {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	protected static $instance = null;

	/**
	 * Initialize the loader.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( null !== self::$instance ) {
			return;
		}

		self::$instance = new self();
	}

	/**
	 * Register WordPress hooks.
	 */
	protected function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_local_assets' ) );
		add_filter( 'script_loader_tag', array( $this, 'add_module_type' ), 10, 2 );
	}

	/**
	 * Enqueue locally built assets.
	 *
	 * @return void
	 */
	public function enqueue_local_assets(): void {
		if ( ! RA_Visual_Feedback_Widget_Plugin::viewer_can_access() ) {
			return;
		}

		$version = filemtime(
			RA_VISUAL_FEEDBACK_WIDGET_PATH . 'assets/dist/widget.js',
		);

		if ( false === $version ) {
			$version = RA_VISUAL_FEEDBACK_WIDGET_VERSION;
		}

		wp_enqueue_style(
			'rafvw-widget',
			RA_VISUAL_FEEDBACK_WIDGET_URL . 'assets/dist/widget.css',
			array(),
			$version,
		);

		wp_enqueue_script(
			'rafvw-widget',
			RA_VISUAL_FEEDBACK_WIDGET_URL . 'assets/dist/widget.js',
			array(),
			$version,
			true,
		);

		$data = RA_Visual_Feedback_Widget_Frontend::get_frontend_data_static();

		wp_add_inline_script(
			'rafvw-widget',
			'window.RAVisualFeedbackWidgetData=' . wp_json_encode( $data ) . ';',
			'before',
		);
	}

	/**
	 * Loads the Vite bundle as an ES module.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_module_type( string $tag, string $handle ): string {
		if ( 'rafvw-widget' !== $handle ) {
			return $tag;
		}

		return str_replace( '<script ', '<script type="module" ', $tag );
	}
}
