import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { signedInFriend, wp } from './support/helpers.js';

/*
 * Applying to be a Helper and the administrator's decision (ADR 0011).
 */
test.describe( 'Helper applications', () => {
	test( 'a Friend applies, sees what is missing, and is approved in the panel', async ( {
		page,
		browser,
		request,
		isMobile,
	}, testInfo ) => {
		const email = await signedInFriend( page, request, testInfo, 'helper' );

		await page.goto( '/minha-conta/' );
		await page.getByRole( 'link', { name: 'Quero ajudar' } ).click();
		await expect( page ).toHaveTitle( /^Quero ajudar/ );
		const a11y = await new AxeBuilder( { page } ).analyze();
		expect(
			a11y.violations
				.filter( ( v ) =>
					[ 'serious', 'critical' ].includes( v.impact )
				)
				.map( ( v ) => v.id )
		).toEqual( [] );

		await page
			.getByLabel( 'Por que você quer ajudar aqui?' )
			.fill( 'Já passei por isso.' );
		await page
			.getByRole( 'button', { name: 'Enviar candidatura' } )
			.click();
		await expect( page.locator( '#eta-error-example' ) ).toContainText(
			'Escreva como você responderia'
		);
		await expect(
			page.getByLabel( 'Por que você quer ajudar aqui?' )
		).toHaveValue( 'Já passei por isso.' );

		await page.getByLabel( 'Emocional' ).check();
		await page.getByLabel( 'De 1 a 3 horas' ).check();
		await page
			.getByLabel( 'Como você responderia?' )
			.fill( 'Eu perceberia. Estou aqui com você.' );
		await page
			.getByLabel( 'Quando uma conversa pesa' )
			.fill( 'Caminho e descanso.' );
		const agreements = page.locator( 'input[name="agreements[]"]' );
		for ( let i = 0; i < ( await agreements.count() ); i++ ) {
			await agreements.nth( i ).check();
		}
		await page
			.getByRole( 'button', { name: 'Enviar candidatura' } )
			.click();
		await expect( page.getByRole( 'status' ) ).toContainText(
			'Sua candidatura chegou'
		);

		if ( isMobile ) {
			return; // wp-admin is used on desktop.
		}
		const adminContext = await browser.newContext( {
			ignoreHTTPSErrors: true,
		} );
		const admin = await adminContext.newPage();
		await admin.goto( '/wp-login.php' );
		await admin.locator( '#user_login' ).fill( 'admin' );
		await admin.locator( '#user_pass' ).fill( 'admin' );
		await admin.locator( '#wp-submit' ).click();
		await admin.goto( '/wp-admin/edit.php?post_type=eta_helper_app' );
		await admin.locator( 'a.row-title' ).first().click();
		await expect( admin.locator( '#eta-helper-answers' ) ).toContainText(
			'Caminho e descanso.'
		);
		await admin.getByRole( 'button', { name: 'Aprovar' } ).click();
		await expect(
			admin.locator( '.notice-success', {
				hasText: 'Candidatura aprovada',
			} )
		).toContainText( 'Candidatura aprovada' );
		await adminContext.close();

		await page.goto( '/minha-conta/' );
		await expect( page.locator( '.eta-account' ) ).toContainText(
			'Você é Ajudador'
		);
		expect( email ).toContain( '@' );
	} );

	test( 'a Helper finds a request by its summary, joins, replies, and the author closes it to new Helpers', async ( {
		page,
		browser,
		request,
	}, testInfo ) => {
		await signedInFriend( page, request, testInfo, 'author-h' );
		await page.goto( '/escrever/' );
		await page.getByLabel( 'Título' ).fill( 'Pedido para Ajudadores' );
		await page
			.getByLabel( 'O que está acontecendo?' )
			.fill( 'Texto que o Ajudador lê antes de decidir.' );
		await page.getByRole( 'button', { name: 'Enviar pedido' } ).click();
		const code = new URL( page.url() ).pathname
			.split( '/' )
			.filter( Boolean )
			.pop();
		const summary = `Resumo de teste ${ testInfo.project.name } ${ Date.now() }`;
		wp( 'euteajudo', 'summary', code, summary );

		const helperContext = await browser.newContext( {
			ignoreHTTPSErrors: true,
		} );
		const helper = await helperContext.newPage();
		const helperEmail = await signedInFriend(
			helper,
			request,
			testInfo,
			'helper-h'
		);
		wp( 'user', 'set-role', helperEmail, 'eta_helper' );

		await helper.goto( '/ajudar/' );
		const item = helper.locator( '.eta-board li', { hasText: summary } );
		await expect( item ).toBeVisible();
		await expect( item ).not.toContainText( 'Pedido para Ajudadores' );
		const a11y = await new AxeBuilder( { page: helper } ).analyze();
		expect(
			a11y.violations
				.filter( ( v ) =>
					[ 'serious', 'critical' ].includes( v.impact )
				)
				.map( ( v ) => v.id )
		).toEqual( [] );

		await item.getByRole( 'link' ).click();
		await expect( helper ).toHaveURL( new RegExp( `/ajudar/${ code }/$` ) );
		await expect( helper.locator( '.eta-msg-request' ) ).toContainText(
			'Texto que o Ajudador lê'
		);
		await expect( helper.getByLabel( 'Responder' ) ).toHaveCount( 0 );
		await helper
			.getByRole( 'button', { name: 'Quero ajudar neste pedido' } )
			.click();
		await helper
			.getByLabel( 'Responder' )
			.fill( 'Oi. Estou aqui com você.' );
		await helper.getByRole( 'button', { name: 'Enviar resposta' } ).click();
		await expect( helper.locator( '.eta-msg-mine' ).last() ).toContainText(
			'Estou aqui com você'
		);

		await page.reload();
		await expect( page.locator( '.eta-msg-other' ).last() ).toContainText(
			'Estou aqui com você'
		);
		await page
			.getByRole( 'button', { name: 'Deixar só quem já está aqui' } )
			.click();
		await expect(
			page.getByRole( 'button', { name: 'Abrir para novos Ajudadores' } )
		).toBeVisible();

		await helper.reload();
		await expect( helper.getByLabel( 'Responder' ) ).toBeVisible();
		await helper.goto( '/ajudar/' );
		await expect(
			helper.locator( '.eta-board li', { hasText: summary } )
		).toHaveCount( 0 );
		await helperContext.close();
	} );

	test( 'the author reports a Helper reply and removes that Helper, who then sees the conversation closed', async ( {
		page,
		browser,
		request,
	}, testInfo ) => {
		await signedInFriend( page, request, testInfo, 'author-d' );
		await page.goto( '/escrever/' );
		await page.getByLabel( 'Título' ).fill( 'Pedido com desconforto' );
		await page
			.getByLabel( 'O que está acontecendo?' )
			.fill( 'Texto do pedido.' );
		await page.getByRole( 'button', { name: 'Enviar pedido' } ).click();
		const code = new URL( page.url() ).pathname
			.split( '/' )
			.filter( Boolean )
			.pop();
		wp( 'euteajudo', 'summary', code, 'Resumo para desconforto.' );

		const helperContext = await browser.newContext( {
			ignoreHTTPSErrors: true,
		} );
		const helper = await helperContext.newPage();
		const helperEmail = await signedInFriend(
			helper,
			request,
			testInfo,
			'helper-d'
		);
		wp( 'user', 'set-role', helperEmail, 'eta_helper' );
		await helper.goto( `/ajudar/${ code }/` );
		await helper
			.getByRole( 'button', { name: 'Quero ajudar neste pedido' } )
			.click();
		await helper.getByLabel( 'Responder' ).fill( 'Me passa seu telefone.' );
		await helper.getByRole( 'button', { name: 'Enviar resposta' } ).click();

		await page.reload();
		const answer = page.locator( '.eta-msg-other' ).last();
		await answer.getByText( 'Denunciar', { exact: true } ).click();
		await answer.getByLabel( 'Pediu contato ou dados pessoais' ).check();
		await answer.getByRole( 'button', { name: 'Enviar denúncia' } ).click();
		await expect( page.locator( '.eta-msg-other' ).last() ).toContainText(
			'Você denunciou esta mensagem'
		);

		const again = page.locator( '.eta-msg-other' ).last();
		await again
			.getByText( 'Não me senti confortável', { exact: true } )
			.click();
		await again
			.getByLabel( 'Também tirar esta pessoa da minha conversa' )
			.check();
		await again
			.getByRole( 'button', { name: 'Enviar', exact: true } )
			.click();
		await expect( page.locator( '.eta-msg-other' ).last() ).toContainText(
			'não acompanha mais a conversa'
		);

		await helper.reload();
		await expect( helper.getByRole( 'status' ) ).toContainText(
			'Esta conversa foi encerrada'
		);
		await expect( helper.getByLabel( 'Responder' ) ).toHaveCount( 0 );
		await expect( helper.locator( 'body' ) ).not.toContainText(
			'Não me senti confortável'
		);
		await helperContext.close();
	} );
} );
