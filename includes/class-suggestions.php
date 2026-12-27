<?php
/**
 * Where a missing address could lead.
 *
 * @package Megventure\Woo\BrokenLinks
 */

namespace Megventure\Woo\BrokenLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Only published, visible products and existing categories are ever suggested.
 */
class Suggestions {

	/**
	 * Target for a missing address.
	 *
	 * @param string $path Missing path.
	 * @return array|null Keys target (path on this site) and label.
	 */
	public static function for_path( $path ) {
		$path  = explode( '?', (string) $path, 2 )[0];
		$parts = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
		$slug  = $parts ? sanitize_title( preg_replace( '/\.(html?|php|aspx?)$/i', '', end( $parts ) ) ) : '';

		if ( '' === $slug || false !== strpos( $path, '{' ) ) {
			return null;
		}

		// A product that was moved to the bin: suggest its category.
		$trashed = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'trash',
				'post_name__in'  => array( $slug . '__trashed', $slug ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		if ( $trashed ) {
			$category = self::category( (int) $trashed[0] );

			if ( $category ) {
				return $category;
			}
		}

		$words = array_values(
			array_filter(
				explode( '-', $slug ),
				static function ( $word ) {
					return strlen( $word ) > 2 && ! ctype_digit( $word );
				}
			)
		);

		if ( ! $words ) {
			return null;
		}

		// A replacement product: published, visible, sharing most words of the old name.
		$found = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'visible',
				'limit'      => 10,
				's'          => $words[0],
			)
		);
		$best  = null;
		$score = 0;

		foreach ( $found as $product ) {
			$shared = count( array_intersect( $words, explode( '-', sanitize_title( $product->get_name() ) ) ) );

			if ( $shared > $score ) {
				$best  = $product;
				$score = $shared;
			}
		}

		if ( $best && $score * 2 > count( $words ) && ! post_password_required( $best->get_id() ) ) {
			return self::result( $best->get_permalink(), $best->get_name() );
		}

		$term = get_term_by( 'slug', $slug, 'product_cat' );

		return $term ? self::result( get_term_link( $term ), $term->name ) : null;
	}

	/**
	 * The first category of a product.
	 *
	 * @param int $product_id Product.
	 * @return array|null
	 */
	private static function category( $product_id ) {
		$terms = get_the_terms( $product_id, 'product_cat' );

		if ( ! is_array( $terms ) ) {
			return null;
		}

		foreach ( $terms as $term ) {
			if ( (int) get_option( 'default_product_cat' ) !== (int) $term->term_id ) {
				return self::result( get_term_link( $term ), $term->name );
			}
		}

		return null;
	}

	/**
	 * Build a suggestion.
	 *
	 * @param string|\WP_Error $url   Address.
	 * @param string           $label Name.
	 * @return array|null
	 */
	private static function result( $url, $label ) {
		$target = is_string( $url ) ? Rules::internal_target( $url, home_url() ) : '';

		return '' === $target || '/' === $target ? null : array(
			'target' => $target,
			'label'  => $label,
		);
	}
}
