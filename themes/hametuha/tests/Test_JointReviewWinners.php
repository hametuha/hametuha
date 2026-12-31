<?php
/**
 * トップに出す合評会の優勝作品のテスト
 */
class Test_JointReviewWinners extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// テスト環境に無いプラグインの関数を呼ぶので外す
		remove_action( 'transition_post_status', [ \Hametuha\Hooks\RecordEditActions::get_instance(), 'post_transition' ], 10 );
	}

	/**
	 * 優勝作品だけを、作者1人につき新しい1本、新しい順に返す
	 */
	public function test_one_winner_per_author() {
		$term = self::factory()->term->create( [
			'taxonomy' => 'qualification',
			'slug'     => 'joint-review-winner',
			'name'     => '合評会優勝作品',
		] );
		$a    = self::factory()->user->create();
		$b    = self::factory()->user->create();
		$c    = self::factory()->user->create();
		$make = function ( $author, $day, $winner = true, $status = 'publish' ) use ( $term ) {
			$id = self::factory()->post->create( [
				'post_author' => $author,
				'post_date'   => "2026-01-{$day} 00:00:00",
				'post_status' => $status,
			] );
			if ( $winner ) {
				wp_set_object_terms( $id, $term, 'qualification' );
			}
			return $id;
		};
		$make( $a, '01' );
		$b_win = $make( $b, '02' );
		$make( $a, '03' );
		$a_new = $make( $a, '04' );
		$make( $c, '05', false );
		$make( $c, '06', true, 'private' );

		$this->assertSame( [ $a_new, $b_win ], wp_list_pluck( hametuha_joint_review_winners( 5 ), 'ID' ) );
		$this->assertSame( [ $a_new ], wp_list_pluck( hametuha_joint_review_winners( 1 ), 'ID' ), '本数の上限' );
	}

	/**
	 * 優勝作品が無ければ空（トップでは欄ごと出ない）
	 */
	public function test_empty() {
		self::factory()->post->create();
		$this->assertSame( [], hametuha_joint_review_winners( 5 ) );
	}
}
