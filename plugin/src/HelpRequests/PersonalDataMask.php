<?php
/**
 * Personal data masking.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\HelpRequests;

/**
 * Replaces emails, links, CPF, CEP, phone numbers and social handles with a placeholder before
 * text is stored, so nothing written in a help request or reply can identify the person. Links
 * to allowed sites (support services and others the administrator lists) stay.
 *
 * Regular expressions cover the formats people actually type in Brazil, including the usual ways
 * around a filter: email spoken out ("arroba", "ponto com"), numbers written as words or with
 * spaces between digits, and "@handle". Names and street addresses are not detected (known limit,
 * see docs/mvp.md). Pure PHP, fully unit-tested.
 */
final class PersonalDataMask {

	/**
	 * A digit or a number word, as people spell out phone numbers.
	 */
	private const NUMBER = '(?:zero|uma|um|duas|dois|treze|tr[eê]s|quatorze|catorze|quatro|cinco|seis?|sete|oito|nove|meia|dezesseis|dezessete|dezoito|dezenove|dez|onze|doze|quinze|vinte|trinta|quarenta|cinquenta|sessenta|setenta|oitenta|noventa|\d{1,2})';

	/**
	 * Words that follow "instagram é" in ordinary sentences, so they are not taken for a handle.
	 */
	private const NOT_A_HANDLE = '(?:um|uma|o|a|os|as|muito|muita|ruim|bom|boa|não|nao|mais|meu|minha|só|so|tudo|isso|esse|essa|onde|quando|sempre|nunca|horrível|horrivel|tóxico|toxico|difícil|dificil)';

	/**
	 * Link patterns: with scheme or www, and bare domain followed by a path.
	 */
	private const LINKS = array(
		'/\b(?:https?:\/\/|www\.)[^\s<>"\']*[^\s.,;:!?)<>"\']/iu',
		'/\b[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.(?:com|net|org|br|me|io|co|info|app|social)(?:\.[a-z]{2})?\/[^\s<>"\']*[^\s.,;:!?)<>"\']/iu',
	);

	/**
	 * Patterns applied before links (emails, including spoken ones). Always certain.
	 */
	private const BEFORE_LINKS = array(
		// Email address.
		'/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u',
		// Email spoken or spaced out: "maria ponto silva arroba gmail ponto com", "maria @ gmail . com".
		'/[\p{L}0-9_+\-]+(?:\s*(?:\.|\bponto\b)\s*[\p{L}0-9_+\-]+)*\s*(?:@|\barroba\b)\s*[\p{L}0-9\-]+(?:\s*(?:\.|\bponto\b)\s*[a-z]{2,4}\b)+/iu',
		// Same with a known provider and no ending: "fulano arroba hotmail".
		'/[\p{L}0-9_+\-]+(?:\s*(?:\.|\bponto\b)\s*[\p{L}0-9_+\-]+)*\s*(?:@|\barroba\b)\s*(?:gmail|hotmail|outlook|yahoo|icloud|live|bol|uol|terra|protonmail|proton)\b/iu',
	);

	/**
	 * Patterns applied after links whose matches are certainly personal data.
	 */
	private const CERTAIN_AFTER_LINKS = array(
		// CPF with punctuation.
		'/\b\d{3}\.\d{3}\.\d{3}-\d{2}\b/u',
		// CEP.
		'/\b\d{5}-\d{3}\b/u',
		// Phone numbers (and other long digit runs such as a plain CPF): optional country code,
		// optional area code, then 4 or 5 digits and 4 digits, with spaces, dots or hyphens.
		'/(?<![\w])(?:\+\d{1,3}[\s.\-]?)?(?:\(?\d{2}\)?[\s.\-]?)?\d{4,5}[\s.\-]?\d{4}(?![\w])/u',
	);

	/**
	 * Patterns whose matches are only suspect: they may be innocent text, so when privacy checks
	 * are on they wait for a verdict instead of being removed (ADR 0010). Keyed by rule name.
	 */
	private const SUSPECT = array(
		// Seven or more digits or number words in a row: "nove oito sete...", "9 8 7 6...".
		'number_run'     => '/(?<![\p{L}\d])' . self::NUMBER . '(?:(?:\s*[,.;\-\/]\s*|\s+(?:e\s+)?)' . self::NUMBER . '){6,}(?![\p{L}\d])/iu',
		// Handle: "@maria_silva22".
		'handle'         => '/(?<![\w@.])@[A-Za-z0-9_](?:[A-Za-z0-9_.]{1,28}[A-Za-z0-9_])?/u',
		// Handle after a network name: "meu insta é maria.silva", "tiktok: maria".
		'network_handle' => '/\b(?:insta(?:gram)?|tik\s?tok|twitter|telegram|discord|snap(?:chat)?|face(?:book)?|threads|kwai)(?:\s*[:=]\s*|\s+(?:é|eh)\s+)\K@?(?!' . self::NOT_A_HANDLE . '(?![\p{L}0-9_]))[\p{L}0-9_](?:[\p{L}0-9_.]{1,28}[\p{L}0-9_])?/iu',
	);

	/**
	 * Creates a mask.
	 *
	 * @param string   $placeholder   Text that replaces each match, e.g. "[removido para proteger você]".
	 * @param string[] $allowed_hosts Sites whose links stay, e.g. "cvv.org.br" (subdomains too).
	 */
	public function __construct( private readonly string $placeholder, private readonly array $allowed_hosts = array() ) {}

	/**
	 * Returns the text with every match replaced, certain and suspect alike.
	 *
	 * @param string $text Text.
	 */
	public function mask( string $text ): string {
		return $this->run( $text, null )['text'];
	}

	/**
	 * Removes certain personal data and sets suspect matches aside: each one becomes the hold
	 * placeholder in the text, and the originals come back in the order they appear.
	 *
	 * @param string $text             Text.
	 * @param string $hold_placeholder Text shown while a match waits, e.g. "[informação em análise]".
	 * @return array{text: string, holds: list<array{original: string, rule: string}>}
	 */
	public function scan( string $text, string $hold_placeholder ): array {
		// Someone typing the hold placeholder would shift the order of the holds; brackets make it
		// recognisable, so theirs gets parentheses instead.
		$own = str_replace( array( '[', ']' ), array( '(', ')' ), $hold_placeholder );
		return $this->run( str_replace( $hold_placeholder, $own, $text ), $hold_placeholder );
	}

	/**
	 * Applies the patterns. Without a hold placeholder, suspect matches are removed too.
	 *
	 * @param string      $text             Text.
	 * @param string|null $hold_placeholder Hold placeholder, or null.
	 * @return array{text: string, holds: list<array{original: string, rule: string}>}
	 */
	private function run( string $text, ?string $hold_placeholder ): array {
		$text = str_replace( "\u{0}", '', $text ); // Reserved below to set text aside.
		foreach ( self::BEFORE_LINKS as $pattern ) {
			$text = (string) preg_replace( $pattern, $this->placeholder, $text );
		}
		// Allowed links are set aside while the other patterns run, so digits or "@" inside them
		// (a page number, for instance) are not taken for a phone or a handle.
		$kept = array();
		foreach ( self::LINKS as $pattern ) {
			$text = (string) preg_replace_callback(
				$pattern,
				function ( array $found ) use ( &$kept ): string {
					if ( ! $this->is_allowed_link( $found[0] ) ) {
						return $this->placeholder;
					}
					$kept[] = $found[0];
					return "\u{0}" . ( count( $kept ) - 1 ) . "\u{0}";
				},
				$text
			);
		}
		foreach ( self::CERTAIN_AFTER_LINKS as $pattern ) {
			$text = (string) preg_replace( $pattern, $this->placeholder, $text );
		}
		$suspects = array();
		foreach ( self::SUSPECT as $rule => $pattern ) {
			$text = (string) preg_replace_callback(
				$pattern,
				function ( array $found ) use ( &$suspects, $rule, $hold_placeholder ): string {
					if ( null === $hold_placeholder ) {
						return $this->placeholder;
					}
					$suspects[] = array(
						'original' => $found[0],
						'rule'     => $rule,
					);
					return "\u{0}h" . ( count( $suspects ) - 1 ) . "\u{0}";
				},
				$text
			);
		}
		// Holds are listed in the order they appear, which is how they are matched to the
		// placeholders later.
		$holds = array();
		$text  = (string) preg_replace_callback(
			'/\x{0}h(\d+)\x{0}/u',
			static function ( array $found ) use ( &$holds, $suspects, $hold_placeholder ): string {
				$holds[] = $suspects[ (int) $found[1] ];
				return (string) $hold_placeholder;
			},
			$text
		);
		return array(
			'text'  => (string) preg_replace_callback( '/\x{0}(\d+)\x{0}/u', static fn ( array $found ): string => $kept[ (int) $found[1] ] ?? '', $text ),
			'holds' => $holds,
		);
	}

	/**
	 * Whether the text contains anything this mask would replace.
	 *
	 * @param string $text Text.
	 */
	public function contains_personal_data( string $text ): bool {
		return $this->mask( $text ) !== $text;
	}

	/**
	 * Links to allowed sites found in a text, longest first.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public function allowed_links( string $text ): array {
		$links = array();
		foreach ( self::LINKS as $pattern ) {
			if ( preg_match_all( $pattern, $text, $matches ) ) {
				$links = array_merge( $links, array_filter( $matches[0], array( $this, 'is_allowed_link' ) ) );
			}
		}
		$links = array_values( array_unique( $links ) );
		usort( $links, static fn ( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		return $links;
	}

	/**
	 * Whether a link points to an allowed site or one of its subdomains.
	 *
	 * @param string $link Link as written.
	 */
	public function is_allowed_link( string $link ): bool {
		$with_scheme = preg_match( '/^https?:\/\//i', $link ) ? $link : 'http://' . $link;
		$host        = strtolower( (string) parse_url( $with_scheme, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure PHP class, no WordPress here.
		if ( '' === $host ) {
			return false;
		}
		foreach ( $this->allowed_hosts as $allowed ) {
			$allowed = strtolower( trim( $allowed ) );
			if ( '' !== $allowed && ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) ) {
				return true;
			}
		}
		return false;
	}
}
