<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap crs-wrap">
	<h1>Settings</h1>
	<?php CRS_Admin::notice(); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'crs_save_settings' ); ?>
		<input type="hidden" name="action" value="crs_save_settings" />

		<h2>Club</h2>
		<table class="form-table">
			<tr><th>Club name</th><td><input type="text" name="club_name" value="<?php echo esc_attr( $settings['club_name'] ); ?>" class="regular-text" /></td></tr>
			<tr><th>Short name</th><td><input type="text" name="club_short" value="<?php echo esc_attr( $settings['club_short'] ); ?>" class="small-text" /></td></tr>
			<tr><th>Record colour</th><td><input type="text" name="record_colour" value="<?php echo esc_attr( $settings['record_colour'] ); ?>" class="small-text" /> <span class="description">Hex code for performance text on the public table.</span></td></tr>
			<tr><th>Performances since</th><td><input type="date" name="performances_since" value="<?php echo esc_attr( $settings['performances_since'] ); ?>" /> <span class="description">Date the club started recording records.</span></td></tr>
		</table>

		<h2>Claude API (for screenshot OCR)</h2>
		<table class="form-table">
			<tr>
				<th>Claude API key</th>
				<td>
					<input type="password" name="claude_api_key" value="<?php echo esc_attr( $settings['claude_api_key'] ); ?>" class="regular-text" autocomplete="off" />
					<p class="description">Get one at <a href="https://console.anthropic.com/" target="_blank" rel="noopener">console.anthropic.com</a>. Starts with <code>sk-ant-</code>. Stored in WP options.</p>
				</td>
			</tr>
			<tr>
				<th>Model</th>
				<td>
					<select name="claude_model">
						<?php $opts = array(
							'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5 (fast, cheap — recommended)',
							'claude-sonnet-4-6'         => 'Claude Sonnet 4.6 (more accurate, ~10× cost)',
							'claude-opus-4-6'           => 'Claude Opus 4.6 (highest accuracy, slowest)',
						);
						foreach ( $opts as $val => $label ) {
							printf( '<option value="%s"%s>%s</option>', esc_attr( $val ), selected( $settings['claude_model'], $val, false ), esc_html( $label ) );
						} ?>
					</select>
				</td>
			</tr>
		</table>

		<h2>Legacy Ninja Tables (for one-off seed)</h2>
		<table class="form-table">
			<tr><th>Endpoint</th><td><input type="url" name="ninja_endpoint" value="<?php echo esc_attr( $settings['ninja_endpoint'] ); ?>" class="regular-text" /></td></tr>
			<tr><th>Women table ID</th><td><input type="number" name="ninja_women_id" value="<?php echo (int) $settings['ninja_women_id']; ?>" class="small-text" /></td></tr>
			<tr><th>Men table ID</th><td><input type="number" name="ninja_men_id" value="<?php echo (int) $settings['ninja_men_id']; ?>" class="small-text" /></td></tr>
			<tr><th>Public nonce</th><td><input type="text" name="ninja_nonce" value="<?php echo esc_attr( $settings['ninja_nonce'] ); ?>" class="regular-text" /></td></tr>
		</table>

		<p>
			<button class="button button-primary" type="submit">Save settings</button>
		</p>
	</form>

	<hr />

	<h2>Test Claude connection</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'crs_test_claude' ); ?>
		<input type="hidden" name="action" value="crs_test_claude" />
		<button class="button" type="submit">Test API key now</button>
	</form>
</div>
