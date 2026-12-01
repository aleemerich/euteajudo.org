<?php
/**
 * Integration tests: Desconforto, Afastamento and Denúncia (ADR 0011).
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Integration\Helpers;

use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\Admin\HelpRequestsAdmin;
use EuTeAjudo\Agents\AgentAliases;
use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\Reports;
use EuTeAjudo\HelpRequests\TriageTerms;
use EuTeAjudo\Helpers\Discomforts;
use EuTeAjudo\Helpers\Participation;
use EuTeAjudo\Migrations;
use EuTeAjudo\Tests\Integration\TestCase;

/**
 * The author's discomfort, silent removal and reports from both sides.
 */
final class DiscomfortsAndReportsTest extends TestCase {

	/**
	 * Author.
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
	 * A request on the board, with the Helper in it and one reply from them.
	 *
	 * @return array{0: int, 1: int} Request ID and the Helper's reply ID.
	 */
	private function conversation(): array {
		$id = HelpRequests::create( $this->author->ID, 'Título', 'Texto do pedido.' );
		$this->assertIsInt( $id );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => 'Resumo.',
			)
		);
		update_post_meta( $id, AgentWork::MAIN_CATEGORY_META, 'emotional' );
		Participation::join( $id, $this->helper->ID );
		$reply = Replies::add( $id, $this->helper->ID, 'Uma resposta que incomodou.' );
		$this->assertIsInt( $reply );
		reset_phpmailer_instance();
		return array( $id, $reply );
	}

	public function test_only_the_author_marks_discomfort_and_only_on_helper_replies(): void {
		[ $id, $reply ] = $this->conversation();
		$own            = Replies::add( $id, $this->author->ID, 'Minha resposta.' );
		$admin          = $this->new_user( array( 'role' => 'administrator' ) );
		$site           = Replies::add( $id, $admin->ID, 'Resposta do site.' );
		$this->assertIsInt( $own );
		$this->assertIsInt( $site );

		$comment = get_comment( $reply );
		$this->assertInstanceOf( \WP_Comment::class, $comment );
		$this->assertFalse( Discomforts::can_mark( $comment, $this->helper->ID ) );
		$this->assertTrue( Discomforts::can_mark( $comment, $this->author->ID ) );
		$this->assertInstanceOf( \WP_Error::class, Discomforts::mark( $own, $this->author->ID, false ) );
		$this->assertInstanceOf( \WP_Error::class, Discomforts::mark( $site, $this->author->ID, false ), 'Agent and site replies get no discomfort.' );
	}

	public function test_just_recording_keeps_the_helper_and_tells_only_the_administrator(): void {
		[ $id, $reply ] = $this->conversation();

		$this->assertTrue( Discomforts::mark( $reply, $this->author->ID, false ) );

		$this->assertTrue( Participation::is_participant( $id, $this->helper->ID ) );
		$this->assertSame( 1, Discomforts::count( $this->helper->ID ) );
		$email = $this->last_email();
		$this->assertSame( (string) get_option( 'admin_email' ), $email['to'] );
		$this->assertStringNotContainsString( 'incomodou', $email['body'] );
		$this->assertInstanceOf( \WP_Error::class, Discomforts::mark( $reply, $this->author->ID, true ), 'Once per reply.' );
	}

	public function test_removal_is_silent_and_the_helper_sees_the_request_closed_up_to_then(): void {
		[ $id, $reply ] = $this->conversation();

		Discomforts::mark( $reply, $this->author->ID, true );
		$email = $this->last_email();
		$this->assertNotSame( $this->helper->user_email, $email['to'], 'The Helper is never told.' );

		$this->assertFalse( Participation::is_participant( $id, $this->helper->ID ) );
		$this->assertTrue( Participation::is_removed( $id, $this->helper->ID ) );
		$this->assertTrue( HelpRequests::can_view( $id, $this->helper->ID ), 'They still find it, closed.' );
		$this->assertInstanceOf( \WP_Error::class, Replies::add( $id, $this->helper->ID, 'De novo.' ) );
		$this->assertInstanceOf( \WP_Error::class, Participation::join( $id, $this->helper->ID ) );
		$this->assertNotContains( $id, array_map( static fn ( \WP_Post $p ): int => $p->ID, Participation::board( $this->helper->ID )['items'] ) );

		$post = get_post( $id );
		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertTrue( Participation::looks_closed( $post, $this->helper->ID ) );
		$this->assertSame( array( $id ), array_map( static fn ( \WP_Post $p ): int => $p->ID, Participation::following( $this->helper->ID, array( 'situacao' => 'encerrado' ) )['items'] ) );

		global $wpdb;
		$later = Replies::add( $id, $this->author->ID, 'Escrevi depois.' );
		$this->assertIsInt( $later );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test setup: the reply comes a minute after the removal.
		$wpdb->update( $wpdb->comments, array( 'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ), array( 'comment_ID' => $later ) );
		clean_comment_cache( $later );
		wp_set_current_user( $this->helper->ID );
		$euteajudo_request = $post;
		$euteajudo_viewer  = $this->helper->ID;
		ob_start();
		require dirname( __DIR__, 3 ) . '/plugin/templates/conversation.php';
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'This conversation is closed.', $html );
		$this->assertStringNotContainsString( 'Escrevi depois', $html, 'Nothing written after the removal.' );
		$this->assertStringNotContainsString( 'name="text"', $html );
	}

	public function test_three_discomforts_across_requests_alert_the_administrator(): void {
		for ( $i = 1; $i <= 3; $i++ ) {
			[ , $reply ] = $this->conversation();
			Discomforts::mark( $reply, $this->author->ID, false );
		}

		$this->assertSame( 3, Discomforts::count( $this->helper->ID ) );
		$this->assertStringContainsString( '3', $this->last_email()['body'] );
		$this->assertStringContainsString( 'several', $this->last_email()['subject'] );
	}

	public function test_reports_go_both_ways_and_reach_the_administrator(): void {
		[ $id, $reply ] = $this->conversation();
		$own            = Replies::add( $id, $this->author->ID, 'Me liga, passa seu número.' );
		$this->assertIsInt( $own );

		$this->assertTrue( Reports::report( 'reply', $reply, $this->author->ID, 'contact', 'Pediu meu telefone 11912345678.' ) );
		$this->assertTrue( Reports::report( 'request', $id, $this->helper->ID, 'scam', '' ) );
		$this->assertTrue( Reports::report( 'reply', $own, $this->helper->ID, 'contact', '' ) );

		$this->assertStringNotContainsString( '11912345678', Reports::of( 'reply', $reply )[0]['note'], 'Notes are masked too.' );
		$this->assertTrue( Reports::unseen( $id ) );
		$this->assertStringNotContainsString( 'telefone', $this->last_email()['body'] );

		$this->assertFalse( Reports::can_report( 'reply', $reply, $this->author->ID ), 'Once per person and message.' );
		$this->assertFalse( Reports::can_report( 'reply', $reply, $this->helper->ID ), 'Nobody reports their own message.' );
		$other = $this->new_user( array( 'role' => Roles::HELPER ) );
		$this->assertFalse( Reports::can_report( 'request', $id, $other->ID ), 'Only people in the conversation.' );
		$this->assertInstanceOf( \WP_Error::class, Reports::report( 'reply', $reply, $this->author->ID, 'contact', '' ) );

		$admin = $this->new_user( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin->ID );
		$_POST['_eta_admin_care_nonce'] = wp_create_nonce( HelpRequestsAdmin::CARE_ACTION );
		$_POST['eta_reports_seen']      = '1';
		HelpRequestsAdmin::care_on_save( $id );
		unset( $_POST['_eta_admin_care_nonce'] );
		$this->assertFalse( Reports::unseen( $id ) );
	}

	public function test_the_administrator_removes_a_helper_from_the_panel(): void {
		[ $id ] = $this->conversation();
		$admin  = $this->new_user( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin->ID );
		$_POST['_eta_admin_care_nonce'] = wp_create_nonce( HelpRequestsAdmin::CARE_ACTION );
		$_POST['eta_remove_helper']     = (string) $this->helper->ID;

		HelpRequestsAdmin::care_on_save( $id );
		unset( $_POST['_eta_admin_care_nonce'] );

		$this->assertTrue( Participation::is_removed( $id, $this->helper->ID ) );
	}
}
