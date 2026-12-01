<?php
/**
 * Reports of messages to the administrator.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\Helpers\Participation;

/**
 * Denúncia (ADR 0011): the author can report a Helper's reply, and a Helper in the conversation
 * can report what the author wrote (the request text or a reply). Reports go to the administrator,
 * by email without content and in the panel; nothing happens automatically.
 */
final class Reports {

	public const META          = '_eta_reports';
	public const REPORTED_META = '_eta_reported_at';
	public const SEEN_META     = '_eta_reports_seen_at';
	public const REASONS       = array( 'contact', 'money', 'offense', 'scam', 'risk', 'other' );
	public const MAX_NOTE      = 1000;

	/**
	 * Whether a user may report a message.
	 *
	 * @param string $kind    "request" (the request text) or "reply".
	 * @param int    $id      Message ID.
	 * @param int    $user_id User.
	 */
	public static function can_report( string $kind, int $id, int $user_id ): bool {
		$writer  = self::writer( $kind, $id );
		$request = HelpRequests::get( PrivacyChecks::request_of( $kind, $id ) );
		if ( null === $request || $writer <= 0 || $writer === $user_id || self::reported_by( $kind, $id, $user_id ) ) {
			return false;
		}
		if ( 'reply' === $kind && MessageHistory::is_deleted( $id ) ) {
			return false;
		}
		// Messages from the site itself (Agents, administrators) are not reported here.
		if ( user_can( $writer, 'edit_others_eta_help_requests' ) || user_can( $writer, AgentWork::CAP ) ) {
			return false;
		}
		$is_author = (int) $request->post_author === $user_id;
		return $is_author || ( Participation::is_participant( $request->ID, $user_id ) && (int) $request->post_author === $writer );
	}

	/**
	 * Records a report and tells the administrator.
	 *
	 * @param string $kind    Kind.
	 * @param int    $id      Message ID.
	 * @param int    $user_id Who reports.
	 * @param string $reason  One of REASONS.
	 * @param string $note    Optional words.
	 * @return true|\WP_Error Codes: not_allowed, report_reason_required.
	 */
	public static function report( string $kind, int $id, int $user_id, string $reason, string $note ): true|\WP_Error {
		if ( ! in_array( $kind, PrivacyChecks::KINDS, true ) || ! self::can_report( $kind, $id, $user_id ) ) {
			return new \WP_Error( 'not_allowed' );
		}
		if ( ! in_array( $reason, self::REASONS, true ) ) {
			return new \WP_Error( 'report_reason_required' );
		}
		$reports   = self::of( $kind, $id );
		$reports[] = array(
			'by'     => $user_id,
			'time'   => time(),
			'reason' => $reason,
			'note'   => HelpRequests::mask()->mask( mb_substr( trim( sanitize_textarea_field( $note ) ), 0, self::MAX_NOTE ) ),
		);
		if ( 'request' === $kind ) {
			update_post_meta( $id, self::META, $reports );
		} else {
			update_comment_meta( $id, self::META, $reports );
		}
		$request_id = PrivacyChecks::request_of( $kind, $id );
		update_post_meta( $request_id, self::REPORTED_META, time() );
		wp_mail(
			(string) get_option( 'admin_email' ),
			__( 'EuTeAjudo: a message was reported', 'euteajudo' ),
			sprintf(
				/* translators: %s: link to the request in the admin. */
				__( "Someone reported a message in a conversation. Read it in the panel and decide what to do:\n\n%s", 'euteajudo' ),
				admin_url( 'post.php?post=' . $request_id . '&action=edit' )
			)
		);
		return true;
	}

	/**
	 * What each reason means, for the form and the panel.
	 *
	 * @return array<string, string>
	 */
	public static function reason_labels(): array {
		return array(
			'contact' => __( 'Asked for contact or personal data', 'euteajudo' ),
			'money'   => __( 'Asked for or offered money or an exchange', 'euteajudo' ),
			'offense' => __( 'Offense, harassment or prejudice', 'euteajudo' ),
			'scam'    => __( 'Looks like a scam or a lie', 'euteajudo' ),
			'risk'    => __( 'Someone may be at risk', 'euteajudo' ),
			'other'   => __( 'Something else', 'euteajudo' ),
		);
	}

	/**
	 * Reports on a message, oldest first.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Message ID.
	 * @return list<array{by: int, time: int, reason: string, note: string}>
	 */
	public static function of( string $kind, int $id ): array {
		$reports = 'request' === $kind ? get_post_meta( $id, self::META, true ) : get_comment_meta( $id, self::META, true );
		return is_array( $reports ) ? array_values( $reports ) : array();
	}

	/**
	 * Whether a user already reported a message.
	 *
	 * @param string $kind    Kind.
	 * @param int    $id      Message ID.
	 * @param int    $user_id User.
	 */
	public static function reported_by( string $kind, int $id, int $user_id ): bool {
		return in_array( $user_id, array_map( static fn ( array $report ): int => (int) $report['by'], self::of( $kind, $id ) ), true );
	}

	/**
	 * Whether a request has reports the administrator has not marked as seen.
	 *
	 * @param int $request_id Request.
	 */
	public static function unseen( int $request_id ): bool {
		return (int) get_post_meta( $request_id, self::REPORTED_META, true ) > (int) get_post_meta( $request_id, self::SEEN_META, true );
	}

	/**
	 * Marks a request's reports as seen by the administrator.
	 *
	 * @param int $request_id Request.
	 */
	public static function mark_seen( int $request_id ): void {
		update_post_meta( $request_id, self::SEEN_META, time() );
	}

	/**
	 * Who wrote a message (0 if unknown).
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Message ID.
	 */
	private static function writer( string $kind, int $id ): int {
		if ( 'request' === $kind ) {
			$post = HelpRequests::get( $id );
			return null === $post ? 0 : (int) $post->post_author;
		}
		$reply = get_comment( $id );
		return $reply instanceof \WP_Comment && HelpRequestType::REPLY === $reply->comment_type ? (int) $reply->user_id : 0;
	}
}
