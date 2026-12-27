/**
 * Matches: the match edit screen (fixture, details, result, lineup and
 * player stats, video), the matches list table and the single match page.
 */

import { test, expect } from './helpers/fixtures';
import { cell, editPost, listScreen, publish, row, visit } from './helpers/admin';
import { addTerm, addVenue, createClub, createMatch, createPlayer, createRoster, updateMatch } from './helpers/wpcm';
import { isoDate, uid } from './helpers/env';
import { setSettings } from './helpers/settings';
import { Rest } from './helpers/rest';
import { Page } from '@playwright/test';

/** Two clubs plus competition, season, team and venue terms. */
async function matchSetup( page: Page, rest: Rest ) {
	const u = uid();
	const venue = await addVenue( page, rest, `Match Ground ${ u }`, '5 Kickoff Lane', '9000' );
	return {
		u,
		home: await createClub( page, rest, { title: `Home Albion ${ u }`, venue } ),
		away: await createClub( page, rest, { title: `Away Athletic ${ u }` } ),
		comp: await addTerm( page, rest, 'wpcm_comp', `Match Cup ${ u }` ),
		season: await addTerm( page, rest, 'wpcm_season', `Match Season ${ u }` ),
		team: await addTerm( page, rest, 'wpcm_team', `Match XI ${ u }` ),
		venue,
	};
}

test.describe( 'Admin: matches', () => {
	test( 'records a result through the edit screen and shows it everywhere', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const date = isoDate( -3 );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date,
			time: '19:45',
			comp: s.comp,
			season: s.season,
			team: s.team,
			venue: s.venue,
			round: 'Quarter Final',
			referee: `Ref ${ s.u }`,
			attendance: '4321',
			played: true,
			homeGoals: 3,
			awayGoals: 1,
			report: '<p>A comfortable home win.</p>',
		} );

		await editPost( page, id );
		// The title is generated from the two clubs.
		await expect( page.locator( '#title' ) ).toHaveValue( `Home Albion ${ s.u } v Away Athletic ${ s.u }` );
		await expect( page.locator( '#wpcm_home_club' ) ).toHaveValue( String( s.home ) );
		await expect( page.locator( '#wpcm_away_club' ) ).toHaveValue( String( s.away ) );
		await expect( page.locator( '#wpcm_match_date' ) ).toHaveValue( date );
		await expect( page.locator( '#wpcm_match_kickoff' ) ).toHaveValue( '19:45' );
		await expect( page.locator( '#wpcm_comp' ) ).toHaveValue( String( s.comp ) );
		await expect( page.locator( '#wpcm_season' ) ).toHaveValue( String( s.season ) );
		await expect( page.locator( '#wpcm_match_team' ) ).toHaveValue( String( s.team ) );
		await expect( page.locator( '#wpcm_venue' ) ).toHaveValue( String( s.venue ) );
		await expect( page.locator( '#wpcm_comp_status' ) ).toHaveValue( 'Quarter Final' );
		await expect( page.locator( '#wpcm_referee' ) ).toHaveValue( `Ref ${ s.u }` );
		await expect( page.locator( '#wpcm_attendance' ) ).toHaveValue( '4321' );
		await expect( page.locator( '#wpcm_played' ) ).toBeChecked();
		await expect( page.locator( '#wpcm_goals_total_home' ) ).toHaveValue( '3' );
		await expect( page.locator( '#wpcm_goals_total_away' ) ).toHaveValue( '1' );
		await expect( page.locator( 'textarea#post_content' ) ).toHaveValue( /A comfortable home win/ );

		await listScreen( page, 'wpcm_match' );
		await expect( row( page, id ).locator( 'a.row-title' ) ).toHaveText( `Home Albion ${ s.u } v Away Athletic ${ s.u }` );
		expect( await cell( page, id, 'team' ) ).toBe( `Match XI ${ s.u }` );
		expect( await cell( page, id, 'comp' ) ).toBe( `Match Cup ${ s.u }` );
		expect( await cell( page, id, 'dates' ) ).toContain( 'Played' );
		expect( await cell( page, id, 'score' ) ).toBe( '3 - 1' );

		const match = await rest.get( `wp/v2/wpcm_match/${ id }` );
		await visit( page, match.link );
		await expect( page.locator( '.wpcm-match-home-club' ) ).toHaveText( `Home Albion ${ s.u }` );
		await expect( page.locator( '.wpcm-match-away-club' ) ).toHaveText( `Away Athletic ${ s.u }` );
		await expect( page.locator( '.wpcm-match-score' ) ).toHaveText( /3\s*-\s*1/ );
		await expect( page.locator( '.wpcm-match-comp' ) ).toContainText( `Match Cup ${ s.u }` );
		await expect( page.locator( '.wpcm-match-comp' ) ).toContainText( 'Quarter Final' );
		await expect( page.locator( '.wpcm-match-venue' ) ).toContainText( `Match Ground ${ s.u }` );
		await expect( page.locator( '.wpcm-match-referee' ) ).toContainText( `Ref ${ s.u }` );
		await expect( page.locator( '.wpcm-match-attendance' ) ).toContainText( '4321' );
		await expect( page.locator( '.wpcm-match-team' ) ).toContainText( `Match XI ${ s.u }` );
		await expect( page.getByText( 'A comfortable home win.' ) ).toBeVisible();
	} );

	test( 'a fixture dated in the future is scheduled and shows its kick-off time', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( 30 ),
			time: '15:00',
			comp: s.comp,
			season: s.season,
		} );
		const match = await rest.get( `wp/v2/wpcm_match/${ id }?context=edit` );
		expect( match.status ).toBe( 'future' );

		await listScreen( page, 'wpcm_match', 'post_status=future' );
		expect( await cell( page, id, 'dates' ) ).toContain( 'Scheduled' );
		expect( await cell( page, id, 'score' ) ).toBe( '' );
	} );

	test( 'a past match without a result is flagged "Awaiting result"', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, { home: s.home, away: s.away, date: isoDate( -1 ), comp: s.comp, season: s.season } );
		await listScreen( page, 'wpcm_match' );
		expect( await cell( page, id, 'dates' ) ).toContain( 'Awaiting result' );
	} );

	test( 'extra time and a penalty shoot-out are saved and shown', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( -2 ),
			comp: s.comp,
			season: s.season,
			played: true,
			homeGoals: 2,
			awayGoals: 2,
			extraTime: true,
			penalties: [ 4, 3 ],
		} );
		await editPost( page, id );
		await expect( page.locator( '#wpcm_overtime' ) ).toBeChecked();
		await expect( page.locator( '#wpcm_shootout' ) ).toBeChecked();
		await expect( page.locator( '#wpcm_shootout_home' ) ).toHaveValue( '4' );
		await expect( page.locator( '#wpcm_shootout_away' ) ).toHaveValue( '3' );

		const match = await rest.get( `wp/v2/wpcm_match/${ id }` );
		await visit( page, match.link );
		await expect( page.locator( '.wpcm-match-overtime' ) ).toHaveText( 'AET' );
		await expect( page.locator( '.wpcm-match-shootout' ) ).toHaveText( /Pens:\s*4\s*-\s*3/ );

		// Unticking penalties removes the shoot-out.
		await updateMatch( page, id, { extraTime: false, penalties: false } );
		await visit( page, match.link );
		await expect( page.locator( '.wpcm-match-status' ) ).toHaveCount( 0 );
	} );

	test( 'a postponed match awarded as a walkover shows H - W', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( -5 ),
			comp: s.comp,
			season: s.season,
			postponed: true,
			walkover: 'home_win',
		} );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_postponed' ) ).toBeChecked();
		await expect( page.locator( '#_wpcm_walkover' ) ).toHaveValue( 'home_win' );
		await listScreen( page, 'wpcm_match' );
		expect( await cell( page, id, 'score' ) ).toBe( 'H - W' );
	} );

	test( 'the lineup, substitutes and player stats are saved and shown on the match and player pages', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const roster = await createRoster( page, rest, { title: `Lineup Roster ${ s.u }`, season: s.season, team: s.team } );
		const striker = await createPlayer( page, rest, { first: 'Lineup', last: `Striker${ s.u }`, number: '9', roster } );
		const keeper = await createPlayer( page, rest, { first: 'Lineup', last: `Keeper${ s.u }`, number: '1', roster } );
		const sub = await createPlayer( page, rest, { first: 'Lineup', last: `Sub${ s.u }`, number: '14', roster } );
		const bench = await createPlayer( page, rest, { first: 'Lineup', last: `Bench${ s.u }`, number: '22', roster } );

		const id = await createMatch(
			page,
			rest,
			{
				home: s.home,
				away: s.away,
				date: isoDate( -4 ),
				comp: s.comp,
				season: s.season,
				team: s.team,
				played: true,
				homeGoals: 2,
				awayGoals: 0,
			},
			[
				{ player: striker, stats: { goals: 2, assists: 0, yellowcards: true, rating: 8 }, mvp: true },
				{ player: keeper, stats: { cs: 1, rating: 7 }, captain: true },
				{ player: sub, tab: 'subs', stats: { assists: 1, rating: 6 } },
				{ player: bench, tab: 'subs_not_used' },
			]
		);

		await editPost( page, id );
		const lineup = page.locator( '#wpcm_lineup' );
		await expect( lineup.locator( `tr[data-player="${ striker }"] input.player-select` ) ).toBeChecked();
		await expect( lineup.locator( `input[name="wpcm_players[lineup][${ striker }][goals]"]` ) ).toHaveValue( '2' );
		await expect( lineup.locator( `input[name="wpcm_players[lineup][${ striker }][yellowcards]"]` ) ).toBeChecked();
		await expect( lineup.locator( `tr[data-player="${ striker }"] td.mvp input` ) ).toBeChecked();
		await expect( lineup.locator( `tr[data-player="${ keeper }"] td.captain input` ) ).toBeChecked();
		await expect( lineup.locator( `input[name="wpcm_players[lineup][${ keeper }][cs]"]` ) ).toHaveValue( '1' );
		await expect( lineup.locator( '.counter' ) ).toHaveText( '2' );
		await expect( page.locator( `#wpcm_subs tr[data-player="${ sub }"] input.player-select` ) ).toBeChecked();
		await expect( page.locator( `#wpcm_subs input[name="wpcm_players[subs][${ sub }][assists]"]` ) ).toHaveValue( '1' );
		await expect( page.locator( `#wpcm_subs_not_used tr[data-player="${ bench }"] input.player-select` ) ).toBeChecked();
		// Stats inputs of players who did not play stay disabled.
		await expect( lineup.locator( `input[name="wpcm_players[lineup][${ sub }][goals]"]` ) ).toBeDisabled();

		const match = await rest.get( `wp/v2/wpcm_match/${ id }` );
		await visit( page, match.link );
		const starters = page.locator( '.wpcm-match-stats-start table.wpcm-lineup-table' );
		const strikerRow = starters.locator( 'tr', { hasText: `Striker${ s.u }` } );
		await expect( strikerRow.locator( 'td.goals' ) ).toHaveText( '2' );
		await expect( strikerRow.locator( 'span.mvp' ) ).toHaveCount( 1 );
		await expect( strikerRow.locator( 'span.yellowcard' ) ).toHaveCount( 1 );
		await expect( starters.locator( 'tr', { hasText: `Keeper${ s.u }` } ).locator( 'td.cs' ) ).toHaveText( '1' );
		const subs = page.locator( '.wpcm-match-stats-subs' );
		await expect( subs ).toContainText( `Sub${ s.u }` );
		await expect( subs ).toContainText( `Bench${ s.u }` );

		// The striker's profile totals come from the match.
		const player = await rest.get( `wp/v2/wpcm_player/${ striker }` );
		await visit( page, player.link );
		await expect( page.locator( 'span[data-index="goals"]' ).first() ).toHaveText( '2' );
		await expect( page.locator( 'span[data-index="appearances"]' ).first() ).toContainText( '1' );
		await expect( page.locator( 'span[data-index="yellowcards"]' ).first() ).toHaveText( '1' );
		await expect( page.locator( 'span[data-index="mvp"]' ).first() ).toHaveText( '1' );
		await expect( page.locator( 'span[data-index="rating"]' ).first() ).toHaveText( '8.00' );

		// The substitute is credited with the assist. Sub appearances are only
		// counted for matches of the default club, so make it the home club.
		const subPlayer = await rest.get( `wp/v2/wpcm_player/${ sub }` );
		await visit( page, subPlayer.link );
		await expect( page.locator( 'span[data-index="assists"]' ).first() ).toHaveText( '1' );
		const previous = await setSettings( page, 'general', { wpcm_default_club: String( s.home ) } );
		try {
			await visit( page, subPlayer.link );
			await expect( page.locator( 'span[data-index="appearances"] .sub-appearances' ).first() ).toHaveText( '(1)' );
		} finally {
			await setSettings( page, 'general', previous );
		}
	} );

	test( 'a match video URL is saved', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( -6 ),
			comp: s.comp,
			season: s.season,
			video: 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
		} );
		await editPost( page, id );
		await expect( page.locator( '#wpcm_video' ) ).toHaveValue( 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' );
	} );

	test( 'the captain is marked (c) in the lineup on the match page', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const roster = await createRoster( page, rest, { title: `Captain Roster ${ s.u }`, season: s.season, team: s.team } );
		const captain = await createPlayer( page, rest, { first: 'Club', last: `Captain${ s.u }`, roster } );
		const id = await createMatch(
			page,
			rest,
			{ home: s.home, away: s.away, date: isoDate( -4 ), comp: s.comp, season: s.season, team: s.team, played: true, homeGoals: 1, awayGoals: 0 },
			[ { player: captain, captain: true } ]
		);
		const match = await rest.get( `wp/v2/wpcm_match/${ id }` );
		await visit( page, match.link );
		await expect( page.locator( '.wpcm-lineup-table tr', { hasText: `Captain${ s.u }` } ) ).toContainText( '(c)' );
	} );

	test( 'a referee name containing double quotes survives an update', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const referee = `John "Jack" Smith ${ s.u }`;
		const id = await createMatch( page, rest, { home: s.home, away: s.away, date: isoDate( -5 ), referee } );

		// The saved name is now in the referee list, so the field is a combify input.
		await editPost( page, id );
		await expect( page.locator( '#wpclubmanager-match-details .ui-combobox-input' ) ).toHaveValue( referee );
		await expect( page.locator( '#wpcm_referee' ) ).toHaveValue( referee );

		// Update without touching the field.
		await updateMatch( page, id, {} );
		await editPost( page, id );
		await expect( page.locator( '#wpclubmanager-match-details .ui-combobox-input' ) ).toHaveValue( referee );
		await expect( page.locator( '#wpcm_referee' ) ).toHaveValue( referee );
	} );

	test( 'unticking Neutral and clearing round, referee and attendance persist', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( -2 ),
			comp: s.comp,
			season: s.season,
			neutral: true,
			round: 'Final',
			referee: 'Someone',
			attendance: '100',
		} );
		await updateMatch( page, id, { neutral: false, round: '', referee: '', attendance: '' } );
		await editPost( page, id );
		await expect( page.locator( '#wpcm_neutral' ) ).not.toBeChecked();
		await expect( page.locator( '#wpcm_comp_status' ) ).toHaveValue( '' );
		await expect( page.locator( '#wpcm_referee' ) ).toHaveValue( '' );
		await expect( page.locator( '#wpcm_attendance' ) ).toHaveValue( '' );
	} );

	test( 'a walkover can be changed back to "To be rescheduled"', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( -5 ),
			comp: s.comp,
			season: s.season,
			postponed: true,
			walkover: 'away_win',
		} );
		await updateMatch( page, id, { walkover: '' } );
		await editPost( page, id );
		await expect( page.locator( '#_wpcm_walkover' ) ).toHaveValue( '' );
		await listScreen( page, 'wpcm_match' );
		expect( await cell( page, id, 'score' ) ).toBe( 'P - P' );
	} );

	test( 'unticking Postponed shows the score fields only when Result is ticked', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const id = await createMatch( page, rest, {
			home: s.home,
			away: s.away,
			date: isoDate( -5 ),
			comp: s.comp,
			season: s.season,
			played: true,
			postponed: true,
		} );
		await editPost( page, id );
		const played = page.locator( '#wpcm_played' );
		const postponed = page.locator( '#_wpcm_postponed' );
		const scores = page.locator( '#results-table' );
		await expect( played ).toBeChecked();
		await expect( postponed ).toBeChecked();
		await expect( scores ).toBeHidden();

		await postponed.uncheck();
		await expect( scores ).toBeVisible();

		// Without a result there is no score to enter.
		await postponed.check();
		await played.uncheck();
		await expect( scores ).toBeHidden();
		await postponed.uncheck();
		await expect( page.locator( '.wpcm-postponed-result' ) ).toBeHidden();
		await expect( scores ).toBeHidden();
	} );

	test( 'unticking every player clears the lineup', async ( { page, rest } ) => {
		const s = await matchSetup( page, rest );
		const roster = await createRoster( page, rest, { title: `Clear Roster ${ s.u }`, season: s.season, team: s.team } );
		const player = await createPlayer( page, rest, { first: 'Dropped', last: `Player${ s.u }`, roster } );
		const id = await createMatch(
			page,
			rest,
			{ home: s.home, away: s.away, date: isoDate( -4 ), comp: s.comp, season: s.season, team: s.team, played: true, homeGoals: 0, awayGoals: 0 },
			[ { player } ]
		);
		await editPost( page, id );
		await page.locator( `#wpcm_lineup tr[data-player="${ player }"] input.player-select` ).uncheck();
		await publish( page );
		await editPost( page, id );
		await expect( page.locator( `#wpcm_lineup tr[data-player="${ player }"] input.player-select` ) ).not.toBeChecked();
	} );

	test( 'the substitutes tab renders without PHP warnings', async ( { page, rest, guard } ) => {
		const s = await matchSetup( page, rest );
		const roster = await createRoster( page, rest, { title: `Subs Roster ${ s.u }`, season: s.season, team: s.team } );
		await createPlayer( page, rest, { first: 'Subs', last: `Tab${ s.u }`, roster } );
		const id = await createMatch( page, rest, { home: s.home, away: s.away, date: isoDate( -4 ), comp: s.comp, season: s.season, team: s.team } );
		guard.php.length = 0;
		await editPost( page, id );
		await guard.settle();
		const all = ( await page.content() ).match( /Undefined variable \$season/g );
		expect( all ).toBeNull();
	} );
} );
