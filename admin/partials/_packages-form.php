<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$is_food       = 'food' === $kind;
$page          = $is_food ? 'pgvxbe-food-packages' : 'pgvxbe-bev-packages';
$table         = $is_food ? 'food_packages' : 'beverage_packages';
$pfx           = $is_food ? 'pgvxbe_fp_' : 'pgvxbe_bp_';
$nonce         = $is_food ? 'pgvxbe_save_food_package' : 'pgvxbe_save_bev_package';
$save          = $nonce;
$label         = $is_food ? 'Food Package' : 'Beverage Package';
$event_type_id = isset( $_GET['event_type_id'] ) ? absint( $_GET['event_type_id'] ) : 0;
$id            = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$row           = $id ? ( $is_food ? PGVXBE_Utilities::get_food_package( $id ) : PGVXBE_Utilities::get_bev_package( $id ) ) : null;
if ( $row ) {
	$event_type_id = (int) $row->event_type_id;
}
$event_type = PGVXBE_Utilities::get_event_type( $event_type_id );
$location   = $event_type ? PGVXBE_Utilities::get_location( $event_type->location_id ) : null;
$image_id   = $row ? (int) $row->image_id : 0;
$lines      = $row ? PGVXBE_Utilities::decode_lines( $row->description_lines ) : array( '' );
if ( empty( $lines ) ) {
	$lines = array( '' );
}
$list_url = PGVXBE_Utilities::admin_url( $page, array( 'event_type_id' => $event_type_id ) );
?>
<div class="wrap pgvxbe-admin">
	<p class="pgvxbe-breadcrumb">
		<a href="<?php echo esc_url( PGVXBE_Utilities::admin_url( 'pgvxbe-locations' ) ); ?>">Locations</a> &gt;
		<?php echo esc_html( $location ? $location->name : '' ); ?> &gt;
		<a href="<?php echo esc_url( $list_url ); ?>"><?php echo esc_html( $label ); ?>s</a>
	</p>
	<h1><?php echo $row ? 'Edit' : 'Add'; ?> <?php echo esc_html( $label ); ?></h1>
	<form method="post" class="pgvxbe-form">
		<?php wp_nonce_field( $nonce ); ?>
		<input type="hidden" name="<?php echo esc_attr( $pfx ); ?>id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="<?php echo esc_attr( $pfx ); ?>event_type_id" value="<?php echo esc_attr( $event_type_id ); ?>">

		<div class="pgvxbe-form-card">
			<table class="form-table">
				<tr>
					<th>Title *</th>
					<td><input required class="regular-text" type="text" name="<?php echo esc_attr( $pfx ); ?>title" value="<?php echo esc_attr( $row ? $row->title : '' ); ?>"></td>
				</tr>
				<tr>
					<th>Image</th>
					<td>
						<input type="hidden" class="pgvxbe-image-id" name="<?php echo esc_attr( $pfx ); ?>image_id" value="<?php echo esc_attr( $image_id ); ?>">
						<div class="pgvxbe-image-preview"><?php echo $image_id ? wp_get_attachment_image( $image_id, 'medium' ) : ''; ?></div>
						<button type="button" class="button pgvxbe-upload-image">Select Image</button>
						<button type="button" class="button pgvxbe-remove-image">Remove</button>
					</td>
				</tr>
				<tr>
					<th>Price</th>
					<td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>price" value="<?php echo esc_attr( $row && null !== $row->price ? $row->price : '' ); ?>"></td>
				</tr>
				<tr>
					<th>Price Per</th>
					<td><input class="regular-text" type="text" name="<?php echo esc_attr( $pfx ); ?>price_per" value="<?php echo esc_attr( $row ? $row->price_per : '/person' ); ?>"></td>
				</tr>
				<tr>
					<th>Description Lines</th>
					<td>
						<div class="pgvxbe-desc-lines">
							<?php foreach ( $lines as $line ) : ?>
								<div class="pgvxbe-desc-row">
									<input type="text" class="regular-text" name="<?php echo esc_attr( $pfx ); ?>desc_lines[]" value="<?php echo esc_attr( $line ); ?>">
									<button type="button" class="button pgvxbe-remove-line">× Remove</button>
								</div>
							<?php endforeach; ?>
						</div>
						<button type="button" class="button pgvxbe-add-line" data-name="<?php echo esc_attr( $pfx ); ?>desc_lines[]">+ Add Line</button>
					</td>
				</tr>
			</table>
		</div>

		<?php if ( $is_food ) : ?>
		<div class="pgvxbe-form-card">
			<h2>Off-Peak Pricing</h2>
			<table class="form-table">
				<tr><th>2 Hours</th><td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>off_peak_price_2hr" value="<?php echo esc_attr( $row && null !== $row->off_peak_price_2hr ? $row->off_peak_price_2hr : '' ); ?>"></td></tr>
				<tr><th>3 Hours</th><td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>off_peak_price_3hr" value="<?php echo esc_attr( $row && null !== $row->off_peak_price_3hr ? $row->off_peak_price_3hr : '' ); ?>"></td></tr>
			</table>
		</div>
		<div class="pgvxbe-form-card">
			<h2>Peak Pricing</h2>
			<table class="form-table">
				<tr><th>2 Hours</th><td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>peak_price_2hr" value="<?php echo esc_attr( $row && null !== $row->peak_price_2hr ? $row->peak_price_2hr : '' ); ?>"></td></tr>
				<tr><th>3 Hours</th><td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>peak_price_3hr" value="<?php echo esc_attr( $row && null !== $row->peak_price_3hr ? $row->peak_price_3hr : '' ); ?>"></td></tr>
			</table>
		</div>
		<?php else : ?>
		<?php
		$bev_price_2hr = '';
		$bev_price_3hr = '';
		if ( $row ) {
			$bev_price_2hr = null !== $row->off_peak_price_2hr ? $row->off_peak_price_2hr : $row->peak_price_2hr;
			$bev_price_3hr = null !== $row->off_peak_price_3hr ? $row->off_peak_price_3hr : $row->peak_price_3hr;
		}
		?>
		<div class="pgvxbe-form-card">
			<h2>Duration Pricing</h2>
			<p class="description">Beverage packages use one price per duration. Peak and off-peak do not apply.</p>
			<table class="form-table">
				<tr><th>2 Hours</th><td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>price_2hr" value="<?php echo esc_attr( null !== $bev_price_2hr ? $bev_price_2hr : '' ); ?>"></td></tr>
				<tr><th>3 Hours</th><td><input type="number" step="0.01" name="<?php echo esc_attr( $pfx ); ?>price_3hr" value="<?php echo esc_attr( null !== $bev_price_3hr ? $bev_price_3hr : '' ); ?>"></td></tr>
			</table>
		</div>
		<?php endif; ?>

		<div class="pgvxbe-form-card">
			<table class="form-table">
				<tr>
					<th>Sort Order</th>
					<td><input type="number" name="<?php echo esc_attr( $pfx ); ?>sort_order" value="<?php echo esc_attr( $row ? $row->sort_order : 0 ); ?>"></td>
				</tr>
				<tr>
					<th>Status</th>
					<td>
						<select name="<?php echo esc_attr( $pfx ); ?>status">
							<option value="active" <?php selected( $row ? $row->status : 'active', 'active' ); ?>>Active</option>
							<option value="inactive" <?php selected( $row ? $row->status : '', 'inactive' ); ?>>Inactive</option>
						</select>
					</td>
				</tr>
			</table>
		</div>

		<div class="pgvxbe-form-actions">
			<?php submit_button( 'Save Package', 'primary', $save, false ); ?>
		</div>
	</form>
</div>
