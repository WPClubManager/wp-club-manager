/**
 * Staff: the staff edit screen, the staff list table and the single staff page.
 */

import { test, expect } from './helpers/fixtures';
import { cell, editPost, listScreen, publish, row, selectedValues, visit } from './helpers/admin';
import { addTerm, createStaff } from './helpers/wpcm';
import { setSettings } from './helpers/settings';
import { uid } from './helpers/env';

test.describe( 'Admin: staff', () => {
	test( 'saves every staff detail and shows it on the edit screen, list table and profile', async ( { page, rest } ) => {
		const u = uid();
		const manager = await addTerm( page, rest, 'wpcm_jobs', `Manager ${ u }` );
		const coach = await addTerm( page, rest, 'wpcm_jobs', `Coach ${ u }` );
		const id = await createStaff( page, rest, {
			first: 'Alex',
			last: `Gaffer${ u }`,
			jobs: [ manager, coach ],
			email: `gaffer${ u }@example.com`,
			phone: '01234 567890',
			dob: '1970-03-04',
			natl: 'sc',
			content: `Long serving boss ${ u }.`,
		} );

		await editPost( page, id );
		await expect( page.locator( '#title' ) ).toHaveValue( `Alex Gaffer${ u }` );
		await expect( page.locator( '#_wpcm_firstname' ) ).toHaveValue( 'Alex' );
		await expect( page.locator( '#_wpcm_lastname' ) ).toHaveValue( `Gaffer${ u }` );
		expect( ( await selectedValues( page.locator( 'select[name="tax_input[wpcm_jobs][]"]' ) ) ).sort() ).toEqual( [ String( manager ), String( coach ) ].sort() );
		await expect( page.locator( '#_wpcm_staff_email' ) ).toHaveValue( `gaffer${ u }@example.com` );
		await expect( page.locator( '#_wpcm_staff_phone' ) ).toHaveValue( '01234 567890' );
		await expect( page.locator( '#wpcm_dob' ) ).toHaveValue( '1970-03-04' );
		await expect( page.locator( 'select[name="wpcm_natl"]' ) ).toHaveValue( 'sc' );

		await listScreen( page, 'wpcm_staff' );
		expect( await cell( page, id, 'jobs' ) ).toContain( `Manager ${ u }` );
		await expect( row( page, id ).locator( 'td.column-flag img' ) ).toHaveAttribute( 'src', /flags\/sc\.png$/ );
		// Email and phone columns are off by default.
		await expect( row( page, id ).locator( 'td.column-email' ) ).toHaveCount( 0 );

		const previous = await setSettings( page, 'staff', { wpcm_show_staff_email: true, wpcm_show_staff_phone: true } );
		try {
			await listScreen( page, 'wpcm_staff' );
			expect( await cell( page, id, 'email' ) ).toBe( `gaffer${ u }@example.com` );
			expect( await cell( page, id, 'phone' ) ).toBe( '01234 567890' );
			const staff = await rest.get( `wp/v2/wpcm_staff/${ id }` );
			await visit( page, staff.link );
			const meta = page.locator( '.wpcm-profile-meta' );
			await expect( meta.locator( 'h1.entry-title' ) ).toHaveText( `Alex Gaffer${ u }` );
			await expect( meta.locator( 'tr', { hasText: 'Job' } ) ).toContainText( `Manager ${ u }` );
			await expect( meta.locator( 'tr', { hasText: 'Email' } ).locator( 'a' ) ).toHaveAttribute( 'href', `mailto:gaffer${ u }@example.com` );
			await expect( meta.locator( 'tr', { hasText: 'Phone' } ) ).toContainText( '01234 567890' );
			const ageRow = meta.locator( 'tr' ).filter( { has: page.locator( 'th', { hasText: /^\s*Age\s*$/ } ) } );
			const now = new Date();
			const age = now.getFullYear() - 1970 - ( now.getMonth() < 2 || ( now.getMonth() === 2 && now.getDate() < 4 ) ? 1 : 0 );
			await expect( ageRow.locator( 'td' ) ).toHaveText( String( age ) );
			await expect( meta.locator( 'img.flag' ) ).toHaveAttribute( 'src', /flags\/sc\.png$/ );
			await expect( page.locator( '.wpcm-profile-bio' ) ).toContainText( `Long serving boss ${ u }.` );
		} finally {
			await setSettings( page, 'staff', previous );
		}
	} );

	test( 'renaming a staff member updates the title', async ( { page, rest } ) => {
		const u = uid();
		const id = await createStaff( page, rest, { first: 'Old', last: `Name${ u }` } );
		await editPost( page, id );
		await page.fill( '#_wpcm_firstname', 'New' );
		await publish( page );
		await expect( page.locator( '#title' ) ).toHaveValue( `New Name${ u }` );
	} );

	// BUG: Staff hometown is never shown on the profile, see findings/e2e.md
	test.fixme( 'the staff hometown is shown in the Birthplace row', async ( { page, rest } ) => {
		const u = uid();
		const id = await createStaff( page, rest, { first: 'Home', last: `Town${ u }`, hometown: `Dundee ${ u }` } );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_staff_hometown' ) ).toHaveValue( `Dundee ${ u }` );
		const staff = await rest.get( `wp/v2/wpcm_staff/${ id }` );
		await visit( page, staff.link );
		await expect( page.locator( '.wpcm-profile-meta tr', { hasText: 'Birthplace' } ) ).toContainText( `Dundee ${ u }` );
	} );

	// BUG: Club, staff and match fields cannot be cleared, see findings/e2e.md
	test.fixme( 'clearing email, phone and hometown persists', async ( { page, rest } ) => {
		const u = uid();
		const id = await createStaff( page, rest, {
			first: 'Clear',
			last: `Me${ u }`,
			email: `clear${ u }@example.com`,
			phone: '999',
			hometown: 'Perth',
		} );
		await editPost( page, id );
		await page.fill( '#_wpcm_staff_email', '' );
		await page.fill( '#_wpcm_staff_phone', '' );
		await page.fill( '#_wpcm_staff_hometown', '' );
		await publish( page );
		await expect( page.locator( '#_wpcm_staff_email' ) ).toHaveValue( '' );
		await expect( page.locator( '#_wpcm_staff_phone' ) ).toHaveValue( '' );
		await expect( page.locator( '#_wpcm_staff_hometown' ) ).toHaveValue( '' );
	} );

	// BUG: Staff list fatal error when a staff member has no date of birth, see findings/e2e.md
	test.fixme( 'the staff list loads when a staff member has no date of birth', async ( { page, rest } ) => {
		const u = uid();
		const staff = await rest.createPost( 'wpcm_staff', { title: `No Dob ${ u }` } );
		await listScreen( page, 'wpcm_staff' );
		expect( await cell( page, staff.id, 'age' ) ).toBe( '' );
	} );
} );
