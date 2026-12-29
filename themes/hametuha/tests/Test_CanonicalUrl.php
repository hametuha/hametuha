<?php
/**
 * canonical と og:url に使う URL のテスト（#573）
 *
 * @package Hametuha
 */

/**
 * functions/meta.php
 */
class Test_CanonicalUrl extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_action( 'transition_post_status', [ \Hametuha\Hooks\RecordEditActions::get_instance(), 'post_transition' ], 10 );
		$page_id = self::factory()->post->create( [
			'post_type' => 'page',
			'post_name' => 'latest',
		] );
		$front   = self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $page_id );
	}

	/**
	 * クエリ変数を組み立てて、そのページにいる状態にする
	 *
	 * @param string $path  リクエストされたパス
	 * @param array  $query メインクエリ
	 */
	private function visit( $path, array $query ) {
		global $wp, $wp_query, $wp_the_query;
		$wp_query     = new WP_Query();
		$wp_the_query = $wp_query;
		$wp_query->parse_query( $query );
		$wp->request = $path;
	}

	/**
	 * @return array[]
	 */
	public function custom_archives() {
		return [
			'プロフィール'       => [ 'doujin/detail/someone', [ 'api_class' => 'Hametuha\Rest\Doujin' ], '/doujin/detail/someone/' ],
			'ランキング'        => [ 'ranking', [ 'ranking' => 'top' ], '/ranking/' ],
			'先週のランキング'     => [ 'ranking/last-week', [ 'ranking' => 'last_week' ], '/ranking/last-week/' ],
			'歴代ランキングの2ページ目' => [ 'ranking/best/page/2', [ 'ranking' => 'best', 'paged' => 2 ], '/ranking/best/' ],
			'評価別'          => [ 'reviewed/1', [ 'reviewed_as' => '1' ], '/reviewed/1/' ],
			'リアクション別'      => [ 'reaction/foo', [ 'reaction' => 'foo' ], '/reaction/foo/' ],
			'電子書籍'         => [ 'kdp', [ 'post_type' => 'series', 'meta_filter' => 'kdp' ], '/kdp/' ],
			'電子書籍の2ページ目'   => [ 'kdp/page/2', [ 'post_type' => 'series', 'meta_filter' => 'kdp', 'paged' => 2 ], '/kdp/' ],
			'編集部おすすめ'      => [ 'recommends', [ 'post_type' => 'lists', 'my-content' => 'recommends' ], '/recommends/' ],
			'編集部おすすめの2ページ目' => [ 'recommends/paged/2', [ 'post_type' => 'lists', 'my-content' => 'recommends', 'paged' => 2 ], '/recommends/' ],
			'完結済み'         => [ 'series/finished', [ 'post_type' => 'series', 'is_finished' => '1' ], '/series/finished/' ],
			'執筆者検索'        => [ 'authors/search', [ 'profile_name' => '0' ], '/authors/search/' ],
			'作者別の連載'       => [ 'series/by/someone', [ 'post_type' => 'series', 'author_name' => 'someone' ], '/series/by/someone/' ],
		];
	}

	/**
	 * @dataProvider custom_archives
	 */
	public function test_custom_archive( $path, $query, $expected ) {
		$this->visit( $path, $query );
		$this->assertSame( home_url( $expected ), hametuha_archive_url() );
	}

	public function test_core_archives() {
		$this->go_to( get_permalink( get_option( 'page_for_posts' ) ) );
		$this->assertTrue( is_home() && ! is_front_page(), '前提: トップではなく投稿ページ' );
		$this->assertSame( hametuha_posts_page_url(), hametuha_archive_url(), '新着一覧' );

		$this->visit( 'series', [ 'post_type' => 'series' ] );
		$this->assertSame( get_post_type_archive_link( 'series' ), hametuha_archive_url(), '連載一覧' );

		$user_id = self::factory()->user->create( [ 'role' => 'author' ] );
		$this->go_to( get_author_posts_url( $user_id ) );
		$this->assertSame( get_author_posts_url( $user_id ), hametuha_archive_url(), '作者の作品一覧' );

		$term_id = self::factory()->category->create();
		$this->go_to( get_term_link( $term_id ) );
		$this->assertSame( get_term_link( $term_id ), hametuha_archive_url(), 'ジャンル' );
	}

	public function test_not_archive() {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertSame( '', hametuha_archive_url(), '投稿はコアが canonical を出す' );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( '', hametuha_archive_url(), 'トップ' );
		$this->visit( 'latest', [ 'hashboard' => 'dashboard' ] );
		$this->assertSame( '', hametuha_archive_url(), 'ダッシュボード' );
		$this->visit( '', [
			's'         => 'foo',
			'post_type' => 'series',
		] );
		$this->assertSame( '', hametuha_archive_url(), '投稿タイプを指定した検索' );
		$this->visit( 'ranking/9999', [ 'ranking' => 'yearly' ] );
		$GLOBALS['wp_query']->set_404();
		$this->assertSame( '', hametuha_archive_url(), '404' );
	}
}
