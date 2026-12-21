<?php
namespace Academy\API\Authorization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_REST_Posts_Controller;
use WP_Error;

/**
 * FAQ groups are an admin library. The storefront renders them in PHP, so
 * nobody else needs to read them over REST (a group can name unpublished
 * courses in its rules).
 */
class FaqController extends WP_REST_Posts_Controller {

	public function __construct() {
		parent::__construct( 'academy_faqs' );
	}

	public function get_items_permissions_check( $request ) {
		return $this->check_admin() ? parent::get_items_permissions_check( $request ) : $this->forbidden();
	}

	public function get_item_permissions_check( $request ) {
		return $this->check_admin() ? parent::get_item_permissions_check( $request ) : $this->forbidden();
	}

	private function check_admin() {
		return current_user_can( 'manage_options' );
	}

	private function forbidden() {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'academy' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}
}
