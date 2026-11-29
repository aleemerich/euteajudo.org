<?php
/**
 * Integration tests: editing and deleting with full history.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Integration\HelpRequests;

use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\Agents\AgentAliases;
use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType as Type;
use EuTeAjudo\HelpRequests\MessageChanges;
use EuTeAjudo\HelpRequests\MessageHistory;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\RequestForms;
use EuTeAjudo\HelpRequests\TriageTerms;
use EuTeAjudo\Migrations;
use EuTeAjudo\Tests\Integration\TestCase;
use WP_REST_Request;

/**
 * A text can change while no one else has written after it (ADR 0009); every version stays.
 */
final class MessageChangesTest extends TestCase {

	/**
	 * Author of the request.
	 *
	 * @var \WP_User
	 */
	private \WP_User $author;

	/**
	 * Administrator who helps.
	 *
	 * @var \WP_User
	 */
	private \WP_User $helper;

	/**
	 * Request under test.
	 *
	 * @var int
	 */
	private int $request = 0;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		Pages::install();
		AgentAliases::install();
		$this->author = $this->new_user( array( 'role' => Roles::FRIEND ) );
		EmailConfirmation::mark_confirmed( $this->author->ID );
		$this->helper = $this->new_user( array( 'role' => 'administrator' ) );
		$id           = HelpRequests::create( $this->author->ID, 'Título', 'Texto do pedido' );
		$this->assertIsInt( $id );
		$this->request = $id;
	}

	/**
	 * Adds a reply and returns its ID.
	 *
	 * @param int    $user_id Writer.
	 * @param string $text    Text.
	 */
	private function reply( int $user_id, string $text ): int {
		$id = Replies::add( $this->request, $user_id, $text );
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Loads the request.
	 */
	private function post(): \WP_Post {
		$post = get_post( $this->request );
		$this->assertInstanceOf( \WP_Post::class, $post );
		return $post;
	}

	/**
	 * Loads a reply.
	 *
	 * @param int $id Reply ID.
	 */
	private function comment( int $id ): \WP_Comment {
		$comment = get_comment( $id );
		$this->assertInstanceOf( \WP_Comment::class, $comment );
		return $comment;
	}

	/**
	 * Error code of a result, or "ok".
	 *
	 * @param true|\WP_Error $result Result.
	 */
	private function code( true|\WP_Error $result ): string {
		return is_wp_error( $result ) ? (string) $result->get_error_code() : 'ok';
	}

	public function test_the_author_edits_the_request_until_someone_answers(): void {
		HelpRequests::set_status( $this->request, Type::AWAITING_REPLY ); // Already triaged.

		$result = MessageChanges::edit_request( $this->request, $this->author->ID, 'Título novo', 'Texto novo, meu e-mail é a@b.com' );

		$this->assertSame( 'ok', $this->code( $result ) );
		$post = $this->post();
		$this->assertSame( 'Título novo', $post->post_title );
		$this->assertStringNotContainsString( 'a@b.com', $post->post_content, 'Edits are masked like new text.' );
		$this->assertSame( Type::AWAITING_TRIAGE, $post->post_status, 'Changed words need a new triage.' );
		$versions = MessageHistory::request_versions( $this->request );
		$this->assertSame( 'Texto do pedido', $versions[0]['content'] );
		$this->assertSame( $this->author->ID, $versions[0]['user'] );
		$this->assertGreaterThan( 0, MessageHistory::request_edited_at( $post ) );

		$this->reply( $this->helper->ID, 'Estou aqui.' );
		$this->assertSame( 'not_editable', $this->code( MessageChanges::edit_request( $this->request, $this->author->ID, 'T', 'X' ) ) );
	}

	public function test_only_the_writer_changes_a_text_and_never_on_a_closed_request(): void {
		$mine = $this->reply( $this->author->ID, 'Mais uma coisa.' );

		$this->assertSame( 'not_allowed', $this->code( MessageChanges::edit_request( $this->request, $this->helper->ID, 'T', 'X' ) ) );
		$this->assertSame( 'not_allowed', $this->code( MessageChanges::edit_reply( $mine, $this->helper->ID, 'X' ) ) );
		$this->assertSame( 'not_allowed', $this->code( MessageChanges::delete_reply( $mine, $this->helper->ID ) ) );
		$this->assertSame( 'edit_empty', $this->code( MessageChanges::edit_reply( $mine, $this->author->ID, '  ' ) ) );

		HelpRequests::close( $this->request, $this->author->ID, 'better' );
		$this->assertSame( 'closed', $this->code( MessageChanges::edit_reply( $mine, $this->author->ID, 'X' ) ) );
		$this->assertSame( 'closed', $this->code( MessageChanges::delete_reply( $mine, $this->author->ID ) ) );
	}

	public function test_consecutive_texts_of_the_author_stay_editable_until_an_answer(): void {
		$first  = $this->reply( $this->author->ID, 'Primeira.' );
		$second = $this->reply( $this->author->ID, 'Segunda.' );

		$this->assertTrue( MessageChanges::can_change_reply( $this->comment( $first ), $this->author->ID ) );
		$this->assertTrue( MessageChanges::can_edit_request( $this->post(), $this->author->ID ) );

		$this->reply( $this->helper->ID, 'Resposta.' );
		$this->assertFalse( MessageChanges::can_change_reply( $this->comment( $first ), $this->author->ID ) );
		$this->assertFalse( MessageChanges::can_change_reply( $this->comment( $second ), $this->author->ID ) );
	}

	public function test_deleting_a_follow_up_keeps_its_text_only_in_the_history(): void {
		$this->reply( $this->helper->ID, 'Estou aqui.' );
		$follow_up = $this->reply( $this->author->ID, 'Me arrependi disso.' );
		MessageChanges::edit_reply( $follow_up, $this->author->ID, 'Me arrependi disso, versão 2.' );

		$this->assertSame( 'ok', $this->code( MessageChanges::delete_reply( $follow_up, $this->author->ID ) ) );

		$comment = $this->comment( $follow_up );
		$this->assertSame( '', $comment->comment_content, 'Nothing that reads comments can show it.' );
		$this->assertGreaterThan( 0, MessageHistory::deleted_at( $follow_up ) );
		$versions = MessageHistory::reply_versions( $follow_up );
		$this->assertSame( array( 'Me arrependi disso.', 'Me arrependi disso, versão 2.' ), array_column( $versions, 'content' ) );
		$this->assertSame( array( MessageHistory::EDITED, MessageHistory::DELETED ), array_column( $versions, 'action' ) );
		$this->assertSame( Type::IN_CONVERSATION, get_post_status( $this->request ), 'The answer is the latest message again.' );
		$this->assertFalse( MessageChanges::can_change_reply( $comment, $this->author->ID ), 'A deleted text cannot change again.' );
	}

	public function test_the_helper_changes_a_reply_until_the_author_writes_again(): void {
		$this->reply( $this->author->ID, 'Ainda estou mal.' );
		$answer = $this->reply( $this->helper->ID, 'Respostta com erro.' );

		$this->assertSame( 'ok', $this->code( MessageChanges::edit_reply( $answer, $this->helper->ID, 'Resposta corrigida.' ) ) );
		$this->assertSame( Type::IN_CONVERSATION, get_post_status( $this->request ), 'A helper edit does not move the status.' );
		$this->assertGreaterThan( 0, MessageHistory::reply_edited_at( $this->comment( $answer ) ) );

		$this->assertSame( 'ok', $this->code( MessageChanges::delete_reply( $answer, $this->helper->ID ) ) );
		$this->assertSame( Type::AWAITING_TRIAGE, get_post_status( $this->request ), 'The author is waiting for an answer again.' );
		$this->assertFalse( HelpRequests::has_unseen_reply( $this->request ), 'A deleted reply is not a new reply.' );
		$this->assertTrue( MessageChanges::can_edit_request( $this->post(), $this->author->ID ), 'With the answer gone, the author may edit again.' );

		$late = $this->reply( $this->helper->ID, 'Outra resposta.' );
		$this->reply( $this->author->ID, 'Obrigado.' );
		$this->assertSame( 'not_editable', $this->code( MessageChanges::edit_reply( $late, $this->helper->ID, 'X' ) ) );
	}

	public function test_a_deleted_reply_cannot_be_thanked(): void {
		$answer = $this->reply( $this->helper->ID, 'Resposta.' );
		MessageChanges::delete_reply( $answer, $this->helper->ID );

		$this->assertFalse( Replies::toggle_thanks( $answer, $this->author->ID ) );
	}

	public function test_an_author_change_ends_the_agent_reservation_and_the_api_hides_deleted_text(): void {
		TriageTerms::install();
		Roles::install();
		Migrations::agent_capabilities();
		$agent     = $this->new_user( array( 'role' => Roles::AGENT ) );
		$follow_up = $this->reply( $this->author->ID, 'Texto que vou apagar.' );
		$this->assertIsInt( AgentWork::reserve( $this->request, $agent->ID ) );
		$read_up_to = AgentWork::last_author_message_id( $this->post() );

		MessageChanges::delete_reply( $follow_up, $this->author->ID );

		$this->assertFalse( AgentWork::holds( $this->request, $agent->ID ), 'The Agent must read the request again.' );
		$this->assertSame( 0, AgentWork::last_author_message_id( $this->post() ), 'Deleted texts are not the latest message.' );
		$reply = AgentWork::reply( $this->request, $agent->ID, 'Resposta ao texto antigo.', $read_up_to );
		$this->assertInstanceOf( \WP_Error::class, $reply );

		wp_set_current_user( $agent->ID );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/euteajudo/v1/requests/' . $this->request ) );
		$data     = $response->get_data();
		$this->assertIsArray( $data );
		$deleted = $data['messages'][1];
		$this->assertTrue( $deleted['deleted'] );
		$this->assertSame( '', $deleted['text'] );
		$this->assertStringNotContainsString( 'Texto que vou apagar', (string) wp_json_encode( $data ) );
	}

	public function test_forms_edit_and_delete_and_return_to_the_message(): void {
		wp_set_current_user( $this->author->ID );
		$code = $this->post()->post_name;
		$mine = $this->reply( $this->author->ID, 'Original.' );

		$edited = RequestForms::edit_reply(
			array(
				'code'  => $code,
				'reply' => (string) $mine,
				'text'  => 'Editado.',
			)
		);
		$this->assertStringEndsWith( '#reply-' . $mine, $edited );
		$this->assertSame( 'Editado.', $this->comment( $mine )->comment_content );

		$deleted = RequestForms::delete_reply(
			array(
				'code'  => $code,
				'reply' => (string) $mine,
			)
		);
		$this->assertStringEndsWith( '#reply-' . $mine, $deleted );
		$this->assertTrue( MessageHistory::is_deleted( $mine ) );

		$this->reply( $this->helper->ID, 'Resposta.' );
		$refused = RequestForms::edit_request(
			array(
				'code'  => $code,
				'title' => 'T',
				'body'  => 'X',
			)
		);
		$this->assertStringContainsString( 'eta_auth_error=not_editable', $refused );
	}

	public function test_the_old_single_original_moves_into_the_history(): void {
		$reply = $this->reply( $this->author->ID, 'Atual.' );
		update_post_meta( $this->request, '_eta_original_title', 'Título antigo' );
		update_post_meta( $this->request, '_eta_original_content', 'Texto antigo' );
		update_post_meta(
			$this->request,
			'_eta_edit_log',
			array(
				array(
					'user'   => $this->helper->ID,
					'time'   => 1000,
					'fields' => array( 'content' ),
				),
			)
		);
		update_comment_meta( $reply, '_eta_original_content', 'Resposta antiga' );
		update_comment_meta( $reply, '_eta_edited_by', $this->helper->ID );
		update_comment_meta( $reply, '_eta_edited_at', 2000 );

		MessageHistory::import_legacy_audit();
		MessageHistory::import_legacy_audit();

		$request_versions = MessageHistory::request_versions( $this->request );
		$this->assertCount( 1, $request_versions );
		$this->assertSame( 'Texto antigo', $request_versions[0]['content'] );
		$this->assertSame( 1000, $request_versions[0]['time'] );
		$reply_versions = MessageHistory::reply_versions( $reply );
		$this->assertCount( 1, $reply_versions );
		$this->assertSame( 'Resposta antiga', $reply_versions[0]['content'] );
		$this->assertSame( '', get_post_meta( $this->request, '_eta_original_content', true ) );
	}
}
