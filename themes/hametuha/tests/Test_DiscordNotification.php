<?php
/**
 * Discord の Webhook 通知のテスト
 *
 * @package Hametuha
 */

use Hametuha\Hooks\DiscordNotification;

/**
 * src/Hametuha/Hooks/DiscordNotification.php
 */
class Test_DiscordNotification extends WP_UnitTestCase {

	/**
	 * ダミーの Webhook URL
	 */
	const URL = 'https://discord.com/api/webhooks/1/dummy-';

	/**
	 * 捕まえたリクエスト
	 *
	 * @var array
	 */
	private $requests = [];

	/**
	 * リクエストへの返答
	 *
	 * @var array|WP_Error
	 */
	private $response;

	public function set_up() {
		parent::set_up();
		$this->notification()->register_setting();
		// cookie-tasting プラグインがないと公開時の記録で落ちる。
		remove_action( 'transition_post_status', [ \Hametuha\Hooks\RecordEditActions::get_instance(), 'post_transition' ], 10 );
		$this->requests = [];
		$this->response = [
			'response' => [ 'code' => 200 ],
			'body'     => '{}',
		];
		add_filter( 'hametuha_discord_enabled', '__return_true' );
		add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
			$this->requests[] = [
				'url'  => $url,
				'args' => $args,
				'body' => json_decode( $args['body'] ?? '', true ),
			];
			return $this->response;
		}, 10, 3 );
	}

	private function notification() {
		return DiscordNotification::get_instance();
	}

	private function save_urls() {
		$urls = [];
		foreach ( array_keys( DiscordNotification::channels() ) as $channel ) {
			$urls[ $channel ] = self::URL . $channel;
		}
		update_option( DiscordNotification::OPTION, $urls );
		return $urls;
	}

	public function test_payload_format() {
		$payload = $this->notification()->payload( 'A &amp; B &#8217;', [
			'title'       => '&#8220;題&#8221;',
			'url'         => 'https://example.com/?a=1&b=2',
			'description' => '&lt;本文&gt;',
			'color'       => 0xE80000,
			'author'      => [
				'name' => 'O&#039;Brien',
				'url'  => 'javascript:alert(1)',
			],
			'thumbnail'   => [ 'url' => false ],
		] );
		$this->assertSame( 'A & B ’', $payload['content'] );
		$this->assertSame( [
			'title'       => '“題”',
			'url'         => 'https://example.com/?a=1&b=2',
			'description' => '<本文>',
			'color'       => 0xE80000,
			'author'      => [ 'name' => "O'Brien" ],
		], $payload['embeds'][0] );
	}

	public function test_payload_removes_empty_items() {
		$this->assertArrayNotHasKey( 'embeds', $this->notification()->payload( '本文' ) );
		$payload = $this->notification()->payload( '本文', [
			'title'       => '題',
			'url'         => null,
			'description' => '',
			'author'      => [
				'name' => '',
				'url'  => 'https://example.com',
			],
		] );
		$this->assertSame( [ 'title' => '題' ], $payload['embeds'][0] );
	}

	public function test_payload_truncates() {
		$long    = str_repeat( 'あ', 5000 );
		$payload = $this->notification()->payload( $long, [
			'title'       => $long,
			'description' => $long,
			'author'      => [ 'name' => $long ],
		], 'everyone' );
		$embed   = $payload['embeds'][0];
		$this->assertSame( 2000, mb_strlen( $payload['content'] ), 'メンション込みで上限以内' );
		$this->assertSame( 256, mb_strlen( $embed['title'] ) );
		$this->assertSame( 4096, mb_strlen( $embed['description'] ) );
		$this->assertSame( 256, mb_strlen( $embed['author']['name'] ) );
		$this->assertStringEndsWith( '…', $embed['title'] );
		$this->assertSame( str_repeat( 'a', 256 ), $this->notification()->payload( '', [ 'title' => str_repeat( 'a', 256 ) ] )['embeds'][0]['title'], 'ちょうどなら切らない' );
	}

	public function test_payload_mention() {
		foreach ( [ 'here', 'everyone' ] as $mention ) {
			$payload = $this->notification()->payload( '@everyone と &#64;here の話', [], $mention );
			$this->assertSame( "@{$mention} @\u{200B}everyone と @\u{200B}here の話", $payload['content'], '接頭辞だけが効く' );
			$this->assertSame( [ 'parse' => [ 'everyone' ] ], $payload['allowed_mentions'] );
		}
		foreach ( [ '', 'channel' ] as $mention ) {
			$payload = $this->notification()->payload( '作品「@everyone」', [], $mention );
			$this->assertSame( '作品「@everyone」', $payload['content'] );
			$this->assertStringContainsString( '"allowed_mentions":{"parse":[]}', wp_json_encode( $payload ) );
		}
	}

	public function test_send() {
		$urls = $this->save_urls();
		$this->assertTrue( hametuha_discord( 'news', '本文' ) );
		$this->assertCount( 1, $this->requests );
		$request = $this->requests[0];
		$this->assertSame( $urls['news'] . '?wait=true', $request['url'] );
		$this->assertSame( 'application/json', $request['args']['headers']['Content-Type'] );
		$this->assertSame( 3, $request['args']['timeout'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertSame( '本文', $request['body']['content'] );
	}

	public function test_send_nothing_without_url_or_when_disabled() {
		$this->assertFalse( hametuha_discord( 'news', '本文' ), '未設定' );
		$this->save_urls();
		add_filter( 'hametuha_discord_enabled', '__return_false', 11 );
		$this->assertFalse( hametuha_discord( 'news', '本文' ), '無効な環境' );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * @dataProvider failures
	 */
	public function test_send_failure_is_logged_without_url( $response, $channel, $expected ) {
		$this->save_urls();
		$this->response = $response;
		$log            = tempnam( get_temp_dir(), 'discord' );
		$original       = ini_set( 'error_log', $log );
		$result         = hametuha_discord( $channel, '本文' );
		ini_set( 'error_log', $original );
		$logged = file_get_contents( $log );
		unlink( $log );
		$this->assertFalse( $result );
		$this->assertStringContainsString( "[Discord] {$channel}: {$expected}", $logged );
		$this->assertStringNotContainsString( 'webhooks', $logged );
	}

	public function failures() {
		return [
			[ new WP_Error( 'http_request_failed', 'cURL error 28: timeout for ' . self::URL . 'news?wait=true' ), 'news', 'cURL error 28' ],
			[
				[
					'response' => [ 'code' => 400 ],
					'body'     => '{"message":"Invalid Form Body"}',
				],
				'news',
				'400 {"message":"Invalid Form Body"}',
			],
			[ [], 'unknown', '未知のチャンネル' ],
		];
	}

	public function test_sanitize() {
		$urls  = $this->save_urls();
		$valid = 'https://discordapp.com/api/v10/webhooks/123/Ab_c-1';
		$saved = $this->notification()->sanitize( [
			'admin'   => " {$valid} ",
			'news'    => '',
			'general' => 'https://discord.com.example.com/api/webhooks/1/a',
			'other'   => $valid,
		] );
		$this->assertSame( [
			'admin'    => $valid,
			'news'     => '',
			'general'  => $urls['general'],
			'magazine' => $urls['magazine'],
		], $saved );
		$this->assertSame( $saved, $this->notification()->sanitize( $saved ), '二重に通しても変わらない' );
	}

	/**
	 * @dataProvider invalid_inputs
	 */
	public function test_sanitize_keeps_current( $input ) {
		$urls = $this->save_urls();
		$this->assertSame( $urls, $this->notification()->sanitize( $input ) );
	}

	public function invalid_inputs() {
		return [
			[ null ],
			[ 'https://discord.com/api/webhooks/1/a' ],
			[ [] ],
			[ [ 'news' => null ] ],
			[ [ 'news' => [ 'https://discord.com/api/webhooks/1/a' ] ] ],
			[ [ 'news' => 'http://discord.com/api/webhooks/1/a' ] ],
			[ [ 'news' => "https://discord.com/api/webhooks/1/a\nb" ] ],
		];
	}

	public function test_news_notifications() {
		$this->save_urls();
		$post_id = self::factory()->post->create( [
			'post_type'   => 'news',
			'post_status' => 'draft',
			'post_title'  => 'ニュース',
			'post_author' => self::factory()->user->create( [ 'role' => 'author' ] ),
		] );
		wp_update_post( [
			'ID'          => $post_id,
			'post_status' => 'pending',
		] );
		$this->assertCount( 1, $this->requests );
		$this->assertStringStartsWith( self::URL . 'news', $this->requests[0]['url'] );
		$this->assertStringStartsWith( '@everyone ', $this->requests[0]['body']['content'] );

		wp_publish_post( $post_id );
		$this->requests = [];
		wp_update_post( [
			'ID'          => $post_id,
			'post_status' => 'pending',
		] );
		$this->assertCount( 1, $this->requests );
		$this->assertStringStartsWith( '@here ', $this->requests[0]['body']['content'] );
	}

	public function test_thread_notification() {
		$this->save_urls();
		$post_id = self::factory()->post->create();
		$request = new WP_REST_Request( 'POST' );
		do_action( 'hamethread_new_thread_inserted', $post_id, $request );
		$this->assertCount( 0, $this->requests );
		$request->set_param( 'notify_to_editor', 1 );
		do_action( 'hamethread_new_thread_inserted', $post_id, $request );
		$this->assertCount( 1, $this->requests );
		$this->assertStringStartsWith( self::URL . 'admin', $this->requests[0]['url'] );
	}
}
