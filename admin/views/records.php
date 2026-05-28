<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap crs-wrap">
	<h1>Records <a href="#crs-add-record" class="page-title-action">Add new</a></h1>
	<?php CRS_Admin::notice(); ?>

	<p>
		<a class="button <?php echo $sex_filter === '' ? 'button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=crs-records' ) ); ?>">All</a>
		<a class="button <?php echo $sex_filter === 'F' ? 'button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=crs-records&sex=F' ) ); ?>">Women</a>
		<a class="button <?php echo $sex_filter === 'M' ? 'button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=crs-records&sex=M' ) ); ?>">Men</a>
	</p>

	<table class="widefat striped">
		<thead>
			<tr>
				<th>Sex</th><th>Age</th><th>Event</th><th>Performance</th><th>Athlete</th><th>Venue</th><th>Date</th><th>Source</th><th>Override?</th><th>Actions</th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $records as $r ) : ?>
			<tr>
				<td><?php echo esc_html( $r->sex === 'F' ? 'W' : 'M' ); ?></td>
				<td><?php echo esc_html( $r->age_group ); ?></td>
				<td><?php echo esc_html( $r->event ); ?></td>
				<td><strong><?php echo esc_html( $r->performance_raw ); ?></strong></td>
				<td><?php echo esc_html( $r->athlete_name ); ?></td>
				<td><?php echo esc_html( $r->venue ); ?></td>
				<td><?php echo $r->perf_date ? esc_html( date_i18n( 'd M Y', strtotime( $r->perf_date ) ) ) : ''; ?></td>
				<td><?php echo esc_html( $r->source ); ?></td>
				<td><?php echo $r->is_manual_override ? '✓' : ''; ?></td>
				<td>
					<a class="button button-small" href="#crs-edit-<?php echo (int) $r->id; ?>" onclick="document.getElementById('crs-edit-<?php echo (int) $r->id; ?>').style.display='block';return false;">Edit</a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Delete this record?');">
						<?php wp_nonce_field( 'crs_delete_record' ); ?>
						<input type="hidden" name="action" value="crs_delete_record" />
						<input type="hidden" name="id" value="<?php echo (int) $r->id; ?>" />
						<button class="button button-small button-link-delete" type="submit">Delete</button>
					</form>
				</td>
			</tr>
			<tr id="crs-edit-<?php echo (int) $r->id; ?>" style="display:none; background:#f7f7f7;"><td colspan="10">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="padding:1em;">
					<?php wp_nonce_field( 'crs_save_record' ); ?>
					<input type="hidden" name="action" value="crs_save_record" />
					<input type="hidden" name="id" value="<?php echo (int) $r->id; ?>" />
					<label>Performance: <input type="text" name="performance_raw" value="<?php echo esc_attr( $r->performance_raw ); ?>" /></label>
					<label>Athlete: <input type="text" name="athlete_name" value="<?php echo esc_attr( $r->athlete_name ); ?>" /></label>
					<label>Venue: <input type="text" name="venue" value="<?php echo esc_attr( $r->venue ); ?>" /></label>
					<label>Date: <input type="date" name="perf_date" value="<?php echo esc_attr( $r->perf_date ); ?>" /></label>
					<input type="hidden" name="sex" value="<?php echo esc_attr( $r->sex ); ?>" />
					<input type="hidden" name="age_group" value="<?php echo esc_attr( $r->age_group ); ?>" />
					<input type="hidden" name="event" value="<?php echo esc_attr( $r->event ); ?>" />
					<label><input type="checkbox" name="is_manual_override" value="1" <?php checked( $r->is_manual_override, 1 ); ?> /> Lock this record (manual override — won't be overwritten by screenshot updates)</label>
					<button class="button button-primary" type="submit">Save</button>
				</form>
			</td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h2 id="crs-add-record" style="margin-top:2em;">Add new record manually</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="crs-add-form">
		<?php wp_nonce_field( 'crs_save_record' ); ?>
		<input type="hidden" name="action" value="crs_save_record" />
		<table class="form-table">
			<tr><th>Sex</th><td><select name="sex"><option value="F">Women</option><option value="M">Men</option></select></td></tr>
			<tr><th>Age group</th><td><select name="age_group"><?php foreach ( crs_age_groups() as $code => $b ) printf( '<option value="%s">%s</option>', esc_attr( $code ), esc_html( $b['label'] ) ); ?></select></td></tr>
			<tr><th>Event</th><td><input type="text" name="event" required placeholder="e.g. 100, Mile, High Jump" /></td></tr>
			<tr><th>Performance</th><td><input type="text" name="performance_raw" required placeholder="e.g. 11.42, 4:25.76i, 1.85" /></td></tr>
			<tr><th>Athlete</th><td><input type="text" name="athlete_name" required /></td></tr>
			<tr><th>Venue</th><td><input type="text" name="venue" /></td></tr>
			<tr><th>Date</th><td><input type="date" name="perf_date" /></td></tr>
			<tr><th>Override?</th><td><label><input type="checkbox" name="is_manual_override" value="1" /> Lock (won't be overwritten by screenshot updates)</label></td></tr>
		</table>
		<p><button class="button button-primary" type="submit">Add record</button></p>
	</form>
</div>
