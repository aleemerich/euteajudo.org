<?php
/**
 * Unit tests for personal data masking.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Tests\Unit\HelpRequests;

use EuTeAjudo\HelpRequests\PersonalDataMask;
use PHPUnit\Framework\TestCase;

/**
 * Phones, emails, CPF, CEP and links are removed; ordinary numbers stay.
 */
final class PersonalDataMaskTest extends TestCase {

	private const R = '[removed]';

	/**
	 * Masks with a short placeholder.
	 *
	 * @param string $text Text.
	 */
	private function mask( string $text ): string {
		return ( new PersonalDataMask( self::R ) )->mask( $text );
	}

	/**
	 * Texts with personal data and the expected result.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function personal_data(): array {
		return array(
			'email'                 => array( 'me escreve em maria.silva+x@gmail.com depois', 'me escreve em [removed] depois' ),
			'mobile with area code' => array( 'meu zap (11) 91234-5678 ok', 'meu zap [removed] ok' ),
			'mobile plain'          => array( 'liga 11912345678', 'liga [removed]' ),
			'mobile with country'   => array( 'numero +55 11 91234 5678.', 'numero [removed].' ),
			'landline'              => array( 'fixo 3333-4444 de casa', 'fixo [removed] de casa' ),
			'cpf formatted'         => array( 'cpf 123.456.789-09', 'cpf [removed]' ),
			'cpf plain'             => array( 'cpf 12345678909', 'cpf [removed]' ),
			'cep'                   => array( 'moro no cep 01310-100', 'moro no cep [removed]' ),
			'https link'            => array( 'veja https://instagram.com/maria_silva', 'veja [removed]' ),
			'www link'              => array( 'olha www.facebook.com/maria', 'olha [removed]' ),
			'bare domain with path' => array( 'meu perfil instagram.com/maria_s', 'meu perfil [removed]' ),
			'two items'             => array( 'a@b.co e 99999-8888', '[removed] e [removed]' ),
			'spoken email'          => array( 'meu email é alessandro ponto emerich arroba gmil  ponto com ok', 'meu email é [removed] ok' ),
			'spoken email provider' => array( 'meu e-mail é fulano arroba gmail ponto com', 'meu e-mail é [removed]' ),
			'spoken email no dot'   => array( 'manda pra fulano arroba hotmail', 'manda pra [removed]' ),
			'email with spaces'     => array( 'escreve pra maria @ gmail . com', 'escreve pra [removed]' ),
			'spelled phone'         => array( 'meu nomero é nove, oito sete sei cinco cinco quatro tres um, ok', 'meu nomero é [removed], ok' ),
			'spaced digits'         => array( 'liga 9 8 7 6 5 4 3 2 1 hoje', 'liga [removed] hoje' ),
			'mixed digits'          => array( 'zap onze 9 8 sete 6 5 4 3 2', 'zap [removed]' ),
			'handle'                => array( 'me acha no @maria_silva22 lá', 'me acha no [removed] lá' ),
			'named handle'          => array( 'meu insta é maria.silva', 'meu insta é [removed]' ),
			'named handle colon'    => array( 'tiktok: mariazinha_oficial', 'tiktok: [removed]' ),
		);
	}

	/**
	 * Masks each kind of personal data.
	 *
	 * @dataProvider personal_data
	 *
	 * @param string $text     Input.
	 * @param string $expected Output.
	 */
	public function test_masks_personal_data( string $text, string $expected ): void {
		$this->assertSame( $expected, $this->mask( $text ) );
	}

	/**
	 * Ordinary numbers and text that must stay as written.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function ordinary_text(): array {
		return array(
			'age'           => array( 'tenho 35 anos e 2 filhos' ),
			'year'          => array( 'desde 2019 estou assim' ),
			'date'          => array( 'fui demitido em 22/11/2026' ),
			'money'         => array( 'devo R$ 1.500,00 de aluguel' ),
			'time'          => array( 'acordo às 3h, às vezes 03:30' ),
			'percent'       => array( 'gasto 70% do salário' ),
			'sentence dots' => array( 'não sei.mais o que fazer...sério' ),
			'accents'       => array( 'Não consigo dormir, é difícil' ),
			'few numbers'   => array( 'faz um dois anos, talvez três' ),
			'counting'      => array( 'contei um, dois, três e parei' ),
			'i know'        => array( 'eu sei, eu sei, eu sei que é difícil' ),
			'social talk'   => array( 'o instagram é muito ruim pra mim' ),
			'social colon'  => array( 'facebook: não uso mais' ),
			'at sign word'  => array( 'chego @ 10h no trabalho' ),
		);
	}

	/**
	 * Leaves ordinary text untouched.
	 *
	 * @dataProvider ordinary_text
	 *
	 * @param string $text Input.
	 */
	public function test_keeps_ordinary_text( string $text ): void {
		$this->assertSame( $text, $this->mask( $text ) );
	}

	public function test_reports_whether_anything_was_masked(): void {
		$mask = new PersonalDataMask( self::R );

		$this->assertTrue( $mask->contains_personal_data( 'liga 11912345678' ) );
		$this->assertFalse( $mask->contains_personal_data( 'tenho 35 anos' ) );
	}

	public function test_links_to_allowed_sites_stay(): void {
		$mask = new PersonalDataMask( self::R, array( 'cvv.org.br', 'gov.br' ) );

		$this->assertSame( 'ligue ou entre em https://www.cvv.org.br/chat/ hoje', $mask->mask( 'ligue ou entre em https://www.cvv.org.br/chat/ hoje' ) );
		$this->assertSame( 'veja www.gov.br/saude.', $mask->mask( 'veja www.gov.br/saude.' ), 'Subdomains and www of an allowed site.' );
		$this->assertSame( 'veja cvv.org.br/ajuda', $mask->mask( 'veja cvv.org.br/ajuda' ) );
		$this->assertSame( 'olha [removed]', $mask->mask( 'olha https://instagram.com/maria' ) );
		$this->assertSame( 'olha [removed]', $mask->mask( 'olha https://cvv.org.br.golpe.com/x' ), 'Only the real host counts.' );
		$this->assertSame( 'olha [removed]', $mask->mask( 'olha https://naocvv.org.br/x' ) );
		$this->assertSame( 'leia www.gov.br/noticia/12345678 e me liga [removed]', $mask->mask( 'leia www.gov.br/noticia/12345678 e me liga 11912345678' ), 'Digits inside an allowed link are not a phone.' );
	}

	public function test_scan_removes_certain_data_and_holds_suspect_data_in_order(): void {
		$mask   = new PersonalDataMask( self::R );
		$result = $mask->scan( 'liga 11912345678 ou nove oito sete seis cinco quatro três dois, meu insta é maria.silva e @joao_22', '[held]' );

		$this->assertSame( 'liga [removed] ou [held], meu insta é [held] e [held]', $result['text'] );
		$this->assertSame(
			array(
				array(
					'original' => 'nove oito sete seis cinco quatro três dois',
					'rule'     => 'number_run',
				),
				array(
					'original' => 'maria.silva',
					'rule'     => 'network_handle',
				),
				array(
					'original' => '@joao_22',
					'rule'     => 'handle',
				),
			),
			$result['holds'],
			'Holds follow the order of the text, not the order of the rules.'
		);
	}

	public function test_scan_keeps_a_typed_hold_placeholder_from_shifting_the_order(): void {
		$result = ( new PersonalDataMask( self::R ) )->scan( 'escrevi [held] de propósito e @maria_s', '[held]' );

		$this->assertSame( 'escrevi (held) de propósito e [held]', $result['text'] );
		$this->assertCount( 1, $result['holds'] );
	}

	public function test_scan_without_suspects_holds_nothing(): void {
		$result = ( new PersonalDataMask( self::R ) )->scan( 'tenho 35 anos', '[held]' );

		$this->assertSame( 'tenho 35 anos', $result['text'] );
		$this->assertSame( array(), $result['holds'] );
	}
}
