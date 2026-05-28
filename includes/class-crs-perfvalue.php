<?php
/**
 * Performance value normaliser — parses raw strings into comparable numerics.
 * Times → total seconds (lower = better).
 * Field → metres / points (higher = better).
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_PerfValue {

	const FIELD_EVENTS = array(
		'High Jump', 'Pole Vault', 'Long Jump', 'Triple Jump',
		'Shot', 'Discus', 'Hammer', 'Javelin', 'Weight',
		'Heptathlon', 'Decathlon', 'Pentathlon', 'Indoor Pen', 'Indoor Hep',
	);

	public static function is_field_event( $event ) {
		return in_array( $event, self::FIELD_EVENTS, true );
	}

	/**
	 * @return array { value: float|null, indoor: bool, wind: bool, valid: bool }
	 */
	public static function parse( $raw, $event = '' ) {
		$out = array( 'value' => null, 'indoor' => false, 'wind' => false, 'valid' => false );
		if ( $raw === '' || $raw === null ) return $out;
		$raw = trim( (string) $raw );

		if ( substr( $raw, -1 ) === 'w' ) { $out['wind'] = true; $raw = substr( $raw, 0, -1 ); }
		if ( substr( $raw, -1 ) === 'i' ) { $out['indoor'] = true; $raw = substr( $raw, 0, -1 ); }
		if ( substr( $raw, -1 ) === 'm' ) { $raw = substr( $raw, 0, -1 ); }

		$upper = strtoupper( $raw );
		if ( in_array( $upper, array( 'DNF', 'DNS', 'DQ', 'NM', 'NH' ), true ) ) return $out;

		if ( strpos( $raw, ':' ) !== false ) {
			$parts = array_reverse( explode( ':', $raw ) );
			$seconds = 0.0; $mult = 1;
			foreach ( $parts as $p ) { $seconds += (float) $p * $mult; $mult *= 60; }
			$out['value'] = $seconds;
			$out['valid'] = $seconds > 0;
			return $out;
		}

		if ( is_numeric( $raw ) ) {
			$out['value'] = (float) $raw;
			$out['valid'] = $out['value'] > 0;
		}
		return $out;
	}

	/**
	 * Returns -1 if $a is better, +1 if $b is better, 0 if equal/incomparable.
	 */
	public static function compare( $event, $a_value, $b_value ) {
		if ( $a_value === null || $b_value === null ) return 0;
		if ( $a_value == $b_value ) return 0;
		$bigger_better = self::is_field_event( $event );
		if ( $bigger_better ) return $a_value > $b_value ? -1 : 1;
		return $a_value < $b_value ? -1 : 1;
	}
}
