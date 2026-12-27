<?php
/**
 * GA4 のレポートの一括取得のテスト（#508）
 *
 * @package hametuha
 */

use Hametuha\Service\GoogleAnalyticsDataAccessor;

/**
 * GoogleAnalyticsDataAccessor::fetch_all() とリクエストの組み立て
 */
class Test_AnalyticsBatch extends WP_UnitTestCase {

	/**
	 * GA4 への通信を差し替えたアクセサーを返す
	 *
	 * @param array|WP_Error $result ga4_batch_get_reports() が返す、変換前のレポート。
	 * @return GoogleAnalyticsDataAccessor
	 */
	private function accessor( $result ) {
		$accessor     = ( new ReflectionClass( Test_AnalyticsBatch_Accessor::class ) )->newInstanceWithoutConstructor();
		$accessor->ga = new class( $result ) {
			public $calls = [];

			private $result;

			public function __construct( $result ) {
				$this->result = $result;
			}

			public function ga4_batch_get_reports( $requests, $callback ) {
				$this->calls[] = $requests;
				if ( is_wp_error( $this->result ) ) {
					return $this->result;
				}
				return array_map( function ( $rows ) use ( $callback ) {
					return array_map( $callback, $rows );
				}, $this->result );
			}
		};
		return $accessor;
	}

	/**
	 * 1回の呼び出しで、渡したキーのまま平らな行を返す
	 */
	public function test_fetch_all() {
		$accessor = $this->accessor( [
			'new'    => [
				[
					'dimensionValues' => [ [ 'value' => 'new' ], [ 'value' => '10' ] ],
					'metricValues'    => [ [ 'value' => '5' ] ],
				],
			],
			'region' => [],
		] );
		$requests = [
			'new'    => $accessor->audiences_request( 'new', '2026-11-01', '2026-11-30' ),
			'region' => $accessor->audiences_request( 'region', '2026-11-01', '2026-11-30' ),
		];
		$this->assertSame( [
			'new'    => [ [ 'new', '10', '5' ] ],
			'region' => [],
		], $accessor->fetch_all( $requests ) );
		$this->assertSame( [ $requests ], $accessor->ga->calls );
	}

	/**
	 * 取得に失敗したら、すべてのキーが空になる
	 */
	public function test_fetch_all_failure() {
		$accessor = $this->accessor( new WP_Error( 'ga', 'timeout' ) );
		$log      = ini_set( 'error_log', '/dev/null' );
		$result   = $accessor->fetch_all( [
			'a' => [],
			'b' => [],
		] );
		ini_set( 'error_log', (string) $log );
		$this->assertSame( [
			'a' => [],
			'b' => [],
		], $result );
	}

	/**
	 * 存在しない作者なら、通信せずに404のエラーを返す
	 */
	public function test_unknown_author() {
		$accessor = $this->accessor( [] );
		$result   = $accessor->fetch_all( [
			'new' => $accessor->audiences_request( 'new', '2026-11-01', '2026-11-30', 99999999 ),
		] );
		$this->assertWPError( $result );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertSame( [], $accessor->ga->calls );
	}

	/**
	 * 作者を指定すると、その作者だけに絞る
	 */
	public function test_author_filter() {
		$accessor = $this->accessor( [] );
		$user_id  = self::factory()->user->create();
		$request  = $accessor->audiences_request( 'new', '2026-11-01', '2026-11-30', $user_id );
		$this->assertSame( 'customEvent:author', $request['dimensionFilter']['filter']['fieldName'] );
		$this->assertSame( (string) $user_id, $request['dimensionFilter']['filter']['stringFilter']['value'] );
	}
}

/**
 * ga を差し替えられるようにしたアクセサー
 */
class Test_AnalyticsBatch_Accessor extends GoogleAnalyticsDataAccessor {
	public $ga;
}
