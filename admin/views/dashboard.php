<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap crs-wrap">
	<h1>Club Records Snap — Dashboard</h1>
	<?php CRS_Admin::notice(); ?>

	<div class="crs-stat-grid">
		<div class="crs-stat"><span class="num"><?php echo (int) $stats['records']; ?></span><span>Records</span></div>
		<div class="crs-stat"><span class="num"><?php echo $stats['claude_set'] ? '✓' : '—'; ?></span><span>Claude API key set</span></div>
		<div class="crs-stat"><span class="num"><?php echo $stats['last_seed'] ? esc_html( date_i18n( 'd M', strtotime( $stats['last_seed'] ) ) ) : '—'; ?></span><span>Last seed</span></div>
	</div>

	<h2>Get started</h2>
	<ol>
		<li>
			<strong>Seed from legacy Ninja Tables</strong> — pulls the existing records page contents into the plugin (one-time).
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block; margin-left:1em;">
				<?php wp_nonce_field( 'crs_run_seed' ); ?>
				<input type="hidden" name="action" value="crs_run_seed" />
				<button class="button button-primary" type="submit">Run seed now</button>
			</form>
		</li>
		<li><strong>Add your Claude API key</strong> in <a href="<?php echo esc_url( admin_url( 'admin.php?page=crs-settings' ) ); ?>">Settings</a> (used for screenshot OCR).</li>
		<li><strong>Drop a Po10 screenshot</strong> in <a href="<?php echo esc_url( admin_url( 'admin.php?page=crs-upload' ) ); ?>">Upload Screenshot</a>. Review what Claude extracted, accept the rows that should become records.</li>
		<li><strong>Display the records publicly</strong> via shortcode <code>[crs_records]</code> (renders both sexes with W/M/All radio filter and UKA event eligibility built in).</li>
	</ol>

	<h2>Shortcode</h2>
	<pre><code>[crs_records]                   <em>// all records, with radio filter</em>
[crs_records gender="women"]    <em>// women only</em>
[crs_records gender="men"]      <em>// men only</em>
[crs_records hide_empty="0"]    <em>// show every event/age cell, even when empty</em></code></pre>
</div>
