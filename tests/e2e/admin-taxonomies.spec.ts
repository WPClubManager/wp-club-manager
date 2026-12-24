/**
 * Taxonomy screens: seasons, competitions, teams, positions, jobs and venues.
 * Each term is added through the AJAX "Add New" form with its extra fields,
 * checked in the list table, edited on the term edit screen and checked again.
 */

import { test, expect } from './helpers/fixtures';
import { addTerm, editTerm, termScreenUrl } from './helpers/wpcm';
import { uid } from './helpers/env';
import { setSettings } from './helpers/settings';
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
 * The address as the server rendered it. On the venue screen the Google
 * location picker may rewrite the field in the browser when an API key is set.
 */
async function renderedValue( page: Page, field: string ): Promise<string> {
	return page.locator( `#edittag [name="${ field }"]` ).evaluate( ( el: HTMLInputElement ) => el.defaultValue );
}

for ( const c of CASES ) {
	test( `${ c.label }: add with extra fields, list, edit and save`, async ( { page, rest } ) => {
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

test( 'terms created through REST (or the importer and wizard) list and edit without warnings', async ( { page, rest } ) => {
	const u = uid();
	for ( const taxonomy of [ 'wpcm_team', 'wpcm_comp', 'wpcm_venue' ] ) {
		const term = await rest.createTerm( taxonomy, { name: `REST ${ taxonomy } ${ u }` } );
		await page.goto( `${ termScreenUrl( taxonomy ) }&s=${ u }` );
		await expect( page.locator( `#tag-${ term.id }` ) ).toBeVisible();
		await editTerm( page, taxonomy, term.id );
	}
} );

test( 'the venue edit screen keeps the address and raises no warnings', async ( { page, rest } ) => {
	const u = uid();
	const id = await addTerm( page, rest, 'wpcm_venue', `Keep Address ${ u }`, { 'term_meta[wpcm_address]': '3 Keep Lane, Hull' } );
	await editTerm( page, 'wpcm_venue', id );
	await page.waitForLoadState( 'networkidle' );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_address]"]' ) ).toHaveValue( '3 Keep Lane, Hull' );
} );

/**
 * Just enough of the Google Maps API for the location picker to start, with the
 * marker exposed so a test can drag it. Reverse geocoding returns a fixed address.
 */
const GOOGLE_MAPS_STUB = `
	( function() {
		function LatLng( lat, lng ) { this.lat = function() { return lat; }; this.lng = function() { return lng; }; }
		function Map() {}
		Map.prototype.panTo = Map.prototype.setCenter = Map.prototype.addListener = function() {};
		function Marker( options ) { this.position = options.position; this.listeners = {}; window.e2eMarker = this; }
		Marker.prototype.setPosition = function( position ) { this.position = position; };
		function Geocoder() {}
		Geocoder.prototype.geocode = function( request, callback ) {
			callback( [ { types: [], formatted_address: 'Picked Road, Hull', address_components: [] } ], 'OK' );
		};
		window.e2eDragPin = function( lat, lng ) {
			window.e2eMarker.setPosition( new LatLng( lat, lng ) );
			window.e2eMarker.listeners.drag();
			window.e2eMarker.listeners.dragend();
		};
		window.google = { maps: {
			LatLng: LatLng, Map: Map, Marker: Marker, Geocoder: Geocoder,
			GeocoderStatus: { OK: 'OK', OVER_QUERY_LIMIT: 'OVER_QUERY_LIMIT' },
			MapTypeId: { ROADMAP: 'roadmap' },
			places: { Autocomplete: function() {} },
			event: { trigger: function() {}, addListener: function( target, name, callback ) {
				if ( target.listeners ) { target.listeners[ name ] = callback; }
			} }
		} };
	}() );
`;

test( 'a dragged venue pin is saved, and is not passed on to the next venue added', async ( { page, rest } ) => {
	await page.route( /maps\.googleapis\.com/, ( route ) => route.fulfill( { contentType: 'text/javascript', body: GOOGLE_MAPS_STUB } ) );
	const u = uid();
	const address = page.locator( '#addtag [name="term_meta[wpcm_address]"]' );
	const typed = page.locator( '#addtag [name="wpcm_address_typed"]' );

	const submit = async ( name: string ) => {
		await page.fill( '#tag-name', name );
		await page.click( '#addtag #submit' );
		const row = page.locator( '#the-list tr', { hasText: name } ).first();
		await expect( row ).toBeVisible();
		const id = Number( ( await row.getAttribute( 'id' ) )?.replace( 'tag-', '' ) );
		rest.track( 'term', 'wpcm_venue', id );
		return id;
	};

	await page.goto( termScreenUrl( 'wpcm_venue' ) );
	// The picker fills in the address when it starts. That is not a typed address.
	await expect( address ).toHaveValue( 'Picked Road, Hull' );
	await expect( typed ).toHaveValue( '' );

	await address.fill( 'Typed Road, Hull' );
	await expect( typed ).toHaveValue( '1' );
	await page.evaluate( () => ( window as any ).e2eDragPin( 53.7461, -0.3677 ) );
	await expect( typed ).toHaveValue( '' );
	const dragged = await submit( `Dragged Venue ${ u }` );

	// Second venue without reloading: the hidden inputs still hold the first one's pin.
	await expect( page.locator( '#addtag [name="wpcm_rendered_latitude"]' ) ).toHaveValue( '53.7461' );
	await address.fill( `Unfindable ${ u }` );
	const next = await submit( `Next Venue ${ u }` );

	await editTerm( page, 'wpcm_venue', dragged );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_latitude]"]' ) ).toHaveValue( '53.7461' );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_longitude]"]' ) ).toHaveValue( '-0.3677' );
	await editTerm( page, 'wpcm_venue', next );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_latitude]"]' ) ).toHaveValue( '' );
} );

test( 'a venue pin dragged while the previous venue is saving is kept', async ( { page, rest } ) => {
	await page.route( /maps\.googleapis\.com/, ( route ) => route.fulfill( { contentType: 'text/javascript', body: GOOGLE_MAPS_STUB } ) );
	let release: () => void = () => {};
	const held = new Promise<void>( ( resolve ) => ( release = resolve ) );
	await page.route( /admin-ajax\.php/, async ( route ) => {
		if ( ( route.request().postData() || '' ).includes( 'action=add-tag' ) ) {
			await held;
		}
		await route.continue();
	} );
	const u = uid();
	const address = page.locator( '#addtag [name="term_meta[wpcm_address]"]' );
	const rowFor = ( name: string ) => page.locator( '#the-list tr', { hasText: name } ).first();
	const track = async ( name: string ) => {
		await expect( rowFor( name ) ).toBeVisible();
		const id = Number( ( await rowFor( name ).getAttribute( 'id' ) )?.replace( 'tag-', '' ) );
		rest.track( 'term', 'wpcm_venue', id );
		return id;
	};

	await page.goto( termScreenUrl( 'wpcm_venue' ) );
	await expect( address ).toHaveValue( 'Picked Road, Hull' );
	await page.evaluate( () => ( window as any ).e2eDragPin( 53.7461, -0.3677 ) );
	await page.fill( '#tag-name', `Slow Venue ${ u }` );
	const sent = page.waitForRequest( ( r ) => ( r.postData() || '' ).includes( 'action=add-tag' ) );
	await page.click( '#addtag #submit' );
	await sent;

	// The first venue is still saving when the pin is placed for the second.
	await page.evaluate( () => ( window as any ).e2eDragPin( 53.8, -1.5 ) );
	release();
	await track( `Slow Venue ${ u }` );
	await expect( page.locator( '#addtag [name="wpcm_rendered_latitude"]' ) ).toHaveValue( '53.7461' );
	await expect( page.locator( '#addtag [name="wpcm_rendered_longitude"]' ) ).toHaveValue( '-0.3677' );

	await page.fill( '#tag-name', `Early Pin ${ u }` );
	await address.fill( `Unfindable ${ u }` );
	await page.click( '#addtag #submit' );
	const early = await track( `Early Pin ${ u }` );

	await editTerm( page, 'wpcm_venue', early );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_latitude]"]' ) ).toHaveValue( '53.8' );
	await expect( page.locator( '#edittag [name="term_meta[wpcm_longitude]"]' ) ).toHaveValue( '-1.5' );
} );

test( 'a venue without coordinates can be pinned by hand on the edit screen', async ( { page, rest } ) => {
	await page.route( /maps\.googleapis\.com/, ( route ) => route.fulfill( { contentType: 'text/javascript', body: GOOGLE_MAPS_STUB } ) );
	const u = uid();
	// Google rejects the key, so the server can't look the address up.
	const previous = await setSettings( page, 'general', { wpcm_map_select: 'google', wpcm_google_map_api: 'e2e-invalid-key' } );
	try {
		const id = await addTerm( page, rest, 'wpcm_venue', `Unpinned ${ u }`, { 'term_meta[wpcm_address]': `Unfindable ${ u }` } );
		const address = page.locator( '#edittag [name="term_meta[wpcm_address]"]' );
		const latitude = page.locator( '#edittag [name="term_meta[wpcm_latitude]"]' );
		const longitude = page.locator( '#edittag [name="term_meta[wpcm_longitude]"]' );

		// The map starts at the default location, which must not become the venue's.
		await editTerm( page, 'wpcm_venue', id );
		await page.waitForFunction( () => !! ( window as any ).e2eMarker );
		await expect( latitude ).toHaveValue( '' );
		await expect( longitude ).toHaveValue( '' );
		await expect( address ).toHaveValue( `Unfindable ${ u }` );

		await page.evaluate( () => ( window as any ).e2eDragPin( 53.7461, -0.3677 ) );
		await expect( address ).toHaveValue( 'Picked Road, Hull' );
		await updateTerm( page );

		await editTerm( page, 'wpcm_venue', id );
		await expect( latitude ).toHaveValue( '53.7461' );
		await expect( longitude ).toHaveValue( '-0.3677' );
	} finally {
		await setSettings( page, 'general', previous );
	}
} );
