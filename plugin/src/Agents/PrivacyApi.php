<?php
/**
 * REST API for the privacy Agent.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Agents;

use EuTeAjudo\HelpRequests\PrivacyChecks;

/**
 * Routes under /wp-json/euteajudo/v1/privacy for the privacy Agent (ADR 0010): the queue of texts
 * waiting for a check, each text with its held passages, and the verdict. Only accounts with the
 * privacy capability get in; the replying Agent cannot, and the privacy Agent cannot use the
 * replying Agent's routes. The API never returns who wrote a text.
 */
final class PrivacyApi {

	/**
	 * Hooks route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$text = array(
			'kind' => array(
				'type'     => 'string',
				'enum'     => PrivacyChecks::KINDS,
				'required' => true,
			),
			'id'   => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
		register_rest_route(
			AgentApi::NAMESPACE,
			'/privacy/queue',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'queue' ),
				'permission_callback' => array( self::class, 'can_check' ),
				'args'                => array(
					'limit' => array(
						'type'    => 'integer',
						'default' => 20,
						'minimum' => 1,
						'maximum' => 100,
					),
				),
			)
		);
		register_rest_route(
			AgentApi::NAMESPACE,
			'/privacy/checks/(?P<kind>request|reply)/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'detail' ),
					'permission_callback' => array( self::class, 'can_check' ),
					'args'                => $text,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'verdict' ),
					'permission_callback' => array( self::class, 'can_check' ),
					'args'                => $text + array(
						'revision' => array(
							'type'     => 'string',
							'required' => true,
						),
						'holds'    => array(
							'type'    => 'array',
							'default' => array(),
							'items'   => array(
								'type'       => 'object',
								'properties' => array(
									'hold_id' => array( 'type' => 'string' ),
									'verdict' => array(
										'type' => 'string',
										'enum' => array( PrivacyChecks::PERSONAL, PrivacyChecks::SAFE ),
									),
									'reason'  => array( 'type' => 'string' ),
								),
							),
						),
						'remove'   => array(
							'type'    => 'array',
							'default' => array(),
							'items'   => array(
								'type'       => 'object',
								'properties' => array(
									'text'   => array( 'type' => 'string' ),
									'reason' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Only privacy Agents; records when they were last seen.
	 */
	public static function can_check(): bool|\WP_Error {
		if ( ! current_user_can( PrivacyChecks::CAP ) ) {
			return new \WP_Error( 'rest_forbidden', 'Privacy Agents only.', array( 'status' => rest_authorization_required_code() ) );
		}
		PrivacyChecks::touch( get_current_user_id() );
		return true;
	}

	/**
	 * GET /privacy/queue.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function queue( \WP_REST_Request $request ): \WP_REST_Response {
		$items = array_map(
			static fn ( array $text ): array => array(
				'kind'          => $text['kind'],
				'id'            => $text['id'],
				'waiting_since' => gmdate( 'c', $text['since'] ),
			),
			PrivacyChecks::queue( (int) $request['limit'] )
		);
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	/**
	 * GET /privacy/checks/{kind}/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function detail( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$kind = (string) $request['kind'];
		$id   = (int) $request['id'];
		$text = PrivacyChecks::text( $kind, $id );
		if ( null === $text || PrivacyChecks::pending_since( $kind, $id ) <= 0 ) {
			return new \WP_Error( 'eta_not_pending', 'This text is not waiting for a privacy check.', array( 'status' => 404 ) );
		}
		$holds = array_map(
			static fn ( array $hold ): array => array(
				'hold_id'  => $hold['id'],
				'original' => $hold['original'],
				'rule'     => $hold['rule'],
				'before'   => $hold['before'],
				'after'    => $hold['after'],
			),
			PrivacyChecks::holds_in_context( $kind, $id )
		);
		return new \WP_REST_Response(
			array(
				'kind'             => $kind,
				'id'               => $id,
				'revision'         => PrivacyChecks::revision( $kind, $id ),
				'text'             => $text,
				'hold_placeholder' => PrivacyChecks::hold_placeholder(),
				'holds'            => $holds,
			)
		);
	}

	/**
	 * POST /privacy/checks/{kind}/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public static function verdict( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$verdicts = array();
		foreach ( self::objects( $request['holds'] ) as $hold ) {
			$verdicts[ (string) ( $hold['hold_id'] ?? '' ) ] = array(
				'verdict' => (string) ( $hold['verdict'] ?? '' ),
				'reason'  => (string) ( $hold['reason'] ?? '' ),
			);
		}
		$removals = array_map(
			static fn ( array $removal ): array => array(
				'text'   => (string) ( $removal['text'] ?? '' ),
				'reason' => (string) ( $removal['reason'] ?? '' ),
			),
			self::objects( $request['remove'] )
		);
		$result   = PrivacyChecks::complete( (string) $request['kind'], (int) $request['id'], get_current_user_id(), $verdicts, $removals, (string) $request['revision'] );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'checked' => true ) );
	}

	/**
	 * Arrays from a request value that should be a list of objects.
	 *
	 * @param mixed $value Value.
	 * @return list<array<string, mixed>>
	 */
	private static function objects( mixed $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}
}
