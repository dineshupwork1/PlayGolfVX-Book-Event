<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$d = $pgvxbe_email;
?>
<!DOCTYPE html>
<html>
<body style="background:#111; color:#fff; font-family:Arial,sans-serif; padding:30px;">
  <h1 style="color:#F5C518;">THANKS! WE'RE ON IT</h1>
  <p>Hi <?php echo esc_html( $d['first_name'] ); ?>,</p>
  <?php if ( ! empty( $d['is_inquiry'] ) ) : ?>
  <p>We've received your inquiry for a group of more than 18 guests. A planner will reply within 24 hours with options and extra-discount pricing. No payment is required at this time.</p>
  <?php else : ?>
  <p>We've received your event booking request. A planner will reply within 24 hours with availability, a custom quote, and a link to book a 15-minute call.</p>
  <?php endif; ?>
  <hr style="border-color:#333;">
  <h3><?php echo ! empty( $d['is_inquiry'] ) ? 'Inquiry Summary' : 'Booking Summary'; ?></h3>
  <table style="width:100%; border-collapse:collapse;">
    <tr><td style="padding:8px; color:#aaa;">Reference Number</td><td style="padding:8px;">#<?php echo esc_html( $d['reference_number'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Location</td><td style="padding:8px;"><?php echo esc_html( $d['location_name'] ); ?></td></tr>
    <?php if ( ! empty( $d['is_inquiry'] ) ) : ?>
    <tr><td style="padding:8px; color:#aaa;">Request Type</td><td style="padding:8px;"><?php echo esc_html( $d['event_type_title'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Payment</td><td style="padding:8px;">No payment required</td></tr>
    <?php else : ?>
    <tr><td style="padding:8px; color:#aaa;">Event Type</td><td style="padding:8px;"><?php echo esc_html( $d['event_type_title'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Preferred Date</td><td style="padding:8px;"><?php echo esc_html( $d['preferred_date'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Preferred Time</td><td style="padding:8px;"><?php echo esc_html( $d['preferred_time_display'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Number of Guests</td><td style="padding:8px;"><?php echo esc_html( $d['num_guests'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Food Package</td><td style="padding:8px;"><?php echo esc_html( $d['food_package_title'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Beverage Package</td><td style="padding:8px;"><?php echo esc_html( $d['beverage_display'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Estimated Total</td><td style="padding:8px;"><?php echo esc_html( $d['total_price'] ); ?></td></tr>
    <tr><td style="padding:8px; color:#aaa;">Deposit Charged</td><td style="padding:8px;"><?php echo esc_html( $d['deposit_amount'] ); ?> (20%)</td></tr>
    <?php endif; ?>
  </table>
  <hr style="border-color:#333;">
  <?php if ( empty( $d['is_inquiry'] ) ) : ?>
  <p style="color:#aaa; font-size:12px;">
    Prices are subject to state sales tax and 18% mandatory gratuity. Rest of payment is due at the venue.
  </p>
  <?php endif; ?>
  <p>Questions? Reply to this email or contact us at <?php echo esc_html( $d['location_email'] ); ?>.</p>
</body>
</html>
