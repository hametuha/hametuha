<?php
/**
 * ダッシュボードのDiscord案内
 *
 * 招待リンクは 設定 → ディスカッション で保存する。リポジトリは公開なので、ここに直接書かないこと。
 */

$invitation_url = \Hametuha\Hooks\DiscordInvitation::url();
?>
<p class="description">
	破滅派では<a href="https://discord.com/" target="_blank" rel="noopener">Discord</a>というチャットサービスを使って編集会議を行なっています。
	イベントの企画や今後の運営方針などに興味がある方はぜひご参加ください。
</p>
<p>
	<?php if ( $invitation_url ) : ?>
		<a class="btn btn-primary" href="<?php echo esc_url( $invitation_url ); ?>" target="_blank" rel="noopener noreferrer">参加する</a>
	<?php endif; ?>
	<a class="btn btn-outline-secondary" href="<?php echo esc_url( home_url( 'faq/what-is-discord/' ) ); ?>">くわしく</a>
</p>
