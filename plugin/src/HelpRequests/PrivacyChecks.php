<?php
/**
 * Privacy checks of what people write.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

use EuTeAjudo\Agents\AgentWork;

/**
 * Second layer of personal data protection (ADR 0010). When it is on, every text a Friend writes
 * (the request text or a reply, new or edited) waits for a privacy check: suspect matches of the
 * mask show "[informação em análise]" and their originals are kept apart, in the text's own meta,
 * in the order they appear. The privacy Agent, or an administrator, gives a verdict on each one
 * and may point at more passages to remove. Until then the request stays out of the replying
 * Agent's queue. Certain matches are removed and discarded before anything is stored.
 *
 * Texts are addressed as kind and ID: "request" (the request text, a post) or "reply" (a comment).
 */
final class PrivacyChecks {

	public const CAP            = 'eta_check_privacy';
	public const ENABLED_OPTION = 'eta_privacy_checks';
	public const SEEN_OPTION    = 'eta_privacy_agent_last_seen';

	public const HOLDS_META     = '_eta_privacy_holds';
	public const PENDING_META   = '_eta_privacy_pending_at';
	public const REQUEST_META   = '_eta_privacy_pending_since';
	public const ALERTED_META   = '_eta_privacy_alerted_at';
	public const LATE_HOOK      = 'euteajudo_alert_privacy_late';
	public const LATE_AFTER     = 30 * MINUTE_IN_SECONDS;
	public const PERSONAL       = 'personal';
	public const SAFE           = 'safe';
	public const KINDS          = array( 'request', 'reply' );
	public const MAX_REASON     = 200;
	private const MIN_REMOVAL   = 2;
	private const CONTEXT_CHARS = 80;

	/**
	 * Hooks the late alert.
	 */
	public static function register(): void {
		add_action(
			self::LATE_HOOK,
			static function (): void {
				self::alert_late();
			}
		);
		add_action(
			'init',
			static function (): void {
				if ( false === wp_next_scheduled( self::LATE_HOOK ) ) {
					wp_schedule_event( time() + 600, 'hourly', self::LATE_HOOK );
				}
			}
		);
	}

	/**
	 * Whether checks are on. They turn on when the first privacy Agent is created, so nothing
	 * waits for an Agent that does not exist.
	 */
	public static function enabled(): bool {
		return 'on' === get_option( self::ENABLED_OPTION );
	}

	/**
	 * Turns checks on.
	 */
	public static function enable(): void {
		update_option( self::ENABLED_OPTION, 'on', false );
	}

	/**
	 * Placeholder shown while a passage waits, in the site language.
	 *
	 * @return non-empty-string
	 */
	public static function hold_placeholder(): string {
		$switched    = switch_to_locale( get_locale() );
		$placeholder = __( '[being checked]', 'euteajudo' );
		if ( $switched ) {
			restore_previous_locale();
		}
		return '' === $placeholder ? '[being checked]' : $placeholder;
	}

	/**
	 * Text ready to store, and the passages to hold. Administrators and Agents write as the site,
	 * so their texts are only masked; so is everything while checks are off.
	 *
	 * @param string $text    Sanitized text.
	 * @param int    $user_id Writer.
	 * @return array{text: string, holds: list<array{original: string, rule: string}>}
	 */
	public static function prepare( string $text, int $user_id ): array {
		$mask = HelpRequests::mask();
		if ( ! self::enabled() || ! self::needs_check( $user_id ) ) {
			return array(
				'text'  => $mask->mask( $text ),
				'holds' => array(),
			);
		}
		return $mask->scan( $text, self::hold_placeholder() );
	}

	/**
	 * Whether texts by this user go through checks.
	 *
	 * @param int $user_id Writer.
	 */
	public static function needs_check( int $user_id ): bool {
		return ! user_can( $user_id, 'edit_others_eta_help_requests' ) && ! user_can( $user_id, AgentWork::CAP );
	}

	/**
	 * Puts a stored text in the queue with its holds, replacing any earlier ones.
	 *
	 * @param string                                      $kind    Kind.
	 * @param int                                         $id      Text ID.
	 * @param list<array{original: string, rule: string}> $holds   Holds from prepare().
	 * @param int                                         $user_id Writer.
	 */
	public static function start( string $kind, int $id, array $holds, int $user_id ): void {
		self::clear( $kind, $id );
		if ( self::enabled() && self::needs_check( $user_id ) ) {
			$with_ids = array_map(
				static fn ( array $hold ): array => array( 'id' => strtolower( wp_generate_password( 12, false ) ) ) + $hold,
				$holds
			);
			self::update_meta( $kind, $id, self::HOLDS_META, $with_ids );
			self::update_meta( $kind, $id, self::PENDING_META, time() );
		}
		self::refresh( self::request_of( $kind, $id ) );
	}

	/**
	 * Holds of a text, in the order of the placeholders.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @return list<array{id: string, original: string, rule: string}>
	 */
	public static function holds( string $kind, int $id ): array {
		$holds = self::get_meta( $kind, $id, self::HOLDS_META );
		return is_array( $holds ) ? array_values( $holds ) : array();
	}

	/**
	 * Since when a text waits for its check (0 if it does not).
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 */
	public static function pending_since( string $kind, int $id ): int {
		return (int) self::get_meta( $kind, $id, self::PENDING_META );
	}

	/**
	 * Whether any text of a request waits for its check.
	 *
	 * @param int $request_id Request ID.
	 */
	public static function request_pending( int $request_id ): bool {
		return (int) get_post_meta( $request_id, self::REQUEST_META, true ) > 0;
	}

	/**
	 * Texts of a request that wait for their check, oldest first.
	 *
	 * @param int $request_id Request ID.
	 * @return list<array{kind: string, id: int, since: int}>
	 */
	public static function pending_texts( int $request_id ): array {
		$texts = array();
		$since = self::pending_since( 'request', $request_id );
		if ( $since > 0 ) {
			$texts[] = array(
				'kind'  => 'request',
				'id'    => $request_id,
				'since' => $since,
			);
		}
		foreach ( View::replies( $request_id ) as $reply ) {
			$since = self::pending_since( 'reply', (int) $reply->comment_ID );
			if ( $since > 0 ) {
				$texts[] = array(
					'kind'  => 'reply',
					'id'    => (int) $reply->comment_ID,
					'since' => $since,
				);
			}
		}
		return $texts;
	}

	/**
	 * Every text waiting for its check, oldest first.
	 *
	 * @param int $limit Maximum items.
	 * @return list<array{kind: string, id: int, since: int}>
	 */
	public static function queue( int $limit ): array {
		$texts    = array();
		$requests = get_posts(
			array(
				'post_type'   => HelpRequestType::POST_TYPE,
				'post_status' => HelpRequestType::STATUSES,
				'numberposts' => 100,
				'fields'      => 'ids',
				'meta_key'    => self::REQUEST_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few requests wait at a time.
			)
		);
		foreach ( $requests as $request_id ) {
			$texts = array_merge( $texts, self::pending_texts( (int) $request_id ) );
		}
		usort( $texts, static fn ( array $a, array $b ): int => $a['since'] <=> $b['since'] );
		return array_slice( $texts, 0, max( 1, $limit ) );
	}

	/**
	 * Current stored text.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 */
	public static function text( string $kind, int $id ): ?string {
		if ( 'request' === $kind ) {
			$post = HelpRequests::get( $id );
			return null === $post ? null : $post->post_content;
		}
		$reply = get_comment( $id );
		return $reply instanceof \WP_Comment && HelpRequestType::REPLY === $reply->comment_type ? $reply->comment_content : null;
	}

	/**
	 * Version of a text and its holds; a verdict must name the version it was given for.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 */
	public static function revision( string $kind, int $id ): string {
		return md5( (string) self::text( $kind, $id ) . '|' . (string) wp_json_encode( self::holds( $kind, $id ) ) );
	}

	/**
	 * The text with its held passages back, for the writer's own edit form.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @param string $text Stored text.
	 */
	public static function for_writer( string $kind, int $id, string $text ): string {
		$holds = self::holds( $kind, $id );
		if ( array() === $holds ) {
			return $text;
		}
		$parts = explode( self::hold_placeholder(), $text );
		if ( count( $parts ) !== count( $holds ) + 1 ) {
			return $text;
		}
		$out = array_shift( $parts );
		foreach ( $parts as $index => $part ) {
			$out .= $holds[ $index ]['original'] . $part;
		}
		return $out;
	}

	/**
	 * Each hold with a little of the text around it, for the privacy Agent and the panel.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @return list<array{id: string, original: string, rule: string, before: string, after: string}>
	 */
	public static function holds_in_context( string $kind, int $id ): array {
		$holds = self::holds( $kind, $id );
		$parts = explode( self::hold_placeholder(), (string) self::text( $kind, $id ) );
		$out   = array();
		foreach ( $holds as $index => $hold ) {
			$before = $parts[ $index ] ?? '';
			$after  = $parts[ $index + 1 ] ?? '';
			$out[]  = $hold + array(
				'before' => mb_substr( $before, -self::CONTEXT_CHARS ),
				'after'  => mb_substr( $after, 0, self::CONTEXT_CHARS ),
			);
		}
		return $out;
	}

	/**
	 * Finishes the check of a text: a verdict on every hold and, optionally, more passages to
	 * remove. Personal passages become "[removido para proteger você]" and their originals go to
	 * the history; safe ones return to the text.
	 *
	 * @param string                                                 $kind     Kind.
	 * @param int                                                    $id       Text ID.
	 * @param int                                                    $user_id  Privacy Agent or administrator.
	 * @param array<string, array{verdict: string, reason?: string}> $verdicts By hold ID.
	 * @param list<array{text: string, reason?: string}>             $removals Passages to remove.
	 * @param string|null                                            $revision Version the verdicts were given for.
	 * @return true|\WP_Error Codes: eta_not_pending, eta_changed, eta_invalid_verdict, eta_remove_not_found.
	 */
	public static function complete( string $kind, int $id, int $user_id, array $verdicts, array $removals, ?string $revision ): true|\WP_Error {
		$text = self::text( $kind, $id );
		if ( null === $text || self::pending_since( $kind, $id ) <= 0 ) {
			return new \WP_Error( 'eta_not_pending', 'This text is not waiting for a privacy check.', array( 'status' => 409 ) );
		}
		if ( null !== $revision && self::revision( $kind, $id ) !== $revision ) {
			return new \WP_Error( 'eta_changed', 'The text changed after you read it. Read it again.', array( 'status' => 409 ) );
		}
		$holds   = self::holds( $kind, $id );
		$removed = HelpRequests::mask_placeholder();
		$record  = array();
		$parts   = explode( self::hold_placeholder(), $text );
		$aligned = count( $parts ) === count( $holds ) + 1;
		$new     = $aligned ? array_shift( $parts ) : $text;
		foreach ( $holds as $index => $hold ) {
			$verdict = $verdicts[ $hold['id'] ]['verdict'] ?? '';
			if ( ! in_array( $verdict, array( self::PERSONAL, self::SAFE ), true ) ) {
				return new \WP_Error( 'eta_invalid_verdict', 'Every held passage needs a verdict: personal or safe.', array( 'status' => 400 ) );
			}
			$record[] = array(
				'original' => $hold['original'],
				'rule'     => $hold['rule'],
				'verdict'  => $verdict,
				'reason'   => self::reason( $verdicts[ $hold['id'] ]['reason'] ?? '' ),
			);
			if ( $aligned ) {
				$new .= ( self::SAFE === $verdict ? $hold['original'] : $removed ) . $parts[ $index ];
			}
		}
		if ( ! $aligned ) {
			// The text was changed by hand around its placeholders; nothing can be put back safely.
			$new = str_replace( self::hold_placeholder(), $removed, $new );
		}
		foreach ( $removals as $removal ) {
			$passage = trim( (string) ( $removal['text'] ?? '' ) );
			if ( mb_strlen( $passage ) < self::MIN_REMOVAL || ! str_contains( $new, $passage ) ) {
				return new \WP_Error( 'eta_remove_not_found', 'A passage to remove is not in the text.', array( 'status' => 400 ) );
			}
			$new      = str_replace( $passage, $removed, $new );
			$record[] = array(
				'original' => $passage,
				'rule'     => 'reviewer',
				'verdict'  => self::PERSONAL,
				'reason'   => self::reason( $removal['reason'] ?? '' ),
			);
		}
		if ( $new !== $text ) {
			MessageHistory::on_behalf_of(
				$user_id,
				MessageHistory::PRIVACY,
				static fn () => 'request' === $kind
					? wp_update_post(
						array(
							'ID'           => $id,
							'post_content' => $new,
						)
					)
					: wp_update_comment(
						array(
							'comment_ID'      => $id,
							'comment_content' => $new,
						)
					),
				array( 'privacy' => $record )
			);
		}
		self::clear( $kind, $id );
		self::refresh( self::request_of( $kind, $id ) );
		return true;
	}

	/**
	 * Drops a text from the queue (deleted or about to be replaced). Returns the holds it had,
	 * so the caller can keep them in the history.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @return list<array{id: string, original: string, rule: string}>
	 */
	public static function discard( string $kind, int $id ): array {
		$holds = self::holds( $kind, $id );
		self::clear( $kind, $id );
		self::refresh( self::request_of( $kind, $id ) );
		return $holds;
	}

	/**
	 * Request a text belongs to.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 */
	public static function request_of( string $kind, int $id ): int {
		if ( 'request' === $kind ) {
			return $id;
		}
		$reply = get_comment( $id );
		return $reply instanceof \WP_Comment ? (int) $reply->comment_post_ID : 0;
	}

	/**
	 * Keeps the request-level marker in step with its texts: the oldest pending time, or none.
	 *
	 * @param int $request_id Request ID.
	 */
	public static function refresh( int $request_id ): void {
		if ( $request_id <= 0 ) {
			return;
		}
		$texts = self::pending_texts( $request_id );
		if ( array() === $texts ) {
			delete_post_meta( $request_id, self::REQUEST_META );
			return;
		}
		update_post_meta( $request_id, self::REQUEST_META, min( array_column( $texts, 'since' ) ) );
	}

	/**
	 * Emails the administrator, without any content, about requests whose check is late. Once per
	 * pending period.
	 *
	 * @return int Requests in the alert.
	 */
	public static function alert_late(): int {
		$late  = get_posts(
			array(
				'post_type'   => HelpRequestType::POST_TYPE,
				'post_status' => HelpRequestType::STATUSES,
				'numberposts' => 100,
			) + self::late_query()
		);
		$links = array();
		foreach ( $late as $post ) {
			$since = (int) get_post_meta( $post->ID, self::REQUEST_META, true );
			if ( (int) get_post_meta( $post->ID, self::ALERTED_META, true ) >= $since ) {
				continue;
			}
			update_post_meta( $post->ID, self::ALERTED_META, time() );
			$links[] = admin_url( 'post.php?post=' . $post->ID . '&action=edit' );
		}
		if ( array() !== $links ) {
			wp_mail(
				(string) get_option( 'admin_email' ),
				__( 'EuTeAjudo: privacy checks are late', 'euteajudo' ),
				sprintf(
					/* translators: %s: list of links to requests in the admin. */
					__( "These requests have waited more than 30 minutes for a privacy check, so the Agent cannot reply to them yet. Check whether the privacy Agent is running (Dashboard) or decide yourself in each request:\n\n%s", 'euteajudo' ),
					implode( "\n", $links )
				)
			);
		}
		return count( $links );
	}

	/**
	 * Query arguments for requests whose check waits for more than LATE_AFTER.
	 *
	 * @return array<string, mixed>
	 */
	public static function late_query(): array {
		return array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few requests wait at a time.
				array(
					'key'     => self::REQUEST_META,
					'value'   => time() - self::LATE_AFTER,
					'compare' => '<',
					'type'    => 'NUMERIC',
				),
			),
		);
	}

	/**
	 * Query arguments for requests with any pending check.
	 *
	 * @return array<string, mixed>
	 */
	public static function pending_query(): array {
		return array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few requests wait at a time.
				array(
					'key'     => self::REQUEST_META,
					'compare' => 'EXISTS',
				),
			),
		);
	}

	/**
	 * Records that a privacy Agent called the API.
	 *
	 * @param int $user_id Privacy Agent.
	 */
	public static function touch( int $user_id ): void {
		if ( (int) get_option( self::SEEN_OPTION, 0 ) < time() - 30 ) {
			update_option( self::SEEN_OPTION, time(), false );
			update_user_meta( $user_id, AgentWork::LAST_SEEN_META, time() );
		}
	}

	/**
	 * Short, plain reason for the history.
	 *
	 * @param mixed $reason Reason.
	 */
	private static function reason( mixed $reason ): string {
		return mb_substr( sanitize_text_field( is_scalar( $reason ) ? (string) $reason : '' ), 0, self::MAX_REASON );
	}

	/**
	 * Removes the holds and the pending mark of a text.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 */
	private static function clear( string $kind, int $id ): void {
		self::delete_meta( $kind, $id, self::HOLDS_META );
		self::delete_meta( $kind, $id, self::PENDING_META );
	}

	/**
	 * Meta of a text.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @param string $key  Key.
	 */
	private static function get_meta( string $kind, int $id, string $key ): mixed {
		return 'request' === $kind ? get_post_meta( $id, $key, true ) : get_comment_meta( $id, $key, true );
	}

	/**
	 * Sets meta of a text.
	 *
	 * @param string $kind  Kind.
	 * @param int    $id    Text ID.
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	private static function update_meta( string $kind, int $id, string $key, mixed $value ): void {
		if ( 'request' === $kind ) {
			update_post_meta( $id, $key, $value );
		} else {
			update_comment_meta( $id, $key, $value );
		}
	}

	/**
	 * Deletes meta of a text.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   Text ID.
	 * @param string $key  Key.
	 */
	private static function delete_meta( string $kind, int $id, string $key ): void {
		if ( 'request' === $kind ) {
			delete_post_meta( $id, $key );
		} else {
			delete_comment_meta( $id, $key );
		}
	}
}
