<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<div id="pgvxbe-timing-modal" class="pgvxbe-modal" style="display:none;">
	<div class="pgvxbe-modal-inner pgvxbe-timing-modal-inner">
		<button type="button" class="pgvxbe-modal-close" aria-label="Close">&times;</button>
		<h2 id="pgvxbe-timing-title">Timing</h2>
		<div class="pgvxbe-tabs" role="tablist">
			<button type="button" class="pgvxbe-tab is-active" data-tab="off_peak">Off-Peak</button>
			<button type="button" class="pgvxbe-tab" data-tab="peak">Peak</button>
		</div>
		<div class="pgvxbe-tab-panel" id="pgvxbe-panel-off_peak">
			<p class="pgvxbe-timing-hint">Off-Peak: Start time is always <strong>Open</strong> (00:00). Set the end time when Off-Peak closes.</p>
			<div id="pgvxbe-off-peak-rows" class="pgvxbe-timing-rows"></div>
			<button type="button" class="button button-primary pgvxbe-timing-add" id="pgvxbe-add-off-peak">+ Add Off-Peak Row</button>
		</div>
		<div class="pgvxbe-tab-panel" id="pgvxbe-panel-peak" style="display:none;">
			<p class="pgvxbe-timing-hint">Peak: Set the start time when Peak begins. End time is always <strong>Close</strong> (00:00).</p>
			<div id="pgvxbe-peak-rows" class="pgvxbe-timing-rows"></div>
			<button type="button" class="button button-primary pgvxbe-timing-add" id="pgvxbe-add-peak">+ Add Peak Row</button>
		</div>
		<p class="description pgvxbe-timing-note">Changes are saved per-row with the row's Save button.</p>
	</div>
</div>
