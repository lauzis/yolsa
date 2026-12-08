<?php

use PHPUnit\Framework\TestCase;
use SeoAudit\Redirects;

/**
 * How addresses are stored and matched, and where a renamed page's children
 * used to be. The parts of the redirects that need no database.
 */
class RedirectsTest extends TestCase {

	public function test_the_same_page_written_differently_is_one_address(): void {
		$expected = '/angļu-valoda/krāsas';

		$this->assertSame( $expected, Redirects::normalize( '/angļu-valoda/krāsas/' ) );
		$this->assertSame( $expected, Redirects::normalize( 'angļu-valoda/krāsas' ) );
		$this->assertSame( $expected, Redirects::normalize( '/ANGĻU-valoda/Krāsas' ) );
		$this->assertSame( $expected, Redirects::normalize( '/ang%C4%BCu-valoda/kr%C4%81sas/' ) );
		$this->assertSame( $expected, Redirects::normalize( '//angļu-valoda//krāsas/?utm_source=x#top' ) );
		$this->assertSame( $expected, Redirects::normalize( 'https://gudlenieks.lv/angļu-valoda/krāsas/', 'gudlenieks.lv' ) );
	}

	public function test_the_home_page_is_a_single_slash(): void {
		$this->assertSame( '/', Redirects::normalize( '/' ) );
		$this->assertSame( '/', Redirects::normalize( 'https://gudlenieks.lv', 'gudlenieks.lv' ) );
	}

	public function test_another_site_or_scheme_is_not_an_address_here(): void {
		$this->assertNull( Redirects::normalize( 'https://example.com/post/', 'gudlenieks.lv' ) );
		$this->assertNull( Redirects::normalize( 'mailto:info@gudlenieks.lv' ) );
		$this->assertNull( Redirects::normalize( '   ' ) );
	}

	public function test_a_language_prefix_is_part_of_the_address(): void {
		$this->assertSame( '/en/colours', Redirects::normalize( '/en/colours/' ) );
		$this->assertNotSame( Redirects::normalize( '/colours/' ), Redirects::normalize( '/en/colours/' ) );
	}

	public function test_a_local_target_is_stored_like_a_source(): void {
		$this->assertSame( '/new-post', Redirects::normalizeTarget( 'https://gudlenieks.lv/new-post/', 'gudlenieks.lv' ) );
		$this->assertSame( '/new-post', Redirects::normalizeTarget( 'new-post/' ) );
		$this->assertNull( Redirects::normalizeTarget( '' ) );
	}

	public function test_a_child_page_moves_with_its_parent(): void {
		$this->assertSame( '/old-about/team', Redirects::movedChildSource( '/about/team', '/old-about', '/about' ) );
		$this->assertSame( '/a/old/b/c', Redirects::movedChildSource( '/a/new/b/c', '/a/old', '/a/new' ) );
	}

	public function test_a_page_merely_starting_with_the_same_letters_is_not_a_child(): void {
		$this->assertNull( Redirects::movedChildSource( '/about-us/team', '/old-about', '/about' ) );
		$this->assertNull( Redirects::movedChildSource( '/about', '/old-about', '/about' ) );
	}

	public function test_the_list_starts_newest_first_with_no_filter(): void {
		$this->assertSame(
			array(
				's'        => '',
				'origin'   => '',
				'status'   => 0,
				'unused'   => false,
				'orderby'  => 'created',
				'order'    => 'desc',
				'paged'    => 1,
				'per_page' => 100,
			),
			Redirects::listArgs( array() )
		);
	}

	public function test_the_list_takes_only_values_it_knows(): void {
		$args = Redirects::listArgs(
			array(
				's'        => '  <b>krāsas</b> ',
				'origin'   => 'auto',
				'status'   => '302',
				'unused'   => '1',
				'orderby'  => 'hits',
				'order'    => 'ASC',
				'paged'    => '3',
				'per_page' => '200',
			)
		);
		$this->assertSame( array( 'krāsas', 'auto', 302, true, 'hits', 'asc', 3, 200 ), array_values( $args ) );

		$bad = Redirects::listArgs(
			array(
				'origin'   => 'robot',
				'status'   => '418',
				'orderby'  => 'id; DROP TABLE x',
				'order'    => 'sideways',
				'paged'    => '-4',
				'per_page' => '7',
				's'        => array( 'x' ),
			)
		);
		$this->assertSame( array( '', '', 0, false, 'created', 'desc', 1, 100 ), array_values( $bad ) );
	}

	public function test_only_posts_and_pages_add_redirects_by_themselves(): void {
		$this->assertTrue( Redirects::tracksPostType( 'post' ) );
		$this->assertTrue( Redirects::tracksPostType( 'page' ) );
		$this->assertFalse( Redirects::tracksPostType( 'product' ) );
		$this->assertFalse( Redirects::tracksPostType( 'attachment' ) );
	}

	public function test_a_filter_can_add_another_post_type(): void {
		$filters = $GLOBALS['__yolsa_test_filters'];
		add_filter( 'yolsa_redirect_post_types', fn( $types ) => array_merge( $types, array( 'product' ) ) );

		try {
			$this->assertTrue( Redirects::tracksPostType( 'product' ) );
			$this->assertFalse( Redirects::tracksPostType( 'wp_block' ) );
		} finally {
			$GLOBALS['__yolsa_test_filters'] = $filters;
		}
	}
}
