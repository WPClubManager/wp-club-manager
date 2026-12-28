/**
 * Built assets: wp-env runs with SCRIPT_DEBUG on, so WordPress serves the
 * source .js files. This suite checks that both source and minified variants
 * are reachable (not 404). Freshness of .min.js files is enforced by the
 * minify-check CI workflow.
 */

import { test, expect } from './helpers/fixtures';

/** Source and minified URLs of a registered admin script, read from an admin screen. */
async function scriptUrls( page: any, screen: string, handle: string ) {
	await page.goto( screen );
	const src: string = await page.locator( `script#${ handle }-js` ).getAttribute( 'src' );
	const base = src.replace( /\?.*$/, '' ).replace( /(\.min)?\.js$/, '' );
	return { source: `${ base }.js`, minified: `${ base }.min.js` };
}

test.describe( 'Built assets', () => {
	test( 'jQuery Migrate is the unminified build, which logs the warnings the guard checks', async ( { page } ) => {
		await page.goto( '/wp-admin/post-new.php?post_type=wpcm_table' );
		// With SCRIPT_DEBUG on, core loads scripts individually instead of through load-scripts.php.
		await expect( page.locator( 'script#jquery-migrate-js' ) ).toHaveAttribute( 'src', /\/jquery-migrate\.js(\?|$)/ );
	} );

	test( 'the admin meta box script is served in both builds', async ( { page } ) => {
		const urls = await scriptUrls( page, '/wp-admin/post-new.php?post_type=wpcm_table', 'wpclubmanager_admin_meta_boxes' );
		for ( const url of [ urls.source, urls.minified ] ) {
			const res = await page.request.get( url );
			expect( res.status(), url ).toBe( 200 );
			expect( res.headers()[ 'content-type' ], url ).toContain( 'javascript' );
		}
	} );
} );
