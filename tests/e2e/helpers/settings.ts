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

export type Field = { name: string; kind: 'text' | 'number' | 'checkbox' | 'radio' | 'select' | 'multiselect' | 'textarea' | 'color'; options: string[] };

/** Every editable field on the current settings tab. */
export async function settingsFields( page: Page ): Promise<Field[]> {
	const raw = await page.locator( 'form#mainform' ).evaluate( ( form ) => {
		const out: Array<{ name: string; kind: string; options: string[] }> = [];
		const seen = new Set<string>();
		for ( const el of Array.from( form.querySelectorAll( 'input[name], select[name], textarea[name]' ) ) as any[] ) {
			const name: string = el.name;
			if ( seen.has( name ) || el.disabled ) {
				continue;
			}
			const tag = el.tagName.toLowerCase();
			const type = ( el.getAttribute( 'type' ) || 'text' ).toLowerCase();
			if ( tag === 'input' && [ 'hidden', 'submit', 'button', 'file', 'password' ].includes( type ) ) {
				continue;
			}
			seen.add( name );
			if ( tag === 'select' ) {
				out.push( { name, kind: el.multiple ? 'multiselect' : 'select', options: Array.from( el.options ).map( ( o: any ) => o.value ) } );
			} else if ( tag === 'textarea' ) {
				out.push( { name, kind: 'textarea', options: [] } );
			} else if ( type === 'radio' ) {
				const options = Array.from( form.querySelectorAll( `input[type=radio]` ) as any[] ).filter( ( r ) => r.name === name ).map( ( r ) => r.value );
				out.push( { name, kind: 'radio', options } );
			} else if ( type === 'checkbox' ) {
				out.push( { name, kind: 'checkbox', options: [] } );
			} else if ( type === 'number' ) {
				out.push( { name, kind: 'number', options: [] } );
			} else if ( el.classList.contains( 'colorpick' ) ) {
				out.push( { name, kind: 'color', options: [] } );
			} else {
				out.push( { name, kind: 'text', options: [] } );
			}
		}
		return out;
	} );
	return raw as Field[];
}


export type SettingsSnapshot = Record<string, Record<string, SettingValue>>;

/** Read every field of every settings tab (for tests that change many settings). */
export async function snapshotSettings( page: Page ): Promise<SettingsSnapshot> {
	const snap: SettingsSnapshot = {};
	for ( const tab of SETTINGS_TABS ) {
		await gotoSettings( page, tab );
		snap[ tab ] = {};
		for ( const f of await settingsFields( page ) ) {
			snap[ tab ][ f.name ] = await readSetting( page, f.name );
		}
	}
	return snap;
}

/** Write back a snapshot, saving only tabs where something differs. */
export async function restoreSettings( page: Page, snap: SettingsSnapshot ) {
	const norm = ( v: SettingValue ) => JSON.stringify( Array.isArray( v ) ? [ ...v ].sort() : v );
	for ( const tab of SETTINGS_TABS ) {
		await gotoSettings( page, tab );
		let dirty = false;
		for ( const [ name, value ] of Object.entries( snap[ tab ] ) ) {
			if ( ! ( await page.locator( `form#mainform [name="${ name }"]` ).count() ) ) {
				continue;
			}
			if ( norm( await readSetting( page, name ) ) !== norm( value ) ) {
				await writeSetting( page, name, value );
				dirty = true;
			}
		}
		if ( dirty ) {
			await saveSettings( page );
		}
	}
}
