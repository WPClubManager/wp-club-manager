/**
 * Shared front-end dataset.
 *
 * Front-end specs (shortcodes, widgets, blocks, iCal, single pages) only read
 * data, so they share one realistic club season built through the admin UI
 * the first time a spec calls ensureDataset(). The ids are kept in
 * STATE_FILE; global-teardown deletes everything and restores the default
 * club setting.
 *
 * The season: three clubs (Home is the default club), a competition, season,
 * team, venue, two players, a staff member, a roster, a league table and
 * three matches (two results, one fixture).
 */

import { Browser, chromium, Page } from '@playwright/test';
import * as fs from 'fs';
import { AUTH_FILE, BASE_URL, STATE_FILE, isoDate, uid } from './env';
import { Created, Rest } from './rest';
import { setSettings, SettingValue } from './settings';
import { addTerm, addVenue, createClub, createMatch, createPlayer, createRoster, createStaff, createTable } from './wpcm';

export type Dataset = {
	u: string;
	venue: number;
	comp: number;
	season: number;
	team: number;
	position: number;
	job: number;
	home: number;
	away: number;
	third: number;
	striker: number;
	keeper: number;
	staff: number;
	roster: number;
	table: number;
	/** Home 2 - 1 Away, played 10 days ago. */
	result1: number;
	/** Away 1 - 1 Third, played 5 days ago. */
	result2: number;
	/** Home v Third, in 10 days at 15:00. */
	fixture: number;
	names: Record<string, string>;
	created: Created[];
	restore: Record<string, SettingValue>;
};

export function birthdayToday(): string {
	return `1995-${ isoDate( 0 ).slice( 5 ) }`;
}

async function build( page: Page, rest: Rest ): Promise<Dataset> {
	const u = uid();
	const names = {
		venue: `DS Stadium ${ u }`,
		comp: `DS League ${ u }`,
		season: `DS Season ${ u }`,
		team: `DS First Team ${ u }`,
		position: `DS Forward ${ u }`,
		job: `DS Manager ${ u }`,
		home: `DS United ${ u }`,
		away: `DS Rovers ${ u }`,
		third: `DS City ${ u }`,
		striker: `Dana Striker${ u }`,
		keeper: `Robin Keeper${ u }`,
		staff: `Sam Boss${ u }`,
	};
	const venue = await addVenue( page, rest, names.venue, '1 Dataset Road, Leeds', '25000' );
	const comp = await addTerm( page, rest, 'wpcm_comp', names.comp );
	const season = await addTerm( page, rest, 'wpcm_season', names.season );
	const team = await addTerm( page, rest, 'wpcm_team', names.team );
	const position = await addTerm( page, rest, 'wpcm_position', names.position );
	const job = await addTerm( page, rest, 'wpcm_jobs', names.job );

	const home = await createClub( page, rest, { title: names.home, abbr: 'DSU', venue, formed: '1901' } );
	const away = await createClub( page, rest, { title: names.away, abbr: 'DSR' } );
	const third = await createClub( page, rest, { title: names.third, abbr: 'DSC' } );
	const restore = await setSettings( page, 'general', { wpcm_default_club: String( home ) } );

	const striker = await createPlayer( page, rest, {
		first: 'Dana',
		last: `Striker${ u }`,
		number: '9',
		positions: [ position ],
		dob: birthdayToday(),
		natl: 'gb',
	} );
	const keeper = await createPlayer( page, rest, { first: 'Robin', last: `Keeper${ u }`, number: '1', dob: '1990-06-15' } );
	const staff = await createStaff( page, rest, { first: 'Sam', last: `Boss${ u }`, jobs: [ job ], dob: '1970-01-01' } );
	const roster = await createRoster( page, rest, { title: `DS Roster ${ u }`, season, team }, [ striker, keeper ], [ staff ] );
	const table = await createTable( page, rest, { title: `DS Table ${ u }`, comp, season, team }, [ home, away, third ] );

	const common = { comp, season, team };
	const result1 = await createMatch(
		page,
		rest,
		{ ...common, home, away, venue, date: isoDate( -10 ), time: '15:00', played: true, homeGoals: 2, awayGoals: 1 },
		[
			{ player: striker, stats: { goals: 2 } },
			{ player: keeper, stats: { cs: 0 } },
		]
	);
	const result2 = await createMatch( page, rest, { ...common, home: away, away: third, date: isoDate( -5 ), time: '15:00', played: true, homeGoals: 1, awayGoals: 1 } );
	const fixture = await createMatch( page, rest, { ...common, home, away: third, venue, date: isoDate( 10 ), time: '15:00' } );

	return {
		u,
		venue,
		comp,
		season,
		team,
		position,
		job,
		home,
		away,
		third,
		striker,
		keeper,
		staff,
		roster,
		table,
		result1,
		result2,
		fixture,
		names,
		created: rest.tracked(),
		restore,
	};
}

/** Return the shared dataset, building it on first use. */
export async function ensureDataset(): Promise<Dataset> {
	if ( fs.existsSync( STATE_FILE ) ) {
		return JSON.parse( fs.readFileSync( STATE_FILE, 'utf8' ) );
	}
	const browser = await chromium.launch();
	const rest = await Rest.create();
	let page: Page | undefined;
	try {
		const context = await browser.newContext( { baseURL: BASE_URL, storageState: AUTH_FILE } );
		page = await context.newPage();
		const ds = await build( page, rest );
		fs.writeFileSync( STATE_FILE, JSON.stringify( ds, null, '\t' ) );
		return ds;
	} catch ( e ) {
		if ( page ) {
			fs.writeFileSync( STATE_FILE.replace( /\.json$/, '.failed.html' ), await page.content().catch( () => '' ) );
		}
		// Do not leave half a dataset behind.
		await rest.cleanup();
		throw e;
	} finally {
		await rest.dispose();
		await browser.close();
	}
}

async function withPage( browser: Browser, fn: ( page: Page ) => Promise<void> ) {
	const context = await browser.newContext( { baseURL: BASE_URL, storageState: AUTH_FILE } );
	await fn( await context.newPage() );
	await context.close();
}

/** Delete the shared dataset and restore the settings it changed. */
export async function teardownDataset() {
	// E2E_KEEP_DATASET=1 keeps it for debugging; delete STATE_FILE to rebuild.
	if ( ! fs.existsSync( STATE_FILE ) || process.env.E2E_KEEP_DATASET ) {
		return;
	}
	const ds: Dataset = JSON.parse( fs.readFileSync( STATE_FILE, 'utf8' ) );
	const browser = await chromium.launch();
	try {
		await withPage( browser, ( page ) => setSettings( page, 'general', ds.restore ).then( () => undefined ) );
	} finally {
		await browser.close();
	}
	const rest = await Rest.create();
	rest.adopt( ds.created );
	await rest.cleanup();
	await rest.dispose();
	fs.unlinkSync( STATE_FILE );
}
