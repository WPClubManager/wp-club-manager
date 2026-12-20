/**
 * Players: the player edit screen (details, positions, statistics, display
 * options, roster and user link), the players list table and the single
 * player page.
 */

import { test, expect } from './helpers/fixtures';
import { cell, editPost, listScreen, publish, row, selectedValues, visit } from './helpers/admin';
import { addTerm, createPlayer, createRoster, updatePlayer } from './helpers/wpcm';
import { uid } from './helpers/env';

function ageFrom( dob: string ): number {
	const [ y, m, d ] = dob.split( '-' ).map( Number );
	const now = new Date();
	let age = now.getFullYear() - y;
	if ( now.getMonth() + 1 < m || ( now.getMonth() + 1 === m && now.getDate() < d ) ) {
		age--;
	}
	return age;
}

test.describe( 'Admin: players', () => {
	test( 'saves every player detail and shows it on the edit screen, list table and profile', async ( { page, rest } ) => {
		const u = uid();
		const striker = await addTerm( page, rest, 'wpcm_position', `Striker ${ u }` );
		const winger = await addTerm( page, rest, 'wpcm_position', `Winger ${ u }` );
		const id = await createPlayer( page, rest, {
			first: 'Marcus',
			last: `Profile${ u }`,
			number: '9',
			positions: [ striker, winger ],
			dob: '1995-06-15',
			height: '182cm',
			weight: '77kg',
			hometown: 'Leeds',
			natl: 'gb',
			prevclubs: 'Leeds Juniors',
			content: '<p>Top scorer two seasons running.</p>',
		} );

		await editPost( page, id );
		// The post title is built from the first and last names.
		await expect( page.locator( '#title' ) ).toHaveValue( `Marcus Profile${ u }` );
		await expect( page.locator( '#_wpcm_firstname' ) ).toHaveValue( 'Marcus' );
		await expect( page.locator( '#_wpcm_lastname' ) ).toHaveValue( `Profile${ u }` );
		await expect( page.locator( '#wpcm_number' ) ).toHaveValue( '9' );
		expect( ( await selectedValues( page.locator( 'select[name="tax_input[wpcm_position][]"]' ) ) ).sort() ).toEqual(
			[ String( striker ), String( winger ) ].sort()
		);
		await expect( page.locator( '#wpcm_dob' ) ).toHaveValue( '1995-06-15' );
		await expect( page.locator( '#wpcm_height' ) ).toHaveValue( '182cm' );
		await expect( page.locator( '#wpcm_weight' ) ).toHaveValue( '77kg' );
		await expect( page.locator( '#wpcm_hometown' ) ).toHaveValue( 'Leeds' );
		await expect( page.locator( 'select[name="wpcm_natl"]' ) ).toHaveValue( 'gb' );
		await expect( page.locator( '#wpcm_prevclubs' ) ).toHaveValue( 'Leeds Juniors' );
		await expect( page.locator( 'textarea#post_content' ) ).toHaveValue( /Top scorer two seasons running/ );

		await listScreen( page, 'wpcm_player' );
		expect( await cell( page, id, 'number' ) ).toBe( '9' );
		expect( await cell( page, id, 'position' ) ).toContain( `Striker ${ u }` );
		expect( await cell( page, id, 'position' ) ).toContain( `Winger ${ u }` );
		expect( await cell( page, id, 'age' ) ).toBe( String( ageFrom( '1995-06-15' ) ) );
		await expect( row( page, id ).locator( 'td.column-flag img' ) ).toHaveAttribute( 'src', /flags\/gb\.png$/ );

		// Give the player a season and an appearance so the profile renders
		// (a player with no appearances hits a fatal error, tested below).
		const season = await addTerm( page, rest, 'wpcm_season', `Profile Season ${ u }` );
		const team = await addTerm( page, rest, 'wpcm_team', `Profile Team ${ u }` );
		const roster = await createRoster( page, rest, { title: `Profile Roster ${ u }`, season, team }, [ id ] );
		expect( roster ).toBeGreaterThan( 0 );
		await editPost( page, id );
		await page.locator( `input[name="wpcm_stats[0][${ season }][appearances]"]` ).fill( '1' );
		await publish( page );

		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		await visit( page, player.link );
		const meta = page.locator( '.wpcm-profile-meta, .wpcm-player-info, article' ).first();
		await expect( page.getByRole( 'heading', { name: `Marcus Profile${ u }` } ).first() ).toBeVisible();
		await expect( meta.locator( 'tr', { hasText: 'Squad No.' } ) ).toContainText( '9' );
		await expect( meta.locator( 'tr', { hasText: 'Age' } ) ).toContainText( String( ageFrom( '1995-06-15' ) ) );
		await expect( meta.locator( 'tr', { hasText: 'Height' } ) ).toContainText( '182cm' );
		await expect( meta.locator( 'tr', { hasText: 'Weight' } ) ).toContainText( '77kg' );
		await expect( meta.locator( 'tr', { hasText: 'Position' } ) ).toContainText( `Striker ${ u }` );
		await expect( meta.locator( 'tr', { hasText: 'Birthplace' } ) ).toContainText( 'Leeds' );
		await expect( meta.locator( 'tr', { hasText: 'Previous Clubs' } ) ).toContainText( 'Leeds Juniors' );
		await expect( meta.locator( 'tr', { hasText: 'Season' } ).first() ).toContainText( `Profile Season ${ u }` );
		await expect( meta.locator( 'tr', { hasText: 'Team' } ).first() ).toContainText( `Profile Team ${ u }` );
		await expect( page.getByText( 'Top scorer two seasons running.' ) ).toBeVisible();
	} );

	test( 'renaming a player updates the title and slug', async ( { page, rest } ) => {
		const u = uid();
		const id = await createPlayer( page, rest, { first: 'Old', last: `Name${ u }` } );
		await updatePlayer( page, id, { first: 'New' } );
		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		expect( player.title.rendered ).toBe( `New Name${ u }` );
		expect( player.slug ).toBe( `new-name${ u }` );
	} );

	test( 'clearing a player detail removes it', async ( { page, rest } ) => {
		const id = await createPlayer( page, rest, { first: 'Clear', last: `Me${ uid() }`, height: '190cm', hometown: 'York' } );
		await updatePlayer( page, id, { height: '', hometown: '' } );
		await editPost( page, id );
		await expect( page.locator( '#wpcm_height' ) ).toHaveValue( '' );
		await expect( page.locator( '#wpcm_hometown' ) ).toHaveValue( '' );
	} );

	test( 'adding a player to a roster from the player screen gives them its season and team', async ( { page, rest } ) => {
		const u = uid();
		const season = await addTerm( page, rest, 'wpcm_season', `Roster Season ${ u }` );
		const team = await addTerm( page, rest, 'wpcm_team', `Roster Team ${ u }` );
		const roster = await createRoster( page, rest, { title: `Player Box Roster ${ u }`, season, team } );
		const id = await createPlayer( page, rest, { first: 'Rostered', last: `Player${ u }`, roster } );

		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		expect( player.wpcm_season ).toContain( season );
		expect( player.wpcm_team ).toContain( team );

		await editPost( page, roster );
		await expect( page.locator( '#wpcm-player-roster-stats' ) ).toContainText( `Rostered Player${ u }` );
	} );

	test( 'manual statistics are saved per season and added to the totals', async ( { page, rest } ) => {
		const u = uid();
		const season = await addTerm( page, rest, 'wpcm_season', `Stats Season ${ u }` );
		const team = await addTerm( page, rest, 'wpcm_team', `Stats Team ${ u }` );
		const roster = await createRoster( page, rest, { title: `Stats Roster ${ u }`, season, team } );
		const id = await createPlayer( page, rest, { first: 'Manual', last: `Stats${ u }`, roster } );

		await editPost( page, id );
		const box = page.locator( '#wpclubmanager-player-stats' );
		const seasonTable = box.locator( `.wpcm_team-0_season-${ season }` );
		await seasonTable.locator( `input[name="wpcm_stats[0][${ season }][goals]"]` ).fill( '4' );
		await seasonTable.locator( `input[name="wpcm_stats[0][${ season }][assists]"]` ).fill( '2' );
		await seasonTable.locator( `input[name="wpcm_stats[0][${ season }][appearances]"]` ).fill( '5' );
		await publish( page );

		await expect( seasonTable.locator( `input[name="wpcm_stats[0][${ season }][goals]"]` ) ).toHaveValue( '4' );
		await expect( seasonTable.locator( 'tfoot input.player-stats-total-goals' ) ).toHaveValue( '4' );
		await expect( box.locator( '#wpcm_team-0_season-0 input.player-stats-total-goals' ) ).toHaveValue( '4' );

		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		await visit( page, player.link );
		const stats = page.locator( '.wpcm-profile-stats, .wpcm-player-stats' ).first();
		await expect( stats.locator( 'span[data-index="goals"]' ).first() ).toHaveText( '4' );
		await expect( stats.locator( 'span[data-index="assists"]' ).first() ).toHaveText( '2' );
		await expect( stats.locator( 'span[data-index="appearances"]' ).first() ).toContainText( '5' );
	} );

	test( '"Player Stats Display" hides the unticked statistics on the profile', async ( { page, rest } ) => {
		const u = uid();
		const season = await addTerm( page, rest, 'wpcm_season', `Display Season ${ u }` );
		const team = await addTerm( page, rest, 'wpcm_team', `Display Team ${ u }` );
		const roster = await createRoster( page, rest, { title: `Display Roster ${ u }`, season, team } );
		const id = await createPlayer( page, rest, { first: 'Display', last: `Options${ u }`, roster } );

		await editPost( page, id );
		// One appearance keeps the profile clear of the division by zero bug
		// covered by its own test below.
		await page.locator( `input[name="wpcm_stats[0][${ season }][appearances]"]` ).fill( '1' );
		await page.locator( '#wpclubmanager-player-display input#redcards' ).uncheck();
		await page.locator( '#wpclubmanager-player-display input#og' ).uncheck();
		await publish( page );
		await expect( page.locator( '#wpclubmanager-player-display input#redcards' ) ).not.toBeChecked();
		await expect( page.locator( '#wpclubmanager-player-display input#goals' ) ).toBeChecked();

		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		await visit( page, player.link );
		await expect( page.locator( 'span[data-index="goals"]' ).first() ).toBeAttached();
		await expect( page.locator( 'span[data-index="redcards"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'span[data-index="og"]' ) ).toHaveCount( 0 );
	} );

	test( 'a player can be linked to a new WordPress user', async ( { page, rest } ) => {
		const u = uid();
		const id = await createPlayer( page, rest, { first: 'Linked', last: `User${ u }` } );
		await editPost( page, id );
		await page.fill( '#wpcm_create_user', `linked-${ u }@example.com` );
		await page.fill( '#wpcm_create_username', `linked${ u }` );
		await publish( page );

		const users = await rest.get( `wp/v2/users?search=linked${ u }&context=edit` );
		expect( users ).toHaveLength( 1 );
		rest.track( 'post', 'users', users[ 0 ].id );
		expect( users[ 0 ].roles ).toContain( 'player' );
		await expect( page.locator( 'select[name="wpcm_link_users"]' ) ).toHaveValue( String( users[ 0 ].id ) );
		await expect( page.locator( '#wpclubmanager-player-users .edit-user-player a' ) ).toHaveAttribute( 'href', new RegExp( `user_id=${ users[ 0 ].id }` ) );
	} );

	// BUG: Player profile fatal error (division by zero) when a player has no appearances, see findings/e2e.md
	test.fixme( 'a rostered player with no appearances yet has a working profile', async ( { page, rest } ) => {
		const u = uid();
		const season = await addTerm( page, rest, 'wpcm_season', `New Signing Season ${ u }` );
		const team = await addTerm( page, rest, 'wpcm_team', `New Signing Team ${ u }` );
		const roster = await createRoster( page, rest, { title: `New Signing Roster ${ u }`, season, team } );
		const id = await createPlayer( page, rest, { first: 'New', last: `Signing${ u }`, roster } );
		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		await visit( page, player.link );
		await expect( page.locator( 'span[data-index="rating"]' ).first() ).toHaveText( '0.00' );
		await expect( page.locator( 'span[data-index="appearances"]' ).first() ).toHaveText( '0' );
	} );

	// BUG: Taxonomy dropdowns never print their empty hidden input, see findings/e2e.md
	test.fixme( 'removing every position from a player clears them', async ( { page, rest } ) => {
		const u = uid();
		const keeper = await addTerm( page, rest, 'wpcm_position', `Keeper ${ u }` );
		const id = await createPlayer( page, rest, { first: 'Former', last: `Keeper${ u }`, positions: [ keeper ] } );
		await updatePlayer( page, id, { positions: [] } );
		await editPost( page, id );
		expect( await selectedValues( page.locator( 'select[name="tax_input[wpcm_position][]"]' ) ) ).toEqual( [] );
		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		expect( player.wpcm_position ).toEqual( [] );
	} );

	// BUG: Player nationality flag URL is broken on the profile, see findings/e2e.md
	test.fixme( 'the profile shows the nationality flag image', async ( { page, rest } ) => {
		const id = await createPlayer( page, rest, { first: 'Flag', last: `Bearer${ uid() }`, natl: 'fr' } );
		const player = await rest.get( `wp/v2/wpcm_player/${ id }` );
		await visit( page, player.link );
		const flag = page.locator( 'tr', { hasText: 'Birthplace' } ).locator( 'img.flag' );
		await expect( flag ).toHaveAttribute( 'src', /assets\/images\/flags\/fr\.png$/ );
		expect( await flag.evaluate( ( img: HTMLImageElement ) => img.naturalWidth ) ).toBeGreaterThan( 0 );
	} );

	// BUG: Unticking every "Player Stats Display" box raises a PHP warning, see findings/e2e.md
	test.fixme( 'unticking every display statistic saves without errors', async ( { page, rest, guard } ) => {
		const id = await createPlayer( page, rest, { first: 'No', last: `Stats${ uid() }` } );
		await editPost( page, id );
		for ( const box of await page.locator( '#wpclubmanager-player-display input[type="checkbox"]' ).all() ) {
			await box.uncheck();
		}
		await publish( page );
		await guard.settle();
		expect( guard.php ).toEqual( [] );
		for ( const box of await page.locator( '#wpclubmanager-player-display input[type="checkbox"]' ).all() ) {
			await expect( box ).not.toBeChecked();
		}
	} );

	// BUG: Player profile fatals for players not saved through the edit screen, see findings/e2e.md
	test.fixme( 'a player created outside the edit screen (REST, importer) has a working profile', async ( { page, rest } ) => {
		const u = uid();
		const season = await rest.createTerm( 'wpcm_season', { name: `Rest Season ${ u }` } );
		const player = await rest.createPost( 'wpcm_player', { title: `Rest Player ${ u }`, wpcm_season: [ season.id ] } );
		const res = await visit( page, player.link );
		expect( res?.status() ).toBe( 200 );
		await expect( page.getByText( 'Fatal error' ) ).toHaveCount( 0 );
		await expect( page.locator( 'span[data-index="goals"]' ).first() ).toBeVisible();
	} );
} );
