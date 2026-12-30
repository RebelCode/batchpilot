<?php
namespace BatchPilot\Tests\Unit\REST;

use Brain\Monkey\Functions;
use BatchPilot\History\Operation;
use BatchPilot\Registry\OperationRegistry;
use BatchPilot\REST\OperationsController;
use BatchPilot\Tests\Unit\TestCase;

final class OperationsControllerUnitTest extends TestCase {

	public function test_waiting_run_reports_the_number_of_matched_items(): void {
		Functions\when( 'get_post_type_object' )->justReturn( null );
		Functions\when( 'get_option' )->justReturn( '' );
		Functions\when( 'wp_date' )->justReturn( '' );

		$class      = new \ReflectionClass( OperationsController::class );
		$controller = $class->newInstanceWithoutConstructor();
		$registry   = $class->getProperty( 'registry' );
		$registry->setAccessible( true );
		$registry->setValue( $controller, new OperationRegistry() );
		$serialize = $class->getMethod( 'serialize' );
		$serialize->setAccessible( true );

		$operation = Operation::from_row(
			[
				'id'              => 1,
				'type'            => 'delete',
				'target'          => 'post',
				'user_id'         => 0,
				'affected_count'  => 0,
				'status'          => 'pending',
				'created_at'      => '2026-01-01 00:00:00',
				'queued_ids_json' => '[4,5,6]',
			]
		);

		$this->assertSame( 3, $serialize->invoke( $controller, $operation )['affected_count'] );
	}
}
