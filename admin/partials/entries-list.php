<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$entries_t  = PGVXBE_Utilities::table( 'entries' );
$loc_t      = PGVXBE_Utilities::table( 'locations' );
$et_t       = PGVXBE_Utilities::table( 'event_types' );
$fp_t       = PGVXBE_Utilities::table( 'food_packages' );
$location_id = isset( $_GET['filter_location'] ) ? absint( $_GET['filter_location'] ) : 0;
$status      = isset( $_GET['filter_status'] ) ? sanitize_key( wp_unslash( $_GET['filter_status'] ) ) : '';
$search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$from        = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
$to          = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';

$where  = array( '1=1' );
$params = array();
if ( $location_id ) {
	$where[]  = 'e.location_id = %d';
	$params[] = $location_id;
}
if ( $status ) {
	$where[]  = 'e.payment_status = %s';
	$params[] = $status;
}
if ( $from ) {
	$where[]  = 'e.preferred_date >= %s';
	$params[] = $from;
}
if ( $to ) {
	$where[]  = 'e.preferred_date <= %s';
	$params[] = $to;
}
if ( $search ) {
	$where[]  = '(e.reference_number LIKE %s OR e.first_name LIKE %s OR e.last_name LIKE %s OR e.email LIKE %s)';
	$like     = '%' . $wpdb->esc_like( $search ) . '%';
	$params[] = $like;
	$params[] = $like;
	$params[] = $like;
	$params[] = $like;
}

$sql = "SELECT e.*, l.name AS location_name, et.title AS event_type_title, fp.title AS food_title
	FROM {$entries_t} e
	LEFT JOIN {$loc_t} l ON l.id = e.location_id
	LEFT JOIN {$et_t} et ON et.id = e.event_type_id
	LEFT JOIN {$fp_t} fp ON fp.id = e.food_package_id
	WHERE " . implode( ' AND ', $where ) . ' ORDER BY e.id DESC LIMIT 200';

if ( $params ) {
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
} else {
	$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

$locations = $wpdb->get_results( 'SELECT id, name FROM ' . $loc_t . ' ORDER BY name ASC' );

$status_labels = array(
	'paid'                 => 'Paid',
	'no_payment_required'  => 'No payment',
	'failed'               => 'Failed',
	'pending'              => 'Pending',
);
?>
<div class="wrap pgvxbe-admin">
	<h1>Entries</h1>

	<form method="get" class="pgvxbe-filters pgvxbe-entries-filters">
		<input type="hidden" name="page" value="pgvxbe-entries">

		<div class="pgvxbe-filter-field">
			<label for="pgvxbe-filter-location">Location</label>
			<select id="pgvxbe-filter-location" name="filter_location">
				<option value="">All locations</option>
				<?php foreach ( $locations as $loc ) : ?>
					<option value="<?php echo esc_attr( $loc->id ); ?>" <?php selected( $location_id, $loc->id ); ?>><?php echo esc_html( $loc->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="pgvxbe-filter-field">
			<label for="pgvxbe-filter-status">Status</label>
			<select id="pgvxbe-filter-status" name="filter_status">
				<option value="">All statuses</option>
				<option value="paid" <?php selected( $status, 'paid' ); ?>>Paid</option>
				<option value="no_payment_required" <?php selected( $status, 'no_payment_required' ); ?>>No Payment Required</option>
				<option value="failed" <?php selected( $status, 'failed' ); ?>>Failed</option>
				<option value="pending" <?php selected( $status, 'pending' ); ?>>Pending</option>
			</select>
		</div>

		<div class="pgvxbe-filter-field">
			<label for="pgvxbe-filter-from">From</label>
			<input id="pgvxbe-filter-from" type="date" name="from" value="<?php echo esc_attr( $from ); ?>">
		</div>

		<div class="pgvxbe-filter-field">
			<label for="pgvxbe-filter-to">To</label>
			<input id="pgvxbe-filter-to" type="date" name="to" value="<?php echo esc_attr( $to ); ?>">
		</div>

		<div class="pgvxbe-filter-field pgvxbe-filter-search">
			<label for="pgvxbe-filter-search">Search</label>
			<input id="pgvxbe-filter-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Name, email, or reference">
		</div>

		<div class="pgvxbe-filter-actions">
			<?php submit_button( 'Filter', 'secondary', '', false ); ?>
		</div>
	</form>

	<div class="pgvxbe-admin-table-wrap">
		<table class="widefat striped pgvxbe-admin-table pgvxbe-entries-table">
			<thead>
				<tr>
					<th>Reference</th>
					<th>Location</th>
					<th>Event</th>
					<th>Guest</th>
					<th>Schedule</th>
					<th>Guests</th>
					<th>Amount</th>
					<th>Status</th>
					<th>Submitted</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr><td colspan="10">No entries yet.</td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$is_inquiry   = isset( $row->entry_type ) && 'large_party_inquiry' === $row->entry_type;
					$event_label  = $is_inquiry ? '18+ Guest Inquiry' : $row->event_type_title;
					$guest_name   = trim( $row->first_name . ' ' . $row->last_name );
					$time_label   = $is_inquiry ? '—' : PGVXBE_Utilities::format_time_range( $row->preferred_time, $row->duration_hours );
					$date_label   = $is_inquiry || empty( $row->preferred_date ) ? '—' : $row->preferred_date;
					$status_key   = $row->payment_status ? $row->payment_status : 'pending';
					$status_label = isset( $status_labels[ $status_key ] ) ? $status_labels[ $status_key ] : ucwords( str_replace( '_', ' ', $status_key ) );
					$submitted    = $row->created_at ? date_i18n( 'Y-m-d H:i', strtotime( $row->created_at ) ) : '—';
					$view_url     = PGVXBE_Utilities::admin_url( 'pgvxbe-entries', array( 'action' => 'view', 'id' => $row->id ) );
					?>
					<tr>
						<td class="pgvxbe-col-ref">
							<a class="pgvxbe-primary" href="<?php echo esc_url( $view_url ); ?>">#<?php echo esc_html( $row->reference_number ); ?></a>
						</td>
						<td class="pgvxbe-col-location"><?php echo esc_html( $row->location_name ); ?></td>
						<td class="pgvxbe-col-event"><?php echo esc_html( $event_label ); ?></td>
						<td class="pgvxbe-col-guest">
							<span class="pgvxbe-primary"><?php echo esc_html( $guest_name ); ?></span>
							<?php if ( $row->email ) : ?>
								<a class="pgvxbe-secondary" href="mailto:<?php echo esc_attr( $row->email ); ?>" title="<?php echo esc_attr( $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a>
							<?php endif; ?>
						</td>
						<td class="pgvxbe-col-schedule">
							<span class="pgvxbe-primary"><?php echo esc_html( $date_label ); ?></span>
							<span class="pgvxbe-secondary"><?php echo esc_html( $time_label ); ?></span>
						</td>
						<td class="pgvxbe-col-guests"><?php echo $is_inquiry ? '—' : esc_html( $row->number_of_guests ); ?></td>
						<td class="pgvxbe-col-amount">
							<span class="pgvxbe-amount-total"><?php echo esc_html( PGVXBE_Utilities::format_price( $row->total_price ) ); ?></span>
							<?php if ( ! $is_inquiry && (float) $row->deposit_amount > 0 ) : ?>
								<span class="pgvxbe-amount-deposit">Dep. <?php echo esc_html( PGVXBE_Utilities::format_price( $row->deposit_amount ) ); ?></span>
							<?php endif; ?>
						</td>
						<td class="pgvxbe-col-status">
							<span class="pgvxbe-badge pgvxbe-badge-status pgvxbe-badge-status-<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( $status_label ); ?></span>
						</td>
						<td class="pgvxbe-col-submitted">
							<span class="pgvxbe-secondary"><?php echo esc_html( $submitted ); ?></span>
						</td>
						<td class="pgvxbe-actions">
							<div class="pgvxbe-action-group">
								<a class="button button-small pgvxbe-btn-view" href="<?php echo esc_url( $view_url ); ?>">View</a>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
