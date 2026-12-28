<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap pgvxbe-admin">
	<h1>PlayGolfVX Settings</h1>
	<form method="post" class="pgvxbe-form">
		<?php wp_nonce_field( 'pgvxbe_save_settings' ); ?>
		<div class="pgvxbe-form-card">
			<table class="form-table">
				<tr>
					<th><label for="pgvxbe_menu_pdf_id">Menu PDF</label></th>
					<td>
						<?php
						$pdf_id   = absint( get_option( 'pgvxbe_menu_pdf_id', 0 ) );
						$pdf_url  = $pdf_id ? wp_get_attachment_url( $pdf_id ) : '';
						$pdf_name = $pdf_id ? basename( get_attached_file( $pdf_id ) ) : '';
						?>
						<input type="hidden" class="pgvxbe-pdf-id" name="pgvxbe_menu_pdf_id" id="pgvxbe_menu_pdf_id" value="<?php echo esc_attr( $pdf_id ); ?>">
						<div class="pgvxbe-pdf-preview">
							<?php if ( $pdf_url ) : ?>
								<p class="pgvxbe-pdf-filename">
									<a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $pdf_name ? $pdf_name : 'View PDF' ); ?></a>
								</p>
							<?php endif; ?>
						</div>
						<button type="button" class="button pgvxbe-upload-pdf">Upload / Select PDF</button>
						<button type="button" class="button pgvxbe-remove-pdf"<?php echo $pdf_id ? '' : ' style="display:none;"'; ?>>Remove</button>
						<p class="description">This PDF opens in a new tab when a visitor clicks <strong>VIEW PACKAGE</strong> on the booking form.</p>
					</td>
				</tr>
				<tr>
					<th><label for="pgvxbe_view_packages_url">View Packages URL</label></th>
					<td>
						<input type="url" class="regular-text" name="pgvxbe_view_packages_url" id="pgvxbe_view_packages_url" value="<?php echo esc_attr( get_option( 'pgvxbe_view_packages_url', '' ) ); ?>">
						<p class="description">Used only if no Menu PDF is uploaded.</p>
					</td>
				</tr>
				<tr>
					<th><label for="pgvxbe_inquire_url">Inquire URL</label></th>
					<td><input type="url" class="regular-text" name="pgvxbe_inquire_url" id="pgvxbe_inquire_url" value="<?php echo esc_attr( get_option( 'pgvxbe_inquire_url', '' ) ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_book_a_call_url">Book a Call URL</label></th>
					<td><input type="url" class="regular-text" name="pgvxbe_book_a_call_url" id="pgvxbe_book_a_call_url" value="<?php echo esc_attr( get_option( 'pgvxbe_book_a_call_url', '' ) ); ?>"></td>
				</tr>
				<tr>
					<th><label for="pgvxbe_home_url">Back to Home URL</label></th>
					<td><input type="url" class="regular-text" name="pgvxbe_home_url" id="pgvxbe_home_url" value="<?php echo esc_attr( get_option( 'pgvxbe_home_url', home_url( '/' ) ) ); ?>"></td>
				</tr>
			</table>
		</div>
		<div class="pgvxbe-form-actions">
			<?php submit_button( 'Save Settings', 'primary', 'pgvxbe_save_settings', false ); ?>
		</div>
	</form>
</div>
