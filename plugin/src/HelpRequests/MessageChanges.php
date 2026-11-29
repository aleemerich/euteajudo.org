<?php
/**
 * Editing and deleting what was written in a conversation.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

/**
 * Whoever wrote a text may edit it, or delete it if it is a reply, while no one else has
 * written after it and the request is open (ADR 0009). After that the text is fixed, so a
 * reply never ends up answering words that changed. The request text can be edited but not
 * deleted: closing the request does that job. Every earlier version stays in MessageHistory.
 */
final class MessageChanges {

	/**
	 * Fired after the author changed what they wrote, with the request ID. The request goes
	 * back to triage, and Agents read it again.
	 */
	public const AUTHOR_CHANGED_ACTION = 'euteajudo_author_changed';

	/**
	 * Whether a user may edit the request text and title now.
	 *
	 * @param \WP_Post $request Request.
	 * @param int      $user_id User.
	 */
	public static function can_edit_request( \WP_Post $request, int $user_id ): bool {
		return HelpRequestType::CLOSED !== $request->post_status
			&& $user_id > 0
			&& (int) $request->post_author === $user_id
			&& ! self::someone_else_wrote_after( $request->ID, $user_id, -1 );
	}

	/**
	 * Whether a user may edit or delete a reply now.
	 *
	 * @param \WP_Comment $reply   Reply.
	 * @param int         $user_id User.
	 */
	public static function can_change_reply( \WP_Comment $reply, int $user_id ): bool {
		$request = HelpRequests::get( (int) $reply->comment_post_ID );
		return null !== $request
			&& HelpRequestType::REPLY === $reply->comment_type
			&& HelpRequestType::CLOSED !== $request->post_status
			&& $user_id > 0
			&& (int) $reply->user_id === $user_id
			&& ! MessageHistory::is_deleted( (int) $reply->comment_ID )
			&& ! self::someone_else_wrote_after( $request->ID, $user_id, (int) $reply->comment_ID );
	}

	/**
	 * Edits the request title and text.
	 *
	 * @param int    $request_id Request ID.
	 * @param int    $user_id    Author.
	 * @param string $title      New title.
	 * @param string $body       New text.
	 * @return true|\WP_Error Error codes: not_allowed, closed, not_editable, title_required, body_required.
	 */
	public static function edit_request( int $request_id, int $user_id, string $title, string $body ): true|\WP_Error {
		$request = HelpRequests::get( $request_id );
		$refusal = null === $request || (int) $request->post_author !== $user_id ? 'not_allowed' : self::refusal( $request, self::can_edit_request( $request, $user_id ) );
		if ( '' !== $refusal ) {
			return new \WP_Error( $refusal );
		}
		$title = mb_substr( trim( sanitize_text_field( $title ) ), 0, HelpRequests::MAX_TITLE );
		$body  = mb_substr( trim( sanitize_textarea_field( $body ) ), 0, HelpRequests::MAX_TEXT );
		if ( '' === $title || '' === $body ) {
			return new \WP_Error( '' === $title ? 'title_required' : 'body_required' );
		}
		$prepared = PrivacyChecks::prepare( $body, $user_id );
		$title    = HelpRequests::mask()->mask( $title );
		MessageHistory::on_behalf_of(
			$user_id,
			MessageHistory::EDITED,
			static fn () => wp_update_post(
				array(
					'ID'           => $request_id,
					'post_title'   => $title,
					'post_content' => $prepared['text'],
				)
			),
			self::held_details( 'request', $request_id )
		);
		PrivacyChecks::start( 'request', $request_id, $prepared['holds'], $user_id );
		self::author_changed( $request_id );
		return true;
	}

	/**
	 * Edits a reply.
	 *
	 * @param int    $reply_id Reply ID.
	 * @param int    $user_id  Writer.
	 * @param string $text     New text.
	 * @return true|\WP_Error Error codes: not_allowed, closed, not_editable, edit_empty.
	 */
	public static function edit_reply( int $reply_id, int $user_id, string $text ): true|\WP_Error {
		$reply   = get_comment( $reply_id );
		$request = $reply instanceof \WP_Comment ? HelpRequests::get( (int) $reply->comment_post_ID ) : null;
		if ( ! $reply instanceof \WP_Comment || null === $request || (int) $reply->user_id !== $user_id ) {
			return new \WP_Error( 'not_allowed' );
		}
		$refusal = self::refusal( $request, self::can_change_reply( $reply, $user_id ) );
		if ( '' !== $refusal ) {
			return new \WP_Error( $refusal );
		}
		$text = mb_substr( trim( sanitize_textarea_field( $text ) ), 0, HelpRequests::MAX_TEXT );
		if ( '' === $text ) {
			return new \WP_Error( 'edit_empty' );
		}
		$prepared = PrivacyChecks::prepare( $text, $user_id );
		MessageHistory::on_behalf_of(
			$user_id,
			MessageHistory::EDITED,
			static fn () => wp_update_comment(
				array(
					'comment_ID'      => $reply_id,
					'comment_content' => $prepared['text'],
				)
			),
			self::held_details( 'reply', $reply_id )
		);
		PrivacyChecks::start( 'reply', $reply_id, $prepared['holds'], $user_id );
		if ( (int) $request->post_author === $user_id ) {
			self::author_changed( $request->ID );
		}
		return true;
	}

	/**
	 * Deletes a reply. The conversation shows that it was deleted and when.
	 *
	 * @param int $reply_id Reply ID.
	 * @param int $user_id  Writer.
	 * @return true|\WP_Error Error codes: not_allowed, closed, not_editable.
	 */
	public static function delete_reply( int $reply_id, int $user_id ): true|\WP_Error {
		$reply   = get_comment( $reply_id );
		$request = $reply instanceof \WP_Comment ? HelpRequests::get( (int) $reply->comment_post_ID ) : null;
		if ( ! $reply instanceof \WP_Comment || null === $request || (int) $reply->user_id !== $user_id ) {
			return new \WP_Error( 'not_allowed' );
		}
		$refusal = self::refusal( $request, self::can_change_reply( $reply, $user_id ) );
		if ( '' !== $refusal ) {
			return new \WP_Error( $refusal );
		}
		MessageHistory::delete_reply( $reply_id, $user_id, self::held_details( 'reply', $reply_id ) );
		PrivacyChecks::discard( 'reply', $reply_id );
		if ( (int) $request->post_author === $user_id ) {
			self::author_changed( $request->ID );
			return true;
		}
		// The author's last words have no answer any more.
		$last = HelpRequests::last_reply( $request->ID );
		if ( null === $last || (int) $last->user_id === (int) $request->post_author ) {
			HelpRequests::set_status( $request->ID, HelpRequestType::AWAITING_TRIAGE );
		}
		return true;
	}

	/**
	 * After the author changes their words: back to triage, unless an answer to their earlier
	 * words is now the latest message, as after deleting a follow-up.
	 *
	 * @param int $request_id Request ID.
	 */
	private static function author_changed( int $request_id ): void {
		$request = HelpRequests::get( $request_id );
		if ( null === $request ) {
			return;
		}
		$last = HelpRequests::last_reply( $request_id );
		HelpRequests::set_status(
			$request_id,
			null === $last || (int) $last->user_id === (int) $request->post_author ? HelpRequestType::AWAITING_TRIAGE : HelpRequestType::IN_CONVERSATION
		);
		update_post_meta( $request_id, HelpRequests::AUTHOR_ACTIVE_META, time() );
		do_action( 'euteajudo_author_changed', $request_id ); // Same as AUTHOR_CHANGED_ACTION.
	}

	/**
	 * Error code when the change is not possible, or an empty string.
	 *
	 * @param \WP_Post $request Request.
	 * @param bool     $allowed Whether the rule allows the change.
	 */
	private static function refusal( \WP_Post $request, bool $allowed ): string {
		if ( HelpRequestType::CLOSED === $request->post_status ) {
			return 'closed';
		}
		return $allowed ? '' : 'not_editable';
	}

	/**
	 * Whether someone other than the writer has a reply after a given point that is not deleted.
	 *
	 * @param int $request_id Request ID.
	 * @param int $writer_id  Writer of the text.
	 * @param int $after_id   Reply ID, or -1 for the request text.
	 */
	private static function someone_else_wrote_after( int $request_id, int $writer_id, int $after_id ): bool {
		$passed = -1 === $after_id;
		foreach ( View::replies( $request_id ) as $reply ) {
			if ( ! $passed ) {
				$passed = (int) $reply->comment_ID === $after_id;
				continue;
			}
			if ( (int) $reply->user_id !== $writer_id && ! MessageHistory::is_deleted( (int) $reply->comment_ID ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Passages of a text still waiting for a privacy check, kept with the version they belong to.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @return array<string, mixed>
	 */
	private static function held_details( string $kind, int $id ): array {
		$holds = PrivacyChecks::holds( $kind, $id );
		return array() === $holds ? array() : array( 'held' => array_column( $holds, 'original' ) );
	}
}
