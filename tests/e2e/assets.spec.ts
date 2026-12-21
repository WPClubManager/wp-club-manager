/**
 * Built assets: production (SCRIPT_DEBUG off) loads the .min.js files, so they
 * must carry the same behaviour as their sources. wp-env sets SCRIPT_DEBUG on,
 * which hides a stale minified file from every other E2E test.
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
	test( 'the admin meta box script is served in both builds', async ( { page } ) => {
		const urls = await scriptUrls( page, '/wp-admin/post-new.php?post_type=wpcm_table', 'wpclubmanager_admin_meta_boxes' );
		for ( const url of [ urls.source, urls.minified ] ) {
			const res = await page.request.get( url );
			expect( res.status(), url ).toBe( 200 );
			expect( res.headers()[ 'content-type' ], url ).toContain( 'javascript' );
		}
	} );

	// BUG: meta-boxes.min.js is stale, so the bulk add fix (#74) is not live in production, see findings/e2e.md
	test.fixme( 'the minified meta box script includes the bulk add fix from its source', async ( { page } ) => {
		const urls = await scriptUrls( page, '/wp-admin/post-new.php?post_type=wpcm_table', 'wpclubmanager_admin_meta_boxes' );
		const source = await ( await page.request.get( urls.source ) ).text();
		const minified = await ( await page.request.get( urls.minified ) ).text();
		// The source adds every selected club, player and staff member.
		const selectors = [ '#id option:selected', '.player-id option:selected', '.staff-id option:selected' ];
		for ( const sel of selectors ) {
			expect( source, `source ${ sel }` ).toContain( `jQuery('${ sel }').each(` );
			expect( minified, `minified ${ sel }` ).toContain( `jQuery("${ sel }").each(` );
		}
	} );
} );
