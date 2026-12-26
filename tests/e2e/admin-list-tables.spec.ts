/**
 * List tables: quick edit for matches, players and staff, core bulk edit,
 * and the taxonomy filter dropdowns above the matches, clubs and players lists.
 */

import { test, expect } from './helpers/fixtures';
import { choose, editPost, listScreen, publish, row } from './helpers/admin';
import { addTerm, createClub, createMatch, createPlayer, createStaff } from './helpers/wpcm';
import { AUTH_FILE, BASE_URL, isoDate, uid } from './helpers/env';
import { setSettings, SettingValue } from './helpers/settings';
import { Page } from '@playwright/test';

async function openQuickEdit( page: Page, id: number ) {
	await row( page, id ).hover();
	await row( page, id ).locator( 'button.editinline' ).click();
	const editor = page.locator( 'tr.inline-edit-row:visible' );
	await expect( editor ).toBeVisible();
	return editor;
}

async function saveQuickEdit( page: Page, id: number ) {
	const editor = page.locator( 'tr.inline-edit-row:visible' );
	await Promise.all( [
		page.waitForResponse( ( r ) => r.url().includes( 'admin-ajax.php' ) && r.request().method() === 'POST' ),
		editor.locator( 'button.save' ).click(),
	] );
	await expect( editor ).toBeHidden();
	await expect( row( page, id ) ).toBeVisible();
}

test.describe( 'Admin: list tables', () => {
	test( 'quick edit of a match saves the referee, attendance and score', async ( { page, rest } ) => {
		const u = uid();
		const home = await createClub( page, rest, { title: `QE Home ${ u }` } );
		const away = await createClub( page, rest, { title: `QE Away ${ u }` } );
		const id = await createMatch( page, rest, { home, away, date: isoDate( -3 ), time: '15:00', played: true, homeGoals: 1, awayGoals: 0, attendance: '100' } );

		await listScreen( page, 'wpcm_match' );
		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="wpcm_goals[total][home]"]' ) ).toHaveValue( '1' );
		await expect( editor.locator( 'input[name="wpcm_played"]' ) ).toBeChecked();
		await editor.locator( 'input[name="wpcm_attendance"]' ).fill( '250' );
		await editor.locator( 'input[name="wpcm_referee"]' ).fill( `QE Ref ${ u }` );
		await editor.locator( 'input[name="wpcm_goals[total][home]"]' ).fill( '3' );
		await editor.locator( 'input[name="wpcm_goals[total][away]"]' ).fill( '2' );
		await saveQuickEdit( page, id );
		await expect( row( page, id ).locator( 'td.column-score' ) ).toContainText( '3 - 2' );

		await editPost( page, id );
		await expect( page.locator( '#wpcm_attendance' ) ).toHaveValue( '250' );
		await expect( page.locator( '#wpcm_referee' ) ).toHaveValue( `QE Ref ${ u }` );
		await expect( page.locator( '#wpcm_goals_total_home' ) ).toHaveValue( '3' );
		await expect( page.locator( '#wpcm_goals_total_away' ) ).toHaveValue( '2' );
	} );

	test( 'quick edit shows the current attendance of a match', async ( { page, rest } ) => {
		const u = uid();
		const home = await createClub( page, rest, { title: `QA Home ${ u }` } );
		const away = await createClub( page, rest, { title: `QA Away ${ u }` } );
		const id = await createMatch( page, rest, { home, away, date: isoDate( -3 ), attendance: '100' } );
		await listScreen( page, 'wpcm_match' );
		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="wpcm_attendance"]' ) ).toHaveValue( '100' );
	} );

	test( 'quick edit ticks played and friendly after another match was opened and cancelled', async ( { page, rest } ) => {
		const u = uid();
		const home = await createClub( page, rest, { title: `QP Home ${ u }` } );
		const away = await createClub( page, rest, { title: `QP Away ${ u }` } );
		const unplayed = await createMatch( page, rest, { home, away, date: isoDate( -2 ) } );
		const played = await createMatch( page, rest, { home, away, date: isoDate( -3 ), played: true, homeGoals: 1, awayGoals: 0 } );
		const stored = ( field: string ) => page.locator( `#wpclubmanager_inline_${ played } .${ field }` );

		// Mark the match as a friendly the way quick edit stores it.
		await listScreen( page, 'wpcm_match' );
		let editor = await openQuickEdit( page, played );
		await editor.locator( 'input[name="wpcm_friendly"]' ).check();
		await saveQuickEdit( page, played );
		await expect( stored( 'friendly' ) ).toHaveText( '1' );

		// On a fresh page, open and cancel the unplayed match first.
		await listScreen( page, 'wpcm_match' );
		editor = await openQuickEdit( page, unplayed );
		await expect( editor.locator( 'input[name="wpcm_played"]' ) ).not.toBeChecked();
		await expect( editor.locator( 'input[name="wpcm_friendly"]' ) ).not.toBeChecked();
		await editor.locator( 'button.cancel' ).click();
		await expect( editor ).toBeHidden();

		editor = await openQuickEdit( page, played );
		await expect( editor.locator( 'input[name="wpcm_played"]' ) ).toBeChecked();
		await expect( editor.locator( 'input[name="wpcm_friendly"]' ) ).toBeChecked();
		await editor.locator( 'input[name="wpcm_attendance"]' ).fill( '75' );
		await saveQuickEdit( page, played );
		await expect( stored( 'attendance' ) ).toHaveText( '75' );
		await expect( stored( 'played' ) ).toHaveText( '1' );
		await expect( stored( 'friendly' ) ).toHaveText( '1' );

		// The flags must not carry over to the unplayed match either.
		editor = await openQuickEdit( page, unplayed );
		await expect( editor.locator( 'input[name="wpcm_played"]' ) ).not.toBeChecked();
		await expect( editor.locator( 'input[name="wpcm_friendly"]' ) ).not.toBeChecked();
	} );

	test( 'quick edit keeps the competition and season of a match', async ( { page, rest } ) => {
		const u = uid();
		const home = await createClub( page, rest, { title: `QK Home ${ u }` } );
		const away = await createClub( page, rest, { title: `QK Away ${ u }` } );
		const comps = [ await addTerm( page, rest, 'wpcm_comp', `QK Cup A ${ u }` ), await addTerm( page, rest, 'wpcm_comp', `QK Cup B ${ u }` ) ];
		const seasons = [ await addTerm( page, rest, 'wpcm_season', `QK Season A ${ u }` ), await addTerm( page, rest, 'wpcm_season', `QK Season B ${ u }` ) ];
		// Use the terms that are not first in the quick edit dropdowns.
		await listScreen( page, 'wpcm_match' );
		const firstComp = await page.locator( '#inline-edit select[name="wpcm_comp"] option' ).first().getAttribute( 'value' );
		const firstSeason = await page.locator( '#inline-edit select[name="wpcm_season"] option' ).first().getAttribute( 'value' );
		const pick = async ( route: string, ids: number[], first: string | null ) => {
			for ( const tid of ids ) {
				const term = await rest.get( `wp/v2/${ route }/${ tid }` );
				if ( term.slug !== first ) {
					return term;
				}
			}
			throw new Error( 'no term to pick' );
		};
		const comp = await pick( 'wpcm_comp', comps, firstComp );
		const season = await pick( 'wpcm_season', seasons, firstSeason );
		const id = await createMatch( page, rest, { home, away, date: isoDate( -3 ), comp: comp.id, season: season.id } );

		await listScreen( page, 'wpcm_match' );
		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'select[name="wpcm_comp"]' ) ).toHaveValue( comp.slug );
		await expect( editor.locator( 'select[name="wpcm_season"]' ) ).toHaveValue( season.slug );
		await editor.locator( 'input[name="wpcm_attendance"]' ).fill( '42' );
		await saveQuickEdit( page, id );
		const match = await rest.get( `wp/v2/wpcm_match/${ id }` );
		expect( match.wpcm_comp ).toEqual( [ comp.id ] );
		expect( match.wpcm_season ).toEqual( [ season.id ] );
	} );

	test( 'quick edit of a player saves the first and last name', async ( { page, rest } ) => {
		const u = uid();
		const id = await createPlayer( page, rest, { first: 'Quick', last: `Player${ u }` } );
		await listScreen( page, 'wpcm_player' );
		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="_wpcm_firstname"]' ) ).toHaveValue( 'Quick' );
		await expect( editor.locator( 'input[name="_wpcm_lastname"]' ) ).toHaveValue( `Player${ u }` );
		await editor.locator( 'input[name="_wpcm_firstname"]' ).fill( 'Speedy' );
		await saveQuickEdit( page, id );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_firstname' ) ).toHaveValue( 'Speedy' );
	} );

	test( 'quick edit of a staff member saves the first and last name', async ( { page, rest } ) => {
		const u = uid();
		const id = await createStaff( page, rest, { first: 'Quick', last: `Staff${ u }` } );
		await listScreen( page, 'wpcm_staff' );
		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="_wpcm_firstname"]' ) ).toHaveValue( 'Quick' );
		await editor.locator( 'input[name="_wpcm_firstname"]' ).fill( 'Speedy' );
		await saveQuickEdit( page, id );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_firstname' ) ).toHaveValue( 'Speedy' );
	} );

	test( 'bulk edit can move several players to draft', async ( { page, rest, guard } ) => {
		const u = uid();
		const p1 = await createPlayer( page, rest, { first: 'Bulk', last: `One${ u }` } );
		const p2 = await createPlayer( page, rest, { first: 'Bulk', last: `Two${ u }` } );
		await listScreen( page, 'wpcm_player' );
		await page.locator( `#cb-select-${ p1 }` ).check( { force: true } );
		await page.locator( `#cb-select-${ p2 }` ).check( { force: true } );
		// WordPress core's own bulk edit script (inline-edit-post.js) calls .click() and .focus().
		guard.ignore.push( /JQMIGRATE: DEPRECATED: jQuery\.fn\.(click|focus)\(\) event shorthand/ );
		await page.selectOption( '#bulk-action-selector-top', 'edit' );
		await page.click( '#doaction' );
		const bulk = page.locator( '#bulk-edit' );
		await expect( bulk ).toBeVisible();
		await bulk.locator( 'select[name="_status"]' ).selectOption( 'draft' );
		await Promise.all( [ page.waitForURL( /updated=2/ ), bulk.locator( '#bulk_edit' ).click() ] );
		for ( const pid of [ p1, p2 ] ) {
			const player = await rest.get( `wp/v2/wpcm_player/${ pid }?context=edit` );
			expect( player.status ).toBe( 'draft' );
			expect( player.title.raw ).toMatch( /^Bulk / );
		}
	} );

	test( 'matches offer no bulk edit action', async ( { page } ) => {
		await listScreen( page, 'wpcm_match' );
		await expect( page.locator( '#bulk-action-selector-top option[value="edit"]' ) ).toHaveCount( 0 );
		await expect( page.locator( '#bulk-action-selector-top option[value="trash"]' ) ).toHaveCount( 1 );
	} );

	test( 'the matches list filters by competition, season and team', async ( { page, rest } ) => {
		const u = uid();
		const home = await createClub( page, rest, { title: `F Home ${ u }` } );
		const away = await createClub( page, rest, { title: `F Away ${ u }` } );
		const comp = await addTerm( page, rest, 'wpcm_comp', `Filter Cup ${ u }` );
		const season = await addTerm( page, rest, 'wpcm_season', `Filter Season ${ u }` );
		const team = await addTerm( page, rest, 'wpcm_team', `Filter Team ${ u }` );
		const inCup = await createMatch( page, rest, { home, away, date: isoDate( -2 ), comp, season, team } );
		// The match form preselects terms, so give the other match its own.
		const other = await createMatch( page, rest, {
			home: away,
			away: home,
			date: isoDate( -1 ),
			comp: await addTerm( page, rest, 'wpcm_comp', `Other Cup ${ u }` ),
			season: await addTerm( page, rest, 'wpcm_season', `Other Season ${ u }` ),
			team: await addTerm( page, rest, 'wpcm_team', `Other Team ${ u }` ),
		} );

		await listScreen( page, 'wpcm_match' );
		for ( const [ name, id ] of [ [ 'wpcm_comp', comp ], [ 'wpcm_season', season ], [ 'wpcm_team', team ] ] as const ) {
			await listScreen( page, 'wpcm_match' );
			const select = page.locator( `#posts-filter select[name="${ name }"]` );
			const term = await rest.get( `wp/v2/${ name }/${ id }` );
			const value = await select.locator( 'option', { hasText: term.name } ).getAttribute( 'value' );
			await select.selectOption( value! );
			await Promise.all( [ page.waitForURL( new RegExp( `${ name }=` ) ), page.click( '#post-query-submit' ) ] );
			await expect( row( page, inCup ), `filter ${ name }` ).toBeVisible();
			await expect( row( page, other ), `filter ${ name }` ).toHaveCount( 0 );
			await expect( page.locator( `#posts-filter select[name="${ name }"]` ) ).toHaveValue( value! );
		}
	} );

	test( 'the players list filters by position', async ( { page, rest } ) => {
		const u = uid();
		const pos = await addTerm( page, rest, 'wpcm_position', `Filter Pos ${ u }` );
		const inPos = await createPlayer( page, rest, { first: 'In', last: `Pos${ u }`, positions: [ pos ] } );
		const outPos = await createPlayer( page, rest, { first: 'Out', last: `Pos${ u }` } );
		await listScreen( page, 'wpcm_player' );
		const select = page.locator( '#posts-filter select[name="wpcm_position"]' );
		const value = await select.locator( 'option', { hasText: `Filter Pos ${ u }` } ).getAttribute( 'value' );
		await select.selectOption( value! );
		await Promise.all( [ page.waitForURL( /wpcm_position=/ ), page.click( '#post-query-submit' ) ] );
		await expect( row( page, inPos ) ).toBeVisible();
		await expect( row( page, outPos ) ).toHaveCount( 0 );
	} );
} );

test.describe.serial( 'Admin: quick edit of cricket matches', () => {
	let previous: Record<string, SettingValue> | undefined;

	test.beforeAll( async ( { browser } ) => {
		const context = await browser.newContext( { baseURL: BASE_URL, storageState: AUTH_FILE } );
		previous = await setSettings( await context.newPage(), 'general', { wpcm_sport: 'cricket' } );
		await context.close();
	} );

	test.afterAll( async ( { browser } ) => {
		if ( previous ) {
			const context = await browser.newContext( { baseURL: BASE_URL, storageState: AUTH_FILE } );
			await setSettings( await context.newPage(), 'general', previous );
			await context.close();
		}
	} );

	const createCricketMatch = async ( page: Page, rest: Parameters<typeof createClub>[ 1 ] ) => {
		const u = uid();
		const home = await createClub( page, rest, { title: `QE Batters ${ u }` } );
		const away = await createClub( page, rest, { title: `QE Bowlers ${ u }` } );
		return createMatch( page, rest, { home, away, date: isoDate( -3 ), time: '15:00', played: true } );
	};

	const setRuns = async ( page: Page, id: number, runs: [ string, string ] ) => {
		await editPost( page, id );
		await page.fill( '#wpcm_match_runs_home', runs[ 0 ] );
		await page.fill( '#wpcm_match_runs_away', runs[ 1 ] );
		await publish( page );
	};

	test( 'the outcome text is cleared by a quick edit of the runs, or on the edit screen', async ( { page, rest } ) => {
		const id = await createCricketMatch( page, rest );
		const setOutcome = async () => {
			await editPost( page, id );
			await choose( page, '#cricket_outcome_0', 'won_by' );
			await page.fill( 'input[name="cricket_outcome_1"]', '50' );
			await choose( page, '#cricket_outcome_2', 'runs' );
			await publish( page );
		};
		await setRuns( page, id, [ '200', '150' ] );
		await setOutcome();

		await listScreen( page, 'wpcm_match' );
		const score = row( page, id ).locator( 'td.column-score' );
		await expect( score ).toHaveText( 'Won by 50 runs' );
		const editor = await openQuickEdit( page, id );
		await editor.locator( 'input[name="wpcm_goals[total][home]"]' ).fill( '140' );
		await saveQuickEdit( page, id );
		await expect( score ).toHaveText( '' );

		await setOutcome();
		await editPost( page, id );
		await expect( page.locator( '#cricket_outcome_0' ) ).toHaveValue( 'won_by' );
		// Chosen doesn't list the blank option, so click its clear button as a user would.
		await page.locator( '#cricket_outcome_0_chosen .search-choice-close' ).click();
		await publish( page );
		await editPost( page, id );
		await expect( page.locator( '#cricket_outcome_0' ) ).toHaveValue( '' );
	} );

	test( 'quick edit on an out-of-date list keeps a score changed elsewhere', async ( { page, rest } ) => {
		const id = await createCricketMatch( page, rest );
		await setRuns( page, id, [ '200', '150' ] );

		await listScreen( page, 'wpcm_match' );
		const other = await page.context().newPage();
		await setRuns( other, id, [ '210', '150' ] );

		// The list still has the old score. Only the attendance is changed.
		let editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="wpcm_goals[total][home]"]' ) ).toHaveValue( '200' );
		await editor.locator( 'input[name="wpcm_attendance"]' ).fill( '250' );
		await saveQuickEdit( page, id );

		await editPost( other, id );
		await expect( other.locator( '#wpcm_attendance' ) ).toHaveValue( '250' );
		await expect( other.locator( '#wpcm_match_runs_home' ) ).toHaveValue( '210' );

		// The saved row has the new score, and a changed score is still saved.
		editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="wpcm_goals[total][home]"]' ) ).toHaveValue( '210' );
		await editor.locator( 'input[name="wpcm_goals[total][home]"]' ).fill( '205' );
		await saveQuickEdit( page, id );

		await editPost( other, id );
		await expect( other.locator( '#wpcm_match_runs_home' ) ).toHaveValue( '205' );
		await other.close();
	} );

	test( 'quick edit of one side on an out-of-date list keeps the other side', async ( { page, rest } ) => {
		const id = await createCricketMatch( page, rest );
		await setRuns( page, id, [ '200', '150' ] );

		await listScreen( page, 'wpcm_match' );
		const other = await page.context().newPage();
		await setRuns( other, id, [ '210', '170' ] );

		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="wpcm_goals[total][away]"]' ) ).toHaveValue( '150' );
		await editor.locator( 'input[name="wpcm_goals[total][home]"]' ).fill( '205' );
		await saveQuickEdit( page, id );

		await editPost( other, id );
		await expect( other.locator( '#wpcm_match_runs_home' ) ).toHaveValue( '205' );
		await expect( other.locator( '#wpcm_match_runs_away' ) ).toHaveValue( '170' );
		await other.close();
	} );

	test( 'quick edit on an out-of-date list keeps a score that was blank when it loaded', async ( { page, rest } ) => {
		const id = await createCricketMatch( page, rest );
		await setRuns( page, id, [ '', '' ] );

		await listScreen( page, 'wpcm_match' );
		const other = await page.context().newPage();
		await setRuns( other, id, [ '210', '150' ] );

		const editor = await openQuickEdit( page, id );
		await expect( editor.locator( 'input[name="wpcm_goals[total][home]"]' ) ).toHaveValue( '' );
		await editor.locator( 'input[name="wpcm_attendance"]' ).fill( '260' );
		await saveQuickEdit( page, id );

		await editPost( other, id );
		await expect( other.locator( '#wpcm_attendance' ) ).toHaveValue( '260' );
		await expect( other.locator( '#wpcm_match_runs_home' ) ).toHaveValue( '210' );
		await expect( other.locator( '#wpcm_match_runs_away' ) ).toHaveValue( '150' );
		await other.close();
	} );
} );
