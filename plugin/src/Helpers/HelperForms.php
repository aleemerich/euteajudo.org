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
use EuTeAjudo\HelpRequests\Reports;
use EuTeAjudo\HelpRequests\RequestForms;

/**
 * Join, leave, the author's choice about new Helpers, discomfort and reports. Each returns where
 * to send the browser.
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

	/**
	 * Marks discomfort on a Helper's reply and, if chosen, removes the Helper.
	 *
	 * @param array<string, string> $input Fields: code, reply, remove (1 or 0).
	 */
	public static function discomfort( array $input ): string {
		$post = Conversations::visible_request( $input['code'] ?? '' );
		if ( null === $post ) {
			return RequestForms::not_found();
		}
		$reply  = (int) ( $input['reply'] ?? 0 );
		$result = Discomforts::mark( $reply, get_current_user_id(), '1' === ( $input['remove'] ?? '' ) );
		return RequestForms::back( $post, is_wp_error( $result ) ? array( 'eta_auth_error' => 'not_allowed' ) : array() ) . '#reply-' . $reply;
	}

	/**
	 * Reports a message to the administrator.
	 *
	 * @param array<string, string> $input Fields: code, kind, id, reason, note.
	 */
	public static function report( array $input ): string {
		$post = Conversations::visible_request( $input['code'] ?? '' );
		if ( null === $post ) {
			return RequestForms::not_found();
		}
		$kind   = 'request' === ( $input['kind'] ?? '' ) ? 'request' : 'reply';
		$id     = 'request' === $kind ? $post->ID : (int) ( $input['id'] ?? 0 );
		$result = Reports::report( $kind, $id, get_current_user_id(), sanitize_key( $input['reason'] ?? '' ), $input['note'] ?? '' );
		$anchor = 'request' === $kind ? '#request-text' : '#reply-' . $id;
		return RequestForms::back( $post, is_wp_error( $result ) ? array( 'eta_auth_error' => (string) $result->get_error_code() ) : array() ) . $anchor;
	}
}
