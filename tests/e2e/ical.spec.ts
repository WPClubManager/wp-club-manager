/**
 * iCal feed (?feed=wpcm_ical): format, the shared dataset's matches, and the
 * comp, season and team filters.
 */

import { test, expect } from './helpers/fixtures';
import { ensureDataset, Dataset } from './helpers/dataset';
import { isoDate } from './helpers/env';
import { createMatch } from './helpers/wpcm';
import { APIRequestContext } from '@playwright/test';

let ds: Dataset;

test.beforeAll( async ( {}, testInfo ) => {
	testInfo.setTimeout( 900_000 );
	ds = await ensureDataset();
} );

async function feed( request: APIRequestContext, path = '/?feed=wpcm_ical' ) {
	const res = await request.get( path );
	expect( res.status(), path ).toBe( 200 );
	return { res, body: await res.text() };
}

/** Unfold RFC 5545 continuation lines and split into VEVENT blocks. */
function events( body: string ): string[] {
	const unfolded = body.replace( /\r\n /g, '' );
	return unfolded.split( 'BEGIN:VEVENT' ).slice( 1 ).map( ( e ) => e.split( 'END:VEVENT' )[ 0 ] );
}

function eventFor( body: string, matchId: number ): string | undefined {
	return events( body ).find( ( e ) => e.includes( `UID:wpcm-match-${ matchId }@` ) );
}

/** 2026-12-31T15:00:00 (GMT) to 20261231T150000Z. */
function icalUtc( dateGmt: string ): string {
	return dateGmt.replace( /[-:]/g, '' ).replace( /$/, 'Z' );
}

test.describe( 'iCal feed', () => {
	test( 'is a valid calendar with CRLF lines folded at 75 octets', async ( { page } ) => {
		const { res, body } = await feed( page.request );
		expect( res.headers()[ 'content-type' ] ).toContain( 'text/calendar' );
		expect( body.startsWith( 'BEGIN:VCALENDAR\r\nVERSION:2.0\r\n' ) ).toBe( true );
		expect( body.endsWith( 'END:VCALENDAR\r\n' ) ).toBe( true );
		expect( body ).toMatch( /PRODID:-\/\/WP Club Manager\/\/NONSGML v[\d.]+\/\/EN/ );
		// Every physical line is CRLF terminated and no longer than 75 octets.
		expect( body.replace( /\r\n/g, '' ) ).not.toContain( '\n' );
		for ( const line of body.split( '\r\n' ) ) {
			expect( Buffer.byteLength( line, 'utf8' ), line ).toBeLessThanOrEqual( 75 );
		}
		expect( body.split( 'BEGIN:VEVENT' ).length ).toBe( body.split( 'END:VEVENT' ).length );
	} );

	test( "lists the default club's result and fixture with times, venue and links", async ( { page, rest } ) => {
		const { body } = await feed( page.request );

		const win = eventFor( body, ds.result1 );
		expect( win, 'result VEVENT' ).toBeTruthy();
		expect( win ).toContain( `SUMMARY:${ ds.names.home } vs ${ ds.names.away }` );
		expect( win ).toMatch( new RegExp( `DESCRIPTION:${ ds.names.comp }\\\\nResult: 2 - 1` ) );
		// Commas in the location are escaped.
		expect( win ).toContain( `LOCATION:${ ds.names.venue }\\,` );
		const m1 = await rest.get( `wp/v2/wpcm_match/${ ds.result1 }?context=edit&_fields=date_gmt,link` );
		expect( win ).toContain( `DTSTART:${ icalUtc( m1.date_gmt ) }` );
		expect( win ).toContain( `URL:${ m1.link }` );

		const fixture = eventFor( body, ds.fixture );
		expect( fixture, 'fixture VEVENT' ).toBeTruthy();
		expect( fixture ).toContain( `SUMMARY:${ ds.names.home } vs ${ ds.names.third }` );
		expect( fixture ).not.toContain( 'Result:' );
		const m3 = await rest.get( `wp/v2/wpcm_match/${ ds.fixture }?context=edit&_fields=date_gmt` );
		expect( fixture ).toContain( `DTSTART:${ icalUtc( m3.date_gmt ) }` );
		// Two hours by default.
		const start = new Date( m3.date_gmt + 'Z' ).getTime();
		const end = new Date( start + 2 * 3600 * 1000 ).toISOString().replace( /[-:]/g, '' ).replace( /\.\d+Z$/, 'Z' );
		expect( fixture ).toContain( `DTEND:${ end }` );

		// Club mode: a match the default club did not play is left out.
		expect( eventFor( body, ds.result2 ), 'other clubs match' ).toBeUndefined();
	} );

	test( 'the pretty permalink /feed/wpcm_ical/ serves the same feed', async ( { page } ) => {
		const { res, body } = await feed( page.request, '/feed/wpcm_ical/' );
		expect( res.headers()[ 'content-type' ] ).toContain( 'text/calendar' );
		expect( eventFor( body, ds.fixture ) ).toBeTruthy();
	} );

	test( 'filters by season, competition and team', async ( { page } ) => {
		const bySeason = ( await feed( page.request, `/?feed=wpcm_ical&season=${ ds.season }` ) ).body;
		expect( eventFor( bySeason, ds.result1 ) ).toBeTruthy();
		expect( eventFor( bySeason, ds.fixture ) ).toBeTruthy();

		const byComp = ( await feed( page.request, `/?feed=wpcm_ical&comp=${ ds.comp }` ) ).body;
		expect( eventFor( byComp, ds.fixture ) ).toBeTruthy();

		const byTeam = ( await feed( page.request, `/?feed=wpcm_ical&team=${ ds.team }&season=${ ds.season }` ) ).body;
		expect( eventFor( byTeam, ds.result1 ) ).toBeTruthy();

		// A term id that is not a competition matches nothing.
		const none = ( await feed( page.request, `/?feed=wpcm_ical&comp=${ ds.position }` ) ).body;
		expect( events( none ) ).toHaveLength( 0 );
		expect( none ).toContain( 'END:VCALENDAR' );
	} );

	test( 'club names with an ampersand or apostrophe are plain text in the SUMMARY', async ( { page, rest } ) => {
		const name = `Bob & Son's ${ ds.u }`;
		// WordPress texturizes ASCII apostrophes to the typographic right single quotation mark (U+2019).
		const expectedName = name.replace( /'/g, '\u2019' );
		const club = await rest.createPost( 'wpcm_club', { title: name, status: 'publish' } );
		const match = await createMatch( page, rest, { home: ds.home, away: club.id, date: isoDate( 20 ), time: '15:00', comp: ds.comp, season: ds.season, team: ds.team } );
		const ev = eventFor( ( await feed( page.request ) ).body, match );
		expect( ev, 'VEVENT' ).toBeTruthy();
		expect( ev ).toContain( `SUMMARY:${ ds.names.home } vs ${ expectedName }` );
		expect( ev ).not.toMatch( /&amp;|&#\d+;/ );
	} );
} );
