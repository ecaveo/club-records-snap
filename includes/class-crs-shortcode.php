<?php
/**
 * [crs_records] shortcode renderer.
 *
 * Same UX as the old Athletics Club Records v0.3.4 plugin:
 *  - Default gender="all" → both sexes with W/M/All radios
 *  - hide_empty default ON → only rows with data
 *  - UKA event eligibility filter applied (no U14 Marathon etc.)
 *
 * @package ClubRecordsSnap
 */

defined( 'ABSPATH' ) || exit;

class CRS_Shortcode {

	public static function init() {
		add_shortcode( 'crs_records', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		wp_register_style( 'crs-public', CRS_PLUGIN_URL . 'public/assets/public.css', array(), CRS_VERSION );
	}

	public static function render( $atts ) {
		wp_enqueue_style( 'crs-public' );

		$atts = shortcode_atts( array(
			'gender'      => 'all',
			'filter'      => '1',
			'hide_empty'  => '1',
			'default_sex' => 'all',
		), $atts, 'crs_records' );

		$mode = strtolower( $atts['gender'] );
		if ( ! in_array( $mode, array( 'all', 'women', 'men' ), true ) ) $mode = 'all';

		if ( $mode === 'women' )      { $rows = CRS_Records::for_sex( 'F' ); $sexes = array( 'F' ); }
		elseif ( $mode === 'men' )    { $rows = CRS_Records::for_sex( 'M' ); $sexes = array( 'M' ); }
		else                          { $rows = array_merge( CRS_Records::for_sex( 'F' ), CRS_Records::for_sex( 'M' ) ); $sexes = array( 'F', 'M' ); }

		$by = array();
		foreach ( $rows as $r ) {
			$by[ $r->sex ][ $r->event ][ $r->age_group ] = $r;
		}

		$age_groups   = crs_age_groups();
		$settings     = crs_get_settings();
		$events_flat  = array_merge( ...array_values( crs_events() ) );
		$show_sex_col = ( $mode === 'all' );
		$show_radios  = ( $mode === 'all' );
		$default_sex  = strtoupper( substr( $atts['default_sex'], 0, 1 ) );
		if ( ! in_array( $default_sex, array( 'F', 'M' ), true ) ) $default_sex = 'A';

		ob_start();
		?>
		<div class="crs-records-wrapper" data-gender="<?php echo esc_attr( $mode ); ?>">
			<div class="crs-controls">
				<?php if ( $show_radios ) : $name = 'crs-sex-' . uniqid(); ?>
					<div class="crs-control-group crs-sex-filter">
						<strong>Show:</strong>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>" value="A"<?php checked( $default_sex, 'A' ); ?>> All</label>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>" value="F"<?php checked( $default_sex, 'F' ); ?>> Women</label>
						<label><input type="radio" name="<?php echo esc_attr( $name ); ?>" value="M"<?php checked( $default_sex, 'M' ); ?>> Men</label>
					</div>
				<?php endif; ?>
				<div class="crs-control-group crs-hide-empty-group">
					<label><input type="checkbox" class="crs-hide-empty"<?php checked( (bool) $atts['hide_empty'] ); ?>> Hide empty rows</label>
				</div>
				<?php if ( $atts['filter'] === '1' ) : ?>
					<div class="crs-control-group crs-filter">
						<input type="search" class="crs-filter-input" placeholder="Filter by event, athlete, venue&hellip;" />
					</div>
				<?php endif; ?>
			</div>

			<table class="ninja_table_pro crs-records" cellspacing="0" cellpadding="0">
				<thead>
					<tr>
						<?php if ( $show_sex_col ) : ?><th>Sex</th><?php endif; ?>
						<th>Event</th><th>Age Group</th><th>Performance</th><th>Athlete</th><th>Venue</th><th>Date</th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $sexes as $sex ) :
						foreach ( $events_flat as $event ) :
							foreach ( $age_groups as $ag => $ag_def ) :
								if ( ! crs_event_allowed( $event, $ag ) ) continue;
								$r = $by[ $sex ][ $event ][ $ag ] ?? null;
								$cls = 'crs-row';
								if ( ! $r ) $cls .= ' crs-empty';
								?>
								<tr class="<?php echo esc_attr( $cls ); ?>" data-sex="<?php echo esc_attr( $sex ); ?>" data-empty="<?php echo $r ? '0' : '1'; ?>">
									<?php if ( $show_sex_col ) : ?><td><?php echo esc_html( $sex === 'F' ? 'W' : 'M' ); ?></td><?php endif; ?>
									<td><?php echo esc_html( $event ); ?></td>
									<td><?php echo esc_html( $ag_def['label'] ); ?></td>
									<td style="color: <?php echo esc_attr( $settings['record_colour'] ); ?>; font-weight:bold;"><?php echo $r ? esc_html( $r->performance_raw ) : ''; ?></td>
									<td><?php echo $r ? esc_html( $r->athlete_name ) : ''; ?></td>
									<td><?php echo $r ? esc_html( $r->venue ) : ''; ?></td>
									<td><?php echo $r && $r->perf_date ? esc_html( date_i18n( 'd/m/Y', strtotime( $r->perf_date ) ) ) : ''; ?></td>
								</tr>
								<?php
							endforeach;
						endforeach;
					endforeach;
					?>
				</tbody>
			</table>
		</div>
		<script>
		(function(){
			var w = document.currentScript.previousElementSibling;
			if (!w) return;
			var rows = w.querySelectorAll('tbody tr');
			var sexRadios = w.querySelectorAll('.crs-sex-filter input[type=radio]');
			var hideEmptyCb = w.querySelector('.crs-hide-empty');
			var searchInput = w.querySelector('.crs-filter-input');

			function getSelectedSex(){
				for (var i=0; i<sexRadios.length; i++) if (sexRadios[i].checked) return sexRadios[i].value;
				return 'A';
			}
			function applyFilters(){
				var sex   = getSelectedSex();
				var hide  = hideEmptyCb ? hideEmptyCb.checked : false;
				var q     = searchInput ? searchInput.value.toLowerCase() : '';
				rows.forEach(function(tr){
					var rSex   = tr.getAttribute('data-sex');
					var rEmpty = tr.getAttribute('data-empty') === '1';
					var show = true;
					if (sex !== 'A' && rSex !== sex) show = false;
					if (hide && rEmpty)             show = false;
					if (show && q && tr.innerText.toLowerCase().indexOf(q) === -1) show = false;
					tr.style.display = show ? '' : 'none';
				});
			}
			sexRadios.forEach(function(r){ r.addEventListener('change', applyFilters); });
			if (hideEmptyCb) hideEmptyCb.addEventListener('change', applyFilters);
			if (searchInput) searchInput.addEventListener('input', applyFilters);
			applyFilters();
		})();
		</script>
		<?php
		return ob_get_clean();
	}
}
