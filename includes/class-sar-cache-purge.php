<?php
/**
 * Page-cache purge integrations.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Purges cached product pages after their price was rewritten, using the APIs of
 * popular cache plugins only when those plugins are active.
 */
class Sar_Cache_Purge {

	/**
	 * Purges the given posts from page caches.
	 *
	 * @param int[] $post_ids Post ids.
	 * @return void
	 */
	public static function purge_posts( array $post_ids ) {
		$post_ids = array_values( array_unique( array_filter( array_map( 'absint', $post_ids ) ) ) );
		if ( empty( $post_ids ) ) {
			return;
		}

		/**
		 * Filters the posts purged after a Sar-Zar price recalculation.
		 *
		 * @param int[] $post_ids Post ids.
		 */
		$post_ids = (array) apply_filters( 'sar_zar/purge_post_ids', $post_ids );

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( defined( 'LSCWP_V' ) ) {
				do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
			}
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $post_id );
			}
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $post_id );
			}
			if ( function_exists( 'wpsc_delete_post_cache' ) ) {
				wpsc_delete_post_cache( $post_id );
			}
			clean_post_cache( $post_id );
		}

		/**
		 * Fires after Sar-Zar purged page caches for recalculated products.
		 *
		 * @param int[] $post_ids Post ids.
		 */
		do_action( 'sar_zar/posts_purged', $post_ids );
	}
}
