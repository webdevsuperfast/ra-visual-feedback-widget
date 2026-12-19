<?php
/**
 * Email notifications for feedback threads and replies.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-plugin.php';

/**
 * Sends email notifications when new threads or replies are created.
 */
class RA_Visual_Feedback_Widget_Notifier {

	/**
	 * Send notification for new thread.
	 *
	 * @param array<string, mixed> $thread Thread row data.
	 * @return void
	 */
	public static function notify_new_thread( array $thread ): void {
		if ( ! self::should_send( 'notification_on_new_thread' ) ) {
			return;
		}

		$recipients = self::get_recipients( $thread['author_email'] );

		if ( empty( $recipients ) ) {
			return;
		}

		$page_title  = ! empty( $thread['page_title'] ) ? $thread['page_title'] : $thread['page_url'];
		$author_name = $thread['author_name'];
		$content     = wp_strip_all_tags( $thread['content'] );
		$excerpt     = self::excerpt( $content, 300 );

		$subject = sprintf(
			'[%s] %s %s',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			esc_html__( 'New feedback on', 'ra-visual-feedback-widget' ),
			$page_title,
		);

		$body = self::build_message(
			sprintf(
				/* translators: %1$s: author name, %2$s: page title. */
				esc_html__( '%1$s left new feedback on %2$s', 'ra-visual-feedback-widget' ),
				$author_name,
				$page_title,
			),
			$excerpt,
			$thread['page_url'],
		);

		self::send( $recipients, $subject, $body );
	}

	/**
	 * Send notification for new reply.
	 *
	 * @param array<string, mixed> $reply Reply row data.
	 * @param array<string, mixed> $thread Parent thread row data.
	 * @return void
	 */
	public static function notify_new_reply( array $reply, array $thread ): void {
		if ( ! self::should_send( 'notification_on_new_reply' ) ) {
			return;
		}

		$recipients = self::get_recipients( $reply['author_email'] );

		if ( empty( $recipients ) ) {
			return;
		}

		$page_title  = ! empty( $thread['page_title'] ) ? $thread['page_title'] : $thread['page_url'];
		$author_name = $reply['author_name'];
		$content     = wp_strip_all_tags( $reply['content'] );
		$excerpt     = self::excerpt( $content, 300 );

		$subject = sprintf(
			'[%s] %s %s',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			esc_html__( 'New reply on', 'ra-visual-feedback-widget' ),
			$page_title,
		);

		$body = self::build_message(
			sprintf(
				/* translators: %1$s: author name, %2$s: page title. */
				esc_html__( '%1$s replied to feedback on %2$s', 'ra-visual-feedback-widget' ),
				$author_name,
				$page_title,
			),
			$excerpt,
			$thread['page_url'],
		);

		self::send( $recipients, $subject, $body );
	}

	/**
	 * Check if notification type enabled.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected static function should_send( string $key ): bool {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();

		return ! empty( $settings['notification_enabled'] ) && ! empty( $settings[ $key ] );
	}

	/**
	 * Parse recipient emails from settings + author.
	 *
	 * @param string $author_email Optional author email to include.
	 * @return array<int, string>
	 */
	protected static function get_recipients( string $author_email = '' ): array {
		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$raw      = isset( $settings['notification_recipients'] ) ? (string) $settings['notification_recipients'] : '';

		$emails = array_map( 'trim', explode( ',', $raw ) );

		if ( '' !== trim( $author_email ) ) {
			$emails[] = $author_email;
		}

		$valid = array();

		foreach ( $emails as $email ) {
			$email = sanitize_email( $email );

			if ( is_email( $email ) ) {
				$valid[] = $email;
			}
		}

		return array_unique( $valid );
	}

	/**
	 * Build HTML email message.
	 *
	 * @param string $intro Intro line.
	 * @param string $excerpt Content excerpt.
	 * @param string $url Page URL.
	 * @return string
	 */
	protected static function build_message( string $intro, string $excerpt, string $url ): string {
		$site_name       = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$escaped_intro   = esc_html( $intro );
		$escaped_excerpt = esc_html( $excerpt );
		$escaped_url     = esc_url( $url );
		$escaped_site    = esc_html( $site_name );

		$message  = '<html><body>';
		$message .= "<p>{$escaped_intro}</p>";
		$message .= "<blockquote style=\"border-left:3px solid #ccc;padding-left:12px;color:#555;\">{$escaped_excerpt}</blockquote>";
		$message .= "<p><a href=\"{$escaped_url}\">{$escaped_url}</a></p>";
		$message .= "<p style=\"color:#999;font-size:12px;\">{$escaped_site}</p>";
		$message .= '</body></html>';

		return $message;
	}

	/**
	 * Truncate text to max length.
	 *
	 * @param string $text Text.
	 * @param int    $max Max chars.
	 * @return string
	 */
	protected static function excerpt( string $text, int $max ): string {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}

		return mb_substr( $text, 0, $max ) . '…';
	}

	/**
	 * Send email via wp_mail with HTML content type.
	 *
	 * @param array<int, string> $recipients Email addresses.
	 * @param string             $subject Subject line.
	 * @param string             $body HTML body.
	 * @return void
	 */
	protected static function send( array $recipients, string $subject, string $body ): void {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		wp_mail( $recipients, $subject, $body, $headers );
	}
}
