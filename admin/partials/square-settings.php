<?php
/**
 * Square settings and per-location connection table.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$locations = $wpdb->get_results(
	'SELECT id, name, square_merchant_id, square_location_id, square_token_expires_at, square_status, square_scopes FROM ' . PGVXBE_Utilities::table( 'locations' ) . ' ORDER BY name ASC'
);
$wallets   = PGVXBE_Square::wallets();
$choose_id = isset( $_GET['square_choose'] ) ? absint( $_GET['square_choose'] ) : 0;
$choices   = $choose_id ? get_transient( 'pgvxbe_sq_locs_' . $choose_id ) : array();
?>
<div class="wrap pgvxbe-admin">
	<h1>Square</h1>
	<?php if ( isset( $_GET['square_connected'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>Square location connected.</p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['square_disconnected'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>Square location disconnected.</p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['square_error'] ) ) : ?>
		<div class="notice notice-error is-dismissible"><p>Square could not complete that action. Check the application credentials and try again.</p></div>
	<?php endif; ?>

	<form method="post" class="pgvxbe-form">
		<?php wp_nonce_field( 'pgvxbe_save_square' ); ?>
		<div class="pgvxbe-form-card">
			<table class="form-table">
				<tr>
					<th><label for="pgvxbe_square_environment">Environment</label></th>
					<td>
						<select name="pgvxbe_square_environment" id="pgvxbe_square_environment">
							<option value="sandbox" <?php selected( PGVXBE_Square::environment(), 'sandbox' ); ?>>Sandbox</option>
							<option value="production" <?php selected( PGVXBE_Square::environment(), 'production' ); ?>>Production</option>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="pgvxbe_square_application_id">Application ID</label></th>
					<td><input type="text" class="regular-text" name="pgvxbe_square_application_id" id="pgvxbe_square_application_id" value="<?php echo esc_attr( PGVXBE_Square::application_id() ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_square_application_secret">Application Secret</label></th>
					<td>
						<input type="password" class="regular-text" name="pgvxbe_square_application_secret" id="pgvxbe_square_application_secret" value="<?php echo esc_attr( PGVXBE_Settings::masked( 'pgvxbe_square_application_secret' ) ); ?>" autocomplete="new-password">
						<p class="description">Leave the masked value in place to keep the saved secret.</p>
					</td>
				</tr>
				<tr>
					<th><label for="pgvxbe_square_webhook_signature_key">Webhook signature key</label></th>
					<td>
						<input type="password" class="regular-text" name="pgvxbe_square_webhook_signature_key" id="pgvxbe_square_webhook_signature_key" value="<?php echo esc_attr( PGVXBE_Settings::masked( 'pgvxbe_square_webhook_signature_key' ) ); ?>" autocomplete="new-password">
					</td>
				</tr>
				<tr>
					<th>Webhook notification URL</th>
					<td>
						<code><?php echo esc_html( PGVXBE_Square::webhook_url() ); ?></code>
						<p class="description">Register this exact URL in the Square Developer Console. Square signs requests with this URL, so a different address will be rejected.</p>
					</td>
				</tr>
				<tr>
					<th>OAuth redirect URL</th>
					<td><code><?php echo esc_html( PGVXBE_Square::oauth_redirect_url() ); ?></code></td>
				</tr>
				<tr>
					<th>Payment methods</th>
					<td>
						<label><input type="checkbox" checked disabled> Card (always on)</label><br>
						<label><input type="checkbox" name="pgvxbe_square_apple_pay" value="1" <?php checked( $wallets['apple_pay'] ); ?>> Apple Pay</label><br>
						<label><input type="checkbox" name="pgvxbe_square_google_pay" value="1" <?php checked( $wallets['google_pay'] ); ?>> Google Pay</label><br>
						<label><input type="checkbox" name="pgvxbe_square_cash_app" value="1" <?php checked( $wallets['cash_app'] ); ?>> Cash App Pay</label>
						<p class="description">Apple Pay also requires this site's domain to be registered in the Square Developer Console.</p>
					</td>
				</tr>
				<tr>
					<th><label for="pgvxbe_square_currency">Currency</label></th>
					<td><input type="text" class="small-text" name="pgvxbe_square_currency" id="pgvxbe_square_currency" value="<?php echo esc_attr( PGVXBE_Square::currency() ); ?>" maxlength="3"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_square_fee_type">Platform fee</label></th>
					<td>
						<select name="pgvxbe_square_fee_type" id="pgvxbe_square_fee_type">
							<option value="none" <?php selected( PGVXBE_Square::fee_type(), 'none' ); ?>>None</option>
							<option value="percent" <?php selected( PGVXBE_Square::fee_type(), 'percent' ); ?>>Percent of the deposit</option>
							<option value="fixed" <?php selected( PGVXBE_Square::fee_type(), 'fixed' ); ?>>Fixed amount</option>
						</select>
						<input type="number" min="0" step="0.01" name="pgvxbe_square_fee_value" value="<?php echo esc_attr( (string) PGVXBE_Square::fee_value() ); ?>">
						<p class="description">Use 0 or None to charge the location only. A fee above 0 is sent as app_fee_money. Square keeps the fee at or below 90% of a deposit of $5 or more, and 60% below that. Locations connected before the fee was turned on must be reconnected.</p>
					</td>
				</tr>
			</table>
		</div>
		<div class="pgvxbe-form-actions">
			<?php submit_button( 'Save Square Settings', 'primary', 'pgvxbe_save_square', false ); ?>
		</div>
	</form>

	<?php if ( $choose_id && is_array( $choices ) ) : ?>
		<h2>Choose the Square location</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pgvxbe_square_pick_location">
			<input type="hidden" name="location_id" value="<?php echo esc_attr( $choose_id ); ?>">
			<?php wp_nonce_field( 'pgvxbe_square_pick_' . $choose_id ); ?>
			<?php if ( ! $choices ) : ?>
				<p>Square did not return an active location for this seller.</p>
			<?php else : ?>
				<?php foreach ( $choices as $choice ) : ?>
					<p><label><input type="radio" name="square_location_id" value="<?php echo esc_attr( $choice['id'] ); ?>" required> <?php echo esc_html( $choice['name'] . ' (' . $choice['id'] . ')' ); ?></label></p>
				<?php endforeach; ?>
				<?php submit_button( 'Use this Square location', 'secondary', 'submit', false ); ?>
			<?php endif; ?>
		</form>
	<?php endif; ?>

	<h2>Locations</h2>
	<table class="widefat striped pgvxbe-admin-table">
		<thead>
			<tr>
				<th>Location</th>
				<th>Status</th>
				<th>Merchant ID</th>
				<th>Square location ID</th>
				<th>Token expires</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $locations ) : ?>
				<tr><td colspan="6">No locations yet.</td></tr>
			<?php endif; ?>
			<?php foreach ( $locations as $location ) : ?>
				<?php
				$connected = in_array( (string) $location->square_status, array( 'connected', 'token_expired', 'choose_location' ), true );
				$connect_url = wp_nonce_url( admin_url( 'admin-post.php?action=pgvxbe_square_connect&location_id=' . (int) $location->id ), 'pgvxbe_square_connect_' . (int) $location->id );
				$disconnect_url = wp_nonce_url( admin_url( 'admin-post.php?action=pgvxbe_square_disconnect&location_id=' . (int) $location->id ), 'pgvxbe_square_disconnect_' . (int) $location->id );
				?>
				<tr>
					<td><?php echo esc_html( $location->name ); ?></td>
					<td><?php echo esc_html( PGVXBE_Square::status_label( $location ) ); ?></td>
					<td><code><?php echo esc_html( $location->square_merchant_id ? $location->square_merchant_id : '—' ); ?></code></td>
					<td><code><?php echo esc_html( $location->square_location_id ? $location->square_location_id : '—' ); ?></code></td>
					<td><?php echo esc_html( $location->square_token_expires_at ? $location->square_token_expires_at . ' UTC' : '—' ); ?></td>
					<td>
						<?php if ( ! $connected ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( $connect_url ); ?>">Connect Square</a>
						<?php else : ?>
							<a class="button" href="<?php echo esc_url( $connect_url ); ?>">Reconnect</a>
							<a class="button" href="<?php echo esc_url( $disconnect_url ); ?>">Disconnect</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description">API version <?php echo esc_html( PGVXBE_Square::API_VERSION ); ?>. Scopes requested on the next connection: <?php echo esc_html( implode( ', ', PGVXBE_Square::scopes() ) ); ?>.</p>
	<?php if ( 'sandbox' === PGVXBE_Square::environment() ) : ?>
		<p class="description">Sandbox Connect opens a blank page until a test seller is already signed in. In the same browser, open the Square Developer Console, choose Sandbox test accounts, click Open next to the seller, leave that dashboard tab open, then click Connect Square again.</p>
	<?php endif; ?>
</div>
