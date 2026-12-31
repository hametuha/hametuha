<?php
/**
 * ヘッダーなどのメタ情報に関する処理
 *
 */

/**
 * wp_titleを変更
 *
 * @param string $title
 * @param string $sep
 * @param string $seplocation
 *
 * @return string
 */
add_filter( 'wp_title', function ( $original_title, $sep, $seplocation ) {
	$sep = '｜';
	if ( is_front_page() ) {
		// フロントページ
		return implode( $sep, [ get_bloginfo( 'name' ), get_bloginfo( 'description' ) ] );
	} elseif ( is_singular( 'post' ) ) {
		// 投稿ページ
		return sprintf(
			'「%s」%s（%s, %s, %s年）',
			get_the_title( get_queried_object() ),
			hametuha_author_name( get_queried_object() ),
			hametuha_taxonomy_for_title( 'category', get_queried_object() ),
			get_bloginfo( 'name' ),
			mysql2date( 'Y', get_queried_object()->post_date )
		);
	} elseif ( is_singular( 'series' ) ) {
		// 連載
		$is_standalone = \Hametuha\Model\Series::get_instance()->is_standalone( get_queried_object_id() );
		return sprintf(
			// 単巻書籍は連載期間を持たないので、開始年を示すハイフンをつけない。
			$is_standalone ? '%s『%s』（%s, %d年, %s）' : '%s『%s』（%s, %d年-, %s）',
			hametuha_author_name( get_queried_object() ),
			get_the_title( get_queried_object() ),
			get_bloginfo( 'name' ),
			mysql2date( 'Y', get_queried_object()->post_date ),
			$is_standalone
				? '刊行済み'
				: ( \Hametuha\Model\Series::get_instance()->is_finished( get_queried_object_id() ) ? '完結' : '連載中' )
		);
	} elseif ( is_singular( 'news' ) ) {
		// ニュース
		return implode( $sep, [
			get_the_title( get_queried_object() ),
			hametuha_taxonomy_for_title( 'genre', get_queried_object() ) . 'ニュース',
			get_bloginfo( 'name' ),
		] );
	}
	// Is title replaced?
	$title = '';
	if ( is_category() ) {
		$title = get_queried_object()->name;
	} elseif ( is_tag() ) {
		$pos_type_obj = get_post_type_object( get_query_var( 'post_type' ) );
		$type         = $pos_type_obj ? $pos_type_obj->label : '作品';
		$title        = sprintf( 'タグ「%s」を含む%s', get_queried_object()->name, $type );
	} elseif ( is_ranking() ) {
		$title = ranking_title() . " {$sep} ";
	} elseif ( is_singular( 'info' ) ) {
		$title .= "おしらせ {$sep} ";
	} elseif ( is_singular( 'faq' ) ) {
		$title = get_the_title() . $sep . 'よくある質問';
	} elseif ( is_tax( 'faq_cat' ) ) {
		$title = sprintf(
			'%1$sに関するよくある質問',
			get_queried_object()->name
		);
	} elseif ( is_post_type_archive( 'announcement' ) ) {
		$title = '告知';
	} elseif ( is_singular( 'announcement' ) ) {
		$title = get_the_title( get_queried_object() ) . $sep . '告知';
	} elseif ( is_singular( 'anpi' ) ) {
		$author = get_queried_object()->post_author;
		$user   = get_userdata( $author );
		$title  = sprintf( '%sさんの安否情報 #%d（%s）', $user->display_name, get_queried_object_id(), mysql2date( get_option( 'date_format' ), get_queried_object()->post_date ) );
	} elseif ( is_singular( 'ideas' ) || is_post_type_archive( 'ideas' ) ) {
		$title .= 'アイデア';
	} elseif ( is_singular( 'thread' ) ) {
		$title = sprintf(
			'%s%s掲示板',
			get_the_title( get_queried_object() ),
			$sep
		);
	} elseif ( is_post_type_archive( 'thread' ) ) {
		$title = '掲示板';
	} elseif ( is_tax( 'topic' ) ) {
		$title = sprintf( 'トピック「%s」を含む掲示板', get_queried_object()->name );
	} elseif ( is_author() ) {
		// /lists/by/<user>/ では queried object が投稿タイプになるので、クエリの author から引く
		$user = get_userdata( (int) get_query_var( 'author' ) );
		if ( ! $user ) {
			return $original_title . get_bloginfo( 'name' );
		}
		$title = sprintf( is_post_type_archive( 'lists' ) ? '%sによる選書' : '%sの作品一覧', $user->display_name );
	} elseif ( is_search() ) {
		$title = sprintf( '「%s」の検索結果', get_search_query() );
	} elseif ( is_page() ) {
		$title = single_post_title( '', false );
	} else {
		// If no change applied, user original one.
		return $original_title . get_bloginfo( 'name' );
	}
	// Merge title.
	$titles = [ $title ];

	$titles[] = get_bloginfo( 'name' );
	return implode( $sep, $titles );
}, 10, 3 );

/**
 * Return taxonomy name combined with separator.
 *
 * @param string           $taxonomy Taxonomy name.
 * @param null|int|WP_Post $post     Post object.
 * @param string           $sep      Separator.
 * @return string
 */
function hametuha_taxonomy_for_title( $taxonomy, $post = null, $sep = '・' ) {
	$terms = get_the_terms( get_post( $post ), $taxonomy );
	return ( ! $terms || is_wp_error( $terms ) ) ? '' : implode( $sep, array_map( function ( $term ) {
		return $term->name;
	}, $terms ) );
}

/**
 * Faviconの表示
 */
function _hametuha_favicon() {
	?>
	<link rel="shortcut icon" href="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/favicon.ico"/>
	<?php
}
add_action( 'admin_head', '_hametuha_favicon' );
add_action( 'wp_head', '_hametuha_favicon' );

/**
 * OGPのprefixを取得する
 *
 * @return string
 */
function hametuha_get_ogp_type() {
	// TODO: 投稿タイプや条件によってOGPを変更する
	if ( is_front_page() ) {
		return 'og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# website: http://ogp.me/ns/website#';
	} else {
		return 'og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# article: http://ogp.me/ns/article#';
	}
}

/**
 * カノニカルを出力する
 *
 * @param string $url canonical URL
 * @return string
 */
function hametuha_canonical( $url ) {
	return sprintf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $url ) );
}

/**
 * 独自のクエリ変数で作っている一覧かどうか
 *
 * WordPress からは is_home() や投稿タイプのアーカイブに見えるので、
 * 条件分岐タグだけで URL を決めると別のページを指してしまう（#573）。
 * リライトルールを足したら、そのクエリ変数をここにも足す。
 *
 * @return bool
 */
function hametuha_is_custom_archive() {
	$vars = [
		'api_class', // プロフィールなど（Rest）
		'ranking',
		'reviewed_as',
		'reaction',
		'meta_filter', // 電子書籍
		'my-content', // 編集部おすすめ・自分のリスト
		'is_finished', // 完結済み作品
		'idea_type',
	];
	foreach ( $vars as $var ) {
		if ( get_query_var( $var ) ) {
			return true;
		}
	}
	// 0 が有効な値のもの（執筆者検索・自分のレビュー）
	foreach ( [ 'profile_name', 'reviewer' ] as $var ) {
		if ( is_numeric( get_query_var( $var ) ) ) {
			return true;
		}
	}
	// 投稿タイプごとの作者別一覧（/series/by/〇〇/ など）
	return is_post_type_archive() && is_author();
}

/**
 * 表示中の一覧ページの正規 URL を返す
 *
 * canonical と og:url の両方で使う。ページ番号は含まない。
 *
 * @return string 一覧でなければ空文字
 */
function hametuha_archive_url() {
	global $wp;
	if ( is_404() || is_search() || is_front_page() || is_singular() || get_query_var( 'hashboard' ) ) {
		return '';
	}
	$url = '';
	if ( hametuha_is_custom_archive() ) {
		// リライトルールで作った URL なので、パスがそのまま正規の URL になる。
		$path = preg_replace( '#/paged?/\d+$#', '', trim( (string) $wp->request, '/' ) );
		$url  = $path ? home_url( trailingslashit( $path ) ) : '';
	} elseif ( is_post_type_archive() ) {
		$post_types = (array) get_query_var( 'post_type' );
		$url        = get_post_type_archive_link( reset( $post_types ) );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$url = get_term_link( get_queried_object() );
	} elseif ( is_author() ) {
		$url = get_author_posts_url( get_queried_object_id() );
	} elseif ( is_home() ) {
		$url = hametuha_posts_page_url();
	}
	return is_string( $url ) ? $url : '';
}

/**
 * JetpackのOGPを消す
 *
 * @action wp_head
 */
add_action( 'wp_head', function () {
	remove_action( 'wp_head', 'jetpack_og_tags' );
}, 1 );

/**
 * OGPを出力する
 */
add_action( 'wp_head', function () {
	// ダッシュボード（hashboard）では出さない。
	// hashboard が自分で <title> を出す（テーマが title-tag 非対応のため）。ここでも出すと二重になり、
	// description・canonical も is_home() 扱いで新着一覧のものになってしまう。根本対応は #473。
	if ( get_query_var( 'hashboard' ) ) {
		return;
	}
	//初期値を設定
	$image    = get_template_directory_uri() . '/assets/img/facebook-logo-2016.png';
	$title    = wp_title( '|', false, 'right' );
	$url      = false;
	$type     = 'article';
	$creator  = '@hametuha';
	$desc     = '';
	$card     = 'summary';
	$author   = '';
	$twitters = [];

	// はめにゅーのときだけ画像を設定
	if ( is_hamenew() ) {
		$image = get_template_directory_uri() . '/assets/img/ogp/hamenew-ogp.png?201608';
	}
	//個別設定
	if ( is_front_page() ) {
		$url   = trailingslashit( get_bloginfo( 'url' ) );
		$type  = 'website';
		$page  = get_post( get_option( 'page_on_front' ) );
		$desc  = $page->post_excerpt;
		$image = wp_get_attachment_image_src( get_post_thumbnail_id( $page->ID ), 'full' )[0];
	} elseif ( 'kdp' === get_query_var( 'meta_filter' ) ) {
		$desc  = '破滅派初の電子書籍はAmazonのKindleで入手できます。';
		$image = get_stylesheet_directory_uri() . '/assets/img/jumbotron/kdp.jpg';
	} elseif ( is_author() ) {
		global $wp_query;
		$user   = get_userdata( $wp_query->query_vars['author'] );
		$type   = 'profile';
		$image  = preg_replace( "/^.*src=[\"']([^\"']+)[\"'].*$/", '$1', get_avatar( $user->ID, 300 ) );
		$desc   = str_replace( "\n", '', get_user_meta( $user->ID, 'description', true ) );
		$author = '<meta property="profile:username" content="' . $user->user_login . '" />';
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		$url  = get_permalink( $post );
		$desc = get_the_excerpt( $post );
		// 投稿権限のない人（掲示板の投稿者など）はプロフィールページが404になる。
		$author_url = user_can( $post->post_author, 'edit_posts' ) ? hametuha_author_url( $post->post_author ) : get_author_posts_url( $post->post_author );
		$author     = '<meta property="article:author" content="' . esc_url( $author_url ) . '" />';
		if ( $screen_name = get_user_meta( $post->post_author, 'twitter', true ) ) {
			$creator = '@' . $screen_name;
		}
		if ( is_singular( 'thread' ) ) {
			// Show avatar on thread.
			$image = preg_replace( "/^.*src=[\"']([^\"']+)[\"'].*$/", '$1', get_avatar( $post->post_author, 300 ) );
		} elseif ( has_post_thumbnail() ) {
			// Show thumbnail if set.
			if ( $src = wp_get_attachment_image_src( get_post_thumbnail_id(), 'full' ) ) {
				$image = $src[0];
				if ( $src[1] >= 696 ) {
					$card = 'summary_large_image';
				}
			}
			// Show product card
			if ( is_singular( 'series' ) ) {
				$series = \Hametuha\Model\Series::get_instance();
				if ( 2 === $series->get_status( $post->ID ) ) {
					// If this is e-book and sold...
					// $card               = 'product';
					$twitters['label1'] = '価格';
					$twitters['data1']  = '&yen;' . number_format( get_series_price( $post ) );
					if ( $subtitle = $series->get_subtitle( $post->ID ) ) {
						$twitters['label2'] = 'ジャンル';
						$twitters['data2']  = $subtitle;
					}
				}
			}
		} else {
			// 先頭にあるものを表示する
			$attachments = get_posts( [
				'post_parent'    => $post->ID,
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'posts_per_page' => 1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			] );
			foreach ( $attachments as $attachment ) {
				if ( $src = wp_get_attachment_image_src( $attachment->ID, 'full' ) ) {
					if ( ! is_hamenew() || $src[1] >= 696 ) {
						$image = $src[0];
					}
				}
			}
		}
	} elseif ( is_tax() || is_category() || is_tag() ) {
		$term = get_queried_object();
		$desc = $term->description;
	} elseif ( is_ranking() ) {
		$image = get_stylesheet_directory_uri() . '/assets/img/jumbotron/ranking.jpg';
	} elseif ( is_post_type_archive() ) {
		$post_obj = get_post_type_object( get_query_var( 'post_type' ) ?: 'post' );
		$desc     = $post_obj->description ?: '';
		$path     = '/assets/img/jumbotron/' . get_post_type() . '.jpg';
		if ( file_exists( get_stylesheet_directory() . $path ) ) {
			$image = get_stylesheet_directory_uri() . $path;
		}
	} elseif ( ( $class_name = get_query_var( 'api_class' ) ) ) {
		$class_name = str_replace( '\\\\', '\\', $class_name );
		if ( class_exists( $class_name ) && method_exists( $class_name::get_instance(), 'ogp' ) ) {
			$ogp    = $class_name::get_instance()->ogp( compact( 'image', 'title', 'url', 'type', 'desc', 'card', 'author' ) );
			$image  = $ogp['image'];
			$title  = $ogp['title'];
			$type   = $ogp['type'];
			$desc   = $ogp['desc'];
			$card   = $ogp['card'];
			$author = $ogp['author'];
		}
	} elseif ( is_home() ) {
		$desc = '破滅派の新着投稿一覧です。';
	}
	if ( ! $url ) {
		// 一覧は canonical と同じ URL にする。404などはアクセスされた URL のまま。
		$url = hametuha_archive_url() ?: home_url( trailingslashit( explode( '?', $_SERVER['REQUEST_URI'] )[0] ) );
	}
	$desc  = esc_attr( str_replace( "\n", '', $desc ) );
	$image = str_replace( '://s.', '://', $image );
	if ( ! $url || is_wp_error( $url ) ) {
		return;
	}
	$twitters = array_merge( [
		'card'    => $card,
		'site'    => '@hametuha',
		'domain'  => 'hametuha.com',
		'creator' => $creator,
		'title'   => $title,
		'desc'    => $desc,
		'image'   => $image,
	], $twitters );
	echo <<<HTML
<title>{$title}</title>
<meta name="description" content="{$desc}" />
<!-- OGP -->
<meta property="og:title" content="{$title}"/>
<meta property="og:url" content="{$url}" />
<meta property="og:image" content="{$image}" />
<meta property="og:description" content="{$desc}" />
<meta property="og:type" content="{$type}" />
{$author}
<meta property="article:publisher" content="https://www.facebook.com/hametuha.inc" />
<meta property="og:site_name" content="破滅派｜オンライン文芸誌" />
<meta property="og:locale" content="ja_jp" />
<meta property="fb:admins" content="1034317368" />
<meta property="fb:app_id" content="196054397143922" />
<meta property="fb:pages" content="196103120449777,112969535414323" />
<!-- twitter cards -->
HTML;
	foreach ( $twitters as $key => $content ) {
		printf( '<meta name="twitter:%s" content="%s" />', $key, $content );
	}
}, 1 );

/**
 * 検索エンジン対策
 *
 * 1. 特定の投稿で「検索エンジンに表示しない」がオンになっていたら、
 * noindexを出力する。
 * 2. 作者がスパムだったら検索エンジンに表示しない。
 * 3. ランキングの2ページ目以降と、作者への問い合わせページは noindex にする。
 *
 * @see wp_robots()
 * @parma string[] $robogts robots string.
 */
add_filter( 'wp_robots', function ( $robots ) {
	if ( is_singular( 'post' ) ) {
		if ( 'noindex' === get_post_meta( get_queried_object_id(), '_noindex', true ) ) {
			// 投稿が個別にnoindexになっている場合
			return wp_robots_sensitive_page( $robots );
		} elseif ( hametuha_user_has_flag( get_queried_object()->post_author, 'spam' ) ) {
			// 投稿の作者がspam認定
			return wp_robots_sensitive_page( $robots );
		}
	} elseif ( get_query_var( 'ranking' ) ) {
		$noindex = false;
		switch ( get_query_var( 'ranking' ) ) {
			case 'best':
			case 'weekly':
			case 'monthly':
			case 'daily':
				// 歴代ランキング、ウィークリーははトップ以外noindex
				if ( 1 < get_query_var( 'paged' ) ) {
					$noindex = true;
				}
				break;
			case 'top':
				// トップはオーケー
				break;
		}
		if ( $noindex ) {
			return wp_robots_no_robots( $robots );
		}
	} elseif ( is_page( 'inquiry/for-author' ) ) {
		// 作者への問い合わせは ?work=作品ID で作品の数だけ URL があり、
		// クローラーに辿られて負荷になっていた（#491）。検索に出す意味も無い
		return wp_robots_no_robots( $robots );
	}
	return $robots;
} );

/**
 * アーカイブページでカノニカルを出力
 *
 * 1. カテゴリー、タグ、タクソノミーのアーカイブページでカノニカルを出力
 * 2. rel=prev, rel=next を出力
 */
add_action( 'wp_head', function () {
	global $wp_query;
	$url = hametuha_archive_url();
	if ( ! $url ) {
		return;
	}
	$paged = (int) get_query_var( 'paged' );
	// If paged, add page number.
	if ( 1 < $paged ) {
		$url = sprintf( '%s/page/%d/', untrailingslashit( $url ), $paged );
	}
	echo hametuha_canonical( $url );
	// ページ送りのないページでは prev, next を出さない。
	if ( get_query_var( 'api_class' ) || is_ranking( 'top' ) || is_ranking( 'last_week' ) ) {
		return;
	}
	$max_page = (int) $wp_query->max_num_pages;
	if ( is_ranking() ) {
		// ランキングは表示するページ数に上限がある。
		$max_page = min( $max_page, hametuha_ranking_max_pagenum( $wp_query ) );
	}
	// prev, next.
	foreach ( [
		'next' => max( 1, $paged ) < $max_page ? get_next_posts_page_link() : false,
		'prev' => 1 < $paged ? get_previous_posts_page_link() : false,
	] as $key => $link ) {
		if ( $link ) {
			$link = explode( '?', $link )[0];
			printf( '<link rel="%s" href="%s" />', esc_attr( $key ), esc_url( $link ) );
		}
	}
}, 1 );

/**
 * 404を確実に出す
 */
add_action( 'template_redirect', function () {
	if ( is_404() ) {
		status_header( 404, get_status_header_desc( 404 ) );
	}
} );
