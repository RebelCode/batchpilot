<?php
namespace BatchPilot\Tests\Integration\REST;

use BatchPilot\History\OperationRepository;
use BatchPilot\Tests\Integration\TestCase;

final class OperationsStatsTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		\BatchPilot\Database\Schema::install();
	}

	public function test_totals_count_every_operation_in_the_window_only(): void {
		global $wpdb;
		$repo   = new OperationRepository( $wpdb );
		$table  = $wpdb->prefix . 'batchpilot_operations';
		$before = $repo->totals_since( gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) );

		for ( $i = 0; $i < 120; $i++ ) {
			$wpdb->insert(
				$table,
				[
					'type'           => 'edit',
					'target'         => 'post',
					'user_id'        => 1,
					'affected_count' => 2,
					'status'         => 'completed',
					'created_at'     => gmdate( 'Y-m-d H:i:s', time() - 60 ),
				]
			);
		}
		$wpdb->insert(
			$table,
			[
				'type'           => 'edit',
				'target'         => 'post',
				'user_id'        => 1,
				'affected_count' => 50,
				'status'         => 'completed',
				'created_at'     => gmdate( 'Y-m-d H:i:s', time() - 2 * WEEK_IN_SECONDS ),
			]
		);

		$after = $repo->totals_since( gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) );

		$this->assertSame( 120, $after['operations'] - $before['operations'] );
		$this->assertSame( 240, $after['items'] - $before['items'] );
	}
}
