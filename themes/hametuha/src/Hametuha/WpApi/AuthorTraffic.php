<?php

namespace Hametuha\WpApi;

/**
 * Show user audiences
 *
 * @package hametuha
 */
class AuthorTraffic extends Pattern\AnalyticsPattern {

	/**
	 * @inheritDoc
	 */
	protected function get_route() {
		return 'stats/traffic/(?P<user_id>\d+|me|all)';
	}

	/**
	 * Returns audiences' info.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_get( $request ) {
		// Create date dimension
		$params  = [
			'start' => $request->get_param( 'from' ),
			'end'   => $request->get_param( 'to' ),
		];
		$user_id = $this->to_author_id( $request->get_param( 'user_id' ) );
		// Get all reports at once.
		$requests = [];
		foreach ( [ 'profile', 'source', 'referrer' ] as $key ) {
			$requests[ $key ] = $this->ga4->audiences_request( $key, $params['start'], $params['end'], $user_id );
		}
		$reports = $this->ga4->fetch_all( $requests );
		if ( is_wp_error( $reports ) ) {
			return $reports;
		}
		$response = [
			'start'        => $params['start'],
			'end'          => $params['end'],
			'source'       => $reports['source'],
			'contributors' => array_map( function ( $row ) use ( $user_id ) {
				$contributor = (int) $row[0];
				if ( ! $contributor ) {
					$author = __( 'ゲスト', 'hametuha' );
				} elseif ( 1 === $contributor ) {
					$author = __( '破滅派自動', 'hametuha' );
				} elseif ( $user_id === $contributor ) {
					$author = __( 'あなた', 'hametuha' );
				} elseif ( get_userdata( $contributor ) ) {
					$author = get_userdata( $contributor )->display_name;
				} else {
					$author = __( '退会したユーザー', 'hametuha' );
				}
				return [ $author, $contributor, $row[ count( $row ) - 1 ] ];
			}, $reports['referrer'] ),
			'profiles'     => $this->ga4->fill_dates( $reports['profile'], $params['start'], $params['end'] ),
		];

		return new \WP_REST_Response( $response, 200 );
	}
}
