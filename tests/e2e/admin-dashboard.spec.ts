/**
 * Club Manager dashboard (Club Manager > Dashboard), the team switcher, and
 * the "This Week's Upcoming Matches" widget on the WordPress dashboard.
 * Uses the shared dataset, whose Home club is the default club.
 */

import { test, expect } from './helpers/fixtures';
import { ensureDataset, Dataset } from './helpers/dataset';

let ds: Dataset;

test.beforeAll( async ( {}, testInfo ) => {
	testInfo.setTimeout( 900_000 );
	ds = await ensureDataset();
} );

test.describe( 'Admin: dashboards', () => {
	test( 'the Club Manager dashboard shows its cards and switches team', async ( { page, rest } ) => {
		await page.goto( '/wp-admin/admin.php?page=wpcm-dashboard' );
		const body = page.locator( '#wpbody-content' );
		await expect( body.getByText( 'Performance Stats' ) ).toBeVisible();
		await expect( body.getByText( 'Win Percentage' ) ).toBeVisible();
		await expect( body.getByText( 'Latest Results' ) ).toBeVisible();
		await expect( body.getByText( 'Next Fixtures' ) ).toBeVisible();
		await expect( body.getByText( 'Staff Roster' ) ).toBeVisible();
		const header = body.locator( 'h2.ui.header' );
		await expect( header ).toContainText( 'Team Overview' );
		// The dashboard shows the first season; on a clean site that is the dataset's.
		if ( ( await header.innerText() ).includes( ds.names.season ) ) {
			const results = body.locator( '.card', { hasText: 'Latest Results' } );
			await expect( results ).toContainText( ds.names.away );
			const fixtures = body.locator( '.card', { hasText: 'Next Fixtures' } );
			await expect( fixtures ).toContainText( ds.names.third );
		}

		await page.locator( '#team_select' ).selectOption( String( ds.team ), { force: true } );
		await Promise.all( [ page.waitForLoadState( 'domcontentloaded' ), page.locator( 'button.switch-team' ).click() ] );
		await expect( body.locator( 'h2.ui.header .sub.header' ) ).toContainText( ds.names.team );
		await expect( page.locator( '#team_select' ) ).toHaveValue( String( ds.team ) );

		// The links on the cards go to working screens.
		const manage = body.getByRole( 'link', { name: 'Manage matches' } ).first();
		await expect( manage ).toHaveAttribute( 'href', /post_type=wpcm_match/ );
		const res = await page.request.get( ( await manage.getAttribute( 'href' ) )! );
		expect( res.status() ).toBe( 200 );
		void rest;
	} );

	test( 'the WordPress dashboard has the upcoming matches widget', async ( { page } ) => {
		await page.goto( '/wp-admin/index.php' );
		await expect( page.locator( '#wpclubmanager_dashboard_upcoming' ) ).toBeVisible();
		await expect( page.locator( '#wpclubmanager_dashboard_upcoming h2, #wpclubmanager_dashboard_upcoming .hndle' ).first() ).toContainText( "This Week's Upcoming Matches" );
	} );

	test( 'the status page lists the environment', async ( { page, guard } ) => {
		// BUG: Status page passes null to esc_url(), see findings/e2e.md
		guard.ignore.push( /ltrim\(\): Passing null to parameter #1/ );
		await page.goto( '/wp-admin/admin.php?page=wpcm-status' );
		await expect( page.locator( '#wpbody-content' ) ).toContainText( 'Active Plugins' );
		await expect( page.locator( '#wpbody-content' ) ).toContainText( 'WP Club Manager' );
	} );

	// BUG: Status page passes null to esc_url(), see findings/e2e.md
	test.fixme( 'the status page loads without PHP notices and shows the site URL', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=wpcm-status' );
		const siteRow = page.locator( 'tr', { has: page.locator( 'td', { hasText: /^\s*Site URL/ } ) } ).first();
		await expect( siteRow ).toContainText( new URL( page.url() ).host );
	} );
} );
