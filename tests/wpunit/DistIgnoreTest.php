<?php
/**
 * Tests for .distignore to prevent accidental exclusion of shipped assets.
 */

class DistIgnoreTest extends WPCMTestCase {

	/**
	 * The parsed lines from .distignore (comments and blanks stripped).
	 *
	 * @var string[]
	 */
	private $patterns;

	public function _setUp() {
		parent::_setUp();

		$distignore_path = dirname( __DIR__, 2 ) . '/.distignore';
		$this->assertFileExists( $distignore_path, '.distignore must exist' );

		$lines = file( $distignore_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		$this->assertIsArray( $lines, '.distignore could not be read' );
		$this->patterns = array_filter(
			$lines,
			function ( $line ) {
				return '' !== trim( $line ) && '#' !== $line[0];
			}
		);
	}

	/**
	 * Vendor JS assets must not be excluded by .distignore.
	 *
	 * The "vendor" pattern in .distignore is intended to exclude the
	 * top-level Composer vendor/ directory. If it is not anchored with
	 * a leading slash, rsync will also exclude assets/js/vendor/ which
	 * ships required libraries (Chosen, Timepicker, etc.).
	 *
	 * @see https://github.com/WPClubManager/wp-club-manager/issues/104
	 */
	public function test_vendor_pattern_is_anchored_to_root() {
		$found = false;

		foreach ( $this->patterns as $pattern ) {
			$trimmed = trim( $pattern );

			// Skip anything that isn't about the word "vendor".
			if ( false === strpos( $trimmed, 'vendor' ) ) {
				continue;
			}

			$found = true;

			// An unanchored "vendor" (no leading slash) would match
			// assets/js/vendor/ and break the build.
			$this->assertStringStartsWith(
				'/',
				$trimmed,
				sprintf(
					'.distignore pattern "%s" is not anchored — it will exclude assets/js/vendor/. Use "/%s" instead.',
					$trimmed,
					ltrim( $trimmed, '/' )
				)
			);
		}

		$this->assertTrue( $found, '.distignore must contain at least one vendor exclusion pattern.' );
	}

	/**
	 * Development-only files must not ship to WordPress.org.
	 */
	public function test_development_files_are_excluded() {
		foreach ( array( 'CLAUDE.md', 'README.md', 'tests', 'phpstan-baseline.neon' ) as $file ) {
			$this->assertContains( $file, array_map( 'trim', $this->patterns ), $file . ' must be in .distignore' );
		}
	}

	/**
	 * CLAUDE.md must also stay out of the "grunt build" zip, which has its own
	 * file list, and out of git archives.
	 */
	public function test_claude_md_is_excluded_from_zip_and_git_archive() {
		$plugin_dir = dirname( __DIR__, 2 );

		$gruntfile = file_get_contents( $plugin_dir . '/Gruntfile.js' );
		$this->assertSame( 1, preg_match( '/copy:\s*\{.*?src:\s*\[(.*?)\]/s', $gruntfile, $matches ), 'copy.main.src not found in Gruntfile.js' );
		$this->assertStringContainsString( "'!CLAUDE.md'", $matches[1], 'CLAUDE.md must be excluded in copy.main.src' );

		$attributes = array_map( 'trim', file( $plugin_dir . '/.gitattributes' ) );
		$this->assertContains( 'CLAUDE.md export-ignore', $attributes, 'CLAUDE.md must be export-ignore in .gitattributes' );
	}

	/**
	 * CLAUDE.md must only name plugin functions that exist.
	 */
	public function test_functions_named_in_claude_md_exist() {
		$guide = file_get_contents( dirname( __DIR__, 2 ) . '/CLAUDE.md' );
		preg_match_all( '/`((?:wpcm|is)_\w+)\(\)`/', $guide, $matches );

		$this->assertNotEmpty( $matches[1], 'No function names found in CLAUDE.md' );
		foreach ( array_unique( $matches[1] ) as $function ) {
			$this->assertTrue( function_exists( $function ), $function . '() is named in CLAUDE.md but does not exist' );
		}
	}

	/**
	 * All four vendor JS files referenced by the admin scripts must exist.
	 */
	public function test_required_vendor_js_files_exist() {
		$plugin_dir = dirname( __DIR__, 2 );

		$required_files = array(
			'assets/js/vendor/jquery-chosen/chosen.jquery.min.js',
			'assets/js/vendor/jquery-chosen/chosen.order.jquery.min.js',
			'assets/js/vendor/jquery-chosen/ajax-chosen.jquery.min.js',
			'assets/js/vendor/jquery.timepicker.min.js',
		);

		foreach ( $required_files as $file ) {
			$this->assertFileExists(
				$plugin_dir . '/' . $file,
				sprintf( 'Required vendor JS file missing: %s', $file )
			);
		}
	}
}
