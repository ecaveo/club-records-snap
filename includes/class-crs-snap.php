<?php
/**
 * Screenshot ingestion glue.
 *
 * Combines Claude extraction with existing-record comparison and produces
 * a review-ready list of (action, candidate, existing) tuples that the
 * upload UI shows the admin before committing.
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Snap {

	/**
	 * Process one uploaded image and return a structured review list.
	 *
	 * @param string $tmp_path   absolute path to the uploaded image file.
	 * @param string $media_type e.g. "image/png".
	 * @param array  $context    optional overrides for sex/year/event.
	 * @return array|WP_Error
	 */
	public static function process_image( $tmp_path, $media_type, array $context = array() ) {
		$bytes = file_get_contents( $tmp_path );
		if ( $bytes === false ) {
			return new WP_Error( 'crs_snap_read', 'Could not read uploaded file.' );
		}

		$extracted = CRS_Claude::extract( $bytes, $media_type, $context );
		if ( is_wp_error( $extracted ) ) return $extracted;

		// Sex / year / event: prefer explicit context, fall back to Claude's reading.
		$sex   = ! empty( $context['sex'] )   ? strtoupper( substr( $context['sex'], 0, 1 ) ) : $extracted['sex'];
		$year  = ! empty( $context['year'] )  ? (int) $context['year']  : $extracted['year'];
		$event = ! empty( $context['event'] ) ? $context['event']        : $extracted['event'];

		$candidates = array();
		foreach ( $extracted['rows'] as $r ) {
			$age      = isset( $r['age_group'] ) ? strtoupper( $r['age_group'] ) : 'SEN';
			$perf_raw = isset( $r['performance'] ) ? trim( $r['performance'] ) : '';
			$name     = isset( $r['athlete_name'] ) ? trim( $r['athlete_name'] ) : '';

			if ( ! $perf_raw || ! $name ) continue;

			$parsed   = CRS_PerfValue::parse( $perf_raw, $event );
			$allowed  = crs_event_allowed( $event, self::normalise_age_group( $age ) );
			$age_norm = self::normalise_age_group( $age );

			// Try to construct a date.
			$date = null;
			if ( ! empty( $r['date_dd_mmm'] ) && $year ) {
				$d = DateTime::createFromFormat( 'd M Y', $r['date_dd_mmm'] . ' ' . $year );
				if ( $d ) $date = $d->format( 'Y-m-d' );
			}

			$existing = $sex && $age_norm && $event
				? CRS_Records::existing_cell( $sex, $age_norm, $event )
				: null;

			// Decide the suggested action.
			$action  = 'create';
			$reason  = '';
			if ( ! $allowed ) {
				$action = 'skip_uka';
				$reason = "UKA rules disallow {$age_norm} {$event}";
			} elseif ( ! empty( $r['wind'] ) && stripos( trim( (string) $r['wind'] ), 'w' ) === 0 ) {
				$action = 'skip_wind';
				$reason = 'Wind-assisted (' . $r['wind'] . ') — excluded from records';
			} elseif ( $existing ) {
				$cmp = ( $parsed['value'] !== null && $existing->performance_value !== null )
					? CRS_PerfValue::compare( $event, $parsed['value'], $existing->performance_value )
					: 0;
				if ( $cmp < 0 ) {
					$action = 'update';
					$reason = 'New beats existing ' . $existing->performance_raw . ' (' . $existing->athlete_name . ')';
				} else {
					$action = 'skip_not_better';
					$reason = 'Existing ' . $existing->performance_raw . ' (' . $existing->athlete_name . ') is equal or better';
				}
			}

			$candidates[] = array(
				'sex'              => $sex,
				'age_group'        => $age_norm,
				'event'            => $event,
				'performance_raw'  => $perf_raw,
				'performance_value'=> $parsed['value'],
				'athlete_name'     => $name,
				'venue'            => isset( $r['venue'] ) ? $r['venue'] : null,
				'perf_date'        => $date,
				'wind'             => isset( $r['wind'] ) ? $r['wind'] : '',
				'is_pb'            => ! empty( $r['is_pb'] ),
				'suggested_action' => $action,
				'reason'           => $reason,
				'existing'         => $existing ? array(
					'performance_raw' => $existing->performance_raw,
					'athlete_name'    => $existing->athlete_name,
					'venue'           => $existing->venue,
					'perf_date'       => $existing->perf_date,
				) : null,
			);
		}

		return array(
			'sex'        => $sex,
			'year'       => $year,
			'event'      => $event,
			'candidates' => $candidates,
			'raw'        => $extracted['_raw'] ?? '',
		);
	}

	/**
	 * Commit the user-selected candidate rows from the review screen.
	 *
	 * @param array $rows Each row should at minimum include sex, age_group,
	 *                    event, performance_raw, athlete_name. The action
	 *                    flag tells us whether to create/update.
	 * @param int   $upload_id  ID from wp_crs_uploads (for source tracking).
	 * @return array { created, updated, skipped }
	 */
	public static function commit( array $rows, $upload_id = 0 ) {
		$result = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );

		foreach ( $rows as $r ) {
			if ( empty( $r['sex'] ) || empty( $r['age_group'] ) || empty( $r['event'] ) || empty( $r['performance_raw'] ) ) {
				$result['skipped']++;
				continue;
			}
			$res = CRS_Records::maybe_upsert( array(
				'sex'                      => strtoupper( substr( $r['sex'], 0, 1 ) ),
				'age_group'                => $r['age_group'],
				'event'                    => $r['event'],
				'performance_raw'          => $r['performance_raw'],
				'athlete_name'             => $r['athlete_name'],
				'venue'                    => isset( $r['venue'] ) ? $r['venue'] : null,
				'perf_date'                => isset( $r['perf_date'] ) ? $r['perf_date'] : null,
				'source'                   => 'screenshot',
				'screenshot_attachment_id' => $upload_id ?: null,
			), true );
			if ( $res['action'] === 'created' )      $result['created']++;
			elseif ( $res['action'] === 'updated' )  $result['updated']++;
			else                                     $result['skipped']++;
		}
		return $result;
	}

	protected static function normalise_age_group( $raw ) {
		$raw = strtoupper( trim( (string) $raw ) );
		// Po10 may emit U13/U15/U17 (legacy 2-yr) — map to nearest current.
		$map = array(
			'U11' => 'U14', 'U12' => 'U14', 'U13' => 'U14',
			'U14' => 'U14', 'U15' => 'U16', 'U16' => 'U16',
			'U17' => 'U18', 'U18' => 'U18',
			'U19' => 'U20', 'U20' => 'U20', 'U23' => 'SEN',
			'SEN' => 'SEN', 'OVER' => 'SEN', 'SENIOR' => 'SEN',
		);
		if ( isset( $map[ $raw ] ) ) return $map[ $raw ];
		if ( preg_match( '/^V(\d{2})$/', $raw, $m ) ) {
			$age = (int) $m[1];
			if ( $age >= 80 ) return 'V80';
			$bracket = 'V' . ( floor( $age / 5 ) * 5 );
			return $bracket;
		}
		return $raw ?: 'SEN';
	}
}
