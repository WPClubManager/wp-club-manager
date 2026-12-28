/**
 * Blocks: every WPCM block is inserted in the block editor, previewed
 * through ServerSideRender without "This block has encountered an error",
 * saved, and checked on the front end. Uses the shared dataset.
 */

import { test, expect } from './helpers/fixtures';
import { postIdFromUrl, visit } from './helpers/admin';
import { ensureDataset, Dataset } from './helpers/dataset';
import { Frame, Page } from '@playwright/test';

let ds: Dataset;

test.beforeAll( async ( {}, testInfo ) => {
	testInfo.setTimeout( 900_000 );
	ds = await ensureDataset();
} );

type BlockCase = { name: string; title: string; attributes: () => Record<string, string>; expect: () => string[] };

const BLOCKS: BlockCase[] = [
	{ name: 'wpcm/match-list', title: 'Match List', attributes: () => ( { season: String( ds.season ), title: 'Block matches' } ), expect: () => [ ds.names.away, ds.names.third ] },
	{ name: 'wpcm/player-list', title: 'Player List', attributes: () => ( { id: String( ds.roster ), title: 'Block players' } ), expect: () => [ ds.names.striker, ds.names.keeper ] },
	{ name: 'wpcm/player-gallery', title: 'Player Gallery', attributes: () => ( { id: String( ds.roster ), title: 'Block gallery' } ), expect: () => [ ds.names.striker ] },
	{ name: 'wpcm/staff-list', title: 'Staff List', attributes: () => ( { id: String( ds.roster ), title: 'Block staff' } ), expect: () => [ ds.names.staff ] },
	{ name: 'wpcm/league-table', title: 'League Table', attributes: () => ( { id: String( ds.table ), title: 'Block table' } ), expect: () => [ ds.names.home, ds.names.third ] },
	{ name: 'wpcm/map-venue', title: 'Venue Map', attributes: () => ( { id: String( ds.venue ), title: 'Block map' } ), expect: () => [ 'Block map' ] },
	{ name: 'wpcm/match-opponents', title: 'Match Opponents', attributes: () => ( { id: String( ds.away ), title: 'Block opponents' } ), expect: () => [ ds.names.away ] },
];

/** The editor canvas: an iframe on recent WordPress, the page itself otherwise. */
async function canvas( page: Page ): Promise<Page | Frame> {
	const iframe = page.frame( { name: 'editor-canvas' } );
	return iframe || page;
}

async function openEditor( page: Page ) {
	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction( () => ( window as any ).wp?.data?.select( 'core/block-editor' ) && ( window as any ).wp?.blocks?.getBlockTypes().length > 0 );
	// Close the welcome guide if it shows.
	await page.evaluate( () => {
		const wp = ( window as any ).wp;
		wp.data.dispatch( 'core/preferences' )?.set( 'core/edit-post', 'welcomeGuide', false );
	} );
}

async function insertBlock( page: Page, name: string, attributes: Record<string, string> ) {
	await page.evaluate(
		( [ n, a ] ) => {
			const wp = ( window as any ).wp;
			wp.data.dispatch( 'core/block-editor' ).insertBlocks( wp.blocks.createBlock( n, a ) );
		},
		[ name, attributes ] as const
	);
}

async function savePage( page: Page, rest: any ): Promise<number> {
	await page.evaluate( () => {
		const wp = ( window as any ).wp;
		wp.data.dispatch( 'core/editor' ).editPost( { title: `Blocks ${ Date.now() }`, status: 'publish' } );
		return wp.data.dispatch( 'core/editor' ).savePost();
	} );
	await page.waitForFunction( () => {
		const sel = ( window as any ).wp.data.select( 'core/editor' );
		return ! sel.isSavingPost() && sel.getCurrentPostId() && sel.getEditedPostAttribute( 'status' ) === 'publish' && ! sel.isEditedPostDirty();
	} );
	const id = await page.evaluate( () => ( window as any ).wp.data.select( 'core/editor' ).getCurrentPostId() );
	rest.track( 'post', 'pages', id );
	return id;
}

test.describe( 'Blocks', () => {
	test( 'every WPCM block is registered in the editor', async ( { page } ) => {
		await openEditor( page );
		const names: string[] = await page.evaluate( () => ( window as any ).wp.blocks.getBlockTypes().map( ( b: any ) => b.name ) );
		for ( const b of BLOCKS ) {
			expect( names, b.name ).toContain( b.name );
		}
	} );

	test( 'the block editor loads without the deprecated block_categories notice', async ( { page } ) => {
		const res = await page.goto( '/wp-admin/post-new.php?post_type=page' );
		expect( await res!.text() ).not.toContain( 'Hook block_categories is' );
	} );

	test( 'a block can be found and inserted with the block inserter', async ( { page, rest } ) => {
		// Edit a page that has content: a new empty page opens the "Choose a pattern" modal, which covers the inserter.
		const existing = await rest.createPage( `Inserter ${ Date.now() }`, '<!-- wp:paragraph --><p>Start</p><!-- /wp:paragraph -->' );
		await page.goto( `/wp-admin/post.php?post=${ existing.id }&action=edit` );
		await page.waitForFunction( () => ( window as any ).wp?.data?.select( 'core/block-editor' ) && ( window as any ).wp?.blocks?.getBlockTypes().length > 0 );
		await page.evaluate( () => ( window as any ).wp.data.dispatch( 'core/preferences' )?.set( 'core/edit-post', 'welcomeGuide', false ) );
		const guide = page.getByRole( 'dialog', { name: /Welcome to the/i } );
		if ( await guide.isVisible() ) {
			await guide.getByRole( 'button', { name: /Close/i } ).first().click();
		}
		await page.getByRole( 'button', { name: /Toggle block inserter|Block Inserter|Add block/i } ).first().click();
		await page.getByRole( 'searchbox', { name: /Search/i } ).fill( 'League Table' );
		await page.getByRole( 'option', { name: /League Table/ } ).first().click();
		const c = await canvas( page );
		await expect( c.locator( '[data-type="wpcm/league-table"]' ) ).toHaveCount( 1 );
		await expect( c.locator( '[data-type="wpcm/league-table"]' ) ).not.toContainText( 'This block has encountered an error' );
	} );

	for ( const b of BLOCKS ) {
		test( `${ b.title } block previews in the editor and renders on the page`, async ( { page, rest } ) => {
			await openEditor( page );
			await insertBlock( page, b.name, b.attributes() );
			const c = await canvas( page );
			const block = c.locator( `[data-type="${ b.name }"]` );
			await expect( block ).toHaveCount( 1 );
			// ServerSideRender shows a spinner, then the shortcode output.
			for ( const text of b.expect() ) {
				await expect( block, `${ b.name } preview` ).toContainText( text, { timeout: 20_000 } );
			}
			await expect( c.locator( '.block-editor-warning' ) ).toHaveCount( 0 );
			await expect( block ).not.toContainText( 'This block has encountered an error' );
			await expect( block ).not.toContainText( 'Error loading block' );

			const id = await savePage( page, rest );
			const saved = await rest.get( `wp/v2/pages/${ id }` );
			await visit( page, saved.link );
			for ( const text of b.expect() ) {
				await expect( page.locator( 'body' ), `${ b.name } front end` ).toContainText( text );
			}
			void postIdFromUrl;
		} );
	}
} );
