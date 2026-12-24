/**
 * Error guards attached to every test by the auto fixture in fixtures.ts.
 *
 * - PHP: every same-origin document, XHR and fetch response is scanned for
 *   PHP errors printed by WP_DEBUG (Fatal error, Warning, Notice, Deprecated).
 * - JS: uncaught page errors and console.error messages from same-origin
 *   scripts fail the test.
 *
 * Known plugin bugs that would otherwise fail unrelated tests are listed in
 * KNOWN_ISSUES with the finding they belong to. Each one also has its own
 * test.fixme() test asserting the correct behaviour, so the allowance can be
 * removed once the bug is fixed.
 */

import { Page, ConsoleMessage, Response } from '@playwright/test';
import { BASE_URL } from './env';

export type KnownIssue = { pattern: RegExp; finding: string };

export const KNOWN_ISSUES: KnownIssue[] = [
	{
		pattern: /Creation of dynamic property WPCM_Admin_Permalink_Settings::\$slugs/,
		finding: 'Dynamic property deprecation on every admin page (PHP 8.2+)',
	},
	{
		pattern: /tinyMCE\.addI18n\(\.\.\.\) is not a function/,
		finding: 'Shortcode button language file throws a JS error on every classic edit screen',
	},
	{
		pattern: /Hook block_categories is (<strong>)?deprecated/,
		finding: 'Block editor raises a deprecated block_categories hook notice',
	},
	{
		pattern: /File Theme without (header|footer|sidebar)\.php is deprecated/,
		finding: 'Single club, player, staff, match and table pages are broken on block themes',
	},
	{
		// The notice above is printed before the doctype, which puts the page in Quirks Mode.
		pattern: /^JQMIGRATE: jQuery is not compatible with Quirks Mode/,
		finding: 'Single club, player, staff, match and table pages are broken on block themes',
	},
];

/**
 * Browser and WordPress core noise that is not caused by the plugin.
 */
const CORE_NOISE: RegExp[] = [
	// Chrome deprecation raised by TinyMCE in WordPress core.
	/Permissions policy violation: unload is not allowed/,
	// WordPress 6.8+ admin view transitions when navigating mid-transition.
	/Transition was aborted because of invalid state/,
	/Transition was skipped/,
	/ViewTransition/,
];

const PHP_ERROR_HTML = /<b>(Fatal error|Parse error|Warning|Notice|Deprecated|Recoverable fatal error)<\/b>:\s*([\s\S]*?)(?:<br\s*\/?>|$)/g;
const PHP_ERROR_TEXT = /^(?:PHP )?(Fatal error|Parse error|Warning|Notice|Deprecated): (.+? in \/.+? on line \d+)/gm;

export function isKnown( message: string ): boolean {
	return KNOWN_ISSUES.some( ( k ) => k.pattern.test( message ) ) || CORE_NOISE.some( ( re ) => re.test( message ) );
}

/** Extract PHP error messages from a response body. */
export function findPhpErrors( body: string, includeKnown = false ): string[] {
	const found: string[] = [];
	for ( const re of [ PHP_ERROR_HTML, PHP_ERROR_TEXT ] ) {
		re.lastIndex = 0;
		let m: RegExpExecArray | null;
		while ( ( m = re.exec( body ) ) ) {
			const msg = `${ m[ 1 ] }: ${ m[ 2 ].replace( /<[^>]+>/g, '' ).replace( /\s+/g, ' ' ).trim() }`;
			if ( includeKnown || ! isKnown( msg ) ) {
				found.push( msg );
			}
		}
	}
	return [ ...new Set( found ) ];
}

function sameOrigin( url: string ): boolean {
	return url.startsWith( BASE_URL );
}

export class ErrorGuard {
	php: string[] = [];
	js: string[] = [];
	migrate: string[] = [];
	/** Extra PHP or JS error patterns a test expects (and therefore ignores). */
	ignore: RegExp[] = [];
	private pending: Promise<void>[] = [];

	attach( page: Page ) {
		page.on( 'response', ( r: Response ) => this.onResponse( r ) );
		page.on( 'pageerror', ( e ) => {
			const msg = `pageerror: ${ e.message } (${ page.url() })`;
			if ( ! isKnown( msg ) && ! this.ignore.some( ( re ) => re.test( msg ) ) ) {
				this.js.push( msg );
			}
		} );
		page.on( 'console', ( m: ConsoleMessage ) => this.onConsole( m, page ) );
	}

	private onResponse( r: Response ) {
		const type = r.request().resourceType();
		if ( ! [ 'document', 'xhr', 'fetch' ].includes( type ) || ! sameOrigin( r.url() ) ) {
			return;
		}
		if ( r.status() >= 300 && r.status() < 400 ) {
			return;
		}
		this.pending.push(
			r.text().then(
				( body ) => {
					for ( const e of findPhpErrors( body ) ) {
						if ( this.ignore.some( ( re ) => re.test( e ) ) ) {
							continue;
						}
						this.php.push( `${ e }  [${ r.request().method() } ${ r.url() }]` );
					}
				},
				() => undefined
			)
		);
	}

	private onConsole( m: ConsoleMessage, page: Page ) {
		if ( m.type() === 'warning' ) {
			const text = m.text();
			if ( text.startsWith( 'JQMIGRATE:' ) ) {
				if ( ! isKnown( text ) && ! this.ignore.some( ( re ) => re.test( text ) ) ) {
					this.migrate.push( `${ text } (${ m.location()?.url || page.url() })` );
				}
			}
			return;
		}
		if ( m.type() !== 'error' ) {
			return;
		}
		const loc = m.location()?.url || '';
		const text = m.text();
		// Errors raised by third-party scripts or failed third-party resources
		// (Google Maps without an API key, CDN fonts) are not plugin bugs.
		if ( loc && ! sameOrigin( loc ) ) {
			return;
		}
		if ( /Failed to load resource/.test( text ) && loc && ! sameOrigin( loc ) ) {
			return;
		}
		const msg = `console.error: ${ text } (${ loc || page.url() })`;
		if ( isKnown( msg ) || this.ignore.some( ( re ) => re.test( msg ) ) ) {
			return;
		}
		this.js.push( msg );
	}

	async settle() {
		await Promise.all( this.pending );
	}
}
