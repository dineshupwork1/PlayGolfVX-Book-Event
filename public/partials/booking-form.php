<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
include PGVXBE_PLUGIN_DIR . 'public/partials/step-1-event-type.php';
include PGVXBE_PLUGIN_DIR . 'public/partials/step-2-details.php';
include PGVXBE_PLUGIN_DIR . 'public/partials/step-3-confirm.php';
include PGVXBE_PLUGIN_DIR . 'public/partials/thankyou.php';
?>
<div class="pgvxbe-form-wrap" id="pgvxbe-booking-form">
	<div class="pgvxbe-steps-indicator">
		<div class="pgvxbe-step-item pgvxbe-step-active" data-step="1">
			<span class="pgvxbe-step-number">1</span>
			<span class="pgvxbe-step-label">EVENT TYPE</span>
		</div>
		<div class="pgvxbe-step-connector"></div>
		<div class="pgvxbe-step-item" data-step="2">
			<span class="pgvxbe-step-number">2</span>
			<span class="pgvxbe-step-label">EVENT INFO</span>
		</div>
		<div class="pgvxbe-step-connector"></div>
		<div class="pgvxbe-step-item" data-step="3">
			<span class="pgvxbe-step-number">3</span>
			<span class="pgvxbe-step-label">CONTACT INFO</span>
		</div>
		<div class="pgvxbe-step-connector"></div>
		<div class="pgvxbe-step-item" data-step="4">
			<span class="pgvxbe-step-number">4</span>
			<span class="pgvxbe-step-label">CONFIRM</span>
		</div>
	</div>

	<div class="pgvxbe-error-banner" id="pgvxbe-error-banner" style="display:none;"></div>
	<div class="pgvxbe-loading" id="pgvxbe-loading" hidden>
		<div class="pgvxbe-spinner" aria-hidden="true"></div>
		<p class="pgvxbe-loading-text">Loading packages…</p>
	</div>

	<div class="pgvxbe-summary-bar" id="pgvxbe-summary-bar" style="display:none;"></div>

	<div class="pgvxbe-step pgvxbe-step-1 pgvxbe-active" id="pgvxbe-step-1"></div>

	<div class="pgvxbe-step pgvxbe-step-2" id="pgvxbe-step-2">
		<div class="pgvxbe-substep pgvxbe-substep-2a pgvxbe-active" id="pgvxbe-substep-2a"></div>
		<div class="pgvxbe-substep pgvxbe-substep-2b" id="pgvxbe-substep-2b"></div>
		<div class="pgvxbe-substep pgvxbe-substep-2c" id="pgvxbe-substep-2c"></div>
	</div>

	<div class="pgvxbe-step pgvxbe-step-3" id="pgvxbe-step-3"></div>
	<div class="pgvxbe-step pgvxbe-step-4" id="pgvxbe-step-4"></div>
	<div class="pgvxbe-thankyou" id="pgvxbe-thankyou" style="display:none;"></div>
	<div class="pgvxbe-price-bar" id="pgvxbe-price-bar" style="display:none;"></div>
</div>
