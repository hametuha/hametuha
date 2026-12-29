<?php
/**
 * 投稿のリストを取得する関数
 */

/**
 * 最新の投稿をユーザーの重複なく取得する
 *
 * @param int    $limit
 * @param string $post_type Default post.
 * @param int    $period
 *
 * @return array
 */
function hametuha_recent_posts( $limit = 5, $post_type = 'post', $period = 90 ) {
	$date = new DateTime( 'now', new DateTimeZone( wp_timezone_string() ) );
	$date->sub( new DateInterval( 'P' . $period . 'D' ) );
	$query = new WP_Query( [
		'post_type'          => $post_type,
		'post_status'        => 'publish',
		'posts_per_page'     => $limit * 5,
		'date_query'         => [
			[
				'after' => [
					'year'  => $date->format( 'Y' ),
					'month' => $date->format( 'm' ),
					'day'   => $date->format( 'd' ),
				],
			],
		],
		'author_not_flagged' => 'spam',
	] );

	return hametuha_one_post_per_author( $query->posts, $limit );
}

/**
 * 投稿の配列から、作者1人につき先頭の1本だけを残す
 *
 * SQL の GROUP BY で絞ると重いので、多めに取ってから PHP で間引く。
 *
 * @param WP_Post[] $posts 並び替え済みの投稿
 * @param int       $limit 残す本数
 *
 * @return WP_Post[]
 */
function hametuha_one_post_per_author( $posts, $limit = 5 ) {
	$picked = [];
	foreach ( $posts as $post ) {
		if ( isset( $picked[ $post->post_author ] ) ) {
			continue;
		}
		$picked[ $post->post_author ] = $post;
		if ( count( $picked ) >= $limit ) {
			break;
		}
	}

	return array_values( $picked );
}

/**
 * 合評会の優勝作品を、新しい順に作者の重複なく取得する
 *
 * @param int $limit
 *
 * @return WP_Post[]
 */
function hametuha_joint_review_winners( $limit = 5 ) {
	$query = new WP_Query( [
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => $limit * 5,
		'no_found_rows'  => true,
		'tax_query'      => [
			[
				'taxonomy' => 'qualification',
				'field'    => 'slug',
				'terms'    => 'joint-review-winner',
			],
		],
	] );

	return hametuha_one_post_per_author( $query->posts, $limit );
}

/**
 * ジャンル別の統計情報を返す
 *
 * @param int $limit
 *
 * @return array
 */
function hametuha_genre_static( $limit = 0 ) {
	$categories = get_terms( 'category' );
	$total      = 0;
	foreach ( $categories as &$cat ) {
		$total   += $cat->count;
		$cat->url = get_category_link( $cat );
	}
	usort( $categories, function ( $a, $b ) {
		if ( (int) $a->count === (int) $b->count ) {
			return 0;
		} else {
			return $a->count < $b->count ? 1 : - 1;
		}
	} );

	return [
		'total'      => $total,
		'categories' => $categories,
	];
}


/**
 * 最新のシリーズを取得する
 *
 * @param int $limit
 * @param int $period
 *
 * @return WP_Post[]
 */
function hametuha_recent_series( $limit = 5, $period = 90 ) {
	/** @var wpdb $wpdb */
	global $wpdb;
	$date   = wp_date( 'Y-m-d H:i:s', time() - 60 * 60 * 24 * $period );
	$rows   = $wpdb->get_results( $wpdb->prepare(
		<<<SQL
		select post_parent, COUNT(ID) AS children, MAX(post_date) AS latest
		FROM {$wpdb->posts}
		WHERE post_type = 'post'
		AND post_status = 'publish'
		AND post_date > %s
		AND post_parent != 0
		GROUP BY post_parent
		ORDER BY latest DESC
		LIMIT %d
SQL,
		$date,
		$limit * 2
	) );
	$series = [];
	foreach ( $rows as $row ) {
		$series[ $row->post_parent ] = $row;
	}
	if ( ! $series ) {
		return [];
	}
	$posts = get_posts( [
		'post_type'      => 'series',
		'post_status'    => 'publish',
		'post__in'       => array_keys( $series ),
		'orderby'        => 'post__in',
		'posts_per_page' => $limit,
	] );
	return array_map( function ( $post ) use ( $series ) {
		$post->children = $series[ $post->ID ]->children;
		return $post;
	}, $posts );
}
