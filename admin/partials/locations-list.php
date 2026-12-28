<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$rows = $wpdb->get_results( 'SELECT * FROM ' . PGVXBE_Utilities::table( 'locations' ) . ' ORDER BY name ASC' );
if ( isset( $_GET['saved'] ) ) {
	PGVXBE_Admin::notice( 'Location saved successfully.' );
}
if ( isset( $_GET['deleted'] ) ) {
	PGVXBE_Admin::notice( 'Location deleted.' );
}
?>
<div class="wrap pgvxbe-admin">
	<h1 class="wp-heading-inline">Locations</h1>
	<a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations', array( 'action' => 'add' ) ) ); ?>" class="page-title-action">Add New Location</a>
	<hr class="wp-header-end">

	<div class="pgvxbe-admin-table-wrap">
		<table class="widefat striped pgvxbe-admin-table pgvxbe-locations-table">
			<thead>
				<tr>
					<th>Name</th>
					<th>Slug</th>
					<th>Address</th>
					<th>Contact</th>
					<th>Status</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr><td colspan="6">No locations yet.</td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$edit_url   = PGVXBE_Utilities::admin_url( 'pgvxbe-locations', array( 'action' => 'edit', 'id' => $row->id ) );
					$delete_url = wp_nonce_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations', array( 'action' => 'delete', 'id' => $row->id ) ), 'pgvxbe_delete_location_' . $row->id );
					?>
					<tr>
						<td class="pgvxbe-col-name">
							<a class="pgvxbe-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $row->name ); ?></a>
						</td>
						<td class="pgvxbe-col-slug">
							<code><?php echo esc_html( $row->slug ); ?></code>
						</td>
						<td class="pgvxbe-col-address">
							<span class="pgvxbe-secondary"><?php echo esc_html( wp_trim_words( $row->address, 14 ) ); ?></span>
						</td>
						<td class="pgvxbe-col-contact">
							<?php if ( $row->email ) : ?>
								<a class="pgvxbe-secondary" href="mailto:<?php echo esc_attr( $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a>
							<?php endif; ?>
							<?php if ( $row->phone ) : ?>
								<span class="pgvxbe-secondary"><?php echo esc_html( $row->phone ); ?></span>
							<?php endif; ?>
						</td>
						<td class="pgvxbe-col-status">
							<span class="pgvxbe-badge pgvxbe-badge-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( ucfirst( $row->status ) ); ?></span>
						</td>
						<td class="pgvxbe-actions">
							<div class="pgvxbe-action-group">
								<a class="button button-small pgvxbe-btn-event" href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'location_id' => $row->id ) ) ); ?>">Event Type</a>
								<a class="button button-small pgvxbe-btn-hours pgvxbe-open-hours" href="#" data-location-id="<?php echo esc_attr( $row->id ); ?>" data-location-name="<?php echo esc_attr( $row->name ); ?>">Hours</a>
								<a class="button button-small pgvxbe-btn-timing pgvxbe-open-timing" href="#" data-location-id="<?php echo esc_attr( $row->id ); ?>" data-location-name="<?php echo esc_attr( $row->name ); ?>">Timing</a>
								<a class="button button-small pgvxbe-btn-edit" href="<?php echo esc_url( $edit_url ); ?>">Edit</a>
								<a class="button button-small pgvxbe-btn-danger pgvxbe-confirm-delete" href="<?php echo esc_url( $delete_url ); ?>">Delete</a>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
<?php include PGVXBE_PLUGIN_DIR . 'admin/partials/hours-modal.php'; ?>
<?php include PGVXBE_PLUGIN_DIR . 'admin/partials/timing-modal.php'; ?>
