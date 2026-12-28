<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$row = $id ? PGVXBE_Utilities::get_location( $id ) : null;
?>
<div class="wrap pgvxbe-admin">
	<p class="pgvxbe-breadcrumb"><a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Locations</a> &gt; <?php echo $row ? 'Edit' : 'Add'; ?> Location</p>
	<h1><?php echo $row ? 'Edit Location' : 'Add Location'; ?></h1>
	<form method="post" class="pgvxbe-form">
		<?php wp_nonce_field( 'pgvxbe_save_location' ); ?>
		<input type="hidden" name="pgvxbe_id" value="<?php echo esc_attr( $id ); ?>">
		<div class="pgvxbe-form-card">
			<table class="form-table">
				<tr>
					<th><label for="pgvxbe_name">Name *</label></th>
					<td><input type="text" required class="regular-text pgvxbe-slug-source" name="pgvxbe_name" id="pgvxbe_name" value="<?php echo esc_attr( $row ? $row->name : '' ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_slug">Slug *</label></th>
					<td><input type="text" required class="regular-text pgvxbe-slug-target" name="pgvxbe_slug" id="pgvxbe_slug" value="<?php echo esc_attr( $row ? $row->slug : '' ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_address">Address</label></th>
					<td><textarea class="large-text" rows="3" name="pgvxbe_address" id="pgvxbe_address"><?php echo esc_textarea( $row ? $row->address : '' ); ?></textarea></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_email">Email</label></th>
					<td><input type="email" class="regular-text" name="pgvxbe_email" id="pgvxbe_email" value="<?php echo esc_attr( $row ? $row->email : '' ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_phone">Phone</label></th>
					<td><input type="tel" class="regular-text" name="pgvxbe_phone" id="pgvxbe_phone" value="<?php echo esc_attr( $row ? $row->phone : '' ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_desc">Description</label></th>
					<td><textarea class="large-text" rows="4" name="pgvxbe_desc" id="pgvxbe_desc"><?php echo esc_textarea( $row ? $row->description : '' ); ?></textarea></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_status">Status</label></th>
					<td>
						<select name="pgvxbe_status" id="pgvxbe_status">
							<option value="active" <?php selected( $row ? $row->status : 'active', 'active' ); ?>>Active</option>
							<option value="inactive" <?php selected( $row ? $row->status : '', 'inactive' ); ?>>Inactive</option>
						</select>
					</td>
				</tr>
			</table>
		</div>
		<div class="pgvxbe-form-actions">
			<?php submit_button( 'Save Location', 'primary', 'pgvxbe_save_location', false ); ?>
			<a class="button" href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Cancel</a>
		</div>
	</form>
</div>
