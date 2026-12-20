/**
 * Helpers for driving the classic wp-admin edit screens WPCM uses.
 */

import { Page, Locator, expect } from '@playwright/test';

/** Extract ?post=ID from an edit screen URL. */
export function postIdFromUrl( url: string ): number {
	const m = url.match( /[?&]post=(\d+)/ );
	if ( ! m ) {
		throw new Error( `No post ID in URL ${ url }` );
	}
	return Number( m[ 1 ] );
}

export async function newPost( page: Page, postType: string ) {
	await page.goto( `/wp-admin/post-new.php?post_type=${ postType }` );
	await expect( page.locator( 'form#post' ) ).toBeVisible();
}

export async function editPost( page: Page, id: number ) {
	await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
	await expect( page.locator( 'form#post' ) ).toBeVisible();
}

/**
 * Click Publish / Update and wait for the edit screen to reload with the
 * "updated" notice. Returns the post ID.
 */
export async function publish( page: Page ): Promise<number> {
	await submitPostForm( page, '#publish' );
	await expect( page.locator( '#message.updated, #message.notice-success' ) ).toBeVisible();
	return postIdFromUrl( page.url() );
}

/** Save as draft (classic editor). */
export async function saveDraft( page: Page ): Promise<number> {
	await submitPostForm( page, '#save-post' );
	return postIdFromUrl( page.url() );
}

/**
 * Click a submit button of the classic edit form. WordPress ignores clicks
 * while an autosave is running (it adds a `disabled` class, not the
 * attribute), which happens right after the title of a new post loses
 * focus, so wait for that and retry once if the click was swallowed.
 */
async function submitPostForm( page: Page, selector: string ) {
	const button = page.locator( selector );
	for ( let attempt = 0; attempt < 3; attempt++ ) {
		await expect( button ).toBeEnabled();
		await expect( button ).not.toHaveClass( /\bdisabled\b/ );
		await expect( page.locator( '#submitpost .spinner.is-active' ) ).toHaveCount( 0 );
		const navigated = page
			.waitForURL( /post\.php\?post=\d+&action=edit&message=\d+/, { waitUntil: 'domcontentloaded', timeout: 15_000 } )
			.then( () => true, () => false );
		await button.click();
		if ( await navigated ) {
			return;
		}
	}
	throw new Error( `Clicking ${ selector } did not save the post` );
}

/**
 * Select an option in a <select>, including ones hidden behind Chosen.
 * The form submits the underlying select, so setting it directly is what a
 * user's Chosen interaction ends up doing.
 */
export async function choose( page: Page, selector: string, value: string | string[] | number ) {
	const values = Array.isArray( value ) ? value : [ String( value ) ];
	await page.locator( selector ).selectOption( values, { force: true } );
	await page.locator( selector ).evaluate( ( el ) => {
		const $ = ( window as any ).jQuery;
		if ( $ ) {
			$( el ).trigger( 'chosen:updated' ).trigger( 'change' );
		}
	} );
}

/** Value(s) currently selected in a <select>. */
export async function selectedValues( locator: Locator ): Promise<string[]> {
	return locator.evaluate( ( el: HTMLSelectElement ) => Array.from( el.selectedOptions ).map( ( o ) => o.value ) );
}

/** Fill a classic editor (TinyMCE + textarea) content field. */
export async function setEditorContent( page: Page, editorId: string, html: string ) {
	await page.evaluate(
		( { id, content } ) => {
			const w = window as any;
			const ed = w.tinymce && w.tinymce.get( id );
			if ( ed && ! ed.isHidden() ) {
				ed.setContent( content );
				ed.save();
			}
			const ta = document.getElementById( id ) as HTMLTextAreaElement | null;
			if ( ta ) {
				ta.value = content;
			}
		},
		{ id: editorId, content: html }
	);
}

/** Visit an admin list screen. */
export async function listScreen( page: Page, postType: string, query = '' ) {
	await page.goto( `/wp-admin/edit.php?post_type=${ postType }${ query ? '&' + query : '' }` );
	await expect( page.locator( 'table.wp-list-table' ) ).toBeVisible();
}

/** Row of a list table for a given post ID. */
export function row( page: Page, id: number ): Locator {
	return page.locator( `tr#post-${ id }` );
}

/** Read a cell's text from a list table row by column key (e.g. 'score'). */
export async function cell( page: Page, id: number, column: string ): Promise<string> {
	return ( await row( page, id ).locator( `td.column-${ column }` ).innerText() ).trim();
}

/**
 * Open a front-end URL and expect a 200. Waits for DOMContentLoaded only:
 * venue maps pull in third-party scripts that can delay the load event.
 */
export async function visit( page: Page, url: string ) {
	const res = await page.goto( url, { waitUntil: 'domcontentloaded' } );
	expect( res?.status(), `HTTP status of ${ url }` ).toBe( 200 );
	return res;
}
