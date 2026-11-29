<?php
/**
 * "Quero ajudar" form handler.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Helpers;

use EuTeAjudo\Accounts\Forms\FormState;
use EuTeAjudo\Accounts\Aliases;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\HelpRequests\HelpRequestType;

/**
 * Submits an application and says where to send the browser.
 */
final class ApplicationForm {

	public const FIELDS = array( 'motivation', 'experience[]', 'experience_note', 'background', 'categories[]', 'avoid', 'hours', 'example', 'self_care', 'agreements[]', 'how_found' );

	/**
	 * Submits the application. On errors everything typed comes back.
	 *
	 * @param array<string, string> $input Fields; lists come one value per line.
	 */
	public static function submit( array $input ): string {
		$result = HelperApplications::submit( get_current_user_id(), $input );
		if ( ! is_wp_error( $result ) ) {
			return Pages::url( Pages::HELPER_APPLICATION, array( 'eta_step' => 'applied' ) );
		}
		if ( 'not_allowed' === $result->get_error_code() ) {
			return Pages::url( Pages::HELPER_APPLICATION );
		}
		return Pages::url(
			Pages::HELPER_APPLICATION,
			array( FormState::PARAM => FormState::save( array_map( 'strval', $result->get_error_codes() ), $input ) )
		);
	}

	/**
	 * Labels of the experience options.
	 *
	 * @return array<string, string>
	 */
	public static function experience_labels(): array {
		return array(
			'listening'     => __( 'Listening volunteer (like CVV)', 'euteajudo' ),
			'support_group' => __( 'Support group', 'euteajudo' ),
			'social_work'   => __( 'Social or community work', 'euteajudo' ),
			'health'        => __( 'Health', 'euteajudo' ),
			'education'     => __( 'Education', 'euteajudo' ),
			'none'          => __( 'Not yet', 'euteajudo' ),
		);
	}

	/**
	 * Labels of the time options.
	 *
	 * @return array<string, string>
	 */
	public static function hours_labels(): array {
		return array(
			'under_1' => __( 'Less than 1 hour', 'euteajudo' ),
			'1_to_3'  => __( '1 to 3 hours', 'euteajudo' ),
			'over_3'  => __( 'More than 3 hours', 'euteajudo' ),
		);
	}

	/**
	 * Labels of the agreements.
	 *
	 * @return array<string, string>
	 */
	public static function agreement_labels(): array {
		return array(
			'no_personal_data' => __( 'I do not ask for or give personal data (name, phone, social media, address), and I do not take the conversation outside the site.', 'euteajudo' ),
			'no_money'         => __( 'I do not ask for or offer money or any exchange.', 'euteajudo' ),
			'no_diagnosis'     => __( 'I do not diagnose, do not suggest medicine and do not present myself as a professional.', 'euteajudo' ),
			'crisis'           => __( 'If someone talks about hurting themselves or being in danger, I point to 188 (CVV), 192 or 190.', 'euteajudo' ),
			'confidential'     => __( 'What I read here stays here.', 'euteajudo' ),
			'respect_leaving'  => __( 'I respect it when the Friend prefers that I leave the conversation.', 'euteajudo' ),
			'oversight'        => __( 'I know the administrator can read the conversations and take my access away if these agreements are not kept.', 'euteajudo' ),
		);
	}

	/**
	 * Answers as label and text, in the order of the form. Used read-only by the applicant and
	 * by administrators.
	 *
	 * @param array<string, mixed> $a Answers.
	 * @return array<string, string>
	 */
	public static function answer_rows( array $a ): array {
		$list  = static fn ( string $key, array $labels ): string => implode( ', ', array_map( static fn ( $slug ): string => $labels[ (string) $slug ] ?? (string) $slug, is_array( $a[ $key ] ?? null ) ? $a[ $key ] : array() ) );
		$names = array();
		foreach ( is_array( $a['categories'] ?? null ) ? $a['categories'] : array() as $slug ) {
			$term                    = get_term_by( 'slug', (string) $slug, HelpRequestType::CATEGORY );
			$names[ (string) $slug ] = $term instanceof \WP_Term ? $term->name : (string) $slug;
		}
		return array(
			__( 'Why do you want to help here?', 'euteajudo' ) => (string) ( $a['motivation'] ?? '' ),
			__( 'Have you done something similar?', 'euteajudo' ) => $list( 'experience', self::experience_labels() ),
			__( 'More about it', 'euteajudo' )          => (string) ( $a['experience_note'] ?? '' ),
			__( 'Training or work in a related field', 'euteajudo' ) => (string) ( $a['background'] ?? '' ),
			__( 'Subjects', 'euteajudo' )               => implode( ', ', $names ),
			__( 'Prefers not to follow', 'euteajudo' )  => (string) ( $a['avoid'] ?? '' ),
			__( 'Time per week', 'euteajudo' )          => self::hours_labels()[ (string) ( $a['hours'] ?? '' ) ] ?? '',
			__( 'Reply to the example', 'euteajudo' )   => (string) ( $a['example'] ?? '' ),
			__( 'Taking care of oneself', 'euteajudo' ) => (string) ( $a['self_care'] ?? '' ),
			__( 'Agreements', 'euteajudo' )             => implode( "\n", array_map( static fn ( $slug ): string => self::agreement_labels()[ (string) $slug ] ?? (string) $slug, is_array( $a['agreements'] ?? null ) ? $a['agreements'] : array() ) ),
			__( 'How they heard about the site', 'euteajudo' ) => (string) ( $a['how_found'] ?? '' ),
		);
	}

	/**
	 * Label of a decision.
	 *
	 * @param string $decision Decision.
	 */
	public static function decision_label( string $decision ): string {
		return match ( $decision ) {
			HelperApplications::APPROVED => __( 'Approved', 'euteajudo' ),
			HelperApplications::DECLINED => __( 'Not now', 'euteajudo' ),
			HelperApplications::REVOKED  => __( 'Approved, role taken away later', 'euteajudo' ),
			default                      => __( 'Waiting for a decision', 'euteajudo' ),
		};
	}

	/**
	 * "Approved on 29/11/2026 15:40 by Friend 12345", one line per decision. The applicant sees
	 * the alias of whoever decided; administrators also see the account name.
	 *
	 * @param int  $application_id Application.
	 * @param bool $for_admin      Whether the reader is an administrator.
	 * @return string[]
	 */
	public static function decision_lines( int $application_id, bool $for_admin ): array {
		$lines = array();
		foreach ( HelperApplications::decisions( $application_id ) as $decision ) {
			$user    = get_userdata( $decision['user'] );
			$alias   = Aliases::label( Aliases::number_of( $decision['user'] ) );
			$who     = $for_admin && $user instanceof \WP_User && $user->display_name !== $alias ? $user->display_name . ' (' . $alias . ')' : $alias;
			$when    = View::numeric_date_time( $decision['time'] );
			$lines[] = match ( $decision['label'] ) {
				/* translators: 1: date and time, 2: who decided. */
				HelperApplications::DECLINED => sprintf( __( 'Not approved for now on %1$s by %2$s', 'euteajudo' ), $when, $who ),
				/* translators: 1: date and time, 2: who decided. */
				HelperApplications::REVOKED  => sprintf( __( 'Helper role taken away on %1$s by %2$s', 'euteajudo' ), $when, $who ),
				/* translators: 1: date and time, 2: who decided. */
				default                      => sprintf( __( 'Approved on %1$s by %2$s', 'euteajudo' ), $when, $who ),
			};
		}
		return $lines;
	}
}
