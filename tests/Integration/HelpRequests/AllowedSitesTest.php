<?php
/**
 * Integration tests: allowed sites for links.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Integration\HelpRequests;

use EuTeAjudo\Accounts\EmailConfirmation;
use EuTeAjudo\Accounts\Roles;
use EuTeAjudo\HelpRequests\AllowedSites;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\SupportServices\SupportServices;
use EuTeAjudo\Tests\Integration\TestCase;

/**
 * Links stay only for listed sites and support service sites, and show as safe links.
 */
final class AllowedSitesTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		AllowedSites::install();
		SupportServices::install();
	}

	public function test_hosts_join_the_list_and_the_support_services(): void {
		$hosts = AllowedSites::hosts();

		$this->assertContains( 'gov.br', $hosts );
		$this->assertContains( 'cvv.org.br', $hosts );
		$this->assertContains( 'podefalar.org.br', $hosts, 'The www. of the service address is dropped.' );
	}

	public function test_the_list_is_cleaned_one_site_per_line(): void {
		$this->assertSame(
			array( 'mapadasaudemental.com.br', 'gov.br' ),
			AllowedSites::sanitize( "https://www.mapadasaudemental.com.br/inicio\n\n not a site \ngov.br\nGOV.BR" )
		);
	}

	public function test_replies_keep_allowed_links_and_show_them_as_safe_links(): void {
		$author = $this->new_user( array( 'role' => Roles::FRIEND ) );
		EmailConfirmation::mark_confirmed( $author->ID );
		$admin   = $this->new_user( array( 'role' => 'administrator' ) );
		$request = HelpRequests::create( $author->ID, 'Título', 'Texto' );
		$this->assertIsInt( $request );

		$id = Replies::add( $request, $admin->ID, 'Veja https://cvv.org.br/chat e não https://instagram.com/alguem' );
		$this->assertIsInt( $id );
		$reply = get_comment( $id );
		$this->assertInstanceOf( \WP_Comment::class, $reply );

		$this->assertStringContainsString( 'https://cvv.org.br/chat', $reply->comment_content );
		$this->assertStringNotContainsString( 'instagram', $reply->comment_content );
		$html = View::paragraphs( $reply->comment_content );
		$this->assertStringContainsString( '<a href="https://cvv.org.br/chat" target="_blank" rel="noopener noreferrer nofollow">https://cvv.org.br/chat</a>', $html );
	}

	public function test_markup_around_a_link_stays_escaped(): void {
		$html = View::paragraphs( 'Veja <b>cvv.org.br/x</b> e "gov.br/y"' );

		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;<a href="https://cvv.org.br/x" target="_blank" rel="noopener noreferrer nofollow">cvv.org.br/x</a>&lt;/b&gt;', $html );
		$this->assertStringContainsString( '&quot;<a href="https://gov.br/y" target="_blank" rel="noopener noreferrer nofollow">gov.br/y</a>&quot;', $html );
	}
}
