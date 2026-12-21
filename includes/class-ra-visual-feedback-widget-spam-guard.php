<?php
/**
 * Spam protection for feedback submissions.
 *
 * @package RAVisualFeedbackWidget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Blocks spam submissions using a banned-phrase list and Akismet.
 */
class RA_Visual_Feedback_Widget_Spam_Guard {

	/**
	 * Check a submission for spam.
	 *
	 * Fails open when no usable spam check is configured: a submission is
	 * only blocked when a banned phrase matches or Akismet reports spam.
	 *
	 * @param array<string, mixed> $data Submission data with content, author_name, author_email, page_url.
	 * @return true|WP_Error True when allowed, WP_Error when blocked.
	 */
	public static function check_submission( array $data ) {
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return true;
		}

		$settings = RA_Visual_Feedback_Widget_Plugin::get_settings();
		$content  = isset( $data['content'] ) ? self::plain_text( (string) $data['content'] ) : '';

		if ( '' === $content ) {
			return true;
		}

		$banned_phrases = isset( $settings['banned_phrases'] )
			? self::parse_banned_phrases( (string) $settings['banned_phrases'] )
			: array();

		if ( self::contains_banned_phrase( $content, $banned_phrases ) ) {
			return self::blocked_error();
		}

		if ( ! empty( $settings['akismet_enabled'] ) && self::check_with_akismet( $data, $content ) ) {
			return self::blocked_error();
		}

		return true;
	}

	/**
	 * Whether the Akismet plugin is active and configured.
	 *
	 * @return bool
	 */
	public static function is_akismet_available(): bool {
		if ( ! class_exists( 'Akismet' ) ) {
			return false;
		}

		if ( ! method_exists( 'Akismet', 'comment_check' ) || ! method_exists( 'Akismet', 'get_api_key' ) ) {
			return false;
		}

		return '' !== trim( (string) Akismet::get_api_key() );
	}

	/**
	 * Build the blocked-as-spam error.
	 *
	 * @return WP_Error
	 */
	private static function blocked_error(): WP_Error {
		return new WP_Error(
			'ra_visual_feedback_widget_spam_blocked',
			esc_html__(
				'Your comment was blocked as spam.',
				'ra-visual-feedback-widget',
			),
			array( 'status' => 403 ),
		);
	}

	/**
	 * Ask Akismet whether a submission is spam.
	 *
	 * @param array<string, mixed> $data    Submission data.
	 * @param string               $content Plain-text content.
	 * @return bool True when Akismet reports spam.
	 */
	private static function check_with_akismet( array $data, string $content ): bool {
		if ( ! self::is_akismet_available() ) {
			return false;
		}

		$page_url = isset( $data['page_url'] ) ? (string) $data['page_url'] : '';

		$comment_data = array(
			'comment_author'       => isset( $data['author_name'] ) ? sanitize_text_field( (string) $data['author_name'] ) : '',
			'comment_author_email' => isset( $data['author_email'] ) ? sanitize_email( (string) $data['author_email'] ) : '',
			'comment_author_url'   => '',
			'comment_content'      => $content,
			'comment_type'         => 'ra-visual-feedback',
			'permalink'            => $page_url,
			'referrer'             => $page_url,
		);

		$user_ip = self::request_ip();

		if ( '' !== $user_ip ) {
			$comment_data['user_ip'] = $user_ip;
		}

		$user_agent = self::request_user_agent();

		if ( '' !== $user_agent ) {
			$comment_data['user_agent'] = $user_agent;
		}

		try {
			$result = Akismet::comment_check( $comment_data );
		} catch ( Throwable $e ) {
			return false;
		}

		if ( ! is_object( $result ) || empty( $result->is_spam ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Check whether content contains any banned phrase.
	 *
	 * @param string             $content        Plain-text content.
	 * @param array<int, string> $banned_phrases Normalized phrases.
	 * @return bool
	 */
	private static function contains_banned_phrase( string $content, array $banned_phrases ): bool {
		if ( empty( $banned_phrases ) ) {
			return false;
		}

		$haystack = self::lowercase( $content );

		foreach ( $banned_phrases as $phrase ) {
			if ( false !== strpos( $haystack, $phrase ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Parse the banned-phrase setting into normalized phrases.
	 *
	 * @param string $raw Raw setting value, one phrase per line or comma-separated.
	 * @return array<int, string>
	 */
	private static function parse_banned_phrases( string $raw ): array {
		$phrases = preg_split( '/[\r\n,]+/', $raw );

		if ( ! is_array( $phrases ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $phrases as $phrase ) {
			$phrase = self::lowercase( trim( $phrase ) );

			if ( '' !== $phrase ) {
				$normalized[] = $phrase;
			}
		}

		return $normalized;
	}

	/**
	 * Convert comment HTML to plain text for phrase and spam checks.
	 *
	 * @param string $content Comment HTML.
	 * @return string
	 */
	private static function plain_text( string $content ): string {
		$text = wp_strip_all_tags( html_entity_decode( $content, ENT_QUOTES, 'UTF-8' ) );

		return trim( preg_replace( '/[ \t]+/', ' ', $text ) ?? $text );
	}

	/**
	 * Lowercase a string when mbstring is available.
	 *
	 * @param string $value Input string.
	 * @return string
	 */
	private static function lowercase( string $value ): string {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $value, 'UTF-8' );
		}

		return strtolower( $value );
	}

	/**
	 * Get the client IP address from the current request.
	 *
	 * @return string
	 */
	private static function request_ip(): string {
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return '';
	}

	/**
	 * Get the user agent from the current request.
	 *
	 * @return string
	 */
	private static function request_user_agent(): string {
		if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		}

		return '';
	}
}
