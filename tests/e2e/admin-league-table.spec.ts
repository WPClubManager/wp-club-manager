/**
 * League tables: standings calculated from match results, manual
 * adjustments through the table edit screen, and the single table page.
 */

import { test, expect } from './helpers/fixtures';
import { choose, editPost, publish, visit } from './helpers/admin';
import { ensureDataset, Dataset } from './helpers/dataset';
import { createClub, createTable } from './helpers/wpcm';
import { uid } from './helpers/env';
import { Page } from '@playwright/test';

let ds: Dataset;

test.beforeAll( async ( {}, testInfo ) => {
	testInfo.setTimeout( 900_000 );
	ds = await ensureDataset();
} );

/** The visible totals row of a club in the table stats box. */
function totals( page: Page, club: number ) {
	return page.locator( `#wpcm-table-stats tr.count-row[data-club="${ club }"]` );
}

function standingsRow( page: Page, name: string ) {
	return page.locator( '.wpcm-standings tbody tr', { hasText: name } );
}

test.describe( 'League tables', () => {
	/** Home beat Away 2-1; Away drew 1-1 with Third. */
	const EXPECTED = ( d: Dataset ): Record<number, Record<string, string>> => ( {
		[ d.home ]: { p: '1', w: '1', d: '0', l: '0', f: '2', a: '1', pts: '3' },
		[ d.away ]: { p: '2', w: '0', d: '1', l: '1', f: '2', a: '3', pts: '1' },
		[ d.third ]: { p: '1', w: '0', d: '1', l: '0', f: '1', a: '1', pts: '1' },
	} );

	async function expectEditScreenStats( page: Page ) {
		for ( const [ club, stats ] of Object.entries( EXPECTED( ds ) ) ) {
			for ( const [ stat, value ] of Object.entries( stats ) ) {
				await expect( totals( page, Number( club ) ).locator( `td.wpcm-table-stats-total input[data-index="${ stat }"]` ), `${ stat } of club ${ club }` ).toHaveValue( value );
			}
		}
	}

	test( 'match results feed the table on the edit screen once the table is saved', async ( { page, rest } ) => {
		const id = await createTable( page, rest, { title: `Results Table ${ uid() }`, comp: ds.comp, season: ds.season, team: ds.team }, [ ds.home, ds.away, ds.third ] );
		await editPost( page, id );
		await publish( page );
		await expectEditScreenStats( page );
	} );

	// BUG: League table edit screen shows zeros for clubs just added, see findings/e2e.md
	test.fixme( 'a club added with "Add club" shows its results on the edit screen', async ( { page, rest } ) => {
		// Clubs that played in the competition are listed automatically, so
		// take one out and add it back the way a user adds a new club.
		const id = await createTable( page, rest, { title: `Re-add Table ${ uid() }`, comp: ds.comp, season: ds.season, team: ds.team } );
		await editPost( page, id );
		await totals( page, ds.third ).locator( 'input[name="record"]' ).check();
		await page.locator( '.wpcm-table-delete-row' ).click();
		await publish( page );
		await expect( totals( page, ds.third ) ).toHaveCount( 0 );
		await choose( page, '.wpcm-table-stats-footer select#id', [ String( ds.third ) ] );
		await page.locator( '.wpcm-table-add-row' ).click();
		await publish( page );
		await expectEditScreenStats( page );
	} );

	test( 'the single table page ranks clubs by points then goal difference', async ( { page, rest } ) => {
		const table = await rest.get( `wp/v2/wpcm_table/${ ds.table }` );
		await visit( page, table.link );
		const rows = page.locator( '.wpcm-standings tbody tr' );
		await expect( rows ).toHaveCount( 3 );
		await expect( rows.nth( 0 ).locator( 'td.club' ) ).toContainText( ds.names.home );
		await expect( rows.nth( 1 ).locator( 'td.club' ) ).toContainText( ds.names.third );
		await expect( rows.nth( 2 ).locator( 'td.club' ) ).toContainText( ds.names.away );
		const home = standingsRow( page, ds.names.home );
		await expect( home.locator( 'td.pos' ) ).toHaveText( '1' );
		await expect( home.locator( 'td.p' ) ).toHaveText( '1' );
		await expect( home.locator( 'td.w' ) ).toHaveText( '1' );
		await expect( home.locator( 'td.f' ) ).toHaveText( '2' );
		await expect( home.locator( 'td.a' ) ).toHaveText( '1' );
		await expect( home.locator( 'td.pts' ) ).toHaveText( '3' );
		await expect( standingsRow( page, ds.names.away ).locator( 'td.d' ) ).toHaveText( '1' );
		await expect( standingsRow( page, ds.names.away ).locator( 'td.l' ) ).toHaveText( '1' );
	} );

	// BUG: Default club is never highlighted in league tables, see findings/e2e.md
	test.fixme( 'the default club is highlighted in the table', async ( { page, rest } ) => {
		const table = await rest.get( `wp/v2/wpcm_table/${ ds.table }` );
		await visit( page, table.link );
		await expect( standingsRow( page, ds.names.home ) ).toHaveClass( /highlighted/ );
	} );

	test( 'a manual adjustment on the edit screen is saved and changes the standings', async ( { page, rest } ) => {
		const u = uid();
		const a = await createClub( page, rest, { title: `Adjust A ${ u }` } );
		const b = await createClub( page, rest, { title: `Adjust B ${ u }` } );
		const id = await createTable( page, rest, { title: `Adjust Table ${ u }` }, [ a, b ] );

		await editPost( page, id );
		await expect( totals( page, a ) ).toHaveCount( 1 );
		await expect( totals( page, b ) ).toHaveCount( 1 );
		// Give B six points and two wins by editing its totals.
		const pts = totals( page, b ).locator( 'td.wpcm-table-stats-total input[data-index="pts"]' );
		await pts.fill( '6' );
		await pts.dispatchEvent( 'change' );
		const w = totals( page, b ).locator( 'td.wpcm-table-stats-total input[data-index="w"]' );
		await w.fill( '2' );
		await w.dispatchEvent( 'change' );
		// The hidden manual input holds total minus automatic stats.
		await expect( page.locator( `input[name="wpcm_table_stats[${ b }][pts]"]` ) ).toHaveValue( '6' );
		await publish( page );

		await expect( totals( page, b ).locator( 'td.wpcm-table-stats-total input[data-index="pts"]' ) ).toHaveValue( '6' );
		await expect( page.locator( `input[name="wpcm_table_stats[${ b }][w]"]` ) ).toHaveValue( '2' );

		const table = await rest.get( `wp/v2/wpcm_table/${ id }` );
		await visit( page, table.link );
		const rows = page.locator( '.wpcm-standings tbody tr' );
		await expect( rows.nth( 0 ).locator( 'td.club' ) ).toContainText( `Adjust B ${ u }` );
		await expect( rows.nth( 0 ).locator( 'td.pts' ) ).toHaveText( '6' );
		await expect( rows.nth( 0 ).locator( 'td.w' ) ).toHaveText( '2' );
		await expect( standingsRow( page, `Adjust A ${ u }` ).locator( 'td.pts' ) ).toHaveText( '0' );
	} );

	test( 'a club can be removed from a table', async ( { page, rest } ) => {
		const u = uid();
		const a = await createClub( page, rest, { title: `Remove A ${ u }` } );
		const b = await createClub( page, rest, { title: `Remove B ${ u }` } );
		const id = await createTable( page, rest, { title: `Remove Table ${ u }` }, [ a, b ] );
		await editPost( page, id );
		await totals( page, a ).locator( 'input[name="record"]' ).check();
		await page.locator( '.wpcm-table-delete-row' ).click();
		await publish( page );
		await expect( totals( page, a ) ).toHaveCount( 0 );
		await expect( totals( page, b ) ).toHaveCount( 1 );
	} );
} );
