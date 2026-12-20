/**
 * Taxonomy screens: seasons, competitions, teams, positions, jobs and venues.
 * Each term is added through the AJAX "Add New" form with its extra fields,
 * checked in the list table, edited on the term edit screen and checked again.
 */

import { test, expect } from './helpers/fixtures';
import { addTerm, editTerm, termScreenUrl } from './helpers/wpcm';
import { uid } from './helpers/env';
import { Page } from '@playwright/test';

type Case = {
	taxonomy: string;
	label: string;
	/** Extra fields on the add and edit forms, with the list column that shows each. */
	meta?: Array<{ field: string; column?: string; add: string; edit: string }>;
};

const CASES: Case[] = [
	{ taxonomy: 'wpcm_season', label: 'Season' },
	{ taxonomy: 'wpcm_comp', label: 'Competition', meta: [ { field: 'term_meta[wpcm_comp_label]', column: 'label', add: 'CUP', edit: 'TROPHY' } ] },
	{ taxonomy: 'wpcm_team', label: 'Team', meta: [ { field: 'term_meta[wpcm_team_label]', column: 'label', add: 'Firsts', edit: 'Reserves' } ] },
	{ taxonomy: 'wpcm_position', label: 'Position' },
	{ taxonomy: 'wpcm_jobs', label: 'Job' },
	{
		taxonomy: 'wpcm_venue',
		label: 'Venue',
		meta: [
			{ field: 'term_meta[wpcm_address]', column: 'address', add: '1 Add Road, Leeds', edit: '2 Edit Street, York' },
			{ field: 'term_meta[wpcm_capacity]', column: 'capacity', add: '1000', edit: '2000' },
		],
	},
];

async function updateTerm( page: Page ) {
	// WordPress redirects with message=3 ("Item updated") after a save.
	await Promise.all( [ page.waitForURL( /message=3/ ), page.locator( '#edittag input[type="submit"].button-primary' ).click() ] );
}

/**
 * BUG: Venue edit screen geocodes the address on every view and warns, see
 * findings/e2e.md. Ignored here; asserted by the venue fixme test below.
 */
const VENUE_GEOCODER_WARNINGS = /Attempt to read property "(lat|lng)" on|Undefined variable \$(latitude|longitude)|class-wpcm-geocoder\.php/;

/**
 * The address as the server rendered it. On the venue screen the Google
 * location picker rewrites the field in the browser (see the fixme below).
 */
async function renderedValue( page: Page, field: string ): Promise<string> {
	return page.locator( `#edittag [name="${ field }"]` ).evaluate( ( el: HTMLInputElement ) => el.defaultValue );
}

for ( const c of CASES ) {
	test( `${ c.label }: add with extra fields, list, edit and save`, async ( { page, rest, guard } ) => {
		guard.ignore.push( VENUE_GEOCODER_WARNINGS );
		const u = uid();
		const name = `E2E ${ c.label } ${ u }`;
		const addMeta = Object.fromEntries( ( c.meta || [] ).map( ( m ) => [ m.field, m.add ] ) );
		const id = await addTerm( page, rest, c.taxonomy, name, addMeta, `About ${ name }` );

		// Search, so the term is listed whatever page it would fall on.
		await page.goto( `${ termScreenUrl( c.taxonomy ) }&s=${ encodeURIComponent( u ) }` );
		const row = page.locator( `#tag-${ id }` );
		await expect( row ).toContainText( name );
		for ( const m of c.meta || [] ) {
			if ( m.column ) {
				await expect( row.locator( `td.column-${ m.column }` ), m.field ).toHaveText( m.add );
			}
		}

		await editTerm( page, c.taxonomy, id );
		await expect( page.locator( '#name' ) ).toHaveValue( name );
		await expect( page.locator( '#description' ) ).toHaveValue( `About ${ name }` );
		for ( const m of c.meta || [] ) {
			expect( await renderedValue( page, m.field ), m.field ).toBe( m.add );
		}

		if ( c.taxonomy === 'wpcm_venue' ) {
			await page.waitForLoadState( 'networkidle' );
		}
		await page.fill( '#name', `${ name } renamed` );
		for ( const m of c.meta || [] ) {
			await page.locator( `#edittag [name="${ m.field }"]` ).fill( m.edit );
		}
		await updateTerm( page );

		const term = await rest.get( `wp/v2/${ c.taxonomy }/${ id }` );
		expect( term.name ).toBe( `${ name } renamed` );
		await editTerm( page, c.taxonomy, id );
		for ( const m of c.meta || [] ) {
			expect( await renderedValue( page, m.field ), m.field ).toBe( m.edit );
		}
		await page.goto( `${ termScreenUrl( c.taxonomy ) }&s=${ encodeURIComponent( u ) }` );
		for ( const m of c.meta || [] ) {
			if ( m.column ) {
				await expect( row.locator( `td.column-${ m.column }` ), m.field ).toHaveText( m.edit );
			}
		}
	} );
}

// BUG: Team, competition and venue screens warn for terms created outside the admin screens, see findings/e2e.md
test.fixme( 'terms created through REST (or the importer and wizard) list and edit without warnings', async ( { page, rest } ) => {
	const u = uid();
	for ( const taxonomy of [ 'wpcm_team', 'wpcm_comp', 'wpcm_venue' ] ) {
		const term = await rest.createTerm( taxonomy, { name: `REST ${ taxonomy } ${ u }` } );
		await page.goto( `${ termScreenUrl( taxonomy ) }&s=${ u }` );
		await expect( page.locator( `#tag-${ term.id }` ) ).toBeVisible();
		await editTerm( page, taxonomy, term.id );
	}
} );

// BUG: Venue edit screen geocodes the address on every view and clears it without a Maps API key, see findings/e2e.md
test.fixme( 'the venue edit screen keeps the address and raises no warnings', async ( { page, rest } ) => {
	const u = uid();
	const id = await addTerm( page, rest, 'wpcm_venue', `Keep Address ${ u }`, { 'term_meta[wpcm_address]': '3 Keep Lane, Hull' } );
	await editTerm( page, 'wpcm_venue', id );
	await page.waitForLoadState( 'networkidle' );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_address]"]' ) ).toHaveValue( '3 Keep Lane, Hull' );
} );
