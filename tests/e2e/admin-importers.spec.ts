/**
 * CSV importers (Tools > Import): each bundled dummy-data/*-sample.csv is
 * uploaded through the importer screens, previewed and imported.
 *
 * Names in the preview are suffixed with a unique id before importing (the
 * preview is editable), so the test never collides with existing data and
 * can clean up everything it created.
 */

import { test, expect } from './helpers/fixtures';
import { editPost, selectedValues, visit } from './helpers/admin';
import { DUMMY_DATA_DIR, uid } from './helpers/env';
import { Page } from '@playwright/test';
import { Rest } from './helpers/rest';
import * as path from 'path';

type Importer = 'player' | 'staff' | 'club' | 'match';

/**
 * Upload a sample through the importer, suffix the given preview columns
 * with `u`, and import. Returns the result page text.
 */
async function importSample( page: Page, rest: Rest, kind: Importer, u: string, suffixColumns: number[], transform?: Record<number, ( v: string ) => string> ) {
	await page.goto( `/wp-admin/admin.php?import=wpclubmanager_${ kind }_csv` );
	await page.locator( '#upload' ).setInputFiles( path.join( DUMMY_DATA_DIR, `${ kind }-sample.csv` ) );
	await Promise.all( [ page.waitForURL( /step=1/ ), page.locator( '#submit' ).click() ] );
	// The uploaded file is kept as a private attachment; remove it afterwards.
	for ( const media of await rest.get( `wp/v2/media?search=${ kind }-sample&per_page=20&status=inherit,private&context=edit&_fields=id` ) ) {
		rest.track( 'media', 'media', media.id );
	}

	const form = page.locator( '#import-upload-form' );
	await expect( form ).toBeVisible();
	const columns = await form.locator( 'select[name="wpcm_columns[]"]' ).count();
	const rows = form.locator( 'tbody tr' );
	const rowCount = await rows.count();
	// The last row is an empty one for adding a record by hand.
	for ( let r = 0; r < rowCount - 1; r++ ) {
		const inputs = rows.nth( r ).locator( 'input[name="wpcm_import[]"]' );
		expect( await inputs.count() ).toBe( columns );
		for ( const c of suffixColumns ) {
			const value = await inputs.nth( c ).inputValue();
			if ( value ) {
				await inputs.nth( c ).fill( `${ value } ${ u }` );
			}
		}
		for ( const [ c, fn ] of Object.entries( transform || {} ) ) {
			const input = inputs.nth( Number( c ) );
			await input.fill( fn( await input.inputValue() ) );
		}
	}
	await Promise.all( [ page.waitForURL( /step=2/ ), form.locator( 'input[type="submit"]' ).click() ] );
	return page.locator( '#wpbody-content' ).innerText();
}

/** Track every post and term carrying the run's id. */
async function trackByUid( rest: Rest, u: string ) {
	for ( const route of [ 'wpcm_player', 'wpcm_staff', 'wpcm_club', 'wpcm_match' ] ) {
		for ( const post of await rest.findPosts( route, u ) ) {
			rest.track( 'post', route, post.id );
		}
	}
	for ( const route of [ 'wpcm_position', 'wpcm_jobs', 'wpcm_venue', 'wpcm_comp', 'wpcm_season', 'wpcm_team' ] ) {
		for ( const term of await rest.findTerms( route, u ) ) {
			rest.track( 'term', route, term.id );
		}
	}
}

/** BUG: Importer preview raises a PHP 8.1 deprecation, see findings/e2e.md */
const PREVIEW_DEPRECATION = /auto_detect_line_endings is deprecated/;

test.describe( 'Admin: CSV importers', () => {
	test.beforeEach( async ( { guard }, testInfo ) => {
		if ( ! testInfo.title.includes( 'without PHP notices' ) ) {
			guard.ignore.push( PREVIEW_DEPRECATION );
		}
	} );

	// BUG: Importer preview raises a PHP 8.1 deprecation, see findings/e2e.md
	test.fixme( 'the import preview renders without PHP notices', async ( { page, rest } ) => {
		const u = uid();
		try {
			await importSample( page, rest, 'club', u, [ 0, 1 ] );
		} finally {
			await trackByUid( rest, u );
		}
	} );

	test( 'the club sample imports clubs with their venues', async ( { page, rest } ) => {
		const u = uid();
		try {
			const result = await importSample( page, rest, 'club', u, [ 0, 1 ] );
			expect( result ).toContain( 'Import complete' );
		} finally {
			await trackByUid( rest, u );
		}
		const [ barca ] = await rest.findPosts( 'wpcm_club', `Barcelona ${ u }` );
		const [ milan ] = await rest.findPosts( 'wpcm_club', `AC Milan ${ u }` );
		expect( barca, 'Barcelona imported' ).toBeTruthy();
		expect( milan, 'AC Milan imported' ).toBeTruthy();
		const [ nouCamp ] = await rest.findTerms( 'wpcm_venue', `Nou Camp ${ u }` );
		expect( barca.wpcm_venue ).toEqual( [ nouCamp.id ] );
	} );

	test( 'the player sample imports a player with every detail', async ( { page, rest } ) => {
		const u = uid();
		try {
			const result = await importSample( page, rest, 'player', u, [ 2, 3 ] );
			expect( result ).toContain( 'Import complete' );
		} finally {
			await trackByUid( rest, u );
		}
		const [ player ] = await rest.findPosts( 'wpcm_player', `Valencia ${ u }` );
		expect( player, 'player imported' ).toBeTruthy();
		const [ forward ] = await rest.findTerms( 'wpcm_position', `Forward ${ u }` );
		expect( player.wpcm_position ).toEqual( [ forward.id ] );

		await editPost( page, player.id );
		await expect( page.locator( '#_wpcm_firstname' ) ).toHaveValue( 'Enner' );
		await expect( page.locator( '#_wpcm_lastname' ) ).toHaveValue( `Valencia ${ u }` );
		await expect( page.locator( '#wpcm_number' ) ).toHaveValue( '31' );
		await expect( page.locator( '#wpcm_dob' ) ).toHaveValue( '1989-11-04' );
		await expect( page.locator( '#wpcm_height' ) ).toHaveValue( '179cm' );
		await expect( page.locator( '#wpcm_weight' ) ).toHaveValue( '72kg' );
		await expect( page.locator( '#wpcm_hometown' ) ).toHaveValue( 'San Lorenzo' );
		await expect( page.locator( '#wpcm_prevclubs' ) ).toHaveValue( 'Emelec, Pachuca' );
		expect( await selectedValues( page.locator( 'select[name="wpcm_natl"]' ) ) ).toEqual( [ 'ec' ] );
	} );

	// BUG: Player profile fatals for players not saved through the edit screen, see findings/e2e.md
	test.fixme( 'an imported player has a working profile page', async ( { page, rest } ) => {
		const u = uid();
		try {
			await importSample( page, rest, 'player', u, [ 2, 3 ] );
		} finally {
			await trackByUid( rest, u );
		}
		const [ player ] = await rest.findPosts( 'wpcm_player', `Valencia ${ u }` );
		await visit( page, player.link );
		await expect( page.locator( 'h1, h2' ).filter( { hasText: `Valencia ${ u }` } ).first() ).toBeVisible();
	} );

	test( 'the staff sample imports a staff member with every detail', async ( { page, rest } ) => {
		const u = uid();
		try {
			const result = await importSample( page, rest, 'staff', u, [ 1, 2 ] );
			expect( result ).toContain( 'Import complete' );
		} finally {
			await trackByUid( rest, u );
		}
		const [ staff ] = await rest.findPosts( 'wpcm_staff', `Smith ${ u }` );
		expect( staff, 'staff imported' ).toBeTruthy();
		const [ job ] = await rest.findTerms( 'wpcm_jobs', `Physiotherapist ${ u }` );
		expect( staff.wpcm_jobs ).toEqual( [ job.id ] );

		await editPost( page, staff.id );
		await expect( page.locator( '#_wpcm_firstname' ) ).toHaveValue( 'John' );
		await expect( page.locator( '#_wpcm_staff_email' ) ).toHaveValue( 'name@example.com' );
		await expect( page.locator( '#_wpcm_staff_phone' ) ).toHaveValue( '0123456789' );
		await expect( page.locator( '#wpcm_dob' ) ).toHaveValue( '1973-10-14' );
		expect( await selectedValues( page.locator( 'select[name="wpcm_natl"]' ) ) ).toEqual( [ 'us' ] );
	} );

	// BUG: Match importer fails on the bundled sample CSV, see findings/e2e.md
	test.fixme( 'the match sample imports a played match with its lineup', async ( { page, rest } ) => {
		const u = uid();
		// Suffix clubs, competition, season, team, venue and referee, and every lineup name.
		const lineup = ( v: string ) => v.replace( /([^|-]+)-/g, `$1 ${ u }-` );
		try {
			const result = await importSample( page, rest, 'match', u, [ 2, 3, 5, 6, 7, 8, 10 ], { 11: lineup } );
			expect( result ).toContain( 'Import complete' );
		} finally {
			await trackByUid( rest, u );
		}
		const [ match ] = await rest.findPosts( 'wpcm_match', `West Ham United ${ u }` );
		expect( match, 'match imported' ).toBeTruthy();
		expect( match.date ).toMatch( /^2014-12-07T15:00/ );
		await editPost( page, match.id );
		await expect( page.locator( '#wpcm_goals_total_home' ) ).toHaveValue( '1' );
		await expect( page.locator( '#wpcm_goals_total_away' ) ).toHaveValue( '0' );
		await expect( page.locator( '#wpcm_attendance' ) ).toHaveValue( '31,423' );
		await expect( page.locator( '#wpcm_lineup input.player-select:checked' ) ).toHaveCount( 3 );
	} );
} );
