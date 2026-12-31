<?php
/**
 * hampost compile の InDesign タグ付きテキスト変換をテストする
 *
 * 特に series の序文（_preface）を to_text() に通したときの
 * HTML → InDesign 段落スタイル変換を検証する。
 *
 * @feature-group series
 * @package Hametuha
 */

// phpunit の bootstrap は WP-CLI を読み込まないため、
// \WP_CLI_Command を継承する Command を生成できるようスタブを用意する。
if ( ! class_exists( 'WP_CLI_Command' ) ) {
	class WP_CLI_Command {}
}

/**
 * Test for Hametuha\Commands\Post::to_text()
 */
class Test_Post_Compile extends WP_UnitTestCase {

	/**
	 * @var \Hametuha\Commands\Post
	 */
	protected $command;

	/**
	 * @var ReflectionMethod
	 */
	protected $to_text;

	/**
	 * @var ReflectionMethod
	 */
	protected $inject;

	/**
	 * Set up
	 */
	public function setUp(): void {
		parent::setUp();
		$this->command = new \Hametuha\Commands\Post();
		$this->to_text = new ReflectionMethod( $this->command, 'to_text' );
		$this->to_text->setAccessible( true );
		$this->inject = new ReflectionMethod( $this->command, 'inject_link_footernotes' );
		$this->inject->setAccessible( true );
		$this->footernote = new ReflectionMethod( $this->command, 'to_footernote_text' );
		$this->footernote->setAccessible( true );
	}

	/**
	 * @var ReflectionMethod
	 */
	protected $footernote;

	/**
	 * 本文（リンク変換済み）から脚注タグ付きテキストを生成する。
	 *
	 * @param string      $html   変換前の本文 HTML。
	 * @param string|null $format 注番号書式（null で既定）。
	 * @return string
	 */
	protected function footernote_text( $html, $format = null ) {
		$post = new WP_Post( (object) [ 'post_content' => $this->inject( $html ), 'filter' => 'raw' ] );
		$args = [ $this->command, $post ];
		if ( null !== $format ) {
			$args[] = $format;
		}
		return $this->footernote->invokeArgs( $this->command, array_slice( $args, 1 ) );
	}

	/**
	 * inject_link_footernotes() を呼び出す。
	 *
	 * @param string $html
	 * @return string
	 */
	protected function inject( $html ) {
		return $this->inject->invoke( $this->command, $html );
	}

	/**
	 * post_content を持つだけの WP_Post を to_text() に通す。
	 *
	 * compile-series の序文パス
	 * （ new \WP_Post( (object) [ 'post_content' => $preface ] ) ）を再現する。
	 *
	 * @param string $html
	 * @return string
	 */
	protected function convert( $html ) {
		// compile() の序文パスと同じ形（filter=raw で合成 WP_Post を作る）。
		$post = new WP_Post( (object) [ 'post_content' => $html, 'filter' => 'raw' ] );
		return $this->to_text->invoke( $this->command, $post );
	}

	/**
	 * 注番号書式を指定して to_text() に通す。
	 *
	 * @param string $html
	 * @param string $format 注番号書式。
	 * @return string
	 */
	protected function convert_with_format( $html, $format ) {
		$post = new WP_Post( (object) [ 'post_content' => $this->inject( $html ), 'filter' => 'raw' ] );
		return $this->to_text->invoke( $this->command, $post, '', $format );
	}

	/**
	 * blockquote が InDesign の BlockQuote 段落スタイルに変換されること。
	 */
	public function test_blockquote_converts_to_paragraph_style() {
		$html   = "<blockquote>\nこれは引用です。\n二行目の引用。\n</blockquote>\n本文の段落。";
		$result = $this->convert( $html );

		// 引用の各行が BlockQuote 段落スタイルになる
		$this->assertStringContainsString( '<ParaStyle:BlockQuote>これは引用です。', $result );
		$this->assertStringContainsString( '<ParaStyle:BlockQuote>二行目の引用。', $result );
		// 引用外の行は Normal 段落スタイルになる
		$this->assertStringContainsString( '<ParaStyle:Normal>本文の段落。', $result );
		// 生の HTML タグは残らない
		$this->assertStringNotContainsString( '<blockquote>', $result );
		$this->assertStringNotContainsString( '</blockquote>', $result );
	}

	/**
	 * <u> が InDesign の Underline 文字スタイルに変換されること。
	 */
	public function test_underline_converts_to_char_style() {
		$result = $this->convert( 'これは<u>下線</u>付きです。' );

		$this->assertStringContainsString( '<CharStyle:Underline>下線<CharStyle:>', $result );
		// 生の HTML タグは残らない（InDesign は未知のタグで取り込みエラーになる）。
		$this->assertStringNotContainsString( '<u>', $result );
		$this->assertStringNotContainsString( '</u>', $result );
	}

	/**
	 * 空の <u></u> でも生タグが残らないこと。
	 *
	 * TinyMCE は装飾を解除した跡に空タグを残すことがある。文字数ゼロに
	 * 文字スタイルが当たるだけで組版上の影響はないが、生タグが残ると
	 * InDesign 側で取り込みエラーになるため変換されている必要がある。
	 */
	public function test_empty_underline_leaves_no_raw_tag() {
		$result = $this->convert( '空タグ<u></u>のテスト。' );

		$this->assertStringNotContainsString( '<u>', $result );
		$this->assertStringNotContainsString( '</u>', $result );
	}

	/**
	 * 安全網: 変換表に無い HTML タグが生のまま残らないこと。
	 *
	 * InDesign は `<` をタグの開始として読むため、未知のタグが残ると取り込み
	 * エラーになる。装飾は失われてもテキストは残り、取り込みは通る状態にする。
	 *
	 * @dataProvider unconverted_html_provider
	 *
	 * @param string $html 変換対象の HTML。
	 * @param string $text 残っていてほしいテキスト。
	 */
	public function test_unconverted_html_is_stripped( $html, $text ) {
		$result = $this->convert( $html );

		$this->assertStringContainsString( $text, $result );
		// タグらしきものが残っていないこと（InDesign タグ以外の < が無い）。
		$this->assertDoesNotMatchRegularExpression(
			'#</?(?!CharStyle|ParaStyle|cMojiRuby|cRubyString|cRuby)[a-zA-Z]#',
			$result
		);
	}

	/**
	 * @return array
	 */
	public function unconverted_html_provider() {
		return [
			// Mac のメモ・Word からの貼り付けで付く謎のクラス。
			'p class'    => [ '<p class="p1">貼り付けた段落</p>', '貼り付けた段落' ],
			'p style'    => [ '<p style="margin: 0px">余白付き段落</p>', '余白付き段落' ],
			'span 入れ子' => [ '<span style="color: red"><span class="s1">入れ子</span></span>', '入れ子' ],
			'属性付き li' => [ '<ul class="foo"><li class="bar">項目</li></ul>', '項目' ],
			'属性付き見出し' => [ '<h3 class="x">見出し</h3>', '見出し' ],
			'テーブル'   => [ '<table><tr><td>セル</td></tr></table>', 'セル' ],
			'定義リスト' => [ '<dl><dt>語</dt><dd>説明</dd></dl>', '説明' ],
			'br'         => [ '一行目<br />二行目', '二行目' ],
		];
	}

	/**
	 * 安全網が InDesign 自身のタグを壊さないこと。
	 *
	 * ここが壊れると全ての書き出しが無意味になるため、変換済みタグが
	 * そのまま残ることを明示的に検証する。
	 */
	public function test_safety_net_keeps_indesign_tags() {
		$html   = '<p class="p1"><strong>強調</strong>と<ruby>御霊<rp>(</rp><rt>みたま</rt><rp>)</rp></ruby>と<u>下線</u></p>';
		$result = $this->convert( $html );

		$this->assertStringContainsString( '<ParaStyle:Normal>', $result );
		$this->assertStringContainsString( '<CharStyle:Strong>強調<CharStyle:>', $result );
		$this->assertStringContainsString( '<CharStyle:Underline>下線<CharStyle:>', $result );
		$this->assertStringContainsString(
			'<cMojiRuby:0><cRuby:1><cRubyString:みたま>御霊<cMojiRuby:><cRuby:><cRubyString:>',
			$result
		);
		// 生の <p class="p1"> だけが落ちている。
		$this->assertStringNotContainsString( '<p ', $result );
	}

	/**
	 * ルビが <rp>（代替表示用の括弧）付きでも変換されること。
	 *
	 * エディタのルビ機能は <ruby>親<rp>(</rp><rt>ルビ</rt><rp>)</rp></ruby> の形を
	 * 出力する。<rp> の中身は組版では不要なので捨てる。
	 *
	 * @dataProvider ruby_provider
	 *
	 * @param string $html 変換対象の HTML。
	 */
	public function test_ruby_converts_with_and_without_rp( $html ) {
		$result = $this->convert( $html );

		$this->assertStringContainsString(
			'<cMojiRuby:0><cRuby:1><cRubyString:みたま>御霊<cMojiRuby:><cRuby:><cRubyString:>',
			$result
		);
		// 生の HTML タグは残らない（InDesign は未知のタグで取り込みエラーになる）。
		foreach ( [ '<ruby>', '</ruby>', '<rt>', '</rt>', '<rp>', '</rp>' ] as $tag ) {
			$this->assertStringNotContainsString( $tag, $result );
		}
	}

	/**
	 * @return array
	 */
	public function ruby_provider() {
		return [
			'rp なし' => [ '<ruby>御霊<rt>みたま</rt></ruby>' ],
			'rp あり' => [ '<ruby>御霊<rp>(</rp><rt>みたま</rt><rp>)</rp></ruby>' ],
			'rp 全角' => [ '<ruby>御霊<rp>（</rp><rt>みたま</rt><rp>）</rp></ruby>' ],
		];
	}

	/**
	 * <b> が B 文字スタイルに変換されること。
	 *
	 * <strong>（Strong）と使い分けられるよう、別スタイルに割り当てている。
	 */
	public function test_bold_converts_to_char_style() {
		$result = $this->convert( '<b>太字</b>と<strong>強調</strong>。' );

		$this->assertStringContainsString( '<CharStyle:B>太字<CharStyle:>', $result );
		// <strong> は従来どおり Strong のまま（使い分けが保たれる）。
		$this->assertStringContainsString( '<CharStyle:Strong>強調<CharStyle:>', $result );
		$this->assertStringNotContainsString( '<b>', $result );
		$this->assertStringNotContainsString( '</b>', $result );
	}

	/**
	 * 既知の制限: 文字スタイルの入れ子（例 <b><u>...</u></b>）は内側だけが効く。
	 *
	 * InDesign のタグ付きテキストは文字スタイルを重ねられず、後から現れた
	 * <CharStyle:...> が直前の指定を置き換える。実データ（#11408「円周率
	 * （旋律）」）に <b><u>...</u></b> があり、この場合は下線のみが適用される。
	 * 太字＋下線を両立させるには組み合わせ用の文字スタイルを用意する必要がある。
	 * 生タグは残らないので取り込みは通る。対応方針が決まるまでの記録。
	 */
	public function test_nested_char_styles_keep_inner_only() {
		$result = $this->convert( '<b><u>太字下線</u></b>' );

		// 生の HTML タグは残らない。
		$this->assertStringNotContainsString( '<b>', $result );
		$this->assertStringNotContainsString( '<u>', $result );
		// 内側（下線）が直前の B を置き換えるため、実際に効くのは下線のみ。
		$this->assertStringContainsString( '<CharStyle:B><CharStyle:Underline>太字下線<CharStyle:>', $result );
	}

	/**
	 * 段落の配置指定が Align 段落スタイルに変換されること。
	 *
	 * CSS の text-align と非推奨の align 属性を同等に扱う。
	 *
	 * @dataProvider paragraph_align_provider
	 *
	 * @param string $html     変換対象の HTML。
	 * @param string $expected 期待する段落スタイル。
	 */
	public function test_paragraph_align( $html, $expected ) {
		$result = $this->convert( $html );

		$this->assertStringContainsString( $expected, $result );
		// 生の <p> タグは残らない。
		$this->assertStringNotContainsString( '<p ', $result );
	}

	/**
	 * @return array
	 */
	public function paragraph_align_provider() {
		return [
			'style（スペースあり）' => [ '<p style="text-align: right;">右寄せ</p>', '<ParaStyle:AlignRight>右寄せ' ],
			'style（スペースなし）' => [ '<p style="text-align:center;">中央</p>', '<ParaStyle:AlignCenter>中央' ],
			'align 属性'           => [ '<p align="right">右寄せ</p>', '<ParaStyle:AlignRight>右寄せ' ],
			'align 属性（左）'     => [ '<p align="left">左寄せ</p>', '<ParaStyle:AlignLeft>左寄せ' ],
			'align 属性（中央）'   => [ '<p align="center">中央</p>', '<ParaStyle:AlignCenter>中央' ],
			// 両方ある場合はブラウザの描画と同じく CSS を優先する。
			'両方（CSS優先）'      => [ '<p style="text-align: right;" align="left">両方</p>', '<ParaStyle:AlignRight>両方' ],
			// style に他のプロパティが混ざっていても拾う。
			'複数プロパティ'       => [ '<p style="color: red; text-align: center;">混在</p>', '<ParaStyle:AlignCenter>混在' ],
		];
	}

	/**
	 * blockquote 内でインライン装飾（strong/em）が併用できること。
	 */
	public function test_blockquote_keeps_inline_styles() {
		$html   = "<blockquote>\n<strong>強調</strong>された引用。\n</blockquote>";
		$result = $this->convert( $html );

		$this->assertStringContainsString( '<ParaStyle:BlockQuote>', $result );
		$this->assertStringContainsString( '<CharStyle:Strong>強調<CharStyle:>', $result );
	}

	/**
	 * 既知の制限: 属性付き blockquote（例 <blockquote class="...">）は
	 * 変換されず生タグが残る。編集者は素の <blockquote> を書く必要がある。
	 *
	 * この挙動は現状仕様の記録であり、将来 to_text() を拡張する際の
	 * 回帰チェックポイントとなる。
	 */
	public function test_blockquote_with_attribute_is_not_converted() {
		$html   = '<blockquote class="wp-block-quote">属性付き引用。</blockquote>';
		$result = $this->convert( $html );

		// 現状は変換されず、生タグが残る（＝BlockQuote 段落スタイルにならない）
		$this->assertStringNotContainsString( '<ParaStyle:BlockQuote>', $result );
	}

	/**
	 * 本文の HTML エンティティが実体に戻ること。
	 *
	 * @dataProvider entity_provider
	 *
	 * @param string $html     変換前。
	 * @param string $expected 変換後の本文。
	 */
	public function test_entities_are_decoded( $html, $expected ) {
		$this->assertSame( '<ParaStyle:Normal>' . $expected, $this->convert( $html ) );
	}

	/**
	 * @return array[]
	 */
	public function entity_provider() {
		return [
			'メールの引用（#11408 の形）' => [ 'π &gt; <u>3.14</u> &gt; ...', 'π > <CharStyle:Underline>3.14<CharStyle:> > ...' ],
			'アンパサンドと引用符'         => [ '&quot;A&amp;B&quot; &#039;C&apos;', '"A&B" \'C\'' ],
			'ノーブレークスペース'         => [ 'A&nbsp;B', "A\u{00A0}B" ],
			'数値参照'                     => [ '&#8212;&#x2014;', '——' ],
			'二重エンコードは1段だけ戻る'  => [ '&amp;gt;', '&gt;' ],
			'エンティティでない &'         => [ 'a&b; R&D', 'a&b; R&D' ],
			// `<` のエスケープ規則が未確認のため、現状仕様として残す。
			'&lt; は残る'                  => [ '&lt;p&gt;と&#60;', '&lt;p>と&#60;' ],
		];
	}

	/**
	 * ルビの読みに含まれる &gt; がタグを途中で閉じないこと。
	 */
	public function test_entity_in_ruby_does_not_close_tag() {
		$result = $this->convert( '<ruby>大<rt>A&gt;B&amp;C</rt></ruby>' );
		$this->assertStringContainsString( '<cRubyString:A&gt;B&C>大', $result );
	}

	/**
	 * 脚注の &lt; が InDesign のタグの開始にならないこと。
	 */
	public function test_footernote_lt_does_not_open_tag() {
		$result = $this->footernote_text( '本文<small class="footernote-ref">a &lt;b&gt; &amp; c</small>' );
		$this->assertStringContainsString( 'a &lt;b> & c', $result );
	}

	/**
	 * リンクがアンカーテキスト＋脚注参照マーカーへ変換されること。
	 */
	public function test_link_becomes_footernote_ref() {
		$html   = '<a href="https://example.com/foo">破滅派</a>を参照。';
		$result = $this->inject( $html );

		$this->assertSame(
			'破滅派<small class="footernote-ref">https://example.com/foo</small>を参照。',
			$result
		);
	}

	/**
	 * URL 内の & が XML 安全にエスケープされること。
	 */
	public function test_link_url_is_xml_escaped() {
		$html   = '<a href="https://example.com/?a=1&b=2" target="_blank" rel="nofollow">記事</a>';
		$result = $this->inject( $html );

		$this->assertStringContainsString(
			'<small class="footernote-ref">https://example.com/?a=1&amp;b=2</small>',
			$result
		);
	}

	/**
	 * 内部アンカー（#foo）や href の無いリンクはテキストのみ残し、脚注化しないこと。
	 */
	public function test_internal_and_hrefless_links_are_not_footernoted() {
		$this->assertSame( '目次へ', $this->inject( '<a href="#toc">目次へ</a>' ) );
		$this->assertSame( '名前', $this->inject( '<a name="anchor">名前</a>' ) );
	}

	/**
	 * リンク由来の脚注が to_text() で *N に変換され、本文に脚注参照が出ること。
	 */
	public function test_link_footernote_appears_in_text_body() {
		$html   = '<a href="https://example.com/">リンク</a>のテスト。';
		$post   = new WP_Post( (object) [ 'post_content' => $this->inject( $html ), 'filter' => 'raw' ] );
		$result = $this->to_text->invoke( $this->command, $post );

		// アンカーテキストは残り、URL は *1 の注番号（半角スペース親文字＋ルビ）になる。
		$this->assertStringContainsString( 'リンク' . $this->body_ref( 1 ), $result );
		// 生のリンクタグや URL は本文に残らない。
		$this->assertStringNotContainsString( '<a ', $result );
		$this->assertStringNotContainsString( 'https://example.com', $result );
	}

	/**
	 * 本文中に出力される注番号（半角スペースを親文字にしたルビ）の期待値。
	 *
	 * @param int $n 注番号。
	 * @return string
	 */
	protected function body_ref( $n, $format = '＊%d' ) {
		// 文字スタイルはルビの外側（ルビを閉じてから CharStyle を解除する）。
		return sprintf(
			'<CharStyle:FooterNoteRef><cMojiRuby:0><cRuby:1><cRubyString:%s> <cMojiRuby:><cRuby:><cRubyString:><CharStyle:>',
			sprintf( $format, $n )
		);
	}

	/**
	 * 既存の脚注とリンク脚注が文書順で一貫した連番になり、
	 * 本文の *N と脚注リストの項目数・順序が一致すること（整合性の核）。
	 */
	public function test_existing_footernote_and_link_share_sequential_numbering() {
		$html = implode( '', [
			'序文。<small class="footernote-ref">これは既存の脚注</small>',
			'途中に<a href="https://example.com/link">リンク</a>があり、',
			'最後にもう一つ<small class="footernote-ref">二つ目の脚注</small>。',
		] );

		$injected = $this->inject( $html );
		$post     = new WP_Post( (object) [ 'post_content' => $injected, 'filter' => 'raw' ] );

		// 本文側: 文書順で *1（既存脚注）→ *2（リンク）→ *3（既存脚注）。
		$body = $this->to_text->invoke( $this->command, $post );
		$this->assertStringContainsString( $this->body_ref( 1 ), $body );
		$this->assertStringContainsString( 'リンク' . $this->body_ref( 2 ), $body );
		$this->assertStringContainsString( $this->body_ref( 3 ), $body );

		// リスト側: 同じ文書順で 3 項目生成され、2 番目にリンク URL が入る。
		$notes = hametuha_get_footer_notes( $post );
		$this->assertStringContainsString( 'id="footernote-1"', $notes );
		$this->assertStringContainsString( 'これは既存の脚注', $notes );
		$this->assertStringContainsString( 'id="footernote-2"', $notes );
		$this->assertStringContainsString( 'https://example.com/link', $notes );
		$this->assertStringContainsString( 'id="footernote-3"', $notes );
		$this->assertStringContainsString( '二つ目の脚注', $notes );
	}

	/**
	 * 通常脚注の本文注番号が、半角スペースを親文字にしたルビ形式で出力されること。
	 *
	 * InDesign で注番号（組版）にするための形式。文字スタイルのみの旧形式は使わない。
	 */
	public function test_body_footernote_ref_is_ruby_over_space() {
		$html   = '本文<small class="footernote-ref">脚注</small>。';
		$post   = new WP_Post( (object) [ 'post_content' => $html, 'filter' => 'raw' ] );
		$result = $this->to_text->invoke( $this->command, $post );

		// 親文字＝半角スペース、ルビ＝＊1（既定書式）。
		$this->assertStringContainsString( '本文' . $this->body_ref( 1 ), $result );
		// 本文はルビ形式で出るため、文字スタイルのみの平坦な注番号は残らない。
		$this->assertStringNotContainsString( '<CharStyle:FooterNoteRef>＊1<CharStyle:>', $result );
		$this->assertStringNotContainsString( '<CharStyle:FooterNoteRef>*1<CharStyle:>', $result );
		// 回帰防止: ルビを閉じる前に文字スタイルを解除する並び（InDesign でルビ終了タグ
		// 不一致エラーになる）が出ないこと。CharStyle 解除はルビ終了より後。
		$this->assertStringNotContainsString( '<CharStyle:><cMojiRuby:>', $result );
	}

	/**
	 * 脚注が XML ではなく InDesign タグ付きテキストで生成されること。
	 */
	public function test_footernote_is_tagged_text() {
		$html   = 'テキスト<small class="footernote-ref">これは脚注</small>。';
		$result = $this->footernote_text( $html );

		// タグ付きテキストのヘッダが付く。
		$this->assertStringStartsWith( '<UNICODE-MAC>', $result );
		// 段落スタイル + 脚注参照 + 本文。
		$this->assertStringContainsString( '<ParaStyle:FooterNote><CharStyle:FooterNoteRef>＊1<CharStyle:>これは脚注', $result );
		// XML の痕跡は残らない。
		$this->assertStringNotContainsString( '<?xml', $result );
		$this->assertStringNotContainsString( '<li', $result );
		$this->assertStringNotContainsString( '<ol', $result );
	}

	/**
	 * リンク由来の脚注が URL を本文として持つタグ付きテキストになること。
	 */
	public function test_link_footernote_tagged_text_contains_url() {
		$html   = '<a href="https://example.com/?a=1&b=2">記事</a>を参照。';
		$result = $this->footernote_text( $html );

		// & はエスケープされず実体に戻り、URL がそのまま脚注本文になる。
		$this->assertStringContainsString(
			'<ParaStyle:FooterNote><CharStyle:FooterNoteRef>＊1<CharStyle:>https://example.com/?a=1&b=2',
			$result
		);
	}

	/**
	 * 脚注本文中のインライン装飾が文字スタイルへ変換されること。
	 */
	public function test_footernote_inline_styles_converted() {
		$html   = '本文<small class="footernote-ref"><strong>強調</strong>付きの脚注</small>。';
		$result = $this->footernote_text( $html );

		$this->assertStringContainsString( '<CharStyle:Strong>強調<CharStyle:>付きの脚注', $result );
		// 生の HTML タグは残らない。
		$this->assertStringNotContainsString( '<strong>', $result );
	}

	/**
	 * 複数の脚注が文書順で連番のタグ付きテキスト行になること。
	 */
	public function test_multiple_footernotes_are_sequential_lines() {
		$html = implode( '', [
			'序<small class="footernote-ref">一</small>',
			'中<a href="https://example.com/x">リンク</a>',
			'末<small class="footernote-ref">三</small>',
		] );
		$result = $this->footernote_text( $html );

		$this->assertStringContainsString( '<CharStyle:FooterNoteRef>＊1<CharStyle:>一', $result );
		$this->assertStringContainsString( '<CharStyle:FooterNoteRef>＊2<CharStyle:>https://example.com/x', $result );
		$this->assertStringContainsString( '<CharStyle:FooterNoteRef>＊3<CharStyle:>三', $result );
	}

	/**
	 * 脚注が無い場合は空文字を返すこと。
	 */
	public function test_no_footernote_returns_empty() {
		$this->assertSame( '', $this->footernote_text( '脚注もリンクも無い本文。' ) );
	}

	/**
	 * 既定の注番号書式が全角アスタリスクであること（縦書き対応）。
	 */
	public function test_default_note_format_is_fullwidth_asterisk() {
		$body = $this->convert( '本文<small class="footernote-ref">脚注</small>。' );
		$this->assertStringContainsString( '<cRubyString:＊1>', $body );
		// 半角アスタリスクは使わない。
		$this->assertStringNotContainsString( '<cRubyString:*1>', $body );
	}

	/**
	 * --note-format 相当の書式指定が本文・脚注リストの双方に反映されること。
	 */
	public function test_note_format_option_applies_to_body_and_list() {
		$html = '本文<small class="footernote-ref">脚注</small>。';

		// 本文側: ルビが ［1］ になる。
		$body = $this->convert_with_format( $html, '［%d］' );
		$this->assertStringContainsString( $this->body_ref( 1, '［%d］' ), $body );
		$this->assertStringContainsString( '<cRubyString:［1］>', $body );

		// 脚注リスト側: 同じ書式で番号が出る。
		$notes = $this->footernote_text( $html, '［%d］' );
		$this->assertStringContainsString( '<CharStyle:FooterNoteRef>［1］<CharStyle:>脚注', $notes );
	}

	/**
	 * ダガー等の任意記号も書式指定できること。
	 */
	public function test_note_format_supports_arbitrary_symbol() {
		$body = $this->convert_with_format( '本文<small class="footernote-ref">脚注</small>。', '†%d' );
		$this->assertStringContainsString( '<cRubyString:†1>', $body );
	}
}
