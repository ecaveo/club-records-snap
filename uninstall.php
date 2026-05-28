<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$tables = array(
	$wpdb->prefix . 'crs_records',
	$wpdb->prefix . 'crs_uploads',
);
foreach ( $tables as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$t}" );
}
delete_option( 'crs_settings' );
delete_option( 'crs_db_version' );
delete_option( 'crs_last_seed' );
