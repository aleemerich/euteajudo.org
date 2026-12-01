<?php
/**
 * Help: requests waiting for help, the conversations a Helper follows, or one conversation
 * when the address has a code (ADR 0011).
 *
 * @package EuTeAjudo
 */

use EuTeAjudo\Accounts\Aliases;
use EuTeAjudo\Accounts\Forms\Messages;
use EuTeAjudo\Accounts\Forms\View as FormView;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\Agents\AgentWork;
use EuTeAjudo\HelpRequests\Conversations;
use EuTeAjudo\HelpRequests\HelpRequestType;
use EuTeAjudo\HelpRequests\Lists;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\Helpers\HelperApplications;
use EuTeAjudo\Helpers\Participation;

defined( 'ABSPATH' ) || exit;

if ( ! is_user_logged_in() ) {
	return;
}
$euteajudo_viewer  = get_current_user_id();
$euteajudo_code    = Conversations::current_code();
$euteajudo_request = '' === $euteajudo_code ? null : Conversations::visible_request( $euteajudo_code );
$euteajudo_tab     = isset( $_GET['ver'] ) && 'acompanho' === $_GET['ver'] ? 'following' : 'board'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list navigation.
$euteajudo_filters = Lists::filters();
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'eta-account eta-app' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes. ?>>
<?php if ( null !== $euteajudo_request ) : ?>
	<?php require dirname( __DIR__, 2 ) . '/templates/conversation.php'; ?>
<?php elseif ( ! HelperApplications::is_helper( $euteajudo_viewer ) ) : ?>
	<p><?php esc_html_e( 'This page is for Helpers, Friends approved to answer other Friends\' requests.', 'euteajudo' ); ?></p>
	<p><a href="<?php echo esc_url( Pages::url( Pages::HELPER_APPLICATION ) ); ?>"><?php esc_html_e( 'I want to help', 'euteajudo' ); ?></a></p>
<?php else : ?>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the view helpers.
	echo FormView::error_notice();
	if ( 'left' === Messages::current_step() ) {
		echo FormView::notice( __( 'You stopped following that conversation.', 'euteajudo' ) );
	}
	// phpcs:enable
	$euteajudo_base = Pages::url( Pages::HELP );
	?>
	<nav class="eta-tabs" aria-label="<?php esc_attr_e( 'Help', 'euteajudo' ); ?>">
		<a href="<?php echo esc_url( $euteajudo_base ); ?>"<?php echo 'board' === $euteajudo_tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Requests waiting for help', 'euteajudo' ); ?></a>
		<a href="<?php echo esc_url( add_query_arg( 'ver', 'acompanho', $euteajudo_base ) ); ?>"<?php echo 'following' === $euteajudo_tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Conversations I follow', 'euteajudo' ); ?></a>
	</nav>
	<?php if ( 'board' === $euteajudo_tab ) : ?>
		<?php
		$euteajudo_result = Participation::board( $euteajudo_viewer, $euteajudo_filters );
		$euteajudo_cats   = array(
			''     => __( 'All subjects', 'euteajudo' ),
			'meus' => __( 'The subjects I chose', 'euteajudo' ),
		);
		$euteajudo_terms  = get_terms(
			array(
				'taxonomy'   => HelpRequestType::CATEGORY,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		foreach ( is_array( $euteajudo_terms ) ? $euteajudo_terms : array() as $euteajudo_term ) {
			if ( $euteajudo_term instanceof WP_Term ) {
				$euteajudo_cats[ $euteajudo_term->slug ] = $euteajudo_term->name;
			}
		}
		?>
		<p class="eta-note"><?php esc_html_e( 'Here you see only the summary of each request. Open one to read the whole conversation and decide whether you want to help.', 'euteajudo' ); ?></p>
		<?php
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Lists.
		echo Lists::form(
			$euteajudo_base,
			__( 'Search in the summaries', 'euteajudo' ),
			$euteajudo_filters,
			array(
				'categoria' => array(
					'label'   => __( 'Subject', 'euteajudo' ),
					'options' => $euteajudo_cats,
				),
			),
			array(),
			true
		);
		echo Lists::summary( $euteajudo_result['total'], $euteajudo_filters, $euteajudo_base );
		// phpcs:enable
		?>
		<?php if ( array() === $euteajudo_result['items'] && ! Lists::is_filtered( $euteajudo_filters ) ) : ?>
			<p class="eta-note"><?php esc_html_e( 'No request is waiting for help right now. Thank you for checking.', 'euteajudo' ); ?></p>
		<?php elseif ( array() === $euteajudo_result['items'] ) : ?>
			<p class="eta-note"><?php esc_html_e( 'No request matches this search.', 'euteajudo' ); ?></p>
		<?php else : ?>
			<ul class="eta-requests eta-board">
				<?php foreach ( $euteajudo_result['items'] as $euteajudo_item ) : ?>
					<?php
					$euteajudo_category = get_term_by( 'slug', (string) get_post_meta( $euteajudo_item->ID, AgentWork::MAIN_CATEGORY_META, true ), HelpRequestType::CATEGORY );
					$euteajudo_helpers  = count( Participation::participants( $euteajudo_item->ID ) );
					?>
					<li>
						<a href="<?php echo esc_url( Conversations::url( $euteajudo_item, $euteajudo_viewer ) ); ?>">
							<span class="eta-r-title"><?php echo esc_html( $euteajudo_item->post_excerpt ); ?></span>
							<span class="eta-r-meta">
								<span class="eta-status"><?php echo esc_html( $euteajudo_category instanceof WP_Term ? $euteajudo_category->name : '' ); ?></span>
								<span>
									<?php
									echo esc_html(
										0 === $euteajudo_helpers
											? __( 'No Helper yet', 'euteajudo' )
											/* translators: %d: number of Helpers. */
											: sprintf( _n( '%d Helper', '%d Helpers', $euteajudo_helpers, 'euteajudo' ), $euteajudo_helpers )
									);
									?>
								</span>
								<time datetime="<?php echo esc_attr( $euteajudo_item->post_date_gmt ); ?>"><?php echo esc_html( View::date( $euteajudo_item->post_date_gmt ) ); ?></time>
							</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php else : ?>
		<?php
		$euteajudo_result = Participation::following( $euteajudo_viewer, $euteajudo_filters );
		$euteajudo_tabbed = add_query_arg( 'ver', 'acompanho', $euteajudo_base );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Lists.
		echo Lists::form(
			$euteajudo_base,
			__( 'Search by title', 'euteajudo' ),
			$euteajudo_filters,
			array(
				'situacao' => array(
					'label'   => __( 'Situation', 'euteajudo' ),
					'options' => array(
						''          => __( 'All', 'euteajudo' ),
						'nova'      => __( 'New message', 'euteajudo' ),
						'abertas'   => __( 'Open', 'euteajudo' ),
						'encerrado' => __( 'Closed', 'euteajudo' ),
					),
				),
			),
			array( 'ver' => 'acompanho' )
		);
		echo Lists::summary( $euteajudo_result['total'], $euteajudo_filters, $euteajudo_tabbed );
		// phpcs:enable
		?>
		<?php if ( array() === $euteajudo_result['items'] && ! Lists::is_filtered( $euteajudo_filters ) ) : ?>
			<p class="eta-note"><?php esc_html_e( 'You do not follow any conversation yet. When you join a request, it appears here.', 'euteajudo' ); ?></p>
		<?php elseif ( array() === $euteajudo_result['items'] ) : ?>
			<p class="eta-note"><?php esc_html_e( 'No request matches this search.', 'euteajudo' ); ?></p>
		<?php else : ?>
			<ul class="eta-requests">
				<?php foreach ( $euteajudo_result['items'] as $euteajudo_item ) : ?>
					<?php
					$euteajudo_closed = Participation::looks_closed( $euteajudo_item, $euteajudo_viewer );
					$euteajudo_new    = ! $euteajudo_closed && Participation::has_unseen( $euteajudo_item->ID, $euteajudo_viewer );
					?>
					<li class="<?php echo esc_attr( $euteajudo_closed ? 'is-closed' : '' ); ?>">
						<a href="<?php echo esc_url( Conversations::url( $euteajudo_item, $euteajudo_viewer ) ); ?>">
							<span class="eta-r-title"><?php echo esc_html( get_the_title( $euteajudo_item ) ); ?></span>
							<span class="eta-r-meta">
								<span class="eta-status<?php echo $euteajudo_new ? ' eta-status-new' : ''; ?>"><?php echo esc_html( $euteajudo_closed ? __( 'Closed', 'euteajudo' ) : ( $euteajudo_new ? __( 'New message', 'euteajudo' ) : __( 'In conversation', 'euteajudo' ) ) ); ?></span>
								<span><?php echo esc_html( Aliases::label( Aliases::number_of( (int) $euteajudo_item->post_author ) ) ); ?></span>
								<time datetime="<?php echo esc_attr( $euteajudo_item->post_modified_gmt ); ?>"><?php echo esc_html( View::date( $euteajudo_item->post_modified_gmt ) ); ?></time>
							</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php endif; ?>
	<?php echo Lists::pagination( $euteajudo_base, $euteajudo_filters, 'following' === $euteajudo_tab ? array( 'ver' => 'acompanho' ) : array(), $euteajudo_result['pages'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Lists. ?>
<?php endif; ?>
</div>
