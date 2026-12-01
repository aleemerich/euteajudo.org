<?php
/**
 * Helper applications in wp-admin.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Admin;

use EuTeAjudo\Accounts\Aliases;
use EuTeAjudo\HelpRequests\HelpRequestType;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\Helpers\ApplicationForm;
use EuTeAjudo\Helpers\Discomforts;
use EuTeAjudo\Helpers\HelperApplications as Apps;

/**
 * Users > Helper applications: the list with each decision, and a read-only screen with the
 * answers and the buttons to approve, answer "not now" or take the Helper role away (ADR 0011).
 */
final class HelperApplicationsAdmin {

	public const ACTION = 'eta_helper_decision';

	/**
	 * Result of the decision taken with the last save, for the redirect.
	 *
	 * @var string
	 */
	private static string $result = '';

	/**
	 * Hooks the screens.
	 */
	public static function register(): void {
		add_filter( 'manage_' . Apps::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Apps::POST_TYPE . '_posts_custom_column', array( self::class, 'column_value' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Apps::POST_TYPE, array( self::class, 'boxes' ) );
		add_action( 'save_post_' . Apps::POST_TYPE, array( self::class, 'decide_on_save' ), 20 );
		add_filter( 'redirect_post_location', array( self::class, 'redirect_with_result' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
	}

	/**
	 * List columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		return array(
			'cb'           => $columns['cb'] ?? '',
			'title'        => __( 'Application', 'euteajudo' ),
			'eta_decision' => __( 'Decision', 'euteajudo' ),
			'date'         => $columns['date'] ?? __( 'Date', 'euteajudo' ),
		);
	}

	/**
	 * Column values.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Application.
	 */
	public static function column_value( string $column, int $post_id ): void {
		if ( 'eta_decision' === $column ) {
			echo esc_html( ApplicationForm::decision_label( Apps::decision( $post_id ) ) );
		}
	}

	/**
	 * Only "Open" in the list: applications are not edited or trashed by hand.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		return Apps::POST_TYPE === $post->post_type ? array_intersect_key( $actions, array( 'edit' => true ) ) : $actions;
	}

	/**
	 * Replaces the native boxes with the answers and the decision.
	 *
	 * @param \WP_Post $post Application.
	 */
	public static function boxes( \WP_Post $post ): void {
		unset( $post );
		foreach ( array( 'submitdiv', 'authordiv', 'slugdiv' ) as $box ) {
			remove_meta_box( $box, Apps::POST_TYPE, 'normal' );
			remove_meta_box( $box, Apps::POST_TYPE, 'side' );
		}
		add_meta_box( 'eta-helper-answers', __( 'Answers', 'euteajudo' ), array( self::class, 'answers_box' ), Apps::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'eta-helper-decision', __( 'Decision', 'euteajudo' ), array( self::class, 'decision_box' ), Apps::POST_TYPE, 'side', 'high' );
	}

	/**
	 * The answers, read-only.
	 *
	 * @param \WP_Post $post Application.
	 */
	public static function answers_box( \WP_Post $post ): void {
		$rows = ApplicationForm::answer_rows( Apps::answers( $post->ID ) );
		echo '<dl class="eta-admin-answers">';
		foreach ( $rows as $label => $value ) {
			echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . ( '' === $value ? '<em>' . esc_html__( '(no answer)', 'euteajudo' ) . '</em>' : View::paragraphs( $value ) ) . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here and in View.
		}
		echo '</dl>';
		/* translators: %d: number of agreements. */
		echo '<p class="description">' . esc_html( sprintf( __( 'All %d agreements were accepted when applying.', 'euteajudo' ), count( Apps::AGREEMENTS ) ) ) . '</p>';
	}

	/**
	 * Who applied and the decision buttons.
	 *
	 * @param \WP_Post $post Application.
	 */
	public static function decision_box( \WP_Post $post ): void {
		$user     = Apps::applicant( $post->ID );
		$decision = Apps::decision( $post->ID );
		if ( null === $user ) {
			echo '<p>' . esc_html__( 'The account of this application was deleted.', 'euteajudo' ) . '</p>';
			return;
		}
		$requests = count(
			get_posts(
				array(
					'post_type'   => HelpRequestType::POST_TYPE,
					'post_status' => HelpRequestType::STATUSES,
					'author'      => $user->ID,
					'numberposts' => 100,
					'fields'      => 'ids',
				)
			)
		);
		echo '<dl class="eta-admin-facts">';
		echo '<dt>' . esc_html__( 'Alias', 'euteajudo' ) . '</dt><dd>' . esc_html( Aliases::label( Aliases::number_of( $user->ID ) ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Account created', 'euteajudo' ) . '</dt><dd>' . esc_html( View::numeric_date_time( (int) strtotime( $user->user_registered . ' UTC' ) ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Requests written', 'euteajudo' ) . '</dt><dd>' . (int) $requests . '</dd>';
		echo '<dt>' . esc_html__( 'Discomforts received', 'euteajudo' ) . '</dt><dd>' . (int) Discomforts::count( $user->ID ) . '</dd>';
		echo '<dt>' . esc_html__( 'Decision', 'euteajudo' ) . '</dt><dd>' . esc_html( ApplicationForm::decision_label( $decision ) ) . '</dd>';
		foreach ( ApplicationForm::decision_lines( $post->ID, true ) as $line ) {
			echo '<dd>' . esc_html( $line ) . '</dd>';
		}
		echo '</dl>';
		$note = (string) get_post_meta( $post->ID, Apps::NOTE_META, true );
		wp_nonce_field( self::ACTION, '_eta_helper_nonce' );
		if ( '' === $decision ) {
			echo '<p><label for="eta-helper-note">' . esc_html__( 'Private note (only administrators see it)', 'euteajudo' ) . '</label></p>';
			echo '<textarea id="eta-helper-note" name="eta_helper_note" rows="3" class="widefat"></textarea>';
			echo '<p><button type="submit" name="eta_helper_decision" value="approve" class="button button-primary">' . esc_html__( 'Approve', 'euteajudo' ) . '</button> ';
			echo '<button type="submit" name="eta_helper_decision" value="decline" class="button">' . esc_html__( 'Not now', 'euteajudo' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Both send the person a short email. "Not now" lets them apply again in 30 days.', 'euteajudo' ) . '</p>';
			return;
		}
		if ( '' !== $note ) {
			echo '<p><strong>' . esc_html__( 'Note', 'euteajudo' ) . ':</strong> ' . esc_html( $note ) . '</p>';
		}
		if ( Apps::APPROVED === $decision && Apps::is_helper( $user->ID ) ) {
			echo '<p><button type="submit" name="eta_helper_decision" value="revoke" class="button">' . esc_html__( 'Take the Helper role away', 'euteajudo' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'The account goes back to being a Friend. No email is sent.', 'euteajudo' ) . '</p>';
		}
	}

	/**
	 * Applies the decision chosen with one of the buttons.
	 *
	 * @param int $post_id Application.
	 */
	public static function decide_on_save( int $post_id ): void {
		if ( ! isset( $_POST['eta_helper_decision'], $_POST['_eta_helper_nonce'] ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$decision = sanitize_key( wp_unslash( $_POST['eta_helper_decision'] ) );
		unset( $_POST['eta_helper_decision'] ); // Deciding saves the post again.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_eta_helper_nonce'] ) ), self::ACTION ) || ! current_user_can( 'promote_users' ) ) {
			self::$result = 'error';
			return;
		}
		$note   = isset( $_POST['eta_helper_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['eta_helper_note'] ) ) : '';
		$user   = Apps::applicant( $post_id );
		$result = match ( $decision ) {
			'approve' => Apps::approve( $post_id, get_current_user_id(), $note ),
			'decline' => Apps::decline( $post_id, get_current_user_id(), $note ),
			'revoke'  => null === $user ? new \WP_Error( 'not_allowed' ) : Apps::revoke( $user->ID, get_current_user_id() ),
			default   => new \WP_Error( 'not_allowed' ),
		};
		self::$result = is_wp_error( $result ) ? 'error' : $decision;
	}

	/**
	 * Carries the result to the screen after saving.
	 *
	 * @param string $location Redirect URL.
	 */
	public static function redirect_with_result( string $location ): string {
		return '' === self::$result ? $location : add_query_arg( 'eta_helper', self::$result, $location );
	}

	/**
	 * Result notice.
	 */
	public static function notice(): void {
		$result = isset( $_GET['eta_helper'] ) ? sanitize_key( wp_unslash( $_GET['eta_helper'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
		$texts  = array(
			'approve' => __( 'Application approved. The account is now a Helper and got an email.', 'euteajudo' ),
			'decline' => __( 'Answered "not now". The person got an email.', 'euteajudo' ),
			'revoke'  => __( 'The Helper role was taken away. The account is a Friend again.', 'euteajudo' ),
			'error'   => __( 'Nothing changed. The application may have been decided already.', 'euteajudo' ),
		);
		if ( isset( $texts[ $result ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( 'error' === $result ? 'error' : 'success' ), esc_html( $texts[ $result ] ) );
		}
	}
}
