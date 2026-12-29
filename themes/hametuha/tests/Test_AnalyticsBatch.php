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

	/**
	 * 日ごとの期間で、行のない日だけが0になる
	 */
	public function test_fill_dates_daily() {
		$this->assertSame( [
			[ '2026/02/27', 3 ],
			[ '2026/02/28', 0 ],
			[ '2026/03/01', 5 ],
		], $this->accessor( [] )->fill_dates( [ [ '20260301', '5' ], [ '20260227', '3' ] ], '2026-02-27', '2026-03-01' ) );
	}

	/**
	 * 1年を超える期間は月ごとになり、開始月から終了月まで抜けない
	 */
	public function test_fill_dates_monthly() {
		$filled = $this->accessor( [] )->fill_dates( [ [ '202512', '7' ], [ '202510', '9' ], [ '202701', '2' ] ], '2025-10-31', '2027-01-15' );
		$this->assertCount( 16, $filled );
		$this->assertSame( [ '2025/10', 9 ], $filled[0] );
		$this->assertSame( [ '2025/11', 0 ], $filled[1] );
		$this->assertSame( [ '2025/12', 7 ], $filled[2] );
		$this->assertSame( [ '2027/01', 2 ], $filled[15] );
	}

	/**
	 * 1年分の日ごとの行が、件数の上限で欠けない
	 */
	public function test_profile_limit() {
		$request = $this->accessor( [] )->audiences_request( 'profile', '2024-01-01', '2024-12-31' );
		$this->assertSame( 'date', $request['dimensions'][0]['name'] );
		$this->assertGreaterThanOrEqual( 366, $request['limit'] );
	}

	/**
	 * プロフィールの閲覧数に、同じ文字で始まる別の作者の分を含めない
	 */
	public function test_profile_path() {
		$user_id = self::factory()->user->create( [ 'user_nicename' => 'taka' ] );
		$request = $this->accessor( [] )->audiences_request( 'profile', '2026-11-01', '2026-11-30', $user_id );
		$filter  = $request['dimensionFilter']['andGroup']['expressions'][1]['filter']['stringFilter'];
		$this->assertSame( 'FULL_REGEXP', $filter['matchType'] );
		foreach ( [
			'/doujin/detail/taka'           => 1,
			'/doujin/detail/taka/'          => 1,
			'/doujin/detail/taka/page/2/'   => 1,
			'/doujin/detail/takahashi/'     => 0,
			'/doujin/detail/taka-hashi/'    => 0,
			'/en/doujin/detail/taka/'       => 0,
		] as $path => $expected ) {
			$this->assertSame( $expected, preg_match( '#' . $filter['value'] . '#', $path ), $path );
		}
	}
}

/**
 * ga を差し替えられるようにしたアクセサー
 */
class Test_AnalyticsBatch_Accessor extends GoogleAnalyticsDataAccessor {
	public $ga;
}
