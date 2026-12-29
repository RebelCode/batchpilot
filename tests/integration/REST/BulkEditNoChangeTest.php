<?php
namespace BatchPilot\Tests\Integration\REST;

use BatchPilot\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_REST_Server;

final class BulkEditNoChangeTest extends TestCase {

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

	private const OLD_DATE = '2025-12-31 23:30:00';

	public function test_edit_with_no_change_cannot_run(): void {
		$id = $this->undated( 'draft' );

		foreach ( [ [], [ 'shift_dates_days' => 0 ] ] as $params ) {
			$run = $this->run_body( $params );

			$preview = $this->post( 'preview', $run );
			$this->assertSame( 200, $preview->get_status() );
			$this->assertSame( 1, $preview->get_data()['count'] );
			$this->assertSame( '', $preview->get_data()['preview_token'] );
			$this->assertNotEmpty( $preview->get_data()['warnings'] );

			$run['preview_token'] = $preview->get_data()['preview_token'];
			$this->assertNotSame( 200, $this->post( 'execute', $run )->get_status() );

			$command = new \BatchPilot\CLI\EditCommand( \BatchPilot\Plugin::instance()->get( 'execution.service' ) );
			$this->assertSame( 2, $command->run( isset( $params['shift_dates_days'] ) ? [ 'shift-dates' => '0' ] : [] )['exit_code'] );
		}

		$this->assertSame( self::OLD_DATE, get_post( $id )->post_date );
		$this->assertSame( [], \BatchPilot\Plugin::instance()->get( 'execution.service' )->recent_operations( 10, 0 ) );
	}

	public function test_queued_run_with_no_change_writes_nothing(): void {
		$id        = $this->undated( 'draft' );
		$execution = \BatchPilot\Plugin::instance()->get( 'execution.service' );

		$result = $execution->run_sync( $execution->record( 'post', 'edit', 0, [], [] ) );

		$this->assertSame( 0, $result->succeeded() );
		$this->assertSame( self::OLD_DATE, get_post( $id )->post_date );
	}

	public function test_other_changes_and_their_undo_leave_undated_drafts_dated_as_before(): void {
		$ids = [ $this->undated( 'draft' ), $this->undated( 'pending' ) ];
		$run = $this->run_body( [ 'comment_status' => 'closed' ] );

		$run['preview_token'] = $this->post( 'preview', $run )->get_data()['preview_token'];
		$response             = $this->post( 'execute', $run );
		$this->assertSame( 2, $response->get_data()['batch']['succeeded'] );
		foreach ( $ids as $id ) {
			$this->assertSame( 'closed', get_post( $id )->comment_status );
			$this->assertSame( self::OLD_DATE, get_post( $id )->post_date );
			$this->assertSame( '0000-00-00 00:00:00', get_post( $id )->post_date_gmt );
		}

		$this->post( 'operations/' . $response->get_data()['operation_id'] . '/undo' );
		foreach ( $ids as $id ) {
			$this->assertSame( 'open', get_post( $id )->comment_status );
			$this->assertSame( self::OLD_DATE, get_post( $id )->post_date );
		}
	}

	private function undated( string $status ): int {
		$id = self::factory()->post->create(
			[
				'post_status'    => $status,
				'post_date'      => self::OLD_DATE,
				'comment_status' => 'open',
			]
		);
		$this->assertSame( '0000-00-00 00:00:00', get_post( $id )->post_date_gmt );
		return $id;
	}

	/**
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 */
	private function run_body( array $params ): array {
		return [
			'target'    => 'post',
			'operation' => 'edit',
			'filters'   => [ 'status' => [ 'draft', 'pending' ] ],
			'params'    => $params,
		];
	}

	private function post( string $route, array $body = [] ) {
		$request = new WP_REST_Request( 'POST', '/batchpilot/v1/' . $route );
		$request->set_body_params( $body );
		return $this->server->dispatch( $request );
	}
}
