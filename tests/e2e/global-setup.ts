/**
 * Global E2E setup.
 *
 * Logs in once through wp-login.php and saves the admin session to
 * AUTH_FILE, which playwright.config.ts uses as the default storage state
 * and the REST helper uses for fixtures. Shared front-end fixtures are built
 * by helpers/dataset.ts the first time a spec asks for them.
 */

import { chromium } from '@playwright/test';
import * as fs from 'fs';
import * as path from 'path';
import { ADMIN_PASS, ADMIN_USER, AUTH_FILE, BASE_URL, STATE_FILE } from './helpers/env';

export default async function globalSetup() {
	fs.mkdirSync( path.dirname( AUTH_FILE ), { recursive: true } );
	if ( fs.existsSync( STATE_FILE ) ) {
		fs.unlinkSync( STATE_FILE );
	}

	const browser = await chromium.launch();
	const context = await browser.newContext( { baseURL: BASE_URL } );
	const page = await context.newPage();

	// Retry: a submit that lands while the login page is still loading is lost.
	for ( let attempt = 1; ; attempt++ ) {
		try {
			await page.goto( '/wp-login.php', { waitUntil: 'load' } );
			await page.fill( '#user_login', ADMIN_USER );
			await page.fill( '#user_pass', ADMIN_PASS );
			await Promise.all( [ page.waitForURL( /\/wp-admin\/?/, { timeout: 30_000 } ), page.click( '#wp-submit' ) ] );
			break;
		} catch ( e ) {
			if ( attempt >= 3 ) {
				throw e;
			}
		}
	}

	await context.storageState( { path: AUTH_FILE } );
	await browser.close();
}
