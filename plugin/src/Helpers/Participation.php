<?php
/**
 * Helpers in help requests.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Helpers;

use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\Lists;
use EuTeAjudo\HelpRequests\HelpRequestType as Type;
use EuTeAjudo\HelpRequests\MessageHistory;
use EuTeAjudo\HelpRequests\PrivacyChecks;

/**
 * How a Helper reaches a request (ADR 0011). The board lists open requests by Summary only; a
 * Helper may open one to read it before deciding (each opening is recorded), then join to reply.
 * The author decides whether new Helpers may still come in. Critical requests, requests without a
 * Summary yet and requests with a pending privacy check never reach the board.
 */
final class Participation {

	public const HELPER_META     = '_eta_helper';
	public const JOINED_META     = '_eta_helpers_joined';
	public const VIEWS_META      = '_eta_helper_views';
	public const CLOSED_META     = '_eta_closed_to_new';
	public const SEEN_PREFIX     = '_eta_helper_seen_';
	public const REMOVED_META    = '_eta_removed_helper';
	public const REMOVED_AT_META = '_eta_helpers_removed';

	private const CRITICAL        = 'critical';
	private const VIEW_LOG_WINDOW = HOUR_IN_SECONDS;

	/**
	 * Whether a user joined a request as Helper.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    User.
	 */
	public static function is_participant( int $request_id, int $user_id ): bool {
		return $user_id > 0 && in_array( $user_id, self::participants( $request_id ), true );
	}

	/**
	 * Helpers in a request.
	 *
	 * @param int $request_id Request ID.
	 * @return int[]
	 */
	public static function participants( int $request_id ): array {
		return array_values( array_unique( array_map( 'intval', get_post_meta( $request_id, self::HELPER_META, false ) ) ) );
	}

	/**
	 * When each Helper joined.
	 *
	 * @param int $request_id Request ID.
	 * @return array<int, int> Joined time by user ID.
	 */
	public static function joined( int $request_id ): array {
		$joined = get_post_meta( $request_id, self::JOINED_META, true );
		return is_array( $joined ) ? array_map( 'intval', $joined ) : array();
	}

	/**
	 * Whether new Helpers may come in (the author's choice).
	 *
	 * @param int $request_id Request ID.
	 */
	public static function open_to_new( int $request_id ): bool {
		return '' === (string) get_post_meta( $request_id, self::CLOSED_META, true );
	}

	/**
	 * Whether a Helper may open a request to decide, before joining.
	 *
	 * @param \WP_Post $request Request.
	 * @param int      $user_id User.
	 */
	public static function can_preview( \WP_Post $request, int $user_id ): bool {
		return HelperApplications::is_helper( $user_id )
			&& (int) $request->post_author !== $user_id
			&& ! self::is_removed( $request->ID, $user_id )
			&& Type::CLOSED !== $request->post_status
			&& self::on_board( $request );
	}

	/**
	 * Whether a request belongs on the board.
	 *
	 * @param \WP_Post $request Request.
	 */
	public static function on_board( \WP_Post $request ): bool {
		return self::open_to_new( $request->ID )
			&& '' !== $request->post_excerpt
			&& ! has_term( self::CRITICAL, Type::SEVERITY, $request )
			&& ! PrivacyChecks::request_pending( $request->ID );
	}

	/**
	 * Records that a Helper opened a request, at most once an hour per Helper.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function record_view( int $request_id, int $user_id ): void {
		$views = self::views( $request_id );
		foreach ( array_reverse( $views ) as $view ) {
			if ( $view['user'] === $user_id && $view['time'] > time() - self::VIEW_LOG_WINDOW ) {
				return;
			}
		}
		$views[] = array(
			'user' => $user_id,
			'time' => time(),
		);
		update_post_meta( $request_id, self::VIEWS_META, $views );
	}

	/**
	 * Openings of a request by Helpers, oldest first.
	 *
	 * @param int $request_id Request ID.
	 * @return list<array{user: int, time: int}>
	 */
	public static function views( int $request_id ): array {
		$views = get_post_meta( $request_id, self::VIEWS_META, true );
		return is_array( $views ) ? array_values( $views ) : array();
	}

	/**
	 * Joins a request.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 * @return true|\WP_Error Codes: not_allowed, closed_to_new.
	 */
	public static function join( int $request_id, int $user_id ): true|\WP_Error {
		$request = HelpRequests::get( $request_id );
		if ( null === $request ) {
			return new \WP_Error( 'not_allowed' );
		}
		if ( self::is_participant( $request_id, $user_id ) ) {
			return true;
		}
		if ( ! self::can_preview( $request, $user_id ) ) {
			return new \WP_Error( HelperApplications::is_helper( $user_id ) && ! self::open_to_new( $request_id ) ? 'closed_to_new' : 'not_allowed' );
		}
		add_post_meta( $request_id, self::HELPER_META, $user_id );
		$joined             = self::joined( $request_id );
		$joined[ $user_id ] = time();
		update_post_meta( $request_id, self::JOINED_META, $joined );
		self::mark_seen( $request_id, $user_id );
		return true;
	}

	/**
	 * Leaves a request. What the Helper wrote stays.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function leave( int $request_id, int $user_id ): void {
		delete_post_meta( $request_id, self::HELPER_META, $user_id );
		$joined = self::joined( $request_id );
		unset( $joined[ $user_id ] );
		update_post_meta( $request_id, self::JOINED_META, $joined );
	}

	/**
	 * Removes a Helper from a request (Afastamento), silently: they stop following it, cannot
	 * come back, and see it as closed, with only what was written before (glossary).
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function remove( int $request_id, int $user_id ): void {
		if ( self::is_removed( $request_id, $user_id ) ) {
			return;
		}
		self::leave( $request_id, $user_id );
		add_post_meta( $request_id, self::REMOVED_META, $user_id );
		$removed             = get_post_meta( $request_id, self::REMOVED_AT_META, true );
		$removed             = is_array( $removed ) ? $removed : array();
		$removed[ $user_id ] = time();
		update_post_meta( $request_id, self::REMOVED_AT_META, $removed );
	}

	/**
	 * Whether a Helper was removed from a request.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function is_removed( int $request_id, int $user_id ): bool {
		return $user_id > 0 && in_array( $user_id, array_map( 'intval', get_post_meta( $request_id, self::REMOVED_META, false ) ), true );
	}

	/**
	 * When a Helper was removed (0 if not).
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function removed_at( int $request_id, int $user_id ): int {
		$removed = get_post_meta( $request_id, self::REMOVED_AT_META, true );
		return is_array( $removed ) ? (int) ( $removed[ $user_id ] ?? 0 ) : 0;
	}

	/**
	 * Opens or closes a request to new Helpers. Only the author decides.
	 *
	 * @param int  $request_id Request ID.
	 * @param int  $user_id    Author.
	 * @param bool $open       Whether new Helpers may come in.
	 */
	public static function set_open_to_new( int $request_id, int $user_id, bool $open ): true|\WP_Error {
		$request = HelpRequests::get( $request_id );
		if ( null === $request || (int) $request->post_author !== $user_id ) {
			return new \WP_Error( 'not_allowed' );
		}
		if ( $open ) {
			delete_post_meta( $request_id, self::CLOSED_META );
		} else {
			update_post_meta( $request_id, self::CLOSED_META, time() );
		}
		return true;
	}

	/**
	 * Records that a Helper has just seen the conversation.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function mark_seen( int $request_id, int $user_id ): void {
		update_post_meta( $request_id, self::SEEN_PREFIX . $user_id, time() );
	}

	/**
	 * When a Helper last saw the conversation (0 if never).
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function seen_at( int $request_id, int $user_id ): int {
		return (int) get_post_meta( $request_id, self::SEEN_PREFIX . $user_id, true );
	}

	/**
	 * Whether someone else wrote after the Helper's last visit.
	 *
	 * @param int $request_id Request ID.
	 * @param int $user_id    Helper.
	 */
	public static function has_unseen( int $request_id, int $user_id ): bool {
		$replies = get_comments(
			array(
				'post_id'        => $request_id,
				'type'           => Type::REPLY,
				'author__not_in' => array( $user_id ),
				'meta_query'     => MessageHistory::not_deleted_clause(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few replies per request.
				'orderby'        => 'comment_date_gmt',
				'order'          => 'DESC',
				'number'         => 1,
			)
		);
		if ( ! is_array( $replies ) || ! isset( $replies[0] ) || ! $replies[0] instanceof \WP_Comment ) {
			return false;
		}
		return (int) strtotime( $replies[0]->comment_date_gmt . ' UTC' ) > self::seen_at( $request_id, $user_id );
	}

	/**
	 * Requests on the board for a Helper: open, not theirs, not joined yet. Oldest first, so the
	 * ones waiting longest are seen first.
	 *
	 * @param int                  $user_id Helper.
	 * @param array<string, mixed> $filters busca (in the Summary), categoria (a slug, or "mine"
	 *                                      for the subjects chosen when applying), sem_ajudador, pagina.
	 * @return array{items: \WP_Post[], pages: int, total: int}
	 */
	public static function board( int $user_id, array $filters = array() ): array {
		$meta = array(
			array(
				'key'     => AgentWork::MAIN_CATEGORY_META,
				'compare' => 'EXISTS',
			),
			array(
				'key'     => self::CLOSED_META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => PrivacyChecks::REQUEST_META,
				'compare' => 'NOT EXISTS',
			),
		);
		if ( ! empty( $filters['sem_ajudador'] ) ) {
			$meta[] = array(
				'key'     => self::HELPER_META,
				'compare' => 'NOT EXISTS',
			);
		}
		$categories = self::categories_for( $user_id, (string) ( $filters['categoria'] ?? '' ) );
		if ( array() !== $categories ) {
			$meta[] = array(
				'key'     => AgentWork::MAIN_CATEGORY_META,
				'value'   => $categories,
				'compare' => 'IN',
			);
		}
		$result          = Lists::page(
			array(
				'post_type'      => Type::POST_TYPE,
				'post_status'    => AgentWork::OPEN_STATUSES,
				'author__not_in' => array( $user_id ),
				'post__not_in'   => array_merge( self::joined_ids( $user_id ), self::removed_ids( $user_id ) ),
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Indexed keys, paged.
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Paged.
					array(
						'taxonomy' => Type::SEVERITY,
						'field'    => 'slug',
						'terms'    => array( self::CRITICAL ),
						'operator' => 'NOT IN',
					),
				),
			) + Lists::search( (string) ( $filters['busca'] ?? '' ), 'post_excerpt' ),
			(int) ( $filters['pagina'] ?? 1 )
		);
		$result['items'] = array_values( array_filter( $result['items'], static fn ( \WP_Post $post ): bool => '' !== $post->post_excerpt ) );
		return $result;
	}

	/**
	 * Requests a Helper joined, most recently active first.
	 *
	 * @param int                  $user_id Helper.
	 * @param array<string, mixed> $filters busca (in the title), situacao (nova, abertas, encerrado), pagina.
	 * @return array{items: \WP_Post[], pages: int, total: int}
	 */
	public static function following( int $user_id, array $filters = array() ): array {
		$joined  = self::joined_ids( $user_id );
		$removed = self::removed_ids( $user_id );
		if ( array() === $joined && array() === $removed ) {
			return array(
				'items' => array(),
				'pages' => 0,
				'total' => 0,
			);
		}
		$situation = (string) ( $filters['situacao'] ?? '' );
		$open_only = in_array( $situation, array( 'abertas', 'nova' ), true );
		$ids       = $open_only ? $joined : array_merge( $joined, $removed );
		if ( array() === $ids ) {
			return array(
				'items' => array(),
				'pages' => 0,
				'total' => 0,
			);
		}
		$args = array(
			'post_type'   => Type::POST_TYPE,
			'post_status' => $open_only ? AgentWork::OPEN_STATUSES : Type::STATUSES,
			'post__in'    => $ids,
			'orderby'     => 'modified',
			'order'       => 'DESC',
		) + Lists::search( (string) ( $filters['busca'] ?? '' ), 'post_title' );
		$page = (int) ( $filters['pagina'] ?? 1 );
		if ( 'nova' === $situation ) {
			return Lists::slice( array_filter( Lists::all( $args ), static fn ( \WP_Post $post ): bool => self::has_unseen( $post->ID, $user_id ) ), $page );
		}
		if ( 'encerrado' === $situation ) {
			// A request the Helper was removed from looks closed to them.
			return Lists::slice( array_filter( Lists::all( $args ), static fn ( \WP_Post $post ): bool => self::looks_closed( $post, $user_id ) ), $page );
		}
		return Lists::page( $args, $page );
	}

	/**
	 * Whether a request is closed for this Helper: really closed, or they were removed.
	 *
	 * @param \WP_Post $request Request.
	 * @param int      $user_id Helper.
	 */
	public static function looks_closed( \WP_Post $request, int $user_id ): bool {
		return Type::CLOSED === $request->post_status || self::is_removed( $request->ID, $user_id );
	}

	/**
	 * Category slugs for a board filter: one slug, or "mine" for the subjects the Helper chose
	 * when applying.
	 *
	 * @param int    $user_id Helper.
	 * @param string $filter  Filter value.
	 * @return string[]
	 */
	public static function categories_for( int $user_id, string $filter ): array {
		if ( 'meus' !== $filter ) {
			return '' === $filter ? array() : array( $filter );
		}
		foreach ( HelperApplications::all_for( $user_id ) as $application ) {
			if ( HelperApplications::APPROVED === HelperApplications::decision( $application->ID ) ) {
				$chosen = HelperApplications::answers( $application->ID )['categories'] ?? array();
				return is_array( $chosen ) ? array_values( array_map( 'strval', $chosen ) ) : array();
			}
		}
		return array();
	}

	/**
	 * IDs of requests a Helper joined.
	 *
	 * @param int $user_id Helper.
	 * @return int[]
	 */
	public static function joined_ids( int $user_id ): array {
		return self::ids_with( self::HELPER_META, $user_id );
	}

	/**
	 * IDs of requests a Helper was removed from.
	 *
	 * @param int $user_id Helper.
	 * @return int[]
	 */
	public static function removed_ids( int $user_id ): array {
		return self::ids_with( self::REMOVED_META, $user_id );
	}

	/**
	 * Requests that have a user ID under a meta key.
	 *
	 * @param string $key     Meta key.
	 * @param int    $user_id User.
	 * @return int[]
	 */
	private static function ids_with( string $key, int $user_id ): array {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One indexed lookup; meta queries cannot select by value across posts more simply.
			$wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", $key, (string) $user_id )
		);
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}
}
