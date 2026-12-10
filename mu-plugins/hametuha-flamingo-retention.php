<?php
/**
 * Plugin Name: Hametuha Flamingo Retention
 * Description: Flamingo の個人情報の保持方針。アドレス帳は作らせず、受信メッセージは送信から1年で完全に削除する（#549）。
 * Version: 1.0.0
 * Author: Hametuha
 *
 * @package Hametuha
 */

defined( 'ABSPATH' ) || exit;

/**
 * 受信メッセージを消す cron のフック名
 */
const HAMETUHA_FLAMINGO_PURGE_HOOK = 'hametuha_flamingo_retention_purge';

/**
 * アドレス帳（flamingo_contact）を作らせない。
 *
 * CF7 の送信・承認済みコメント・ユーザー登録とプロフィール更新のどの経路も Flamingo_Contact::add() を通り、
 * そこでは email が空なら保存せずに終わる。そのため、このフィルター1本で全経路を止められる。
 */
add_filter( 'flamingo_add_contact', function ( $args ) {
	$args['email'] = '';
	return $args;
}, 9999 );

/**
 * 受信メッセージの保持日数
 *
 * @return int
 */
function hametuha_flamingo_retention_days() {
	return max( 1, (int) apply_filters( 'hametuha_flamingo_retention_days', 365 ) );
}

/**
 * 保持期間を過ぎた受信メッセージ（flamingo_inbound）を完全に削除する
 *
 * Flamingo 本体の cron はスパムをゴミ箱へ移すだけで、通常のメッセージもゴミ箱の中身も消さない。
 * ここでは状態（公開・スパム・ゴミ箱）を問わず、送信日時（post_date）が保持期間より前のものをすべて消す。
 *
 * @return int 削除した件数
 */
function hametuha_flamingo_purge_inbound() {
	if ( ! post_type_exists( 'flamingo_inbound' ) ) {
		return 0;
	}
	$days    = hametuha_flamingo_retention_days();
	$deleted = 0;
	do {
		$ids   = get_posts( [
			'post_type'        => 'flamingo_inbound',
			// 'any' ではスパム・ゴミ箱が対象外になるので、登録されている状態をすべて指定する
			'post_status'      => array_values( get_post_stati() ),
			'date_query'       => [
				[
					'before'    => sprintf( '%d days ago', $days ),
					'inclusive' => true,
				],
			],
			'fields'           => 'ids',
			'posts_per_page'   => 200,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		] );
		$batch = 0;
		foreach ( $ids as $id ) {
			// postmeta ごと消す
			if ( wp_delete_post( $id, true ) ) {
				++$batch;
			}
		}
		$deleted += $batch;
		// 1件も消せなかったら同じ投稿を取り続けるので止める
	} while ( 200 === count( $ids ) && $batch > 0 );
	return $deleted;
}
add_action( HAMETUHA_FLAMINGO_PURGE_HOOK, 'hametuha_flamingo_purge_inbound' );

/**
 * 毎日1回、削除を予約する
 */
function hametuha_flamingo_schedule_purge() {
	if ( ! wp_next_scheduled( HAMETUHA_FLAMINGO_PURGE_HOOK ) ) {
		wp_schedule_event( time(), 'daily', HAMETUHA_FLAMINGO_PURGE_HOOK );
	}
}
add_action( 'init', 'hametuha_flamingo_schedule_purge' );
