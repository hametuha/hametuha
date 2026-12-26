<?php
/**
 * Discord の招待リンクのテスト
 *
 * @package Hametuha
 */

use Hametuha\Hooks\DiscordInvitation;

/**
 * src/Hametuha/Hooks/DiscordInvitation.php
 */
class Test_DiscordInvitation extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		DiscordInvitation::get_instance()->register_setting();
	}

	private function block() {
		return hameplate( 'templates/dashboard/block', 'discord', [], false );
	}

	public function test_button_uses_saved_url() {
		$this->assertStringNotContainsString( '参加する', $this->block(), '未設定ならボタンを出さない' );
		update_option( DiscordInvitation::OPTION, ' https://discord.gg/AbC-123 ' );
		$this->assertSame( 'https://discord.gg/AbC-123', DiscordInvitation::url() );
		$this->assertStringContainsString( 'href="https://discord.gg/AbC-123"', $this->block() );
		update_option( DiscordInvitation::OPTION, '' );
		$this->assertStringNotContainsString( '参加する', $this->block(), '空にすれば止められる' );
	}

	/**
	 * @dataProvider invalid_urls
	 */
	public function test_invalid_url_keeps_current( $url ) {
		update_option( DiscordInvitation::OPTION, 'https://discord.com/invite/abc' );
		update_option( DiscordInvitation::OPTION, $url );
		$this->assertSame( 'https://discord.com/invite/abc', DiscordInvitation::url() );
	}

	public function invalid_urls() {
		return [
			[ 'javascript:alert(1)' ],
			[ 'http://discord.gg/abc' ],
			[ 'https://discord.gg.example.com/abc' ],
			[ 'https://example.com/https://discord.gg/abc' ],
			[ null ],
			[ [ 'https://discord.gg/abc' ] ],
		];
	}
}
