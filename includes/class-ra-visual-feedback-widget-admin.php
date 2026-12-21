<?php
/**
 * Admin settings page.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Admin settings controller.
 */
class RA_Visual_Feedback_Widget_Admin {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const SETTINGS_PAGE = 'ra-visual-feedback-widget-settings';

	/**
	 * Settings group slug.
	 *
	 * @var string
	 */
	const SETTINGS_GROUP = 'ra_visual_feedback_widget_settings_group';

	/**
	 * Settings section slug.
	 *
	 * @var string
	 */
	const SETTINGS_SECTION = 'ra_visual_feedback_widget_main_section';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Add settings page.
	 *
	 * @return void
	 */
	public function register_settings_page(): void {
		add_submenu_page(
			RA_Visual_Feedback_Widget_Threads_Admin::MENU_SLUG,
			esc_html__(
				'Feedback Settings',
				'ra-visual-feedback-widget',
			),
			esc_html__(
				'Settings',
				'ra-visual-feedback-widget',
			),
			'manage_options',
			self::SETTINGS_PAGE,
			array( $this, 'render_settings_page' ),
		);
	}

	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			RA_Visual_Feedback_Widget_Plugin::OPTION_NAME,
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => RA_Visual_Feedback_Widget_Plugin::get_default_settings(),
			),
		);

		add_settings_section(
			self::SETTINGS_SECTION,
			esc_html__(
				'Visual Feedback Settings',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_section_description' ),
			self::SETTINGS_PAGE,
		);

		add_settings_field(
			'ra_visual_feedback_widget_auto_inject',
			esc_html__(
				'Auto-injection control',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_auto_inject_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_auth_rule',
			esc_html__(
				'Authentication rules',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_auth_rule_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_guest_url_param',
			esc_html__(
				'Guest URL parameter',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_guest_url_param_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_guest_cookie_days',
			esc_html__(
				'Guest cookie duration (days)',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_guest_cookie_days_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_theme',
			esc_html__(
				'Theme selection',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_theme_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_upload_size',
			esc_html__(
				'Max upload size (MB)',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_upload_size_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_allowed_types',
			esc_html__(
				'Allowed file types',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_allowed_types_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_storage_provider',
			esc_html__(
				'Attachment storage',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_storage_provider_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_storage_provider_settings',
			esc_html__(
				'Storage provider settings',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_storage_provider_settings' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_notification_enabled',
			esc_html__(
				'Email notifications',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_notification_enabled_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_notification_on_new_thread',
			esc_html__(
				'Notify on new thread',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_notification_on_new_thread_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_notification_on_new_reply',
			esc_html__(
				'Notify on new reply',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_notification_on_new_reply_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_notification_recipients',
			esc_html__(
				'Notification recipients',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_notification_recipients_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_akismet',
			esc_html__(
				'Spam protection (Akismet)',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_akismet_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_banned_phrases',
			esc_html__(
				'Banned phrases',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_banned_phrases_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);

		add_settings_field(
			'ra_visual_feedback_widget_clickup',
			esc_html__(
				'ClickUp Integration',
				'ra-visual-feedback-widget',
			),
			array( $this, 'render_clickup_field' ),
			self::SETTINGS_PAGE,
			self::SETTINGS_SECTION,
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ) {
		$defaults = RA_Visual_Feedback_Widget_Plugin::get_default_settings();
		$output   = $defaults;
		$input    = (array) $input;

		if ( isset( $input['auto_inject'] ) ) {
			$output['auto_inject'] = empty( $input['auto_inject'] ) ? 0 : 1;
		} else {
			$output['auto_inject'] = 0;
		}

		if (
			isset( $input['auth_rule'] ) &&
			in_array( $input['auth_rule'], array( 'authenticated', 'guests', 'guests_view' ), true )
		) {
			$output['auth_rule'] = $input['auth_rule'];
		}

		if (
			isset( $input['theme'] ) &&
			in_array( $input['theme'], array( 'light', 'dark', 'system' ), true )
		) {
			$output['theme'] = $input['theme'];
		}

		if ( isset( $input['max_upload_size'] ) ) {
			$size                      = (int) $input['max_upload_size'];
			$output['max_upload_size'] = max( 1, min( 64, $size ) );
		}

		if ( isset( $input['allowed_file_types'] ) ) {
			$types      = sanitize_text_field( (string) $input['allowed_file_types'] );
			$extensions = array_map( 'trim', explode( ',', $types ) );
			$safe       = array();

			foreach ( $extensions as $ext ) {
				$ext = strtolower( preg_replace( '/[^a-z0-9]/', '', $ext ) ?? '' );

				if ( '' !== $ext ) {
					$safe[] = $ext;
				}
			}

			$output['allowed_file_types'] = implode( ',', $safe );
		}

		if (
			isset( $input['storage_provider'] ) &&
			in_array(
				$input['storage_provider'],
				array( 'wp_media_library', 's3', 'ftp', 'webdav' ),
				true,
			)
		) {
			$output['storage_provider'] = $input['storage_provider'];
		}

		$output['storage_providers'] = array();

		if (
			isset( $input['storage_providers'] ) &&
			is_array( $input['storage_providers'] )
		) {
			$output['storage_providers'] = $this->sanitize_storage_provider_settings(
				$input['storage_providers'],
			);
		}

		$output['notification_enabled']       = empty( $input['notification_enabled'] )
			? 0
			: 1;
		$output['notification_on_new_thread'] = empty(
			$input['notification_on_new_thread']
		)
			? 0
			: 1;
		$output['notification_on_new_reply']  = empty(
			$input['notification_on_new_reply']
		)
			? 0
			: 1;

		if ( isset( $input['notification_recipients'] ) ) {
			$raw    = sanitize_text_field(
				(string) $input['notification_recipients'],
			);
			$emails = array_map( 'trim', explode( ',', $raw ) );
			$valid  = array();

			foreach ( $emails as $email ) {
				$email = sanitize_email( $email );

				if ( is_email( $email ) ) {
					$valid[] = $email;
				}
			}

			$output['notification_recipients'] = implode( ',', $valid );
		} else {
			$output['notification_recipients'] = '';
		}

		$output['akismet_enabled'] = empty( $input['akismet_enabled'] ) ? 0 : 1;

		$output['banned_phrases'] = isset( $input['banned_phrases'] )
			? sanitize_textarea_field( (string) $input['banned_phrases'] )
			: '';

		$clickup_keys = array(
			'clickup_token',
			'clickup_list_id',
			'clickup_workspace_id',
			'clickup_workspace_name',
			'clickup_space_id',
			'clickup_space_name',
			'clickup_folder_id',
			'clickup_folder_name',
			'clickup_list_name',
		);

		foreach ( $clickup_keys as $key ) {
			$output[ $key ] = isset( $input[ $key ] )
				? sanitize_text_field( (string) $input[ $key ] )
				: '';
		}

		$output['guest_url_param'] = isset( $input['guest_url_param'] )
			? sanitize_text_field( (string) $input['guest_url_param'] )
			: '';

		$output['guest_cookie_days'] = isset( $input['guest_cookie_days'] )
			? max( 0, min( 3650, (int) $input['guest_cookie_days'] ) )
			: 30;

		return $output;
	}

	/**
	 * Sanitize per-provider storage settings.
	 *
	 * @param array<string, mixed> $input Raw provider settings.
	 * @return array<string, array<string, mixed>>
	 */
	protected function sanitize_storage_provider_settings( array $input ): array {
		$output = array();

		if ( isset( $input['s3'] ) && is_array( $input['s3'] ) ) {
			$output['s3'] = array(
				'access_key'     => sanitize_text_field(
					(string) ( $input['s3']['access_key'] ?? '' ),
				),
				'secret_key'     => sanitize_text_field(
					(string) ( $input['s3']['secret_key'] ?? '' ),
				),
				'bucket'         => sanitize_text_field(
					(string) ( $input['s3']['bucket'] ?? '' ),
				),
				'region'         => sanitize_text_field(
					(string) ( $input['s3']['region'] ?? 'us-east-1' ),
				),
				'endpoint'       => sanitize_text_field(
					(string) ( $input['s3']['endpoint'] ?? '' ),
				),
				'use_path_style' => empty( $input['s3']['use_path_style'] )
					? 0
					: 1,
			);
		}

		if ( isset( $input['ftp'] ) && is_array( $input['ftp'] ) ) {
			$output['ftp'] = array(
				'host'     => sanitize_text_field(
					(string) ( $input['ftp']['host'] ?? '' ),
				),
				'port'     => (int) ( $input['ftp']['port'] ?? 21 ),
				'username' => sanitize_text_field(
					(string) ( $input['ftp']['username'] ?? '' ),
				),
				'password' => sanitize_text_field(
					(string) ( $input['ftp']['password'] ?? '' ),
				),
				'path'     => sanitize_text_field(
					(string) ( $input['ftp']['path'] ?? 'ra-visual-feedback' ),
				),
				'base_url' => esc_url_raw(
					(string) ( $input['ftp']['base_url'] ?? '' ),
				),
				'passive'  => empty( $input['ftp']['passive'] ) ? 0 : 1,
				'ssl'      => empty( $input['ftp']['ssl'] ) ? 0 : 1,
			);
		}

		if ( isset( $input['webdav'] ) && is_array( $input['webdav'] ) ) {
			$output['webdav'] = array(
				'url'      => esc_url_raw( (string) ( $input['webdav']['url'] ?? '' ) ),
				'username' => sanitize_text_field(
					(string) ( $input['webdav']['username'] ?? '' ),
				),
				'password' => sanitize_text_field(
					(string) ( $input['webdav']['password'] ?? '' ),
				),
				'path'     => sanitize_text_field(
					(string) ( $input['webdav']['path'] ?? 'ra-visual-feedback' ),
				),
				'base_url' => esc_url_raw(
					(string) ( $input['webdav']['base_url'] ?? '' ),
				),
			);
		}

		return $output;
	}

	/**
	 * Render section intro.
	 *
	 * @return void
	 */
	public function render_section_description(): void {
		echo '<p>' .
			esc_html__(
				'Configure how Visual Feedback Widget loads, who can comment, and which frontend theme is used by default.',
				'ra-visual-feedback-widget',
			) .
			'</p>';
	}

	/**
	 * Render auto inject field.
	 *
	 * @return void
	 */
	public function render_auto_inject_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings(); ?>
		<label for="ra-visual-feedback-widget-auto-inject">
			<input
				type="checkbox"
				id="ra-visual-feedback-widget-auto-inject"
				name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[auto_inject]' ); ?>"
				value="1"
				<?php checked( 1, (int) $settings['auto_inject'] ); ?>
			/>
			<?php
			esc_html_e(
				'Automatically inject Visual Feedback Widget into every frontend page via wp_footer.',
				'ra-visual-feedback-widget',
			);
			?>
		</label>
		<p class="description">
		<?php
		esc_html_e(
			'If disabled, place the interface manually with the [ra_visual_feedback_widget] shortcode.',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render auth field.
	 *
	 * @return void
	 */
	public function render_auth_rule_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<select id="ra-visual-feedback-widget-auth-rule" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[auth_rule]' ); ?>">
			<option value="authenticated" 
			<?php
			selected(
				'authenticated',
				$settings['auth_rule'],
			);
			?>
											>
											<?php
											esc_html_e(
												'Authenticated Users Only',
												'ra-visual-feedback-widget',
											);
											?>
	</option>
			<option value="guests" 
			<?php
			selected(
				'guests',
				$settings['auth_rule'],
			);
			?>
									>
									<?php
									esc_html_e(
										'Allow Guests',
										'ra-visual-feedback-widget',
									);
									?>
	</option>
			<option value="guests_view"
			<?php
			selected(
				'guests_view',
				$settings['auth_rule'],
			);
			?>
										>
										<?php
										esc_html_e(
											'Allow Guests (View Only)',
											'ra-visual-feedback-widget',
										);
										?>
	</option>
		</select>
		<p class="description">
		<?php
		esc_html_e(
			'Controls whether visitors must be logged in before they can view feedback, and whether guests may post comments.',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render guest URL param field.
	 *
	 * @return void
	 */
	public function render_guest_url_param_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<div id="ra-visual-feedback-widget-guest-url-param-wrapper">
			<input type="text"
				id="ra-visual-feedback-widget-guest-url-param"
				name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[guest_url_param]' ); ?>"
				value="<?php echo esc_attr( $settings['guest_url_param'] ); ?>"
				class="regular-text" />
			<p class="description"><?php esc_html_e( 'Enter the full URL parameter (e.g. ?ravfw=testing), or just its value (e.g. testing) to use the default ?rafvw parameter. Leave empty to show the widget to all guests.', 'ra-visual-feedback-widget' ); ?></p>
		</div>
		<script>
		(function () {
			var select = document.getElementById('ra-visual-feedback-widget-auth-rule');
			var wrapper = document.getElementById('ra-visual-feedback-widget-guest-url-param-wrapper');

			function update() {
				wrapper.style.display = select && (select.value === 'guests' || select.value === 'guests_view') ? '' : 'none';
			}

			if (select) {
				select.addEventListener('change', update);
			}

			update();
		})();
		</script>
		<?php
	}

	/**
	 * Render guest cookie days field.
	 *
	 * @return void
	 */
	public function render_guest_cookie_days_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<input
			type="number"
			id="ra-visual-feedback-widget-guest-cookie-days"
			name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[guest_cookie_days]' ); ?>"
			value="<?php echo esc_attr( (string) $settings['guest_cookie_days'] ); ?>"
			min="0"
			max="3650"
			step="1"
			class="small-text"
		/>
		<p class="description">
		<?php
		esc_html_e(
			'Days a guest stays validated after opening a gated link. Use 30 for a month or 90 for three months. Set 0 to disable the persistent cookie. Only applies when a guest URL parameter is configured.',
			'ra-visual-feedback-widget',
		);
		?>
		</p>
		<?php
	}

	/**
	 * Render theme field.
	 *
	 * @return void
	 */
	public function render_theme_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<select id="ra-visual-feedback-widget-theme" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[theme]' ); ?>">
			<option value="light" 
			<?php
			selected(
				'light',
				$settings['theme'],
			);
			?>
									>
									<?php
									esc_html_e(
										'Light',
										'ra-visual-feedback-widget',
									);
									?>
	</option>
			<option value="dark" 
			<?php
			selected(
				'dark',
				$settings['theme'],
			);
			?>
									>
									<?php
									esc_html_e(
										'Dark',
										'ra-visual-feedback-widget',
									);
									?>
	</option>
			<option value="system" 
			<?php
			selected(
				'system',
				$settings['theme'],
			);
			?>
									>
									<?php
									esc_html_e(
										'System / Auto',
										'ra-visual-feedback-widget',
									);
									?>
	</option>
		</select>
		<p class="description">
		<?php
		esc_html_e(
			'Sets default frontend color theme for comment UI.',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render upload size field.
	 *
	 * @return void
	 */
	public function render_upload_size_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<input
			type="number"
			id="ra-visual-feedback-widget-upload-size"
			name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[max_upload_size]' ); ?>"
			value="<?php echo esc_attr( (string) $settings['max_upload_size'] ); ?>"
			min="1"
			max="64"
			step="1"
			class="small-text"
		/>
		<p class="description">
		<?php
		esc_html_e(
			'Maximum file size in megabytes (1-64).',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render allowed file types field.
	 *
	 * @return void
	 */
	public function render_allowed_types_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<input
			type="text"
			id="ra-visual-feedback-widget-allowed-types"
			name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[allowed_file_types]' ); ?>"
			value="<?php echo esc_attr( $settings['allowed_file_types'] ); ?>"
			class="regular-text"
		/>
		<p class="description">
		<?php
		esc_html_e(
			'Comma-separated file extensions (jpg, jpeg, png, gif, webp, pdf, doc, docx).',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render storage provider select.
	 *
	 * @return void
	 */
	public function render_storage_provider_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$labels   = array(
			'wp_media_library' => esc_html__(
				'WordPress Media Library',
				'ra-visual-feedback-widget',
			),
			's3'               => esc_html__(
				'Amazon S3 / S3-Compatible',
				'ra-visual-feedback-widget',
			),
			'ftp'              => esc_html__(
				'FTP',
				'ra-visual-feedback-widget',
			),
			'webdav'           => esc_html__(
				'WebDAV',
				'ra-visual-feedback-widget',
			),
		);
		?>
		<select id="ra-visual-feedback-widget-storage-provider" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_provider]' ); ?>">
			<?php foreach ( $labels as $key => $label ) { ?>
				<option value="<?php echo esc_attr( $key ); ?>" 
				<?php
				selected(
					$key,
					$settings['storage_provider'],
				);
				?>
								><?php echo esc_html( $label ); ?></option>
			<?php } ?>
		</select>
		<p class="description">
		<?php
		esc_html_e(
			'Choose where uploaded attachments are stored. Default uses the WordPress media library.',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render provider-specific settings.
	 *
	 * @return void
	 */
	public function render_storage_provider_settings(): void {
		$settings    = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$providers   = $settings['storage_providers'];
		$current     = $settings['storage_provider'];
		$name_prefix =
			esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME ) .
			'[storage_providers]';
		?>
		<div id="ra-visual-feedback-widget-storage-settings" data-current-provider="
		<?php
		echo esc_attr(
			$current,
		);
		?>
																					">
			<div class="ra-visual-feedback-storage-group" data-provider="s3">
				<h4>
				<?php
				esc_html_e(
					'S3 / S3-Compatible',
					'ra-visual-feedback-widget',
				);
				?>
					</h4>
				<p>
					<label>
					<?php
					esc_html_e(
						'Access Key',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][s3][access_key]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['s3']['access_key'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Secret Key',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="password" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][s3][secret_key]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['s3']['secret_key'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Bucket',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][s3][bucket]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['s3']['bucket'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Region',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][s3][region]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['s3']['region'] ?? 'us-east-1' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Endpoint URL (optional, for S3-compatible)',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="url" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][s3][endpoint]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['s3']['endpoint'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][s3][use_path_style]' ); ?>" value="1" 
						<?php
						checked(
							1,
							(int) ( $providers['s3']['use_path_style'] ?? 0 ),
						);
						?>
														/>
						<?php
						esc_html_e(
							'Use path-style endpoints',
							'ra-visual-feedback-widget',
						);
						?>
					</label>
				</p>
			</div>

			<div class="ra-visual-feedback-storage-group" data-provider="ftp">
				<h4>
				<?php
				esc_html_e(
					'FTP',
					'ra-visual-feedback-widget',
				);
				?>
					</h4>
				<p>
					<label>
					<?php
					esc_html_e(
						'Host',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][host]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['ftp']['host'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Port',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="number" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][port]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['ftp']['port'] ?? 21 ) ); ?>" class="small-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Username',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][username]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['ftp']['username'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Password',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="password" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][password]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['ftp']['password'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Remote path',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][path]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['ftp']['path'] ?? 'ra-visual-feedback' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Public base URL',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="url" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][base_url]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['ftp']['base_url'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][passive]' ); ?>" value="1" 
						<?php
						checked(
							1,
							(int) ( $providers['ftp']['passive'] ?? 1 ),
						);
						?>
														/>
						<?php
						esc_html_e(
							'Passive mode',
							'ra-visual-feedback-widget',
						);
						?>
					</label>
				</p>
				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][ftp][ssl]' ); ?>" value="1" 
						<?php
						checked(
							1,
							(int) ( $providers['ftp']['ssl'] ?? 0 ),
						);
						?>
														/>
						<?php
						esc_html_e(
							'Use FTPS/SSL',
							'ra-visual-feedback-widget',
						);
						?>
					</label>
				</p>
			</div>

			<div class="ra-visual-feedback-storage-group" data-provider="webdav">
				<h4>
				<?php
				esc_html_e(
					'WebDAV',
					'ra-visual-feedback-widget',
				);
				?>
					</h4>
				<p>
					<label>
					<?php
					esc_html_e(
						'WebDAV URL',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="url" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][webdav][url]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['webdav']['url'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Username',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][webdav][username]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['webdav']['username'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Password',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="password" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][webdav][password]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['webdav']['password'] ?? '' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Remote path',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="text" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][webdav][path]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['webdav']['path'] ?? 'ra-visual-feedback' ) ); ?>" class="regular-text" />
				</p>
				<p>
					<label>
					<?php
					esc_html_e(
						'Public base URL',
						'ra-visual-feedback-widget',
					);
					?>
							</label>
					<input type="url" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[storage_providers][webdav][base_url]' ); ?>" value="<?php echo esc_attr( (string) ( $providers['webdav']['base_url'] ?? '' ) ); ?>" class="regular-text" />
				</p>
			</div>
		</div>

		<style>
			.ra-visual-feedback-storage-group {
				display: none;
				padding: 12px;
				margin-top: 10px;
				background: #f6f7f7;
				border: 1px solid #c3c4c7;
				border-radius: 4px;
			}
			.ra-visual-feedback-storage-group.is-active {
				display: block;
			}
			.ra-visual-feedback-storage-group h4 {
				margin-top: 0;
			}
			.ra-visual-feedback-storage-group label {
				display: block;
				margin-bottom: 4px;
				font-weight: 600;
			}
			.ra-visual-feedback-storage-group p {
				margin: 12px 0;
			}
		</style>

		<script>
		(function () {
			var select = document.getElementById('ra-visual-feedback-widget-storage-provider');
			var container = document.getElementById('ra-visual-feedback-widget-storage-settings');

			function update() {
				var provider = select ? select.value : 'wp_media_library';
				var groups = container ? container.querySelectorAll('.ra-visual-feedback-storage-group') : [];
				Array.prototype.forEach.call(groups, function (group) {
					group.classList.toggle('is-active', group.getAttribute('data-provider') === provider);
				});
			}

			if (select) {
				select.addEventListener('change', update);
			}

			update();
		})();
		</script>
		<?php
	}

	/**
	 * Render Akismet field.
	 *
	 * @return void
	 */
	public function render_akismet_field(): void {
		$settings          = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$akismet_available = RA_Visual_Feedback_Widget_Spam_Guard::is_akismet_available();
		?>
		<label for="ra-visual-feedback-widget-akismet-enabled">
			<input
				type="checkbox"
				id="ra-visual-feedback-widget-akismet-enabled"
				name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[akismet_enabled]' ); ?>"
				value="1"
				<?php checked( 1, (int) $settings['akismet_enabled'] ); ?>
			/>
			<?php
			esc_html_e(
				'Check new threads and replies with Akismet and block spam.',
				'ra-visual-feedback-widget',
			);
			?>
		</label>
		<p class="description">
		<?php
		if ( $akismet_available ) {
			esc_html_e(
				'Akismet is active and an API key is configured.',
				'ra-visual-feedback-widget',
			);
		} else {
			esc_html_e(
				'Akismet plugin or API key not detected. Install and activate Akismet, then configure an API key. Until then the Akismet check is skipped and submissions are only checked against the banned-phrase list.',
				'ra-visual-feedback-widget',
			);
		}
		?>
		</p>
		<p class="description">
		<?php
		esc_html_e(
			'Users who can edit posts bypass spam checks.',
			'ra-visual-feedback-widget',
		);
		?>
		</p>
		<?php
	}

	/**
	 * Render banned phrases field.
	 *
	 * @return void
	 */
	public function render_banned_phrases_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<textarea
			id="ra-visual-feedback-widget-banned-phrases"
			name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[banned_phrases]' ); ?>"
			rows="5"
			cols="50"
			class="large-text"
		><?php echo esc_textarea( $settings['banned_phrases'] ); ?></textarea>
		<p class="description">
		<?php
		esc_html_e(
			'One phrase per line, or comma-separated. Submissions containing a banned phrase are blocked before being saved.',
			'ra-visual-feedback-widget',
		);
		?>
		</p>
		<?php
	}

	/**
	 * Render notification enabled field.
	 *
	 * @return void
	 */
	public function render_notification_enabled_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<label for="ra-visual-feedback-widget-notification-enabled">
			<input
				type="checkbox"
				id="ra-visual-feedback-widget-notification-enabled"
				name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[notification_enabled]' ); ?>"
				value="1"
				<?php checked( 1, (int) $settings['notification_enabled'] ); ?>
			/>
			<?php
			esc_html_e(
				'Enable email notifications when new feedback is submitted.',
				'ra-visual-feedback-widget',
			);
			?>
		</label>
		<?php
	}

	/**
	 * Render notification on new thread field.
	 *
	 * @return void
	 */
	public function render_notification_on_new_thread_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<label for="ra-visual-feedback-widget-notification-on-new-thread">
			<input
				type="checkbox"
				id="ra-visual-feedback-widget-notification-on-new-thread"
				name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[notification_on_new_thread]' ); ?>"
				value="1"
				<?php checked( 1, (int) $settings['notification_on_new_thread'] ); ?>
			/>
			<?php
			esc_html_e(
				'Send notification when a new feedback thread is created.',
				'ra-visual-feedback-widget',
			);
			?>
		</label>
		<?php
	}

	/**
	 * Render notification on new reply field.
	 *
	 * @return void
	 */
	public function render_notification_on_new_reply_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<label for="ra-visual-feedback-widget-notification-on-new-reply">
			<input
				type="checkbox"
				id="ra-visual-feedback-widget-notification-on-new-reply"
				name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[notification_on_new_reply]' ); ?>"
				value="1"
				<?php checked( 1, (int) $settings['notification_on_new_reply'] ); ?>
			/>
			<?php
			esc_html_e(
				'Send notification when a reply is added to a thread.',
				'ra-visual-feedback-widget',
			);
			?>
		</label>
		<?php
	}

	/**
	 * Render notification recipients field.
	 *
	 * @return void
	 */
	public function render_notification_recipients_field(): void {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		?>
		<input
			type="text"
			id="ra-visual-feedback-widget-notification-recipients"
			name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[notification_recipients]' ); ?>"
			value="<?php echo esc_attr( $settings['notification_recipients'] ); ?>"
			class="regular-text"
		/>
		<p class="description">
		<?php
		esc_html_e(
			'Comma-separated email addresses to receive notifications.',
			'ra-visual-feedback-widget',
		);
		?>
								</p>
		<?php
	}

	/**
	 * Render ClickUp integration field with connect button.
	 *
	 * @return void
	 */
	public function render_clickup_field(): void {
		$settings       = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$connected      = ! empty( $settings['clickup_token'] );
		$list_name      = $settings['clickup_list_name'];
		$workspace_name = $settings['clickup_workspace_name'];
		?>
		<div id="ra-visual-feedback-widget-clickup-wrapper">
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_token]' ); ?>" id="cm-clickup-token" value="<?php echo esc_attr( $settings['clickup_token'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_list_id]' ); ?>" id="cm-clickup-list-id" value="<?php echo esc_attr( $settings['clickup_list_id'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_workspace_id]' ); ?>" id="cm-clickup-workspace-id" value="<?php echo esc_attr( $settings['clickup_workspace_id'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_workspace_name]' ); ?>" id="cm-clickup-workspace-name" value="<?php echo esc_attr( $settings['clickup_workspace_name'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_space_id]' ); ?>" id="cm-clickup-space-id" value="<?php echo esc_attr( $settings['clickup_space_id'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_space_name]' ); ?>" id="cm-clickup-space-name" value="<?php echo esc_attr( $settings['clickup_space_name'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_folder_id]' ); ?>" id="cm-clickup-folder-id" value="<?php echo esc_attr( $settings['clickup_folder_id'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_folder_name]' ); ?>" id="cm-clickup-folder-name" value="<?php echo esc_attr( $settings['clickup_folder_name'] ); ?>" />
			<input type="hidden" name="<?php echo esc_attr( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME . '[clickup_list_name]' ); ?>" id="cm-clickup-list-name" value="<?php echo esc_attr( $settings['clickup_list_name'] ); ?>" />

			<p>
				<button type="button" id="cm-clickup-connect-btn" class="button button-secondary">
					<?php
					echo $connected
					? esc_html__(
						'Reconnect ClickUp',
						'ra-visual-feedback-widget',
					)
					: esc_html__(
						'Connect ClickUp',
						'ra-visual-feedback-widget',
					);
					?>
				</button>
			</p>

			<?php if ( $connected ) { ?>
				<p class="description" id="cm-clickup-status">
					<?php
					esc_html_e(
						'Connected to:',
						'ra-visual-feedback-widget',
					);
					?>
					<strong><?php echo esc_html( $workspace_name ); ?></strong>
					&rarr; <strong><?php echo esc_html( $list_name ); ?></strong>
				</p>
			<?php } else { ?>
				<p class="description" id="cm-clickup-status">
					<?php
					esc_html_e(
						'Not connected. Click the button to set up ClickUp integration.',
						'ra-visual-feedback-widget',
					);
					?>
				</p>
			<?php } ?>
		</div>
		<?php
	}


	/**
	 * Enqueue admin assets for ClickUp wizard.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ): void {
		if ( 'feedback_page_' . self::SETTINGS_PAGE !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ra-visual-feedback-widget-admin-clickup',
			RA_VISUAL_FEEDBACK_WIDGET_URL . 'assets/css/admin-clickup.css',
			array(),
			RA_VISUAL_FEEDBACK_WIDGET_VERSION,
		);

		wp_enqueue_script(
			'ra-visual-feedback-widget-admin-clickup',
			RA_VISUAL_FEEDBACK_WIDGET_URL . 'assets/js/admin-clickup.js',
			array(),
			RA_VISUAL_FEEDBACK_WIDGET_VERSION,
			true,
		);

		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();

		wp_localize_script(
			'ra-visual-feedback-widget-admin-clickup',
			'CMClickUpData',
			array(
				'restUrl'  => trailingslashit(
					rest_url( RA_Visual_Feedback_Widget_Plugin::REST_NAMESPACE ),
				),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'hasToken' => ! empty( $settings['clickup_token'] ),
				'strings'  => array(
					'step1Title'       => esc_html__(
						'Step 1: Enter Access Token',
						'ra-visual-feedback-widget',
					),
					'step2Title'       => esc_html__(
						'Step 2: Select Workspace',
						'ra-visual-feedback-widget',
					),
					'step3Title'       => esc_html__(
						'Step 3: Select Space',
						'ra-visual-feedback-widget',
					),
					'step4Title'       => esc_html__(
						'Step 4: Select Folder',
						'ra-visual-feedback-widget',
					),
					'step5Title'       => esc_html__(
						'Step 5: Select List',
						'ra-visual-feedback-widget',
					),
					'tokenLabel'       => esc_html__(
						'ClickUp Personal Access Token',
						'ra-visual-feedback-widget',
					),
					'tokenPlaceholder' => esc_html__(
						'Enter your ClickUp token…',
						'ra-visual-feedback-widget',
					),
					'validate'         => esc_html__(
						'Validate & Next',
						'ra-visual-feedback-widget',
					),
					'validating'       => esc_html__(
						'Validating…',
						'ra-visual-feedback-widget',
					),
					'loading'          => esc_html__(
						'Loading…',
						'ra-visual-feedback-widget',
					),
					'save'             => esc_html__(
						'Save Connection',
						'ra-visual-feedback-widget',
					),
					'cancel'           => esc_html__(
						'Cancel',
						'ra-visual-feedback-widget',
					),
					'back'             => esc_html__(
						'Back',
						'ra-visual-feedback-widget',
					),
					'connected'        => esc_html__(
						'Connected!',
						'ra-visual-feedback-widget',
					),
					'selectWorkspace'  => esc_html__(
						'Select a workspace:',
						'ra-visual-feedback-widget',
					),
					'selectSpace'      => esc_html__(
						'Select a space:',
						'ra-visual-feedback-widget',
					),
					'selectFolder'     => esc_html__(
						'Select a folder:',
						'ra-visual-feedback-widget',
					),
					'selectList'       => esc_html__(
						'Select a list:',
						'ra-visual-feedback-widget',
					),
					'invalidToken'     => esc_html__(
						'Invalid token. Please check and try again.',
						'ra-visual-feedback-widget',
					),
					'error'            => esc_html__(
						'Something went wrong. Please try again.',
						'ra-visual-feedback-widget',
					),
					'wizardTitle'      => esc_html__(
						'Connect to ClickUp',
						'ra-visual-feedback-widget',
					),
				),
			),
		);
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1>
			<?php
			esc_html_e(
				'Visual Feedback Settings',
				'ra-visual-feedback-widget',
			);
			?>
				</h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::SETTINGS_GROUP );
				do_settings_sections( self::SETTINGS_PAGE );
				submit_button(
					esc_html__(
						'Save Settings',
						'ra-visual-feedback-widget',
					),
				);
				?>
				</form>
			</div>
			<?php
	}
}

