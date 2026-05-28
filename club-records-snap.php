<?php
/**
 * Plugin Name:       Club Records Snap
 * Plugin URI:        https://github.com/ecaveo/club-records-snap
 * Description:       Athletics club age-group records with a simple workflow: import existing records from a legacy Ninja Tables source, then keep them current by dropping in Power of 10 screenshots — Claude vision OCR extracts the performances, you review, and the plugin updates the records table.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Brentwood Beagles Athletics Club
 * Author URI:        https://www.beagles.org.uk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       club-records-snap
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

define( 'CRS_VERSION', '1.0.1' );
define( 'CRS_PLUGIN_FILE', __FILE__ );
define( 'CRS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CRS_DB_VERSION', '1' );

// Autoload includes.
foreach ( glob( CRS_PLUGIN_DIR . 'includes/class-*.php' ) as $file ) {
	require_once $file;
}

register_activation_hook( __FILE__, array( 'CRS_Activator', 'activate' ) );

/**
 * Bootstrap.
 */
function crs_bootstrap() {
	if ( get_option( 'crs_db_version' ) !== CRS_DB_VERSION ) {
		CRS_Activator::activate();
	}
	CRS_Admin::init();
	CRS_Shortcode::init();
}
add_action( 'plugins_loaded', 'crs_bootstrap' );

/**
 * Plugin settings accessor.
 */
function crs_get_settings() {
	$defaults = array(
		'club_name'          => 'Brentwood Beagles Athletics Club',
		'club_short'         => 'BBAC',
		'ninja_women_id'     => 9354,
		'ninja_men_id'       => 9359,
		'ninja_endpoint'     => 'https://www.beagles.org.uk/wp-admin/admin-ajax.php',
		'ninja_nonce'        => 'e4fd4d6e68',
		'record_colour'      => '#c0392b',
		'claude_api_key'     => '',
		'claude_model'       => 'claude-haiku-4-5-20251001',
		'performances_since' => '2022-01-01',
	);
	$saved = get_option( 'crs_settings', array() );
	return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
}

function crs_update_settings( array $patch ) {
	update_option( 'crs_settings', array_merge( crs_get_settings(), $patch ) );
}

/**
 * Age groups (UKA structure from April 2026).
 */
function crs_age_groups() {
	return array(
		'U14' => array( 'min' => 0,  'max' => 13, 'label' => 'U14' ),
		'U16' => array( 'min' => 14, 'max' => 15, 'label' => 'U16' ),
		'U18' => array( 'min' => 16, 'max' => 17, 'label' => 'U18' ),
		'U20' => array( 'min' => 18, 'max' => 19, 'label' => 'U20' ),
		'SEN' => array( 'min' => 20, 'max' => 34, 'label' => 'Senior' ),
		'V35' => array( 'min' => 35, 'max' => 39, 'label' => 'V35' ),
		'V40' => array( 'min' => 40, 'max' => 44, 'label' => 'V40' ),
		'V45' => array( 'min' => 45, 'max' => 49, 'label' => 'V45' ),
		'V50' => array( 'min' => 50, 'max' => 54, 'label' => 'V50' ),
		'V55' => array( 'min' => 55, 'max' => 59, 'label' => 'V55' ),
		'V60' => array( 'min' => 60, 'max' => 64, 'label' => 'V60' ),
		'V65' => array( 'min' => 65, 'max' => 69, 'label' => 'V65' ),
		'V70' => array( 'min' => 70, 'max' => 74, 'label' => 'V70' ),
		'V75' => array( 'min' => 75, 'max' => 79, 'label' => 'V75' ),
		'V80' => array( 'min' => 80, 'max' => 200, 'label' => 'V80+' ),
	);
}

function crs_events() {
	return array(
		'track'   => array( '60', '100', '200', '300', '400', '600', '800', '1500', 'Mile', '3000', '5000', '10000', '2000SC', '3000SC' ),
		'hurdles' => array( '60H', '70H', '75H', '80H', '100H', '110H', '300H', '400H' ),
		'jumps'   => array( 'High Jump', 'Pole Vault', 'Long Jump', 'Triple Jump' ),
		'throws'  => array( 'Shot', 'Discus', 'Hammer', 'Javelin' ),
		'multi'   => array( 'Heptathlon', 'Decathlon', 'Pentathlon', 'Indoor Pen' ),
		'relays'  => array( '4x100', '4x200', '4x400' ),
		'road'    => array( '5K', '10K', 'Half Marathon', 'Marathon', 'parkrun' ),
	);
}

/**
 * UKA event eligibility per age group (TR3 S2 / TR3 S4).
 * Returns false if (event, age_group) is not permitted.
 */
function crs_event_allowed( $event, $age_group ) {
	if ( $age_group === 'SEN' || strpos( $age_group, 'V' ) === 0 ) {
		return true;
	}
	$is_distance = preg_match( '/^(\d+)(SC|H)?$/', $event, $m );
	$distance    = $is_distance ? (int) $m[1] : 0;
	$is_sc       = $is_distance && isset( $m[2] ) && $m[2] === 'SC';
	$is_h        = $is_distance && isset( $m[2] ) && $m[2] === 'H';

	switch ( $age_group ) {
		case 'U14':
			if ( $event === 'Triple Jump' ) return false;
			if ( in_array( $event, array( '300', '400', '300H', '400H', '110H' ), true ) ) return false;
			if ( $event === '2000SC' || $event === '3000SC' ) return false;
			if ( $is_distance && ! $is_h && ! $is_sc && $distance > 1609 ) return false;
			if ( in_array( $event, array( '10K', 'Half Marathon', 'Marathon' ), true ) ) return false;
			return true;
		case 'U16':
			if ( $event === '110H' || $event === '3000SC' ) return false;
			if ( $is_distance && ! $is_h && ! $is_sc && $distance > 3000 ) return false;
			if ( in_array( $event, array( 'Half Marathon', 'Marathon' ), true ) ) return false;
			return true;
		case 'U18':
			if ( $is_distance && ! $is_h && ! $is_sc && $distance > 5000 ) return false;
			if ( $event === 'Marathon' ) return false;
			return true;
		case 'U20':
			if ( $is_distance && ! $is_h && ! $is_sc && $distance > 10000 ) return false;
			return true;
	}
	return true;
}
