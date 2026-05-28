<?php
/**
 * Ninja Tables seeder.
 *
 * Imports legacy records from the two Ninja Tables on the BBAC site
 * (women table 9354, men table 9359) into the single crs_records table.
 *
 * Actual column meaning in the legacy Ninja table (verified live against
 * tables 9354 and 9359 on beagles.org.uk):
 *   ninja_column_1 = event              ("60m", "100m", "Long Jump", "Mile", ...)
 *   ninja_column_2 = age-group label    ("yr8", "u20", "Senior", "Masters", ...,
 *                                        often suffixed with implement weight e.g. "u20 6kg")
 *   ninja_column_3 = u-tag              ("u14", "u16", ...) — present for year-group
 *                                       rows; empty for Senior / u20 / u23 / Masters rows
 *   ninja_column_4 = numeric age OR v-tag ("13", "14", ... for kids; "v35"/"v40"/...
 *                                          for Masters; empty for Senior/u20/u23)
 *   ninja_column_5 = performance
 *   ninja_column_6 = athlete name
 *   ninja_column_7 = venue
 *   ninja_column_8 = date (DD/MM/YYYY)
 *
 * The age-group resolver tries column_3 (u-tag), then column_2 (label),
 * then column_4 (numeric or v-tag) — first hit wins. Empty cells are
 * treated as missing, NOT as integer 0 (which used to silently bucket
 * every Senior / u20 / u23 / Masters row into U14).
 *
 * Returns counts. Throws nothing — errors surfaced via WP_Error.
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Seeder {

	/**
	 * Fetch a Ninja Tables table by ID via the public admin-ajax endpoint.
	 *
	 * @return array|WP_Error
	 */
	public static function fetch_ninja_table( $endpoint, $table_id, $nonce ) {
		$url = add_query_arg( array(
			'action'                   => 'wp_ajax_ninja_tables_public_action',
			'table_id'                 => (int) $table_id,
			'target_action'            => 'get-all-data',
			'default_sorting'          => 'old_first',
			'skip_rows'                => 0,
			'limit_rows'               => 0,
			'ninja_table_public_nonce' => $nonce,
		), $endpoint );

		$response = wp_remote_get( $url, array(
			'timeout' => 30,
			'headers' => array(
				'Referer'    => home_url( '/' ),
				'User-Agent' => 'ClubRecordsSnap-Seeder/1.0',
			),
		) );
		if ( is_wp_error( $response ) ) return $response;

		$body    = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'crs_seed_invalid', 'Ninja Tables response was not valid JSON. First 200 chars: ' . substr( $body, 0, 200 ) );
		}
		return $decoded;
	}

	/**
	 * Run the seed across both gender tables.
	 *
	 * v1.0.3: idempotent — first wipes every existing source='ninja_seed' row
	 *         (so re-running the seed picks up the new mapping logic and
	 *         removes records mis-bucketed by older versions). Manually-
	 *         entered records (source='manual') are untouched.
	 *
	 * @return array { women, men, skipped, wiped, errors[] }
	 */
	public static function run() {
		global $wpdb;
		$settings = crs_get_settings();
		$result   = array( 'women' => 0, 'men' => 0, 'skipped' => 0, 'wiped' => 0, 'errors' => array() );

		// Wipe previous seed rows so a re-run reflects the current mapping logic.
		$result['wiped'] = (int) $wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}crs_records WHERE source = %s",
			'ninja_seed'
		) );

		foreach ( array( 'women' => $settings['ninja_women_id'], 'men' => $settings['ninja_men_id'] ) as $gender => $table_id ) {
			$sex  = $gender === 'women' ? 'F' : 'M';
			$rows = self::fetch_ninja_table( $settings['ninja_endpoint'], $table_id, $settings['ninja_nonce'] );

			if ( is_wp_error( $rows ) ) {
				$result['errors'][] = $gender . ': ' . $rows->get_error_message();
				continue;
			}

			// Bucket all candidate rows by (sex, age, event) and keep the best.
			$best = array();
			foreach ( $rows as $row ) {
				$mapped = self::map_row( $row, $sex );
				if ( ! $mapped ) { $result['skipped']++; continue; }
				$mapped['performance_value'] = CRS_PerfValue::parse( $mapped['performance_raw'], $mapped['event'] )['value'];
				$key = $mapped['sex'] . '|' . $mapped['age_group'] . '|' . $mapped['event'];
				if ( ! isset( $best[ $key ] ) ) {
					$best[ $key ] = $mapped;
					continue;
				}
				// Prefer the one with a parseable performance_value; among those, the better.
				$cur = $best[ $key ];
				if ( $mapped['performance_value'] === null && $cur['performance_value'] !== null ) continue;
				if ( $mapped['performance_value'] !== null && $cur['performance_value'] === null ) {
					$best[ $key ] = $mapped; continue;
				}
				$cmp = CRS_PerfValue::compare( $mapped['event'], $mapped['performance_value'], $cur['performance_value'] );
				if ( $cmp < 0 ) $best[ $key ] = $mapped;
			}

			foreach ( $best as $row ) {
				$res = CRS_Records::maybe_upsert( $row, true ); // force = true on seed
				if ( in_array( $res['action'], array( 'created', 'updated' ), true ) ) {
					$result[ $gender ]++;
				}
			}
		}

		update_option( 'crs_last_seed', current_time( 'mysql' ) );
		return $result;
	}

	/**
	 * Map one Ninja row to our record shape.
	 *
	 * @return array|null Returns null if the row should be skipped.
	 */
	protected static function map_row( array $row, $sex ) {
		$v = isset( $row['value'] ) ? $row['value'] : array();

		$event_raw = isset( $v['ninja_column_1'] ) ? trim( (string) $v['ninja_column_1'] ) : '';
		$col2      = isset( $v['ninja_column_2'] ) ? trim( (string) $v['ninja_column_2'] ) : '';
		$col3      = isset( $v['ninja_column_3'] ) ? trim( (string) $v['ninja_column_3'] ) : '';
		$col4      = isset( $v['ninja_column_4'] ) ? trim( (string) $v['ninja_column_4'] ) : '';
		$perf      = isset( $v['ninja_column_5'] ) ? trim( (string) $v['ninja_column_5'] ) : '';
		$athlete   = isset( $v['ninja_column_6'] ) ? trim( (string) $v['ninja_column_6'] ) : '';
		$venue     = isset( $v['ninja_column_7'] ) ? trim( (string) $v['ninja_column_7'] ) : '';
		$date_str  = isset( $v['ninja_column_8'] ) ? trim( (string) $v['ninja_column_8'] ) : '';

		// Skip the source table's own header row.
		if ( strcasecmp( $event_raw, 'event' ) === 0 ) return null;

		$event = self::normalise_event( $event_raw );
		$age   = self::map_age_group( $col2, $col3, $col4 );

		if ( ! $event || ! $age || ! $perf || ! $athlete ) {
			return null;
		}

		// Skip impossible (event, age_group) cells per UKA rules.
		if ( ! crs_event_allowed( $event, $age ) ) {
			return null;
		}

		return array(
			'sex'             => $sex,
			'age_group'       => $age,
			'event'           => $event,
			'performance_raw' => $perf,
			'athlete_name'    => $athlete,
			'venue'           => $venue ?: null,
			'perf_date'       => self::parse_uk_date( $date_str ),
			'source'          => 'ninja_seed',
		);
	}

	protected static function normalise_event( $raw ) {
		$raw = preg_replace( '/\s+/', ' ', trim( $raw ) );
		if ( $raw === '' || strtolower( $raw ) === 'event' ) return ''; // header / blank rows

		// "1500m SCW" / "3000m SC" → 1500SC / 3000SC
		if ( preg_match( '/^(\d+)m?\s*SCW?$/i', $raw, $m ) ) {
			return $m[1] . 'SC';
		}
		// "60m H" / "60mH" / "100mH" / "110mH" / "80m H" → 60H / 100H / 110H / 80H
		if ( preg_match( '/^(\d+)\s*m?\s*H$/i', $raw, $m ) ) {
			return $m[1] . 'H';
		}
		// "60m" / "100m" / "1500m" → 60 / 100 / 1500
		if ( preg_match( '/^(\d+)m$/i', $raw, $m ) ) {
			return $m[1];
		}
		// "5k" / "10K" → 5K / 10K (uppercase suffix)
		if ( preg_match( '/^(\d+)k$/i', $raw, $m ) ) {
			return $m[1] . 'K';
		}
		// Non-standard distances we don't track as records (skip).
		if ( in_array( $raw, array( '150m', '1200m', 'Road Mile' ), true ) ) {
			return '';
		}
		// Mile variants.
		if ( in_array( strtolower( $raw ), array( 'track mile', 'mile' ), true ) ) {
			return 'Mile';
		}
		// Direct text matches keep as-is (Long Jump, Shot, Discus, Hammer, Javelin,
		// High Jump, Pole Vault, Triple Jump, Half Marathon, Marathon).
		$valid_text = array(
			'High Jump', 'Pole Vault', 'Long Jump', 'Triple Jump',
			'Shot', 'Discus', 'Hammer', 'Javelin',
			'Heptathlon', 'Decathlon', 'Pentathlon', 'Indoor Pen',
			'Half Marathon', 'Marathon', 'parkrun',
			'4x100', '4x200', '4x400',
		);
		foreach ( $valid_text as $known ) {
			if ( strcasecmp( $raw, $known ) === 0 ) return $known;
		}
		// Unknown — pass through (better to keep than silently drop).
		return $raw;
	}

	/**
	 * Resolve the age group from the three columns the legacy table uses.
	 *
	 * Tries column_3 first (the u-tag for year-group rows), then column_2
	 * (the explicit label for adult rows), then column_4 (numeric age for
	 * kids or v-tag for Masters). Empty cells are treated as missing.
	 */
	protected static function map_age_group( $col2, $col3, $col4 ) {
		$direct = array(
			'u14' => 'U14', 'u16' => 'U16', 'u18' => 'U18', 'u20' => 'U20',
			'u23' => 'SEN', 'sen' => 'SEN', 'senior' => 'SEN', 'open' => 'SEN',
			'v35' => 'V35', 'v40' => 'V40', 'v45' => 'V45', 'v50' => 'V50',
			'v55' => 'V55', 'v60' => 'V60', 'v65' => 'V65', 'v70' => 'V70',
			'v75' => 'V75', 'v80' => 'V80', 'v85' => 'V80', 'v90' => 'V80',
		);

		// Clean each cell: lowercase, strip implement weight suffix ("u20 6kg" → "u20").
		$clean = function ( $s ) {
			$s = strtolower( trim( (string) $s ) );
			$s = preg_replace( '/\s+\d+(\.\d+)?\s*(kg|g)$/', '', $s );
			return trim( $s );
		};
		$c2 = $clean( $col2 );
		$c3 = $clean( $col3 );
		$c4 = $clean( $col4 );

		// 1) Direct label lookup, column_3 → column_2 → column_4.
		foreach ( array( $c3, $c2, $c4 ) as $c ) {
			if ( $c !== '' && isset( $direct[ $c ] ) ) {
				return $direct[ $c ];
			}
		}

		// 2) u<N> pattern (handles u8/u9/u10/u11/u12/u13/u15/u17/u19), column_3 then column_2.
		foreach ( array( $c3, $c2 ) as $c ) {
			if ( preg_match( '/^u(\d+)$/', $c, $m ) ) {
				$n = (int) $m[1];
				foreach ( crs_age_groups() as $code => $b ) {
					if ( $n >= $b['min'] && $n <= $b['max'] ) return $code;
				}
			}
		}

		// 3) v-tag in column_4 (Masters separator rows where col2 is empty/"Masters").
		if ( preg_match( '/^v(\d+)$/', $c4, $m ) ) {
			$n = (int) $m[1];
			if ( $n >= 80 ) return 'V80';
			$bucket = 'V' . ( floor( $n / 5 ) * 5 );
			if ( in_array( $bucket, array_keys( crs_age_groups() ), true ) ) return $bucket;
		}

		// 4) Bare numeric age in column_4 (only if it's a real positive integer).
		if ( $c4 !== '' && preg_match( '/^\d+$/', $c4 ) ) {
			$n = (int) $c4;
			if ( $n >= 7 ) {
				foreach ( crs_age_groups() as $code => $b ) {
					if ( $n >= $b['min'] && $n <= $b['max'] ) return $code;
				}
			}
		}

		// Nothing matched → skip this row.
		return '';
	}

	protected static function parse_uk_date( $str ) {
		if ( ! $str ) return null;
		$d = DateTime::createFromFormat( 'd/m/Y', $str );
		return $d ? $d->format( 'Y-m-d' ) : null;
	}
}
