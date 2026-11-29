<?php
/**
 * Search, filters and pages for the request lists.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

/**
 * My requests, Requests waiting for help and Conversations I follow can grow to hundreds of
 * items (ADR 0011). Each list reads its search, filters and page from the address, so a filtered
 * page can be reloaded or shared, and renders the same small form and page links.
 */
final class Lists {

	public const PER_PAGE   = 20;
	public const MAX_SEARCH = 100;

	/**
	 * Search, filters and page from the address.
	 *
	 * @return array{busca: string, situacao: string, categoria: string, sem_ajudador: bool, pagina: int}
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list navigation.
		$text = static fn ( string $key ): string => isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		$out  = array(
			'busca'        => mb_substr( trim( $text( 'busca' ) ), 0, self::MAX_SEARCH ),
			'situacao'     => sanitize_key( $text( 'situacao' ) ),
			'categoria'    => sanitize_key( $text( 'categoria' ) ),
			'sem_ajudador' => '1' === $text( 'sem_ajudador' ),
			'pagina'       => isset( $_GET['pagina'] ) ? max( 1, absint( $_GET['pagina'] ) ) : 1,
		);
		// phpcs:enable
		return $out;
	}

	/**
	 * Requests written by a user, newest activity first.
	 *
	 * @param int                  $user_id Author.
	 * @param array<string, mixed> $filters From filters(): busca, situacao (nova, aguardando, conversa, encerrado), pagina.
	 * @return array{items: \WP_Post[], pages: int, total: int}
	 */
	public static function mine( int $user_id, array $filters ): array {
		$statuses = match ( $filters['situacao'] ?? '' ) {
			'aguardando' => array( HelpRequestType::AWAITING_TRIAGE, HelpRequestType::AWAITING_REPLY ),
			'conversa'   => array( HelpRequestType::IN_CONVERSATION ),
			'encerrado'  => array( HelpRequestType::CLOSED ),
			'nova'       => array( HelpRequestType::AWAITING_TRIAGE, HelpRequestType::AWAITING_REPLY, HelpRequestType::IN_CONVERSATION ),
			default      => HelpRequestType::STATUSES,
		};
		$args = array(
			'post_type'   => HelpRequestType::POST_TYPE,
			'post_status' => $statuses,
			'author'      => $user_id,
			'orderby'     => 'modified',
			'order'       => 'DESC',
		) + self::search( (string) ( $filters['busca'] ?? '' ), 'post_title' );
		if ( 'nova' === ( $filters['situacao'] ?? '' ) ) {
			// "New reply" depends on each request's last visit, so it is worked out here; an
			// author has few open requests.
			return self::slice( array_filter( self::all( $args ), static fn ( \WP_Post $post ): bool => HelpRequests::has_unseen_reply( $post->ID ) ), (int) ( $filters['pagina'] ?? 1 ) );
		}
		return self::page( $args, (int) ( $filters['pagina'] ?? 1 ) );
	}

	/**
	 * WP_Query arguments for a search in one column ('' searches nothing).
	 *
	 * @param string $search Words.
	 * @param string $column post_title or post_excerpt.
	 * @return array<string, mixed>
	 */
	public static function search( string $search, string $column ): array {
		return '' === $search ? array() : array(
			's'              => $search,
			'search_columns' => array( $column ),
		);
	}

	/**
	 * One page of a query.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @param int                  $page Page, from 1.
	 * @return array{items: \WP_Post[], pages: int, total: int}
	 */
	public static function page( array $args, int $page ): array {
		$query = new \WP_Query(
			$args + array(
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, $page ),
			)
		);
		return array(
			'items' => array_values( array_filter( $query->posts, static fn ( $post ): bool => $post instanceof \WP_Post ) ),
			'pages' => (int) $query->max_num_pages,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Every result of a query, for lists filtered in PHP.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return \WP_Post[]
	 */
	public static function all( array $args ): array {
		$query = new \WP_Query( $args + array( 'posts_per_page' => 500 ) ); // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- One person's requests or followed conversations, filtered by last visit.
		return array_values( array_filter( $query->posts, static fn ( $post ): bool => $post instanceof \WP_Post ) );
	}

	/**
	 * One page of an already filtered list.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @param int        $page  Page, from 1.
	 * @return array{items: \WP_Post[], pages: int, total: int}
	 */
	public static function slice( array $posts, int $page ): array {
		$posts = array_values( $posts );
		return array(
			'items' => array_slice( $posts, ( max( 1, $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE ),
			'pages' => (int) ceil( count( $posts ) / self::PER_PAGE ),
			'total' => count( $posts ),
		);
	}

	/**
	 * The search and filter form. It sends a GET to the same page, keeping $hidden.
	 *
	 * @param string                                                              $action      Page address.
	 * @param string                                                              $label       Label of the search field.
	 * @param array<string, mixed>                                                $filters     Current filters.
	 * @param array<string, array{label: string, options: array<string, string>}> $selects Select fields by name.
	 * @param array<string, string>                                               $hidden      Hidden fields.
	 * @param bool                                                                $no_helper   Whether to show "no Helper yet".
	 */
	public static function form( string $action, string $label, array $filters, array $selects, array $hidden = array(), bool $no_helper = false ): string {
		$html = '<form class="eta-filters" method="get" action="' . esc_url( $action ) . '" role="search">';
		foreach ( $hidden as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		$html .= '<div class="eta-filter"><label for="eta-filter-search">' . esc_html( $label ) . '</label>'
			. '<input id="eta-filter-search" name="busca" type="search" maxlength="' . (int) self::MAX_SEARCH . '" value="' . esc_attr( (string) ( $filters['busca'] ?? '' ) ) . '"></div>';
		foreach ( $selects as $name => $select ) {
			$html .= '<div class="eta-filter"><label for="eta-filter-' . esc_attr( $name ) . '">' . esc_html( $select['label'] ) . '</label><select id="eta-filter-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
			foreach ( $select['options'] as $value => $text ) {
				$html .= '<option value="' . esc_attr( $value ) . '"' . selected( (string) ( $filters[ $name ] ?? '' ), $value, false ) . '>' . esc_html( $text ) . '</option>';
			}
			$html .= '</select></div>';
		}
		if ( $no_helper ) {
			$html .= '<label class="eta-choice eta-filter-check"><input type="checkbox" name="sem_ajudador" value="1"' . checked( ! empty( $filters['sem_ajudador'] ), true, false ) . '> ' . esc_html__( 'Only requests without a Helper yet', 'euteajudo' ) . '</label>';
		}
		$html .= '<button class="eta-button eta-button-quiet wp-element-button" type="submit">' . esc_html__( 'Search', 'euteajudo' ) . '</button></form>';
		return $html;
	}

	/**
	 * Whether any search or filter is on.
	 *
	 * @param array<string, mixed> $filters Current filters.
	 */
	public static function is_filtered( array $filters ): bool {
		return '' !== ( $filters['busca'] ?? '' ) || '' !== ( $filters['situacao'] ?? '' ) || '' !== ( $filters['categoria'] ?? '' ) || ! empty( $filters['sem_ajudador'] );
	}

	/**
	 * "12 requests found" for a filtered list, or nothing when no filter is on.
	 *
	 * @param int                  $total   Results.
	 * @param array<string, mixed> $filters Current filters.
	 * @param string               $clear   Address without filters.
	 */
	public static function summary( int $total, array $filters, string $clear ): string {
		if ( ! self::is_filtered( $filters ) ) {
			return '';
		}
		/* translators: %d: number of results. */
		$found = sprintf( _n( '%d result', '%d results', $total, 'euteajudo' ), $total );
		return '<p class="eta-note" role="status">' . esc_html( $found ) . ' · <a href="' . esc_url( $clear ) . '">' . esc_html__( 'Clear search', 'euteajudo' ) . '</a></p>';
	}

	/**
	 * Previous and next links that keep the search and filters.
	 *
	 * @param string                $base    Page address.
	 * @param array<string, mixed>  $filters Current filters.
	 * @param array<string, string> $keep   Other arguments to keep (e.g. the tab).
	 * @param int                   $pages   Number of pages.
	 */
	public static function pagination( string $base, array $filters, array $keep, int $pages ): string {
		$page = (int) ( $filters['pagina'] ?? 1 );
		if ( $pages <= 1 ) {
			return '';
		}
		$args  = array_filter(
			$keep + array(
				'busca'        => (string) ( $filters['busca'] ?? '' ),
				'situacao'     => (string) ( $filters['situacao'] ?? '' ),
				'categoria'    => (string) ( $filters['categoria'] ?? '' ),
				'sem_ajudador' => empty( $filters['sem_ajudador'] ) ? '' : '1',
			),
			static fn ( string $value ): bool => '' !== $value
		);
		$link  = static fn ( int $to, string $text ): string => '<a href="' . esc_url( add_query_arg( array_map( 'rawurlencode', $args + array( 'pagina' => (string) $to ) ), $base ) ) . '">' . esc_html( $text ) . '</a>';
		$html  = '<nav class="eta-pages" aria-label="' . esc_attr__( 'Pages', 'euteajudo' ) . '">';
		$html .= $page > 1 ? $link( $page - 1, __( 'Previous', 'euteajudo' ) ) : '<span></span>';
		/* translators: 1: current page, 2: number of pages. */
		$html .= '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'euteajudo' ), $page, $pages ) ) . '</span>';
		$html .= $page < $pages ? $link( $page + 1, __( 'Next', 'euteajudo' ) ) : '<span></span>';
		return $html . '</nav>';
	}
}
