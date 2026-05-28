<?php
/**
 * Admin pages + form handlers.
 *
 * v1.0.2: render-the-review-inline architecture. The form on the upload page
 *         POSTs directly to admin.php?page=crs-upload (NOT admin-post.php),
 *         render_upload() processes the screenshot AND renders the review in
 *         the same request. Commit POSTs every candidate row back as hidden
 *         form fields so we don't need any server-side storage between
 *         extract and commit. This sidesteps both the transient-cache flush
 *         (v1.0.0 bug) and the user-meta-cache flush (v1.0.1 bug) that this
 *         host's object cache was inflicting.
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

	/* -------------- Notice helpers (URL-based, no transients) -------------- */

	public static function notice() {
		if ( empty( $_GET['crs_msg'] ) ) return;
		$type  = isset( $_GET['crs_type'] ) ? sanitize_text_field( wp_unslash( $_GET['crs_type'] ) ) : 'success';
		$type  = in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info';
		$msg   = sanitize_text_field( wp_unslash( $_GET['crs_msg'] ) );
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	/** Render a one-off inline notice (used when we render after a same-request POST). */
	public static function inline_notice( $msg, $type = 'success' ) {
		$type  = in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $msg ) . '</p></div>';
	}

	private static function redirect_with( $url, $msg, $type = 'success' ) {
		$url = add_query_arg( array(
			'crs_msg'  => rawurlencode( $msg ),
			'crs_type' => $type,
		), $url );
		wp_safe_redirect( $url );
		exit;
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

	/**
	 * Upload page: if a screenshot was POSTed to this same page, process it
	 * and render the review. Otherwise render the upload form. No
	 * cross-request storage; this avoids the object-cache eviction that
	 * silently broke the transient and user-meta approaches.
	 */
	public static function render_upload() {
		self::check_cap();

		$review        = null;
		$inline_notice = null;

		$is_upload_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD']
			&& isset( $_POST['crs_action'] ) && 'extract' === $_POST['crs_action'];

		if ( $is_upload_post ) {
			check_admin_referer( 'crs_extract' );

			if ( empty( $_FILES['screenshot']['tmp_name'] ) ) {
				$inline_notice = array( 'No file uploaded.', 'error' );
			} else {
				$tmp        = $_FILES['screenshot']['tmp_name'];
				$media_type = $_FILES['screenshot']['type'] ?: 'image/png';
				$context    = array(
					'sex'   => sanitize_text_field( wp_unslash( $_POST['ctx_sex']   ?? '' ) ),
					'year'  => (int) ( $_POST['ctx_year'] ?? 0 ),
					'event' => sanitize_text_field( wp_unslash( $_POST['ctx_event'] ?? '' ) ),
				);

				error_log( '[CRS] extract starting: ' . $_FILES['screenshot']['name'] );
				$res = CRS_Snap::process_image( $tmp, $media_type, $context );

				if ( is_wp_error( $res ) ) {
					$err = $res->get_error_message();
					error_log( '[CRS] extract failed: ' . $err );
					$inline_notice = array( 'Extraction failed: ' . $err, 'error' );
				} else {
					error_log( '[CRS] extract OK: ' . count( $res['candidates'] ) . ' candidates' );

					// Save attachment to media library for the audit log.
					require_once ABSPATH . 'wp-admin/includes/file.php';
					require_once ABSPATH . 'wp-admin/includes/media.php';
					require_once ABSPATH . 'wp-admin/includes/image.php';
					$attach_id = media_handle_upload( 'screenshot', 0 );
					$attach_id = is_wp_error( $attach_id ) ? null : (int) $attach_id;

					global $wpdb;
					$wpdb->insert( $wpdb->prefix . 'crs_uploads', array(
						'filename'        => $_FILES['screenshot']['name'],
						'attachment_id'   => $attach_id,
						'context_year'    => $res['year'] ?: null,
						'context_sex'     => $res['sex'] ?: null,
						'context_event'   => $res['event'] ?: null,
						'extracted_count' => count( $res['candidates'] ),
						'raw_extraction'  => isset( $res['raw'] ) ? $res['raw'] : '',
						'uploaded_by'     => get_current_user_id(),
					) );
					$res['upload_id'] = (int) $wpdb->insert_id;

					$review        = $res;
					$inline_notice = array(
						sprintf( 'Extracted %d candidate rows. Tick the ones you want to commit and click Save.', count( $review['candidates'] ) ),
						'success'
					);
				}
			}
		}

		include CRS_PLUGIN_DIR . 'admin/views/upload.php';
	}

	public static function render_settings() {
		self::check_cap();
		$settings = crs_get_settings();
		include CRS_PLUGIN_DIR . 'admin/views/settings.php';
	}

	/* -------------- Handlers (admin-post.php endpoints) -------------- */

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
		self::redirect_with( admin_url( 'admin.php?page=crs-settings' ), 'Settings saved.', 'success' );
	}

	public static function handle_test_claude() {
		self::check_cap();
		check_admin_referer( 'crs_test_claude' );
		$res = CRS_Claude::test_connection();
		if ( is_wp_error( $res ) ) {
			$msg = 'Claude API test failed: ' . $res->get_error_message();
			error_log( '[CRS] test_claude failed: ' . $res->get_error_message() );
			self::redirect_with( admin_url( 'admin.php?page=crs-settings' ), $msg, 'error' );
		}
		self::redirect_with( admin_url( 'admin.php?page=crs-settings' ), 'Claude API connection successful (200 OK).', 'success' );
	}

	public static function handle_run_seed() {
		self::check_cap();
		check_admin_referer( 'crs_run_seed' );
		$res = CRS_Seeder::run();
		$msg = sprintf(
			'Seed complete: %d previous seed records wiped, %d women + %d men re-imported, %d rows skipped (blanks/headers/UKA-disallowed). Manually-entered records were not touched.',
			isset( $res['wiped'] ) ? (int) $res['wiped'] : 0, $res['women'], $res['men'], $res['skipped']
		);
		if ( ! empty( $res['errors'] ) ) {
			$msg .= ' Errors: ' . implode( '; ', array_map( 'strip_tags', $res['errors'] ) );
			self::redirect_with( admin_url( 'admin.php?page=club-records-snap' ), $msg, 'warning' );
		}
		self::redirect_with( admin_url( 'admin.php?page=club-records-snap' ), $msg, 'success' );
	}

	/**
	 * Commit reviewed candidates. Each candidate row is POSTed back as a
	 * JSON-encoded hidden input — no server-side cross-request storage needed.
	 */
	public static function handle_commit_review() {
		self::check_cap();
		check_admin_referer( 'crs_commit_review' );

		$upload_id = (int) ( $_POST['upload_id'] ?? 0 );
		$selected  = isset( $_POST['accept'] ) && is_array( $_POST['accept'] ) ? array_map( 'intval', $_POST['accept'] ) : array();
		$raw_rows  = isset( $_POST['candidates'] ) && is_array( $_POST['candidates'] ) ? $_POST['candidates'] : array();

		$to_commit = array();
		foreach ( $raw_rows as $i => $json ) {
			if ( ! in_array( (int) $i, $selected, true ) ) continue;
			$row = json_decode( wp_unslash( $json ), true );
			if ( ! is_array( $row ) ) continue;
			$to_commit[] = $row;
		}

		if ( empty( $to_commit ) ) {
			self::redirect_with( admin_url( 'admin.php?page=crs-upload' ), 'Nothing selected — no records changed.', 'warning' );
		}

		$res = CRS_Snap::commit( $to_commit, $upload_id );

		if ( $upload_id > 0 ) {
			global $wpdb;
			$wpdb->update( $wpdb->prefix . 'crs_uploads',
				array( 'records_updated' => $res['created'] + $res['updated'] ),
				array( 'id' => $upload_id )
			);
		}

		$msg = sprintf(
			'%d created, %d updated, %d skipped from %d selected rows.',
			$res['created'], $res['updated'], $res['skipped'], count( $to_commit )
		);
		self::redirect_with( admin_url( 'admin.php?page=crs-records' ), $msg, 'success' );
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
			'source'             => 'manual',
			'notes'              => sanitize_textarea_field( wp_unslash( $_POST['notes'] ?? '' ) ),
		);
		$fields['performance_value'] = CRS_PerfValue::parse( $fields['performance_raw'], $fields['event'] )['value'];
		if ( $id ) {
			CRS_Records::update_fields( $id, $fields );
		} else {
			CRS_Records::maybe_upsert( $fields, true );
		}
		self::redirect_with( admin_url( 'admin.php?page=crs-records' ), 'Record saved.', 'success' );
	}

	public static function handle_delete_record() {
		self::check_cap();
		check_admin_referer( 'crs_delete_record' );
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( $id ) CRS_Records::delete( $id );
		self::redirect_with( admin_url( 'admin.php?page=crs-records' ), 'Record deleted.', 'success' );
	}
}
