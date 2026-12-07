<?php

use Lauzis\WpPackages\I18n\Language;
use Lauzis\WpPackages\Testing\LanguageFixture as F;
use PHPUnit\Framework\TestCase;
use SeoAudit\RestRoutes;
use SeoAudit\Sitemap;

/**
 * The sitemap walks every language, and a post's meta description is written
 * in its own locale, the same with WPML, with Polylang or with neither.
 * Run per translation plugin: LANG_BACKEND=wpml|polylang|none.
 */
class LanguageTest extends TestCase {

	private bool $multilingual;

	protected function setUp(): void {
		F::reset(
			array(
				'lv' => 'lv',
				'en' => 'en_US',
				'ru' => 'ru_RU',
				'es' => 'es_ES',
			),
			'lv'
		);
		F::post( 10, 'lv' );
		F::post( 11, 'ru' );

		$this->multilingual = 'none' !== ( getenv( 'LANG_BACKEND' ) ?: 'none' );
	}

	public function test_the_sitemap_walks_every_language(): void {
		$this->assertSame( $this->multilingual ? array( 'lv', 'en', 'ru', 'es' ) : array( null ), Sitemap::languages() );
	}

	public function test_each_language_is_active_while_its_urls_are_collected(): void {
		$seen = $this->eachLanguage(
			function ( ?string $language ) {
				return array( array( 'given' => $language, 'active' => Language::current() ) );
			}
		);

		$expected = $this->multilingual
			? array(
				array( 'given' => 'lv', 'active' => 'lv' ),
				array( 'given' => 'en', 'active' => 'en' ),
				array( 'given' => 'ru', 'active' => 'ru' ),
				array( 'given' => 'es', 'active' => 'es' ),
			)
			: array( array( 'given' => null, 'active' => 'en' ) );

		$this->assertSame( $expected, $seen );
	}

	public function test_the_language_is_restored_afterwards(): void {
		F::$current = 'ru';

		$this->eachLanguage( fn() => array() );

		$this->assertSame( $this->multilingual ? 'ru' : 'en', Language::current() );
	}

	public function test_the_language_is_restored_when_collecting_fails(): void {
		F::$current = 'ru';

		try {
			$this->eachLanguage(
				function ( ?string $language ) {
					throw new RuntimeException( 'query failed' );
				}
			);
		} catch ( RuntimeException $e ) {
			// Expected.
		}

		$this->assertSame( $this->multilingual ? 'ru' : 'en', Language::current() );
	}

	public function test_a_meta_description_is_written_in_the_posts_locale(): void {
		// Asked from an English screen: still the post's own.
		F::$current = 'en';

		$this->assertSame( $this->multilingual ? 'ru_RU' : 'lv-LV', RestRoutes::postLocale( 11, 'lv-LV' ) );
		$this->assertSame( $this->multilingual ? 'lv' : 'lv-LV', RestRoutes::postLocale( 10, 'lv-LV' ) );
	}

	public function test_a_post_no_plugin_knows_uses_the_pages_lang(): void {
		$this->assertSame( 'lv-LV', RestRoutes::postLocale( 999, 'lv-LV' ) );
	}

	private function eachLanguage( callable $callback ): array {
		$method = new ReflectionMethod( Sitemap::class, 'eachLanguage' );

		return $method->invoke( null, $callback );
	}
}
