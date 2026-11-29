<?php
/**
 * Applications to become a Helper.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Helpers;

use EuTeAjudo\Accounts\AccountDeletion;
use EuTeAjudo\Accounts\Aliases;
use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType;

/**
 * A Friend applies in "Quero ajudar"; an administrator approves or answers "not now" in the panel
 * (ADR 0011). Approval turns the account into a Helper. Applications are never edited or
 * deleted: the applicant and administrators can read them at any time, as a reference if a
 * problem comes up later, and they stay under the alias after the account is deleted.
 */
final class HelperApplications {

	public const POST_TYPE = 'eta_helper_app';

	public const ANSWERS_META  = '_eta_answers';
	public const DECISION_META = '_eta_decision';
	public const DECIDED_META  = '_eta_decided_at';
	public const DECIDER_META  = '_eta_decided_by';
	public const NOTE_META     = '_eta_admin_note';
	public const REVOKED_META  = '_eta_revoked_at';
	public const REVOKER_META  = '_eta_revoked_by';

	public const APPROVED = 'approved';
	public const DECLINED = 'declined';
	public const REVOKED  = 'revoked';

	public const RETRY_AFTER = 30 * DAY_IN_SECONDS;

	public const EXPERIENCE = array( 'listening', 'support_group', 'social_work', 'health', 'education', 'none' );
	public const HOURS      = array( 'under_1', '1_to_3', 'over_3' );
	public const AGREEMENTS = array( 'no_personal_data', 'no_money', 'no_diagnosis', 'crisis', 'confidential', 'respect_leaving', 'oversight' );

	private const MAX_LONG  = 3000;
	private const MAX_SHORT = 500;

	/**
	 * Hooks the post type and the clean-up on account deletion.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_type' ), 0 );
		add_filter( 'bulk_actions-edit-' . self::POST_TYPE, '__return_empty_array' );
	}

	/**
	 * Registers the post type, reachable only by people who can promote users.
	 */
	public static function register_type(): void {
		$cap = 'promote_users';
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Helper applications', 'euteajudo' ),
					'singular_name' => __( 'Helper application', 'euteajudo' ),
					'edit_item'     => __( 'Helper application', 'euteajudo' ),
					'all_items'     => __( 'Helper applications', 'euteajudo' ),
					'not_found'     => __( 'No applications yet.', 'euteajudo' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'users.php',
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'author' ),
				'capability_type' => 'eta_helper_app',
				'capabilities'    => array(
					'create_posts'           => 'do_not_allow',
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => 'do_not_allow',
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => 'do_not_allow',
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_private_posts'   => 'do_not_allow',
					'delete_others_posts'    => 'do_not_allow',
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'delete_published_posts' => 'do_not_allow',
				),
				'map_meta_cap'    => false,
			)
		);
	}

	/**
	 * Whether a user is a Helper.
	 *
	 * @param int $user_id User.
	 */
	public static function is_helper( int $user_id ): bool {
		return user_can( $user_id, Helpers::CAP );
	}

	/**
	 * What the "Quero ajudar" page should show for a user.
	 *
	 * @param int $user_id User.
	 * @return array{state: string, until: int} State: helper, pending, wait, unconfirmed, staff or open.
	 */
	public static function state( int $user_id ): array {
		if ( self::is_helper( $user_id ) ) {
			return array(
				'state' => 'helper',
				'until' => 0,
			);
		}
		if ( user_can( $user_id, 'edit_others_eta_help_requests' ) ) {
			return array(
				'state' => 'staff',
				'until' => 0,
			);
		}
		if ( ! EmailConfirmation::is_confirmed( $user_id ) ) {
			return array(
				'state' => 'unconfirmed',
				'until' => 0,
			);
		}
		$latest = self::latest( $user_id );
		if ( null !== $latest && '' === self::decision( $latest->ID ) ) {
			return array(
				'state' => 'pending',
				'until' => 0,
			);
		}
		if ( null !== $latest && self::DECLINED === self::decision( $latest->ID ) ) {
			$until = (int) get_post_meta( $latest->ID, self::DECIDED_META, true ) + self::RETRY_AFTER;
			if ( $until > time() ) {
				return array(
					'state' => 'wait',
					'until' => $until,
				);
			}
		}
		return array(
			'state' => 'open',
			'until' => 0,
		);
	}

	/**
	 * Stores an application.
	 *
	 * @param int                   $user_id Applicant.
	 * @param array<string, string> $input   Fields; lists come one value per line.
	 * @return int|\WP_Error Application ID, or error with the codes of every missing answer, or
	 *                       not_allowed when the user cannot apply now.
	 */
	public static function submit( int $user_id, array $input ): int|\WP_Error {
		if ( $user_id <= 0 || AccountDeletion::is_deleted( $user_id ) || 'open' !== self::state( $user_id )['state'] ) {
			return new \WP_Error( 'not_allowed' );
		}
		$mask       = HelpRequests::mask();
		$long       = static fn ( string $key ): string => $mask->mask( mb_substr( trim( sanitize_textarea_field( $input[ $key ] ?? '' ) ), 0, self::MAX_LONG ) );
		$short      = static fn ( string $key ): string => $mask->mask( mb_substr( trim( sanitize_textarea_field( $input[ $key ] ?? '' ) ), 0, self::MAX_SHORT ) );
		$list       = static fn ( string $key, array $allowed ): array => array_values( array_intersect( $allowed, self::lines( $input[ $key ] ?? '' ) ) );
		$categories = self::lines( $input['categories'] ?? '' );
		$answers    = array(
			'motivation'      => $long( 'motivation' ),
			'experience'      => $list( 'experience', self::EXPERIENCE ),
			'experience_note' => $short( 'experience_note' ),
			'background'      => $short( 'background' ),
			'categories'      => array_values( array_filter( $categories, static fn ( string $slug ): bool => (bool) term_exists( $slug, HelpRequestType::CATEGORY ) ) ),
			'avoid'           => $short( 'avoid' ),
			'hours'           => in_array( $input['hours'] ?? '', self::HOURS, true ) ? (string) $input['hours'] : '',
			'example'         => $long( 'example' ),
			'self_care'       => $long( 'self_care' ),
			'agreements'      => $list( 'agreements', self::AGREEMENTS ),
			'how_found'       => $short( 'how_found' ),
		);
		$missing    = array_keys(
			array_filter(
				array(
					'motivation_required' => '' === $answers['motivation'],
					'categories_required' => array() === $answers['categories'],
					'hours_required'      => '' === $answers['hours'],
					'example_required'    => '' === $answers['example'],
					'self_care_required'  => '' === $answers['self_care'],
					'agreements_required' => count( $answers['agreements'] ) !== count( self::AGREEMENTS ),
				)
			)
		);
		if ( array() !== $missing ) {
			$error = new \WP_Error();
			foreach ( $missing as $code ) {
				$error->add( $code, '' );
			}
			return $error;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'pending',
				'post_author' => $user_id,
				/* translators: %s: alias of the applicant. */
				'post_title'  => sprintf( __( 'Application from %s', 'euteajudo' ), Aliases::label( Aliases::number_of( $user_id ) ) ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, self::ANSWERS_META, $answers );
		wp_mail(
			(string) get_option( 'admin_email' ),
			__( 'EuTeAjudo: new Helper application', 'euteajudo' ),
			sprintf(
				/* translators: %s: link to the application in the admin. */
				__( "Someone applied to be a Helper. Read the application and decide in the panel:\n\n%s", 'euteajudo' ),
				admin_url( 'post.php?post=' . $id . '&action=edit' )
			)
		);
		return $id;
	}

	/**
	 * Approves an application: the account becomes a Helper.
	 *
	 * @param int    $application_id Application.
	 * @param int    $admin_id       Who decides.
	 * @param string $note           Private note.
	 */
	public static function approve( int $application_id, int $admin_id, string $note = '' ): true|\WP_Error {
		$user = self::applicant( $application_id );
		if ( null === $user || '' !== self::decision( $application_id ) ) {
			return new \WP_Error( 'not_allowed' );
		}
		self::decide( $application_id, self::APPROVED, $admin_id, $note );
		$user->set_role( Roles::HELPER );
		wp_mail(
			$user->user_email,
			__( 'EuTeAjudo: you are now a Helper', 'euteajudo' ),
			__( "Hi.\n\nYour application was approved. Thank you for wanting to be here for other people.\n\nSign in to the site to see the requests waiting for help. Take care of yourself too: you can step back whenever you need.\n\nEuTeAjudo.org", 'euteajudo' )
		);
		return true;
	}

	/**
	 * Answers "not now". The person may apply again after RETRY_AFTER.
	 *
	 * @param int    $application_id Application.
	 * @param int    $admin_id       Who decides.
	 * @param string $note           Private note.
	 */
	public static function decline( int $application_id, int $admin_id, string $note = '' ): true|\WP_Error {
		$user = self::applicant( $application_id );
		if ( null === $user || '' !== self::decision( $application_id ) ) {
			return new \WP_Error( 'not_allowed' );
		}
		self::decide( $application_id, self::DECLINED, $admin_id, $note );
		wp_mail(
			$user->user_email,
			__( 'EuTeAjudo: about your application', 'euteajudo' ),
			__( "Hi.\n\nThank you for wanting to help. For now, your application was not approved. You can apply again in 30 days.\n\nMeanwhile, EuTeAjudo.org is here for you too, whenever you need.\n\nEuTeAjudo.org", 'euteajudo' )
		);
		return true;
	}

	/**
	 * Takes the Helper role away; the account goes back to being a Friend.
	 *
	 * @param int $user_id  Helper.
	 * @param int $admin_id Who decides.
	 */
	public static function revoke( int $user_id, int $admin_id ): true|\WP_Error {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User || ! self::is_helper( $user_id ) ) {
			return new \WP_Error( 'not_allowed' );
		}
		$user->set_role( Roles::FRIEND );
		$latest = self::latest( $user_id );
		if ( null !== $latest && self::APPROVED === self::decision( $latest->ID ) ) {
			// The approval keeps its own date and author; taking the role away is recorded apart.
			update_post_meta( $latest->ID, self::DECISION_META, self::REVOKED );
			update_post_meta( $latest->ID, self::REVOKED_META, time() );
			update_post_meta( $latest->ID, self::REVOKER_META, $admin_id );
		}
		return true;
	}

	/**
	 * Who decided and when: the decision and, if the role was taken away later, that too.
	 *
	 * @param int $application_id Application.
	 * @return list<array{label: string, time: int, user: int}>
	 */
	public static function decisions( int $application_id ): array {
		$decision = self::decision( $application_id );
		if ( '' === $decision ) {
			return array();
		}
		$out = array(
			array(
				'label' => self::DECLINED === $decision ? self::DECLINED : self::APPROVED,
				'time'  => (int) get_post_meta( $application_id, self::DECIDED_META, true ),
				'user'  => (int) get_post_meta( $application_id, self::DECIDER_META, true ),
			),
		);
		if ( self::REVOKED === $decision ) {
			$out[] = array(
				'label' => self::REVOKED,
				'time'  => (int) get_post_meta( $application_id, self::REVOKED_META, true ),
				'user'  => (int) get_post_meta( $application_id, self::REVOKER_META, true ),
			);
		}
		return $out;
	}

	/**
	 * Decision recorded on an application ('' while waiting).
	 *
	 * @param int $application_id Application.
	 */
	public static function decision( int $application_id ): string {
		return (string) get_post_meta( $application_id, self::DECISION_META, true );
	}

	/**
	 * Answers of an application.
	 *
	 * @param int $application_id Application.
	 * @return array<string, mixed>
	 */
	public static function answers( int $application_id ): array {
		$answers = get_post_meta( $application_id, self::ANSWERS_META, true );
		return is_array( $answers ) ? $answers : array();
	}

	/**
	 * Most recent application of a user, or null.
	 *
	 * @param int $user_id User.
	 */
	public static function latest( int $user_id ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'pending', 'private' ),
				'author'      => $user_id,
				'numberposts' => 1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
			)
		);
		return $posts[0] ?? null;
	}

	/**
	 * Applicant of an application, or null if the account is gone.
	 *
	 * @param int $application_id Application.
	 */
	public static function applicant( int $application_id ): ?\WP_User {
		$post = get_post( $application_id );
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$user = get_userdata( (int) $post->post_author );
		return $user instanceof \WP_User && ! AccountDeletion::is_deleted( $user->ID ) ? $user : null;
	}

	/**
	 * Every application of a user, newest first. They are kept for good, as a reference if a
	 * problem comes up later, even after the account is deleted (ADR 0011).
	 *
	 * @param int $user_id User.
	 * @return \WP_Post[]
	 */
	public static function all_for( int $user_id ): array {
		return get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'pending', 'private' ),
				'author'      => $user_id,
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
			)
		);
	}

	/**
	 * Records a decision.
	 *
	 * @param int    $application_id Application.
	 * @param string $decision       Decision.
	 * @param int    $admin_id       Who decides.
	 * @param string $note           Private note.
	 */
	private static function decide( int $application_id, string $decision, int $admin_id, string $note ): void {
		update_post_meta( $application_id, self::DECISION_META, $decision );
		update_post_meta( $application_id, self::DECIDED_META, time() );
		update_post_meta( $application_id, self::DECIDER_META, $admin_id );
		update_post_meta( $application_id, self::NOTE_META, mb_substr( sanitize_textarea_field( $note ), 0, self::MAX_SHORT ) );
		wp_update_post(
			array(
				'ID'          => $application_id,
				'post_status' => 'private',
			)
		);
	}

	/**
	 * Values sent one per line.
	 *
	 * @param string $value Value.
	 * @return string[]
	 */
	private static function lines( string $value ): array {
		return array_values( array_filter( array_map( 'sanitize_key', explode( "\n", str_replace( "\r", '', $value ) ) ) ) );
	}
}
