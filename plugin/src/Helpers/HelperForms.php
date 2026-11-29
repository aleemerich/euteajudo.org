<?php
/**
 * Helper form handlers in a conversation.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Helpers;

use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\HelpRequests\Conversations;
use EuTeAjudo\HelpRequests\RequestForms;

/**
 * Join, leave, and the author's choice about new Helpers. Each returns where to send the browser.
 */
final class HelperForms {

	/**
	 * Joins the request.
	 *
	 * @param array<string, string> $input Fields: code.
	 */
	public static function join( array $input ): string {
		$post = Conversations::visible_request( $input['code'] ?? '' );
		if ( null === $post ) {
			return RequestForms::not_found();
		}
		$result = Participation::join( $post->ID, get_current_user_id() );
		return is_wp_error( $result )
			? RequestForms::back( $post, array( 'eta_auth_error' => (string) $result->get_error_code() ) )
			: RequestForms::back( $post, array( 'eta_step' => 'joined' ) ) . '#latest';
	}

	/**
	 * Leaves the request.
	 *
	 * @param array<string, string> $input Fields: code.
	 */
	public static function leave( array $input ): string {
		$post = Conversations::visible_request( $input['code'] ?? '' );
		if ( null !== $post ) {
			Participation::leave( $post->ID, get_current_user_id() );
		}
		return Pages::url( Pages::HELP, array( 'eta_step' => 'left' ) );
	}

	/**
	 * Opens or closes the request to new Helpers.
	 *
	 * @param array<string, string> $input Fields: code, open (1 or 0).
	 */
	public static function access( array $input ): string {
		$post = Conversations::visible_request( $input['code'] ?? '' );
		if ( null === $post ) {
			return RequestForms::not_found();
		}
		$open   = '1' === ( $input['open'] ?? '' );
		$result = Participation::set_open_to_new( $post->ID, get_current_user_id(), $open );
		return RequestForms::back( $post, is_wp_error( $result ) ? array( 'eta_auth_error' => 'not_allowed' ) : array() ) . '#latest';
	}
}
