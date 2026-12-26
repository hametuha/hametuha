<?php

namespace Hametuha\Hooks;

use WPametu\Pattern\Singleton;

/**
 * Discord の招待リンク
 *
 * 設定 → ディスカッション で保存した URL を、ダッシュボード（ログインした人だけが見る画面）の「参加する」ボタンに使う。
 * 招待リンクは知っていれば誰でも参加できるので、公開ページやコード（リポジトリは公開）には書かないこと。
 * 荒らしなどで無効にしたときは、Discord で発行し直して設定を書き換える。
 *
 * @see https://github.com/hametuha/hametuha/issues/563
 */
class DiscordInvitation extends Singleton {

	/**
	 * option 名
	 */
	const OPTION = 'hametuha_discord_invitation_url';

	/**
	 * {@inheritDoc}
	 */
	protected function __construct( array $setting = array() ) {
		add_action( 'init', [ $this, 'register_setting' ] );
		add_action( 'admin_init', [ $this, 'add_field' ] );
	}

	/**
	 * 招待リンク
	 *
	 * @return string 未設定なら空文字。
	 */
	public static function url() {
		return (string) get_option( self::OPTION, '' );
	}

	/**
	 * Settings API に登録する
	 */
	public function register_setting() {
		register_setting( 'discussion', self::OPTION, [
			'type'              => 'string',
			'sanitize_callback' => [ $this, 'sanitize' ],
			'default'           => '',
		] );
	}

	/**
	 * 設定 → ディスカッション に入力欄を足す
	 */
	public function add_field() {
		add_settings_field( self::OPTION, 'Discordの招待リンク', [ $this, 'render' ], 'discussion', 'default', [
			'label_for' => self::OPTION,
		] );
	}

	/**
	 * Discord の招待リンクだけを受け付ける。違うものなら、いまの値を残してエラーを出す
	 *
	 * 空文字は「ボタンを消す」の意味で受け付ける。欄が送られなかったとき（null）や配列は、空文字と区別して弾く。
	 *
	 * @param mixed $input 入力値。
	 * @return string
	 */
	public function sanitize( $input ) {
		$url = is_string( $input ) ? trim( $input ) : null;
		if ( '' === $url || preg_match( '#\Ahttps://(discord\.gg|discord\.com/invite)/[A-Za-z0-9-]+\z#', (string) $url ) ) {
			return $url;
		}
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'invalid-url', 'Discordの招待リンクは https://discord.gg/ で始まるURLを入れてください。' );
		}
		return self::url();
	}

	/**
	 * 入力欄
	 */
	public function render() {
		?>
		<input type="url" class="regular-text" id="<?php echo esc_attr( self::OPTION ); ?>" name="<?php echo esc_attr( self::OPTION ); ?>" value="<?php echo esc_attr( self::url() ); ?>" placeholder="https://discord.gg/..." />
		<p class="description">
			ログインした人のダッシュボードに「参加する」ボタンとして表示します。空にするとボタンを出しません。
			Discordの招待リンクは既定で7日で切れるので、「無期限・回数無制限」で発行してください。
		</p>
		<?php
	}
}
