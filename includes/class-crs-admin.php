<?php
/**
 * Admin pages + form handlers.
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		add_action( 'admin_post_crs_save_settings',  array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_crs_test_claude',    array( __CLASS__, 'handle_test_claude' ) );
		add_action( 'admin_post_crs_run_seed',       array( __CLASS__, 'handle_run_seed' ) );
		add_action( 'admin_post_crs_process_upload', array( __CLASS__, 'handle_process_upload' ) );
		add_action( 'admin_post_crs_commit_review',  array( __CLASS__, 'handle_commit_review' ) );
		add_action( 'admin_post_crs_save_record',    array( __CLASS__, 'handle_save_record' ) );
		add_action( 'admin_post_crs_delete_record',  array( __CLASS__, 'handle_delete_record' ) );
	}

	public static function assets( $hook ) {
		if ( strpos( $hook, 'crs-' ) === false && strpos( $hook, 'club-records-snap' ) === false ) return;
		wp_enqueue_style( 'crs-admin', CRS_PLUGIN_URL . 'admin/assets/admin.css', array(), CRS_VERSION );
		wp_enqueue_script( 'crs-admin', CRS_PLUGIN_URL . 'admin/assets/admin.js', array(), CRS_VERSION, true );
	}

	public static function menu() {
		add_menu_page(
			'Club Records Snap', 'Club Records', self::CAP,
			'club-records-snap', array( __CLASS__, 'render_dashboard' ),
			'dashicons-camera-alt', 30
		);
		add_submenu_page( 'club-records-snap', 'Dashboard', 'Dashboard', self::CAP, 'club-records-snap', array( __CLASS__, 'render_dashboard' ) );
		add_submenu_page( 'club-records-snap', 'Upload Screenshot', 'Upload Screenshot', self::CAP, 'crs-upload', array( __CLASS__, 'render_upload' ) );
		add_submenu_page( 'club-records-snap', 'Records',  'Records',  self::CAP, 'crs-records', array( __CLASS__, 'render_records' ) );
		add_submenu_page( 'club-records-snap', 'Settings', 'Settings', self::CAP, 'crs-settings', array( __CLASS__, 'render_settings' ) );
	}

	private static function check_cap() {
		if ( ! current_user_can( self::CAP ) ) wp_die( 'Insufficient permissions.' );
	}

	public static function notice() {
		$n = get_transient( 'crs_notice' );
		if ( ! $n ) return;
		delete_transient( 'crs_notice' );
		$type = is_array( $n ) && isset( $n['type'] ) ? $n['type'] : 'success';
		$msg  = is_array( $n ) ? ( $n['msg'] ?? '' ) : $n;
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . wp_kses_post( $msg ) . '</p></div>';
	}

	private static function set_notice( $msg, $type = 'success' ) {
		set_transient( 'crs_notice', array( 'msg' => $msg, 'type' => $type ), 30 );
	}

	/* -------------- Renderers -------------- */

	public static function render_dashboard() {
		self::check_cap();
		$stats = array(
			'records'   => CRS_Records::count(),
			'last_seed' => get_option( 'crs_last_seed' ),
			'claude_set'=> ! empty( crs_get_settings()['claude_api_key'] ),
		);
		include CRS_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	public static function render_records() {
		self::check_cap();
		$sex_filter = isset( $_GET['sex'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_GET['sex'] ) ), 0, 1 ) ) : '';
		if ( $sex_filter === 'F' || $sex_filter === 'M' ) {
			$records = CRS_Records::for_sex( $sex_filter );
		} else {
			$records = CRS_Records::all();
			$sex_filter = '';
		}
		include CRS_PLUGIN_DIR . 'admin/views/records.php';
	}

	public static function render_upload() {
		self::check_cap();
		$review = get_transient( 'crs_review_' . get_current_user_id() );
		include CRS_PLUGIN_DIR . 'admin/views/upload.php';
	}

	public static function render_settings() {
		self::check_cap();
		$settings = crs_get_settings();
		include CRS_PLUGIN_DIR . 'admin/views/settings.php';
	}

	/* -------------- Handlers -------------- */

	public static function handle_save_settings() {
		self::check_cap();
		check_admin_referer( 'crs_save_settings' );
		$patch = array(
			'club_name'          => sanitize_text_field( wp_unslash( $_POST['club_name'] ?? '' ) ),
			'club_short'         => sanitize_text_field( wp_unslash( $_POST['club_short'] ?? '' ) ),
			'ninja_women_id'     => (int) ( $_POST['ninja_women_id'] ?? 0 ),
			'ninja_men_id'       => (int) ( $_POST['ninja_men_id'] ?? 0 ),
			'ninja_endpoint'     => esc_url_raw( wp_unslash( $_POST['ninja_endpoint'] ?? '' ) ),
			'ninja_nonce'        => sanitize_text_field( wp_unslash( $_POST['ninja_nonce'] ?? '' ) ),
			'record_colour'      => sanitize_hex_color( wp_unslash( $_POST['record_colour'] ?? '#c0392b' ) ),
			'claude_api_key'     => trim( wp_unslash( $_POST['claude_api_key'] ?? '' ) ),
			'claude_model'       => sanitize_text_field( wp_unslash( $_POST['claude_model'] ?? '' ) ),
			'performances_since' => sanitize_text_field( wp_unslash( $_POST['performances_since'] ?? '2022-01-01' ) ),
		);
		crs_update_settings( $patch );
		self::set_notice( 'Settings saved.' );
		wp_safe_redirect( admin_url( 'admin.php?page=crs-settings' ) );
		exit;
	}

	public static function handle_test_claude() {
		self::check_cap();
		check_admin_referer( 'crs_test_claude' );
		$res = CRS_Claude::test_connection();
		if ( is_wp_error( $res ) ) {
			self::set_notice( 'Claude API test failed: ' . esc_html( $res->get_error_message() ), 'error' );
		} else {
			self::set_notice( 'Claude API connection successful (200 OK).' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=crs-settings' ) );
		exit;
	}

	public static function handle_run_seed() {
		self::check_cap();
		check_admin_referer( 'crs_run_seed' );
		$res = CRS_Seeder::run();
		$msg = sprintf(
			'Seed complete: %d women, %d men records imported. %d rows skipped (blanks/headers/UKA-disallowed).',
			$res['women'], $res['men'], $res['skipped']
		);
		if ( ! empty( $res['errors'] ) ) {
			$msg .= ' Errors: ' . implode( '; ', array_map( 'esc_html', $res['errors'] ) );
			self::set_notice( $msg, 'warning' );
		} else {
			self::set_notice( $msg );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=club-records-snap' ) );
		exit;
	}

	public static function handle_process_upload() {
		self::check_cap();
		check_admin_referer( 'crs_process_upload' );

		if ( empty( $_FILES['screenshot']['tmp_name'] ) ) {
			self::set_notice( 'No file uploaded.', 'error' );
			wp_safe_redirect( admin_url( 'admin.php?page=crs-upload' ) ); exit;
		}

		$tmp        = $_FILES['screenshot']['tmp_name'];
		$media_type = $_FILES['screenshot']['type'] ?: 'image/png';
		$context    = array(
			'sex'   => sanitize_text_field( wp_unslash( $_POST['ctx_sex'] ?? '' ) ),
			'year'  => (int) ( $_POST['ctx_year'] ?? 0 ),
			'event' => sanitize_text_field( wp_unslash( $_POST['ctx_event'] ?? '' ) ),
		);

		$review = CRS_Snap::process_image( $tmp, $media_type, $context );
		if ( is_wp_error( $review ) ) {
			self::set_notice( 'Extraction failed: ' . esc_html( $review->get_error_message() ), 'error' );
			wp_safe_redirect( admin_url( 'admin.php?page=crs-upload' ) ); exit;
		}

		// Save uploaded image to media library for the audit log.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attach_id = media_handle_upload( 'screenshot', 0 );
		$attach_id = is_wp_error( $attach_id ) ? null : (int) $attach_id;

		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'crs_uploads', array(
			'filename'        => $_FILES['screenshot']['name'],
			'attachment_id'   => $attach_id,
			'context_year'    => $review['year'] ?: null,
			'context_sex'     => $review['sex'] ?: null,
			'context_event'   => $review['event'] ?: null,
			'extracted_count' => count( $review['candidates'] ),
			'raw_extraction'  => $review['raw'] ?? '',
			'uploaded_by'     => get_current_user_id(),
		) );
		$review['upload_id'] = (int) $wpdb->insert_id;

		set_transient( 'crs_review_' . get_current_user_id(), $review, HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=crs-upload' ) );
		exit;
	}

	public static function handle_commit_review() {
		self::check_cap();
		check_admin_referer( 'crs_commit_review' );

		$review = get_transient( 'crs_review_' . get_current_user_id() );
		if ( ! $review ) {
			self::set_notice( 'Review session expired. Re-upload the screenshot.', 'error' );
			wp_safe_redirect( admin_url( 'admin.php?page=crs-upload' ) ); exit;
		}

		$selected = isset( $_POST['accept'] ) && is_array( $_POST['accept'] ) ? array_map( 'intval', $_POST['accept'] ) : array();
		$to_commit = array();
		foreach ( $review['candidates'] as $i => $c ) {
			if ( in_array( $i, $selected, true ) ) $to_commit[] = $c;
		}

		$res = CRS_Snap::commit( $to_commit, $review['upload_id'] ?? 0 );

		// Update upload audit row.
		if ( ! empty( $review['upload_id'] ) ) {
			global $wpdb;
			$wpdb->update( $wpdb->prefix . 'crs_uploads',
				array( 'records_updated' => $res['created'] + $res['updated'] ),
				array( 'id' => $review['upload_id'] )
			);
		}

		delete_transient( 'crs_review_' . get_current_user_id() );
		self::set_notice( sprintf(
			'%d created, %d updated, %d skipped from %d selected rows.',
			$res['created'], $res['updated'], $res['skipped'], count( $to_commit )
		) );
		wp_safe_redirect( admin_url( 'admin.php?page=crs-records' ) );
		exit;
	}

	public static function handle_save_record() {
		self::check_cap();
		check_admin_referer( 'crs_save_record' );
		$id = (int) ( $_POST['id'] ?? 0 );
		$fields = array(
			'sex'                => strtoupper( substr( sanitize_text_field( wp_unslash( $_POST['sex'] ?? 'F' ) ), 0, 1 ) ),
			'age_group'          => sanitize_text_field( wp_unslash( $_POST['age_group'] ?? '' ) ),
			'event'              => sanitize_text_field( wp_unslash( $_POST['event'] ?? '' ) ),
			'performance_raw'    => sanitize_text_field( wp_unslash( $_POST['performance_raw'] ?? '' ) ),
			'athlete_name'       => sanitize_text_field( wp_unslash( $_POST['athlete_name'] ?? '' ) ),
			'venue'              => sanitize_text_field( wp_unslash( $_POST['venue'] ?? '' ) ),
			'perf_date'          => sanitize_text_field( wp_unslash( $_POST['perf_date'] ?? '' ) ) ?: null,
			'is_manual_override' => ! empty( $_POST['is_manual_override'] ) ? 1 : 0,
			'source'             => $id ? 'manual' : 'manual',
			'notes'              => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
		);
		$fields['performance_value'] = CRS_PerfValue::parse( $fields['performance_raw'], $fields['event'] )['value'];
		if ( $id ) {
			CRS_Records::update_fields( $id, $fields );
		} else {
			CRS_Records::maybe_upsert( $fields, true );
		}
		self::set_notice( 'Record saved.' );
		wp_safe_redirect( admin_url( 'admin.php?page=crs-records' ) );
		exit;
	}

	public static function handle_delete_record() {
		self::check_cap();
		check_admin_referer( 'crs_delete_record' );
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( $id ) CRS_Records::delete( $id );
		self::set_notice( 'Record deleted.' );
		wp_safe_redirect( admin_url( 'admin.php?page=crs-records' ) );
		exit;
	}
}
