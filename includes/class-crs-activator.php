<?php
/**
 * Activator — creates the two tables and seeds default settings.
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Activator {

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();

		$records = "CREATE TABLE {$wpdb->prefix}crs_records (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			sex CHAR(1) NOT NULL,
			age_group VARCHAR(8) NOT NULL,
			event VARCHAR(32) NOT NULL,
			performance_raw VARCHAR(32) NOT NULL,
			performance_value DECIMAL(12,4) NULL,
			athlete_name VARCHAR(191) NOT NULL,
			venue VARCHAR(191) NULL,
			perf_date DATE NULL,
			source VARCHAR(32) NOT NULL DEFAULT 'manual',
			notes TEXT NULL,
			screenshot_attachment_id BIGINT(20) UNSIGNED NULL,
			is_manual_override TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY cell (sex, age_group, event),
			KEY athlete_name (athlete_name(50)),
			KEY perf_date (perf_date)
		) $cs;";

		$uploads = "CREATE TABLE {$wpdb->prefix}crs_uploads (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			filename VARCHAR(191) NULL,
			attachment_id BIGINT(20) UNSIGNED NULL,
			context_year SMALLINT NULL,
			context_sex CHAR(1) NULL,
			context_event VARCHAR(32) NULL,
			extracted_count SMALLINT NULL,
			records_updated SMALLINT NULL,
			raw_extraction LONGTEXT NULL,
			user_notes TEXT NULL,
			uploaded_by BIGINT(20) UNSIGNED NULL,
			uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY uploaded_at (uploaded_at)
		) $cs;";

		dbDelta( $records );
		dbDelta( $uploads );

		// Default settings (only if none yet).
		$existing = get_option( 'crs_settings' );
		if ( ! is_array( $existing ) ) {
			update_option( 'crs_settings', array(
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
			) );
		}

		update_option( 'crs_db_version', CRS_DB_VERSION );
	}
}
