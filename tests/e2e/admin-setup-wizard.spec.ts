/**
 * Setup wizard: every step, and what it creates (default club, opponent,
 * competition, season, team, league table, roster and venue).
 *
 * The wizard rewrites sport, country, standings columns and the default
 * club, so every settings tab is snapshotted first and restored after.
 */

import { test, expect } from './helpers/fixtures';
import { visit } from './helpers/admin';
import { restoreSettings, snapshotSettings, SettingsSnapshot } from './helpers/settings';
import { uid } from './helpers/env';
import { Page } from '@playwright/test';
import { Rest } from './helpers/rest';
import { ErrorGuard } from './helpers/guards';

/**
 * Errors every wizard screen raises today. Ignored in the flow tests so they
 * can check what the wizard creates; asserted by the fixme test below.
 */
const WIZARD_ERRORS = [
	/print_emoji_styles is <strong>deprecated|print_emoji_styles is deprecated/,
	/wp_admin_bar_header is <strong>deprecated|wp_admin_bar_header is deprecated/,
	/locationpicker is not a function/,
	/pageerror: Unexpected token '<' \(.*page=wpcm-setup/,
	/pageerror: a\(\.\.\.\)\.block is not a function \(.*page=wpcm-setup/,
];

function allowWizardErrors( guard: ErrorGuard ) {
	guard.ignore.push( ...WIZARD_ERRORS );
}

async function next( page: Page ) {
	await Promise.all( [ page.waitForURL( /step=/ ), page.locator( 'input[name="save_step"]' ).click() ] );
}

/** Track everything the wizard created with this run's names, for cleanup. */
async function trackCreated( rest: Rest, u: string ) {
	for ( const route of [ 'wpcm_club', 'wpcm_table', 'wpcm_roster' ] ) {
		for ( const post of await rest.findPosts( route, u ) ) {
			rest.track( 'post', route, post.id );
		}
	}
	for ( const route of [ 'wpcm_comp', 'wpcm_season', 'wpcm_venue' ] ) {
		for ( const term of await rest.findTerms( route, u ) ) {
			rest.track( 'term', route, term.id );
		}
	}
}

async function runWizard( page: Page, club: { club: string; comp: string; season: string; opponent: string }, venue: { name: string; address: string } ) {
	await page.goto( '/wp-admin/admin.php?page=wpcm-setup' );
	await expect( page.getByRole( 'link', { name: "Let's Go!" } ) ).toBeVisible();
	await Promise.all( [ page.waitForURL( /step=general/ ), page.getByRole( 'link', { name: "Let's Go!" } ).click() ] );

	// General: keep the current country and sport.
	const country = await page.locator( '#club_location' ).inputValue();
	await page.locator( '#club_location' ).selectOption( country, { force: true } );
	await page.locator( '#club_sport' ).selectOption( 'soccer', { force: true } );
	await next( page );
	await expect( page ).toHaveURL( /step=club/ );

	await page.fill( '#default_club', club.club );
	await page.fill( '#setup_comp', club.comp );
	await page.fill( '#setup_season', club.season );
	await page.fill( '#setup_opponent', club.opponent );
	await next( page );
	await expect( page ).toHaveURL( /step=venue/ );

	await page.waitForLoadState( 'networkidle' );
	await page.fill( '#setup_home', venue.name );
	await page.fill( 'input[name="term_meta[wpcm_address]"]', venue.address );
	await next( page );
	await expect( page ).toHaveURL( /step=next_steps/ );
	await expect( page.getByText( 'Your website is almost ready to go!' ) ).toBeVisible();
}

test.describe( 'Admin: setup wizard', () => {
	let snapshot: SettingsSnapshot | undefined;

	let firstTeamExisted = false;

	test.beforeEach( async ( { page, rest } ) => {
		test.setTimeout( 300_000 );
		snapshot = await snapshotSettings( page );
		firstTeamExisted = ( await rest.findTerms( 'wpcm_team', 'First Team' ) ).some( ( t: any ) => t.name === 'First Team' );
	} );

	test.afterEach( async ( { page, rest } ) => {
		if ( snapshot ) {
			await restoreSettings( page, snapshot );
		}
		// The wizard always adds a "First Team" team.
		if ( ! firstTeamExisted ) {
			for ( const t of await rest.findTerms( 'wpcm_team', 'First Team' ) ) {
				if ( t.name === 'First Team' ) {
					rest.track( 'term', 'wpcm_team', t.id );
				}
			}
		}
	} );

	// BUG: Setup wizard screens raise PHP deprecations and JS errors, see findings/e2e.md
	test.fixme( 'every wizard screen loads without PHP or JS errors', async ( { page } ) => {
		for ( const step of [ '', 'general', 'club', 'venue', 'next_steps' ] ) {
			await page.goto( `/wp-admin/admin.php?page=wpcm-setup${ step ? `&step=${ step }` : '' }` );
			await expect( page.locator( 'body' ) ).toBeVisible();
		}
	} );

	test( 'runs every step and creates the club, competition, season, table, roster and venue', async ( { page, rest, guard } ) => {
		allowWizardErrors( guard );
		const u = uid();
		const names = { club: `Wizard FC ${ u }`, comp: `Wizard League ${ u }`, season: `Wizard Season ${ u }`, opponent: `Wizard Rovers ${ u }` };
		try {
			await runWizard( page, names, { name: `Wizard Park ${ u }`, address: '1 Wizard Way, Leeds' } );
		} finally {
			await trackCreated( rest, u );
		}

		const [ club ] = await rest.findPosts( 'wpcm_club', names.club );
		const [ opponent ] = await rest.findPosts( 'wpcm_club', names.opponent );
		expect( club, 'default club created' ).toBeTruthy();
		expect( opponent, 'opponent created' ).toBeTruthy();
		const [ comp ] = await rest.findTerms( 'wpcm_comp', names.comp );
		const [ season ] = await rest.findTerms( 'wpcm_season', names.season );
		const [ venue ] = await rest.findTerms( 'wpcm_venue', `Wizard Park ${ u }` );
		expect( comp && season && venue, 'terms created' ).toBeTruthy();

		// The new club is the default club and plays at the new venue.
		await page.goto( '/wp-admin/admin.php?page=wpcm-settings&tab=general' );
		await expect( page.locator( '#wpcm_default_club' ) ).toHaveValue( String( club.id ) );
		expect( club.wpcm_venue ).toEqual( [ venue.id ] );

		// WP search treats "--" as an exclusion, so search by competition.
		const [ table ] = ( await rest.findPosts( 'wpcm_table', names.comp ) ).filter( ( t: any ) => t.title.raw === `${ names.comp } -- ${ names.season }` );
		expect( table, 'league table created' ).toBeTruthy();
		expect( table.wpcm_comp ).toEqual( [ comp.id ] );
		expect( table.wpcm_season ).toEqual( [ season.id ] );
		const rosters = await rest.findPosts( 'wpcm_roster', names.season );
		expect( rosters.length, 'roster created' ).toBe( 1 );

		await visit( page, table.link );
		await expect( page.locator( '.wpcm-standings' ) ).toContainText( names.club );
		await expect( page.locator( '.wpcm-standings' ) ).toContainText( names.opponent );
	} );

	// BUG: Setup wizard warns when competition or season is left blank, see findings/e2e.md
	test.fixme( 'the club step works with only a club name', async ( { page, rest, guard } ) => {
		allowWizardErrors( guard );
		const u = uid();
		try {
			await runWizard( page, { club: `Solo FC ${ u }`, comp: '', season: '', opponent: '' }, { name: `Solo Park ${ u }`, address: '2 Solo Street' } );
		} finally {
			await trackCreated( rest, u );
		}
		// No junk table or roster named " -- " is created.
		const junk: any[] = [];
		for ( const route of [ 'wpcm_table', 'wpcm_roster' ] ) {
			for ( const p of await rest.get( `wp/v2/${ route }?per_page=100&context=edit&orderby=id&order=desc` ) ) {
				if ( /--\s*$/.test( p.title.raw ) ) {
					rest.track( 'post', route, p.id );
					junk.push( p.title.raw );
				}
			}
		}
		expect( junk ).toEqual( [] );
	} );
} );
