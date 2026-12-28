<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$is_food       = 'food' === $kind;
$page          = $is_food ? 'pgvxbe-food-packages' : 'pgvxbe-bev-packages';
$table         = $is_food ? 'food_packages' : 'beverage_packages';
$label         = $is_food ? 'Food Packages' : 'Beverage Packages';
$del_nonce     = $is_food ? 'pgvxbe_delete_food_package_' : 'pgvxbe_delete_bev_package_';
$event_type_id = isset( $_GET['event_type_id'] ) ? absint( $_GET['event_type_id'] ) : 0;
$event_type    = PGVXBE_Utilities::get_event_type( $event_type_id );
if ( ! $event_type ) {
	echo '<div class="wrap pgvxbe-admin"><p>Invalid event type.</p></div>';
	return;
}
$location = PGVXBE_Utilities::get_location( $event_type->location_id );
$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . PGVXBE_Utilities::table( $table ) . ' WHERE event_type_id = %d ORDER BY sort_order ASC, id ASC', $event_type_id ) );
if ( isset( $_GET['saved'] ) ) {
	PGVXBE_Admin::notice( 'Package saved.' );
}
if ( isset( $_GET['deleted'] ) ) {
	PGVXBE_Admin::notice( 'Package deleted.' );
}
$colspan = $is_food ? 10 : 8;
?>
<div class="wrap pgvxbe-admin">
	<p class="pgvxbe-breadcrumb">
		<a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Locations</a> &gt;
		<a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'location_id' => $event_type->location_id ) ) ); ?>"><?php echo esc_html( $location ? $location->name : '' ); ?></a> &gt;
		<?php echo esc_html( $event_type->title ); ?> &gt; <?php echo esc_html( $label ); ?>
	</p>
	<h1 class="wp-heading-inline"><?php echo esc_html( $label ); ?> — <?php echo esc_html( $event_type->title ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( PGVXBE_Utilities::admin_url( $page, array( 'action' => 'add', 'event_type_id' => $event_type_id ) ) ); ?>">Add New</a>
	<hr class="wp-header-end">

	<div class="pgvxbe-admin-table-wrap">
		<table class="widefat striped pgvxbe-admin-table">
			<thead>
				<tr>
					<th>Title</th>
					<th>Image</th>
					<th>Price Per</th>
					<?php if ( $is_food ) : ?>
					<th>Off-Peak 2HR</th>
					<th>Off-Peak 3HR</th>
					<th>Peak 2HR</th>
					<th>Peak 3HR</th>
					<?php else : ?>
					<th>2 Hours</th>
					<th>3 Hours</th>
					<?php endif; ?>
					<th>Sort</th>
					<th>Status</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr><td colspan="<?php echo (int) $colspan; ?>">No packages yet.</td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$bev_2hr  = null !== $row->off_peak_price_2hr ? $row->off_peak_price_2hr : $row->peak_price_2hr;
					$bev_3hr  = null !== $row->off_peak_price_3hr ? $row->off_peak_price_3hr : $row->peak_price_3hr;
					$edit_url = PGVXBE_Utilities::admin_url( $page, array( 'action' => 'edit', 'id' => $row->id, 'event_type_id' => $event_type_id ) );
					?>
					<tr>
						<td>
							<a class="pgvxbe-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $row->title ); ?></a>
						</td>
						<td><?php echo $row->image_id ? wp_get_attachment_image( $row->image_id, array( 50, 50 ) ) : '—'; ?></td>
						<td><?php echo esc_html( $row->price_per ); ?></td>
						<?php if ( $is_food ) : ?>
						<td><?php echo null === $row->off_peak_price_2hr ? '—' : esc_html( PGVXBE_Utilities::format_price( $row->off_peak_price_2hr ) ); ?></td>
						<td><?php echo null === $row->off_peak_price_3hr ? '—' : esc_html( PGVXBE_Utilities::format_price( $row->off_peak_price_3hr ) ); ?></td>
						<td><?php echo null === $row->peak_price_2hr ? '—' : esc_html( PGVXBE_Utilities::format_price( $row->peak_price_2hr ) ); ?></td>
						<td><?php echo null === $row->peak_price_3hr ? '—' : esc_html( PGVXBE_Utilities::format_price( $row->peak_price_3hr ) ); ?></td>
						<?php else : ?>
						<td><?php echo null === $bev_2hr ? '—' : esc_html( PGVXBE_Utilities::format_price( $bev_2hr ) ); ?></td>
						<td><?php echo null === $bev_3hr ? '—' : esc_html( PGVXBE_Utilities::format_price( $bev_3hr ) ); ?></td>
						<?php endif; ?>
						<td><?php echo esc_html( $row->sort_order ); ?></td>
						<td><span class="pgvxbe-badge pgvxbe-badge-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( ucfirst( $row->status ) ); ?></span></td>
						<td class="pgvxbe-actions">
							<div class="pgvxbe-action-group">
								<a class="button button-small pgvxbe-btn-edit" href="<?php echo esc_url( $edit_url ); ?>">Edit</a>
								<a class="button button-small pgvxbe-btn-danger pgvxbe-confirm-delete" href="<?php echo esc_url( wp_nonce_url( PGVXBE_Utilities::admin_url( $page, array( 'action' => 'delete', 'id' => $row->id, 'event_type_id' => $event_type_id ) ), $del_nonce . $row->id ) ); ?>">Delete</a>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
