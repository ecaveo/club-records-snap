<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap crs-wrap">
	<h1>Upload Screenshot</h1>
	<?php CRS_Admin::notice(); ?>
	<?php if ( ! empty( $inline_notice ) ) CRS_Admin::inline_notice( $inline_notice[0], $inline_notice[1] ); ?>

	<?php if ( ! $review ) : ?>
		<p>Drop or browse to a Power of 10 club rankings screenshot. Claude will read it and propose record updates. You review and confirm before anything is saved.</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=crs-upload' ) ); ?>" enctype="multipart/form-data" class="crs-upload-form">
			<?php wp_nonce_field( 'crs_extract' ); ?>
			<input type="hidden" name="crs_action" value="extract" />

			<div class="crs-dropzone" id="crs-dropzone">
				<input type="file" name="screenshot" id="crs-screenshot" accept="image/*" required />
				<p class="crs-dropzone-hint">Click to choose, or drop a screenshot here.</p>
			</div>

			<details style="margin-top:1em;">
				<summary>Override what's in the screenshot (only if Claude misreads the header)</summary>
				<table class="form-table">
					<tr><th>Sex</th><td><select name="ctx_sex"><option value="">(auto)</option><option value="F">Women</option><option value="M">Men</option></select></td></tr>
					<tr><th>Year</th><td><input type="number" name="ctx_year" min="2000" max="2099" placeholder="auto" /></td></tr>
					<tr><th>Event</th><td><input type="text" name="ctx_event" placeholder="auto, e.g. 100 / Mile / High Jump" /></td></tr>
				</table>
			</details>

			<p style="margin-top:1em;"><button class="button button-primary button-large" type="submit">Extract with Claude →</button></p>
		</form>

	<?php else : ?>

		<h2>Review what Claude extracted</h2>
		<p>
			Detected:
			<strong><?php echo esc_html( $review['event'] ?: '?' ); ?></strong>
			<strong><?php echo esc_html( $review['sex'] === 'F' ? 'Women' : ( $review['sex'] === 'M' ? 'Men' : '?' ) ); ?></strong>
			<strong><?php echo esc_html( $review['year'] ?: '?' ); ?></strong>
			· <?php echo (int) count( $review['candidates'] ); ?> rows
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'crs_commit_review' ); ?>
			<input type="hidden" name="action" value="crs_commit_review" />
			<input type="hidden" name="upload_id" value="<?php echo (int) ( $review['upload_id'] ?? 0 ); ?>" />

			<table class="widefat striped crs-review-table">
				<thead>
					<tr><th>✓</th><th>Action</th><th>Age</th><th>Athlete</th><th>Performance</th><th>Wind</th><th>Venue</th><th>Date</th><th>vs existing</th></tr>
				</thead>
				<tbody>
				<?php foreach ( $review['candidates'] as $i => $c ) :
					$is_action  = in_array( $c['suggested_action'], array( 'create', 'update' ), true );
					$badge_cls  = 'crs-action-' . esc_attr( $c['suggested_action'] );
					$labels = array(
						'create'           => 'CREATE',
						'update'           => 'UPDATE',
						'skip_uka'         => 'SKIP (UKA)',
						'skip_wind'        => 'SKIP (wind)',
						'skip_not_better'  => 'SKIP (not better)',
					);
					// Serialise the whole candidate as a hidden JSON input so commit
					// can rebuild it without any server-side cross-request storage.
					$json = wp_json_encode( $c );
				?>
					<tr>
						<td>
							<input type="checkbox" name="accept[]" value="<?php echo (int) $i; ?>" <?php checked( $is_action ); ?> />
							<input type="hidden" name="candidates[<?php echo (int) $i; ?>]" value="<?php echo esc_attr( $json ); ?>" />
						</td>
						<td><span class="crs-action-badge <?php echo $badge_cls; ?>"><?php echo esc_html( $labels[ $c['suggested_action'] ] ?? $c['suggested_action'] ); ?></span></td>
						<td><?php echo esc_html( $c['age_group'] ); ?></td>
						<td><?php echo esc_html( $c['athlete_name'] ); ?></td>
						<td><strong><?php echo esc_html( $c['performance_raw'] ); ?></strong></td>
						<td><?php echo esc_html( $c['wind'] ); ?></td>
						<td><?php echo esc_html( $c['venue'] ); ?></td>
						<td><?php echo esc_html( $c['perf_date'] ?: '' ); ?></td>
						<td><small><?php echo esc_html( $c['reason'] ); ?></small></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<p style="margin-top:1em;">
				<button class="button button-primary button-large" type="submit">Save selected rows</button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=crs-upload' ) ); ?>">Discard &amp; start over</a>
			</p>
		</form>

	<?php endif; ?>
</div>
