<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$d = $pgvxbe_email;
?>
<!DOCTYPE html>
<html>
<body style="font-family:Arial,sans-serif; padding:30px;">
  <h2><?php echo ! empty( $d['is_inquiry'] ) ? 'New 18+ Guest Inquiry Received' : 'New Booking Inquiry Received'; ?></h2>
  <p><strong>Reference:</strong> #<?php echo esc_html( $d['reference_number'] ); ?></p>
  <p><strong>Submitted:</strong> <?php echo esc_html( $d['created_at'] ); ?></p>
  <hr>
  <h3>Contact Information</h3>
  <p>Name: <?php echo esc_html( $d['first_name'] . ' ' . $d['last_name'] ); ?></p>
  <p>Email: <a href="mailto:<?php echo esc_attr( $d['email'] ); ?>"><?php echo esc_html( $d['email'] ); ?></a></p>
  <p>Phone: <?php echo esc_html( $d['phone'] ); ?></p>
  <p>Notes: <?php echo esc_html( $d['additional_notes'] ); ?></p>
  <hr>
  <h3><?php echo ! empty( $d['is_inquiry'] ) ? 'Inquiry Details' : 'Booking Details'; ?></h3>
  <p>Location: <?php echo esc_html( $d['location_name'] ); ?></p>
  <?php if ( ! empty( $d['is_inquiry'] ) ) : ?>
  <p>Request Type: <?php echo esc_html( $d['event_type_title'] ); ?></p>
  <p>Payment Status: No payment required (large party / extra discount inquiry)</p>
  <?php else : ?>
  <p>Event Type: <?php echo esc_html( $d['event_type_title'] ); ?></p>
  <p>Date: <?php echo esc_html( $d['preferred_date'] ); ?></p>
  <p>Time: <?php echo esc_html( $d['preferred_time_display'] ); ?></p>
  <p>Guests: <?php echo esc_html( $d['num_guests'] ); ?></p>
  <p>Food Package: <?php echo esc_html( $d['food_package_title'] ); ?> — <?php echo esc_html( $d['food_package_price'] ); ?></p>
  <p>Beverage: <?php echo esc_html( $d['beverage_display'] ); ?></p>
  <p>Pricing Tier: <?php echo esc_html( $d['pricing_tier'] ); ?></p>
  <p><strong>Estimated Total: <?php echo esc_html( $d['total_price'] ); ?></strong></p>
  <p>Deposit Charged: <?php echo esc_html( $d['deposit_amount'] ); ?> (20%)</p>
  <p>Payment Status: <?php echo esc_html( $d['payment_status'] ); ?></p>
  <?php echo wp_kses_post( $d['payment_info'] ); ?>
  <?php endif; ?>
  <hr>
  <p><a href="<?php echo esc_url( $d['entry_admin_url'] ); ?>">View Entry in Admin →</a></p>
</body>
</html>
