/**
 * Settings: every field on every settings tab is changed, saved and read back
 * after a reload, then the original values are restored.
 *
 * Mode, sport and default club change what the other tabs contain, so they
 * are covered by their own tests (and by player-mode.spec.ts).
 */

import { test, expect } from './helpers/fixtures';
import { gotoSettings, readSetting, saveSettings, setSettings, SETTINGS_TABS, SettingValue, writeSetting } from './helpers/settings';
import { Page } from '@playwright/test';

const SKIP = new Set( [ 'wpcm_mode', 'wpcm_sport', 'wpcm_default_club' ] );

type Field = { name: string; kind: 'text' | 'number' | 'checkbox' | 'radio' | 'select' | 'multiselect' | 'textarea' | 'color'; options: string[] };

/** Every editable field on the current settings tab. */
async function fieldsOnTab( page: Page ): Promise<Field[]> {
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
	return ( raw as Field[] ).filter( ( f ) => ! SKIP.has( f.name ) );
}

/** A valid value for the field that differs from the current one. */
function changed( field: Field, current: SettingValue ): SettingValue | undefined {
	switch ( field.kind ) {
		case 'checkbox':
			return ! current;
		case 'radio':
		case 'select': {
			const other = field.options.find( ( o ) => o !== current && o !== '' );
			return other;
		}
		case 'multiselect': {
			const cur = current as string[];
			const other = field.options.find( ( o ) => ! cur.includes( o ) && o !== '' );
			return other ? [ ...cur, other ] : undefined;
		}
		case 'number':
			return String( ( Number( current ) || 0 ) + 1 );
		case 'color':
			return current === '#123456' ? '#654321' : '#123456';
		default:
			return `${ current }E2E`;
	}
}

for ( const tab of SETTINGS_TABS ) {
	test( `every field on the ${ tab } settings tab saves and persists`, async ( { page } ) => {
		test.setTimeout( 300_000 );
		await gotoSettings( page, tab );
		const fields = await fieldsOnTab( page );
		expect( fields.length, `fields on ${ tab }` ).toBeGreaterThan( 0 );

		const original: Record<string, SettingValue> = {};
		const target: Record<string, SettingValue> = {};
		for ( const f of fields ) {
			original[ f.name ] = await readSetting( page, f.name );
			const value = changed( f, original[ f.name ] );
			if ( value !== undefined ) {
				target[ f.name ] = value;
			}
		}

		try {
			for ( const [ name, value ] of Object.entries( target ) ) {
				await writeSetting( page, name, value );
			}
			await saveSettings( page );
			await gotoSettings( page, tab );
			const mismatches: string[] = [];
			for ( const [ name, value ] of Object.entries( target ) ) {
				const saved = await readSetting( page, name );
				// Multi-selects come back in option order, not selection order.
				const norm = ( v: SettingValue ) => JSON.stringify( Array.isArray( v ) ? [ ...v ].sort() : v );
				if ( norm( saved ) !== norm( value ) ) {
					mismatches.push( `${ name }: saved ${ JSON.stringify( saved ) }, expected ${ JSON.stringify( value ) }` );
				}
			}
			expect( mismatches, `${ tab } fields that did not persist` ).toEqual( [] );
		} finally {
			await gotoSettings( page, tab );
			for ( const [ name, value ] of Object.entries( original ) ) {
				if ( name in target ) {
					await writeSetting( page, name, value );
				}
			}
			await saveSettings( page );
		}

		// The restore round trip leaves the original values.
		await gotoSettings( page, tab );
		for ( const name of Object.keys( target ) ) {
			const sorted = ( v: SettingValue ) => ( Array.isArray( v ) ? [ ...v ].sort() : v );
			expect( sorted( await readSetting( page, name ) ), `${ name } restored` ).toEqual( sorted( original[ name ] ) );
		}
	} );
}

test( 'the settings tabs and the tools tab load', async ( { page } ) => {
	for ( const tab of [ ...SETTINGS_TABS, 'tools' ] ) {
		await page.goto( `/wp-admin/admin.php?page=wpcm-settings&tab=${ tab }` );
		await expect( page.locator( '.nav-tab-active' ) ).toBeVisible();
	}
} );

// BUG: Settings fields lose a value of 0, see findings/e2e.md
test.fixme( 'a points value of 0 is kept', async ( { page } ) => {
	const previous = await setSettings( page, 'standings', { wpcm_standings_draw_points: '0' } );
	try {
		await gotoSettings( page, 'standings' );
		expect( await readSetting( page, 'wpcm_standings_draw_points' ) ).toBe( '0' );
	} finally {
		await setSettings( page, 'standings', previous );
	}
} );
