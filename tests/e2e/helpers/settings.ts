/**
 * Helpers for the WP Club Manager settings screen (Club Manager > Settings).
 */

import { Page, expect } from '@playwright/test';
import { choose } from './admin';

export const SETTINGS_TABS = [ 'general', 'clubs', 'players', 'staff', 'matches', 'standings' ] as const;

export async function gotoSettings( page: Page, tab: string ) {
	await page.goto( `/wp-admin/admin.php?page=wpcm-settings&tab=${ tab }` );
	await expect( page.locator( 'form#mainform' ) ).toBeVisible();
}

/** Click "Save changes" on the current tab and wait for the saved notice. */
export async function saveSettings( page: Page ) {
	await Promise.all( [
		page.waitForLoadState( 'domcontentloaded' ),
		page.locator( 'form#mainform [name="save"]' ).click(),
	] );
	await expect( page.getByText( 'Your settings have been saved.' ) ).toBeVisible();
}

export type SettingValue = string | boolean | string[];

/** Current value of a settings field, as the form shows it. */
export async function readSetting( page: Page, name: string ): Promise<SettingValue> {
	const field = page.locator( `form#mainform [name="${ name }"]` );
	const count = await field.count();
	if ( count === 0 ) {
		throw new Error( `No settings field named ${ name }` );
	}
	const first = field.first();
	const tag = await first.evaluate( ( el ) => el.tagName.toLowerCase() );
	const type = ( await first.getAttribute( 'type' ) ) || '';
	if ( tag === 'select' ) {
		const values = await first.evaluate( ( el: HTMLSelectElement ) => Array.from( el.selectedOptions ).map( ( o ) => o.value ) );
		return ( await first.evaluate( ( el: HTMLSelectElement ) => el.multiple ) ) ? values : values[ 0 ] ?? '';
	}
	if ( type === 'checkbox' ) {
		return first.isChecked();
	}
	if ( type === 'radio' ) {
		for ( let i = 0; i < count; i++ ) {
			if ( await field.nth( i ).isChecked() ) {
				return ( await field.nth( i ).getAttribute( 'value' ) ) || '';
			}
		}
		return '';
	}
	return first.inputValue();
}

/** Set a settings field on the current tab (does not save). */
export async function writeSetting( page: Page, name: string, value: SettingValue ) {
	const field = page.locator( `form#mainform [name="${ name }"]` );
	const first = field.first();
	const tag = await first.evaluate( ( el ) => el.tagName.toLowerCase() );
	const type = ( await first.getAttribute( 'type' ) ) || '';
	if ( tag === 'select' ) {
		const id = await first.getAttribute( 'id' );
		await choose( page, id ? `#${ id }` : `form#mainform select[name="${ name }"]`, value as any );
	} else if ( type === 'checkbox' || type === 'radio' ) {
		const box = type === 'radio' ? page.locator( `form#mainform [name="${ name }"][value="${ value }"]` ) : first;
		const checked = type === 'radio' ? true : !! value;
		if ( await box.isVisible() ) {
			await box.setChecked( checked );
		} else {
			await box.evaluate( ( el: HTMLInputElement, c ) => {
				el.checked = c;
			}, checked );
		}
	} else if ( await first.isVisible() ) {
		await first.fill( String( value ) );
	} else {
		// Fields for another provider or option stay hidden until it is chosen.
		await first.evaluate( ( el: HTMLInputElement, v ) => {
			el.value = v;
		}, String( value ) );
	}
}

/**
 * Change settings on a tab through the UI and save. Returns the previous
 * values so a test can restore them with the same function.
 */
export async function setSettings( page: Page, tab: string, values: Record<string, SettingValue> ): Promise<Record<string, SettingValue>> {
	await gotoSettings( page, tab );
	const previous: Record<string, SettingValue> = {};
	for ( const name of Object.keys( values ) ) {
		previous[ name ] = await readSetting( page, name );
	}
	for ( const [ name, value ] of Object.entries( values ) ) {
		await writeSetting( page, name, value );
	}
	await saveSettings( page );
	return previous;
}
