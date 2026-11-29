<?php
/**
 * Integration tests: search, filters and pages of the request lists.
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
use EuTeAjudo\HelpRequests\Lists;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\TriageTerms;
use EuTeAjudo\Helpers\HelperApplications;
use EuTeAjudo\Helpers\Participation;
use EuTeAjudo\Migrations;
use EuTeAjudo\Tests\Integration\TestCase;

/**
 * My requests, Requests waiting for help and Conversations I follow with many items.
 */
final class ListsTest extends TestCase {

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
	 * Creates a request, with a Summary when given.
	 *
	 * @param string $title    Title.
	 * @param string $summary  Summary.
	 * @param string $category Main category.
	 */
	private function request( string $title, string $summary = '', string $category = 'emotional' ): int {
		$id = HelpRequests::create( $this->author->ID, $title, 'Texto.' );
		$this->assertIsInt( $id );
		if ( '' !== $summary ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_excerpt' => $summary,
				)
			);
			update_post_meta( $id, AgentWork::MAIN_CATEGORY_META, $category );
		}
		return $id;
	}

	/**
	 * IDs of a list result.
	 *
	 * @param array{items: \WP_Post[]} $result Result.
	 * @return int[]
	 */
	private function ids( array $result ): array {
		return array_map( static fn ( \WP_Post $post ): int => $post->ID, $result['items'] );
	}

	/**
	 * Filters with defaults.
	 *
	 * @param array<string, mixed> $set Values.
	 * @return array<string, mixed>
	 */
	private function filters( array $set ): array {
		return $set + array(
			'busca'        => '',
			'situacao'     => '',
			'categoria'    => '',
			'sem_ajudador' => false,
			'pagina'       => 1,
		);
	}

	public function test_my_requests_search_filter_and_pages(): void {
		for ( $i = 1; $i <= 22; $i++ ) {
			$this->request( 'Pedido número ' . $i );
		}
		$sleep  = $this->request( 'Não consigo dormir' );
		$closed = $this->request( 'Já resolvi' );
		HelpRequests::close( $closed, $this->author->ID, 'better' );
		$answered = $this->request( 'Com resposta' );
		$admin    = $this->new_user( array( 'role' => 'administrator' ) );
		Replies::add( $answered, $admin->ID, 'Estou aqui.' );

		$first = Lists::mine( $this->author->ID, $this->filters( array() ) );
		$this->assertSame( 25, $first['total'] );
		$this->assertSame( 2, $first['pages'] );
		$this->assertCount( Lists::PER_PAGE, $first['items'] );
		$this->assertCount( 5, Lists::mine( $this->author->ID, $this->filters( array( 'pagina' => 2 ) ) )['items'] );

		$this->assertSame( array( $sleep ), $this->ids( Lists::mine( $this->author->ID, $this->filters( array( 'busca' => 'dormir' ) ) ) ) );
		$this->assertSame( array( $closed ), $this->ids( Lists::mine( $this->author->ID, $this->filters( array( 'situacao' => 'encerrado' ) ) ) ) );
		$this->assertSame( array( $answered ), $this->ids( Lists::mine( $this->author->ID, $this->filters( array( 'situacao' => 'nova' ) ) ) ) );
		$this->assertSame( array( $answered ), $this->ids( Lists::mine( $this->author->ID, $this->filters( array( 'situacao' => 'conversa' ) ) ) ) );
	}

	public function test_the_board_filters_by_summary_subject_and_requests_without_a_helper(): void {
		$money = $this->request( 'A', 'Dívidas e medo de perder a casa.', 'financial' );
		$sleep = $this->request( 'B', 'Insônia depois de perder o emprego.', 'emotional' );
		$work  = $this->request( 'C', 'Conflito no trabalho.', 'work-study' );
		$other = $this->new_user( array( 'role' => Roles::HELPER ) );
		Participation::join( $work, $other->ID );

		$board = fn ( array $set ): array => $this->ids( Participation::board( $this->helper->ID, $this->filters( $set ) ) );
		$this->assertSame( array( $sleep ), $board( array( 'busca' => 'insônia' ) ) );
		$this->assertSame( array( $money ), $board( array( 'categoria' => 'financial' ) ) );
		$this->assertSame( array( $money, $sleep ), $board( array( 'sem_ajudador' => true ) ) );

		$application = HelperApplications::submit(
			$this->author->ID,
			array(
				'motivation' => 'x',
				'categories' => "financial\nwork-study",
				'hours'      => 'under_1',
				'example'    => 'x',
				'self_care'  => 'x',
				'agreements' => implode( "\n", HelperApplications::AGREEMENTS ),
			)
		);
		$this->assertIsInt( $application );
		wp_update_post(
			array(
				'ID'          => $application,
				'post_author' => $this->helper->ID,
			)
		);
		update_post_meta( $application, HelperApplications::DECISION_META, HelperApplications::APPROVED );
		$this->assertSame( array( $money, $work ), $board( array( 'categoria' => 'meus' ) ), 'The subjects chosen when applying.' );
	}

	public function test_followed_conversations_filter_by_title_and_situation(): void {
		$open   = $this->request( 'Conversa aberta', 'Resumo um.' );
		$closed = $this->request( 'Conversa encerrada', 'Resumo dois.' );
		Participation::join( $open, $this->helper->ID );
		Participation::join( $closed, $this->helper->ID );
		HelpRequests::close( $closed, $this->author->ID, 'better' );
		update_post_meta( $open, Participation::SEEN_PREFIX . $this->helper->ID, time() - 60 );
		Replies::add( $open, $this->author->ID, 'Escrevi de novo.' );

		$following = fn ( array $set ): array => $this->ids( Participation::following( $this->helper->ID, $this->filters( $set ) ) );
		$this->assertSame( array( $closed ), $following( array( 'situacao' => 'encerrado' ) ) );
		$this->assertSame( array( $open ), $following( array( 'situacao' => 'nova' ) ) );
		$this->assertSame( array( $open ), $following( array( 'busca' => 'aberta' ) ) );
	}

	public function test_page_links_keep_the_search_and_the_tab(): void {
		$html = Lists::pagination(
			'https://example.org/ajudar/',
			$this->filters(
				array(
					'busca'  => 'casa nova',
					'pagina' => 2,
				)
			),
			array( 'ver' => 'acompanho' ),
			3
		);

		$this->assertStringContainsString( 'busca=casa%20nova', $html );
		$this->assertStringContainsString( 'ver=acompanho', $html );
		$this->assertStringContainsString( 'pagina=1', $html );
		$this->assertStringContainsString( 'pagina=3', $html );
		$this->assertSame( '', Lists::pagination( 'https://example.org/', $this->filters( array() ), array(), 1 ), 'One page needs no links.' );
		$this->assertSame( '', Lists::summary( 3, $this->filters( array() ), 'https://example.org/' ), 'No count without a filter.' );
	}
}
