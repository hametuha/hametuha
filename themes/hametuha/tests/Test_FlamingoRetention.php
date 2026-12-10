<?php
/**
 * Flamingo の個人情報の保持方針（mu-plugins/hametuha-flamingo-retention.php）
 *
 * @package Hametuha
 */

/**
 * アドレス帳を作らせない・受信メッセージは1年で消す
 */
class Test_FlamingoRetention extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_action( 'transition_post_status', [ \Hametuha\Hooks\RecordEditActions::get_instance(), 'post_transition' ], 10 );
		// CI には Flamingo が無いので、削除のテストに要る投稿タイプと状態だけ用意する
		if ( ! post_type_exists( 'flamingo_inbound' ) ) {
			register_post_type( 'flamingo_inbound' );
			register_post_status( 'flamingo-spam' );
		}
	}

	/**
	 * アドレス帳の件数
	 *
	 * @return int
	 */
	private function count_contacts() {
		return count( get_posts( [
			'post_type'      => 'flamingo_contact',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] ) );
	}

	public function test_contact_is_never_created() {
		if ( ! class_exists( 'Flamingo_Contact' ) ) {
			$this->markTestSkipped( 'Flamingo がありません。' );
		}
		$this->assertNull( Flamingo_Contact::add( [ 'email' => 'reader@example.com', 'name' => '読者' ] ), 'CF7 の送信などで直接追加しても作らない' );
		self::factory()->user->create( [ 'user_email' => 'writer@example.com' ] );
		$this->assertSame( 0, $this->count_contacts(), 'ユーザー登録でもアドレス帳に入らない' );
	}

	/**
	 * 受信メッセージを作る
	 *
	 * @param int    $days_ago 何日前に送られたか
	 * @param string $status   状態
	 * @return int
	 */
	private function inbound( $days_ago, $status = 'publish' ) {
		$id = self::factory()->post->create( [
			'post_type'   => 'flamingo_inbound',
			'post_status' => $status,
			'post_date'   => wp_date( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS ),
		] );
		update_post_meta( $id, '_from_email', 'reader@example.com' );
		return $id;
	}

	public function test_purge_old_inbound_messages() {
		$old  = [
			$this->inbound( 400 ),
			$this->inbound( 400, 'flamingo-spam' ),
			$this->inbound( 400, 'trash' ),
			$this->inbound( 366 ),
		];
		$keep = [
			$this->inbound( 364 ),
			$this->inbound( 10, 'flamingo-spam' ),
			$this->inbound( 0 ),
		];
		$this->assertSame( count( $old ), hametuha_flamingo_purge_inbound() );
		foreach ( $old as $id ) {
			$this->assertNull( get_post( $id ), '1年より前のものは状態を問わず完全に消える' );
			$this->assertSame( '', get_post_meta( $id, '_from_email', true ), 'メタも消える' );
		}
		foreach ( $keep as $id ) {
			$this->assertNotNull( get_post( $id ), '1年以内のものは残る' );
		}
		$this->assertSame( 0, hametuha_flamingo_purge_inbound(), '2回目は何も消さない' );
	}

	public function test_purge_runs_in_batches() {
		$ids = [];
		for ( $i = 0; $i < 205; $i++ ) {
			$ids[] = $this->inbound( 400 );
		}
		$this->assertSame( 205, hametuha_flamingo_purge_inbound(), '200件を超えても全部消す' );
	}

	public function test_purge_is_scheduled_daily() {
		wp_clear_scheduled_hook( HAMETUHA_FLAMINGO_PURGE_HOOK );
		hametuha_flamingo_schedule_purge();
		$this->assertNotFalse( wp_next_scheduled( HAMETUHA_FLAMINGO_PURGE_HOOK ) );
		$this->assertSame( 'daily', wp_get_schedule( HAMETUHA_FLAMINGO_PURGE_HOOK ) );
	}
}
