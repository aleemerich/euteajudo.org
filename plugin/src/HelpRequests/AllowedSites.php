<?php
/**
 * Sites whose links may appear in a conversation.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

use EuTeAjudo\SupportServices\SupportServiceType;

/**
 * Links are removed from what people write, except links to the sites of the support services
 * and to the sites the administrator lists here (Requests > Allowed sites). This lets whoever
 * helps point someone to the right place without opening the door to profiles, scams or ways to
 * take the conversation elsewhere.
 */
final class AllowedSites {

	public const OPTION   = 'eta_allowed_link_sites';
	public const DEFAULTS = array( 'gov.br' );

	private const PAGE  = 'eta-allowed-sites';
	private const GROUP = 'eta_allowed_sites';

	/**
	 * Hooks the settings page.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'setting' ) );
	}

	/**
	 * Stores the default list once. Idempotent.
	 */
	public static function install(): void {
		add_option( self::OPTION, self::DEFAULTS, '', false );
	}

	/**
	 * Every allowed host: the listed sites and the sites of published support services.
	 *
	 * @return string[]
	 */
	public static function hosts(): array {
		$hosts    = self::listed();
		$services = get_posts(
			array(
				'post_type'   => SupportServiceType::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $services as $service_id ) {
			$host = self::host( (string) get_post_meta( (int) $service_id, SupportServiceType::URL_META, true ) );
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Sites listed by the administrator.
	 *
	 * @return string[]
	 */
	public static function listed(): array {
		$value = get_option( self::OPTION, self::DEFAULTS );
		return is_array( $value ) ? array_values( array_filter( array_map( 'strval', $value ) ) ) : array();
	}

	/**
	 * Host of an address typed in any common way ("https://www.cvv.org.br/chat", "cvv.org.br"),
	 * without "www.", or an empty string.
	 *
	 * @param string $address Address.
	 */
	public static function host( string $address ): string {
		$address = trim( strtolower( $address ) );
		if ( '' === $address ) {
			return '';
		}
		$host = (string) wp_parse_url( preg_match( '#^[a-z]+://#', $address ) ? $address : 'http://' . $address, PHP_URL_HOST );
		$host = (string) preg_replace( '/^www\./', '', $host );
		return preg_match( '/^(?:[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?\.)+[a-z]{2,}$/', $host ) ? $host : '';
	}

	/**
	 * Cleans the textarea: one site per line, invalid lines dropped.
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize( mixed $value ): array {
		$lines = is_array( $value ) ? $value : preg_split( '/[\r\n,]+/', (string) $value );
		$hosts = array_map( array( self::class, 'host' ), is_array( $lines ) ? array_map( 'strval', $lines ) : array() );
		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * Adds the page under Requests.
	 */
	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . HelpRequestType::POST_TYPE,
			__( 'Allowed sites', 'euteajudo' ),
			__( 'Allowed sites', 'euteajudo' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'page' )
		);
	}

	/**
	 * Registers the option with its sanitizer.
	 */
	public static function setting(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::DEFAULTS,
			)
		);
	}

	/**
	 * Settings page.
	 */
	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Allowed sites', 'euteajudo' ) . '</h1>';
		echo '<p>' . esc_html__( 'Links in requests and replies are removed to protect people, except links to these sites and to the sites of the support services. Subdomains are included: "gov.br" also allows "www.gov.br/saude".', 'euteajudo' ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		echo '<p><label for="eta-allowed-sites"><strong>' . esc_html__( 'One site per line', 'euteajudo' ) . '</strong></label></p>';
		echo '<textarea id="eta-allowed-sites" name="' . esc_attr( self::OPTION ) . '" rows="10" class="large-text code">' . esc_textarea( implode( "\n", self::listed() ) ) . '</textarea>';
		$services = array_diff( self::hosts(), self::listed() );
		if ( array() !== $services ) {
			/* translators: %s: comma-separated sites. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Also allowed, from the support services: %s', 'euteajudo' ), implode( ', ', $services ) ) ) . '</p>';
		}
		submit_button();
		echo '</form></div>';
	}
}
