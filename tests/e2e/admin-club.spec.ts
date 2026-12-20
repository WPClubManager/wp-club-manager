/**
 * Clubs: the club edit screen, its meta boxes, the clubs list table and the
 * single club page that shows what was saved.
 */

import { test, expect } from './helpers/fixtures';
import { cell, editPost, listScreen, newPost, publish, row, saveDraft, visit } from './helpers/admin';
import { PNG_1PX } from './helpers/rest';
import { addTerm, addVenue, createClub, createTable, updateClub, venueCheckbox } from './helpers/wpcm';
import { uid } from './helpers/env';

test.describe( 'Admin: clubs', () => {
	test( 'saves every club detail and shows it on the edit screen, list table and club page', async ( { page, rest } ) => {
		const u = uid();
		const venue = await addVenue( page, rest, `Club Park ${ u }`, '10 Club Road, Clubton', '25000', 'Covered stands' );
		const id = await createClub( page, rest, {
			title: `Detail Town ${ u }`,
			abbr: 'DTW',
			formed: '1888',
			primary: '#aa0000',
			secondary: '#0000aa',
			website: 'https://example.com/detail-town',
			honours: 'League Champions 1990',
			venue,
			content: '<p>Founded by railway workers.</p>',
		} );

		await editPost( page, id );
		await expect( page.locator( '#title' ) ).toHaveValue( `Detail Town ${ u }` );
		await expect( page.locator( '#_wpcm_club_abbr' ) ).toHaveValue( 'DTW' );
		await expect( page.locator( '#_wpcm_club_formed' ) ).toHaveValue( '1888' );
		await expect( page.locator( '#_wpcm_club_primary_color' ) ).toHaveValue( '#aa0000' );
		await expect( page.locator( '#_wpcm_club_secondary_color' ) ).toHaveValue( '#0000aa' );
		await expect( page.locator( '#_wpcm_club_website' ) ).toHaveValue( 'https://example.com/detail-town' );
		await expect( page.locator( '#_wpcm_club_honours' ) ).toHaveValue( 'League Champions 1990' );
		await expect( page.locator( venueCheckbox( venue ) ) ).toBeChecked();
		await expect( page.locator( 'textarea#post_content' ) ).toHaveValue( /Founded by railway workers/ );

		await listScreen( page, 'wpcm_club' );
		await expect( row( page, id ) ).toBeVisible();
		expect( await cell( page, id, 'abbr' ) ).toBe( 'DTW' );
		expect( await cell( page, id, 'venue' ) ).toBe( `Club Park ${ u }` );

		const club = await rest.get( `wp/v2/wpcm_club/${ id }` );
		await visit( page, club.link );
		const details = page.locator( '.wpcm-club-details' );
		await expect( details.locator( 'h2.entry-title' ) ).toContainText( `Detail Town ${ u }` );
		await expect( details.locator( 'tr', { hasText: 'Formed' } ) ).toContainText( '1888' );
		await expect( details.locator( 'tr', { hasText: 'Ground' } ).first() ).toContainText( `Club Park ${ u }` );
		await expect( details.locator( 'tr.capacity' ) ).toContainText( '25000' );
		await expect( details.locator( 'tr.address' ) ).toContainText( '10 Club Road, Clubton' );
		await expect( details.locator( 'tr.description' ) ).toContainText( 'Covered stands' );
		await expect( details.locator( 'tr', { hasText: 'Honours' } ) ).toContainText( 'League Champions 1990' );
		await expect( details.getByRole( 'link', { name: 'Visit website' } ) ).toHaveAttribute( 'href', 'https://example.com/detail-town' );
		await expect( page.locator( '.wpcm-entry-content' ) ).toContainText( 'Founded by railway workers.' );
	} );

	test( 'abbreviation falls back to the first three letters of the name', async ( { page, rest } ) => {
		const id = await createClub( page, rest, { title: `Wanderers ${ uid() }` } );
		await listScreen( page, 'wpcm_club' );
		expect( await cell( page, id, 'abbr' ) ).toBe( 'WAN' );
	} );

	test( 'a linked (parent) club is saved and the parent lists its child club', async ( { page, rest } ) => {
		const u = uid();
		const parent = await createClub( page, rest, { title: `Parent Club ${ u }` } );
		const child = await createClub( page, rest, { title: `Parent Club Reserves ${ u }`, parent } );

		await editPost( page, child );
		await expect( page.locator( '#parent_id' ) ).toHaveValue( String( parent ) );

		await editPost( page, parent );
		await expect( page.locator( '#wpclubmanager-club-parent' ) ).toContainText( `Parent Club Reserves ${ u }` );

		await listScreen( page, 'wpcm_club' );
		await expect( row( page, child ).locator( 'a.row-title' ) ).toContainText( '—' );
	} );

	test( 'a child club inherits the parent club details it leaves empty', async ( { page, rest } ) => {
		const u = uid();
		const venue = await addVenue( page, rest, `Heritage Ground ${ u }` );
		const parent = await createClub( page, rest, { title: `Heritage ${ u }`, formed: '1875', honours: 'Old Cup 1901', venue } );
		const child = await createClub( page, rest, { title: `Heritage Ladies ${ u }`, parent } );
		const club = await rest.get( `wp/v2/wpcm_club/${ child }` );
		await visit( page, club.link );
		await expect( page.locator( '.wpcm-club-details tr', { hasText: 'Formed' } ) ).toContainText( '1875' );
		await expect( page.locator( '.wpcm-club-details tr', { hasText: 'Honours' } ) ).toContainText( 'Old Cup 1901' );
		await expect( page.locator( '.wpcm-club-details tr', { hasText: 'Ground' } ).first() ).toContainText( `Heritage Ground ${ u }` );
	} );

	test( '"Add to League Table" adds the club to the chosen table', async ( { page, rest } ) => {
		const u = uid();
		const comp = await addTerm( page, rest, 'wpcm_comp', `Club Box League ${ u }` );
		const season = await addTerm( page, rest, 'wpcm_season', `Club Box ${ u }` );
		const table = await createTable( page, rest, { title: `Club Box Table ${ u }`, comp, season } );
		const club = await createClub( page, rest, { title: `Table Joiners ${ u }`, addToTable: table } );

		await editPost( page, table );
		await expect( page.locator( `#wpcm-table-stats tr.count-row[data-club="${ club }"]` ) ).toContainText( `Table Joiners ${ u }` );
	} );

	test( 'a draft club can be saved and published later', async ( { page, rest } ) => {
		const u = uid();
		await newPost( page, 'wpcm_club' );
		await page.fill( '#title', `Draft Rovers ${ u }` );
		await page.fill( '#_wpcm_club_formed', '1950' );
		const id = await saveDraft( page );
		rest.track( 'post', 'wpcm_club', id );
		await expect( page.locator( '#_wpcm_club_formed' ) ).toHaveValue( '1950' );
		await publish( page );
		expect( ( await rest.get( `wp/v2/wpcm_club/${ id }` ) ).status ).toBe( 'publish' );
	} );

	// BUG: Club honours lose their line breaks, see findings/e2e.md
	test.fixme( 'honours keep their line breaks', async ( { page, rest } ) => {
		const id = await createClub( page, rest, { title: `Trophy Hunters ${ uid() }`, honours: 'FA Cup 1999\nLeague 2001' } );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_club_honours' ) ).toHaveValue( 'FA Cup 1999\nLeague 2001' );
		const club = await rest.get( `wp/v2/wpcm_club/${ id }` );
		await visit( page, club.link );
		const honours = page.locator( '.wpcm-club-details tr', { hasText: 'Honours' } ).locator( 'td' );
		await expect( honours ).not.toContainText( '<br' );
		expect( await honours.innerText() ).toMatch( /FA Cup 1999\s*\n\s*League 2001/ );
	} );

	// BUG: Club, staff and match fields cannot be cleared, see findings/e2e.md
	test.fixme( 'clearing a club detail removes it', async ( { page, rest } ) => {
		const id = await createClub( page, rest, {
			title: `Clearable ${ uid() }`,
			formed: '1901',
			website: 'https://example.com/clear',
			honours: 'Something',
		} );
		await updateClub( page, id, { formed: '', website: '', honours: '' } );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_club_formed' ) ).toHaveValue( '' );
		await expect( page.locator( '#_wpcm_club_website' ) ).toHaveValue( '' );
		await expect( page.locator( '#_wpcm_club_honours' ) ).toHaveValue( '' );
	} );

	// BUG: Clubs list "Badge" column prints a mangled URL instead of the badge, see findings/e2e.md
	test.fixme( 'the Badge column shows the club badge image', async ( { page, rest } ) => {
		const media = await rest.uploadMedia( `badge-${ uid() }.png`, PNG_1PX );
		const club = await rest.createPost( 'wpcm_club', { title: `Badge FC ${ uid() }`, featured_media: media.id } );
		await listScreen( page, 'wpcm_club' );
		const badge = row( page, club.id ).locator( 'td.column-image' );
		await expect( badge.locator( 'img' ) ).toHaveCount( 1 );
		await expect( badge ).not.toContainText( 'http' );
	} );

	// BUG: Single club page warns when the club has no venue, see findings/e2e.md
	test.fixme( 'a club without a home venue renders its page without PHP warnings', async ( { page, rest, guard } ) => {
		const id = await createClub( page, rest, { title: `Nomads ${ uid() }` } );
		const club = await rest.get( `wp/v2/wpcm_club/${ id }` );
		await visit( page, club.link );
		await guard.settle();
		expect( guard.php ).toEqual( [] );
		await expect( page.locator( '.wpcm-club-details tr', { hasText: 'Ground' } ) ).toHaveCount( 0 );
	} );
} );
