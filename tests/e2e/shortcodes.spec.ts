/**
 * Every shortcode (current and legacy) with its key attributes, rendered on a
 * page against the shared dataset.
 */

import { test, expect } from './helpers/fixtures';
import { visit } from './helpers/admin';
import { ensureDataset, Dataset } from './helpers/dataset';
import { isoDate } from './helpers/env';
import { Page } from '@playwright/test';
import { Rest } from './helpers/rest';
import { createMatch } from './helpers/wpcm';

let ds: Dataset;

test.beforeAll( async ( {}, testInfo ) => {
	testInfo.setTimeout( 900_000 );
	ds = await ensureDataset();
} );

/** Publish a page with the given content and open it. */
async function render( page: Page, rest: Rest, content: string ) {
	const title = `Shortcode ${ ds.u } ${ Date.now() }`;
	let p;
	try {
		p = await rest.createPage( title, content );
	} catch ( e ) {
		// A fatal while rendering the REST response still creates the page.
		// _fields keeps the search from rendering the broken content again.
		for ( const found of await rest.get( `wp/v2/pages?search=${ encodeURIComponent( title ) }&status=any&_fields=id&context=edit` ) ) {
			rest.track( 'post', 'pages', found.id );
		}
		throw e;
	}
	await visit( page, p.link );
	return page.locator( 'main, .wp-site-blocks, body' ).first();
}

test.describe( 'Shortcodes', () => {
	test( '[match_list] lists the season and filters by format, venue and limit', async ( { page, rest } ) => {
		await render(
			page,
			rest,
			[
				`<div class="sc-all">[match_list season="${ ds.season }" title="All" show_venue="1" show_team="1"]</div>`,
				`<div class="sc-results">[match_list season="${ ds.season }" format="results" title="Results"]</div>`,
				`<div class="sc-fixtures">[match_list season="${ ds.season }" format="fixtures" title="Fixtures"]</div>`,
				`<div class="sc-limit">[match_list season="${ ds.season }" limit="1" order="DESC" linktext="More matches" linkpage="${ ( await rest.createPage( `Link ${ ds.u }`, 'x' ) ).id }"]</div>`,
			].join( '\n\n' )
		);
		const all = page.locator( '.sc-all .wpcm-matches-list-item' );
		// Club mode lists the default club's matches: the win and the fixture.
		await expect( all ).toHaveCount( 2 );
		await expect( page.locator( '.sc-all' ) ).toContainText( ds.names.away );
		await expect( page.locator( '.sc-all' ) ).toContainText( ds.names.third );
		await expect( page.locator( '.sc-results .wpcm-matches-list-item' ) ).toHaveCount( 1 );
		await expect( page.locator( '.sc-results' ) ).toContainText( ds.names.away );
		await expect( page.locator( '.sc-results .wpcm-matches-list-status' ) ).toContainText( /2\s*[-–]\s*1/ );
		await expect( page.locator( '.sc-fixtures .wpcm-matches-list-item' ) ).toHaveCount( 1 );
		await expect( page.locator( '.sc-fixtures' ) ).toContainText( ds.names.third );
		await expect( page.locator( '.sc-limit .wpcm-matches-list-item' ) ).toHaveCount( 1 );
		await expect( page.locator( '.sc-limit .wpcm-view-link' ) ).toHaveText( 'More matches' );
	} );

	// BUG: [match_list] ignores show_venue and show_team, see findings/e2e.md
	test.fixme( '[match_list] show_venue and show_team add the venue and team', async ( { page, rest } ) => {
		await render( page, rest, `[match_list season="${ ds.season }" show_venue="1" show_team="1"]` );
		await expect( page.locator( '.wpcm-matches-list' ) ).toContainText( ds.names.venue );
		await expect( page.locator( '.wpcm-matches-list' ) ).toContainText( ds.names.team );
	} );

	// BUG: format="results" in [match_list] and [match_opponents] also lists unplayed matches, see findings/e2e.md
	test.fixme( '[match_list format="results"] leaves out a past match with no result', async ( { page, rest } ) => {
		const pending = await createMatch( page, rest, { home: ds.home, away: ds.third, date: isoDate( -2 ), time: '15:00', comp: ds.comp, season: ds.season, team: ds.team } );
		await render( page, rest, `[match_list season="${ ds.season }" format="results"]` );
		await expect( page.locator( '.wpcm-matches-list-item' ) ).toHaveCount( 1 );
		void pending;
	} );

	test( '[match_calendar] shows the month with its matches', async ( { page, rest } ) => {
		const date = isoDate( -10 );
		const [ year, month ] = date.split( '-' );
		await render( page, rest, `[match_calendar year="${ year }" month="${ Number( month ) }" season="${ ds.season }"]` );
		const cal = page.locator( '.wpcm-calendar' );
		await expect( cal ).toBeVisible();
		await expect( cal.locator( '.wpcm-calendar-match' ).first() ).toBeVisible();
		// Calendar entries use club abbreviations.
		await expect( cal.locator( '.wpcm-calendar-match-teams' ).first() ).toContainText( /DSU v DSR|DSR v DSU/ );
	} );

	// BUG: [match_opponents] ignores the opponent id in club mode, see findings/e2e.md
	test.fixme( '[match_opponents] lists the matches against one club', async ( { page, rest } ) => {
		await render( page, rest, `[match_opponents id="${ ds.away }" title="Head to head"]` );
		const list = page.locator( '.wpcm-fixtures-shortcode' );
		await expect( list ).toContainText( 'Head to head' );
		await expect( list ).toContainText( ds.names.away );
		await expect( list ).not.toContainText( ds.names.third );
	} );

	test( '[player_list] orders and filters a roster', async ( { page, rest } ) => {
		await render(
			page,
			rest,
			[
				`<div class="sc-num">[player_list id="${ ds.roster }" columns="number,name,position" orderby="number" order="ASC" title="By number"]</div>`,
				`<div class="sc-pos">[player_list id="${ ds.roster }" position="${ ds.position }" title="Forwards"]</div>`,
				`<div class="sc-initial">[player_list id="${ ds.roster }" name_format="initial" columns="name"]</div>`,
			].join( '\n\n' )
		);
		const rows = page.locator( '.sc-num tbody tr' );
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 0 ) ).toContainText( ds.names.keeper );
		await expect( rows.nth( 1 ) ).toContainText( ds.names.striker );
		await expect( page.locator( '.sc-num thead' ) ).toContainText( /Position/i );
		await expect( page.locator( '.sc-pos tbody tr' ) ).toHaveCount( 1 );
		await expect( page.locator( '.sc-pos' ) ).toContainText( ds.names.striker );
		await expect( page.locator( '.sc-initial' ) ).toContainText( `D. Striker${ ds.u }` );
	} );

	test( '[player_gallery] shows the roster', async ( { page, rest } ) => {
		await render(
			page,
			rest,
			[
				`<div class="sc-pg">[player_gallery id="${ ds.roster }" columns="2" title="Squad"]</div>`,
				`<div class="sc-pg1">[player_gallery id="${ ds.roster }" limit="1"]</div>`,
			].join( '\n\n' )
		);
		await expect( page.locator( '.sc-pg .wpcm-players-gallery-li' ) ).toHaveCount( 2 );
		await expect( page.locator( '.sc-pg' ) ).toContainText( ds.names.striker );
		await expect( page.locator( '.sc-pg1 .wpcm-players-gallery-li' ) ).toHaveCount( 1 );
	} );

	// BUG: [staff_gallery] warns "Undefined variable $position", see findings/e2e.md
	test.fixme( '[staff_gallery] shows the roster staff', async ( { page, rest } ) => {
		await render( page, rest, `<div class="sc-sg">[staff_gallery id="${ ds.roster }" title="Staff"]</div>` );
		await expect( page.locator( '.sc-sg .wpcm-staff-gallery-li' ) ).toHaveCount( 1 );
		await expect( page.locator( '.sc-sg' ) ).toContainText( ds.names.staff );
	} );

	test( '[staff_list] shows staff with their job', async ( { page, rest } ) => {
		await render( page, rest, `[staff_list id="${ ds.roster }" columns="name,job" title="Backroom"]` );
		const list = page.locator( '.wpcm-players-shortcode' );
		await expect( list ).toContainText( 'Backroom' );
		await expect( list ).toContainText( ds.names.staff );
		await expect( list ).toContainText( ds.names.job );
	} );

	test( '[league_table] with limit, abbreviations and columns', async ( { page, rest } ) => {
		await render(
			page,
			rest,
			[
				`<div class="sc-full">[league_table id="${ ds.table }" title="Table"]</div>`,
				`<div class="sc-top">[league_table id="${ ds.table }" limit="2" focus="top" abbr="1" columns="p,pts"]</div>`,
			].join( '\n\n' )
		);
		await expect( page.locator( '.sc-full tbody tr' ) ).toHaveCount( 3 );
		await expect( page.locator( '.sc-full tbody tr' ).first() ).toContainText( ds.names.home );
		await expect( page.locator( '.sc-top tbody tr' ) ).toHaveCount( 2 );
		await expect( page.locator( '.sc-top tbody tr' ).first() ).toContainText( 'DSU' );
		await expect( page.locator( '.sc-top thead th.pts' ) ).toHaveCount( 1 );
		await expect( page.locator( '.sc-top thead th.w' ) ).toHaveCount( 0 );
	} );

	test( '[map_venue] renders a map for a venue', async ( { page, rest } ) => {
		await render( page, rest, `[map_venue id="${ ds.venue }" width="400" height="200" title="Ground"]` );
		await expect( page.locator( '.wpcm-map-venue' ) ).toBeVisible();
		await expect( page.locator( '.wpcm-map-venue' ) ).toContainText( 'Ground' );
	} );

	test( 'legacy [wpcm_matches], [wpcm_players], [wpcm_staff] and [wpcm_standings]', async ( { page, rest } ) => {
		await render(
			page,
			rest,
			[
				`<div class="sc-m">[wpcm_matches season="${ ds.season }" comp="${ ds.comp }" title="Old fixtures"]</div>`,
				`<div class="sc-p">[wpcm_players season="${ ds.season }" team="${ ds.team }" title="Old players"]</div>`,
				`<div class="sc-s">[wpcm_staff season="${ ds.season }" team="${ ds.team }" title="Old staff"]</div>`,
				`<div class="sc-t">[wpcm_standings comp="${ ds.comp }" season="${ ds.season }" title="Old table"]</div>`,
			].join( '\n\n' )
		);
		await expect( page.locator( '.sc-m' ) ).toContainText( ds.names.away );
		await expect( page.locator( '.sc-p' ) ).toContainText( ds.names.striker );
		await expect( page.locator( '.sc-t' ) ).toContainText( ds.names.home );
		await expect( page.locator( '.sc-t' ) ).toContainText( ds.names.third );
	} );

	// BUG: Legacy [wpcm_map] fatals (undefined wpcm_decode_address), see findings/e2e.md
	test.fixme( 'legacy [wpcm_map] renders a map for an address', async ( { page, rest } ) => {
		await render( page, rest, '[wpcm_map address="Elland Road, Leeds" lat="53.7778" lng="-1.5721" width="300" height="200"]' );
		await expect( page.locator( 'iframe, .wpcm-google-map, .wpcm-map' ).first() ).toBeAttached();
	} );
} );
