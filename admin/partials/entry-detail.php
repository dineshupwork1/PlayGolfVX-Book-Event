<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$entry = PGVXBE_Utilities::get_entry( $id );
if ( ! $entry ) {
	echo '<div class="wrap pgvxbe-admin"><p>Entry not found.</p></div>';
	return;
}
$location   = PGVXBE_Utilities::get_location( $entry->location_id );
$is_inquiry = isset( $entry->entry_type ) && 'large_party_inquiry' === $entry->entry_type;
$event_type = $entry->event_type_id ? PGVXBE_Utilities::get_event_type( $entry->event_type_id ) : null;
$food       = $entry->food_package_id ? PGVXBE_Utilities::get_food_package( $entry->food_package_id ) : null;
$bev        = $entry->beverage_package_id ? PGVXBE_Utilities::get_bev_package( $entry->beverage_package_id ) : null;
if ( 'pay_by_host' === $entry->beverage_option ) {
	$bev_label = 'Pay By Host';
} elseif ( 'cash_bar' === $entry->beverage_option ) {
	$bev_label = 'Cash Bar';
} else {
	$bev_label = $bev ? $bev->title : '—';
}

$status_key = $entry->payment_status ? $entry->payment_status : 'pending';
$status_labels = array(
	'paid'                => 'Paid',
	'no_payment_required' => 'No payment',
	'failed'              => 'Failed',
	'pending'             => 'Pending',
	'processing'          => 'Processing',
	'refunded'            => 'Refunded',
	'partially_refunded'  => 'Partially refunded',
	'disputed'            => 'Disputed',
);
$status_label = isset( $status_labels[ $status_key ] ) ? $status_labels[ $status_key ] : ucwords( str_replace( '_', ' ', $status_key ) );

$tier_label = $entry->pricing_tier
	? ucwords( str_replace( '_', ' ', $entry->pricing_tier ) )
	: '—';

$bev_option_label = $entry->beverage_option
	? ucwords( str_replace( '_', ' ', $entry->beverage_option ) )
	: '—';

$guest_name = trim( $entry->first_name . ' ' . $entry->last_name );
$submitted  = $entry->created_at ? date_i18n( 'M j, Y g:i A', strtotime( $entry->created_at ) ) : '—';
?>
<div class="wrap pgvxbe-admin pgvxbe-entry-detail">
	<p class="pgvxbe-back-link">
		<a class="button" href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-entries' ) ); ?>">&larr; Back to Entries</a>
	</p>

	<div class="pgvxbe-detail-header">
		<div class="pgvxbe-detail-header-main">
			<h1>Entry Detail — #<?php echo esc_html( $entry->reference_number ); ?></h1>
			<p class="pgvxbe-detail-subtitle">
				<?php echo esc_html( $location ? $location->name : 'Unknown location' ); ?>
				<span class="pgvxbe-detail-dot">·</span>
				<?php echo esc_html( $is_inquiry ? '18+ Guest Inquiry' : ( $event_type ? $event_type->title : 'Booking' ) ); ?>
			</p>
		</div>
		<span class="pgvxbe-badge pgvxbe-badge-status pgvxbe-badge-status-<?php echo esc_attr( $status_key ); ?>">
			<?php echo esc_html( $status_label ); ?>
		</span>
	</div>

	<div class="pgvxbe-detail-grid">
		<section class="pgvxbe-detail-card">
			<h2><?php echo $is_inquiry ? 'Inquiry Information' : 'Booking Information'; ?></h2>
			<dl class="pgvxbe-detail-list">
				<div class="pgvxbe-detail-row">
					<dt>Location</dt>
					<dd><?php echo esc_html( $location ? $location->name : '—' ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Request Type</dt>
					<dd><?php echo esc_html( $is_inquiry ? '18+ Guest Inquiry (extra discount)' : ( $event_type ? $event_type->title : '—' ) ); ?></dd>
				</div>
				<?php if ( ! $is_inquiry ) : ?>
				<div class="pgvxbe-detail-row">
					<dt>Preferred Date</dt>
					<dd><?php echo esc_html( $entry->preferred_date ? $entry->preferred_date : '—' ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Preferred Time</dt>
					<dd><?php echo esc_html( PGVXBE_Utilities::format_time_range( $entry->preferred_time, $entry->duration_hours ) ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Number of Guests</dt>
					<dd><?php echo esc_html( $entry->number_of_guests ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Pricing Tier</dt>
					<dd><?php echo esc_html( $tier_label ); ?></dd>
				</div>
				<?php endif; ?>
			</dl>
		</section>

		<section class="pgvxbe-detail-card">
			<h2>Contact Information</h2>
			<dl class="pgvxbe-detail-list">
				<div class="pgvxbe-detail-row">
					<dt>Name</dt>
					<dd><?php echo esc_html( $guest_name ? $guest_name : '—' ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Email</dt>
					<dd>
						<?php if ( $entry->email ) : ?>
							<a href="mailto:<?php echo esc_attr( $entry->email ); ?>"><?php echo esc_html( $entry->email ); ?></a>
						<?php else : ?>
							—
						<?php endif; ?>
					</dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Phone</dt>
					<dd>
						<?php if ( $entry->phone ) : ?>
							<a href="tel:<?php echo esc_attr( $entry->phone ); ?>"><?php echo esc_html( $entry->phone ); ?></a>
						<?php else : ?>
							—
						<?php endif; ?>
					</dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Submitted</dt>
					<dd><?php echo esc_html( $submitted ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row pgvxbe-detail-row-notes">
					<dt>Notes</dt>
					<dd><?php echo $entry->additional_notes ? esc_html( $entry->additional_notes ) : '—'; ?></dd>
				</div>
			</dl>
		</section>

		<?php if ( ! $is_inquiry ) : ?>
		<section class="pgvxbe-detail-card">
			<h2>Packages Selected</h2>
			<dl class="pgvxbe-detail-list">
				<div class="pgvxbe-detail-row">
					<dt>Food Package</dt>
					<dd>
						<span class="pgvxbe-detail-value-main"><?php echo esc_html( $food ? $food->title : '—' ); ?></span>
						<span class="pgvxbe-detail-value-meta"><?php echo esc_html( PGVXBE_Utilities::format_price( $entry->food_package_price ) ); ?></span>
					</dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Beverage</dt>
					<dd>
						<span class="pgvxbe-detail-value-main"><?php echo esc_html( $bev_label ); ?></span>
						<span class="pgvxbe-detail-value-meta"><?php echo esc_html( PGVXBE_Utilities::format_price( $entry->beverage_package_price ) ); ?></span>
					</dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Beverage Option</dt>
					<dd><?php echo esc_html( $bev_option_label ); ?></dd>
				</div>
			</dl>
		</section>

		<section class="pgvxbe-detail-card pgvxbe-detail-card-pricing">
			<h2>Pricing</h2>
			<dl class="pgvxbe-detail-list">
				<div class="pgvxbe-detail-row">
					<dt>Food Total</dt>
					<dd><?php echo esc_html( PGVXBE_Utilities::format_price( $entry->food_package_price ) ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Beverage Total</dt>
					<dd><?php echo esc_html( PGVXBE_Utilities::format_price( $entry->beverage_package_price ) ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row pgvxbe-detail-row-total">
					<dt>Grand Total</dt>
					<dd class="pgvxbe-amount-total"><?php echo esc_html( PGVXBE_Utilities::format_price( $entry->total_price ) ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row pgvxbe-detail-row-deposit">
					<dt>Deposit (20%)</dt>
					<dd class="pgvxbe-amount-deposit"><?php echo esc_html( PGVXBE_Utilities::format_price( $entry->deposit_amount ) ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Payment Status</dt>
					<dd>
						<span class="pgvxbe-badge pgvxbe-badge-status pgvxbe-badge-status-<?php echo esc_attr( $status_key ); ?>">
							<?php echo esc_html( $status_label ); ?>
						</span>
					</dd>
				</div>
			</dl>
		</section>

		<section class="pgvxbe-detail-card pgvxbe-detail-card-full">
			<h2>Square Payment</h2>
			<?php if ( isset( $_GET['refunded'] ) ) : ?>
				<div class="notice notice-success"><p>Refund submitted. Square may take a few minutes to mark it completed.</p></div>
			<?php elseif ( isset( $_GET['refund_error'] ) ) : ?>
				<div class="notice notice-error"><p>The refund could not be submitted. Check that the location is still connected and the amount is not above the remaining deposit.</p></div>
			<?php endif; ?>
			<dl class="pgvxbe-detail-list">
				<div class="pgvxbe-detail-row">
					<dt>Payment ID</dt>
					<dd><code><?php echo esc_html( ! empty( $entry->square_payment_id ) ? $entry->square_payment_id : '—' ); ?></code></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Card</dt>
					<dd><?php echo esc_html( ! empty( $entry->square_card_last4 ) ? trim( $entry->square_card_brand . ' •••• ' . $entry->square_card_last4 ) : '—' ); ?></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Receipt</dt>
					<dd>
						<?php if ( ! empty( $entry->square_receipt_url ) ) : ?>
							<a href="<?php echo esc_url( $entry->square_receipt_url ); ?>" target="_blank" rel="noopener noreferrer">View receipt</a>
						<?php else : ?>
							—
						<?php endif; ?>
					</dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Platform fee</dt>
					<dd><?php echo esc_html( PGVXBE_Utilities::format_price( isset( $entry->square_fee_amount ) ? $entry->square_fee_amount : 0 ) ); ?></dd>
				</div>
				<?php if ( ! empty( $entry->square_dispute_state ) ) : ?>
				<div class="pgvxbe-detail-row">
					<dt>Dispute</dt>
					<dd><?php echo esc_html( $entry->square_dispute_state ); ?></dd>
				</div>
				<?php endif; ?>
				<?php if ( ! empty( $entry->legacy_stripe_payment_id ) ) : ?>
				<div class="pgvxbe-detail-row">
					<dt>Legacy Stripe payment</dt>
					<dd><code><?php echo esc_html( $entry->legacy_stripe_payment_id ); ?></code></dd>
				</div>
				<div class="pgvxbe-detail-row">
					<dt>Legacy Stripe charge</dt>
					<dd><code><?php echo esc_html( $entry->legacy_stripe_charge_id ? $entry->legacy_stripe_charge_id : '—' ); ?></code></dd>
				</div>
				<?php endif; ?>
			</dl>
			<?php if ( ! empty( $entry->square_payment_id ) && in_array( $entry->payment_status, array( 'paid', 'partially_refunded' ), true ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pgvxbe-form" style="margin-top:16px;">
					<input type="hidden" name="action" value="pgvxbe_square_refund">
					<input type="hidden" name="entry_id" value="<?php echo esc_attr( $entry->id ); ?>">
					<?php wp_nonce_field( 'pgvxbe_square_refund_' . (int) $entry->id ); ?>
					<p>
						<label>Refund amount
							<input type="number" name="refund_amount" min="0.01" step="0.01" max="<?php echo esc_attr( $entry->deposit_amount ); ?>" value="<?php echo esc_attr( $entry->deposit_amount ); ?>" required>
						</label>
					</p>
					<p>
						<label>Reason
							<input type="text" name="refund_reason" class="regular-text" maxlength="192" placeholder="Optional reason">
						</label>
					</p>
					<?php submit_button( 'Refund deposit', 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</section>
		<?php else : ?>
		<section class="pgvxbe-detail-card pgvxbe-detail-card-full">
			<h2>Payment</h2>
			<dl class="pgvxbe-detail-list">
				<div class="pgvxbe-detail-row">
					<dt>Payment Status</dt>
					<dd>
						<span class="pgvxbe-badge pgvxbe-badge-status pgvxbe-badge-status-no_payment_required">No payment</span>
					</dd>
				</div>
			</dl>
		</section>
		<?php endif; ?>
	</div>
</div>
