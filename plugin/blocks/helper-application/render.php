<?php
/**
 * "Quero ajudar": the application form, or where the application stands (ADR 0011).
 *
 * @package EuTeAjudo
 */

use EuTeAjudo\Accounts\Forms\FormState;
use EuTeAjudo\Accounts\Forms\Messages;
use EuTeAjudo\Accounts\Forms\View as FormView;
use EuTeAjudo\HelpRequests\HelpRequestType;
use EuTeAjudo\HelpRequests\View;
use EuTeAjudo\Helpers\ApplicationForm;
use EuTeAjudo\Helpers\HelperApplications;

defined( 'ABSPATH' ) || exit;

if ( ! is_user_logged_in() ) {
	return;
}
$euteajudo_state  = HelperApplications::state( get_current_user_id() );
$euteajudo_chosen = static fn ( string $field ): array => array_filter( explode( "\n", FormState::value( $field ) ) );
$euteajudo_terms  = get_terms(
	array(
		'taxonomy'   => HelpRequestType::CATEGORY,
		'hide_empty' => false,
		'orderby'    => 'name',
	)
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'eta-account eta-app eta-helper-application' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes. ?>>
<?php
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the view helpers.
switch ( $euteajudo_state['state'] ) {
	case 'helper':
		echo FormView::notice( __( 'You are a Helper. Thank you for being here for other people.', 'euteajudo' ) );
		break;
	case 'staff':
		echo FormView::notice( __( 'Accounts that run the site already help from the panel.', 'euteajudo' ) );
		break;
	case 'unconfirmed':
		echo FormView::notice( __( 'Confirm your email first. The link is in your inbox.', 'euteajudo' ) );
		break;
	case 'pending':
		echo FormView::notice(
			'applied' === Messages::current_step()
				? __( 'Your application arrived. The people who run the site will read it carefully and let you know by email.', 'euteajudo' )
				: __( 'Your application is being read. We let you know by email when there is an answer.', 'euteajudo' )
		);
		break;
	case 'wait':
		/* translators: %s: date from which a new application can be sent. */
		echo FormView::notice( sprintf( __( 'You can send a new application from %s on. Thank you for wanting to help.', 'euteajudo' ), View::numeric_date_time( $euteajudo_state['until'] ) ) );
		break;
}
// phpcs:enable
$euteajudo_mine = 'staff' === $euteajudo_state['state'] ? array() : HelperApplications::all_for( get_current_user_id() );
if ( array() !== $euteajudo_mine ) :
	?>
	<h2 class="eta-section"><?php esc_html_e( 'Your applications', 'euteajudo' ); ?></h2>
	<p class="eta-note"><?php esc_html_e( 'They stay here as you sent them, for you to read whenever you want.', 'euteajudo' ); ?></p>
	<?php foreach ( $euteajudo_mine as $euteajudo_app ) : ?>
		<details class="eta-application">
			<summary>
				<?php
				/* translators: 1: date the application was sent, 2: its situation. */
				echo esc_html( sprintf( __( 'Sent on %1$s · %2$s', 'euteajudo' ), View::numeric_date_time( (int) strtotime( $euteajudo_app->post_date_gmt . ' UTC' ) ), ApplicationForm::decision_label( HelperApplications::decision( $euteajudo_app->ID ) ) ) );
				?>
			</summary>
			<?php foreach ( ApplicationForm::decision_lines( $euteajudo_app->ID, false ) as $euteajudo_line ) : ?>
				<p class="eta-note"><?php echo esc_html( $euteajudo_line ); ?></p>
			<?php endforeach; ?>
			<dl>
				<?php foreach ( ApplicationForm::answer_rows( HelperApplications::answers( $euteajudo_app->ID ) ) as $euteajudo_label => $euteajudo_value ) : ?>
					<?php if ( '' !== $euteajudo_value ) : ?>
						<dt><?php echo esc_html( $euteajudo_label ); ?></dt>
						<dd><?php echo View::paragraphs( $euteajudo_value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?></dd>
					<?php endif; ?>
				<?php endforeach; ?>
			</dl>
		</details>
	<?php endforeach; ?>
	<?php
endif;
if ( 'open' !== $euteajudo_state['state'] ) {
	echo '</div>';
	return;
}
?>
	<p><?php esc_html_e( 'Helpers are Friends who answer other Friends\' requests, with care and without saying who they are. Tell us a little about you. Only the people who run the site read these answers.', 'euteajudo' ); ?></p>
	<p class="eta-note"><?php esc_html_e( 'We do not ask for your name, phone or documents.', 'euteajudo' ); ?></p>
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the view helpers.
	echo FormView::error_notice();
	echo FormView::open( 'helper_apply' );
	// phpcs:enable
	?>
		<h2 class="eta-section"><?php esc_html_e( 'About you', 'euteajudo' ); ?></h2>
		<label for="eta-app-motivation"><?php esc_html_e( 'Why do you want to help here?', 'euteajudo' ); ?></label>
		<?php echo FormView::field_error( 'motivation' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
		<textarea id="eta-app-motivation" name="motivation" rows="5"<?php echo FormView::invalid_attr( 'motivation' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute. ?>><?php echo esc_textarea( FormState::value( 'motivation' ) ); ?></textarea>

		<fieldset class="eta-before">
			<legend><?php esc_html_e( 'Have you done something similar?', 'euteajudo' ); ?></legend>
			<?php foreach ( ApplicationForm::experience_labels() as $euteajudo_value => $euteajudo_label ) : ?>
				<label class="eta-choice"><input type="checkbox" name="experience[]" value="<?php echo esc_attr( $euteajudo_value ); ?>"<?php checked( in_array( $euteajudo_value, $euteajudo_chosen( 'experience' ), true ) ); ?>> <?php echo esc_html( $euteajudo_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<label for="eta-app-experience-note"><?php esc_html_e( 'If you want, tell us more (optional)', 'euteajudo' ); ?></label>
		<textarea id="eta-app-experience-note" name="experience_note" rows="3"><?php echo esc_textarea( FormState::value( 'experience_note' ) ); ?></textarea>

		<label for="eta-app-background"><?php esc_html_e( 'Do you have training or work in a related field? (optional)', 'euteajudo' ); ?></label>
		<p class="eta-hint eta-hint-before" id="eta-app-background-hint"><?php esc_html_e( 'Even if you are a professional, here you help as a Friend, not as a professional.', 'euteajudo' ); ?></p>
		<input id="eta-app-background" name="background" type="text" aria-describedby="eta-app-background-hint" value="<?php echo esc_attr( FormState::value( 'background' ) ); ?>">

		<h2 class="eta-section"><?php esc_html_e( 'How you want to help', 'euteajudo' ); ?></h2>
		<fieldset class="eta-before"<?php echo FormView::invalid_attr( 'categories' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute. ?>>
			<legend><?php esc_html_e( 'Which subjects do you feel comfortable with?', 'euteajudo' ); ?></legend>
			<?php echo FormView::field_error( 'categories' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
			<?php foreach ( is_array( $euteajudo_terms ) ? $euteajudo_terms : array() as $euteajudo_term ) : ?>
				<?php if ( $euteajudo_term instanceof WP_Term ) : ?>
					<label class="eta-choice"><input type="checkbox" name="categories[]" value="<?php echo esc_attr( $euteajudo_term->slug ); ?>"<?php checked( in_array( $euteajudo_term->slug, $euteajudo_chosen( 'categories' ), true ) ); ?>> <?php echo esc_html( $euteajudo_term->name ); ?></label>
				<?php endif; ?>
			<?php endforeach; ?>
		</fieldset>
		<label for="eta-app-avoid"><?php esc_html_e( 'Is there a subject you prefer not to follow? (optional)', 'euteajudo' ); ?></label>
		<input id="eta-app-avoid" name="avoid" type="text" value="<?php echo esc_attr( FormState::value( 'avoid' ) ); ?>">
		<fieldset class="eta-before"<?php echo FormView::invalid_attr( 'hours' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute. ?>>
			<legend><?php esc_html_e( 'How much time per week do you imagine having?', 'euteajudo' ); ?></legend>
			<?php echo FormView::field_error( 'hours' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
			<?php foreach ( ApplicationForm::hours_labels() as $euteajudo_value => $euteajudo_label ) : ?>
				<label class="eta-choice"><input type="radio" name="hours" value="<?php echo esc_attr( $euteajudo_value ); ?>"<?php checked( FormState::value( 'hours' ), $euteajudo_value ); ?>> <?php echo esc_html( $euteajudo_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>

		<h2 class="eta-section"><?php esc_html_e( 'An example', 'euteajudo' ); ?></h2>
		<blockquote class="eta-example"><p><?php esc_html_e( '"I have not been able to get out of bed for days. I do not think anyone would notice if I disappeared."', 'euteajudo' ); ?></p></blockquote>
		<label for="eta-app-example"><?php esc_html_e( 'How would you reply?', 'euteajudo' ); ?></label>
		<p class="eta-hint eta-hint-before" id="eta-app-example-hint"><?php esc_html_e( 'There is no right answer. Write as you would write here.', 'euteajudo' ); ?></p>
		<?php echo FormView::field_error( 'example' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
		<textarea id="eta-app-example" name="example" rows="6"<?php echo FormView::invalid_attr( 'example', 'eta-app-example-hint' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute. ?>><?php echo esc_textarea( FormState::value( 'example' ) ); ?></textarea>

		<h2 class="eta-section"><?php esc_html_e( 'Taking care of yourself', 'euteajudo' ); ?></h2>
		<label for="eta-app-self-care"><?php esc_html_e( 'When a conversation weighs on you, what do you do to take care of yourself?', 'euteajudo' ); ?></label>
		<?php echo FormView::field_error( 'self_care' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
		<textarea id="eta-app-self-care" name="self_care" rows="4"<?php echo FormView::invalid_attr( 'self_care' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute. ?>><?php echo esc_textarea( FormState::value( 'self_care' ) ); ?></textarea>

		<h2 class="eta-section"><?php esc_html_e( 'Agreements', 'euteajudo' ); ?></h2>
		<fieldset class="eta-before"<?php echo FormView::invalid_attr( 'agreements' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static attribute. ?>>
			<legend><?php esc_html_e( 'To help here, I agree that:', 'euteajudo' ); ?></legend>
			<?php echo FormView::field_error( 'agreements' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in View. ?>
			<?php foreach ( ApplicationForm::agreement_labels() as $euteajudo_value => $euteajudo_label ) : ?>
				<label class="eta-choice"><input type="checkbox" name="agreements[]" value="<?php echo esc_attr( $euteajudo_value ); ?>"<?php checked( in_array( $euteajudo_value, $euteajudo_chosen( 'agreements' ), true ) ); ?>> <?php echo esc_html( $euteajudo_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<label for="eta-app-how-found"><?php esc_html_e( 'How did you hear about EuTeAjudo.org? (optional)', 'euteajudo' ); ?></label>
		<input id="eta-app-how-found" name="how_found" type="text" value="<?php echo esc_attr( FormState::value( 'how_found' ) ); ?>">

		<button class="eta-button wp-element-button" type="submit"><?php esc_html_e( 'Send application', 'euteajudo' ); ?></button>
	</form>
</div>
