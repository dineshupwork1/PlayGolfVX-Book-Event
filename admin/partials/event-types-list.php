<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
$location    = PGVXBE_Utilities::get_location( $location_id );
if ( ! $location ) {
	echo '<div class="wrap pgvxbe-admin"><p>Invalid location.</p></div>';
	return;
}
$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . PGVXBE_Utilities::table( 'event_types' ) . ' WHERE location_id = %d ORDER BY sort_order ASC, id ASC', $location_id ) );
if ( isset( $_GET['saved'] ) ) {
	PGVXBE_Admin::notice( 'Event type saved.' );
}
if ( isset( $_GET['deleted'] ) ) {
	PGVXBE_Admin::notice( 'Event type deleted.' );
}
?>
<div class="wrap pgvxbe-admin">
	<p class="pgvxbe-breadcrumb"><a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Locations</a> &gt; <?php echo esc_html( $location->name ); ?> &gt; Event Types</p>
	<h1 class="wp-heading-inline">Event Types — <?php echo esc_html( $location->name ); ?></h1>
	<a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'action' => 'add', 'location_id' => $location_id ) ) ); ?>" class="page-title-action">Add New Event Type</a>
	<hr class="wp-header-end">

	<div class="pgvxbe-admin-table-wrap">
		<table class="widefat striped pgvxbe-admin-table">
			<thead>
				<tr>
					<th>Title</th>
					<th>Description</th>
					<th>Price Title</th>
					<th>Price</th>
					<th>Image</th>
					<th>Show Beverage</th>
					<th>Sort</th>
					<th>Status</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr><td colspan="9">No event types yet.</td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$edit_url = PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'action' => 'edit', 'id' => $row->id, 'location_id' => $location_id ) );
					?>
					<tr>
						<td>
							<a class="pgvxbe-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $row->title ); ?></a>
						</td>
						<td><span class="pgvxbe-secondary"><?php echo esc_html( wp_trim_words( $row->description, 12 ) ); ?></span></td>
						<td><?php echo esc_html( $row->price_title ); ?></td>
						<td><?php echo esc_html( $row->price ); ?></td>
						<td><?php echo $row->image_id ? wp_get_attachment_image( $row->image_id, array( 50, 50 ) ) : '—'; ?></td>
						<td><?php echo $row->show_beverage ? 'Yes' : 'No'; ?></td>
						<td><?php echo esc_html( $row->sort_order ); ?></td>
						<td><span class="pgvxbe-badge pgvxbe-badge-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( ucfirst( $row->status ) ); ?></span></td>
						<td class="pgvxbe-actions">
							<div class="pgvxbe-action-group">
								<a class="button button-small pgvxbe-btn-food" href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-food-packages', array( 'event_type_id' => $row->id ) ) ); ?>">Food Package</a>
								<a class="button button-small pgvxbe-btn-bev" href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-bev-packages', array( 'event_type_id' => $row->id ) ) ); ?>">Beverage Package</a>
								<a class="button button-small pgvxbe-btn-edit" href="<?php echo esc_url( $edit_url ); ?>">Edit</a>
								<a class="button button-small pgvxbe-btn-danger pgvxbe-confirm-delete" href="<?php echo esc_url( wp_nonce_url( PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'action' => 'delete', 'id' => $row->id, 'location_id' => $location_id ) ), 'pgvxbe_delete_event_type_' . $row->id ) ); ?>">Delete</a>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
