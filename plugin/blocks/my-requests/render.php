<?php
/**
 * My requests: the list, or one conversation when the address has a code.
 *
 * @package EuTeAjudo
 */

use EuTeAjudo\Accounts\Forms\Messages;
use EuTeAjudo\Accounts\Forms\View as FormView;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\HelpRequests\Conversations;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType;
use EuTeAjudo\HelpRequests\Lists;
use EuTeAjudo\HelpRequests\MessageChanges;
use EuTeAjudo\HelpRequests\MessageHistory;
use EuTeAjudo\HelpRequests\PrivacyChecks;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\View;

defined( 'ABSPATH' ) || exit;

if ( ! is_user_logged_in() ) {
	return;
}
$euteajudo_code    = Conversations::current_code();
$euteajudo_request = '' === $euteajudo_code ? null : Conversations::visible_request( $euteajudo_code );
$euteajudo_viewer  = get_current_user_id();
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'eta-account eta-app' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes. ?>>
<?php if ( null === $euteajudo_request ) : ?>
	<?php
	$euteajudo_filters = Lists::filters();
	$euteajudo_result  = Lists::mine( $euteajudo_viewer, $euteajudo_filters );
	$euteajudo_list    = $euteajudo_result['items'];
	$euteajudo_base    = Pages::url( Pages::MY_REQUESTS );
	echo FormView::error_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View.
	?>
	<p><a class="eta-button wp-element-button eta-button-inline" href="<?php echo esc_url( Pages::url( Pages::WRITE ) ); ?>"><?php esc_html_e( 'New request', 'euteajudo' ); ?></a></p>
	<?php
	// The search only appears once there is something to search.
	if ( $euteajudo_result['total'] > Lists::PER_PAGE || Lists::is_filtered( $euteajudo_filters ) ) {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Lists.
		echo Lists::form(
			$euteajudo_base,
			__( 'Search by title', 'euteajudo' ),
			$euteajudo_filters,
			array(
				'situacao' => array(
					'label'   => __( 'Situation', 'euteajudo' ),
					'options' => array(
						''           => __( 'All', 'euteajudo' ),
						'nova'       => __( 'New reply', 'euteajudo' ),
						'aguardando' => __( 'Awaiting reply', 'euteajudo' ),
						'conversa'   => __( 'In conversation', 'euteajudo' ),
						'encerrado'  => __( 'Closed', 'euteajudo' ),
					),
				),
			)
		);
		echo Lists::summary( $euteajudo_result['total'], $euteajudo_filters, $euteajudo_base );
		// phpcs:enable
	}
	?>
	<?php if ( array() === $euteajudo_list && ! Lists::is_filtered( $euteajudo_filters ) ) : ?>
		<p class="eta-note"><?php esc_html_e( 'Nothing here yet. When you want to write, just start.', 'euteajudo' ); ?></p>
	<?php elseif ( array() === $euteajudo_list ) : ?>
		<p class="eta-note"><?php esc_html_e( 'No request matches this search.', 'euteajudo' ); ?></p>
	<?php else : ?>
		<ul class="eta-requests">
			<?php foreach ( $euteajudo_list as $euteajudo_item ) : ?>
				<?php $euteajudo_label = View::status_label( $euteajudo_item ); ?>
				<li class="<?php echo esc_attr( HelpRequestType::CLOSED === $euteajudo_item->post_status ? 'is-closed' : '' ); ?>">
					<a href="<?php echo esc_url( Conversations::url( $euteajudo_item ) ); ?>">
						<span class="eta-r-title"><?php echo esc_html( get_the_title( $euteajudo_item ) ); ?></span>
						<span class="eta-r-meta">
							<span class="eta-status<?php echo __( 'New reply', 'euteajudo' ) === $euteajudo_label ? ' eta-status-new' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static class names. ?>"><?php echo esc_html( $euteajudo_label ); ?></span>
							<time datetime="<?php echo esc_attr( $euteajudo_item->post_date_gmt ); ?>"><?php echo esc_html( View::date( $euteajudo_item->post_date_gmt ) ); ?></time>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php echo Lists::pagination( $euteajudo_base, $euteajudo_filters, array(), $euteajudo_result['pages'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Lists. ?>
<?php else : ?>
	<?php require dirname( __DIR__, 2 ) . '/templates/conversation.php'; ?>
<?php endif; ?>
</div>
