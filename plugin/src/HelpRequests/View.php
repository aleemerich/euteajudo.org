<?php
/**
 * Display helpers for help requests.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

/**
 * Labels and formatting shared by the request blocks.
 */
final class View {

	/**
	 * Status as the author sees it. Triage is internal: the author just waits for a reply.
	 *
	 * @param \WP_Post $request Request.
	 */
	public static function status_label( \WP_Post $request ): string {
		if ( HelpRequestType::CLOSED !== $request->post_status && HelpRequests::has_unseen_reply( $request->ID ) ) {
			return __( 'New reply', 'euteajudo' );
		}
		return match ( $request->post_status ) {
			HelpRequestType::IN_CONVERSATION => __( 'In conversation', 'euteajudo' ),
			HelpRequestType::CLOSED          => __( 'Closed', 'euteajudo' ),
			default                          => __( 'Awaiting reply', 'euteajudo' ),
		};
	}

	/**
	 * Short date in the site language, e.g. "18 de novembro".
	 *
	 * @param string $gmt Date in GMT (Y-m-d H:i:s).
	 */
	public static function date( string $gmt ): string {
		/* translators: Short date format, see https://www.php.net/manual/datetime.format.php */
		return (string) wp_date( __( 'F j', 'euteajudo' ), (int) strtotime( $gmt . ' UTC' ) );
	}

	/**
	 * Short date and time, e.g. "18 de nov., 21h40".
	 *
	 * @param string $gmt Date in GMT (Y-m-d H:i:s).
	 */
	public static function date_time( string $gmt ): string {
		/* translators: Short date and time format, see https://www.php.net/manual/datetime.format.php */
		return (string) wp_date( __( 'M j, g:i a', 'euteajudo' ), (int) strtotime( $gmt . ' UTC' ) );
	}

	/**
	 * Full date and time with numbers, e.g. "29/11/2026 15:40".
	 *
	 * @param int $timestamp Unix time.
	 */
	public static function numeric_date_time( int $timestamp ): string {
		/* translators: Numeric date and time format, see https://www.php.net/manual/datetime.format.php */
		return (string) wp_date( __( 'm/d/Y H:i', 'euteajudo' ), $timestamp );
	}

	/**
	 * "Edited on ..." under a text, or nothing if it was not edited by its writer.
	 *
	 * @param int $edited_at When the writer last edited it (0 if never).
	 */
	public static function edited_note( int $edited_at ): string {
		if ( $edited_at <= 0 ) {
			return '';
		}
		/* translators: %s: date and time of the edit. */
		return '<p class="eta-msg-note">' . esc_html( sprintf( __( 'Edited on %s', 'euteajudo' ), self::numeric_date_time( $edited_at ) ) ) . '</p>';
	}

	/**
	 * What a deleted reply shows instead of its text.
	 *
	 * @param int $deleted_at When it was deleted.
	 */
	public static function deleted_note( int $deleted_at ): string {
		/* translators: %s: date and time of the deletion. */
		return '<p class="eta-msg-note">' . esc_html( sprintf( __( 'Message deleted on %s', 'euteajudo' ), self::numeric_date_time( $deleted_at ) ) ) . '</p>';
	}

	/**
	 * Stored text as escaped paragraphs. Links to allowed sites become links that open in a new
	 * tab and send no referrer, so the site never tells them where the person came from.
	 *
	 * @param string $text Text.
	 */
	public static function paragraphs( string $text ): string {
		$html  = esc_html( $text );
		$links = HelpRequests::mask()->allowed_links( $text );
		if ( array() !== $links ) {
			$anchors = array();
			foreach ( $links as $index => $link ) {
				$href              = preg_match( '#^https?://#i', $link ) ? $link : 'https://' . $link;
				$anchors[ $index ] = '<a href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $link ) . '</a>';
				$html              = str_replace( esc_html( $link ), "\u{0}" . $index . "\u{0}", $html );
			}
			$html = (string) preg_replace_callback( '/\x{0}(\d+)\x{0}/u', static fn ( array $found ): string => $anchors[ (int) $found[1] ] ?? '', $html );
		}
		return wpautop( $html );
	}

	/**
	 * The AI disclosure required by ADR 0002.
	 */
	public static function disclosure(): string {
		return '<p class="eta-disclosure">' . esc_html__( 'The replies here are written by an artificial intelligence made to welcome people and by Helpers, people approved by the site, with care and rules of respect. If things are very hard right now, call 188 (CVV), at any time.', 'euteajudo' ) . '</p>';
	}

	/**
	 * Replies of a request, oldest first.
	 *
	 * @param int $request_id Request ID.
	 * @return \WP_Comment[]
	 */
	public static function replies( int $request_id ): array {
		$replies = get_comments(
			array(
				'post_id' => $request_id,
				'type'    => HelpRequestType::REPLY,
				'orderby' => array( 'comment_date_gmt', 'comment_ID' ),
				'order'   => 'ASC',
			)
		);
		return is_array( $replies ) ? array_values( array_filter( $replies, static fn ( $reply ): bool => $reply instanceof \WP_Comment ) ) : array();
	}
}
