<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$rows = $wpdb->get_results( 'SELECT * FROM ' . PGVXBE_Utilities::table( 'logs' ) . ' ORDER BY id DESC LIMIT 300' );
?>
<div class="wrap pgvxbe-admin">
	<h1>Logs</h1>

	<div class="pgvxbe-admin-table-wrap">
		<table class="widefat striped pgvxbe-admin-table pgvxbe-logs-table">
			<thead>
				<tr>
					<th>ID</th>
					<th>Entry</th>
					<th>Type</th>
					<th>Level</th>
					<th>Message</th>
					<th>Context</th>
					<th>IP</th>
					<th>Timestamp</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr><td colspan="8">No logs yet.</td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$level = strtolower( (string) $row->log_level );
					if ( ! in_array( $level, array( 'error', 'warning', 'info', 'success' ), true ) ) {
						$level = 'info';
					}
					?>
					<tr>
						<td class="pgvxbe-col-ref"><?php echo esc_html( $row->id ); ?></td>
						<td><?php echo esc_html( $row->entry_id ? $row->entry_id : '—' ); ?></td>
						<td><span class="pgvxbe-secondary"><?php echo esc_html( $row->log_type ); ?></span></td>
						<td><span class="pgvxbe-badge pgvxbe-badge-log pgvxbe-badge-log-<?php echo esc_attr( $level ); ?>"><?php echo esc_html( ucfirst( $row->log_level ) ); ?></span></td>
						<td><span class="pgvxbe-primary"><?php echo esc_html( $row->message ); ?></span></td>
						<td><code><?php echo esc_html( wp_trim_words( $row->context, 20 ) ); ?></code></td>
						<td><span class="pgvxbe-secondary"><?php echo esc_html( $row->ip_address ); ?></span></td>
						<td><span class="pgvxbe-secondary"><?php echo esc_html( $row->created_at ); ?></span></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
