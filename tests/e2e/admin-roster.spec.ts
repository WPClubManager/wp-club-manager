/**
 * Rosters (club mode): the roster edit screen (season, team, players and
 * staff), the rosters list table, the players' season and team terms, and
 * the roster shown through [player_list] and [staff_list].
 */

import { test, expect } from './helpers/fixtures';
import { cell, editPost, listScreen, publish, visit } from './helpers/admin';
import { addTerm, createPlayer, createRoster, createStaff } from './helpers/wpcm';
import { uid } from './helpers/env';
import { Page } from '@playwright/test';
import { Rest } from './helpers/rest';

async function rosterSetup( page: Page, rest: Rest ) {
	const u = uid();
	const season = await addTerm( page, rest, 'wpcm_season', `Roster Season ${ u }` );
	const team = await addTerm( page, rest, 'wpcm_team', `Roster Team ${ u }` );
	const p1 = await createPlayer( page, rest, { first: 'Ann', last: `Roster${ u }`, number: '4' } );
	const p2 = await createPlayer( page, rest, { first: 'Bea', last: `Roster${ u }`, number: '7' } );
	const staff = await createStaff( page, rest, { first: 'Cal', last: `Roster${ u }` } );
	return { u, season, team, p1, p2, staff };
}

function playerRow( page: Page, id: number ) {
	return page.locator( `#wpcm-player-roster-stats input[name="wpcm_roster_players[]"][value="${ id }"]` );
}

function staffRow( page: Page, id: number ) {
	return page.locator( `#wpcm-staff-roster-stats input[name="wpcm_roster_staff[]"][value="${ id }"]` );
}

test.describe( 'Admin: rosters', () => {
	test( 'players and staff added in bulk are saved, tagged and listed', async ( { page, rest } ) => {
		const s = await rosterSetup( page, rest );
		const id = await createRoster( page, rest, { title: `Squad ${ s.u }`, season: s.season, team: s.team }, [ s.p1, s.p2 ], [ s.staff ] );

		await editPost( page, id );
		await expect( page.locator( '#wpcm_roster_season' ) ).toHaveValue( String( s.season ) );
		await expect( page.locator( '#wpcm_roster_team' ) ).toHaveValue( String( s.team ) );
		await expect( playerRow( page, s.p1 ) ).toHaveCount( 1 );
		await expect( playerRow( page, s.p2 ) ).toHaveCount( 1 );
		await expect( staffRow( page, s.staff ) ).toHaveCount( 1 );

		// Rostered players get the roster's season and team.
		for ( const pid of [ s.p1, s.p2 ] ) {
			const post = await rest.get( `wp/v2/wpcm_player/${ pid }` );
			expect( post.wpcm_season, `player ${ pid } season` ).toContain( s.season );
			expect( post.wpcm_team, `player ${ pid } team` ).toContain( s.team );
		}

		await listScreen( page, 'wpcm_roster' );
		expect( await cell( page, id, 'season' ) ).toContain( `Roster Season ${ s.u }` );
		expect( await cell( page, id, 'team' ) ).toContain( `Roster Team ${ s.u }` );
		expect( await cell( page, id, 'players' ) ).toBe( '2' );
		expect( await cell( page, id, 'staff' ) ).toBe( '1' );

		const shortcodes = await rest.createPage( `Roster page ${ s.u }`, `[player_list id="${ id }" title="Squad"]\n\n[staff_list id="${ id }" title="Staff"]` );
		await visit( page, shortcodes.link );
		// Both shortcodes use the .wpcm-players-shortcode wrapper.
		const lists = page.locator( '.wpcm-players-shortcode' );
		await expect( lists ).toHaveCount( 2 );
		await expect( lists.nth( 0 ) ).toContainText( `Ann Roster${ s.u }` );
		await expect( lists.nth( 0 ) ).toContainText( `Bea Roster${ s.u }` );
		await expect( lists.nth( 0 ) ).not.toContainText( `Cal Roster${ s.u }` );
		await expect( lists.nth( 1 ) ).toContainText( `Cal Roster${ s.u }` );
	} );

	test( 'a player can be removed from a roster', async ( { page, rest } ) => {
		const s = await rosterSetup( page, rest );
		const id = await createRoster( page, rest, { title: `Trim ${ s.u }`, season: s.season, team: s.team }, [ s.p1, s.p2 ] );
		await editPost( page, id );
		await playerRow( page, s.p1 ).locator( 'xpath=ancestor::tr' ).locator( 'input[name="record"]' ).check();
		await page.locator( '.wpcm-player-roster-delete-row' ).click();
		await publish( page );
		await expect( playerRow( page, s.p1 ) ).toHaveCount( 0 );
		await expect( playerRow( page, s.p2 ) ).toHaveCount( 1 );

		const shortcodes = await rest.createPage( `Trim page ${ s.u }`, `[player_list id="${ id }"]` );
		await visit( page, shortcodes.link );
		await expect( page.locator( '.wpcm-players-shortcode' ) ).not.toContainText( `Ann Roster${ s.u }` );
		await expect( page.locator( '.wpcm-players-shortcode' ) ).toContainText( `Bea Roster${ s.u }` );
	} );

	// BUG: Staff added to a roster do not get its season and team, see findings/e2e.md
	test.fixme( 'rostered staff get the roster season and team', async ( { page, rest } ) => {
		const s = await rosterSetup( page, rest );
		await createRoster( page, rest, { title: `Staff terms ${ s.u }`, season: s.season, team: s.team }, [], [ s.staff ] );
		const post = await rest.get( `wp/v2/wpcm_staff/${ s.staff }` );
		expect( post.wpcm_season ).toContain( s.season );
		expect( post.wpcm_team ).toContain( s.team );
	} );

	// BUG: A roster cannot be emptied, see findings/e2e.md
	test.fixme( 'removing every player and staff member empties the roster', async ( { page, rest } ) => {
		const s = await rosterSetup( page, rest );
		const id = await createRoster( page, rest, { title: `Empty ${ s.u }`, season: s.season, team: s.team }, [ s.p1 ], [ s.staff ] );
		await editPost( page, id );
		await playerRow( page, s.p1 ).locator( 'xpath=ancestor::tr' ).locator( 'input[name="record"]' ).check();
		await page.locator( '.wpcm-player-roster-delete-row' ).click();
		await staffRow( page, s.staff ).locator( 'xpath=ancestor::tr' ).locator( 'input[name="record"]' ).check();
		await page.locator( '.wpcm-staff-roster-delete-row' ).click();
		await publish( page );
		await expect( playerRow( page, s.p1 ) ).toHaveCount( 0 );
		await expect( staffRow( page, s.staff ) ).toHaveCount( 0 );
	} );

	test( 'an empty roster shows no players', async ( { page, rest } ) => {
		const s = await rosterSetup( page, rest );
		const id = await createRoster( page, rest, { title: `Nobody ${ s.u }`, season: s.season, team: s.team } );
		const shortcodes = await rest.createPage( `Nobody page ${ s.u }`, `[player_list id="${ id }"]` );
		await visit( page, shortcodes.link );
		await expect( page.locator( 'body' ) ).not.toContainText( `Ann Roster${ s.u }` );
	} );

	test( 'adding a roster from the player edit screen puts the player in it', async ( { page, rest } ) => {
		const s = await rosterSetup( page, rest );
		const id = await createRoster( page, rest, { title: `Join ${ s.u }`, season: s.season, team: s.team } );
		const p3 = await createPlayer( page, rest, { first: 'Dee', last: `Roster${ s.u }`, roster: id } );
		await editPost( page, id );
		await expect( playerRow( page, p3 ) ).toHaveCount( 1 );
	} );
} );
