<?php
/**
 * Explainable 100-point content quality scoring.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scoring engine.
 */
class MMI_CI_Scoring_Engine {

	/**
	 * Calculate scores for posts (batch).
	 *
	 * @param int[] $post_ids Post IDs.
	 * @return int Number scored.
	 */
	public static function score_posts( array $post_ids ) {
		$count = 0;
		foreach ( $post_ids as $post_id ) {
			if ( self::score_post( (int) $post_id ) ) {
				++$count;
			}
		}
		MMI_CI_Cache::invalidate_dashboard();
		return $count;
	}

	/**
	 * Score single audit row by post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function score_post( $post_id ) {
		global $wpdb;

		$post_id = absint( $post_id );
		$table   = MMI_CI_Database::table( 'audit' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d LIMIT 1", $post_id ),
			ARRAY_A
		);

		if ( ! $row ) {
			return false;
		}

		$weights    = MMI_CI_Settings::get( 'score_weights' );
		$thresholds = MMI_CI_Settings::get( 'thresholds' );
		$period     = '28d';

		$gsc = self::fetch_gsc_metrics( $row['url_hash'], $period );
		$ga4 = self::fetch_ga4_metrics( $row['url_hash'], $period );

		$components = array();
		$explanations = array();

		$components['originality'] = self::score_originality( $row, $explanations );
		$components['completeness'] = self::score_completeness( $row, $explanations );
		$components['gsc_performance'] = self::score_gsc( $gsc, $explanations );
		$components['ga4_engagement']  = self::score_ga4( $ga4, $explanations );
		$components['internal_links']  = self::score_internal_links( $row, $explanations );
		$components['freshness']       = self::score_freshness( $row, $explanations );
		$components['media']           = self::score_media( $row, $explanations );

		$total_weight = array_sum( $weights );
		$total_weight = $total_weight > 0 ? $total_weight : 100;

		$score = 0.0;
		foreach ( $components as $key => $subscore ) {
			$w = isset( $weights[ $key ] ) ? (float) $weights[ $key ] : 0;
			$score += ( $subscore / 100 ) * $w;
		}

		$score = round( min( 100, max( 0, $score ) ), 2 );

		$protection_days = (int) MMI_CI_Settings::get( 'new_article_protection_days', 30 );
		$published_ts    = strtotime( (string) $row['published_at'] . ' UTC' );
		$is_protected    = $published_ts && ( time() - $published_ts ) < ( $protection_days * DAY_IN_SECONDS );

		$classification = self::classify( $score, $thresholds );
		$recommendation = self::recommend( $classification, $row, $is_protected, $gsc, $ga4, $explanations );

		$gsc_status = $gsc['available'] ? 'available' : 'unavailable';
		$ga4_status = $ga4['available'] ? 'available' : 'unavailable';

		$thin = (int) $row['word_count'] < (int) MMI_CI_Settings::get( 'thin_content_word_threshold', 250 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'quality_score'       => $score,
				'score_components'    => wp_json_encode( $components ),
				'explanations'        => wp_json_encode( $explanations ),
				'classification'      => $classification,
				'recommendation'      => $recommendation,
				'gsc_data_status'     => $gsc_status,
				'ga4_data_status'     => $ga4_status,
				'is_thin_content'     => $thin ? 1 : 0,
				'score_calculated_at' => current_time( 'mysql', true ),
			),
			array( 'post_id' => $post_id ),
			array( '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);

		return true;
	}

	/**
	 * @param string $url_hash Hash.
	 * @param string $period Period key.
	 * @return array<string,mixed>
	 */
	private static function fetch_gsc_metrics( $url_hash, $period ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'gsc' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT clicks, impressions, ctr, avg_position FROM {$table}
				WHERE url_hash = %s AND period_key = %s AND country = '' AND device = '' LIMIT 1",
				$url_hash,
				$period
			),
			ARRAY_A
		);

		if ( empty( $row ) ) {
			return array( 'available' => false );
		}

		return array_merge( $row, array( 'available' => true ) );
	}

	/**
	 * @param string $url_hash Hash.
	 * @param string $period Period key.
	 * @return array<string,mixed>
	 */
	private static function fetch_ga4_metrics( $url_hash, $period ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'ga4' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT total_users, sessions, engaged_sessions, engagement_rate, avg_engagement_time, organic_users, organic_sessions
				FROM {$table} WHERE url_hash = %s AND period_key = %s LIMIT 1",
				$url_hash,
				$period
			),
			ARRAY_A
		);

		if ( empty( $row ) ) {
			return array( 'available' => false );
		}

		return array_merge( $row, array( 'available' => true ) );
	}

	/**
	 * @param array<string,mixed> $row Audit row.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float 0-100 subscore.
	 */
	private static function score_originality( array $row, array &$explanations ) {
		$score = 80.0;
		if ( ! empty( $row['is_duplicate_candidate'] ) ) {
			$score -= 35;
			$explanations[] = __( 'Title/content similarity suggests possible duplicate coverage; manual review recommended (heuristic only, not plagiarism proof).', 'mmi-content-intelligence' );
		}
		if ( (int) $row['external_link_count'] >= 2 ) {
			$score += 10;
			$explanations[] = __( 'Includes external references, which can support originality signals.', 'mmi-content-intelligence' );
		}
		return min( 100, max( 0, $score ) );
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float
	 */
	private static function score_completeness( array $row, array &$explanations ) {
		$words = (int) $row['word_count'];
		$thin  = (int) MMI_CI_Settings::get( 'thin_content_word_threshold', 250 );

		if ( $words < $thin ) {
			$explanations[] = sprintf(
				/* translators: %d: word count threshold */
				__( 'Word count is below the configured thin-content threshold (%d).', 'mmi-content-intelligence' ),
				$thin
			);
			return max( 10, ( $words / $thin ) * 60 );
		}

		if ( $words >= 800 ) {
			$explanations[] = __( 'Article length indicates substantial coverage.', 'mmi-content-intelligence' );
			return 95;
		}

		return 70 + min( 25, ( $words - $thin ) / 20 );
	}

	/**
	 * Low traffic must not alone trigger noindex — use moderate scoring curve.
	 *
	 * @param array<string,mixed> $gsc Metrics.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float
	 */
	private static function score_gsc( array $gsc, array &$explanations ) {
		if ( empty( $gsc['available'] ) ) {
			$explanations[] = __( 'Google Search Console data unavailable for this URL; performance subscore not penalized.', 'mmi-content-intelligence' );
			return 50;
		}

		$clicks = (int) $gsc['clicks'];
		$impr   = (int) $gsc['impressions'];
		$ctr    = (float) $gsc['ctr'];
		$pos    = (float) $gsc['avg_position'];

		$score = 40;
		$score += min( 30, $clicks / 5 );
		$score += min( 15, $impr / 500 );
		$score += min( 10, $ctr * 100 );
		if ( $pos > 0 && $pos <= 10 ) {
			$score += 10;
		}

		$explanations[] = __( 'GSC performance contributes to the score; low traffic alone does not trigger noindex recommendations.', 'mmi-content-intelligence' );
		return min( 100, $score );
	}

	/**
	 * @param array<string,mixed> $ga4 Metrics.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float
	 */
	private static function score_ga4( array $ga4, array &$explanations ) {
		if ( empty( $ga4['available'] ) ) {
			$explanations[] = __( 'GA4 engagement data unavailable; engagement subscore not penalized.', 'mmi-content-intelligence' );
			return 50;
		}

		$organic_sessions = isset( $ga4['organic_sessions'] ) ? (int) $ga4['organic_sessions'] : (int) $ga4['sessions'];
		$eng_rate         = isset( $ga4['engagement_rate'] ) ? (float) $ga4['engagement_rate'] : 0;

		$score = 35 + min( 40, $organic_sessions / 10 );
		$score += min( 25, $eng_rate * 100 );

		return min( 100, $score );
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float
	 */
	private static function score_internal_links( array $row, array &$explanations ) {
		$n = (int) $row['internal_link_count'];
		if ( $n >= 5 ) {
			return 100;
		}
		if ( $n === 0 ) {
			$explanations[] = __( 'No internal links detected; consider linking to related news coverage.', 'mmi-content-intelligence' );
			return 30;
		}
		return 40 + $n * 12;
	}

	/**
	 * Evergreen content not penalized solely for age.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float
	 */
	private static function score_freshness( array $row, array &$explanations ) {
		$modified_ts = strtotime( (string) $row['modified_at'] . ' UTC' );
		if ( ! $modified_ts ) {
			return 60;
		}

		$days = ( time() - $modified_ts ) / DAY_IN_SECONDS;
		if ( $days < 30 ) {
			return 95;
		}
		if ( $days < 180 ) {
			return 80;
		}
		if ( $days < 365 ) {
			$explanations[] = __( 'Article has not been updated recently; evergreen topics are not penalized solely for age.', 'mmi-content-intelligence' );
			return 70;
		}
		return 65;
	}

	/**
	 * @param array<string,mixed> $row Row.
	 * @param array<int,string>   $explanations Explanations.
	 * @return float
	 */
	private static function score_media( array $row, array &$explanations ) {
		$score = 40;
		if ( ! empty( $row['featured_image_id'] ) ) {
			$score += 30;
		} else {
			$explanations[] = __( 'Missing featured image.', 'mmi-content-intelligence' );
		}
		$inline = (int) $row['inline_image_count'];
		$score += min( 30, $inline * 10 );
		return min( 100, $score );
	}

	/**
	 * @param float                $score Score.
	 * @param array<string,int>    $thresholds Thresholds.
	 * @return string
	 */
	private static function classify( $score, array $thresholds ) {
		$keep = isset( $thresholds['keep_indexed_min'] ) ? (float) $thresholds['keep_indexed_min'] : 70;
		$improve = isset( $thresholds['improve_min'] ) ? (float) $thresholds['improve_min'] : 40;

		if ( $score >= $keep ) {
			return 'keep_indexed';
		}
		if ( $score >= $improve ) {
			return 'improve_content';
		}
		return 'manual_review';
	}

	/**
	 * @param string               $classification Classification.
	 * @param array<string,mixed>  $row Row.
	 * @param bool                 $is_protected Protected new article.
	 * @param array<string,mixed>  $gsc GSC.
	 * @param array<string,mixed>  $ga4 GA4.
	 * @param array<int,string>    $explanations Explanations.
	 * @return string
	 */
	private static function recommend( $classification, array $row, $is_protected, array $gsc, array $ga4, array &$explanations ) {
		if ( $is_protected ) {
			$explanations[] = __( 'Recently published article is protected from noindex candidate suggestions for at least 30 days.', 'mmi-content-intelligence' );
			return 'keep_indexed';
		}

		switch ( $classification ) {
			case 'keep_indexed':
				return 'keep_indexed';
			case 'improve_content':
				return 'improve_content';
			default:
				return 'manual_review';
		}
	}

	/**
	 * Detect duplicate title candidates (heuristic).
	 *
	 * @param int $batch_size Batch.
	 * @return int Updated rows.
	 */
	public static function detect_duplicate_candidates( $batch_size = 200 ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'audit' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, post_title FROM {$table} ORDER BY post_id DESC LIMIT %d",
				absint( $batch_size )
			),
			ARRAY_A
		);

		$threshold = (float) MMI_CI_Settings::get( 'similarity_title_threshold', 0.85 );
		$updated   = 0;

		foreach ( $rows as $i => $a ) {
			$flag = 0;
			foreach ( $rows as $j => $b ) {
				if ( $i === $j ) {
					continue;
				}
				$sim = self::title_similarity( $a['post_title'], $b['post_title'] );
				if ( $sim >= $threshold ) {
					$flag = 1;
					break;
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'is_duplicate_candidate' => $flag ), array( 'post_id' => (int) $a['post_id'] ), array( '%d' ), array( '%d' ) );
			++$updated;
		}

		return $updated;
	}

	/**
	 * @param string $a Title A.
	 * @param string $b Title B.
	 * @return float 0-1 similar_text ratio.
	 */
	public static function title_similarity( $a, $b ) {
		$a = strtolower( wp_strip_all_tags( $a ) );
		$b = strtolower( wp_strip_all_tags( $b ) );
		if ( '' === $a || '' === $b ) {
			return 0.0;
		}
		similar_text( $a, $b, $percent );
		return $percent / 100;
	}
}