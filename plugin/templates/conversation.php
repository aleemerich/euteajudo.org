<?php
/**
 * One conversation, for its author, a Helper (joined or deciding) or an administrator. Included
 * by the My requests and Help blocks with $euteajudo_request and $euteajudo_viewer set.
 *
 * @package EuTeAjudo
 */

use EuTeAjudo\Accounts\Forms\Messages;
use EuTeAjudo\Accounts\Forms\View as FormView;
use EuTeAjudo\Accounts\Pages;
use EuTeAjudo\HelpRequests\HelpRequests;
use EuTeAjudo\HelpRequests\HelpRequestType;
use EuTeAjudo\HelpRequests\MessageChanges;
use EuTeAjudo\HelpRequests\MessageHistory;
use EuTeAjudo\HelpRequests\PrivacyChecks;
use EuTeAjudo\HelpRequests\Replies;
use EuTeAjudo\HelpRequests\Reports;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\Helpers\Discomforts;
use EuTeAjudo\Helpers\Participation;

defined( 'ABSPATH' ) || exit;

/**
 * Set by the including block.
 *
 * @var WP_Post $euteajudo_request
 * @var int     $euteajudo_viewer
 */
?>
	<?php
	$euteajudo_is_author = (int) $euteajudo_request->post_author === $euteajudo_viewer;
	$euteajudo_removed   = ! $euteajudo_is_author && Participation::is_removed( $euteajudo_request->ID, $euteajudo_viewer );
	$euteajudo_closed    = HelpRequestType::CLOSED === $euteajudo_request->post_status || $euteajudo_removed;
	$euteajudo_replies   = View::replies( $euteajudo_request->ID );
	if ( $euteajudo_removed ) {
		// A removed Helper sees the conversation as it was when they left it, and closed.
		$euteajudo_until   = Participation::removed_at( $euteajudo_request->ID, $euteajudo_viewer );
		$euteajudo_replies = array_values( array_filter( $euteajudo_replies, static fn ( WP_Comment $reply ): bool => (int) strtotime( $reply->comment_date_gmt . ' UTC' ) <= $euteajudo_until ) );
	}
	// Report and discomfort forms: "What happened?" with the reasons, and the optional words.
	$euteajudo_report_form = static function ( string $kind, int $id ) use ( $euteajudo_request ): string {
		$reasons = Reports::reason_labels();
		$field   = 'eta-report-' . $kind . '-' . $id;
		$html    = '<details class="eta-msg-change"><summary>' . esc_html__( 'Report', 'euteajudo' ) . '</summary>' . FormView::open( 'report' );
		$html   .= '<input type="hidden" name="code" value="' . esc_attr( $euteajudo_request->post_name ) . '"><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
		$html   .= '<p>' . esc_html__( 'Only the people who run the site see reports. Nobody else is told who reported.', 'euteajudo' ) . '</p>';
		$html   .= '<fieldset class="eta-before"><legend>' . esc_html__( 'What happened?', 'euteajudo' ) . '</legend>';
		foreach ( $reasons as $value => $label ) {
			$html .= '<label class="eta-choice"><input type="radio" name="reason" value="' . esc_attr( $value ) . '"> ' . esc_html( $label ) . '</label>';
		}
		$html .= '</fieldset><label for="' . esc_attr( $field ) . '">' . esc_html__( 'If you want, tell us more (optional)', 'euteajudo' ) . '</label>';
		$html .= '<textarea id="' . esc_attr( $field ) . '" name="note" rows="3"></textarea>';
		$html .= '<button class="eta-button eta-button-quiet wp-element-button" type="submit">' . esc_html__( 'Send report', 'euteajudo' ) . '</button></form></details>';
		return $html;
	};
	$euteajudo_step        = Messages::current_step();
	$euteajudo_joined      = Participation::is_participant( $euteajudo_request->ID, $euteajudo_viewer );
	$euteajudo_deciding    = ! $euteajudo_is_author && ! $euteajudo_joined && Participation::can_preview( $euteajudo_request, $euteajudo_viewer );
	$euteajudo_helping     = $euteajudo_joined || $euteajudo_deciding;
	$euteajudo_author      = \EuTeAjudo\Accounts\Aliases::label( \EuTeAjudo\Accounts\Aliases::number_of( (int) $euteajudo_request->post_author ) );
	?>
	<?php if ( $euteajudo_is_author ) : ?>
		<a class="eta-back" href="<?php echo esc_url( Pages::url( Pages::MY_REQUESTS ) ); ?>"><?php esc_html_e( 'My requests', 'euteajudo' ); ?></a>
	<?php else : ?>
		<a class="eta-back" href="<?php echo esc_url( Pages::url( Pages::HELP ) ); ?>"><?php esc_html_e( 'Help', 'euteajudo' ); ?></a>
	<?php endif; ?>
	<h2 class="eta-request-title"><?php echo esc_html( get_the_title( $euteajudo_request ) ); ?></h2>
	<p class="eta-note">
		<?php
		echo esc_html(
			$euteajudo_is_author
				/* translators: %s: date the request was written. */
				? sprintf( __( 'Written on %s', 'euteajudo' ), View::date( $euteajudo_request->post_date_gmt ) )
				/* translators: 1: author's alias, 2: date the request was written. */
				: sprintf( __( 'Written by %1$s on %2$s', 'euteajudo' ), $euteajudo_author, View::date( $euteajudo_request->post_date_gmt ) )
		);
		?>
	</p>
	<?php if ( $euteajudo_helping ) : ?>
		<div class="eta-helper-brief">
			<p><strong><?php esc_html_e( 'Summary', 'euteajudo' ); ?>:</strong> <?php echo esc_html( $euteajudo_request->post_excerpt ); ?></p>
			<p class="eta-note">
				<?php
				$euteajudo_count = count( Participation::participants( $euteajudo_request->ID ) );
				echo esc_html(
					0 === $euteajudo_count
						? __( 'No Helper in this conversation yet. The site\'s artificial intelligence also replies here.', 'euteajudo' )
						/* translators: %d: number of Helpers. */
						: sprintf( _n( '%d Helper in this conversation. The site\'s artificial intelligence also replies here.', '%d Helpers in this conversation. The site\'s artificial intelligence also replies here.', $euteajudo_count, 'euteajudo' ), $euteajudo_count )
				);
				?>
			</p>
		</div>
	<?php endif; ?>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the view helpers.
	echo FormView::error_notice();
	if ( 'joined' === $euteajudo_step ) {
		echo FormView::notice( __( 'You now follow this conversation. Take your time; you can reply whenever you are ready.', 'euteajudo' ) );
	}
	if ( 'sent' === $euteajudo_step ) {
		echo FormView::notice( __( 'Your request arrived and will be read with care. The reply may take a few hours; we let you know by email.', 'euteajudo' ) );
	}
	// phpcs:enable
	?>
	<article id="request-text" class="eta-msg <?php echo $euteajudo_is_author ? 'eta-msg-mine' : 'eta-msg-other'; ?> eta-msg-request">
		<?php if ( ! $euteajudo_is_author ) : ?>
			<header class="eta-msg-head">
				<span class="eta-who"><?php echo esc_html( $euteajudo_author ); ?></span>
				<time datetime="<?php echo esc_attr( $euteajudo_request->post_date_gmt ); ?>"><?php echo esc_html( View::date_time( $euteajudo_request->post_date_gmt ) ); ?></time>
			</header>
		<?php endif; ?>
		<?php
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the view helpers.
		echo View::paragraphs( $euteajudo_request->post_content );
		echo View::edited_note( MessageHistory::request_edited_at( $euteajudo_request ) );
		// phpcs:enable
		?>
		<?php if ( MessageChanges::can_edit_request( $euteajudo_request, $euteajudo_viewer ) ) : ?>
			<div class="eta-msg-actions">
				<details class="eta-msg-change">
					<summary><?php esc_html_e( 'Edit', 'euteajudo' ); ?></summary>
					<?php echo FormView::open( 'edit_request' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
						<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
						<label for="eta-edit-title"><?php esc_html_e( 'Title', 'euteajudo' ); ?></label>
						<input id="eta-edit-title" name="title" type="text" maxlength="<?php echo (int) HelpRequests::MAX_TITLE; ?>" value="<?php echo esc_attr( $euteajudo_request->post_title ); ?>">
						<label for="eta-edit-body"><?php esc_html_e( 'Text', 'euteajudo' ); ?></label>
						<textarea id="eta-edit-body" name="body" rows="8"><?php echo esc_textarea( PrivacyChecks::for_writer( 'request', $euteajudo_request->ID, $euteajudo_request->post_content ) ); ?></textarea>
						<button class="eta-button wp-element-button" type="submit"><?php esc_html_e( 'Save changes', 'euteajudo' ); ?></button>
					</form>
				</details>
			</div>
		<?php endif; ?>
		<?php if ( Reports::reported_by( 'request', $euteajudo_request->ID, $euteajudo_viewer ) ) : ?>
			<p class="eta-msg-note"><?php esc_html_e( 'You reported this message. The people who run the site will look at it carefully.', 'euteajudo' ); ?></p>
		<?php elseif ( Reports::can_report( 'request', $euteajudo_request->ID, $euteajudo_viewer ) ) : ?>
			<div class="eta-msg-actions"><?php echo $euteajudo_report_form( 'request', $euteajudo_request->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?></div>
		<?php endif; ?>
	</article>
	<?php foreach ( $euteajudo_replies as $euteajudo_reply ) : ?>
		<?php
		$euteajudo_mine       = (int) $euteajudo_reply->user_id === $euteajudo_viewer;
		$euteajudo_by_author  = (int) $euteajudo_reply->user_id === (int) $euteajudo_request->post_author;
		$euteajudo_reply_id   = (int) $euteajudo_reply->comment_ID;
		$euteajudo_deleted_at = MessageHistory::deleted_at( $euteajudo_reply_id );
		?>
		<article id="reply-<?php echo (int) $euteajudo_reply_id; ?>" class="eta-msg <?php echo $euteajudo_mine ? 'eta-msg-mine' : 'eta-msg-other'; ?><?php echo $euteajudo_deleted_at > 0 ? ' eta-msg-deleted' : ''; ?>">
			<header class="eta-msg-head">
				<span class="eta-who"><?php echo esc_html( $euteajudo_mine && ( $euteajudo_is_author || $euteajudo_joined ) ? __( 'You', 'euteajudo' ) : $euteajudo_reply->comment_author ); ?></span>
				<time datetime="<?php echo esc_attr( $euteajudo_reply->comment_date_gmt ); ?>"><?php echo esc_html( View::date_time( $euteajudo_reply->comment_date_gmt ) ); ?></time>
			</header>
			<?php if ( $euteajudo_deleted_at > 0 ) : ?>
				<?php echo View::deleted_note( $euteajudo_deleted_at ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
			<?php else : ?>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the view helpers.
				echo View::paragraphs( $euteajudo_reply->comment_content );
				echo View::edited_note( MessageHistory::reply_edited_at( $euteajudo_reply ) );
				// phpcs:enable
				?>
				<?php if ( MessageChanges::can_change_reply( $euteajudo_reply, $euteajudo_viewer ) ) : ?>
					<div class="eta-msg-actions">
						<details class="eta-msg-change">
							<summary><?php esc_html_e( 'Edit', 'euteajudo' ); ?></summary>
							<?php echo FormView::open( 'edit_reply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
								<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
								<input type="hidden" name="reply" value="<?php echo (int) $euteajudo_reply_id; ?>">
								<textarea id="eta-edit-<?php echo (int) $euteajudo_reply_id; ?>" name="text" rows="5" aria-label="<?php esc_attr_e( 'Text', 'euteajudo' ); ?>"><?php echo esc_textarea( PrivacyChecks::for_writer( 'reply', $euteajudo_reply_id, $euteajudo_reply->comment_content ) ); ?></textarea>
								<button class="eta-button wp-element-button" type="submit"><?php esc_html_e( 'Save changes', 'euteajudo' ); ?></button>
							</form>
						</details>
						<details class="eta-msg-change">
							<summary><?php esc_html_e( 'Delete', 'euteajudo' ); ?></summary>
							<?php echo FormView::open( 'delete_reply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
								<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
								<input type="hidden" name="reply" value="<?php echo (int) $euteajudo_reply_id; ?>">
								<p><?php esc_html_e( 'Delete this message? The conversation will show that it was deleted.', 'euteajudo' ); ?></p>
								<button class="eta-button eta-button-quiet wp-element-button" type="submit"><?php esc_html_e( 'Delete message', 'euteajudo' ); ?></button>
							</form>
						</details>
					</div>
				<?php endif; ?>
				<?php if ( ! $euteajudo_by_author && $euteajudo_is_author ) : ?>
					<?php $euteajudo_thanked = Replies::is_thanked( $euteajudo_reply_id ); ?>
					<?php echo FormView::open( 'thanks' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
						<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
						<input type="hidden" name="reply" value="<?php echo (int) $euteajudo_reply_id; ?>">
						<button class="eta-thanks" type="submit" aria-pressed="<?php echo $euteajudo_thanked ? 'true' : 'false'; ?>"><?php esc_html_e( 'This helped me', 'euteajudo' ); ?></button>
					</form>
				<?php endif; ?>
				<?php
				$euteajudo_mark       = $euteajudo_is_author ? Discomforts::mark_of( $euteajudo_reply_id ) : null;
				$euteajudo_discomfort = Discomforts::can_mark( $euteajudo_reply, $euteajudo_viewer );
				$euteajudo_reported   = Reports::reported_by( 'reply', $euteajudo_reply_id, $euteajudo_viewer );
				$euteajudo_reportable = ! $euteajudo_reported && Reports::can_report( 'reply', $euteajudo_reply_id, $euteajudo_viewer );
				?>
				<?php if ( null !== $euteajudo_mark ) : ?>
					<p class="eta-msg-note">
						<?php
						echo esc_html(
							$euteajudo_mark['removed']
								? __( 'You told us you did not feel comfortable with this reply. This person no longer follows the conversation.', 'euteajudo' )
								: __( 'You told us you did not feel comfortable with this reply. Thank you for telling us.', 'euteajudo' )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( $euteajudo_reported ) : ?>
					<p class="eta-msg-note"><?php esc_html_e( 'You reported this message. The people who run the site will look at it carefully.', 'euteajudo' ); ?></p>
				<?php endif; ?>
				<?php if ( $euteajudo_discomfort || $euteajudo_reportable ) : ?>
					<div class="eta-msg-actions">
						<?php if ( $euteajudo_discomfort ) : ?>
							<details class="eta-msg-change">
								<summary><?php esc_html_e( 'I did not feel comfortable', 'euteajudo' ); ?></summary>
								<?php echo FormView::open( 'discomfort' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
									<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
									<input type="hidden" name="reply" value="<?php echo (int) $euteajudo_reply_id; ?>">
									<p><?php esc_html_e( 'Thank you for telling us. The person who wrote it is not told.', 'euteajudo' ); ?></p>
									<fieldset class="eta-before">
										<legend><?php esc_html_e( 'What do you prefer?', 'euteajudo' ); ?></legend>
										<label class="eta-choice"><input type="radio" name="remove" value="0" checked> <?php esc_html_e( 'Just let the site know', 'euteajudo' ); ?></label>
										<label class="eta-choice"><input type="radio" name="remove" value="1"> <?php esc_html_e( 'Also remove this person from my conversation', 'euteajudo' ); ?></label>
									</fieldset>
									<button class="eta-button eta-button-quiet wp-element-button" type="submit"><?php esc_html_e( 'Send', 'euteajudo' ); ?></button>
								</form>
							</details>
						<?php endif; ?>
						<?php if ( $euteajudo_reportable ) : ?>
							<?php echo $euteajudo_report_form( 'reply', $euteajudo_reply_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</article>
	<?php endforeach; ?>

	<div id="latest"></div>
	<?php if ( $euteajudo_closed ) : ?>
		<?php echo FormView::notice( $euteajudo_is_author ? __( 'This request is closed. You can reopen it whenever you want to keep talking.', 'euteajudo' ) : __( 'This conversation is closed.', 'euteajudo' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
		<?php if ( $euteajudo_is_author ) : ?>
			<?php echo FormView::open( 'reopen' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
				<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
				<button class="eta-button eta-button-quiet wp-element-button" type="submit"><?php esc_html_e( 'Reopen request', 'euteajudo' ); ?></button>
			</form>
		<?php endif; ?>
	<?php else : ?>
		<?php
		$euteajudo_last = HelpRequests::last_reply( $euteajudo_request->ID );
		if ( $euteajudo_is_author && ( null === $euteajudo_last || (int) $euteajudo_last->user_id === $euteajudo_viewer ) && 'sent' !== $euteajudo_step ) {
			echo '<p class="eta-note">' . esc_html__( 'Your message arrived. The reply may take a few hours; we let you know by email.', 'euteajudo' ) . '</p>';
		}
		?>
		<?php if ( $euteajudo_deciding ) : ?>
			<div class="eta-join">
				<p><?php esc_html_e( 'If you want to help in this conversation, join it. From then on you can reply, and it appears in the conversations you follow.', 'euteajudo' ); ?></p>
				<?php echo FormView::open( 'helper_join' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
					<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
					<button class="eta-button wp-element-button" type="submit"><?php esc_html_e( 'I want to help in this request', 'euteajudo' ); ?></button>
				</form>
			</div>
		<?php elseif ( $euteajudo_is_author || $euteajudo_joined || current_user_can( 'edit_others_eta_help_requests' ) ) : ?>
			<?php echo FormView::open( 'reply' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
				<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
				<label for="eta-reply-text"><?php esc_html_e( 'Reply', 'euteajudo' ); ?></label>
				<textarea id="eta-reply-text" name="text" rows="4" placeholder="<?php esc_attr_e( 'Write whenever you want', 'euteajudo' ); ?>"></textarea>
				<button class="eta-button wp-element-button" type="submit"><?php esc_html_e( 'Send reply', 'euteajudo' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( $euteajudo_joined ) : ?>
			<div class="eta-close-area">
				<details class="eta-close">
					<summary><?php esc_html_e( 'Stop following this conversation', 'euteajudo' ); ?></summary>
					<?php echo FormView::open( 'helper_leave' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
						<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
						<p><?php esc_html_e( 'What you wrote stays in the conversation. You can come back while it is open to new Helpers.', 'euteajudo' ); ?></p>
						<button class="eta-button eta-button-quiet wp-element-button" type="submit"><?php esc_html_e( 'Stop following', 'euteajudo' ); ?></button>
					</form>
				</details>
			</div>
		<?php endif; ?>
		<?php if ( $euteajudo_is_author ) : ?>
			<?php $euteajudo_open = Participation::open_to_new( $euteajudo_request->ID ); ?>
			<div class="eta-close-area eta-access">
				<h3><?php esc_html_e( 'Who can join', 'euteajudo' ); ?></h3>
				<p class="eta-note">
					<?php
					echo esc_html(
						$euteajudo_open
							? __( 'Helpers, people approved by the site, can find this request by its summary and join to help. You can keep only the people already here whenever you want.', 'euteajudo' )
							: __( 'Only the people already here can follow this conversation. You can open it again to new Helpers whenever you want.', 'euteajudo' )
					);
					?>
				</p>
				<?php echo FormView::open( 'helper_access' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
					<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
					<input type="hidden" name="open" value="<?php echo $euteajudo_open ? '0' : '1'; ?>">
					<button class="eta-button eta-button-quiet wp-element-button" type="submit"><?php echo esc_html( $euteajudo_open ? __( 'Keep only who is already here', 'euteajudo' ) : __( 'Open to new Helpers', 'euteajudo' ) ); ?></button>
				</form>
			</div>
			<div class="eta-close-area">
				<p class="eta-note"><?php esc_html_e( 'If you already said what you needed, you can close this request. You can reopen it whenever you want.', 'euteajudo' ); ?></p>
				<details class="eta-close">
					<summary><?php esc_html_e( 'Close request', 'euteajudo' ); ?></summary>
					<?php echo FormView::open( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
						<input type="hidden" name="code" value="<?php echo esc_attr( $euteajudo_request->post_name ); ?>">
						<fieldset class="eta-before">
							<legend><?php esc_html_e( 'If you want, tell us why you are closing', 'euteajudo' ); ?></legend>
							<label class="eta-choice"><input type="radio" name="reason" value="better"> <?php esc_html_e( 'I feel better', 'euteajudo' ); ?></label>
							<label class="eta-choice"><input type="radio" name="reason" value="no_more"> <?php esc_html_e( 'I would rather stop here', 'euteajudo' ); ?></label>
							<label class="eta-choice"><input type="radio" name="reason" value="unspecified" checked> <?php esc_html_e( 'I prefer not to say', 'euteajudo' ); ?></label>
						</fieldset>
						<button class="eta-button eta-button-quiet wp-element-button" type="submit"><?php esc_html_e( 'Close request', 'euteajudo' ); ?></button>
					</form>
				</details>
			</div>
		<?php endif; ?>
	<?php endif; ?>
	<?php echo View::disclosure(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
