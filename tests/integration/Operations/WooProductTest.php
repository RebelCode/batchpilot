<?php
namespace BatchPilot\Tests\Integration\Operations;

use BatchPilot\Plugin;
use BatchPilot\Tests\Integration\TestCase;

/**
 * Runs with BATCHPILOT_TEST_WC=1 and WooCommerce installed next to the plugin.
 */
final class WooProductTest extends TestCase {

	private int $parent_id;
	private int $operation_id;
	/** @var int[] */
	private array $variation_ids = [];

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		\BatchPilot\Database\Schema::install();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( [ 'S', 'L' ] );
		$attribute->set_variation( true );
		$parent->set_attributes( [ $attribute ] );
		$parent->set_status( 'publish' );
		$this->parent_id = $parent->save();

		$this->variation_ids = [];
		foreach ( [
			'S' => '10',
			'L' => '12',
		] as $size => $price ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $this->parent_id );
			$variation->set_attributes( [ 'size' => $size ] );
			$variation->set_regular_price( $price );
			$variation->set_sku( 'SHIRT-' . $size );
			$variation->set_manage_stock( true );
			$variation->set_stock_quantity( 5 );
			$this->variation_ids[] = $variation->save();
		}
		\WC_Product_Variable::sync( $this->parent_id );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function snapshot(): array {
		global $wpdb;
		$ids     = array_merge( [ $this->parent_id ], $this->variation_ids );
		$in      = implode( ',', array_map( 'intval', $ids ) ); // phpcs:ignore -- Integers only.
		$product = wc_get_product( $this->parent_id );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$snapshot = [
			'posts'    => $wpdb->get_results( "SELECT ID, post_status, post_parent FROM {$wpdb->posts} WHERE ID IN ($in) ORDER BY ID", ARRAY_A ),
			'lookup'   => $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id IN ($in) ORDER BY product_id", ARRAY_A ),
			'children' => $product ? $product->get_children() : [],
			'visible'  => $product ? $product->get_visible_children() : [],
			'stock'    => $product ? $product->get_stock_status() : '',
			'price'    => $product ? $product->get_price() : '',
		];
		// phpcs:enable
		return $snapshot;
	}

	private function delete_parent( bool $permanent ): int {
		$execution = Plugin::instance()->get( 'execution.service' );
		$filters   = [ 'ids' => [ $this->parent_id ] ];
		$params    = [ 'permanent' => $permanent ];
		$preview   = $execution->preview( 'product', 'delete', $filters, $params );
		$this->assertTrue( $preview->is_ok() );
		$run = $execution->execute( 'product', 'delete', $filters, $params, $preview->preview_token(), Plugin::instance()->get( 'async.action_scheduler' ) );
		$this->assertIsArray( $run );
		$this->assertSame( 1, $run['batch']['succeeded'] );
		return $run['operation_id'];
	}

	public function test_undo_brings_a_variable_product_back_whole(): void {
		$before = $this->snapshot();
		$this->assertCount( 3, $before['posts'] );
		$this->assertCount( 3, $before['lookup'] );
		$this->assertCount( 2, $before['visible'] );

		$operation_id = $this->delete_parent( false );
		$this->assertSame( [ 'trash', 'trash', 'trash' ], array_column( $this->snapshot()['posts'], 'post_status' ) );

		$this->assertTrue( Plugin::instance()->get( 'execution.service' )->undo( $operation_id )->is_ok() );
		$this->assertEquals( $before, $this->snapshot() );
	}

	public function test_permanent_delete_removes_variations_and_lookup_rows(): void {
		$this->assertCount( 3, $this->snapshot()['lookup'] );

		$this->delete_parent( true );

		$after = $this->snapshot();
		$this->assertSame( [], $after['posts'] );
		$this->assertSame( [], $after['lookup'] );
	}
	public function test_permanent_delete_without_a_user_leaves_the_product_whole(): void {
		$before = $this->snapshot();
		wp_set_current_user( 0 );

		$operation = Plugin::instance()->get( 'operation.registry' )->get( 'delete' );
		$target    = Plugin::instance()->get( 'target.registry' )->get( 'product' );
		$result    = $operation->execute_batch( [ $this->parent_id ], [ 'permanent' => true ], $target );

		$this->assertSame( 1, $result->failed() );
		$this->assertStringContainsString( '--user', $result->item_errors()[ $this->parent_id ] );
		$this->assertEquals( $before, $this->snapshot() );
	}

	public function test_trash_and_undo_without_a_user_keep_the_product_whole(): void {
		$before = $this->snapshot();
		wp_set_current_user( 0 );

		$operation_id = $this->delete_parent( false );

		$this->assertTrue( Plugin::instance()->get( 'execution.service' )->undo( $operation_id )->is_ok() );
		$this->assertEquals( $before, $this->snapshot() );
	}

	public function test_bulk_edit_and_undo_keep_variations_and_lookup_rows(): void {
		$before    = $this->snapshot();
		$term      = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$execution = Plugin::instance()->get( 'execution.service' );
		$filters   = [ 'ids' => [ $this->parent_id ] ];
		$params    = [
			'set_status'   => 'draft',
			'taxonomy_add' => [
				'taxonomy' => 'product_cat',
				'term_ids' => [ $term ],
			],
		];

		$preview = $execution->preview( 'product', 'edit', $filters, $params );
		$run     = $execution->execute( 'product', 'edit', $filters, $params, $preview->preview_token(), Plugin::instance()->get( 'async.action_scheduler' ) );
		$this->assertSame( 1, $run['batch']['succeeded'] );

		$product = wc_get_product( $this->parent_id );
		$this->assertSame( 'draft', $product->get_status() );
		$this->assertContains( $term, $product->get_category_ids() );
		$this->assertEquals( $before['lookup'], $this->snapshot()['lookup'] );
		$this->assertSame( $before['children'], $this->snapshot()['children'] );

		$this->assertTrue( $execution->undo( $run['operation_id'] )->is_ok() );
		$this->assertEquals( $before, $this->snapshot() );
		$this->assertNotContains( $term, wc_get_product( $this->parent_id )->get_category_ids() );
	}
	/**
	 * @return int[] IDs of the copies.
	 */
	private function duplicate( array $params = [] ): array {
		$execution = Plugin::instance()->get( 'execution.service' );
		$filters   = [ 'ids' => [ $this->parent_id ] ];
		$preview   = $execution->preview( 'product', 'duplicate', $filters, $params );
		$run       = $execution->execute( 'product', 'duplicate', $filters, $params, $preview->preview_token(), Plugin::instance()->get( 'async.action_scheduler' ) );
		$this->assertSame( 1, $run['batch']['succeeded'] );
		$this->operation_id = $run['operation_id'];
		return $execution->find_operation( $this->operation_id )->affected_ids();
	}

	public function test_duplicate_copies_variations_stock_and_lookup_rows(): void {
		global $wpdb;
		$before = $this->snapshot();

		$ids = $this->duplicate(
			[
				'title_suffix'     => ' again',
				'include_children' => true,
			]
		);

		$this->assertCount( 1, $ids );
		$copy = wc_get_product( $ids[0] );
		$this->assertSame( 'Shirt again', $copy->get_name() );
		$this->assertSame( 'draft', $copy->get_status() );
		$this->assertSame( get_current_user_id(), (int) get_post_field( 'post_author', $ids[0] ) );

		$children = $copy->get_children();
		$this->assertCount( 2, $children );
		foreach ( $children as $child_id ) {
			$child = wc_get_product( $child_id );
			$this->assertStringStartsWith( 'SHIRT-', $child->get_sku() );
			$this->assertNotContains( $child->get_sku(), [ 'SHIRT-S', 'SHIRT-L' ] );
			$this->assertSame( 5, $child->get_stock_quantity() );
		}
		$in = implode( ',', array_map( 'intval', array_merge( $ids, $children ) ) );
		$this->assertSame( 3, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id IN ($in)" ) ); // phpcs:ignore -- Integers only.
		$this->assertEquals( $before, $this->snapshot() );
	}

	public function test_duplicate_leaves_excluded_meta_behind(): void {
		update_post_meta( $this->parent_id, '_dp_original', 'x' );

		$ids = $this->duplicate();

		$this->assertSame( '', get_post_meta( $ids[0], '_dp_original', true ) );
	}

	public function test_undo_duplicate_removes_the_copy_and_its_variations(): void {
		$ids      = $this->duplicate();
		$children = wc_get_product( $ids[0] )->get_children();
		$this->assertCount( 2, $children );

		// What shutdown does a moment after the request.
		sleep( 2 );
		\WC_Post_Data::do_deferred_product_sync();

		$undo = Plugin::instance()->get( 'execution.service' )->undo( $this->operation_id );

		$this->assertTrue( $undo->is_ok() );
		$this->assertNull( get_post( $ids[0] ) );
		foreach ( $children as $child_id ) {
			$this->assertNull( get_post( $child_id ) );
		}
	}

	public function test_undo_duplicate_without_a_user_leaves_the_copy_whole(): void {
		$ids = $this->duplicate();
		wp_set_current_user( 0 );

		$undo = Plugin::instance()->get( 'execution.service' )->undo( $this->operation_id );

		$this->assertFalse( $undo->is_ok() );
		$this->assertCount( 2, wc_get_product( $ids[0] )->get_children() );
	}
	public function test_rewrite_is_offered_for_a_post_and_not_for_a_product(): void {
		update_option( \BatchPilot\Admin\Settings::OPTION, [ 'copy_post_types' => [ 'post', 'product' ] ] );
		$product = get_post( $this->parent_id );
		$post    = self::factory()->post->create_and_get( [ 'post_status' => 'publish' ] );

		$this->assertArrayHasKey( 'batchpilot_rewrite', apply_filters( 'post_row_actions', [], $post ) );
		$actions = apply_filters( 'post_row_actions', [], $product );
		$this->assertArrayHasKey( 'batchpilot_copy', $actions );
		$this->assertArrayNotHasKey( 'batchpilot_rewrite', $actions );

		$catalog    = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/batchpilot/v1/catalog' ) )->get_data();
		$operations = array_column( $catalog['targets'], 'supported_operations', 'slug' );
		$this->assertContains( 'rewrite', $operations['post'] );
		$this->assertContains( 'duplicate', $operations['product'] );
		$this->assertNotContains( 'rewrite', $operations['product'] );
		$this->assertNotContains( 'republish', $operations['product'] );

		$preview = Plugin::instance()->get( 'execution.service' )->preview( 'product', 'rewrite', [ 'ids' => [ $this->parent_id ] ], [] );
		$this->assertFalse( $preview->is_ok() );
	}
}
