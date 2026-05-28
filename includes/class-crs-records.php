<?php
/**
 * Records CRUD. Single table, keyed by (sex, age_group, event).
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Records {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'crs_records';
	}

	/**
	 * Insert or update a cell. By default ONLY overwrites if the new
	 * performance beats the existing one (or there is no existing one).
	 * Pass force=true to overwrite unconditionally.
	 *
	 * Manual overrides (is_manual_override=1) are never overwritten by
	 * non-manual sources.
	 *
	 * @return array { action: 'created'|'updated'|'skipped_worse'|'skipped_override', id: int|null }
	 */
	public static function maybe_upsert( array $data, $force = false ) {
		global $wpdb;
		$t = self::table();

		// Compute numeric value if not provided.
		if ( ! isset( $data['performance_value'] ) || $data['performance_value'] === null ) {
			$parsed = CRS_PerfValue::parse( $data['performance_raw'], $data['event'] );
			$data['performance_value'] = $parsed['value'];
		}

		$existing = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, performance_value, is_manual_override FROM {$t} WHERE sex = %s AND age_group = %s AND event = %s LIMIT 1",
			$data['sex'], $data['age_group'], $data['event']
		) );

		$row = array_intersect_key( $data, array_flip( array(
			'sex','age_group','event','performance_raw','performance_value',
			'athlete_name','venue','perf_date','source','notes',
			'screenshot_attachment_id','is_manual_override',
		) ) );
		$row['updated_at'] = current_time( 'mysql' );

		if ( ! $existing ) {
			$wpdb->insert( $t, $row );
			return array( 'action' => 'created', 'id' => (int) $wpdb->insert_id );
		}

		// Respect manual override.
		$incoming_source = isset( $row['source'] ) ? $row['source'] : 'manual';
		if ( $existing->is_manual_override && $incoming_source !== 'manual' && ! $force ) {
			return array( 'action' => 'skipped_override', 'id' => (int) $existing->id );
		}

		// Compare new vs existing performance.
		if ( ! $force && $existing->performance_value !== null && isset( $row['performance_value'] ) ) {
			$cmp = CRS_PerfValue::compare( $data['event'], $row['performance_value'], $existing->performance_value );
			if ( $cmp >= 0 ) {
				return array( 'action' => 'skipped_worse', 'id' => (int) $existing->id );
			}
		}

		$wpdb->update( $t, $row, array( 'id' => $existing->id ) );
		return array( 'action' => 'updated', 'id' => (int) $existing->id );
	}

	public static function for_sex( $sex ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE sex = %s ORDER BY event ASC, age_group ASC',
			strtoupper( $sex )
		) );
	}

	public static function all() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY sex ASC, event ASC, age_group ASC' );
	}

	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}

	public static function delete( $id ) {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	public static function update_fields( $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql' );
		return $wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) );
	}

	/**
	 * Look up the existing record for (sex, age_group, event). Used during
	 * the screenshot review to show CREATE/UPDATE/SKIP.
	 */
	public static function existing_cell( $sex, $age_group, $event ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE sex = %s AND age_group = %s AND event = %s LIMIT 1',
			$sex, $age_group, $event
		) );
	}
}
