<?php
/**
 * Integration tests: privacy checks (ADR 0010).
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Integration\HelpRequests;

use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\Admin\HelpRequestsAdmin;
use EuTeAjudo\Agents\AgentAliases;
use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType as Type;
use EuTeAjudo\HelpRequests\MessageChanges;
use EuTeAjudo\HelpRequests\MessageHistory;
use EuTeAjudo\HelpRequests\PrivacyChecks;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\Migrations;
use EuTeAjudo\Operations\Hardening;
use EuTeAjudo\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Suspect passages wait, the replying Agent waits for them, and verdicts land in the history.
 */
final class PrivacyChecksTest extends TestCase {

	private const SUSPECT = 'Meu número é nove oito sete seis cinco quatro três dois e meu insta é maria.silva, moro na Rua das Flores, 120.';

	/**
	 * Friend who writes.
	 *
	 * @var \WP_User
	 */
	private \WP_User $author;

	/**
	 * Replying Agent.
	 *
	 * @var \WP_User
	 */
	private \WP_User $agent;

	/**
	 * Privacy Agent.
	 *
	 * @var \WP_User
	 */
	private \WP_User $checker;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		Roles::install();
		Migrations::agent_capabilities();
		AgentAliases::install();
		$this->author = $this->new_user( array( 'role' => Roles::FRIEND ) );
		EmailConfirmation::mark_confirmed( $this->author->ID );
		$this->agent   = $this->new_user( array( 'role' => Roles::AGENT ) );
		$this->checker = $this->new_user( array( 'role' => Roles::PRIVACY_AGENT ) );
	}

	/**
	 * Creates a request by the author.
	 *
	 * @param string $body Text.
	 */
	private function request( string $body = self::SUSPECT ): int {
		$id = HelpRequests::create( $this->author->ID, 'Título', $body );
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Calls the API as a user.
	 *
	 * @param int                  $user_id User.
	 * @param string               $method  Method.
	 * @param string               $path    Path under the namespace.
	 * @param array<string, mixed> $body    JSON body.
	 */
	private function call( int $user_id, string $method, string $path, array $body = array() ): WP_REST_Response {
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( $method, '/euteajudo/v1' . $path );
		if ( array() !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		$response = rest_do_request( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		return $response;
	}

	/**
	 * Response data as an array.
	 *
	 * @param WP_REST_Response $response Response.
	 * @return array<string, mixed>
	 */
	private function data( WP_REST_Response $response ): array {
		$data = $response->get_data();
		$this->assertIsArray( $data );
		return $data;
	}

	/**
	 * Stored text of the request.
	 *
	 * @param int $id Request ID.
	 */
	private function content( int $id ): string {
		$post = get_post( $id );
		$this->assertInstanceOf( \WP_Post::class, $post );
		return $post->post_content;
	}

	public function test_while_off_suspect_passages_are_removed_and_nothing_waits(): void {
		$id = $this->request();

		$this->assertStringNotContainsString( 'nove oito', $this->content( $id ) );
		$this->assertStringNotContainsString( PrivacyChecks::hold_placeholder(), $this->content( $id ) );
		$this->assertFalse( PrivacyChecks::request_pending( $id ) );
		$this->assertSame( array( $id ), array_map( static fn ( \WP_Post $p ): int => $p->ID, AgentWork::pending( $this->agent->ID, 10 ) ) );
	}

	public function test_when_on_suspect_passages_wait_and_the_replying_agent_waits_too(): void {
		PrivacyChecks::enable();
		$id = $this->request();

		$hold = PrivacyChecks::hold_placeholder();
		$this->assertSame( 'Meu número é ' . $hold . ' e meu insta é ' . $hold . ', moro na Rua das Flores, 120.', $this->content( $id ) );
		$this->assertSame( array( 'nove oito sete seis cinco quatro três dois', 'maria.silva' ), array_column( PrivacyChecks::holds( 'request', $id ), 'original' ) );
		$this->assertTrue( PrivacyChecks::request_pending( $id ) );
		$this->assertSame( array(), AgentWork::pending( $this->agent->ID, 10 ), 'The replying Agent never sees an unchecked text.' );
		$reserved = AgentWork::reserve( $id, $this->agent->ID );
		$this->assertInstanceOf( \WP_Error::class, $reserved );
		$this->assertSame( 'eta_privacy_pending', $reserved->get_error_code() );
	}

	public function test_texts_by_administrators_and_agents_are_never_held(): void {
		PrivacyChecks::enable();
		$id    = $this->request( 'Texto sem nada suspeito.' );
		$admin = $this->new_user( array( 'role' => 'administrator' ) );

		$reply = Replies::add( $id, $admin->ID, 'Ligue nove oito sete seis cinco quatro três dois.' );
		$this->assertIsInt( $reply );

		$this->assertSame( array(), PrivacyChecks::holds( 'reply', $reply ) );
		$this->assertSame( 0, PrivacyChecks::pending_since( 'reply', $reply ) );
	}

	public function test_the_privacy_agent_reads_and_decides_through_the_api(): void {
		PrivacyChecks::enable();
		$id = $this->request();

		$this->assertGreaterThanOrEqual( 400, $this->call( $this->agent->ID, 'GET', '/privacy/queue' )->get_status(), 'The replying Agent cannot use these routes.' );
		$this->assertGreaterThanOrEqual( 400, $this->call( $this->checker->ID, 'GET', '/queue' )->get_status(), 'The privacy Agent cannot use the replying routes.' );

		$queue = $this->data( $this->call( $this->checker->ID, 'GET', '/privacy/queue' ) );
		$this->assertSame( array( 'request' ), array_column( $queue['items'], 'kind' ) );
		$this->assertSame( array( $id ), array_column( $queue['items'], 'id' ) );

		$detail = $this->data( $this->call( $this->checker->ID, 'GET', "/privacy/checks/request/{$id}" ) );
		$this->assertCount( 2, $detail['holds'] );
		$this->assertSame( 'Meu número é ', $detail['holds'][0]['before'] );
		$this->assertStringNotContainsString( (string) $this->author->user_email, (string) wp_json_encode( $detail ) );

		$response = $this->call(
			$this->checker->ID,
			'POST',
			"/privacy/checks/request/{$id}",
			array(
				'revision' => $detail['revision'],
				'holds'    => array(
					array(
						'hold_id' => $detail['holds'][0]['hold_id'],
						'verdict' => 'personal',
						'reason'  => 'telefone por extenso',
					),
					array(
						'hold_id' => $detail['holds'][1]['hold_id'],
						'verdict' => 'safe',
					),
				),
				'remove'   => array(
					array(
						'text'   => 'Rua das Flores, 120',
						'reason' => 'endereço',
					),
				),
			)
		);
		$this->assertSame( 200, $response->get_status() );

		$removed = HelpRequests::mask_placeholder();
		$this->assertSame( 'Meu número é ' . $removed . ' e meu insta é maria.silva, moro na ' . $removed . '.', $this->content( $id ) );
		$this->assertFalse( PrivacyChecks::request_pending( $id ) );
		$this->assertSame( array( $id ), array_map( static fn ( \WP_Post $p ): int => $p->ID, AgentWork::pending( $this->agent->ID, 10 ) ), 'Checked: the replying Agent can work.' );

		$versions = MessageHistory::request_versions( $id );
		$last     = end( $versions );
		$this->assertIsArray( $last );
		$this->assertSame( MessageHistory::PRIVACY, $last['action'] );
		$this->assertSame( $this->checker->ID, $last['user'] );
		$this->assertSame( array( 'nove oito sete seis cinco quatro três dois', 'maria.silva', 'Rua das Flores, 120' ), array_column( $last['privacy'], 'original' ), 'Every original stays in the history for audit.' );
		$this->assertSame( array( 'personal', 'safe', 'personal' ), array_column( $last['privacy'], 'verdict' ) );
		$post = get_post( $id );
		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 0, MessageHistory::request_edited_at( $post ), 'A privacy check is not shown as an edit by the author.' );
	}

	public function test_verdicts_are_refused_when_the_text_changed_or_are_incomplete(): void {
		PrivacyChecks::enable();
		$id     = $this->request();
		$detail = $this->data( $this->call( $this->checker->ID, 'GET', "/privacy/checks/request/{$id}" ) );

		$missing = $this->call(
			$this->checker->ID,
			'POST',
			"/privacy/checks/request/{$id}",
			array( 'revision' => $detail['revision'] )
		);
		$this->assertSame( 'eta_invalid_verdict', $this->data( $missing )['code'] );

		$all_personal = array_map(
			static fn ( array $hold ): array => array(
				'hold_id' => $hold['hold_id'],
				'verdict' => 'personal',
			),
			$detail['holds']
		);
		$not_found    = $this->call(
			$this->checker->ID,
			'POST',
			"/privacy/checks/request/{$id}",
			array(
				'revision' => $detail['revision'],
				'holds'    => $all_personal,
				'remove'   => array( array( 'text' => 'Avenida que não existe' ) ),
			)
		);
		$this->assertSame( 'eta_remove_not_found', $this->data( $not_found )['code'] );

		wp_set_current_user( $this->author->ID );
		MessageChanges::edit_request( $id, $this->author->ID, 'Título', 'Agora escrevo outra coisa, @maria_s.' );

		$stale = $this->call(
			$this->checker->ID,
			'POST',
			"/privacy/checks/request/{$id}",
			array(
				'revision' => $detail['revision'],
				'holds'    => $all_personal,
			)
		);
		$this->assertSame( 409, $stale->get_status() );
		$this->assertSame( 'eta_changed', $this->data( $stale )['code'] );
	}

	public function test_the_writer_edits_with_the_held_passages_back_and_the_old_ones_stay_in_history(): void {
		PrivacyChecks::enable();
		$id = $this->request();

		$this->assertSame( self::SUSPECT, PrivacyChecks::for_writer( 'request', $id, $this->content( $id ) ) );

		wp_set_current_user( $this->author->ID );
		MessageChanges::edit_request( $id, $this->author->ID, 'Título', 'Só o meu insta: maria.silva' );

		$this->assertSame( array( 'maria.silva' ), array_column( PrivacyChecks::holds( 'request', $id ), 'original' ) );
		$versions = MessageHistory::request_versions( $id );
		$this->assertSame( array( 'nove oito sete seis cinco quatro três dois', 'maria.silva' ), $versions[0]['held'] );
	}

	public function test_deleting_a_held_reply_ends_its_check_and_keeps_the_passages(): void {
		PrivacyChecks::enable();
		$id = $this->request( 'Texto comum.' );
		PrivacyChecks::complete( 'request', $id, $this->checker->ID, array(), array(), null );
		$reply = Replies::add( $id, $this->author->ID, 'Me chama no @maria_s' );
		$this->assertIsInt( $reply );
		$this->assertTrue( PrivacyChecks::request_pending( $id ) );

		wp_set_current_user( $this->author->ID );
		MessageChanges::delete_reply( $reply, $this->author->ID );

		$this->assertFalse( PrivacyChecks::request_pending( $id ) );
		$this->assertSame( array( '@maria_s' ), MessageHistory::reply_versions( $reply )[0]['held'] );
	}

	public function test_an_administrator_finishes_a_late_check_in_the_panel(): void {
		PrivacyChecks::enable();
		$id    = $this->request();
		$admin = $this->new_user( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin->ID );
		$holds = PrivacyChecks::holds( 'request', $id );

		$_POST['eta_privacy_complete']     = 'request:' . $id;
		$_POST['_eta_admin_privacy_nonce'] = wp_create_nonce( HelpRequestsAdmin::PRIVACY_ACTION );
		$_POST['eta_privacy']              = array(
			'request:' . $id => array(
				$holds[0]['id'] => 'personal',
				$holds[1]['id'] => 'safe',
			),
		);
		HelpRequestsAdmin::privacy_on_save( $id );
		unset( $_POST['eta_privacy'], $_POST['_eta_admin_privacy_nonce'] );

		$this->assertFalse( PrivacyChecks::request_pending( $id ) );
		$this->assertStringContainsString( 'maria.silva', $this->content( $id ) );
		$this->assertStringNotContainsString( 'nove oito', $this->content( $id ) );
	}

	public function test_late_checks_alert_the_administrator_once_without_content(): void {
		PrivacyChecks::enable();
		$id = $this->request();
		update_post_meta( $id, PrivacyChecks::REQUEST_META, time() - HOUR_IN_SECONDS );

		$this->assertSame( 1, PrivacyChecks::alert_late() );
		$email = $this->last_email();
		$this->assertStringNotContainsString( 'maria', $email['body'] );
		$this->assertStringNotContainsString( 'Título', $email['body'] );
		$this->assertSame( 0, PrivacyChecks::alert_late(), 'Once per waiting period.' );
	}

	public function test_privacy_agents_may_use_application_passwords(): void {
		$this->assertTrue( Hardening::application_passwords( true, $this->checker ) );
		$this->assertFalse( Hardening::application_passwords( true, $this->author ) );
		$this->assertSame( Type::AWAITING_TRIAGE, get_post_status( $this->request( 'Texto.' ) ) );
	}
}
