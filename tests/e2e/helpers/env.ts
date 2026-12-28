/**
 * Environment constants shared by every E2E helper and spec.
 *
 * Everything is driven by WP_BASE_URL so the suite runs unchanged against
 * wp-env in CI (http://localhost:8889) or any other local WordPress install.
 */

import * as path from 'path';

export const BASE_URL = ( process.env.WP_BASE_URL || 'http://localhost:8889' ).replace( /\/$/, '' );
export const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
export const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'password';

/** Saved admin session (cookies), written by global-setup.ts. */
export const AUTH_FILE = path.join( __dirname, '..', '.auth', 'admin.json' );

/** Shared fixture IDs, written by global-setup.ts. */
export const STATE_FILE = path.join( __dirname, '..', '.test-state.json' );

/** Sample CSV files shipped with the plugin, used by the importer tests. */
export const DUMMY_DATA_DIR = path.join( __dirname, '..', '..', '..', 'dummy-data' );

/** A storage state with no cookies: use for logged-out front-end tests. */
export const LOGGED_OUT = { cookies: [], origins: [] };

/**
 * Short unique suffix so names created by one run never collide with
 * leftovers from another run.
 */
export function uid(): string {
	return Math.random().toString( 36 ).slice( 2, 8 );
}

/** Today's date as YYYY-MM-DD in local time. */
export function isoDate( offsetDays = 0 ): string {
	const d = new Date();
	d.setDate( d.getDate() + offsetDays );
	const pad = ( n: number ) => String( n ).padStart( 2, '0' );
	return `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) }`;
}
