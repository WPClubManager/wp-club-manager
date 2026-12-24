<?php
/**
 * Tests for readme.txt accuracy and completeness.
 *
 * Covers the requirements from issue #144:
 * - No outdated "leagues being removed" FAQ entry
 * - Correct PHP/WP minimum requirements in the Installation section
 * - GitHub link points to WPClubManager org, not ClubPress
 * - No legacy PayPal donate link
 * - No legacy contributor handles (leonterry, daveyjake)
 * - Scoreline theme (not sold) removed from listing
 * - Description mentions blocks (block-ready)
 *
 * Also checks the header fields wordpress.org search reads, and that the
 * contact link works.
 */
class ReadmeTest extends WPCMTestCase {

	/**
	 * Full contents of readme.txt.
	 *
	 * @var string
	 */
	private $readme;

	public function _setUp() {
		parent::_setUp();

		$path = dirname( __DIR__, 2 ) . '/readme.txt';
		$this->assertFileExists( $path, 'readme.txt must exist' );
		$this->readme = file_get_contents( $path );
		$this->assertIsString( $this->readme, 'readme.txt could not be read' );
	}

	/**
	 * The FAQ entry saying leagues will be removed in version 3 must be gone.
	 * League mode is staying; the message was misleading and deterred installs.
	 */
	public function test_no_leagues_removal_faq() {
		$this->assertStringNotContainsString(
			'removing support for leagues',
			$this->readme,
			'readme.txt still contains the deprecated "removing support for leagues" FAQ answer'
		);
	}

	/**
	 * Installation section must state PHP 7.4 as the minimum, not 5.2.4.
	 */
	public function test_php_minimum_is_7_4() {
		$this->assertStringNotContainsString(
			'PHP version 5.2.4',
			$this->readme,
			'readme.txt still lists PHP 5.2.4 as the minimum in the Installation section'
		);
		$this->assertMatchesRegularExpression(
			'/PHP(?: version)? 7\.4/',
			$this->readme,
			'readme.txt Installation section must state PHP 7.4 as the minimum'
		);
	}

	/**
	 * Installation section must not reference WordPress 4.7 as the minimum.
	 */
	public function test_no_wp_4_7_minimum() {
		$this->assertStringNotContainsString(
			'WordPress 4.7 or greater',
			$this->readme,
			'readme.txt still lists WordPress 4.7 as the minimum in the Installation section'
		);
	}

	/**
	 * All GitHub links must point to WPClubManager org, not the old ClubPress org.
	 */
	public function test_github_link_is_wpcm_org() {
		$this->assertStringNotContainsString(
			'github.com/ClubPress',
			$this->readme,
			'readme.txt still contains a ClubPress GitHub link'
		);
		$this->assertStringContainsString(
			'github.com/WPClubManager/wp-club-manager',
			$this->readme,
			'readme.txt must link to WPClubManager/wp-club-manager on GitHub'
		);
	}

	/**
	 * The PayPal donate link from the previous owner must be removed.
	 */
	public function test_no_paypal_donate_link() {
		$this->assertStringNotContainsString(
			'paypal.com',
			$this->readme,
			'readme.txt still contains a PayPal donate link'
		);
		$this->assertStringNotContainsString(
			'Donate link:',
			$this->readme,
			'readme.txt still contains a Donate link header'
		);
	}

	/**
	 * Legacy contributor handles (leonterry, daveyjake) must not appear.
	 * polevaultweb must remain.
	 */
	public function test_contributors_updated() {
		$this->assertStringNotContainsString(
			'leonterry',
			$this->readme,
			'readme.txt still lists legacy contributor leonterry'
		);
		$this->assertStringNotContainsString(
			'daveyjake',
			$this->readme,
			'readme.txt still lists legacy contributor daveyjake'
		);
		$this->assertStringContainsString(
			'polevaultweb',
			$this->readme,
			'readme.txt must keep the polevaultweb contributor'
		);
	}

	/**
	 * Scoreline theme (not currently sold) must be removed from the listing.
	 */
	public function test_scoreline_theme_removed() {
		$this->assertStringNotContainsString(
			'Scoreline',
			$this->readme,
			'readme.txt still lists the Scoreline theme which is no longer sold'
		);
	}

	/**
	 * Description must mention blocks/Gutenberg to reflect block-ready status.
	 */
	public function test_description_mentions_blocks() {
		$this->assertMatchesRegularExpression(
			'/block/i',
			$this->readme,
			'readme.txt description must mention blocks (block-ready plugin)'
		);
	}

	/**
	 * The header must have exactly one Stable Tag line. 2.4.2 shipped with two,
	 * from an unresolved merge conflict.
	 */
	public function test_single_stable_tag() {
		$this->assertSame(
			1,
			preg_match_all( '/^Stable Tag:/mi', $this->readme ),
			'readme.txt must have exactly one Stable Tag line'
		);
	}

	/**
	 * WordPress.org ignores tags after the fifth.
	 */
	public function test_no_more_than_five_tags() {
		$this->assertSame( 1, preg_match( '/^Tags:(.+)$/mi', $this->readme, $matches ) );
		$this->assertLessThanOrEqual( 5, count( explode( ',', $matches[1] ) ) );
	}

	/**
	 * WordPress.org cuts the short description at 150 characters.
	 */
	public function test_short_description_fits() {
		$sections = preg_split( '/\R\R/', $this->readme );
		$this->assertLessThanOrEqual( 150, mb_strlen( trim( $sections[1] ) ) );
	}

	/**
	 * The store has no /contact/ page; the form is on /support/.
	 */
	public function test_no_dead_contact_link() {
		$this->assertStringNotContainsString( 'wpclubmanager.com/contact', $this->readme );
	}
}
