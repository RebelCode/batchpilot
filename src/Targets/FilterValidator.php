<?php
namespace BatchPilot\Targets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BatchPilot\Contracts\QueryArgs;
use BatchPilot\Errors\BatchPilotError;

/**
 * A filter that WP_Query would ignore widens the match to everything, so anything
 * unusable is rejected here instead of being left out of the query.
 */
final class FilterValidator {

	/**
	 * @param string[] $allowed_keys  Filter keys the target accepts.
	 * @param string[] $meta_compares Comparisons the custom field filter accepts.
	 */
	public static function check( QueryArgs $args, array $allowed_keys, string $post_type, array $meta_compares = [] ): ?BatchPilotError {
		foreach ( $args->to_array() as $key => $value ) {
			$key     = (string) $key;
			$message = in_array( $key, $allowed_keys, true )
				? self::problem( $key, $value, $post_type, $meta_compares )
				/* translators: %s: filter key */
				: sprintf( __( 'Unknown filter: %s.', 'batchpilot' ), $key );

			if ( null !== $message ) {
				return new BatchPilotError( 'bp.filters.invalid', $message, [ 'filter' => $key ] );
			}
		}

		return null;
	}

	/**
	 * @param mixed    $value
	 * @param string[] $meta_compares
	 */
	private static function problem( string $key, $value, string $post_type, array $meta_compares ): ?string {
		switch ( $key ) {
			case 'ids':
				foreach ( (array) $value as $id ) {
					if ( ! self::is_id( $id ) ) {
						/* translators: %s: the rejected input */
						return sprintf( __( 'Specific IDs: "%s" is not a post ID. Use numbers separated by commas.', 'batchpilot' ), self::show( $id ) );
					}
				}
				return null;

			case 'status':
				foreach ( is_string( $value ) ? explode( ',', $value ) : (array) $value as $status ) {
					if ( ! is_string( $status ) || ( 'any' !== $status && null === get_post_status_object( $status ) ) ) {
						/* translators: %s: the rejected input */
						return sprintf( __( 'Status: "%s" is not a post status.', 'batchpilot' ), self::show( $status ) );
					}
				}
				return null;

			case 'author':
				return self::is_id( $value ) ? null : __( 'Author must be a user ID.', 'batchpilot' );

			case 'post_parent':
				return self::is_id( $value ) || 0 === $value || '0' === $value ? null : __( 'Post parent must be a post ID.', 'batchpilot' );

			case 'post_type':
				return $value === $post_type ? null : __( 'The post type filter does not match the target.', 'batchpilot' );

			case 'modified_before':
			case 'modified_after':
			case 'published_before':
			case 'published_after':
				/* translators: %s: the rejected input */
				return self::is_date( $value ) ? null : sprintf( __( '"%s" is not a date. Use YYYY-MM-DD.', 'batchpilot' ), self::show( $value ) );

			case 'taxonomy':
				return self::taxonomy_problem( $value );

			case 'has_comments':
			case 'has_featured_image':
			case 'has_children':
				/* translators: %s: filter key */
				return is_bool( $value ) ? null : sprintf( __( '%s must be true or false.', 'batchpilot' ), $key );

			case 'search':
				return is_string( $value ) && '' !== trim( $value ) ? null : __( 'Enter the text to search for.', 'batchpilot' );

			case 'meta':
				if ( ! is_array( $value ) || ! is_string( $value['key'] ?? null ) || '' === trim( $value['key'] ) ) {
					return __( 'Custom field: enter a field key.', 'batchpilot' );
				}
				if ( ! in_array( $value['compare'] ?? '=', $meta_compares, true ) || ! is_scalar( $value['value'] ?? '' ) ) {
					return __( 'Custom field: the comparison or value is not valid.', 'batchpilot' );
				}
				return null;
		}

		return null;
	}

	/**
	 * @param mixed $value
	 */
	private static function taxonomy_problem( $value ): ?string {
		$taxonomy = is_array( $value ) ? ( $value['taxonomy'] ?? '' ) : '';
		if ( ! is_string( $taxonomy ) || '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			/* translators: %s: the rejected input */
			return sprintf( __( 'Taxonomy term: "%s" is not a taxonomy.', 'batchpilot' ), self::show( $taxonomy ) );
		}

		$term_ids = (array) ( $value['term_ids'] ?? [] );
		if ( empty( $term_ids ) ) {
			return __( 'Taxonomy term: enter at least one term ID.', 'batchpilot' );
		}
		foreach ( $term_ids as $term_id ) {
			if ( ! self::is_id( $term_id ) ) {
				/* translators: %s: the rejected input */
				return sprintf( __( 'Taxonomy term: "%s" is not a term ID. Use numbers, not names.', 'batchpilot' ), self::show( $term_id ) );
			}
		}

		return null;
	}

	/**
	 * @param mixed $value
	 */
	private static function is_id( $value ): bool {
		return ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) && (int) $value > 0;
	}

	/**
	 * @param mixed $value
	 */
	private static function is_date( $value ): bool {
		if ( ! is_string( $value ) || strlen( $value ) < 3 ) {
			return false;
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) && ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return false;
		}
		return preg_match( '/^\d{4}(-(0[1-9]|1[0-2]))?$/', $value ) || false !== strtotime( $value );
	}

	/**
	 * @param mixed $value
	 */
	private static function show( $value ): string {
		return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
	}
}
