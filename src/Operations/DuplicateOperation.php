<?php
namespace BatchPilot\Operations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BatchPilot\Contracts\BatchResult;
use BatchPilot\Contracts\OperationInterface;
use BatchPilot\Contracts\PreviewResult;
use BatchPilot\Contracts\QueryArgs;
use BatchPilot\Contracts\TargetInterface;
use BatchPilot\Contracts\TracksAffectedIds;
use BatchPilot\Contracts\UndoResult;
use BatchPilot\Contracts\ValidationResult;
use BatchPilot\Duplication\PostCopier;
use BatchPilot\Errors\BatchPilotError;
use BatchPilot\History\OperationRepository;
use BatchPilot\PreviewToken\TokenGenerator;
use BatchPilot\PreviewToken\TokenStore;

final class DuplicateOperation implements OperationInterface, TracksAffectedIds {

	private const SAMPLE_SIZE    = 20;
	private const DEFAULT_SUFFIX = ' (Copy)';

	private TokenGenerator $token_generator;
	private TokenStore $token_store;
	private OperationRepository $operations;
	private PostCopier $copier;

	/** @var int[] */
	private array $last_new_ids = [];

	/** @return int[] */
	public function last_affected_ids(): array {
		return $this->last_new_ids;
	}

	/** @return int[] */
	public function last_new_ids(): array {
		return $this->last_new_ids;
	}

	public function __construct(
		TokenGenerator $token_generator,
		TokenStore $token_store,
		OperationRepository $operations,
		?PostCopier $copier = null
	) {
		$this->token_generator = $token_generator;
		$this->token_store     = $token_store;
		$this->operations      = $operations;
		$this->copier          = $copier ?? new PostCopier();
	}

	public function slug(): string {
		return 'duplicate';
	}

	public function label(): string {
		return __( 'Duplicate', 'batchpilot' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_params_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'target_status'    => [
					'type'        => 'string',
					'widget'      => 'post_status',
					'default'     => 'draft',
					'label'       => __( 'Status of duplicates', 'batchpilot' ),
					'description' => __( 'Status applied to newly created copies.', 'batchpilot' ),
				],
				'reassign_author'  => [
					'type'        => 'integer',
					'widget'      => 'user',
					'label'       => __( 'Author of duplicates', 'batchpilot' ),
					'description' => __( 'If set, the new copies will be assigned to this user. Leave empty to keep the original author.', 'batchpilot' ),
				],
				'title_suffix'     => [
					'type'        => 'string',
					'default'     => self::DEFAULT_SUFFIX,
					'label'       => __( 'Title suffix', 'batchpilot' ),
					'description' => __( 'Appended to each copied title so duplicates are easy to spot.', 'batchpilot' ),
				],
				'include_children' => [
					'type'        => 'boolean',
					'default'     => false,
					'label'       => __( 'Also duplicate child posts', 'batchpilot' ),
					'description' => __( 'Recursively duplicate child posts (such as sub-pages) along with each matched post.', 'batchpilot' ),
				],
			],
		];
	}

	/**
	 * @param array<string, mixed> $params
	 */
	public function validate( QueryArgs $args, array $params ): ValidationResult {
		if ( isset( $params['target_status'] ) ) {
			$status = (string) $params['target_status'];
			if ( null === get_post_status_object( $status ) ) {
				return ValidationResult::error(
					new BatchPilotError(
						'bp.params.invalid_status',
						'Unknown post status.',
						[ 'target_status' => $status ]
					)
				);
			}
		}

		if ( isset( $params['reassign_author'] ) ) {
			$user_id = (int) $params['reassign_author'];
			if ( $user_id <= 0 || false === get_userdata( $user_id ) ) {
				return ValidationResult::error(
					new BatchPilotError(
						'bp.params.invalid_author',
						'User not found.',
						[ 'reassign_author' => $user_id ]
					)
				);
			}
		}

		return ValidationResult::ok();
	}

	/**
	 * @param array<string, mixed> $params
	 */
	public function preview( QueryArgs $args, array $params, TargetInterface $target ): PreviewResult {
		$count      = $target->count( $args );
		$sample_ids = $target->query( $args, self::SAMPLE_SIZE, 0 );

		$payload = [
			'target'     => $target->slug(),
			'operation'  => $this->slug(),
			'filters'    => $args->to_array(),
			'params'     => $params,
			'sample_ids' => $sample_ids,
			'count'      => $count,
			// Binds the issued token to whoever previewed it, so a token (or its
			// underlying transient key) leaking or being handed to another equally-
			// capable user can't be replayed to execute on their behalf. See
			// ExecuteController::handle() for the matching re-check.
			'user_id'    => get_current_user_id(),
		];

		$token = $this->token_generator->generate( $payload );
		$this->token_store->store( $token, $payload );

		return PreviewResult::of( $count, $sample_ids, $token );
	}

	/**
	 * @param int[]                $ids
	 * @param array<string, mixed> $params
	 */
	public function execute_batch( array $ids, array $params, TargetInterface $target ): BatchResult {
		$this->last_new_ids = [];
		$target_status      = isset( $params['target_status'] ) ? (string) $params['target_status'] : 'draft';
		$reassign_author    = isset( $params['reassign_author'] ) ? (int) $params['reassign_author'] : 0;
		$title_suffix       = array_key_exists( 'title_suffix', $params ) ? (string) $params['title_suffix'] : self::DEFAULT_SUFFIX;

		$succeeded   = 0;
		$failed      = 0;
		$item_errors = [];

		// Defense in depth: see the matching comment in DeleteOperation::execute_batch().
		// batchpilot_duplicate gates whether this operation may run at all; this also
		// re-checks the native "create new post of this type" capability once up front
		// (it does not vary per row, since a Target is bound to a single post type).
		$has_create_cap = true;
		$param_denial   = null;
		if ( get_current_user_id() > 0 ) {
			$post_type_object = get_post_type_object( $target->slug() );
			$create_cap       = ( null !== $post_type_object && isset( $post_type_object->cap->create_posts ) )
				? (string) $post_type_object->cap->create_posts
				: 'edit_posts';
			$has_create_cap   = current_user_can( $create_cap );

			// The target status and author are applied to the copy, so they need the same
			// rights core asks for when publishing or assigning authorship by hand.
			if ( in_array( $target_status, [ 'publish', 'future', 'private' ], true )
				&& ! current_user_can( $post_type_object->cap->publish_posts ?? 'publish_posts' ) ) {
				$param_denial = __( 'Insufficient permissions to publish duplicates.', 'batchpilot' );
			} elseif ( $reassign_author > 0 && get_current_user_id() !== $reassign_author
				&& ! current_user_can( $post_type_object->cap->edit_others_posts ?? 'edit_others_posts' ) ) {
				$param_denial = __( 'Insufficient permissions to assign another author.', 'batchpilot' );
			}
		}

		foreach ( $ids as $id ) {
			$id     = (int) $id;
			$source = get_post( $id );
			if ( null === $source ) {
				++$failed;
				$item_errors[ $id ] = __( 'Post not found.', 'batchpilot' );
				continue;
			}

			if ( null !== $param_denial ) {
				++$failed;
				$item_errors[ $id ] = $param_denial;
				continue;
			}

			// Per-post edit check on the source, plus the one-time create check above.
			if ( get_current_user_id() > 0 && ( ! $has_create_cap || ! current_user_can( 'edit_post', $id ) ) ) {
				++$failed;
				$item_errors[ $id ] = __( 'Insufficient permissions to duplicate this item.', 'batchpilot' );
				continue;
			}

			$overrides  = [
				'post_title'  => $source->post_title . $title_suffix,
				'post_status' => $target_status,
				'post_author' => $reassign_author > 0 ? $reassign_author : (int) $source->post_author,
			];
			$is_product = 'product' === $source->post_type && class_exists( 'WooCommerce' );
			$new_id     = $is_product
				? $this->copy_product( $source, $overrides )
				: $this->copier->create_copy( $source, $overrides );
			if ( is_wp_error( $new_id ) ) {
				++$failed;
				$item_errors[ $id ] = $new_id->get_error_message();
				continue;
			}

			$this->last_new_ids[] = (int) $new_id;
			update_post_meta( (int) $new_id, '_bp_copy_stamp', get_post( (int) $new_id )->post_modified_gmt );
			/**
			 * Filters whether child posts are duplicated along with a source post.
			 *
			 * @param bool     $include Whether the include_children param was set.
			 * @param \WP_Post $source The post being duplicated.
			 */
			// A product's children are its variations, which WooCommerce has already copied.
			if ( apply_filters( 'batchpilot_duplicate_include_children', ! empty( $params['include_children'] ), $source ) && ! $is_product ) {
				$this->copy_children( $source, (int) $new_id, $target_status, $reassign_author, $title_suffix, [ $id ] );
			}
			++$succeeded;
		}

		return BatchResult::of( count( $ids ), $succeeded, $failed, $item_errors );
	}

	/**
	 * Copies a product with WooCommerce's own duplicator, which also handles variations,
	 * SKUs, stock and lookup rows.
	 *
	 * @param array{post_title: string, post_status: string, post_author: int} $overrides
	 * @return int|\WP_Error
	 */
	private function copy_product( \WP_Post $source, array $overrides ) {
		$product = wc_get_product( $source->ID );
		if ( ! $product ) {
			return new \WP_Error( 'bp.copy.no_product', __( 'WooCommerce could not load this product.', 'batchpilot' ) );
		}
		if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
		}

		$prepare = static function ( $duplicate, $original ) use ( $source, $overrides ): void {
			if ( (int) $original->get_id() === (int) $source->ID ) {
				$duplicate->set_name( $overrides['post_title'] );
				$duplicate->set_status( $overrides['post_status'] );
			}
		};
		$exclude = function ( $keys, $existing = [] ) use ( $source ): array {
			$patterns = $this->copier->excluded_meta_patterns( $source );
			$skip     = array_filter( (array) $existing, fn ( $key ) => $this->copier->is_excluded( (string) $key, $patterns ) );
			return array_merge( (array) $keys, array_values( $skip ) );
		};

		add_action( 'woocommerce_product_duplicate_before_save', $prepare, 10, 2 );
		add_filter( 'woocommerce_duplicate_product_exclude_meta', $exclude, 10, 2 );
		try {
			$duplicate = ( new \WC_Admin_Duplicate_Product() )->product_duplicate( $product );
			$new_id    = (int) $duplicate->get_id();
			do_action( 'woocommerce_product_duplicate', $duplicate, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		} catch ( \Exception $e ) {
			return new \WP_Error( 'bp.copy.insert_failed', $e->getMessage() );
		} finally {
			remove_action( 'woocommerce_product_duplicate_before_save', $prepare, 10 );
			remove_filter( 'woocommerce_duplicate_product_exclude_meta', $exclude, 10 );
		}

		// WooCommerce leaves the parent sync for shutdown, where it would look like a later
		// edit and stop Undo from removing the copy. Run it now.
		if ( $duplicate->is_type( 'variable' ) ) {
			\WC_Product_Variable::sync( $new_id );
			global $wc_deferred_product_sync;
			$wc_deferred_product_sync = array_diff( (array) $wc_deferred_product_sync, [ $new_id ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		}

		wp_update_post(
			[
				'ID'          => $new_id,
				'post_author' => $overrides['post_author'],
			]
		);

		do_action( 'batchpilot_post_copied', $new_id, $source );

		return $new_id;
	}

	/**
	 * @param int[] $seen Source IDs already copied, to stop a parent cycle.
	 */
	private function copy_children( \WP_Post $source, int $new_parent_id, string $status, int $author, string $suffix, array $seen ): void {
		$children = get_posts(
			[
				'post_parent'    => (int) $source->ID,
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			]
		);

		foreach ( $children as $child ) {
			$child_id = (int) $child->ID;
			if ( 'attachment' === $child->post_type || in_array( $child_id, $seen, true ) ) {
				continue;
			}
			if ( get_current_user_id() > 0 && ! current_user_can( 'edit_post', $child_id ) ) {
				continue;
			}

			$new_id = $this->copier->create_copy(
				$child,
				[
					'post_title'  => $child->post_title . $suffix,
					'post_status' => $status,
					'post_author' => $author > 0 ? $author : (int) $child->post_author,
					'post_parent' => $new_parent_id,
				]
			);
			if ( is_wp_error( $new_id ) ) {
				continue;
			}

			$this->last_new_ids[] = (int) $new_id;
			update_post_meta( (int) $new_id, '_bp_copy_stamp', get_post( (int) $new_id )->post_modified_gmt );
			$this->copy_children( $child, (int) $new_id, $status, $author, $suffix, array_merge( $seen, [ $child_id ] ) );
		}
	}

	public function supports_undo(): bool {
		return true;
	}

	public function undo( int $operation_id ): UndoResult {
		$op = $this->operations->find( $operation_id );
		if ( null === $op ) {
			return UndoResult::error(
				new BatchPilotError(
					'bp.undo.not_found',
					'Operation not found.',
					[ 'operation_id' => $operation_id ]
				)
			);
		}

		// WooCommerce only removes variations and lookup rows for a user who can delete posts.
		if ( 'product' === $op->target() && class_exists( 'WooCommerce' ) && ! current_user_can( 'delete_posts' ) ) {
			return UndoResult::error(
				new BatchPilotError(
					'bp.undo.needs_user',
					__( 'Run this as a user who can delete posts (WP-CLI: --user), so WooCommerce removes the variations too.', 'batchpilot' ),
					[ 'operation_id' => $operation_id ]
				)
			);
		}

		$restored = 0;
		$skipped  = 0;
		foreach ( $op->affected_ids() as $id ) {
			$id = (int) $id;
			if ( get_current_user_id() > 0 && ! current_user_can( 'delete_post', $id ) ) {
				continue;
			}
			$stamp = (string) get_post_meta( $id, '_bp_copy_stamp', true );
			$copy  = get_post( $id );
			if ( '' !== $stamp && null !== $copy && $copy->post_modified_gmt !== $stamp ) {
				++$skipped;
				continue;
			}
			if ( wp_delete_post( $id, true ) ) {
				++$restored;
			}
		}

		return UndoResult::of( $restored, $skipped );
	}
}
