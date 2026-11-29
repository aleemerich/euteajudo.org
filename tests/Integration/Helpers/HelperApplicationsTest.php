<?php
/**
 * Integration tests: applications to become a Helper (ADR 0011).
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Integration\Helpers;

use EuTeAjudo\Accounts\AccountDeletion;
use EuTeAjudo\Accounts\AdminAccess;
use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\Admin\HelperApplicationsAdmin;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\TriageTerms;
use EuTeAjudo\Helpers\ApplicationForm;
use EuTeAjudo\Helpers\HelperApplications as Apps;
use EuTeAjudo\Helpers\Helpers;
use EuTeAjudo\Migrations;
use EuTeAjudo\Tests\Integration\TestCase;

/**
 * Applying, deciding, taking the role away and cleaning up.
 */
final class HelperApplicationsTest extends TestCase {

	/**
	 * Friend who applies.
	 *
	 * @var \WP_User
	 */
	private \WP_User $friend;

	/**
	 * Administrator.
	 *
	 * @var \WP_User
	 */
	private \WP_User $admin;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		Roles::install();
		Migrations::agent_capabilities();
		TriageTerms::install();
		Pages::install();
		$this->friend = $this->new_user( array( 'role' => Roles::FRIEND ) );
		EmailConfirmation::mark_confirmed( $this->friend->ID );
		$this->admin = $this->new_user( array( 'role' => 'administrator' ) );
	}

	/**
	 * A complete set of answers.
	 *
	 * @return array<string, string>
	 */
	private function answers(): array {
		return array(
			'motivation'      => 'Já passei por isso e quero estar perto de quem passa. Meu zap é 11912345678.',
			'experience'      => "listening\nhealth\nmade_up",
			'experience_note' => 'Dois anos de voluntariado.',
			'background'      => '',
			'categories'      => "emotional\nwork-study\nnot-a-category",
			'avoid'           => 'luto recente',
			'hours'           => '1_to_3',
			'example'         => 'Eu perceberia. Fico feliz que você escreveu aqui. Se estiver pensando em se machucar, liga 188.',
			'self_care'       => 'Caminho e converso com minha terapeuta.',
			'agreements'      => implode( "\n", Apps::AGREEMENTS ),
			'how_found'       => 'Uma amiga contou.',
		);
	}

	/**
	 * Submits the answers as the friend and returns the application ID.
	 */
	private function apply(): int {
		$id = Apps::submit( $this->friend->ID, $this->answers() );
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_a_complete_application_waits_for_a_decision_and_tells_the_administrator(): void {
		$this->assertSame( 'open', Apps::state( $this->friend->ID )['state'] );

		$id = $this->apply();

		$answers = Apps::answers( $id );
		$this->assertSame( array( 'listening', 'health' ), $answers['experience'], 'Unknown options are dropped.' );
		$this->assertSame( array( 'emotional', 'work-study' ), $answers['categories'] );
		$this->assertStringNotContainsString( '11912345678', (string) $answers['motivation'], 'Personal data is masked here too.' );
		$this->assertSame( 'pending', Apps::state( $this->friend->ID )['state'] );
		$this->assertSame( 'pending', get_post_status( $id ) );

		$email = $this->last_email();
		$this->assertSame( (string) get_option( 'admin_email' ), $email['to'] );
		$this->assertStringNotContainsString( 'voluntariado', $email['body'], 'The email only links to the panel.' );

		$again = Apps::submit( $this->friend->ID, $this->answers() );
		$this->assertInstanceOf( \WP_Error::class, $again );
		$this->assertSame( 'not_allowed', $again->get_error_code() );
	}

	public function test_missing_answers_come_back_one_code_each(): void {
		$answers               = $this->answers();
		$answers['motivation'] = ' ';
		$answers['categories'] = '';
		$answers['agreements'] = 'no_money';

		$result = Apps::submit( $this->friend->ID, $answers );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertEqualsCanonicalizing( array( 'motivation_required', 'categories_required', 'agreements_required' ), $result->get_error_codes() );
	}

	public function test_the_form_keeps_what_was_typed_when_something_is_missing(): void {
		wp_set_current_user( $this->friend->ID );
		$answers            = $this->answers();
		$answers['example'] = '';

		$url = ApplicationForm::submit( $answers );

		$state = $this->form_state( $url );
		$this->assertContains( 'example_required', $state['errors'] );
		$this->assertSame( $answers['self_care'], $state['values']['self_care'] );
	}

	public function test_approving_turns_the_account_into_a_helper_who_can_still_ask_for_help(): void {
		$id = $this->apply();
		reset_phpmailer_instance();

		$this->assertTrue( Apps::approve( $id, $this->admin->ID, 'Boa resposta ao exemplo.' ) );

		$this->assertTrue( user_can( $this->friend->ID, Helpers::CAP ) );
		$this->assertSame( 'helper', Apps::state( $this->friend->ID )['state'] );
		$this->assertSame( $this->friend->user_email, $this->last_email()['to'] );
		$this->assertIsInt( HelpRequests::create( $this->friend->ID, 'Título', 'Também preciso de ajuda.' ) );
		$user = get_userdata( $this->friend->ID );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertTrue( AdminAccess::is_blocked( $user ), 'Helpers stay out of wp-admin.' );
		$this->assertInstanceOf( \WP_Error::class, Apps::decline( $id, $this->admin->ID ), 'A decision is final.' );
	}

	public function test_not_now_lets_the_person_apply_again_after_30_days(): void {
		$id = $this->apply();

		Apps::decline( $id, $this->admin->ID );

		$state = Apps::state( $this->friend->ID );
		$this->assertSame( 'wait', $state['state'] );
		$this->assertGreaterThan( time() + 29 * DAY_IN_SECONDS, $state['until'] );
		$this->assertFalse( user_can( $this->friend->ID, Helpers::CAP ) );

		update_post_meta( $id, Apps::DECIDED_META, time() - 31 * DAY_IN_SECONDS );
		$this->assertSame( 'open', Apps::state( $this->friend->ID )['state'] );
	}

	public function test_the_role_can_be_taken_away(): void {
		$id = $this->apply();
		Apps::approve( $id, $this->admin->ID );

		$this->assertTrue( Apps::revoke( $this->friend->ID, $this->admin->ID ) );

		$this->assertFalse( user_can( $this->friend->ID, Helpers::CAP ) );
		$this->assertSame( Apps::REVOKED, Apps::decision( $id ) );
		$this->assertSame( array( Apps::APPROVED, Apps::REVOKED ), array_column( Apps::decisions( $id ), 'label' ), 'The approval keeps its own record.' );
		$this->assertSame( array( $this->admin->ID, $this->admin->ID ), array_column( Apps::decisions( $id ), 'user' ) );
	}

	public function test_the_administrator_decides_with_the_buttons(): void {
		$id = $this->apply();
		wp_set_current_user( $this->admin->ID );
		$_POST['eta_helper_decision'] = 'approve';
		$_POST['_eta_helper_nonce']   = wp_create_nonce( HelperApplicationsAdmin::ACTION );
		$_POST['eta_helper_note']     = 'Ok.';

		HelperApplicationsAdmin::decide_on_save( $id );
		unset( $_POST['_eta_helper_nonce'], $_POST['eta_helper_note'] );

		$this->assertSame( Apps::APPROVED, Apps::decision( $id ) );
		$this->assertSame( 'Ok.', get_post_meta( $id, Apps::NOTE_META, true ) );
	}

	public function test_applications_are_never_edited_or_deleted_and_outlive_the_account(): void {
		$id = $this->apply();
		$this->assertFalse( user_can( $this->friend->ID, 'edit_post', $id ) );
		$this->assertTrue( user_can( $this->admin->ID, 'edit_post', $id ), 'Administrators open it to read and decide.' );
		$this->assertFalse( user_can( $this->admin->ID, 'delete_post', $id ), 'Not even administrators delete it.' );

		AccountDeletion::delete( $this->friend->ID );

		$this->assertInstanceOf( \WP_Post::class, get_post( $id ), 'It stays as a reference, under the alias.' );
		$this->assertNull( Apps::applicant( $id ) );
	}

	public function test_the_applicant_reads_every_application_as_sent(): void {
		$first = $this->apply();
		Apps::decline( $first, $this->admin->ID, 'Nota interna.' );
		update_post_meta( $first, Apps::DECIDED_META, time() - 31 * DAY_IN_SECONDS );
		$second = $this->apply();

		$this->assertSame( array( $second, $first ), wp_list_pluck( Apps::all_for( $this->friend->ID ), 'ID' ) );

		wp_set_current_user( $this->friend->ID );
		$html = do_blocks( '<!-- wp:euteajudo/helper-application /-->' );
		$this->assertStringContainsString( 'Caminho e converso com minha terapeuta.', $html );
		$this->assertStringNotContainsString( 'Nota interna.', $html, 'The private note stays with administrators.' );
		$this->assertStringContainsString( 'Not approved for now on', $html, 'When and by whom it was decided.' );
		$this->assertStringContainsString( \EuTeAjudo\Accounts\Aliases::label( \EuTeAjudo\Accounts\Aliases::number_of( $this->admin->ID ) ), $html, 'The decider appears by alias.' );
		$this->assertStringNotContainsString( (string) $this->admin->user_email, $html );
	}
}
