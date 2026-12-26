<?php
/**
 * Incremental scanner for published news posts.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scans post type `post` in batches.
 */
class MMI_CI_Article_Scanner {

	const STATE_LAST_ID = 'scanner_last_post_id';
	const STATE_LAST_FULL = 'scanner_last_full_scan';

	/**
	 * Get post IDs needing scan (new/modified since last audit).
	 *
	 * @param int $limit Batch size.
	 * @return int[]
	 */
	public static function get_pending_post_ids( $limit = 100 ) {
		global $wpdb;

		$limit = max( 1, min( 500, absint( $limit ) ) );
		$audit = MMI_CI_Database::table( 'audit' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			LEFT JOIN {$audit} a ON a.post_id = p.ID
			WHERE p.post_type = 'post'
			AND p.post_status = 'publish'
			AND ( a.id IS NULL OR p.post_modified_gmt > a.scanned_at )
			ORDER BY p.post_modified_gmt ASC
			LIMIT %d",
			$limit
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$ids = $wpdb->get_col( $sql );
		return array_map( 'absint', $ids );
	}

	/**
	 * Full re-scan pagination by ID cursor.
	 *
	 * @param int $after_id Post ID cursor.
	 * @param int $limit Batch.
	 * @return int[]
	 */
	public static function get_post_ids_after( $after_id, $limit = 100 ) {
		global $wpdb;

		$after_id = absint( $after_id );
		$limit    = max( 1, min( 500, absint( $limit ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$sql = $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_type = %s AND post_status = %s AND ID > %d
			ORDER BY ID ASC LIMIT %d",
			'post',
			'publish',
			$after_id,
			$limit
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_map( 'absint', $wpdb->get_col( $sql ) );
	}

	/**
	 * Scan one post and upsert audit row.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function scan_post( $post_id ) {
		if ( ! MMI_CI_Security::is_eligible_post( $post_id ) ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		$content     = (string) $post->post_content;
		$text        = wp_strip_all_tags( $content );
		$word_count  = str_word_count( $text );
		$canonical   = get_permalink( $post_id );
		$url_hash    = MMI_CI_Url_Normalizer::hash( $canonical );
		$categories  = wp_get_post_categories( $post_id, array( 'fields' => 'names' ) );
		$tags        = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );
		$link_counts = self::count_links( $content, home_url() );
		$yoast       = MMI_CI_Yoast_Integration::get_robots_state( $post_id );
		$sitemap     = MMI_CI_Yoast_Integration::is_sitemap_eligible( $post_id );

		$data = array(
			'post_id'             => $post_id,
			'canonical_url'       => MMI_CI_Security::sanitize_url( $canonical ),
			'url_hash'            => $url_hash,
			'post_title'          => $post->post_title,
			'published_at'        => get_post_time( 'Y-m-d H:i:s', true, $post ),
			'modified_at'         => get_post_modified_time( 'Y-m-d H:i:s', true, $post ),
			'word_count'          => $word_count,
			'categories'          => wp_json_encode( array_values( $categories ) ),
			'tags'                => wp_json_encode( array_values( $tags ) ),
			'featured_image_id'   => (int) get_post_thumbnail_id( $post_id ),
			'inline_image_count'  => self::count_inline_images( $content ),
			'internal_link_count' => $link_counts['internal'],
			'external_link_count' => $link_counts['external'],
			'yoast_robots'        => $yoast,
			'sitemap_eligible'    => $sitemap ? 1 : 0,
			'scanned_at'          => current_time( 'mysql', true ),
		);

		return self::upsert_audit( $data );
	}

	/**
	 * @param string $content HTML.
	 * @return int
	 */
	private static function count_inline_images( $content ) {
		if ( ! preg_match_all( '/<img\b/i', $content, $m ) ) {
			return 0;
		}
		return count( $m[0] );
	}

	/**
	 * @param string $content Content.
	 * @param string $home Home URL.
	 * @return array{internal:int,external:int}
	 */
	private static function count_links( $content, $home ) {
		$internal = 0;
		$external = 0;
		$home_host = wp_parse_url( $home, PHP_URL_HOST );

		if ( preg_match_all( '/<a\s+[^>]*href=["\']([^"\']+)["\']/i', $content, $matches ) ) {
			foreach ( $matches[1] as $href ) {
				$href = trim( $href );
				if ( '' === $href || '#' === $href[0] ) {
					continue;
				}
				$host = wp_parse_url( $href, PHP_URL_HOST );
				if ( empty( $host ) ) {
					++$internal;
				} elseif ( $home_host && strtolower( $host ) === strtolower( (string) $home_host ) ) {
					++$internal;
				} else {
					++$external;
				}
			}
		}

		return array(
			'internal' => $internal,
			'external' => $external,
		);
	}

	/**
	 * @param array<string,mixed> $data Row data.
	 * @return bool
	 */
	private static function upsert_audit( array $data ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'audit' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE post_id = %d LIMIT 1", $data['post_id'] )
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return false !== $wpdb->update(
				$table,
				$data,
				array( 'post_id' => $data['post_id'] ),
				null,
				array( '%d' )
			);
		}

		$data['review_status'] = 'pending';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return false !== $wpdb->insert( $table, $data );
	}

	/**
	 * Process a batch (incremental).
	 *
	 * @param int $limit Batch size.
	 * @return array{scanned:int,errors:int}
	 */
	public static function run_incremental_batch( $limit = null ) {
		$limit = null === $limit ? (int) MMI_CI_Settings::get( 'batch_size', 100 ) : absint( $limit );
		$ids   = self::get_pending_post_ids( $limit );
		$stats = array( 'scanned' => 0, 'errors' => 0 );

		foreach ( $ids as $post_id ) {
			if ( self::scan_post( $post_id ) ) {
				++$stats['scanned'];
			} else {
				++$stats['errors'];
			}
		}

		MMI_CI_Cache::invalidate_dashboard();
		return $stats;
	}
}