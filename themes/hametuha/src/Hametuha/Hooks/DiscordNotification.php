<?php

namespace Hametuha\Hooks;

use WPametu\Pattern\Singleton;

/**
 * Discord の Webhook 通知
 *
 * 送り先は 設定 → ディスカッション で保存する。Webhook URL は知っていれば誰でも投稿できるので、
 * コード（リポジトリは公開）やログには書かないこと。
 *
 * @feature-group discord
 * @see https://github.com/hametuha/hametuha/issues/566
 */
class DiscordNotification extends Singleton {

	/**
	 * option 名
	 */
	const OPTION = 'hametuha_discord_webhooks';

	/**
	 * {@inheritDoc}
	 */
	protected function __construct( array $setting = array() ) {
		add_action( 'init', [ $this, 'register_setting' ] );
		add_action( 'admin_init', [ $this, 'add_field' ] );
	}

	/**
	 * 送り先のチャンネル
	 *
	 * @return array キー => ラベル
	 */
	public static function channels() {
		return [
			'admin'    => '編集部',
			'news'     => 'ニュース',
			'general'  => '全体',
			'magazine' => '公募',
		];
	}

	/**
	 * 保存されている Webhook URL
	 *
	 * @param string $channel チャンネルキー。
	 * @return string 未設定なら空文字。
	 */
	public static function url( $channel ) {
		$urls = get_option( self::OPTION, [] );
		return is_array( $urls ) && isset( $urls[ $channel ] ) ? (string) $urls[ $channel ] : '';
	}

	/**
	 * Settings API に登録する
	 */
	public function register_setting() {
		register_setting( 'discussion', self::OPTION, [
			'type'              => 'array',
			'sanitize_callback' => [ $this, 'sanitize' ],
			'default'           => [],
			'show_in_rest'      => false,
		] );
	}

	/**
	 * 設定 → ディスカッション に入力欄を足す
	 */
	public function add_field() {
		add_settings_field( self::OPTION, 'DiscordのWebhook', [ $this, 'render' ], 'discussion' );
	}

	/**
	 * Discord の Webhook URL だけを受け付ける。違うものなら、いまの値を残してエラーを出す
	 *
	 * 空文字は「そのチャンネルに送らない」の意味で受け付ける。
	 *
	 * @param mixed $input 入力値。
	 * @return array
	 */
	public function sanitize( $input ) {
		$urls = [];
		foreach ( self::channels() as $channel => $label ) {
			$urls[ $channel ] = self::url( $channel );
			if ( ! is_array( $input ) || ! array_key_exists( $channel, $input ) ) {
				continue;
			}
			$url = is_string( $input[ $channel ] ) ? trim( $input[ $channel ] ) : null;
			if ( '' === $url || preg_match( '#\Ahttps://(discord|discordapp)\.com/api(/v[0-9]+)?/webhooks/[0-9]+/[A-Za-z0-9_-]+\z#', (string) $url ) ) {
				$urls[ $channel ] = $url;
			} elseif ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'invalid-url-' . $channel, sprintf( '%sのWebhook URLが正しくありません。https://discord.com/api/webhooks/ で始まるURLを入れてください。', $label ) );
			}
		}
		return $urls;
	}

	/**
	 * 入力欄
	 */
	public function render() {
		foreach ( self::channels() as $channel => $label ) {
			$id = self::OPTION . '_' . $channel;
			?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br />
				<input type="url" class="large-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::OPTION . "[{$channel}]" ); ?>" value="<?php echo esc_attr( self::url( $channel ) ); ?>" placeholder="https://discord.com/api/webhooks/..." />
			</p>
			<?php
		}
		?>
		<p class="description">
			空のチャンネルには通知を送りません。Webhook URLは知っていれば誰でも投稿できるので、公開しないでください。
		</p>
		<?php
	}

	/**
	 * 通知を送る環境か
	 *
	 * ローカルやステージングに本番DBを写しても、本番チャンネルへは送らない。
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) apply_filters( 'hametuha_discord_enabled', 'production' === wp_get_environment_type() );
	}

	/**
	 * Discord に送るデータを組み立てる
	 *
	 * @param string $content 本文。
	 * @param array  $embed   Discord 形式の embed 1個。
	 * @param string $mention '', 'here', 'everyone' のいずれか。
	 * @return array
	 */
	public function payload( $content, $embed = [], $mention = '' ) {
		$content = $this->decode( $content );
		$parse   = [];
		if ( in_array( $mention, [ 'here', 'everyone' ], true ) ) {
			// 作品名などに紛れたメンションは効かせない。
			$content = preg_replace( '/@(?=everyone|here)/', "@\u{200B}", $content );
			$content = "@{$mention} {$content}";
			// @here も everyone の種別で許可される。
			$parse = [ 'everyone' ];
		}
		$payload = [
			'content'          => $this->truncate( $content, 2000 ),
			'allowed_mentions' => [ 'parse' => $parse ],
		];
		$embed   = $this->format_embed( $embed );
		if ( $embed ) {
			$payload['embeds'] = [ $embed ];
		}
		return $payload;
	}

	/**
	 * Discord に通知する
	 *
	 * @param string $channel チャンネルキー。
	 * @param string $content 本文。
	 * @param array  $embed   Discord 形式の embed 1個。
	 * @param string $mention '', 'here', 'everyone' のいずれか。
	 * @return bool
	 */
	public function send( $channel, $content, $embed = [], $mention = '' ) {
		if ( ! array_key_exists( $channel, self::channels() ) ) {
			$this->log( $channel, '未知のチャンネルです。' );
			return false;
		}
		$url = self::url( $channel );
		if ( ! $url || ! $this->is_enabled() ) {
			return false;
		}
		// wait=true がないと、Discord 側の保存失敗がエラーにならない。
		$response = wp_remote_post( add_query_arg( 'wait', 'true', $url ), [
			'timeout'     => 3,
			'redirection' => 0,
			'headers'     => [ 'Content-Type' => 'application/json' ],
			'body'        => wp_json_encode( $this->payload( $content, $embed, $mention ) ),
		] );
		if ( is_wp_error( $response ) ) {
			$this->log( $channel, $response->get_error_message() );
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 > $code || 300 <= $code ) {
			$this->log( $channel, $code . ' ' . wp_remote_retrieve_body( $response ) );
			return false;
		}
		return true;
	}

	/**
	 * embed を整える
	 *
	 * 不正な URL が1つでもあると 400 になって通知ごと失われるので、空の項目は取り除く。
	 *
	 * @param array $embed Discord 形式の embed。
	 * @return array
	 */
	private function format_embed( $embed ) {
		$formatted = [
			'title'       => $this->truncate( $this->decode( $embed['title'] ?? '' ), 256 ),
			'url'         => $this->clean_url( $embed['url'] ?? '' ),
			'description' => $this->truncate( $this->decode( $embed['description'] ?? '' ), 4096 ),
			'color'       => $embed['color'] ?? null,
		];
		$name      = $this->truncate( $this->decode( $embed['author']['name'] ?? '' ), 256 );
		if ( '' !== $name ) {
			$formatted['author'] = array_filter( [
				'name' => $name,
				'url'  => $this->clean_url( $embed['author']['url'] ?? '' ),
			], 'strlen' );
		}
		$thumbnail = $this->clean_url( $embed['thumbnail']['url'] ?? '' );
		if ( '' !== $thumbnail ) {
			$formatted['thumbnail'] = [ 'url' => $thumbnail ];
		}
		return array_filter( $formatted, function ( $value ) {
			return null !== $value && '' !== $value;
		} );
	}

	/**
	 * http(s) の URL だけを通す
	 *
	 * @param mixed $url URL。
	 * @return string
	 */
	private function clean_url( $url ) {
		return $url ? esc_url_raw( (string) $url, [ 'http', 'https' ] ) : '';
	}

	/**
	 * Discord は HTML エンティティを解釈しないので戻す
	 *
	 * @param mixed $text 文字列。
	 * @return string
	 */
	private function decode( $text ) {
		return html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * 上限に収まるように切る
	 *
	 * @param string $text 文字列。
	 * @param int    $max  上限の文字数。
	 * @return string
	 */
	private function truncate( $text, $max ) {
		return mb_strlen( $text, 'UTF-8' ) > $max ? mb_substr( $text, 0, $max - 1, 'UTF-8' ) . '…' : $text;
	}

	/**
	 * エラーログに残す
	 *
	 * @param string $channel チャンネルキー。
	 * @param string $reason  理由。
	 */
	private function log( $channel, $reason ) {
		// cURL のエラー文には URL が含まれることがある。
		$reason = preg_replace( '#https?://[^\s"\']+#', '[URL]', $reason );
		error_log( sprintf( '[Discord] %s: %s', $channel, mb_substr( $reason, 0, 200, 'UTF-8' ) ) );
	}
}
