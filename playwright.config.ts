import { defineConfig, devices } from '@playwright/test';
import { AUTH_FILE, BASE_URL } from './tests/e2e/helpers/env';

export default defineConfig( {
	testDir: './tests/e2e',
	// Specs share one WordPress install and some change plugin settings, so
	// they run one at a time.
	fullyParallel: false,
	workers: 1,
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 1 : 0,
	timeout: 120_000,
	expect: { timeout: 10_000 },
	reporter: process.env.CI ? 'github' : 'list',

	use: {
		baseURL: BASE_URL,
		// Logged in as admin by default; front-end specs opt out with LOGGED_OUT.
		storageState: AUTH_FILE,
		trace: 'on-first-retry',
		screenshot: 'only-on-failure',
		actionTimeout: 15_000,
		navigationTimeout: 30_000,
	},

	projects: [
		{
			name: 'chromium',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
	],

	globalSetup: './tests/e2e/global-setup.ts',
	globalTeardown: './tests/e2e/global-teardown.ts',
} );
