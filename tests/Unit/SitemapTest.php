<?php

use PHPUnit\Framework\TestCase;
use SeoAudit\Sitemap;

/**
 * Language-prefixed sitemap addresses, which go to the one sitemap that holds
 * every language.
 */
class SitemapTest extends TestCase {

	private const LANGS = [ 'lv', 'en', 'ru', 'es' ];

	private function unprefixed( string $path ): ?string {
		return Sitemap::unprefixedSitemapPath( $path, self::LANGS, 'sitemap_index.xml', 'sitemap' );
	}

	public function test_a_language_prefixed_section_loses_its_prefix(): void {
		$this->assertSame( '/sitemap-posts-post-1.xml', $this->unprefixed( '/en/sitemap-posts-post-1.xml' ) );
		$this->assertSame( '/sitemap-taxonomies-category-1.xml', $this->unprefixed( '/es/sitemap-taxonomies-category-1.xml' ) );
		$this->assertSame( '/sitemap_index.xml', $this->unprefixed( '/ru/sitemap_index.xml' ) );
	}

	public function test_core_names_under_a_prefix_lose_it_too(): void {
		$this->assertSame( '/wp-sitemap-posts-page-1.xml', $this->unprefixed( '/en/wp-sitemap-posts-page-1.xml' ) );
		$this->assertSame( '/wp-sitemap.xml', $this->unprefixed( '/en/wp-sitemap.xml' ) );
	}

	public function test_other_addresses_are_left_alone(): void {
		$this->assertNull( $this->unprefixed( '/sitemap-posts-post-1.xml' ) );
		$this->assertNull( $this->unprefixed( '/de/sitemap-posts-post-1.xml' ) );
		$this->assertNull( $this->unprefixed( '/en/some-post/' ) );
		$this->assertNull( $this->unprefixed( '/en/news_sitemap.xml' ) );
		$this->assertNull( Sitemap::unprefixedSitemapPath( '/en/sitemap-posts-post-1.xml', [], 'sitemap_index.xml', 'sitemap' ) );
	}
}
