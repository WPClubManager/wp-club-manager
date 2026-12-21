/**
 * Playwright test object used by every WPCM spec.
 *
 * - `rest`: REST client authenticated as admin; everything it creates (or is
 *   told to track) is deleted after the test.
 * - `guard` (auto): fails the test on PHP errors in any same-origin response
 *   and on JS errors in the browser console. See helpers/guards.ts.
 */

import { test as base, expect } from '@playwright/test';
import { Rest } from './rest';
import { ErrorGuard } from './guards';

type Fixtures = {
	rest: Rest;
	guard: ErrorGuard;
};

export const test = base.extend<Fixtures>( {
	rest: async ( {}, use ) => {
		const rest = await Rest.create();
		await use( rest );
		await rest.cleanup();
		await rest.dispose();
	},

	guard: [
		async ( { page }, use ) => {
			const guard = new ErrorGuard();
			guard.attach( page );
			await use( guard );
			await guard.settle();
			const problems = [
				...guard.php.map( ( e ) => `PHP ${ e }` ),
				...guard.js,
				...guard.migrate.map( ( e ) => `MIGRATE ${ e }` ),
			];
			expect( problems, 'PHP, JS, or jQuery Migrate errors were raised while the test ran' ).toEqual( [] );
		},
		{ auto: true },
	],
} );

export { expect };
