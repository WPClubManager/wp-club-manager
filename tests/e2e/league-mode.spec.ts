/**
 * League mode (wpcm_mode = league): the admin screens load without errors, the
 * club-only features go away, and the front end lists every club's matches
 * rather than only the default club's. The mode is restored afterwards.
 */

import { test, expect } from './helpers/fixtures';
import { visit } from './helpers/admin';
import { ensureDataset, Dataset } from './helpers/dataset';
import { AUTH_FILE, BASE_URL } from './helpers/env';
import { setSettings, SettingValue } from './helpers/settings';

let ds: Dataset;
let previous: Record<string, SettingValue> | undefined;

async function withAdminPage<T>( browser: any, fn: ( page: any ) => Promise<T> ): Promise<T> {
	const context = await browser.newContext( { baseURL: BASE_URL, storageState: AUTH_FILE } );
	try {
		return await fn( await context.newPage() );
	} finally {
		await context.close();
	}
}

test.describe.serial( 'League mode', () => {
	test.beforeAll( async ( { browser }, testInfo ) => {
		testInfo.setTimeout( 900_000 );
		ds = await ensureDataset();
		previous = await withAdminPage( browser, ( page ) => setSettings( page, 'general', { wpcm_mode: 'league' } ) );
	} );

	test.afterAll( async ( { browser } ) => {
		if ( previous ) {
			await withAdminPage( browser, ( page ) => setSettings( page, 'general', previous! ) );
		}
	} );

	test( 'admin screens load without errors and the club-only menus are gone', async ( { page } ) => {
		for ( const path of [
			'/wp-admin/admin.php?page=wpcm-dashboard',
			'/wp-admin/edit.php?post_type=wpcm_match',
			'/wp-admin/post-new.php?post_type=wpcm_match',
			`/wp-admin/post.php?post=${ ds.result2 }&action=edit`,
			'/wp-admin/edit.php?post_type=wpcm_club',
			`/wp-admin/post.php?post=${ ds.away }&action=edit`,
			'/wp-admin/edit.php?post_type=wpcm_player',
			`/wp-admin/post.php?post=${ ds.striker }&action=edit`,
			'/wp-admin/edit.php?post_type=wpcm_table',
			`/wp-admin/post.php?post=${ ds.table }&action=edit`,
			'/wp-admin/admin.php?page=wpcm-settings&tab=general',
			'/wp-admin/admin.php?page=wpcm-settings&tab=matches',
		] ) {
			const res = await page.goto( path );
			expect( res!.status(), path ).toBe( 200 );
			await expect( page.locator( '#adminmenu' ), path ).toBeVisible();
		}
		await expect( page.locator( '#adminmenu a[href*="post_type=wpcm_roster"]' ) ).toHaveCount( 0 );
		await expect( page.locator( '#adminmenu a[href*="taxonomy=wpcm_team"]' ) ).toHaveCount( 0 );
		// The default club setting is a club mode option.
		await page.goto( '/wp-admin/admin.php?page=wpcm-settings&tab=general' );
		await expect( page.locator( '[name="wpcm_default_club"]' ) ).toHaveCount( 0 );
	} );

	test( "[match_list] and the iCal feed list every club's matches", async ( { page, rest } ) => {
		const p = await rest.createPage( `League ${ ds.u } ${ Date.now() }`, `[match_list season="${ ds.season }" title="League"]` );
		await visit( page, p.link );
		await expect( page.locator( '.wpcm-matches-list-item' ) ).toHaveCount( 3 );
		await expect( page.locator( '.wpcm-matches-list' ) ).toContainText( ds.names.third );

		const ics = await ( await page.request.get( '/?feed=wpcm_ical' ) ).text();
		for ( const id of [ ds.result1, ds.result2, ds.fixture ] ) {
			expect( ics, `match ${ id }` ).toContain( `UID:wpcm-match-${ id }@` );
		}
	} );

	test( 'single match and league table pages render', async ( { page, rest } ) => {
		const match = await rest.get( `wp/v2/wpcm_match/${ ds.result2 }` );
		await visit( page, match.link );
		await expect( page.locator( 'body' ) ).toContainText( ds.names.away );
		await expect( page.locator( 'body' ) ).toContainText( ds.names.third );

		const p = await rest.createPage( `League table ${ ds.u } ${ Date.now() }`, `[league_table id="${ ds.table }" title="Standings"]` );
		await visit( page, p.link );
		const table = page.locator( 'table' ).first();
		for ( const name of [ ds.names.home, ds.names.away, ds.names.third ] ) {
			await expect( table ).toContainText( name );
		}
	} );
} );
