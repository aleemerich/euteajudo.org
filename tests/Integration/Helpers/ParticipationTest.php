<?php
/**
 * Integration tests: Helpers in requests (ADR 0011).
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Integration\Helpers;

use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\Agents\AgentAliases;
use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\Conversations;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType as Type;
use EuTeAjudo\HelpRequests\PrivacyChecks;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\TriageTerms;
use EuTeAjudo\Helpers\Participation;
use EuTeAjudo\Migrations;
use EuTeAjudo\Tests\Integration\TestCase;

/**
 * Board, deciding, joining, replying, leaving and the author's choice about new Helpers.
 */
final class ParticipationTest extends TestCase {

	/**
	 * Author of the requests.
	 *
	 * @var \WP_User
	 */
	private \WP_User $author;

	/**
	 * Helper.
	 *
	 * @var \WP_User
	 */
	private \WP_User $helper;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		Roles::install();
		Migrations::agent_capabilities();
		TriageTerms::install();
		AgentAliases::install();
		Pages::install();
		$this->author = $this->new_user( array( 'role' => Roles::FRIEND ) );
		EmailConfirmation::mark_confirmed( $this->author->ID );
		$this->helper = $this->new_user( array( 'role' => Roles::HELPER ) );
		EmailConfirmation::mark_confirmed( $this->helper->ID );
	}

	/**
	 * A request with a Summary, as after triage.
	 *
	 * @param string $severity Severity slug.
	 * @param string $summary  Summary ('' for not triaged).
	 */
	private function request( string $severity = 'medium', string $summary = 'Perdeu o emprego e não dorme.' ): \WP_Post {
		$id = HelpRequests::create( $this->author->ID, 'Título', 'Texto do pedido.' );
		$this->assertIsInt( $id );
		if ( '' !== $summary ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_excerpt' => $summary,
				)
			);
			update_post_meta( $id, AgentWork::MAIN_CATEGORY_META, 'emotional' );
			wp_set_object_terms( $id, array( 'emotional' ), Type::CATEGORY );
			wp_set_object_terms( $id, array( $severity ), Type::SEVERITY );
		}
		$post = get_post( $id );
		$this->assertInstanceOf( \WP_Post::class, $post );
		return $post;
	}

	/**
	 * IDs on the Helper's board.
	 *
	 * @return int[]
	 */
	private function board(): array {
		return array_map( static fn ( \WP_Post $p ): int => $p->ID, Participation::board( $this->helper->ID, 1 )['items'] );
	}

	public function test_the_board_shows_only_triaged_open_requests_that_are_not_critical(): void {
		$listed      = $this->request();
		$critical    = $this->request( 'critical' );
		$no_summary  = $this->request( 'medium', '' );
		$closed_new  = $this->request();
		$own_request = HelpRequests::create( $this->helper->ID, 'Meu', 'Também preciso.' );
		Participation::set_open_to_new( $closed_new->ID, $this->author->ID, false );

		$this->assertSame( array( $listed->ID ), $this->board() );
		$this->assertFalse( HelpRequests::can_view( $critical->ID, $this->helper->ID ), 'Crisis stays with the Agent and emergency services.' );
		$this->assertFalse( HelpRequests::can_view( $no_summary->ID, $this->helper->ID ) );
		$this->assertFalse( HelpRequests::can_view( $closed_new->ID, $this->helper->ID ) );
		$this->assertIsInt( $own_request );
	}

	public function test_friends_who_are_not_helpers_never_see_other_requests(): void {
		$request = $this->request();
		$friend  = $this->new_user( array( 'role' => Roles::FRIEND ) );

		$this->assertFalse( HelpRequests::can_view( $request->ID, $friend->ID ) );
		$this->assertInstanceOf( \WP_Error::class, Participation::join( $request->ID, $friend->ID ) );
	}

	public function test_a_helper_reads_to_decide_and_each_opening_is_recorded_once_an_hour(): void {
		$request = $this->request();

		$this->assertTrue( HelpRequests::can_view( $request->ID, $this->helper->ID ) );
		Participation::record_view( $request->ID, $this->helper->ID );
		Participation::record_view( $request->ID, $this->helper->ID );

		$this->assertCount( 1, Participation::views( $request->ID ) );
		$this->assertSame( $this->helper->ID, Participation::views( $request->ID )[0]['user'] );
		$this->assertInstanceOf( \WP_Error::class, Replies::add( $request->ID, $this->helper->ID, 'Ainda não entrei.' ), 'Reading is not joining.' );
	}

	public function test_joining_lets_the_helper_reply_and_the_author_and_helper_get_short_emails(): void {
		$request = $this->request();

		$this->assertTrue( Participation::join( $request->ID, $this->helper->ID ) );
		$this->assertSame( array(), $this->board(), 'Joined requests leave the board.' );
		$this->assertSame( array( $request->ID ), array_map( static fn ( \WP_Post $p ): int => $p->ID, Participation::following( $this->helper->ID, 1 )['items'] ) );

		reset_phpmailer_instance();
		$reply = Replies::add( $request->ID, $this->helper->ID, 'Estou aqui com você.' );
		$this->assertIsInt( $reply );
		$this->assertSame( Type::IN_CONVERSATION, get_post_status( $request->ID ) );
		$this->assertSame( $this->author->user_email, $this->last_email()['to'] );

		update_post_meta( $request->ID, Participation::SEEN_PREFIX . $this->helper->ID, time() - 60 ); // Seen a minute ago.
		reset_phpmailer_instance();
		Replies::add( $request->ID, $this->author->ID, 'Obrigado.' );
		$email = $this->last_email();
		$this->assertSame( $this->helper->user_email, $email['to'] );
		$this->assertStringContainsString( Conversations::url( $request, $this->helper->ID ), $email['body'] );
		$this->assertStringNotContainsString( 'Obrigado', $email['body'], 'Never any content.' );
		$this->assertTrue( Participation::has_unseen( $request->ID, $this->helper->ID ) );

		reset_phpmailer_instance();
		Replies::add( $request->ID, $this->author->ID, 'Mais uma coisa.' );
		$this->assertTrue( $this->no_email_sent(), 'One email until the Helper opens the conversation.' );
	}

	public function test_closing_to_new_helpers_keeps_who_is_already_in(): void {
		$request = $this->request();
		Participation::join( $request->ID, $this->helper->ID );
		$late = $this->new_user( array( 'role' => Roles::HELPER ) );

		$this->assertInstanceOf( \WP_Error::class, Participation::set_open_to_new( $request->ID, $this->helper->ID, false ), 'Only the author decides.' );
		$this->assertTrue( Participation::set_open_to_new( $request->ID, $this->author->ID, false ) );

		$this->assertTrue( HelpRequests::can_view( $request->ID, $this->helper->ID ) );
		$refused = Participation::join( $request->ID, $late->ID );
		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'closed_to_new', $refused->get_error_code() );

		Participation::set_open_to_new( $request->ID, $this->author->ID, true );
		$this->assertTrue( Participation::join( $request->ID, $late->ID ) );
	}

	public function test_leaving_ends_replying_but_keeps_what_was_written(): void {
		$request = $this->request();
		Participation::join( $request->ID, $this->helper->ID );
		$reply = Replies::add( $request->ID, $this->helper->ID, 'Uma resposta.' );
		$this->assertIsInt( $reply );

		Participation::leave( $request->ID, $this->helper->ID );

		$this->assertFalse( Participation::is_participant( $request->ID, $this->helper->ID ) );
		$this->assertInstanceOf( \WP_Comment::class, get_comment( $reply ) );
		$this->assertInstanceOf( \WP_Error::class, Replies::add( $request->ID, $this->helper->ID, 'De novo.' ) );
	}

	public function test_helper_texts_go_through_privacy_checks_and_pending_requests_leave_the_board(): void {
		PrivacyChecks::enable();
		$request = $this->request();
		Participation::join( $request->ID, $this->helper->ID );
		$this->assertTrue( PrivacyChecks::needs_check( $this->helper->ID ) );

		$other = $this->request();
		Replies::add( $other->ID, $this->author->ID, 'Me chama no @maria_s' );

		$this->assertNotContains( $other->ID, $this->board() );
	}

	public function test_each_viewer_gets_their_own_address_and_screen(): void {
		$request = $this->request();
		$this->assertStringStartsWith( trailingslashit( Pages::url( Pages::MY_REQUESTS ) ), Conversations::url( $request ) );
		$this->assertStringStartsWith( trailingslashit( Pages::url( Pages::HELP ) ), Conversations::url( $request, $this->helper->ID ) );

		wp_set_current_user( $this->helper->ID );
		$euteajudo_request = $request;
		$euteajudo_viewer  = $this->helper->ID;
		ob_start();
		require dirname( __DIR__, 3 ) . '/plugin/templates/conversation.php';
		$deciding = (string) ob_get_clean();
		$this->assertStringContainsString( 'helper_join', $deciding );
		$this->assertStringNotContainsString( 'name="text"', $deciding, 'No reply box before joining.' );
		$this->assertStringContainsString( 'Perdeu o emprego', $deciding, 'The Summary is shown to Helpers.' );

		wp_set_current_user( $this->author->ID );
		$euteajudo_viewer = $this->author->ID;
		ob_start();
		require dirname( __DIR__, 3 ) . '/plugin/templates/conversation.php';
		$author = (string) ob_get_clean();
		$this->assertStringContainsString( 'helper_access', $author );
		$this->assertStringNotContainsString( 'Perdeu o emprego', $author, 'The author never sees the Summary.' );
	}
}
