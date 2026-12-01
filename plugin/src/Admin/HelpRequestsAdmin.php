<?php
/**
 * Help requests in wp-admin.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Admin;

use EuTeAjudo\Accounts\Aliases;
use EuTeAjudo\Agents\AgentAliases;
use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType as Type;
use EuTeAjudo\HelpRequests\MessageHistory;
use EuTeAjudo\HelpRequests\PrivacyChecks;
use EuTeAjudo\HelpRequests\Reports;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\Schedules;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\Helpers\Discomforts;
use EuTeAjudo\Helpers\Participation;

/**
 * The native list and edit screens, adjusted: alias instead of author, triage filters, the
 * conversation with a reply form, and a status the editor cannot change by accident.
 */
final class HelpRequestsAdmin {

	public const ALIAS_USED_META = '_eta_alias_used';
	public const REPLY_ACTION    = 'eta_admin_reply';
	public const PRIVACY_ACTION  = 'eta_admin_privacy';
	public const CARE_ACTION     = 'eta_admin_care';

	/**
	 * Result of the reply sent with the last save, for the redirect.
	 *
	 * @var string
	 */
	private static string $reply_result = '';

	/**
	 * Result of the privacy check finished with the last save, for the redirect.
	 *
	 * @var string
	 */
	private static string $privacy_result = '';

	/**
	 * Hooks the screens.
	 */
	public static function register(): void {
		add_filter( 'wp_insert_post_data', array( self::class, 'keep_status' ), 10, 2 );
		add_filter( 'manage_' . Type::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Type::POST_TYPE . '_posts_custom_column', array( self::class, 'column_value' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filters' ) );
		add_action( 'pre_get_posts', array( self::class, 'apply_filters' ) );
		add_action( 'add_meta_boxes_' . Type::POST_TYPE, array( self::class, 'boxes' ) );
		add_action( 'save_post_' . Type::POST_TYPE, array( self::class, 'reply_on_save' ), 20 );
		add_action( 'save_post_' . Type::POST_TYPE, array( self::class, 'privacy_on_save' ), 20 );
		add_action( 'save_post_' . Type::POST_TYPE, array( self::class, 'care_on_save' ), 20 );
		add_filter( 'redirect_post_location', array( self::class, 'redirect_with_result' ) );
		add_filter( 'post_updated_messages', array( self::class, 'messages' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Saving in the editor never changes the status; only the flow does (ADR 0003).
	 *
	 * @param array<string, mixed> $data    Post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function keep_status( array $data, array $postarr ): array {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( Type::POST_TYPE !== ( $data['post_type'] ?? '' ) || $id <= 0 ) {
			return $data;
		}
		$current = get_post_status( $id );
		if ( is_string( $current ) && in_array( $current, Type::STATUSES, true ) && ! in_array( $data['post_status'] ?? '', array_merge( Type::STATUSES, array( 'trash' ) ), true ) ) {
			$data['post_status'] = $current;
		}
		return $data;
	}

	/**
	 * Replies from an administrator, with their own alias or with the request's Agent alias.
	 * The real author is always the administrator's account (user_id).
	 *
	 * @param int    $request_id Request ID.
	 * @param int    $user_id    Administrator.
	 * @param string $text       Reply text.
	 * @param bool   $as_agent   Whether to use the Agent alias of the request.
	 * @return int|\WP_Error Reply ID or error.
	 */
	public static function reply( int $request_id, int $user_id, string $text, bool $as_agent ): int|\WP_Error {
		if ( ! user_can( $user_id, 'edit_others_eta_help_requests' ) ) {
			return new \WP_Error( 'not_allowed' );
		}
		$id = Replies::add( $request_id, $user_id, $text, $as_agent ? AgentAliases::for_request( $request_id ) : null );
		if ( ! is_wp_error( $id ) ) {
			update_comment_meta( $id, self::ALIAS_USED_META, $as_agent ? 'agent' : 'own' );
		}
		return $id;
	}

	/**
	 * Query arguments for the "situation" filter.
	 *
	 * @param string $situation late or failed.
	 * @return array<string, mixed>
	 */
	public static function situation_query( string $situation ): array {
		return match ( $situation ) {
			'late'   => Schedules::late_query(),
			'privacy' => PrivacyChecks::pending_query(),
			'reports' => array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few reported requests.
					array(
						'key'     => Reports::REPORTED_META,
						'compare' => 'EXISTS',
					),
				),
			),
			'failed' => array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few open requests.
					array(
						'key'     => AgentWork::FAILURES_META,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			),
			default  => array(),
		};
	}

	/**
	 * List columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		unset( $columns['author'], $columns['comments'], $columns['date'] );
		$columns['eta_author']   = __( 'Author', 'euteajudo' );
		$columns['eta_status']   = __( 'Status', 'euteajudo' );
		$columns['eta_activity'] = __( 'Author last wrote', 'euteajudo' );
		$columns['eta_replies']  = __( 'Replies', 'euteajudo' );
		return $columns;
	}

	/**
	 * Column values.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Request ID.
	 */
	public static function column_value( string $column, int $post_id ): void {
		$post = HelpRequests::get( $post_id );
		if ( null === $post ) {
			return;
		}
		switch ( $column ) {
			case 'eta_author':
				echo esc_html( Aliases::label( Aliases::number_of( (int) $post->post_author ) ) );
				break;
			case 'eta_status':
				$status = get_post_status_object( $post->post_status );
				echo esc_html( $status ? (string) $status->label : $post->post_status );
				if ( PrivacyChecks::request_pending( $post_id ) ) {
					echo '<br><strong>' . esc_html__( 'Privacy check pending', 'euteajudo' ) . '</strong>';
				}
				if ( Reports::unseen( $post_id ) ) {
					echo '<br><strong>' . esc_html__( 'New report', 'euteajudo' ) . '</strong>';
				}
				$failures = AgentWork::failures( $post_id );
				if ( $failures > 0 ) {
					/* translators: %d: number of failed verifications. */
					echo '<br><strong>' . esc_html( sprintf( _n( '%d failed verification', '%d failed verifications', $failures, 'euteajudo' ), $failures ) ) . '</strong>';
				}
				break;
			case 'eta_activity':
				$active = (int) get_post_meta( $post_id, HelpRequests::AUTHOR_ACTIVE_META, true );
				echo esc_html( $active > 0 ? View::date_time( gmdate( 'Y-m-d H:i:s', $active ) ) : '' );
				break;
			case 'eta_replies':
				echo (int) get_comments_number( $post_id );
				break;
		}
	}

	/**
	 * Filter dropdowns above the list.
	 *
	 * @param string $post_type Post type of the screen.
	 */
	public static function filters( string $post_type ): void {
		if ( Type::POST_TYPE !== $post_type ) {
			return;
		}
		foreach ( array(
			Type::SEVERITY => __( 'All severities', 'euteajudo' ),
			Type::CATEGORY => __( 'All categories', 'euteajudo' ),
		) as $taxonomy => $all ) {
			wp_dropdown_categories(
				array(
					'taxonomy'        => $taxonomy,
					'name'            => $taxonomy,
					'value_field'     => 'slug',
					'show_option_all' => $all,
					'selected'        => self::param( $taxonomy ),
					'hide_empty'      => false,
					'hide_if_empty'   => false,
				)
			);
		}
		$current = self::param( 'eta_situation' );
		echo '<select name="eta_situation"><option value="">' . esc_html__( 'Any situation', 'euteajudo' ) . '</option>';
		foreach ( array(
			'late'    => __( 'No Agent reply for 24h', 'euteajudo' ),
			'failed'  => __( 'Failed verification', 'euteajudo' ),
			'privacy' => __( 'Privacy check pending', 'euteajudo' ),
			'reports' => __( 'With reports', 'euteajudo' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Applies the filters to the admin list query.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function apply_filters( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Type::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		$tax = array();
		foreach ( array( Type::SEVERITY, Type::CATEGORY ) as $taxonomy ) {
			$slug = self::param( $taxonomy );
			if ( '' !== $slug && '0' !== $slug ) {
				$tax[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $slug,
				);
			}
		}
		if ( array() !== $tax ) {
			$query->set( 'tax_query', $tax );
		}
		foreach ( self::situation_query( self::param( 'eta_situation' ) ) as $key => $value ) {
			$query->set( $key, $value );
		}
	}

	/**
	 * Edit screen boxes: status, conversation with reply form; the native boxes that would
	 * bypass the flow are removed.
	 *
	 * @param \WP_Post $post Request.
	 */
	public static function boxes( \WP_Post $post ): void {
		foreach ( array( 'commentsdiv', 'commentstatusdiv', 'authordiv', 'slugdiv', 'postexcerpt', 'submitdiv' ) as $box ) {
			remove_meta_box( $box, Type::POST_TYPE, 'normal' );
			remove_meta_box( $box, Type::POST_TYPE, 'side' );
		}
		add_meta_box( 'eta-request-status', __( 'Request', 'euteajudo' ), array( self::class, 'status_box' ), Type::POST_TYPE, 'side', 'high' );
		add_meta_box( 'eta-request-summary', __( 'Summary (not shown to the author)', 'euteajudo' ), 'post_excerpt_meta_box', Type::POST_TYPE, 'normal', 'high' );
		if ( PrivacyChecks::request_pending( $post->ID ) ) {
			add_meta_box( 'eta-request-privacy', __( 'Privacy check', 'euteajudo' ), array( self::class, 'privacy_box' ), Type::POST_TYPE, 'normal', 'high' );
		}
		add_meta_box( 'eta-request-conversation', __( 'Conversation', 'euteajudo' ), array( self::class, 'conversation_box' ), Type::POST_TYPE, 'normal', 'default' );
	}

	/**
	 * Status box with the save button.
	 *
	 * @param \WP_Post $post Request.
	 */
	public static function status_box( \WP_Post $post ): void {
		$status = get_post_status_object( $post->post_status );
		$rows   = array(
			__( 'Status', 'euteajudo' )               => $status ? (string) $status->label : $post->post_status,
			__( 'Author', 'euteajudo' )               => Aliases::label( Aliases::number_of( (int) $post->post_author ) ),
			__( 'Agent alias', 'euteajudo' )          => AgentAliases::label_for_request( $post->ID ),
			__( 'Written on', 'euteajudo' )           => View::date_time( $post->post_date_gmt ),
			__( 'Failed verifications', 'euteajudo' ) => (string) AgentWork::failures( $post->ID ),
		);
		$reason = (string) get_post_meta( $post->ID, HelpRequests::CLOSED_REASON_META, true );
		if ( '' !== $reason ) {
			$rows[ __( 'Closed by', 'euteajudo' ) ] = get_post_meta( $post->ID, HelpRequests::CLOSED_BY_META, true ) . ' (' . $reason . ')';
		}
		echo '<dl class="eta-admin-facts">';
		foreach ( $rows as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl>';
		self::helpers_facts( $post->ID );
		echo self::versions( MessageHistory::request_versions( $post->ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in versions().
		echo '<p class="description">' . esc_html__( 'The status changes with the conversation. Saving keeps the status and records the edit.', 'euteajudo' ) . '</p>';
		submit_button( __( 'Save changes', 'euteajudo' ), 'primary', 'save', false );
	}

	/**
	 * Conversation box: every reply with who really wrote it, and the reply form.
	 *
	 * @param \WP_Post $post Request.
	 */
	public static function conversation_box( \WP_Post $post ): void {
		foreach ( View::replies( $post->ID ) as $reply ) {
			$writer = get_userdata( (int) $reply->user_id );
			$real   = $writer ? $writer->display_name : '?';
			$by     = (int) $reply->user_id === (int) $post->post_author ? __( 'author', 'euteajudo' ) : ( $real === $reply->comment_author ? '' : $real );
			echo '<div class="eta-admin-reply" style="border-left:3px solid #c3c4c7;padding:4px 12px;margin:12px 0">';
			echo '<p><strong>' . esc_html( $reply->comment_author ) . '</strong>' . ( '' !== $by ? ' <span class="description">(' . esc_html( $by ) . ')</span>' : '' ) . ' · ' . esc_html( View::date_time( $reply->comment_date_gmt ) );
			if ( Replies::is_thanked( (int) $reply->comment_ID ) ) {
				echo ' · ' . esc_html__( 'marked "this helped me"', 'euteajudo' );
			}
			echo ' · <a href="' . esc_url( admin_url( 'comment.php?action=editcomment&c=' . (int) $reply->comment_ID ) ) . '">' . esc_html__( 'Edit', 'euteajudo' ) . '</a></p>';
			$deleted_at = MessageHistory::deleted_at( (int) $reply->comment_ID );
			if ( $deleted_at > 0 ) {
				$deleter = get_userdata( (int) get_comment_meta( (int) $reply->comment_ID, MessageHistory::DELETED_BY_META, true ) );
				/* translators: 1: who deleted, 2: date and time. */
				echo '<p><em>' . esc_html( sprintf( __( 'Deleted by %1$s on %2$s. The text is in the history below.', 'euteajudo' ), $deleter ? $deleter->display_name : '?', View::numeric_date_time( $deleted_at ) ) ) . '</em></p>';
			} else {
				echo View::paragraphs( $reply->comment_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View.
			}
			echo self::care_notes( 'reply', (int) $reply->comment_ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in care_notes().
			echo self::versions( MessageHistory::reply_versions( (int) $reply->comment_ID ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in versions().
			echo '</div>';
		}
		if ( Type::CLOSED === $post->post_status ) {
			echo '<p>' . esc_html__( 'This request is closed. Only the author can reopen it.', 'euteajudo' ) . '</p>';
			return;
		}
		$own = Aliases::label( Aliases::number_of( get_current_user_id() ) );
		wp_nonce_field( self::REPLY_ACTION, '_eta_admin_reply_nonce' );
		echo '<p><label for="eta-admin-reply-text"><strong>' . esc_html__( 'Reply', 'euteajudo' ) . '</strong></label></p>';
		echo '<textarea id="eta-admin-reply-text" name="eta_reply_text" rows="5" class="large-text"></textarea>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Reply as', 'euteajudo' ) . '</legend>';
		/* translators: %s: administrator's alias. */
		echo '<label><input type="radio" name="eta_reply_as" value="own" checked> ' . esc_html( sprintf( __( 'Reply as %s (you)', 'euteajudo' ), $own ) ) . '</label><br>';
		/* translators: %s: Agent alias of this request. */
		echo '<label><input type="radio" name="eta_reply_as" value="agent"> ' . esc_html( sprintf( __( 'Reply as %s (Agent alias in this request)', 'euteajudo' ), AgentAliases::label_for_request( $post->ID ) ) ) . '</label>';
		echo '</fieldset>';
		echo '<p><button type="submit" name="eta_send_reply" value="1" class="button button-primary">' . esc_html__( 'Send reply', 'euteajudo' ) . '</button></p>';
	}

	/**
	 * Sends the reply typed in the conversation box when the editor is saved with the
	 * "Send reply" button. The post form is the only form on the screen, so the reply travels
	 * with it to post.php.
	 *
	 * @param int $post_id Request ID.
	 */
	public static function reply_on_save( int $post_id ): void {
		if ( ! isset( $_POST['eta_send_reply'], $_POST['_eta_admin_reply_nonce'] ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		unset( $_POST['eta_send_reply'] ); // The reply changes the status, which saves the post again.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_eta_admin_reply_nonce'] ) ), self::REPLY_ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) {
			self::$reply_result = 'not_allowed';
			return;
		}
		$text               = isset( $_POST['eta_reply_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['eta_reply_text'] ) ) : '';
		$as_agent           = isset( $_POST['eta_reply_as'] ) && 'agent' === $_POST['eta_reply_as'];
		$result             = self::reply( $post_id, get_current_user_id(), $text, $as_agent );
		self::$reply_result = is_wp_error( $result ) ? (string) $result->get_error_code() : 'ok';
	}

	/**
	 * Texts of the request waiting for a privacy check, each held passage with its original and
	 * a choice, and a button to finish the check yourself (ADR 0010).
	 *
	 * @param \WP_Post $post Request.
	 */
	public static function privacy_box( \WP_Post $post ): void {
		wp_nonce_field( self::PRIVACY_ACTION, '_eta_admin_privacy_nonce' );
		echo '<p>' . esc_html__( 'The Agent cannot reply until these texts are checked. The privacy Agent usually does it; you can decide here if it is late. Removed passages stay in the history.', 'euteajudo' ) . '</p>';
		foreach ( PrivacyChecks::pending_texts( $post->ID ) as $text ) {
			$key   = $text['kind'] . ':' . $text['id'];
			$label = 'request' === $text['kind'] ? __( 'Request text', 'euteajudo' ) : self::reply_label( $text['id'] );
			echo '<div style="border-left:3px solid #dba617;padding:4px 12px;margin:12px 0">';
			/* translators: 1: which text, 2: date and time. */
			echo '<p><strong>' . esc_html( sprintf( __( '%1$s, waiting since %2$s', 'euteajudo' ), $label, View::numeric_date_time( $text['since'] ) ) ) . '</strong></p>';
			$holds = PrivacyChecks::holds_in_context( $text['kind'], $text['id'] );
			if ( array() === $holds ) {
				echo '<p class="description">' . esc_html__( 'Nothing was held: the privacy Agent reads the whole text looking for names or addresses.', 'euteajudo' ) . '</p>';
			}
			foreach ( $holds as $hold ) {
				$field = 'eta_privacy[' . $key . '][' . $hold['id'] . ']';
				echo '<p>…' . esc_html( $hold['before'] ) . '<mark>' . esc_html( $hold['original'] ) . '</mark>' . esc_html( $hold['after'] ) . '…</p>';
				echo '<p><label><input type="radio" name="' . esc_attr( $field ) . '" value="' . esc_attr( PrivacyChecks::PERSONAL ) . '" checked> ' . esc_html__( 'Personal data: remove', 'euteajudo' ) . '</label> &nbsp; ';
				echo '<label><input type="radio" name="' . esc_attr( $field ) . '" value="' . esc_attr( PrivacyChecks::SAFE ) . '"> ' . esc_html__( 'Not personal data: put back', 'euteajudo' ) . '</label></p>';
			}
			echo '<p><button type="submit" name="eta_privacy_complete" value="' . esc_attr( $key ) . '" class="button">' . esc_html__( 'Finish this check', 'euteajudo' ) . '</button></p>';
			echo '</div>';
		}
	}

	/**
	 * Finishes the privacy check chosen with the "Finish this check" button.
	 *
	 * @param int $post_id Request ID.
	 */
	public static function privacy_on_save( int $post_id ): void {
		if ( ! isset( $_POST['eta_privacy_complete'], $_POST['_eta_admin_privacy_nonce'] ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$target = sanitize_text_field( wp_unslash( $_POST['eta_privacy_complete'] ) );
		unset( $_POST['eta_privacy_complete'] ); // Finishing may save the post again.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_eta_admin_privacy_nonce'] ) ), self::PRIVACY_ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) {
			self::$privacy_result = 'error';
			return;
		}
		[ $kind, $id ] = array_pad( explode( ':', $target, 2 ), 2, '' );
		$id            = (int) $id;
		if ( ! in_array( $kind, PrivacyChecks::KINDS, true ) || PrivacyChecks::request_of( $kind, $id ) !== $post_id ) {
			self::$privacy_result = 'error';
			return;
		}
		$chosen   = isset( $_POST['eta_privacy'][ $target ] ) && is_array( $_POST['eta_privacy'][ $target ] ) ? map_deep( wp_unslash( $_POST['eta_privacy'][ $target ] ), 'sanitize_text_field' ) : array();
		$verdicts = array();
		foreach ( PrivacyChecks::holds( $kind, $id ) as $hold ) {
			$verdicts[ $hold['id'] ] = array( 'verdict' => PrivacyChecks::SAFE === ( $chosen[ $hold['id'] ] ?? '' ) ? PrivacyChecks::SAFE : PrivacyChecks::PERSONAL );
		}
		$result               = PrivacyChecks::complete( $kind, $id, get_current_user_id(), $verdicts, array(), null );
		self::$privacy_result = is_wp_error( $result ) ? 'error' : 'ok';
	}

	/**
	 * "Reply by Friend 123 on ..." for the privacy box.
	 *
	 * @param int $reply_id Reply ID.
	 */
	private static function reply_label( int $reply_id ): string {
		$reply = get_comment( $reply_id );
		/* translators: %s: alias of who wrote the reply. */
		return $reply instanceof \WP_Comment ? sprintf( __( 'Reply by %s', 'euteajudo' ), $reply->comment_author ) : __( 'Reply', 'euteajudo' );
	}

	/**
	 * Carries the reply result to the edit screen after saving.
	 *
	 * @param string $location Redirect URL.
	 */
	public static function redirect_with_result( string $location ): string {
		if ( '' !== self::$privacy_result ) {
			$location = add_query_arg( 'eta_privacy', self::$privacy_result, $location );
		}
		return '' === self::$reply_result ? $location : add_query_arg( 'eta_replied', self::$reply_result, $location );
	}

	/**
	 * Save messages for requests.
	 *
	 * @param array<string, array<int, string|false>> $messages Messages per post type.
	 * @return array<string, array<int, string|false>>
	 */
	public static function messages( array $messages ): array {
		$saved                          = __( 'Help request saved.', 'euteajudo' );
		$messages[ Type::POST_TYPE ]    = array_fill( 0, 11, $saved );
		$messages[ Type::POST_TYPE ][0] = '';
		return $messages;
	}

	/**
	 * Result notice after a reply.
	 */
	public static function notice(): void {
		$privacy = self::param( 'eta_privacy' );
		if ( '' !== $privacy ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( 'ok' === $privacy ? 'success' : 'error' ),
				esc_html( 'ok' === $privacy ? __( 'Privacy check finished. The Agent can reply now, if nothing else is waiting.', 'euteajudo' ) : __( 'The privacy check was not finished. The text may have changed; open the request again.', 'euteajudo' ) )
			);
		}
		$result = self::param( 'eta_replied' );
		if ( '' === $result ) {
			return;
		}
		$ok = 'ok' === $result;
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $ok ? 'success' : 'error' ),
			esc_html( $ok ? __( 'Reply sent.', 'euteajudo' ) : __( 'The reply was not sent. Check that it is not empty and that the request is open.', 'euteajudo' ) )
		);
	}

	/**
	 * Earlier versions of a text, oldest first, each with who replaced or deleted it and when.
	 * Only administrators reach this screen (ADR 0009).
	 *
	 * @param array<int, array<string, mixed>> $versions Versions from MessageHistory.
	 */
	private static function versions( array $versions ): string {
		if ( array() === $versions ) {
			return '';
		}
		$items = '';
		foreach ( $versions as $version ) {
			$who  = get_userdata( (int) ( $version['user'] ?? 0 ) );
			$name = $who ? $who->display_name : '?';
			$when = View::numeric_date_time( (int) ( $version['time'] ?? 0 ) );
			$line = match ( $version['action'] ?? '' ) {
				/* translators: 1: who deleted, 2: date and time. */
				MessageHistory::DELETED => sprintf( __( 'Deleted by %1$s on %2$s', 'euteajudo' ), $name, $when ),
				/* translators: 1: who checked, 2: date and time. */
				MessageHistory::PRIVACY => sprintf( __( 'Privacy check by %1$s on %2$s', 'euteajudo' ), $name, $when ),
				/* translators: 1: who edited, 2: date and time. */
				default                 => sprintf( __( 'Replaced by %1$s on %2$s', 'euteajudo' ), $name, $when ),
			};
			$title  = isset( $version['title'] ) ? '<p><strong>' . esc_html( (string) $version['title'] ) . '</strong></p>' : '';
			$items .= '<li><p class="description">' . esc_html( $line ) . '</p>' . $title . View::paragraphs( (string) ( $version['content'] ?? '' ) ) . self::version_details( $version ) . '</li>';
		}
		/* translators: %d: number of earlier versions. */
		$summary = sprintf( _n( 'History: %d earlier version', 'History: %d earlier versions', count( $versions ), 'euteajudo' ), count( $versions ) );
		return '<details class="eta-admin-history"><summary>' . esc_html( $summary ) . '</summary><ol>' . $items . '</ol></details>';
	}

	/**
	 * Privacy facts kept with a version: passages that were being checked, and verdicts.
	 *
	 * @param array<string, mixed> $version Version.
	 */
	private static function version_details( array $version ): string {
		$out  = '';
		$held = is_array( $version['held'] ?? null ) ? array_map( 'strval', $version['held'] ) : array();
		if ( array() !== $held ) {
			/* translators: %s: passages, separated by commas. */
			$out .= '<p class="description">' . esc_html( sprintf( __( 'Being checked in this version: %s', 'euteajudo' ), implode( ', ', $held ) ) ) . '</p>';
		}
		$checked = is_array( $version['privacy'] ?? null ) ? $version['privacy'] : array();
		if ( array() !== $checked ) {
			$out .= '<ul>';
			foreach ( $checked as $item ) {
				$item    = is_array( $item ) ? $item : array();
				$verdict = PrivacyChecks::SAFE === ( $item['verdict'] ?? '' ) ? __( 'not personal, put back', 'euteajudo' ) : __( 'personal, removed', 'euteajudo' );
				$reason  = (string) ( $item['reason'] ?? '' );
				$out    .= '<li>"' . esc_html( (string) ( $item['original'] ?? '' ) ) . '": ' . esc_html( $verdict . ( '' !== $reason ? ' (' . $reason . ')' : '' ) ) . '</li>';
			}
			$out .= '</ul>';
		}
		return $out;
	}

	/**
	 * Helpers in the request and every opening by a Helper who was deciding (ADR 0011).
	 *
	 * @param int $request_id Request ID.
	 */
	private static function helpers_facts( int $request_id ): void {
		$name   = static fn ( int $user_id ): string => Aliases::label( Aliases::number_of( $user_id ) );
		$joined = Participation::joined( $request_id );
		wp_nonce_field( self::CARE_ACTION, '_eta_admin_care_nonce' );
		echo '<p><strong>' . esc_html__( 'Helpers', 'euteajudo' ) . ':</strong>';
		if ( array() === $joined ) {
			echo ' ' . esc_html__( 'none', 'euteajudo' );
		}
		echo '</p>';
		if ( array() !== $joined ) {
			echo '<ul>';
			foreach ( $joined as $user_id => $time ) {
				/* translators: %d: number of discomforts. */
				$marks = sprintf( _n( '%d discomfort', '%d discomforts', Discomforts::count( $user_id ), 'euteajudo' ), Discomforts::count( $user_id ) );
				echo '<li>' . esc_html( $name( $user_id ) . ', ' . View::numeric_date_time( $time ) . ' · ' . $marks ) . ' <button type="submit" name="eta_remove_helper" value="' . (int) $user_id . '" class="button-link">' . esc_html__( 'Remove from this request', 'euteajudo' ) . '</button></li>';
			}
			echo '</ul>';
		}
		$removed = get_post_meta( $request_id, Participation::REMOVED_AT_META, true );
		if ( is_array( $removed ) && array() !== $removed ) {
			echo '<p class="description">' . esc_html__( 'Removed', 'euteajudo' ) . ': ' . esc_html( implode( ', ', array_map( static fn ( $user_id, $time ): string => $name( (int) $user_id ) . ' (' . View::numeric_date_time( (int) $time ) . ')', array_keys( $removed ), $removed ) ) ) . '</p>';
		}
		if ( ! Participation::open_to_new( $request_id ) ) {
			echo '<p class="description">' . esc_html__( 'The author closed it to new Helpers.', 'euteajudo' ) . '</p>';
		}
		$views = Participation::views( $request_id );
		if ( array() !== $views ) {
			/* translators: %d: number of openings. */
			echo '<details><summary>' . esc_html( sprintf( _n( 'Opened %d time by Helpers deciding', 'Opened %d times by Helpers deciding', count( $views ), 'euteajudo' ), count( $views ) ) ) . '</summary><ul>';
			foreach ( $views as $view ) {
				echo '<li>' . esc_html( $name( $view['user'] ) . ', ' . View::numeric_date_time( $view['time'] ) ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo self::care_notes( 'request', $request_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in care_notes().
		if ( Reports::unseen( $request_id ) ) {
			echo '<p><button type="submit" name="eta_reports_seen" value="1" class="button">' . esc_html__( 'Mark reports as seen', 'euteajudo' ) . '</button></p>';
		}
	}

	/**
	 * Discomfort mark and reports on a message, for the panel.
	 *
	 * @param string $kind "request" or "reply".
	 * @param int    $id   Message ID.
	 */
	private static function care_notes( string $kind, int $id ): string {
		$name = static fn ( int $user_id ): string => Aliases::label( Aliases::number_of( $user_id ) );
		$html = '';
		$mark = 'reply' === $kind ? Discomforts::mark_of( $id ) : null;
		if ( null !== $mark ) {
			$html .= '<p><strong>' . esc_html(
				$mark['removed']
					/* translators: 1: date and time. */
					? sprintf( __( 'Discomfort marked by the author on %s; the Helper was removed from the request.', 'euteajudo' ), View::numeric_date_time( $mark['time'] ) )
					/* translators: 1: date and time. */
					: sprintf( __( 'Discomfort marked by the author on %s.', 'euteajudo' ), View::numeric_date_time( $mark['time'] ) )
			) . '</strong></p>';
		}
		$labels = Reports::reason_labels();
		foreach ( Reports::of( $kind, $id ) as $report ) {
			/* translators: 1: who reported, 2: date and time, 3: reason. */
			$line  = sprintf( __( 'Reported by %1$s on %2$s: %3$s', 'euteajudo' ), $name( (int) $report['by'] ), View::numeric_date_time( (int) $report['time'] ), $labels[ $report['reason'] ] ?? $report['reason'] );
			$html .= '<p><strong>' . esc_html( $line ) . '</strong>' . ( '' !== $report['note'] ? '<br>' . esc_html( $report['note'] ) : '' ) . '</p>';
		}
		return $html;
	}

	/**
	 * Removes a Helper from the request, or marks its reports as seen, from the buttons in the
	 * Request box.
	 *
	 * @param int $post_id Request ID.
	 */
	public static function care_on_save( int $post_id ): void {
		if ( ! isset( $_POST['_eta_admin_care_nonce'] ) || ( ! isset( $_POST['eta_remove_helper'] ) && ! isset( $_POST['eta_reports_seen'] ) ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_eta_admin_care_nonce'] ) ), self::CARE_ACTION ) || ! current_user_can( 'edit_others_eta_help_requests' ) ) {
			return;
		}
		if ( isset( $_POST['eta_remove_helper'] ) ) {
			$helper_id = absint( $_POST['eta_remove_helper'] );
			unset( $_POST['eta_remove_helper'] );
			if ( Participation::is_participant( $post_id, $helper_id ) ) {
				Participation::remove( $post_id, $helper_id );
			}
		}
		if ( isset( $_POST['eta_reports_seen'] ) ) {
			unset( $_POST['eta_reports_seen'] );
			Reports::mark_seen( $post_id );
		}
	}

	/**
	 * Query string parameter.
	 *
	 * @param string $key Key.
	 */
	private static function param( string $key ): string {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
	}
}
