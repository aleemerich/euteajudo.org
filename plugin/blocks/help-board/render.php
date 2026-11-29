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
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list navigation.
$euteajudo_tab  = isset( $_GET['ver'] ) && 'acompanho' === $_GET['ver'] ? 'following' : 'board';
$euteajudo_page = isset( $_GET['pagina'] ) ? max( 1, absint( $_GET['pagina'] ) ) : 1;
// phpcs:enable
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
		<?php $euteajudo_result = Participation::board( $euteajudo_viewer, $euteajudo_page ); ?>
		<p class="eta-note"><?php esc_html_e( 'Here you see only the summary of each request. Open one to read the whole conversation and decide whether you want to help.', 'euteajudo' ); ?></p>
		<?php if ( array() === $euteajudo_result['items'] ) : ?>
			<p class="eta-note"><?php esc_html_e( 'No request is waiting for help right now. Thank you for checking.', 'euteajudo' ); ?></p>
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
		<?php $euteajudo_result = Participation::following( $euteajudo_viewer, $euteajudo_page ); ?>
		<?php if ( array() === $euteajudo_result['items'] ) : ?>
			<p class="eta-note"><?php esc_html_e( 'You do not follow any conversation yet. When you join a request, it appears here.', 'euteajudo' ); ?></p>
		<?php else : ?>
			<ul class="eta-requests">
				<?php foreach ( $euteajudo_result['items'] as $euteajudo_item ) : ?>
					<?php
					$euteajudo_closed = HelpRequestType::CLOSED === $euteajudo_item->post_status;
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
	<?php if ( $euteajudo_result['pages'] > 1 ) : ?>
		<?php $euteajudo_args = 'following' === $euteajudo_tab ? array( 'ver' => 'acompanho' ) : array(); ?>
		<nav class="eta-pages" aria-label="<?php esc_attr_e( 'Pages', 'euteajudo' ); ?>">
			<?php if ( $euteajudo_page > 1 ) : ?>
				<a href="<?php echo esc_url( add_query_arg( $euteajudo_args + array( 'pagina' => $euteajudo_page - 1 ), $euteajudo_base ) ); ?>"><?php esc_html_e( 'Previous', 'euteajudo' ); ?></a>
			<?php endif; ?>
			<span>
				<?php
				/* translators: 1: current page, 2: number of pages. */
				echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'euteajudo' ), $euteajudo_page, $euteajudo_result['pages'] ) );
				?>
			</span>
			<?php if ( $euteajudo_page < $euteajudo_result['pages'] ) : ?>
				<a href="<?php echo esc_url( add_query_arg( $euteajudo_args + array( 'pagina' => $euteajudo_page + 1 ), $euteajudo_base ) ); ?>"><?php esc_html_e( 'Next', 'euteajudo' ); ?></a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>
<?php endif; ?>
</div>
