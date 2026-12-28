<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
$location    = PGVXBE_Utilities::get_location( $location_id );
if ( ! $location ) {
	echo '<div class="wrap pgvxbe-admin"><p>Invalid location.</p></div>';
	return;
}
if ( isset( $_GET['connected'] ) ) {
	PGVXBE_Admin::notice( 'Stripe account connected.' );
}
if ( isset( $_GET['incomplete'] ) ) {
	PGVXBE_Admin::notice( 'Stripe onboarding is not finished yet. Click Continue onboarding to complete it.', 'error' );
}
if ( isset( $_GET['disconnected'] ) ) {
	PGVXBE_Admin::notice( 'Stripe account disconnected.' );
}
if ( isset( $_GET['error'] ) ) {
	PGVXBE_Admin::notice( 'Stripe connection failed. Check your secret key in Settings and try again.', 'error' );
}

$account_name      = '';
$charges_enabled   = false;
$details_submitted = false;
$acct              = null;
if ( $location->stripe_account_id ) {
	$acct = PGVXBE_Stripe::retrieve_account( $location->stripe_account_id );
	if ( ! is_wp_error( $acct ) ) {
		$charges_enabled   = ! empty( $acct['charges_enabled'] );
		$details_submitted = ! empty( $acct['details_submitted'] );
		if ( ! empty( $acct['business_profile']['name'] ) ) {
			$account_name = $acct['business_profile']['name'];
		} elseif ( ! empty( $acct['email'] ) ) {
			$account_name = $acct['email'];
		}
	}
}
$connected = $location->stripe_account_id && ! is_wp_error( $acct ) && ( $charges_enabled || $details_submitted );
?>
<div class="wrap pgvxbe-admin pgvxbe-stripe-connect">
	<p class="pgvxbe-breadcrumb"><a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Locations</a> &gt; <?php echo esc_html( $location->name ); ?> &gt; Stripe Connection</p>
	<h1>Stripe Connection — <?php echo esc_html( $location->name ); ?></h1>

	<div class="pgvxbe-stripe-card">
		<?php if ( ! $connected ) : ?>
			<p>Connect this location with Stripe onboarding. The connected account ID is saved automatically after the lounge completes setup. Only the platform publishable and secret keys in Settings are required.</p>
			<?php if ( ! PGVXBE_Stripe::secret_key() ) : ?>
				<p><strong>Add your Stripe Secret Key in Settings first.</strong></p>
			<?php endif; ?>
			<p class="pgvxbe-stripe-actions">
				<button type="button" class="button button-primary pgvxbe-btn-stripe" id="pgvxbe-connect-stripe" data-location-id="<?php echo esc_attr( $location_id ); ?>">
					<?php echo $location->stripe_account_id ? 'Continue onboarding' : 'Connect with Stripe'; ?>
				</button>
			</p>
			<?php if ( $location->stripe_account_id ) : ?>
				<p>Pending Account ID: <code><?php echo esc_html( $location->stripe_account_id ); ?></code></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="pgvxbe-stripe-status">✓ Connected to Stripe</p>
			<p>Account ID: <code><?php echo esc_html( $location->stripe_account_id ); ?></code></p>
			<?php if ( $account_name ) : ?>
				<p>Account Name: <?php echo esc_html( $account_name ); ?></p>
			<?php endif; ?>
			<p class="pgvxbe-stripe-actions">
				<a class="button button-primary pgvxbe-btn-danger" href="<?php echo esc_url( wp_nonce_url( PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'action' => 'disconnect', 'location_id' => $location_id ) ), 'pgvxbe_stripe_disconnect_' . $location_id ) ); ?>">Disconnect</a>
			</p>
		<?php endif; ?>
	</div>
</div>
