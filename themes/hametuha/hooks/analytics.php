<?php
/**
 * Google Analytics API の設定
 */

/**
 * REST API（ダッシュボードの統計など）では、GA4 の応答を10秒で打ち切る
 *
 * ga-communicator の既定は30秒。1リクエストで GA4 を何回か呼ぶので、応答が止まると php-fpm のワーカーを長く占有する。
 * ランキング集計の WP-CLI や cron は時間がかかってもよいので、既定のままにする。
 *
 * @see https://github.com/hametuha/hametuha/issues/508
 * @param array $timeout 秒数。timeout は全体、connect_timeout は接続。
 * @return array
 */
add_filter( 'ga_communicator_api_timeout', function ( $timeout ) {
	if ( wp_is_serving_rest_request() ) {
		$timeout['timeout'] = 10;
	}
	return $timeout;
} );
