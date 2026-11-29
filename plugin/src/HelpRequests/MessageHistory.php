<?php
/**
 * Every version of requests and replies, for audit.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

/**
 * Whenever the text of a request or a reply changes, by any path (the conversation, wp-admin, the
 * REST API), the version being replaced is kept with who replaced it and when (ADR 0009). A
 * deleted reply keeps its text only here: the comment itself is emptied, so nothing that reads
 * comments can show it. Only administrators see this history.
 */
final class MessageHistory {

	public const VERSIONS_META   = '_eta_versions';
	public const DELETED_AT_META = '_eta_deleted_at';
	public const DELETED_BY_META = '_eta_deleted_by';

	public const EDITED  = 'edited';
	public const DELETED = 'deleted';
	public const PRIVACY = 'privacy';

	/**
	 * Who makes the current change and how, when the caller knows better than the session, and
	 * extra facts to keep with the version (held originals, privacy verdicts).
	 *
	 * @var array{user: int, action: string, details: array<string, mixed>}|null
	 */
	private static ?array $context = null;

	/**
	 * Hooks the recording.
	 */
	public static function register(): void {
		add_action( 'pre_post_update', array( self::class, 'before_request_update' ), 10, 2 );
		add_filter( 'wp_update_comment_data', array( self::class, 'before_reply_update' ), 10, 2 );
	}

	/**
	 * Runs a change on behalf of a user, so the version records them and the action.
	 *
	 * @template T
	 * @param int                  $user_id Who makes the change.
	 * @param string               $action  EDITED, DELETED or PRIVACY.
	 * @param callable(): T        $change  The change.
	 * @param array<string, mixed> $details Extra facts kept with the version.
	 * @return T
	 */
	public static function on_behalf_of( int $user_id, string $action, callable $change, array $details = array() ): mixed {
		self::$context = array(
			'user'    => $user_id,
			'action'  => $action,
			'details' => $details,
		);
		try {
			return $change();
		} finally {
			self::$context = null;
		}
	}

	/**
	 * Keeps the title and text a request had before they change.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $data    New post data (slashed).
	 */
	public static function before_request_update( int $post_id, array $data ): void {
		$post = HelpRequests::get( $post_id );
		if ( null === $post ) {
			return;
		}
		$title   = wp_unslash( (string) ( $data['post_title'] ?? $post->post_title ) );
		$content = wp_unslash( (string) ( $data['post_content'] ?? $post->post_content ) );
		if ( $title === $post->post_title && $content === $post->post_content ) {
			return;
		}
		$versions   = self::request_versions( $post_id );
		$versions[] = array(
			'title'   => $post->post_title,
			'content' => $post->post_content,
		) + self::who();
		update_post_meta( $post_id, self::VERSIONS_META, $versions );
	}

	/**
	 * Keeps the text a reply had before it changes.
	 *
	 * @param array<string, mixed> $data    New comment data.
	 * @param array<string, mixed> $comment Comment before the update.
	 * @return array<string, mixed>
	 */
	public static function before_reply_update( array $data, array $comment ): array {
		if ( HelpRequestType::REPLY !== ( $comment['comment_type'] ?? '' ) || ! isset( $data['comment_content'] ) ) {
			return $data;
		}
		$before = (string) ( $comment['comment_content'] ?? '' );
		$id     = (int) ( $comment['comment_ID'] ?? 0 );
		if ( (string) $data['comment_content'] !== $before && ! self::is_deleted( $id ) ) {
			$versions   = self::reply_versions( $id );
			$versions[] = array( 'content' => $before ) + self::who();
			update_comment_meta( $id, self::VERSIONS_META, $versions );
		}
		return $data;
	}

	/**
	 * Deletes a reply: its text moves to the history and the comment is emptied.
	 *
	 * @param int                  $reply_id Reply ID.
	 * @param int                  $user_id  Who deletes.
	 * @param array<string, mixed> $details  Extra facts kept with the version.
	 */
	public static function delete_reply( int $reply_id, int $user_id, array $details = array() ): void {
		self::on_behalf_of(
			$user_id,
			self::DELETED,
			static fn () => wp_update_comment(
				array(
					'comment_ID'      => $reply_id,
					'comment_content' => '',
				)
			),
			$details
		);
		update_comment_meta( $reply_id, self::DELETED_AT_META, time() );
		update_comment_meta( $reply_id, self::DELETED_BY_META, $user_id );
	}

	/**
	 * Earlier versions of a request, oldest first.
	 *
	 * @param int $post_id Request ID.
	 * @return list<array<string, mixed>>
	 */
	public static function request_versions( int $post_id ): array {
		$versions = get_post_meta( $post_id, self::VERSIONS_META, true );
		return is_array( $versions ) ? array_values( $versions ) : array();
	}

	/**
	 * Earlier versions of a reply, oldest first. The last one of a deleted reply is its final text.
	 *
	 * @param int $reply_id Reply ID.
	 * @return list<array<string, mixed>>
	 */
	public static function reply_versions( int $reply_id ): array {
		$versions = get_comment_meta( $reply_id, self::VERSIONS_META, true );
		return is_array( $versions ) ? array_values( $versions ) : array();
	}

	/**
	 * Whether a reply was deleted.
	 *
	 * @param int $reply_id Reply ID.
	 */
	public static function is_deleted( int $reply_id ): bool {
		return self::deleted_at( $reply_id ) > 0;
	}

	/**
	 * When a reply was deleted (0 if it was not).
	 *
	 * @param int $reply_id Reply ID.
	 */
	public static function deleted_at( int $reply_id ): int {
		return (int) get_comment_meta( $reply_id, self::DELETED_AT_META, true );
	}

	/**
	 * When the writer last edited the request (0 if never). Edits by administrators on someone
	 * else's text (moderation) stay in the history only.
	 *
	 * @param \WP_Post $request Request.
	 */
	public static function request_edited_at( \WP_Post $request ): int {
		return self::last_edit_by( self::request_versions( $request->ID ), (int) $request->post_author );
	}

	/**
	 * When the writer last edited a reply (0 if never).
	 *
	 * @param \WP_Comment $reply Reply.
	 */
	public static function reply_edited_at( \WP_Comment $reply ): int {
		return self::last_edit_by( self::reply_versions( (int) $reply->comment_ID ), (int) $reply->user_id );
	}

	/**
	 * Meta query clause that leaves deleted replies out.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function not_deleted_clause(): array {
		return array(
			array(
				'key'     => self::DELETED_AT_META,
				'compare' => 'NOT EXISTS',
			),
		);
	}

	/**
	 * Moves the single "original" kept by the audit of 0.12.0 and earlier into the history.
	 * Idempotent.
	 */
	public static function import_legacy_audit(): void {
		$posts = get_posts(
			array(
				'post_type'   => HelpRequestType::POST_TYPE,
				'post_status' => array_merge( HelpRequestType::STATUSES, array( 'trash' ) ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_eta_original_content', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time migration.
			)
		);
		foreach ( $posts as $post_id ) {
			$post_id = (int) $post_id;
			$log     = get_post_meta( $post_id, '_eta_edit_log', true );
			$first   = is_array( $log ) && isset( $log[0] ) && is_array( $log[0] ) ? $log[0] : array();
			if ( array() === self::request_versions( $post_id ) ) {
				update_post_meta(
					$post_id,
					self::VERSIONS_META,
					array(
						array(
							'title'   => (string) get_post_meta( $post_id, '_eta_original_title', true ),
							'content' => (string) get_post_meta( $post_id, '_eta_original_content', true ),
							'user'    => (int) ( $first['user'] ?? 0 ),
							'time'    => (int) ( $first['time'] ?? 0 ),
							'action'  => self::EDITED,
						),
					)
				);
			}
			foreach ( array( '_eta_original_title', '_eta_original_content', '_eta_edit_log' ) as $key ) {
				delete_post_meta( $post_id, $key );
			}
		}
		$replies = get_comments(
			array(
				'type'     => HelpRequestType::REPLY,
				'meta_key' => '_eta_original_content', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time migration.
				'fields'   => 'ids',
			)
		);
		foreach ( is_array( $replies ) ? $replies : array() as $reply_id ) {
			if ( ! is_numeric( $reply_id ) ) {
				continue;
			}
			$reply_id = (int) $reply_id;
			if ( array() === self::reply_versions( $reply_id ) ) {
				update_comment_meta(
					$reply_id,
					self::VERSIONS_META,
					array(
						array(
							'content' => (string) get_comment_meta( $reply_id, '_eta_original_content', true ),
							'user'    => (int) get_comment_meta( $reply_id, '_eta_edited_by', true ),
							'time'    => (int) get_comment_meta( $reply_id, '_eta_edited_at', true ),
							'action'  => self::EDITED,
						),
					)
				);
			}
			foreach ( array( '_eta_original_content', '_eta_edited_by', '_eta_edited_at' ) as $key ) {
				delete_comment_meta( $reply_id, $key );
			}
		}
	}

	/**
	 * Who makes the change being recorded, when and how.
	 *
	 * @return array<string, mixed>
	 */
	private static function who(): array {
		return array(
			'user'   => self::$context['user'] ?? get_current_user_id(),
			'time'   => time(),
			'action' => self::$context['action'] ?? self::EDITED,
		) + ( self::$context['details'] ?? array() );
	}

	/**
	 * Time of the last edit made by a given user.
	 *
	 * @param array<int, array<string, mixed>> $versions Versions.
	 * @param int                              $user_id  Writer.
	 */
	private static function last_edit_by( array $versions, int $user_id ): int {
		$times = array();
		foreach ( $versions as $version ) {
			if ( self::EDITED === ( $version['action'] ?? '' ) && (int) ( $version['user'] ?? 0 ) === $user_id ) {
				$times[] = (int) ( $version['time'] ?? 0 );
			}
		}
		return array() === $times ? 0 : max( $times );
	}
}
