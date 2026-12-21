/**
 * Minimal WordPress REST client for creating and cleaning up fixtures.
 *
 * Authenticates with the saved admin cookies (AUTH_FILE) plus a REST nonce
 * from admin-ajax.php?action=rest-nonce, so no Application Passwords are
 * needed. Every object created through it is tracked and removed by
 * cleanup(), which the `rest` fixture calls after each test.
 */

import { request, APIRequestContext } from '@playwright/test';
import * as fs from 'fs';
import { AUTH_FILE, BASE_URL } from './env';

export type Created = { kind: 'post' | 'term' | 'media'; route: string; id: number };

export class Rest {
	private created: Created[] = [];

	private constructor( public readonly ctx: APIRequestContext, private nonce: string ) {}

	static async create( storageState: string = AUTH_FILE ): Promise<Rest> {
		const ctx = await request.newContext( {
			baseURL: BASE_URL,
			storageState: fs.existsSync( storageState ) ? storageState : undefined,
		} );
		const res = await ctx.get( '/wp-admin/admin-ajax.php?action=rest-nonce' );
		const nonce = ( await res.text() ).trim();
		if ( ! res.ok() || ! /^[a-f0-9]{10}$/.test( nonce ) ) {
			throw new Error( `Could not get a REST nonce (status ${ res.status() }): is the admin session in ${ storageState } valid?` );
		}
		return new Rest( ctx, nonce );
	}

	private headers() {
		return { 'X-WP-Nonce': this.nonce };
	}

	async get( path: string ): Promise<any> {
		const res = await this.ctx.get( `/wp-json/${ path }`, { headers: this.headers() } );
		if ( ! res.ok() ) {
			throw new Error( `GET ${ path } failed: ${ res.status() } ${ await res.text() }` );
		}
		return res.json();
	}

	async post( path: string, data: object ): Promise<any> {
		const res = await this.ctx.post( `/wp-json/${ path }`, { headers: this.headers(), data } );
		if ( ! res.ok() ) {
			throw new Error( `POST ${ path } failed: ${ res.status() } ${ await res.text() }` );
		}
		return res.json();
	}

	async delete( path: string ): Promise<void> {
		await this.ctx.delete( `/wp-json/${ path }`, { headers: this.headers() } ).catch( () => undefined );
	}

	/** Create a post of any type (route = REST base, e.g. 'wpcm_club', 'pages'). */
	async createPost( route: string, data: Record<string, any> ): Promise<{ id: number; link: string; [ k: string ]: any }> {
		const post = await this.post( `wp/v2/${ route }`, { status: 'publish', ...data } );
		this.track( 'post', route, post.id );
		return post;
	}

	/** Create a page holding the given content (shortcode or block markup). */
	async createPage( title: string, content: string ) {
		return this.createPost( 'pages', { title, content } );
	}

	/** Create a taxonomy term (route = taxonomy, e.g. 'wpcm_season'). */
	async createTerm( route: string, data: Record<string, any> ): Promise<{ id: number; name: string; slug: string; link: string }> {
		const term = await this.post( `wp/v2/${ route }`, data );
		this.track( 'term', route, term.id );
		return term;
	}

	/** Upload an image to the media library. */
	async uploadMedia( filename: string, body: Buffer, mime = 'image/png' ): Promise<{ id: number; source_url: string }> {
		const res = await this.ctx.post( '/wp-json/wp/v2/media', {
			headers: {
				...this.headers(),
				'Content-Type': mime,
				'Content-Disposition': `attachment; filename="${ filename }"`,
			},
			data: body,
		} );
		if ( ! res.ok() ) {
			throw new Error( `Media upload failed: ${ res.status() } ${ await res.text() }` );
		}
		const media = await res.json();
		this.track( 'media', 'media', media.id );
		return media;
	}

	/** Register something created elsewhere (e.g. through the admin UI) for cleanup. */
	track( kind: Created[ 'kind' ], route: string, id: number ) {
		if ( id && ! this.created.some( ( c ) => c.route === route && c.id === id ) ) {
			this.created.push( { kind, route, id } );
		}
	}

	/** Everything tracked so far, oldest first (for the shared dataset's state file). */
	tracked(): Created[] {
		return [ ...this.created ];
	}

	/** Track a list saved by another process, e.g. the shared dataset. */
	adopt( list: Created[] ) {
		for ( const c of list ) {
			this.track( c.kind, c.route, c.id );
		}
	}

	/** Find posts of a type by search string (any status). */
	async findPosts( route: string, search: string ): Promise<any[]> {
		return this.get( `wp/v2/${ route }?search=${ encodeURIComponent( search ) }&status=any&per_page=100&context=edit` );
	}

	/** Find terms by exact name. */
	async findTerms( route: string, search: string ): Promise<any[]> {
		const terms = await this.get( `wp/v2/${ route }?search=${ encodeURIComponent( search ) }&per_page=100&hide_empty=false` );
		return terms;
	}

	/** Delete everything this client created, newest first. */
	async cleanup(): Promise<void> {
		for ( const c of this.created.reverse() ) {
			const extra = c.route === 'users' ? '&reassign=1' : '';
			// _fields=id: the delete response would otherwise render the
			// content again, and content that fatals would block the delete.
			await this.delete( `wp/v2/${ c.route }/${ c.id }?force=true${ extra }&_fields=id` );
		}
		this.created = [];
	}

	async dispose(): Promise<void> {
		await this.ctx.dispose();
	}
}

/** A 1x1 PNG, enough for featured images (badges, player photos). */
export const PNG_1PX = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
	'base64'
);
