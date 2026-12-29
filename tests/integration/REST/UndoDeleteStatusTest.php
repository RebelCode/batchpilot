<?php
namespace BatchPilot\Tests\Integration\REST;

use BatchPilot\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_REST_Server;

final class UndoDeleteStatusTest extends TestCase {

	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();
		\BatchPilot\Database\Schema::install();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );

		$role = get_role( 'administrator' );
		foreach ( \BatchPilot\Capabilities\Capabilities::ALL as $cap ) {
			$role->add_cap( $cap );
		}
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function test_undo_restores_each_previous_status(): void {
		$ids = [];
		foreach ( [ 'publish', 'pending', 'private', 'draft' ] as $status ) {
			$ids[ $status ] = self::factory()->post->create( [ 'post_status' => $status ] );
		}
		$run = [
			'target'    => 'post',
			'operation' => 'delete',
			'filters'   => [ 'ids' => array_values( $ids ) ],
			'params'    => [ 'permanent' => false ],
		];

		$run['preview_token'] = $this->post( 'preview', $run )->get_data()['preview_token'];
		$operation_id         = $this->post( 'execute', $run )->get_data()['operation_id'];
		foreach ( $ids as $id ) {
			$this->assertSame( 'trash', get_post_status( $id ) );
		}

		$this->assertSame( 200, $this->post( "operations/{$operation_id}/undo" )->get_status() );

		foreach ( $ids as $status => $id ) {
			$this->assertSame( $status, get_post_status( $id ) );
		}
		$this->assertFalse( has_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status' ) );
	}

	private function post( string $route, array $body = [] ) {
		$request = new WP_REST_Request( 'POST', '/batchpilot/v1/' . $route );
		$request->set_body_params( $body );
		return $this->server->dispatch( $request );
	}
}
