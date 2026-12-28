<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
$id          = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$row         = $id ? PGVXBE_Utilities::get_event_type( $id ) : null;
if ( $row ) {
	$location_id = (int) $row->location_id;
}
$location = PGVXBE_Utilities::get_location( $location_id );
$image_id = $row ? (int) $row->image_id : 0;
$list_url = PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'location_id' => $location_id ) );
?>
<div class="wrap pgvxbe-admin">
	<p class="pgvxbe-breadcrumb"><a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Locations</a> &gt; <a href="<?php echo esc_url( $list_url ); ?>"><?php echo esc_html( $location ? $location->name : '' ); ?></a> &gt; <?php echo $row ? 'Edit' : 'Add'; ?> Event Type</p>
	<h1><?php echo $row ? 'Edit Event Type' : 'Add Event Type'; ?></h1>
	<form method="post" class="pgvxbe-form">
		<?php wp_nonce_field( 'pgvxbe_save_event_type' ); ?>
		<input type="hidden" name="pgvxbe_et_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="pgvxbe_et_location_id" value="<?php echo esc_attr( $location_id ); ?>">
		<div class="pgvxbe-form-card">
			<table class="form-table">
				<tr>
					<th>Title *</th>
					<td><input type="text" required class="regular-text" name="pgvxbe_et_title" value="<?php echo esc_attr( $row ? $row->title : '' ); ?>"></td>
				</tr>
				<tr>
					<th>Description</th>
					<td><textarea class="large-text" rows="3" name="pgvxbe_et_description"><?php echo esc_textarea( $row ? $row->description : '' ); ?></textarea></td>
				</tr>
				<tr>
					<th>Price Title</th>
					<td><input type="text" class="regular-text" name="pgvxbe_et_price_title" value="<?php echo esc_attr( $row ? $row->price_title : '' ); ?>" placeholder="7-18 guests"></td>
				</tr>
				<tr>
					<th>Price</th>
					<td><input type="text" class="regular-text" name="pgvxbe_et_price" value="<?php echo esc_attr( $row ? $row->price : '' ); ?>" placeholder="Starting at $40/guest"></td>
				</tr>
				<tr>
					<th>Image</th>
					<td>
						<input type="hidden" class="pgvxbe-image-id" name="pgvxbe_et_image_id" value="<?php echo esc_attr( $image_id ); ?>">
						<div class="pgvxbe-image-preview"><?php echo $image_id ? wp_get_attachment_image( $image_id, 'medium' ) : ''; ?></div>
						<button type="button" class="button pgvxbe-upload-image">Select Image</button>
						<button type="button" class="button pgvxbe-remove-image">Remove</button>
					</td>
				</tr>
				<tr>
					<th>Show Beverage</th>
					<td><label><input type="checkbox" name="pgvxbe_et_show_bev" value="1" <?php checked( $row ? (int) $row->show_beverage : 1, 1 ); ?>> Show beverage package step</label></td>
				</tr>
				<tr>
					<th>Sort Order</th>
					<td><input type="number" name="pgvxbe_et_sort_order" value="<?php echo esc_attr( $row ? $row->sort_order : 0 ); ?>"></td>
				</tr>
				<tr>
					<th>Status</th>
					<td>
						<select name="pgvxbe_et_status">
							<option value="active" <?php selected( $row ? $row->status : 'active', 'active' ); ?>>Active</option>
							<option value="inactive" <?php selected( $row ? $row->status : '', 'inactive' ); ?>>Inactive</option>
						</select>
					</td>
				</tr>
			</table>
		</div>
		<div class="pgvxbe-form-actions">
			<?php submit_button( 'Save Event Type', 'primary', 'pgvxbe_save_event_type', false ); ?>
		</div>
	</form>
</div>
