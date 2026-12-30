<?php
namespace BatchPilot\Tests\Integration\REST;

use BatchPilot\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_REST_Server;

final class InvalidFiltersTest extends TestCase {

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

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function invalid_filters(): array {
		return [
			'hash before an ID'     => [ [ 'ids' => [ '#1328' ] ] ],
			'letters as an ID'      => [ [ 'ids' => [ 'abc' ] ] ],
			'two IDs with no comma' => [ [ 'ids' => [ '1328 1329' ] ] ],
			'term name'             => [
				[
					'taxonomy' => [
						'taxonomy' => 'category',
						'term_ids' => [ 'News' ],
					],
				],
			],
			'no term IDs'           => [
				[
					'taxonomy' => [
						'taxonomy' => 'category',
						'term_ids' => [],
					],
				],
			],
			'unknown taxonomy'      => [
				[
					'taxonomy' => [
						'taxonomy' => 'categroy',
						'term_ids' => [ 1 ],
					],
				],
			],
			'unknown status'        => [ [ 'status' => [ 'publsh' ] ] ],
			'author name'           => [ [ 'author' => 'admin' ] ],
			'parent name'           => [ [ 'post_parent' => 'about' ] ],
			'unparseable date'      => [ [ 'modified_before' => 'abc' ] ],
			'text as a yes/no'      => [ [ 'has_comments' => 'abc' ] ],
			'blank search'          => [ [ 'search' => '   ' ] ],
			'custom field, no key'  => [
				[
					'meta' => [
						'key'     => '',
						'compare' => '=',
						'value'   => 'x',
					],
				],
			],
			'other post type'       => [ [ 'post_type' => 'page' ] ],
			'unknown filter'        => [ [ 'id' => [ 1 ] ] ],
		];
	}

	/**
	 * @dataProvider invalid_filters
	 * @param array<string, mixed> $filters
	 */
	public function test_invalid_filter_is_rejected_and_matches_nothing( array $filters ): void {
		self::factory()->post->create_many( 3 );

		$response = $this->post( 'preview', $this->run_body( $filters ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'bp.filters.invalid', $response->get_data()['code'] );

		$target = new \BatchPilot\Targets\PostTarget( 'post' );
		$args   = \BatchPilot\Contracts\QueryArgs::from_array( $filters );
		$this->assertSame( [], $target->query( $args ) );
		$this->assertSame( 0, $target->count( $args ) );
	}

	public function test_filter_that_resolves_to_nothing_matches_nothing(): void {
		self::factory()->post->create_many( 3 );

		foreach ( [ [ 'ids' => [] ], [ 'status' => [] ] ] as $filters ) {
			$response = $this->post( 'preview', $this->run_body( $filters ) );
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( 0, $response->get_data()['count'] );
		}
	}

	public function test_valid_filters_still_match(): void {
		$id = self::factory()->post->create();
		self::factory()->post->create_many( 2 );

		$response = $this->post(
			'preview',
			$this->run_body(
				[
					'ids'            => [ (string) $id ],
					'status'         => [ 'publish' ],
					'post_type'      => 'post',
					'modified_after' => '2000-01-01',
					'has_comments'   => false,
					'post_parent'    => 0,
					'taxonomy'       => [
						'taxonomy' => 'category',
						'term_ids' => [ 1 ],
					],
				]
			)
		);

		$this->assertSame( 1, $response->get_data()['count'] );
	}

	public function test_cli_rejects_a_mistyped_id_instead_of_dropping_it(): void {
		$id      = self::factory()->post->create();
		$command = new \BatchPilot\CLI\DuplicateCommand( \BatchPilot\Plugin::instance()->get( 'execution.service' ) );

		foreach ( [ 'abc', "{$id},#2" ] as $ids ) {
			$result = $command->run( [ 'ids' => $ids ] );
			$this->assertSame( 1, $result['exit_code'] );
			$this->assertStringContainsString( 'bp.filters.invalid', $result['output'] );
		}
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	private function run_body( array $filters ): array {
		return [
			'target'    => 'post',
			'operation' => 'delete',
			'filters'   => $filters,
			'params'    => [ 'permanent' => false ],
		];
	}

	private function post( string $route, array $body = [] ) {
		$request = new WP_REST_Request( 'POST', '/batchpilot/v1/' . $route );
		$request->set_body_params( $body );
		return $this->server->dispatch( $request );
	}
}
