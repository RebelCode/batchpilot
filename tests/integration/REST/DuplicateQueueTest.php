<?php
namespace BatchPilot\Tests\Integration\REST;

use BatchPilot\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_REST_Server;

final class DuplicateQueueTest extends TestCase {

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

	public function test_the_same_operation_cannot_be_queued_twice(): void {
		add_filter( 'batchpilot_async_threshold', static fn () => 2 );
		self::factory()->post->create_many( 3, [ 'post_status' => 'draft' ] );

		$first = $this->queue();
		$this->assertSame( 202, $first->get_status() );

		$second = $this->queue();
		$this->assertSame( 409, $second->get_status() );
		$this->assertSame( 'bp.execute.already_queued', $second->get_data()['code'] );
		$this->assertCount( 1, \BatchPilot\Plugin::instance()->get( 'execution.service' )->recent_operations( 10, 0 ) );

		// A run whose scheduled action is gone must not block the next one for ever.
		as_unschedule_all_actions( \BatchPilot\Execution\OperationRunner::HOOK );
		$this->assertSame( 202, $this->queue()->get_status() );
	}

	private function queue() {
		$run = [
			'target'    => 'post',
			'operation' => 'delete',
			'filters'   => [ 'status' => [ 'draft' ] ],
			'params'    => [ 'permanent' => false ],
		];

		$run['preview_token'] = $this->post( 'preview', $run )->get_data()['preview_token'];
		return $this->post( 'execute', $run );
	}

	private function post( string $route, array $body = [] ) {
		$request = new WP_REST_Request( 'POST', '/batchpilot/v1/' . $route );
		$request->set_body_params( $body );
		return $this->server->dispatch( $request );
	}
}
