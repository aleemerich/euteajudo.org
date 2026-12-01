<?php
/**
 * Discomfort marks on Helper replies.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Helpers;

use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType as Type;
use EuTeAjudo\HelpRequests\MessageHistory;

/**
 * The author of a request can say "I did not feel comfortable with this reply" on a Helper's
 * reply (Desconforto), and choose to only record it or also remove that Helper from the
 * conversation (Afastamento). The Helper is never told. The administrator gets an email each time
 * and a stronger one when a Helper reaches ALERT_AT marks across requests (ADR 0011).
 */
final class Discomforts {

	public const META       = '_eta_discomfort';
	public const COUNT_META = '_eta_discomforts';
	public const ALERT_AT   = 3;

	/**
	 * Whether a user may mark discomfort on a reply.
	 *
	 * @param \WP_Comment $reply   Reply.
	 * @param int         $user_id User.
	 */
	public static function can_mark( \WP_Comment $reply, int $user_id ): bool {
		$request = HelpRequests::get( (int) $reply->comment_post_ID );
		return null !== $request
			&& Type::REPLY === $reply->comment_type
			&& (int) $request->post_author === $user_id
			&& (int) $reply->user_id !== $user_id
			&& HelperApplications::is_helper( (int) $reply->user_id )
			&& ! MessageHistory::is_deleted( (int) $reply->comment_ID )
			&& null === self::mark_of( (int) $reply->comment_ID );
	}

	/**
	 * Records the discomfort and, if the author chose so, removes the Helper.
	 *
	 * @param int  $reply_id Reply.
	 * @param int  $user_id  Author of the request.
	 * @param bool $remove   Whether to remove the Helper from the conversation.
	 */
	public static function mark( int $reply_id, int $user_id, bool $remove ): true|\WP_Error {
		$reply = get_comment( $reply_id );
		if ( ! $reply instanceof \WP_Comment || ! self::can_mark( $reply, $user_id ) ) {
			return new \WP_Error( 'not_allowed' );
		}
		$helper_id  = (int) $reply->user_id;
		$request_id = (int) $reply->comment_post_ID;
		update_comment_meta(
			$reply_id,
			self::META,
			array(
				'by'      => $user_id,
				'time'    => time(),
				'removed' => $remove,
			)
		);
		if ( $remove ) {
			Participation::remove( $request_id, $helper_id );
		}
		$count = self::count( $helper_id ) + 1;
		update_user_meta( $helper_id, self::COUNT_META, $count );
		self::tell_admin( $request_id, $remove, $count );
		return true;
	}

	/**
	 * The discomfort recorded on a reply, or null.
	 *
	 * @param int $reply_id Reply.
	 * @return array{by: int, time: int, removed: bool}|null
	 */
	public static function mark_of( int $reply_id ): ?array {
		$mark = get_comment_meta( $reply_id, self::META, true );
		if ( ! is_array( $mark ) ) {
			return null;
		}
		return array(
			'by'      => (int) ( $mark['by'] ?? 0 ),
			'time'    => (int) ( $mark['time'] ?? 0 ),
			'removed' => ! empty( $mark['removed'] ),
		);
	}

	/**
	 * Discomforts a Helper received across all requests.
	 *
	 * @param int $helper_id Helper.
	 */
	public static function count( int $helper_id ): int {
		return (int) get_user_meta( $helper_id, self::COUNT_META, true );
	}

	/**
	 * Emails the administrator, without any content.
	 *
	 * @param int  $request_id Request.
	 * @param bool $removed    Whether the Helper was removed.
	 * @param int  $count      Discomforts of that Helper so far.
	 */
	private static function tell_admin( int $request_id, bool $removed, int $count ): void {
		$body = $removed
			? __( 'The author of a request did not feel comfortable with a Helper\'s reply and removed that Helper from the conversation.', 'euteajudo' )
			: __( 'The author of a request did not feel comfortable with a Helper\'s reply.', 'euteajudo' );
		if ( $count >= self::ALERT_AT ) {
			/* translators: %d: number of discomforts. */
			$body .= "\n\n" . sprintf( __( 'This Helper has received %d discomforts across requests. Consider reading their conversations and, if needed, taking the Helper role away in Users > Helper applications.', 'euteajudo' ), $count );
		}
		wp_mail(
			(string) get_option( 'admin_email' ),
			$count >= self::ALERT_AT ? __( 'EuTeAjudo: a Helper received several discomforts', 'euteajudo' ) : __( 'EuTeAjudo: discomfort with a Helper\'s reply', 'euteajudo' ),
			$body . "\n\n" . admin_url( 'post.php?post=' . $request_id . '&action=edit' )
		);
	}
}
