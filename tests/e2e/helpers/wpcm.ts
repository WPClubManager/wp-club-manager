/**
 * Builders that create WPCM content through the real admin screens.
 *
 * Each builder drives the same edit screen a site owner uses, then registers
 * what it created with the REST client so the test's cleanup removes it.
 */

import { Page, expect } from '@playwright/test';
import { Rest } from './rest';
import { choose, editPost, newPost, publish, setEditorContent } from './admin';

/* ------------------------------------------------------------------------- */
/* Taxonomies                                                                 */
/* ------------------------------------------------------------------------- */

export const TAXONOMY_SCREENS: Record<string, string> = {
	wpcm_season: 'wpcm_match',
	wpcm_comp: 'wpcm_match',
	wpcm_team: 'wpcm_match',
	wpcm_venue: 'wpcm_club',
	wpcm_position: 'wpcm_player',
	wpcm_jobs: 'wpcm_staff',
};

export function termScreenUrl( taxonomy: string ): string {
	return `/wp-admin/edit-tags.php?taxonomy=${ taxonomy }&post_type=${ TAXONOMY_SCREENS[ taxonomy ] }`;
}

/**
 * Add a term through the "Add New" form on the taxonomy screen (AJAX form)
 * and return its ID. `meta` maps input names to values, e.g.
 * { 'term_meta[wpcm_comp_label]': 'PL' }.
 */
export async function addTerm(
	page: Page,
	rest: Rest,
	taxonomy: string,
	name: string,
	meta: Record<string, string> = {},
	description = ''
): Promise<number> {
	await page.goto( termScreenUrl( taxonomy ) );
	if ( taxonomy === 'wpcm_venue' ) {
		// The Google location picker rewrites the address field once the
		// Maps script has loaded (or failed to): let it finish first.
		await page.waitForLoadState( 'networkidle' );
	}
	await page.fill( '#tag-name', name );
	if ( description ) {
		await page.fill( '#tag-description', description );
	}
	for ( const [ field, value ] of Object.entries( meta ) ) {
		await page.locator( `#addtag [name="${ field }"]` ).fill( value );
	}
	const added = page.waitForResponse( ( r ) => r.url().includes( 'admin-ajax.php' ) && r.request().method() === 'POST' );
	await page.click( '#addtag #submit' );
	await added;
	const newRow = page.locator( '#the-list tr', { hasText: name } ).first();
	await expect( newRow ).toBeVisible();
	const id = Number( ( await newRow.getAttribute( 'id' ) )?.replace( 'tag-', '' ) );
	expect( id ).toBeGreaterThan( 0 );
	rest.track( 'term', taxonomy, id );
	return id;
}

/** Open a term's edit screen. */
export async function editTerm( page: Page, taxonomy: string, id: number ) {
	await page.goto( `/wp-admin/term.php?taxonomy=${ taxonomy }&tag_ID=${ id }&post_type=${ TAXONOMY_SCREENS[ taxonomy ] }` );
	await expect( page.locator( '#edittag' ) ).toBeVisible();
}

export async function addVenue(
	page: Page,
	rest: Rest,
	name: string,
	address = '1 Test Street, Testville',
	capacity = '12000',
	description = ''
): Promise<number> {
	return addTerm(
		page,
		rest,
		'wpcm_venue',
		name,
		{ 'term_meta[wpcm_address]': address, 'term_meta[wpcm_capacity]': capacity },
		description
	);
}

/* ------------------------------------------------------------------------- */
/* Clubs                                                                      */
/* ------------------------------------------------------------------------- */

export type ClubInput = {
	title: string;
	abbr?: string;
	formed?: string;
	primary?: string;
	secondary?: string;
	website?: string;
	honours?: string;
	venue?: number;
	parent?: number;
	content?: string;
	addToTable?: number;
};

async function fillClub( page: Page, c: Partial<ClubInput> ) {
	if ( c.title !== undefined ) {
		await page.fill( '#title', c.title );
	}
	const fields: Array<[ keyof ClubInput, string ]> = [
		[ 'abbr', '#_wpcm_club_abbr' ],
		[ 'formed', '#_wpcm_club_formed' ],
		[ 'primary', '#_wpcm_club_primary_color' ],
		[ 'secondary', '#_wpcm_club_secondary_color' ],
		[ 'website', '#_wpcm_club_website' ],
		[ 'honours', '#_wpcm_club_honours' ],
	];
	for ( const [ key, sel ] of fields ) {
		if ( c[ key ] !== undefined ) {
			await page.fill( sel, String( c[ key ] ) );
		}
	}
	if ( c.venue ) {
		await page.locator( venueCheckbox( c.venue ) ).check();
	}
	if ( c.parent ) {
		await choose( page, '#parent_id', c.parent );
	}
	if ( c.addToTable ) {
		await choose( page, '#add_to_table', c.addToTable );
	}
	if ( c.content !== undefined ) {
		await setEditorContent( page, 'post_content', c.content );
	}
}

/** The checkbox for a venue in the club screen's "Home Venue" box. */
export function venueCheckbox( id: number ): string {
	return `#wpcm_venuediv input[name="tax_input[wpcm_venue][]"][value="${ id }"]`;
}

export async function createClub( page: Page, rest: Rest, c: ClubInput ): Promise<number> {
	await newPost( page, 'wpcm_club' );
	await fillClub( page, c );
	const id = await publish( page );
	rest.track( 'post', 'wpcm_club', id );
	return id;
}

export async function updateClub( page: Page, id: number, c: Partial<ClubInput> ) {
	await editPost( page, id );
	await fillClub( page, c );
	await publish( page );
}

/* ------------------------------------------------------------------------- */
/* Players and staff                                                          */
/* ------------------------------------------------------------------------- */

export type PersonInput = {
	first: string;
	last: string;
	number?: string;
	positions?: number[];
	jobs?: number[];
	dob?: string;
	height?: string;
	weight?: string;
	hometown?: string;
	natl?: string;
	prevclubs?: string;
	email?: string;
	phone?: string;
	club?: number;
	roster?: number;
	content?: string;
};

async function fillPerson( page: Page, p: Partial<PersonInput>, kind: 'player' | 'staff' ) {
	const text: Array<[ keyof PersonInput, string ]> = [
		[ 'first', '#_wpcm_firstname' ],
		[ 'last', '#_wpcm_lastname' ],
		[ 'number', '#wpcm_number' ],
		[ 'dob', '#wpcm_dob' ],
		[ 'height', '#wpcm_height' ],
		[ 'weight', '#wpcm_weight' ],
		[ 'prevclubs', '#wpcm_prevclubs' ],
		[ 'email', '#_wpcm_staff_email' ],
		[ 'phone', '#_wpcm_staff_phone' ],
	];
	for ( const [ key, sel ] of text ) {
		if ( p[ key ] !== undefined ) {
			await page.fill( sel, String( p[ key ] ) );
		}
	}
	if ( p.hometown !== undefined ) {
		await page.fill( kind === 'player' ? '#wpcm_hometown' : '#_wpcm_staff_hometown', p.hometown );
	}
	if ( p.dob !== undefined ) {
		// Close the jQuery UI date picker the fill opened.
		await page.keyboard.press( 'Escape' );
	}
	if ( p.natl !== undefined ) {
		await choose( page, 'select[name="wpcm_natl"]', p.natl );
	}
	if ( p.positions ) {
		await choose( page, 'select[name="tax_input[wpcm_position][]"]', p.positions.map( String ) );
	}
	if ( p.jobs ) {
		await choose( page, 'select[name="tax_input[wpcm_jobs][]"]', p.jobs.map( String ) );
	}
	if ( p.club ) {
		await choose( page, kind === 'player' ? '#_wpcm_player_club' : '#_wpcm_staff_club', p.club );
	}
	if ( p.roster ) {
		await choose( page, '#add_to_roster', p.roster );
	}
	if ( p.content !== undefined ) {
		await setEditorContent( page, 'post_content', p.content );
	}
}

export async function createPlayer( page: Page, rest: Rest, p: PersonInput ): Promise<number> {
	await newPost( page, 'wpcm_player' );
	await fillPerson( page, p, 'player' );
	const id = await publish( page );
	rest.track( 'post', 'wpcm_player', id );
	return id;
}

export async function updatePlayer( page: Page, id: number, p: Partial<PersonInput> ) {
	await editPost( page, id );
	await fillPerson( page, p, 'player' );
	await publish( page );
}

export async function createStaff( page: Page, rest: Rest, p: PersonInput ): Promise<number> {
	await newPost( page, 'wpcm_staff' );
	await fillPerson( page, p, 'staff' );
	const id = await publish( page );
	rest.track( 'post', 'wpcm_staff', id );
	return id;
}

/* ------------------------------------------------------------------------- */
/* Matches                                                                    */
/* ------------------------------------------------------------------------- */

export type LineupEntry = {
	player: number;
	tab?: 'lineup' | 'subs' | 'subs_not_used';
	stats?: Record<string, string | number>;
	captain?: boolean;
	mvp?: boolean;
};

export type MatchInput = {
	home: number;
	away: number;
	date?: string;
	time?: string;
	comp?: number;
	season?: number;
	team?: number;
	venue?: number;
	round?: string;
	neutral?: boolean;
	referee?: string;
	attendance?: string;
	friendly?: boolean;
	played?: boolean;
	homeGoals?: number;
	awayGoals?: number;
	halfTime?: [ number, number ];
	postponed?: boolean;
	walkover?: '' | 'home_win' | 'away_win';
	extraTime?: boolean;
	penalties?: [ number, number ] | false;
	report?: string;
	video?: string;
	title?: string;
};

async function fillMatch( page: Page, m: Partial<MatchInput> ) {
	if ( m.title !== undefined ) {
		await page.fill( '#title', m.title );
	}
	if ( m.home !== undefined ) {
		await choose( page, '#wpcm_home_club', m.home );
	}
	if ( m.away !== undefined ) {
		await choose( page, '#wpcm_away_club', m.away );
	}
	if ( m.date !== undefined ) {
		await page.fill( '#wpcm_match_date', m.date );
		await page.keyboard.press( 'Escape' );
	}
	if ( m.time !== undefined ) {
		await page.fill( '#wpcm_match_kickoff', m.time );
		await page.keyboard.press( 'Escape' );
	}
	if ( m.comp !== undefined ) {
		await choose( page, '#wpcm_comp', m.comp );
	}
	if ( m.season !== undefined ) {
		await choose( page, '#wpcm_season', m.season );
	}
	if ( m.team !== undefined ) {
		await choose( page, '#wpcm_match_team', m.team );
	}
	if ( m.venue !== undefined ) {
		await choose( page, '#wpcm_venue', m.venue );
	}
	if ( m.round !== undefined ) {
		await page.fill( '#wpcm_comp_status', m.round );
	}
	if ( m.neutral !== undefined ) {
		await page.locator( '#wpcm_neutral' ).setChecked( m.neutral );
	}
	if ( m.referee !== undefined ) {
		// With a saved referee list the field is combified: a hidden input
		// keeps the id and name, and a visible text input drives it.
		const combo = page.locator( '#wpclubmanager-match-details .ui-combobox-input' );
		if ( await combo.count() ) {
			await combo.fill( m.referee );
			await combo.blur();
			await page.locator( '#wpcm_referee' ).evaluate( ( el, v ) => {
				( el as HTMLInputElement ).value = v;
			}, m.referee );
		} else {
			await page.locator( '#wpcm_referee' ).fill( m.referee );
		}
	}
	if ( m.attendance !== undefined ) {
		await page.fill( '#wpcm_attendance', m.attendance );
	}
	if ( m.friendly !== undefined ) {
		await page.locator( '#wpcm_friendly' ).setChecked( m.friendly );
	}
	if ( m.played !== undefined ) {
		await page.locator( '#wpcm_played' ).setChecked( m.played );
	}
	if ( m.postponed !== undefined ) {
		await page.locator( '#_wpcm_postponed' ).setChecked( m.postponed );
	}
	if ( m.walkover !== undefined ) {
		await choose( page, '#_wpcm_walkover', m.walkover );
	}
	if ( m.homeGoals !== undefined ) {
		await page.fill( '#wpcm_goals_total_home', String( m.homeGoals ) );
	}
	if ( m.awayGoals !== undefined ) {
		await page.fill( '#wpcm_goals_total_away', String( m.awayGoals ) );
	}
	if ( m.halfTime !== undefined ) {
		await page.fill( '#wpcm_goals_q1_home', String( m.halfTime[ 0 ] ) );
		await page.fill( '#wpcm_goals_q1_away', String( m.halfTime[ 1 ] ) );
	}
	if ( m.extraTime !== undefined ) {
		await page.locator( '#wpcm_overtime' ).setChecked( m.extraTime );
	}
	if ( m.penalties !== undefined ) {
		await page.locator( '#wpcm_shootout' ).setChecked( !! m.penalties );
		if ( m.penalties ) {
			await page.fill( '#wpcm_shootout_home', String( m.penalties[ 0 ] ) );
			await page.fill( '#wpcm_shootout_away', String( m.penalties[ 1 ] ) );
		}
	}
	if ( m.report !== undefined ) {
		await setEditorContent( page, 'post_content', m.report );
	}
	if ( m.video !== undefined ) {
		const field = page.locator( '#wpcm_video' );
		if ( ! ( await field.isVisible() ) ) {
			await page.locator( '.wpcm-add-video' ).click();
		}
		await field.fill( m.video );
	}
}

/**
 * Create a match. The "Select Players" box only appears once the match has a
 * home club, so a lineup is entered in a second save, as a user would.
 */
export async function createMatch( page: Page, rest: Rest, m: MatchInput, lineup: LineupEntry[] = [] ): Promise<number> {
	await newPost( page, 'wpcm_match' );
	await fillMatch( page, m );
	const id = await publish( page );
	rest.track( 'post', 'wpcm_match', id );
	if ( lineup.length ) {
		await setLineup( page, id, lineup );
	}
	return id;
}

export async function updateMatch( page: Page, id: number, m: Partial<MatchInput> ) {
	await editPost( page, id );
	await fillMatch( page, m );
	await publish( page );
}

/** Tick players in the lineup tabs and fill their stats, then update. */
export async function setLineup( page: Page, id: number, lineup: LineupEntry[] ) {
	await editPost( page, id );
	for ( const e of lineup ) {
		const tab = e.tab || 'lineup';
		await page.locator( `#wpclubmanager-match-players a[href="#wpcm_${ tab }"]` ).click();
		const rowSel = `#wpcm_${ tab } tr[data-player="${ e.player }"]`;
		await page.locator( `${ rowSel } input.player-select` ).check();
		for ( const [ key, value ] of Object.entries( e.stats || {} ) ) {
			const input = page.locator( `${ rowSel } input[name="wpcm_players[${ tab }][${ e.player }][${ key }]"]` );
			if ( ( await input.getAttribute( 'type' ) ) === 'checkbox' ) {
				await input.setChecked( !! value );
			} else {
				await input.fill( String( value ) );
			}
		}
		if ( e.captain ) {
			await page.locator( `${ rowSel } td.captain input` ).check();
		}
		if ( e.mvp ) {
			await page.locator( `${ rowSel } td.mvp input` ).check();
		}
	}
	await publish( page );
}

/* ------------------------------------------------------------------------- */
/* League tables and rosters                                                 */
/* ------------------------------------------------------------------------- */

export type GroupInput = { title: string; comp?: number; season?: number; team?: number };

/**
 * Create a league table: first publish with its setup (competition, season,
 * team), then add clubs in the "Manage League Table" box that appears.
 */
export async function createTable( page: Page, rest: Rest, t: GroupInput, clubs: number[] = [] ): Promise<number> {
	await newPost( page, 'wpcm_table' );
	await page.fill( '#title', t.title );
	if ( t.comp ) {
		await choose( page, '#wpcm_table_comp', t.comp );
	}
	if ( t.season ) {
		await choose( page, '#wpcm_table_season', t.season );
	}
	if ( t.team ) {
		await choose( page, '#wpcm_table_team', t.team );
	}
	const id = await publish( page );
	rest.track( 'post', 'wpcm_table', id );
	// A new table already lists the default club.
	const missing: number[] = [];
	for ( const club of clubs ) {
		if ( ! ( await page.locator( `#wpcm-table-stats input[name="wpcm_table_clubs[]"][value="${ club }"]` ).count() ) ) {
			missing.push( club );
		}
	}
	if ( missing.length ) {
		await choose( page, '.wpcm-table-stats-footer select#id', missing.map( String ) );
		await page.locator( '.wpcm-table-add-row' ).click();
		await publish( page );
	}
	return id;
}

export async function createRoster(
	page: Page,
	rest: Rest,
	r: GroupInput,
	players: number[] = [],
	staff: number[] = []
): Promise<number> {
	await newPost( page, 'wpcm_roster' );
	await page.fill( '#title', r.title );
	if ( r.season ) {
		await choose( page, '#wpcm_roster_season', r.season );
	}
	if ( r.team ) {
		await choose( page, '#wpcm_roster_team', r.team );
	}
	const id = await publish( page );
	rest.track( 'post', 'wpcm_roster', id );
	if ( players.length || staff.length ) {
		if ( players.length ) {
			await choose( page, 'select.player-id', players.map( String ) );
			await page.locator( '.wpcm-player-roster-add-row' ).click();
		}
		if ( staff.length ) {
			await choose( page, 'select.staff-id', staff.map( String ) );
			await page.locator( '.wpcm-staff-roster-add-row' ).click();
		}
		await publish( page );
	}
	return id;
}
