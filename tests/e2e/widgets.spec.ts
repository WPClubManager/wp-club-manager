/**
 * Widgets: each WPCM widget is configured through its widget form fields,
 * encoded by the REST widget-types API (as the block widget editor does) and
 * placed on a page in a Legacy Widget block, then checked on the front end.
 * Block themes have no classic sidebars, so this is how the widgets reach a
 * page on the default theme.
 */

import { test, expect } from './helpers/fixtures';
import { newPost, publish, visit } from './helpers/admin';
import { ensureDataset, Dataset } from './helpers/dataset';
import { PNG_1PX, Rest } from './helpers/rest';
import { uid } from './helpers/env';
import { Page } from '@playwright/test';
import { createPlayer, createRoster } from './helpers/wpcm';

let ds: Dataset;

test.beforeAll( async ( {}, testInfo ) => {
	testInfo.setTimeout( 900_000 );
	ds = await ensureDataset();
} );

/** Encode a widget instance from form fields and render it on a new page. */
async function renderWidget( page: Page, rest: Rest, idBase: string, fields: Record<string, string> ) {
	const formData = Object.entries( fields )
		.map( ( [ k, v ] ) => `${ encodeURIComponent( `widget-${ idBase }[1][${ k }]` ) }=${ encodeURIComponent( v ) }` )
		.join( '&' );
	const encoded = await rest.post( `wp/v2/widget-types/${ idBase }/encode`, { number: 1, form_data: formData } );
	expect( encoded.instance?.encoded, `${ idBase } instance` ).toBeTruthy();
	const block = `<!-- wp:legacy-widget ${ JSON.stringify( { idBase, instance: { encoded: encoded.instance.encoded, hash: encoded.instance.hash } } ) } /-->`;
	const p = await rest.createPage( `Widget ${ idBase } ${ uid() }`, block );
	await visit( page, p.link );
	return page.locator( '.wpcm-widget, .widget' ).first();
}

test.describe( 'Widgets', () => {
	test( 'the widget types are registered', async ( { rest } ) => {
		const types: Array<{ id: string }> = await rest.get( 'wp/v2/widget-types?_fields=id' );
		const ids = types.map( ( t ) => t.id );
		for ( const id of [ 'wpcm_fixtures', 'wpcm_results', 'wpcm_players_widget', 'wpcm_standings_widget', 'wpcm_birthdays', 'wpcm_sponsors_widget' ] ) {
			expect( ids, id ).toContain( id );
		}
	} );

	test( 'Fixtures widget lists the next match', async ( { page, rest } ) => {
		const w = await renderWidget( page, rest, 'wpcm_fixtures', {
			title: 'Next up',
			limit: '3',
			season: String( ds.season ),
			show_date: '1',
			show_comp: '1',
		} );
		await expect( w ).toContainText( 'Next up' );
		await expect( w ).toContainText( ds.names.third );
		await expect( w ).not.toContainText( ds.names.away );
	} );

	test( 'Results widget lists the result with its score', async ( { page, rest } ) => {
		const w = await renderWidget( page, rest, 'wpcm_results', {
			title: 'Latest',
			limit: '3',
			season: String( ds.season ),
			show_score: '1',
			show_date: '1',
		} );
		await expect( w ).toContainText( 'Latest' );
		// Each side is listed with its own score.
		const text = ( await w.innerText() ).replace( /\s+/g, ' ' );
		expect( text ).toContain( `${ ds.names.home } 2` );
		expect( text ).toContain( `${ ds.names.away } 1` );
	} );

	test( 'Players widget lists the roster', async ( { page, rest } ) => {
		const w = await renderWidget( page, rest, 'wpcm_players_widget', {
			title: 'Squad',
			id: String( ds.roster ),
			limit: '5',
			orderby: 'number',
			order: 'ASC',
			name_format: 'full',
		} );
		await expect( w ).toContainText( 'Squad' );
		await expect( w ).toContainText( ds.names.striker );
		await expect( w ).toContainText( ds.names.keeper );
	} );

	test( 'Standings widget shows the league table', async ( { page, rest } ) => {
		const w = await renderWidget( page, rest, 'wpcm_standings_widget', {
			title: 'Table',
			id: String( ds.table ),
			limit: '3',
			abbr: '1',
		} );
		await expect( w ).toContainText( 'Table' );
		await expect( w.locator( 'tbody tr' ) ).toHaveCount( 3 );
		await expect( w.locator( 'tbody tr' ).first() ).toContainText( 'DSU' );
	} );

	test( 'Birthdays widget shows a player whose birthday is today', async ( { page, rest, guard } ) => {
		// BUG: Birthdays widget warns "Undefined variable $post" for today's birthdays, see findings/e2e.md
		guard.ignore.push( /Undefined variable \$post in \S*content-widget-birthdays\.php/ );
		// The widget compares dates in UTC, so build the birthday from the UTC date.
		const today = new Date().toISOString().slice( 5, 10 );
		const u = uid();
		const player = await createPlayer( page, rest, { first: 'Birthday', last: `Today${ u }`, dob: `1996-${ today }` } );
		const other = await createPlayer( page, rest, { first: 'Birthday', last: `Later${ u }`, dob: '1996-01-01' === `1996-${ today }` ? '1996-06-01' : '1996-01-01' } );
		const roster = await createRoster( page, rest, { title: `Birthdays ${ u }`, season: ds.season, team: ds.team }, [ player, other ] );
		const w = await renderWidget( page, rest, 'wpcm_birthdays', {
			title: 'Birthdays',
			id: String( roster ),
			date: 'today',
			show_age: '1',
		} );
		await expect( w ).toContainText( 'Birthdays' );
		await expect( w ).toContainText( `Birthday Today${ u }` );
		await expect( w ).toContainText( 'Today' );
		await expect( w ).not.toContainText( `Birthday Later${ u }` );
	} );

	// BUG: Birthdays widget warns "Undefined variable $post" for today's birthdays, see findings/e2e.md
	test.fixme( 'Birthdays widget renders today\'s birthday without PHP warnings', async ( { page, rest } ) => {
		const today = new Date().toISOString().slice( 5, 10 );
		const u = uid();
		const player = await createPlayer( page, rest, { first: 'Warn', last: `Free${ u }`, dob: `1996-${ today }` } );
		const roster = await createRoster( page, rest, { title: `Warn free ${ u }`, season: ds.season, team: ds.team }, [ player ] );
		const w = await renderWidget( page, rest, 'wpcm_birthdays', { title: 'Birthdays', id: String( roster ), date: 'today' } );
		await expect( w ).toContainText( `Warn Free${ u }` );
	} );

	test( 'Sponsors widget links the sponsor logo', async ( { page, rest } ) => {
		const u = uid();
		const logo = await rest.uploadMedia( `sponsor-${ u }.png`, PNG_1PX );
		await newPost( page, 'wpcm_sponsor' );
		await page.fill( '#title', `Sponsor ${ u }` );
		await page.fill( '#wpcm_link_url', 'https://example.com/sponsor' );
		const id = await publish( page );
		rest.track( 'post', 'wpcm_sponsor', id );
		await rest.post( `wp/v2/wpcm_sponsor/${ id }`, { featured_media: logo.id } );

		const w = await renderWidget( page, rest, 'wpcm_sponsors_widget', { title: 'Partners', id: String( id ) } );
		await expect( w ).toContainText( 'Partners' );
		const link = w.locator( 'a[href="https://example.com/sponsor"]' );
		await expect( link ).toHaveCount( 1 );
		await expect( link.locator( 'img' ) ).toHaveCount( 1 );
	} );

	// BUG: Sponsors widget "open in new window" prints an escaped target attribute, see findings/e2e.md
	test.fixme( 'Sponsors widget opens the link in a new window when set', async ( { page, rest } ) => {
		const u = uid();
		await newPost( page, 'wpcm_sponsor' );
		await page.fill( '#title', `New window ${ u }` );
		await page.fill( '#wpcm_link_url', 'https://example.com/nw' );
		await page.locator( '#wpcm_link_nw' ).check();
		const id = await publish( page );
		rest.track( 'post', 'wpcm_sponsor', id );
		const w = await renderWidget( page, rest, 'wpcm_sponsors_widget', { title: 'Partners', id: String( id ) } );
		await expect( w.locator( 'a[href="https://example.com/nw"]' ) ).toHaveAttribute( 'target', '_blank' );
	} );
} );
