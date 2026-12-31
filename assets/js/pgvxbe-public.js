(function ($) {
	'use strict';

	var state = {
		location_id: null,
		location_slug: null,
		location_name: '',
		event_types: [],
		view_packages_url: '#',
		inquire_url: '#',
		event_type_id: null,
		event_type_title: '',
		show_beverage: 1,
		preferred_date: null,
		preferred_time: null,
		duration_hours: null,
		num_guests: null,
		pricing_tier: null,
		food_packages: [],
		food_package_id: null,
		food_package_title: null,
		food_price_per_person: 0,
		food_total: 0,
		beverage_packages: [],
		beverage_package_id: null,
		beverage_package_title: null,
		bev_price_per_person: 0,
		beverage_total: 0,
		beverage_option: null,
		first_name: '',
		last_name: '',
		email: '',
		phone: '',
		additional_notes: '',
		grand_total: 0,
		deposit_amount: 0,
		timeSlots: [],
		slotOffset: 0,
		priceExpanded: false,
		payments_available: false,
		square_location_id: '',
		squareAttempt: null,
		calendarYear: null,
		calendarMonth: null,
		timePickerOpen: false,
		entry_type: 'booking'
	};

	var squarePayments = null;
	var squareCard = null;

	function ajax(action, data) {
		data = data || {};
		data.action = action;
		data.nonce = pgvxbePublic.nonce;
		return $.post(pgvxbePublic.ajaxUrl, data);
	}

	function showError(msg) {
		$('#pgvxbe-error-banner').text(msg).show();
	}
	function showSectionError(substep, msg) {
		clearErrors();
		var $section = $('#pgvxbe-substep-' + substep);
		var $heading = $section.find('h1.pgvxbe-h1').first();
		var $err = $section.find('.pgvxbe-section-error');
		if (!$err.length) {
			$err = $('<span class="pgvxbe-section-error" role="alert"></span>');
			if ($heading.length) $heading.after($err);
			else $section.prepend($err);
		}
		$err.text(msg).prop('hidden', false);
		if ($err[0] && $err[0].scrollIntoView) {
			$err[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		}
	}
	function showContactError(msg) {
		var $el = $('#pgvxbe-contact-error');
		if ($el.length) {
			$el.text(msg).prop('hidden', false);
			return;
		}
		showError(msg);
	}
	function clearErrors() {
		$('#pgvxbe-error-banner').hide().text('');
		$('#pgvxbe-contact-error').prop('hidden', true).text('');
		$('.pgvxbe-section-error').prop('hidden', true).text('');
	}
	function showLoading(message) {
		$('#pgvxbe-loading-text, #pgvxbe-loading .pgvxbe-loading-text').text(message || 'Loading packages…');
		$('#pgvxbe-loading').addClass('is-visible').prop('hidden', false);
		$('#pgvxbe-booking-form').addClass('is-loading');
	}
	function hideLoading() {
		$('#pgvxbe-loading').removeClass('is-visible').prop('hidden', true);
		$('#pgvxbe-booking-form').removeClass('is-loading');
	}

	function isLargePartyInquiry() {
		return state.entry_type === 'large_party_inquiry';
	}

	function hasBeverageStep() {
		return Number(state.show_beverage) === 1 && (state.beverage_packages || []).length > 0;
	}

	function isAltBeverageOption(option) {
		option = option || state.beverage_option;
		return option === 'pay_by_host' || option === 'cash_bar';
	}

	function altBeverageTitle(option) {
		if (option === 'pay_by_host') return 'Pay By Host';
		if (option === 'cash_bar') return 'Cash Bar';
		return '';
	}

	function hasBeverageChoice() {
		return isAltBeverageOption() || !!state.beverage_package_id;
	}

	function beverageDisplayTitle() {
		if (isAltBeverageOption()) return altBeverageTitle(state.beverage_option);
		return state.beverage_package_title || '';
	}

	function skipBeverageToContact() {
		// No drink menu is still a normal booking: charge the food deposit by card.
		// Cash Bar and Pay By Host only apply when the guest picks them on the beverage step.
		state.beverage_option = 'continue';
		state.beverage_package_id = null;
		state.beverage_package_title = null;
		state.bev_price_per_person = 0;
		state.beverage_total = 0;
		recalcFromState();
		goContact();
	}

	function packageRequest() {
		return {
			event_type_id: state.event_type_id,
			date: state.preferred_date,
			time: state.preferred_time,
			duration_hours: state.duration_hours
		};
	}

	function stepHeader(title, backTo) {
		var back = backTo
			? '<button type="button" class="pgvxbe-back" data-to="' + backTo + '">← BACK</button>'
			: '';
		return '<div class="pgvxbe-details-header">' +
			'<h1 class="pgvxbe-h1">' + title + '</h1>' +
			back +
			'</div>';
	}

	function showPackagePlaceholder(substep, title, backTo) {
		$('#pgvxbe-substep-' + substep).html(stepHeader(title, backTo));
		showSubstep(substep, { clearLater: true, scroll: true });
		showLoading('Loading packages…');
	}

	function money(n) {
		n = Number(n || 0);
		return '$' + n.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 });
	}

	function localYmd(date) {
		var y = date.getFullYear();
		var m = String(date.getMonth() + 1).padStart(2, '0');
		var d = String(date.getDate()).padStart(2, '0');
		return y + '-' + m + '-' + d;
	}

	function todayYmd() {
		return localYmd(new Date());
	}

	function displayDateMdY(ymd) {
		if (!ymd) return 'MM / DD / YYYY';
		var p = ymd.split('-');
		if (p.length !== 3) return ymd;
		return p[1] + ' / ' + p[2] + ' / ' + p[0];
	}

	function format12(hhmm) {
		var p = String(hhmm).split(':');
		var h = parseInt(p[0], 10);
		var m = p[1] || '00';
		var ampm = h >= 12 ? 'PM' : 'AM';
		h = h % 12;
		if (!h) h = 12;
		return h + ':' + m + ' ' + ampm;
	}

	function timeRangeLabel() {
		if (!state.preferred_time || !state.duration_hours) return '';
		var start = state.preferred_time;
		var parts = start.split(':');
		var d = new Date(2000, 0, 1, parseInt(parts[0], 10), parseInt(parts[1] || 0, 10));
		d.setHours(d.getHours() + Number(state.duration_hours));
		var endH = String(d.getHours()).padStart(2, '0');
		var endM = String(d.getMinutes()).padStart(2, '0');
		return format12(start) + '–' + format12(endH + ':' + endM) + ' (' + state.duration_hours + 'HR)';
	}

	function updateBreadcrumb(step) {
		$('.pgvxbe-step-item').removeClass('pgvxbe-step-active pgvxbe-step-complete');
		$('.pgvxbe-step-item').each(function () {
			var s = Number($(this).data('step'));
			if (s < step) $(this).addClass('pgvxbe-step-complete');
			if (s === step) $(this).addClass('pgvxbe-step-active');
		});
	}

	function showStep(n) {
		$('.pgvxbe-step').removeClass('pgvxbe-active');
		$('#pgvxbe-step-' + n).addClass('pgvxbe-active');
		updateBreadcrumb(n);
		updateSummaryBar();
	}

	var SUBSTEP_ORDER = ['2a', '2b', '2c'];

	function showSubstep(key, opts) {
		opts = opts || {};
		showStep(2);
		var target = String(key);
		var idx = SUBSTEP_ORDER.indexOf(target);
		if (idx < 0) return;

		SUBSTEP_ORDER.forEach(function (k, i) {
			var $el = $('#pgvxbe-substep-' + k);
			var shouldShow = i <= idx && (k === target || $el.children().length > 0);
			if (shouldShow) {
				$el.addClass('pgvxbe-active');
			} else {
				$el.removeClass('pgvxbe-active');
				if (opts.clearLater && i > idx) $el.empty();
			}
		});

		if (opts.scroll) {
			var $target = $('#pgvxbe-substep-' + target);
			if ($target.length && $target.offset()) {
				var top = Math.max(0, $target.offset().top - 80);
				pinPriceBarBottom(true);
				$('html, body').stop(true).animate({ scrollTop: top }, 160, function () {
					pinPriceBarBottom(false);
					syncPriceBarPosition();
				});
			}
		}
	}

	function getActiveStep() {
		var id = $('.pgvxbe-step.pgvxbe-active').attr('id') || '';
		var match = id.match(/pgvxbe-step-(\d+)/);
		return match ? Number(match[1]) : 0;
	}

	function updateSummaryBar() {
		// Same summary position on Contact Info and Confirm.
		var step = getActiveStep();
		if ((step !== 3 && step !== 4) || !state.preferred_date) {
			$('#pgvxbe-summary-bar').hide().empty();
			return;
		}
		var extra = '';
		if (state.food_package_title) {
			extra += '<div><span>FOOD PACKAGE</span><strong>' + escapeHtml(state.food_package_title) + '</strong></div>';
		}
		if (hasBeverageChoice() && beverageDisplayTitle()) {
			extra += '<div><span>BEVERAGE PACKAGE</span><strong>' + escapeHtml(beverageDisplayTitle()) + '</strong></div>';
		}
		var html =
			'<div><span>PREFERRED DATE</span><strong>' + escapeHtml(displayDate(state.preferred_date)) + '</strong></div>' +
			'<div><span>PREFERRED TIME</span><strong>' + escapeHtml(timeRangeLabel()) + '</strong></div>' +
			'<div><span>NUMBER OF GUESTS</span><strong>' + escapeHtml(String(state.num_guests || '')) + '</strong></div>' +
			extra;
		$('#pgvxbe-summary-bar').html(html).show();
	}

	function displayDate(ymd) {
		var p = ymd.split('-');
		if (p.length !== 3) return ymd;
		return p[1] + '/' + p[2] + '/' + p[0];
	}

	function escapeHtml(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
		});
	}

	function recalcFromState() {
		state.food_total = Number(state.food_price_per_person || 0) * Number(state.num_guests || 0);
		state.beverage_total = Number(state.bev_price_per_person || 0) * Number(state.num_guests || 0);
		state.grand_total = state.food_total + state.beverage_total;
		state.deposit_amount = Math.round(state.grand_total * 0.2 * 100) / 100;
		updatePriceBar();
	}

	var priceBarPinned = false;

	function pinPriceBarBottom(pinned) {
		priceBarPinned = !!pinned;
		syncPriceBarPosition();
	}

	function syncPriceBarPosition() {
		var $bar = $('#pgvxbe-price-bar');
		var wrap = document.getElementById('pgvxbe-booking-form');
		if (!$bar.length || !wrap || !$bar.is(':visible')) return;

		var vw = window.innerWidth || document.documentElement.clientWidth;
		var gap = vw <= 480 ? 8 : (vw <= 800 ? 12 : 16);
		var priceMax = 578;
		var footer = document.querySelector('footer, #colophon, .site-footer');
		var wrapRect = wrap.getBoundingClientRect();
		// Align with the active content grid / step, falling back to the form wrap.
		var alignEl = wrap.querySelector(
			'.pgvxbe-step.pgvxbe-active .pgvxbe-pkg-grid, ' +
			'.pgvxbe-step.pgvxbe-active .pgvxbe-details-grid, ' +
			'.pgvxbe-step.pgvxbe-active .pgvxbe-contact-grid, ' +
			'.pgvxbe-step.pgvxbe-active'
		) || wrap;
		var alignRect = alignEl.getBoundingClientRect();
		var left = alignRect.left;
		if (left < gap) left = gap;
		if (left > vw - gap - 120) left = gap;

		var available = Math.min(wrapRect.right, vw - gap) - left;
		var maxWidth = Math.min(priceMax, Math.max(0, available));

		// Flush with the viewport bottom until the footer enters, then rise with the footer.
		var bottom = 0;
		if (!priceBarPinned) {
			var stopTop = footer ? footer.getBoundingClientRect().top : wrapRect.bottom;
			if (stopTop < window.innerHeight) {
				bottom = Math.max(0, window.innerHeight - stopTop);
			}
		}

		var inView = wrapRect.bottom > gap && wrapRect.top < window.innerHeight - gap;
		$bar.css({
			position: 'fixed',
			left: left + 'px',
			bottom: bottom + 'px',
			top: 'auto',
			width: maxWidth + 'px',
			maxWidth: priceMax + 'px'
		});
		$bar.toggleClass('is-ready', inView);
	}

	function hidePriceBar() {
		$('#pgvxbe-price-bar').removeClass('is-ready').hide();
		$('#pgvxbe-booking-form').removeClass('has-price-bar');
	}

	function updatePriceBar() {
		if (isLargePartyInquiry() || !state.num_guests) {
			hidePriceBar();
			return;
		}
		var per = state.num_guests ? (state.grand_total / state.num_guests) : 0;
		var chevronUp = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 14l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		var chevronDown = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 10l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		var toggle = '<button type="button" class="pgvxbe-price-toggle" aria-label="' + (state.priceExpanded ? 'Collapse price details' : 'Expand price details') + '">' +
			(state.priceExpanded ? chevronDown : chevronUp) +
			'</button>';
		var disclaimer = '<div class="pgvxbe-disclaimer">*CHARGE 20% OF TOTAL, REST PAID AT VENUE</div>';
		var html = '';
		if (state.priceExpanded) {
			html = '<div class="pgvxbe-breakdown">' +
				(state.preferred_time ? '<div class="pgvxbe-breakdown-row"><span class="pgvxbe-breakdown-label">BAY TIME</span><div class="pgvxbe-breakdown-values"><strong>' + escapeHtml(timeRangeLabel()) + '</strong></div></div>' : '') +
				'<div class="pgvxbe-breakdown-row"><span class="pgvxbe-breakdown-label">NUMBER OF GUESTS</span><div class="pgvxbe-breakdown-values"><strong>' + state.num_guests + '</strong></div></div>' +
				(state.food_package_title ? '<div class="pgvxbe-breakdown-row"><span class="pgvxbe-breakdown-label">FOOD PACKAGE</span><div class="pgvxbe-breakdown-values"><strong>' + escapeHtml(state.food_package_title) + '</strong><em>' + money(state.food_total) + '</em></div></div>' : '') +
				(hasBeverageChoice() && beverageDisplayTitle() ? '<div class="pgvxbe-breakdown-row"><span class="pgvxbe-breakdown-label">BEVERAGE PACKAGE</span><div class="pgvxbe-breakdown-values"><strong>' + escapeHtml(beverageDisplayTitle()) + '</strong><em>' + money(state.beverage_total) + '</em></div></div>' : '') +
				'</div>' +
				'<ul class="pgvxbe-price-notes">' +
				'<li>Rental clubs are included but limited in availability. We recommend bringing your own clubs.</li>' +
				'<li>No golf experience necessary, Our games and simulators make it easy for everyone to join in.</li>' +
				'</ul>' +
				'<div class="pgvxbe-price-foot">' +
				'<div class="pgvxbe-price-foot-main"><p class="pgvxbe-price-total">' + money(state.grand_total) + '</p><div class="pgvxbe-price-caption">Total Price</div></div>' +
				toggle +
				'</div>' +
				disclaimer;
		} else {
			html = '<div class="pgvxbe-price-head">' +
				'<p class="pgvxbe-price-total">' + money(state.grand_total) + '</p>' +
				'<span class="pgvxbe-pill">' + money(per) + ' / PERSON</span>' +
				toggle +
				'</div>' +
				'<div class="pgvxbe-price-caption">Total Price</div>' +
				disclaimer;
		}
		var $bar = $('#pgvxbe-price-bar');
		var alreadyReady = $bar.hasClass('is-ready');
		$bar
			.toggleClass('is-expanded', !!state.priceExpanded)
			.html(html)
			.css({ display: 'block', position: 'fixed', top: 'auto', bottom: '0' });
		if (!alreadyReady) $bar.removeClass('is-ready');
		$('#pgvxbe-booking-form').addClass('has-price-bar');
		syncPriceBarPosition();
		if (!alreadyReady) {
			requestAnimationFrame(function () {
				requestAnimationFrame(function () {
					$bar.addClass('is-ready');
				});
			});
		}
	}

	function squareConfig() {
		return pgvxbePublic.square || {};
	}

	function mountSquare() {
		var cfg = squareConfig();
		var $errors = $('#pgvxbe-square-errors');
		if (!state.payments_available || !cfg.applicationId || !state.square_location_id || !window.Square) {
			$('#pgvxbe-square-form').prop('hidden', true);
			$('#pgvxbe-square-unavailable').prop('hidden', false);
			return;
		}
		squarePayments = window.Square.payments(cfg.applicationId, state.square_location_id);
		squarePayments.card().then(function (card) {
			squareCard = card;
			return card.attach('#pgvxbe-square-card');
		}).then(function () {
			return mountSquareWallets();
		}).catch(function () {
			$errors.text('Card payments could not be loaded. Refresh the page and try again.');
		});
	}

	function squarePaymentRequest() {
		var cfg = squareConfig();
		return {
			countryCode: 'US',
			currencyCode: cfg.currency || 'USD',
			total: {
				amount: Number(state.deposit_amount || 0).toFixed(2),
				label: 'Event deposit'
			}
		};
	}

	function mountSquareWallets() {
		var cfg = squareConfig();
		var request = squarePaymentRequest();
		var jobs = [];
		if (cfg.applePay) {
			jobs.push(squarePayments.applePay(request).then(function (applePay) {
				$('#pgvxbe-apple-pay').prop('hidden', false).off('click').on('click', function () {
					payWithWallet(applePay);
				});
			}).catch(function () {
				$('#pgvxbe-apple-pay').prop('hidden', true);
			}));
		}
		if (cfg.googlePay) {
			jobs.push(squarePayments.googlePay(request).then(function (googlePay) {
				return googlePay.attach('#pgvxbe-google-pay').then(function () {
					$('#pgvxbe-google-pay').prop('hidden', false).off('click').on('click', function () {
						payWithWallet(googlePay);
					});
				});
			}).catch(function () {
				$('#pgvxbe-google-pay').prop('hidden', true);
			}));
		}
		if (cfg.cashApp) {
			jobs.push(squarePayments.cashAppPay(request, {
				redirectURL: window.location.href,
				referenceId: 'pgvxbe-deposit'
			}).then(function (cashAppPay) {
				$('#pgvxbe-cash-app').prop('hidden', false);
				return cashAppPay.attach('#pgvxbe-cash-app');
			}).then(function (cashAppPay) {
				cashAppPay.addEventListener('ontokenization', function (event) {
					var tokenResult = event.detail && event.detail.tokenResult;
					if (!tokenResult || tokenResult.status !== 'OK' || !tokenResult.token) {
						$('#pgvxbe-square-errors').text('Cash App Pay could not be completed. You can pay by card.');
						return;
					}
					completeSquarePayment(tokenResult.token, $('#pgvxbe-confirm-payment'));
				});
			}).catch(function () {
				$('#pgvxbe-cash-app').prop('hidden', true);
			}));
		}
		return Promise.all(jobs);
	}

	function payWithWallet(wallet) {
		var $btn = $('#pgvxbe-confirm-payment');
		wallet.tokenize().then(function (tokenResult) {
			if (tokenResult.status !== 'OK' || !tokenResult.token) {
				$('#pgvxbe-square-errors').text('That wallet could not be used. Pay by card instead.');
				return;
			}
			completeSquarePayment(tokenResult.token, $btn);
		}).catch(function () {
			$('#pgvxbe-square-errors').text('That wallet could not be used. Pay by card instead.');
		});
	}

	function extractSlug() {
		var parts = window.location.pathname.split('/').filter(Boolean);
		var idx = parts.indexOf('lounge');
		if (idx !== -1 && parts[idx + 1]) return parts[idx + 1];
		if (parts.length) return parts[parts.length - 1];
		return '';
	}

	function loadLocation() {
		state.location_slug = extractSlug();
		if (!state.location_slug) {
			showError('This booking form is not configured for the current location. Please visit a valid location page.');
			return;
		}
		showLoading();
		ajax('pgvxbe_get_location_data', { slug: state.location_slug }).done(function (res) {
			hideLoading();
			if (!res.success) {
				showError((res.data && res.data.message) || 'Location not found.');
				return;
			}
			state.location_id = res.data.location_id;
			state.location_name = res.data.location_name;
			state.payments_available = !!res.data.payments_available;
			state.square_location_id = res.data.square_location_id || '';
			state.event_types = res.data.event_types || [];
			state.view_packages_url = res.data.view_packages_url || '#';
			state.inquire_url = res.data.inquire_url || '#';
			renderStep1();
		}).fail(function () {
			hideLoading();
			showError('Unable to load location data.');
		});
	}

	function formatEventPrice(price) {
		return escapeHtml(price || '').replace(/(\$[\d,.]+(?:\/\w+)?)/g, '<span class="pgvxbe-price-highlight">$1</span>');
	}

	function formatEventPriceTitle(title) {
		return escapeHtml(title || '').replace(/(\d+(?:\s*[-–—]\s*\d+)?)/g, '<span class="pgvxbe-guests-highlight">$1</span>');
	}

	function renderStep1() {
		if (!state.event_types.length) {
			$('#pgvxbe-step-1').html('<p>No events are currently available for booking at this location. Please check back later.</p>');
			showStep(1);
			return;
		}
		var cards = state.event_types.map(function (et) {
			var selected = Number(state.event_type_id) === Number(et.id) ? ' pgvxbe-card-selected' : '';
			return '<div class="pgvxbe-event-card' + selected + '" data-id="' + et.id + '" data-show-beverage="' + et.show_beverage + '" data-title="' + escapeHtml(et.title) + '">' +
				'<div class="pgvxbe-event-card-bg" style="background-image:url(\'' + escapeHtml(et.image_url || '') + '\')"></div>' +
				'<div class="pgvxbe-event-card-content">' +
				'<h2 class="pgvxbe-event-title">' + escapeHtml(et.title) + '</h2>' +
				'<p class="pgvxbe-event-price-title">' + formatEventPriceTitle(et.price_title) + '</p>' +
				'<p class="pgvxbe-event-price">' + formatEventPrice(et.price) + '</p>' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-primary pgvxbe-book-now-btn">BOOK NOW</button>' +
				'</div></div>';
		}).join('');
		var specialBg = escapeHtml((state.event_types[0] && state.event_types[0].image_url) || '');
		cards += '<div class="pgvxbe-event-card pgvxbe-event-card-special"><div class="pgvxbe-event-card-bg" style="background-image:url(\'' + specialBg + '\')"></div>' +
			'<div class="pgvxbe-event-card-content pgvxbe-special-content">' +
			'<p>More than 18 guests or a special request? Share your details, and we\'ll help you explore options.</p>' +
			'<a class="pgvxbe-btn pgvxbe-btn-secondary" href="' + escapeHtml(state.view_packages_url) + '" target="_blank" rel="noopener noreferrer">VIEW PACKAGE</a>' +
			'<button type="button" class="pgvxbe-btn pgvxbe-btn-secondary" id="pgvxbe-inquire-now">Inquire Now</button>' +
			'</div></div>';
		$('#pgvxbe-step-1').html(
			'<div class="pgvxbe-step-1-header">' +
			'<h1 class="pgvxbe-h1">WHAT KIND OF EVENT?</h1>' +
			'<p class="pgvxbe-subhead">Choose your date, Select food options, and Reserve your spot.</p>' +
			'</div>' +
			'<div class="pgvxbe-event-grid">' + cards + '</div>'
		);
		showStep(1);
	}

	function renderStep2a() {
		var hasDate = !!state.preferred_date;
		var now = new Date();
		state.calendarYear = now.getFullYear();
		state.calendarMonth = now.getMonth();
		if (hasDate) {
			var parts = state.preferred_date.split('-');
			state.calendarYear = parseInt(parts[0], 10);
			state.calendarMonth = parseInt(parts[1], 10) - 1;
		}
		$('#pgvxbe-substep-2a').html(
			stepHeader('TELL US ABOUT YOUR EVENT', 'step1') +
			'<div class="pgvxbe-details-grid">' +
			'<div class="pgvxbe-field pgvxbe-date-field">' +
			'<label>PREFERRED DATE</label>' +
			'<button type="button" class="pgvxbe-date-trigger' + (hasDate ? '' : ' is-placeholder') + '" id="pgvxbe-date-trigger" aria-haspopup="dialog" aria-expanded="false">' +
			'<span id="pgvxbe-date-label">' + displayDateMdY(state.preferred_date) + '</span>' +
			'<svg class="pgvxbe-date-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>' +
			'</button>' +
			'<input type="hidden" id="pgvxbe-date" value="' + (state.preferred_date || '') + '">' +
			'<div class="pgvxbe-calendar" id="pgvxbe-calendar" hidden></div>' +
			'</div>' +
			'<div class="pgvxbe-field pgvxbe-time-field">' +
			'<label>PREFERRED TIME</label>' +
			'<button type="button" class="pgvxbe-date-trigger' + (state.preferred_time ? '' : ' is-placeholder') + '" id="pgvxbe-time-trigger"' + (hasDate ? '' : ' disabled') + '>' +
			'<span id="pgvxbe-time-label">' + (state.preferred_time ? escapeHtml(timeRangeLabel()) : (hasDate ? 'Select time' : 'Select Date First')) + '</span>' +
			'</button>' +
			'<div class="pgvxbe-time-dropdown" id="pgvxbe-time-picker" hidden></div>' +
			'</div>' +
			'<div class="pgvxbe-field"><label>NUMBER OF GUESTS</label><input type="number" min="1" id="pgvxbe-guests" placeholder="Enter number of guests" value="' + (state.num_guests || '') + '"></div>' +
			'</div>' +
			'<div class="pgvxbe-actions-row"><button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-submit-request">CONTINUE →</button></div>'
		);
		showSubstep('2a', { clearLater: true });
		if (state.preferred_date) loadTimeSlots(state.preferred_date);
	}

	function monthLabel(year, month) {
		return new Date(year, month, 1).toLocaleString(undefined, { month: 'long', year: 'numeric' });
	}

	function renderCalendar() {
		var year = state.calendarYear;
		var month = state.calendarMonth;
		var first = new Date(year, month, 1);
		var startDow = first.getDay();
		var daysInMonth = new Date(year, month + 1, 0).getDate();
		var min = todayYmd();
		var html = '<div class="pgvxbe-cal-head">' +
			'<button type="button" class="pgvxbe-cal-nav" id="pgvxbe-cal-prev" aria-label="Previous month">' +
			'<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
			'</button>' +
			'<strong>' + escapeHtml(monthLabel(year, month)) + '</strong>' +
			'<button type="button" class="pgvxbe-cal-nav" id="pgvxbe-cal-next" aria-label="Next month">' +
			'<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
			'</button>' +
			'</div>' +
			'<div class="pgvxbe-cal-week"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>' +
			'<div class="pgvxbe-cal-grid">';
		var i;
		for (i = 0; i < startDow; i++) {
			html += '<span></span>';
		}
		for (var day = 1; day <= daysInMonth; day++) {
			var ymd = localYmd(new Date(year, month, day));
			var disabled = ymd < min;
			var cls = 'pgvxbe-cal-day';
			if (ymd === todayYmd()) cls += ' is-today';
			if (ymd === state.preferred_date) cls += ' is-selected';
			html += '<button type="button" class="' + cls + '" data-date="' + ymd + '"' + (disabled ? ' disabled' : '') + '>' + day + '</button>';
		}
		html += '</div>';
		$('#pgvxbe-calendar').html(html);
	}

	function openCalendar() {
		renderCalendar();
		$('#pgvxbe-calendar').prop('hidden', false);
		$('#pgvxbe-date-trigger').attr('aria-expanded', 'true');
	}

	function closeCalendar() {
		$('#pgvxbe-calendar').prop('hidden', true);
		$('#pgvxbe-date-trigger').attr('aria-expanded', 'false');
	}

	function applyPreferredDate(ymd) {
		state.preferred_date = ymd;
		state.preferred_time = null;
		state.duration_hours = null;
		$('#pgvxbe-date').val(ymd);
		$('#pgvxbe-date-label').text(displayDateMdY(ymd));
		$('#pgvxbe-date-trigger').removeClass('is-placeholder');
		closeCalendar();
		loadTimeSlots(ymd);
	}

	function timeTriggerLabel() {
		if (!state.preferred_date) return 'Select Date First';
		if (state.preferred_time && state.duration_hours) return timeRangeLabel();
		return 'Select time';
	}

	function updateTimeTrigger() {
		var hasSelection = !!(state.preferred_time && state.duration_hours);
		$('#pgvxbe-time-label').text(timeTriggerLabel());
		$('#pgvxbe-time-trigger')
			.toggleClass('is-placeholder', !hasSelection)
			.prop('disabled', !state.preferred_date)
			.attr('aria-expanded', state.timePickerOpen ? 'true' : 'false');
		$('#pgvxbe-time-picker').prop('hidden', !state.timePickerOpen);
	}

	function closeTimePicker() {
		state.timePickerOpen = false;
		updateTimeTrigger();
	}

	function openTimePicker() {
		if (!state.preferred_date || !state.timeSlots.length) return;
		state.timePickerOpen = true;
		renderTimePicker();
		updateTimeTrigger();
	}

	function renderTimePicker() {
		var slots = state.timeSlots;
		if (!slots.length) {
			$('#pgvxbe-time-picker').html('<p>No availability found for the selected date.</p>');
			state.timePickerOpen = true;
			updateTimeTrigger();
			return;
		}
		var start = state.slotOffset;
		var visible = slots.slice(start, start + 4);
		var html = '<div class="pgvxbe-time-picker">';
		html += '<button type="button" class="pgvxbe-time-nav pgvxbe-time-up"' + (start > 0 ? '' : ' disabled') + ' aria-label="Previous times"' + (start > 0 ? '' : ' aria-hidden="true"') + '>' +
			'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M6 15l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
			'</button>';
		visible.forEach(function (slot) {
			var active = state.preferred_time === slot ? ' is-active' : '';
			html += '<div class="pgvxbe-time-row' + active + '" data-time="' + slot + '"><span>' + format12(slot) + '</span><span>' +
				'<button type="button" class="pgvxbe-dur' + (state.preferred_time === slot && Number(state.duration_hours) === 2 ? ' is-selected' : '') + '" data-dur="2">2 HR</button>' +
				'<button type="button" class="pgvxbe-dur' + (state.preferred_time === slot && Number(state.duration_hours) === 3 ? ' is-selected' : '') + '" data-dur="3">3 HR</button>' +
				'</span></div>';
		});
		if (start + 4 < slots.length) {
			html += '<button type="button" class="pgvxbe-time-nav pgvxbe-time-down" aria-label="More times">' +
				'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
				'</button>';
		}
		html += '</div>';
		$('#pgvxbe-time-picker').html(html);
		updateTimeTrigger();
	}

	function loadTimeSlots(date) {
		state.timePickerOpen = false;
		updateTimeTrigger();
		ajax('pgvxbe_get_time_slots', { location_id: state.location_id, date: date }).done(function (res) {
			if (!res.success) {
				state.timeSlots = [];
				state.timePickerOpen = true;
				$('#pgvxbe-time-picker').html('<p>' + ((res.data && res.data.message) || 'No availability.') + '</p>');
				updateTimeTrigger();
				return;
			}
			state.timeSlots = res.data.slots || [];
			state.slotOffset = 0;
			state.timePickerOpen = true;
			renderTimePicker();
		});
	}

	function renderPackages(kind, packages) {
		if (!packages.length) {
			return '<p>No ' + kind + ' packages are currently available for this event type.</p>';
		}
		if (kind === 'food' && packages.length === 1 && !hasBeverageStep()) {
			var p = packages[0];
			var lines = (p.description_lines || []).map(function (l) { return '<li>' + escapeHtml(l) + '</li>'; }).join('');
			return '<div class="pgvxbe-banner-card pgvxbe-card-selected" data-id="' + p.id + '">' +
				'<div class="pgvxbe-pkg-content">' +
				'<h2 class="pgvxbe-pkg-title">' + escapeHtml(p.title) + '</h2>' +
				'<div class="pgvxbe-pkg-price">' + (p.has_price ? money(p.price_per_person) + ' / person' : '$-- / person') + '</div>' +
				'<div class="pgvxbe-pkg-desc"><div class="pgvxbe-menu-label">MENU</div><ul class="pgvxbe-pkg-lines">' + lines + '</ul></div>' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-food-continue">CONTINUE →</button>' +
				'</div>' +
				'<div class="pgvxbe-pkg-bg" style="background-image:url(\'' + escapeHtml(p.image_url || '') + '\')"></div>' +
				'</div>';
		}
		var html = '<div class="pgvxbe-pkg-grid">';
		packages.forEach(function (pkg) {
			var selectedId = state[kind === 'food' ? 'food_package_id' : 'beverage_package_id'];
			var isSelected = Number(selectedId) === Number(pkg.id);
			if (kind === 'bev' && isAltBeverageOption()) isSelected = false;
			var selected = isSelected ? ' pgvxbe-card-selected' : '';
			var lines = (pkg.description_lines || []).map(function (l) { return '<li>' + escapeHtml(l) + '</li>'; }).join('');
			var priceHtml = pkg.has_price
				? '<div class="pgvxbe-pkg-price">' + money(pkg.price_per_person) + '/person</div>'
				: (kind === 'bev' ? '<div class="pgvxbe-pkg-price">$--/person</div>' : '');
			var descHtml = '';
			if (kind === 'bev' && (pkg.description_lines || []).length) {
				descHtml = '<p class="pgvxbe-pkg-summary">' + escapeHtml((pkg.description_lines || []).join(' ')) + '</p>';
			} else if (lines) {
				descHtml = '<div class="pgvxbe-pkg-desc"><ul class="pgvxbe-pkg-lines">' + lines + '</ul></div>';
			}
			html += '<div class="pgvxbe-pkg-card' + (kind === 'bev' ? ' pgvxbe-pkg-card-bev' : '') + selected + '" data-id="' + pkg.id + '">' +
				'<div class="pgvxbe-pkg-bg" style="background-image:url(\'' + escapeHtml(pkg.image_url || '') + '\')"></div>' +
				'<div class="pgvxbe-pkg-content">' +
				priceHtml +
				'<h3 class="pgvxbe-pkg-title">' + escapeHtml(pkg.title) + '</h3>' +
				descHtml +
				'</div></div>';
		});
		if (kind === 'bev') {
			var hostSel = state.beverage_option === 'pay_by_host' ? ' is-selected' : '';
			var cashSel = state.beverage_option === 'cash_bar' ? ' is-selected' : '';
			var hostBg = escapeHtml((packages[1] && packages[1].image_url) || (packages[0] && packages[0].image_url) || '');
			html += '<div class="pgvxbe-host-card">' +
				'<div class="pgvxbe-pkg-bg" style="background-image:url(\'' + hostBg + '\')"></div>' +
				'<div class="pgvxbe-host-card-content">' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-secondary' + hostSel + '" id="pgvxbe-pay-by-host" aria-pressed="' + (state.beverage_option === 'pay_by_host' ? 'true' : 'false') + '">PAY BY HOST</button>' +
				'<p>All drinks ordered the day of the event will be added to one tab.</p>' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-secondary' + cashSel + '" id="pgvxbe-cash-bar" aria-pressed="' + (state.beverage_option === 'cash_bar' ? 'true' : 'false') + '">CASH BAR</button>' +
				'<p>All drinks ordered will be on separate tabs.</p>' +
				'</div></div>';
		}
		html += '</div>';
		return html;
	}

	function foodContinueMarkup() {
		if (state.food_packages.length === 1 && !hasBeverageStep()) {
			return '';
		}
		return '<div class="pgvxbe-actions-row"><button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-food-continue">CONTINUE →</button></div>';
	}

	function renderFoodStep() {
		var isBanner = state.food_packages.length === 1 && !hasBeverageStep();
		$('#pgvxbe-substep-2b').html(
			(isBanner ? '' : stepHeader('FOOD PACKAGE')) +
			renderPackages('food', state.food_packages) +
			foodContinueMarkup()
		);
		showSubstep('2b', { clearLater: true, scroll: true });
		updateSummaryBar();
		updatePriceBar();
		if (isBanner) {
			selectFood(state.food_packages[0].id);
		}
	}

	function loadFood() {
		showPackagePlaceholder('2b', 'FOOD PACKAGE');
		ajax('pgvxbe_get_bev_packages', packageRequest()).done(function (bev) {
			if (bev && bev.success && bev.data && bev.data.packages) {
				state.beverage_packages = bev.data.packages;
			}
		});
		ajax('pgvxbe_get_food_packages', packageRequest()).done(function (food) {
			hideLoading();
			if (!food || !food.success) {
				showError((food && food.data && food.data.message) || 'Unable to load food packages.');
				return;
			}
			state.food_packages = food.data.packages || [];
			state.pricing_tier = food.data.pricing_tier;
			renderFoodStep();
		}).fail(function () {
			hideLoading();
			showError('Unable to load packages. Please try again.');
		});
	}

	function selectFood(id) {
		var pkg = state.food_packages.filter(function (p) { return Number(p.id) === Number(id); })[0];
		if (!pkg) return;
		state.food_package_id = pkg.id;
		state.food_package_title = pkg.title;
		state.food_price_per_person = pkg.has_price ? Number(pkg.price_per_person) : 0;
		recalcFromState();
		updateSummaryBar();
		var isBanner = state.food_packages.length === 1 && !hasBeverageStep();
		$('#pgvxbe-substep-2b').html(
			(isBanner ? '' : stepHeader('FOOD PACKAGE')) +
			renderPackages('food', state.food_packages) +
			foodContinueMarkup()
		);
	}

	function loadBev() {
		if (!hasBeverageStep()) {
			skipBeverageToContact();
			return;
		}
		if (state.beverage_packages.length) {
			renderBevStep(true);
			return;
		}
		showPackagePlaceholder('2c', 'BEVERAGE PACKAGE');
		ajax('pgvxbe_get_bev_packages', packageRequest()).done(function (res) {
			hideLoading();
			state.beverage_packages = (res.success && res.data.packages) ? res.data.packages : [];
			if (!hasBeverageStep()) {
				skipBeverageToContact();
				return;
			}
			renderBevStep(true);
		}).fail(function () {
			hideLoading();
			showError('Unable to load beverage packages. Please try again.');
		});
	}

	function bevStepHtml() {
		return stepHeader('BEVERAGE PACKAGE') +
			renderPackages('bev', state.beverage_packages) +
			'<div class="pgvxbe-actions-row"><button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-bev-continue">CONTINUE →</button></div>';
	}

	function renderBevStep(reveal) {
		$('#pgvxbe-substep-2c').html(bevStepHtml());
		if (reveal) {
			showSubstep('2c', { clearLater: true, scroll: true });
			updateSummaryBar();
		}
	}

	function selectBev(id) {
		var pkg = state.beverage_packages.filter(function (p) { return Number(p.id) === Number(id); })[0];
		if (!pkg) return;
		state.beverage_package_id = pkg.id;
		state.beverage_package_title = pkg.title;
		state.bev_price_per_person = pkg.has_price ? Number(pkg.price_per_person) : 0;
		state.beverage_option = 'continue';
		recalcFromState();
		updateSummaryBar();
		renderBevStep(false);
	}

	function selectAltBeverage(option) {
		if (!isAltBeverageOption(option)) return;
		state.beverage_option = option;
		state.beverage_package_id = null;
		state.beverage_package_title = altBeverageTitle(option);
		state.bev_price_per_person = 0;
		recalcFromState();
		updateSummaryBar();
		renderBevStep(false);
	}

	function goContact() {
		if (!state.beverage_option) state.beverage_option = 'continue';
		var inquiry = isLargePartyInquiry();
		var backTo = inquiry ? 'step1' : (hasBeverageStep() ? '2c' : '2b');
		var subhead = inquiry
			? 'This inquiry is for groups of more than 18 guests. Share your contact details and we\'ll follow up with options and extra-discount pricing. No payment is required.'
			: 'We\'ll use these details to follow up about your event within 1 business day.';
		var footerNote = inquiry
			? 'We\'ll respond within 24 hours with availability, a custom quote, and extra-discount options for large parties.'
			: 'We\'ll respond within 24 hours with availability and a custom quote.';
		var cartIcon = '<svg class="pgvxbe-cart-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 6h15l-1.5 9h-12z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="9" cy="20" r="1.5" fill="currentColor"/><circle cx="18" cy="20" r="1.5" fill="currentColor"/><path d="M6 6L5 3H2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		var actionBtn = inquiry
			? '<button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-submit-inquiry-contact">SUBMIT INQUIRY →</button>'
			: '<button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-checkout">CHECKOUT ' + cartIcon + '</button>';
		var locationLine = inquiry && state.location_name
			? '<p class="pgvxbe-subhead"><strong>Location:</strong> ' + escapeHtml(state.location_name) + '</p>'
			: '';
		$('#pgvxbe-step-3').html(
			stepHeader('YOUR CONTACT INFORMATION', backTo) +
			locationLine +
			'<p class="pgvxbe-subhead pgvxbe-contact-subhead">' + subhead + '</p>' +
			'<div class="pgvxbe-contact-grid">' +
			'<div class="pgvxbe-field"><label>FIRST NAME *</label><input id="pgvxbe-first" placeholder="Enter First Name" value="' + escapeHtml(state.first_name) + '"></div>' +
			'<div class="pgvxbe-field"><label>LAST NAME *</label><input id="pgvxbe-last" placeholder="Enter Last Name" value="' + escapeHtml(state.last_name) + '"></div>' +
			'<div class="pgvxbe-field"><label>EMAIL ADDRESS *</label><input id="pgvxbe-email" type="email" placeholder="Enter Email Address" value="' + escapeHtml(state.email) + '"></div>' +
			'<div class="pgvxbe-field"><label>PHONE NUMBER *</label><input id="pgvxbe-phone" placeholder="Enter Phone Number" value="' + escapeHtml(state.phone) + '"></div>' +
			'<div class="pgvxbe-field full"><label>ADDITIONAL NOTES <span>(optional)</span></label><textarea id="pgvxbe-notes" rows="3" placeholder="Any special requirements, dietary needs, or questions…">' + escapeHtml(state.additional_notes) + '</textarea></div>' +
			'</div>' +
			'<div class="pgvxbe-contact-footer">' +
			'<p class="pgvxbe-contact-note">' + footerNote + '</p>' +
			'<div class="pgvxbe-contact-actions">' +
			'<p class="pgvxbe-contact-error" id="pgvxbe-contact-error" hidden></p>' +
			'<div class="pgvxbe-actions-row">' + actionBtn + '</div>' +
			'</div>' +
			'</div>'
		);
		showStep(3);
		updateSummaryBar();
		updatePriceBar();
		pinPriceBarBottom(true);
		$('html, body').stop(true).animate({ scrollTop: $('#pgvxbe-booking-form').offset().top - 50 }, 300, function () {
			pinPriceBarBottom(false);
			syncPriceBarPosition();
		});
	}

	function renderConfirm() {
		var payment = '';
		if (Number(state.deposit_amount) <= 0) {
			payment = '<div class="pgvxbe-no-payment-section"><p>No payment required at this time.</p><p>Your booking inquiry will be received and a planner will follow up within 24 hours.</p>' +
				'<div class="pgvxbe-actions-row"><button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-submit-inquiry">SUBMIT INQUIRY →</button>' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-secondary-yellow" id="pgvxbe-cancel">CANCEL</button></div></div>';
		} else {
			var cardIcon = '<svg class="pgvxbe-payment-icon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2" fill="none" stroke="#5CE1FF" stroke-width="2"/><path d="M2 10h20" stroke="#5CE1FF" stroke-width="2"/><path d="M6 15h4" stroke="#5CE1FF" stroke-width="2" stroke-linecap="round"/></svg>';
			payment = '<div class="pgvxbe-payment-section">' +
				'<div class="pgvxbe-payment-heading">' + cardIcon + '<span>Enter Payment Details</span></div>' +
				'<p class="pgvxbe-payment-charging">Charging: <strong>' + money(state.deposit_amount) + '</strong> <span>(CHARGE 20% OF TOTAL, REST PAID AT VENUE)</span></p>' +
				'<p id="pgvxbe-square-unavailable" hidden>Payments are unavailable for this location. Please contact the venue to finish this booking.</p>' +
				'<div id="pgvxbe-square-form">' +
				'<button type="button" id="pgvxbe-apple-pay" class="pgvxbe-btn pgvxbe-btn-secondary pgvxbe-wallet" hidden>Apple Pay</button>' +
				'<div id="pgvxbe-google-pay" class="pgvxbe-wallet" hidden></div>' +
				'<div id="pgvxbe-cash-app" class="pgvxbe-wallet" hidden></div>' +
				'<p class="pgvxbe-payment-label">Card details</p>' +
				'<div class="pgvxbe-square-card" id="pgvxbe-square-card"></div>' +
				'<div id="pgvxbe-square-errors" class="pgvxbe-error-message"></div>' +
				'<div class="pgvxbe-actions-row pgvxbe-payment-actions">' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-primary" id="pgvxbe-confirm-payment">CONFIRM PAYMENT — ' + money(state.deposit_amount) + '</button>' +
				'<button type="button" class="pgvxbe-btn pgvxbe-btn-secondary-yellow" id="pgvxbe-cancel">CANCEL</button>' +
				'</div></div></div>';
		}
		$('#pgvxbe-step-4').html(
			stepHeader('CONFIRM YOUR BOOKING', 'step3') +
			'<div class="pgvxbe-contact-grid">' +
			'<div class="pgvxbe-field"><label>FIRST NAME *</label><input id="pgvxbe-first-c" value="' + escapeHtml(state.first_name) + '"></div>' +
			'<div class="pgvxbe-field"><label>LAST NAME *</label><input id="pgvxbe-last-c" value="' + escapeHtml(state.last_name) + '"></div>' +
			'<div class="pgvxbe-field"><label>EMAIL ADDRESS *</label><input id="pgvxbe-email-c" value="' + escapeHtml(state.email) + '"></div>' +
			'<div class="pgvxbe-field"><label>PHONE NUMBER *</label><input id="pgvxbe-phone-c" value="' + escapeHtml(state.phone) + '"></div>' +
			'<div class="pgvxbe-field full"><label>ADDITIONAL NOTES</label><textarea id="pgvxbe-notes-c" rows="3">' + escapeHtml(state.additional_notes) + '</textarea></div>' +
			'</div>' + payment
		);
		showStep(4);
		updateSummaryBar();
		updatePriceBar();
		pinPriceBarBottom(true);
		$('html, body').stop(true).animate({ scrollTop: $('#pgvxbe-booking-form').offset().top - 50 }, 300, function () {
			pinPriceBarBottom(false);
			syncPriceBarPosition();
		});
		if (Number(state.deposit_amount) > 0) {
			setTimeout(mountSquare, 50);
		}
	}

	function collectContact(suffix) {
		suffix = suffix || '';
		state.first_name = $('#pgvxbe-first' + suffix).val();
		state.last_name = $('#pgvxbe-last' + suffix).val();
		state.email = $('#pgvxbe-email' + suffix).val();
		state.phone = $('#pgvxbe-phone' + suffix).val();
		state.additional_notes = $('#pgvxbe-notes' + suffix).val();
	}

	function validContact() {
		if (!state.first_name || !state.last_name || !state.email || !state.phone) {
			showContactError('Please complete all required contact fields.');
			return false;
		}
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(state.email)) {
			showContactError('Please enter a valid email.');
			return false;
		}
		return true;
	}

	function payload() {
		return {
			entry_type: state.entry_type || 'booking',
			location_id: state.location_id,
			event_type_id: state.event_type_id,
			preferred_date: state.preferred_date,
			preferred_time: state.preferred_time,
			duration_hours: state.duration_hours,
			num_guests: state.num_guests,
			food_package_id: state.food_package_id,
			beverage_package_id: state.beverage_package_id || 0,
			beverage_option: state.beverage_option,
			first_name: state.first_name,
			last_name: state.last_name,
			email: state.email,
			phone: state.phone,
			additional_notes: state.additional_notes
		};
	}

	function submitBooking() {
		showLoading();
		ajax('pgvxbe_submit_booking', payload()).done(function (res) {
			hideLoading();
			if (!res.success) {
				showError((res.data && res.data.message) || 'Booking could not be saved. Please contact us.');
				return;
			}
			showThankYou(res.data);
		}).fail(function () {
			hideLoading();
			showError('Booking could not be saved. Please contact us.');
		});
	}

	function showThankYou(data) {
		$('.pgvxbe-step').removeClass('pgvxbe-active').css('display', '');
		hidePriceBar();
		$('#pgvxbe-summary-bar').hide();
		updateBreadcrumb(4);
		var thanksCopy = isLargePartyInquiry()
			? 'A planner will reply within 24 hours with options and extra-discount pricing for groups of more than 18 guests. No payment was charged.'
			: (data.payment_status === 'processing'
				? 'Your payment is processing. A confirmation email will be sent when it completes.'
				: 'A planner will reply within 24 hours with availability, a custom quote, and a link to book a 15-minute call.');
		$('#pgvxbe-thankyou').html(
			'<div class="pgvxbe-thankyou-heading">' +
			'<div class="pgvxbe-request-received">REQUEST RECEIVED</div>' +
			'<h1 class="pgvxbe-h1">THANKS!<br>WE\'RE ON IT</h1>' +
			'</div>' +
			'<div class="pgvxbe-thankyou-body">' +
			'<p class="pgvxbe-thankyou-copy">' + thanksCopy + '</p>' +
			'<ul class="pgvxbe-thankyou-meta">' +
			'<li>Reference <strong class="pgvxbe-thankyou-ref">#' + escapeHtml(data.reference_number) + '</strong></li>' +
			'<li>Response by within 24 hours</li>' +
			'<li>Confirmation sent to your email</li>' +
			'</ul>' +
			'<div class="pgvxbe-actions-row pgvxbe-thankyou-actions">' +
			'<a class="pgvxbe-btn pgvxbe-btn-primary" href="' + escapeHtml(data.book_a_call_url || '#') + '">BOOK A CALL</a>' +
			'<a class="pgvxbe-btn pgvxbe-btn-secondary-yellow" href="' + escapeHtml(data.home_url || '/') + '">BACK TO HOME</a>' +
			'</div></div>'
		).css('display', 'grid');
		$('html, body').animate({ scrollTop: $('#pgvxbe-booking-form').offset().top - 50 }, 300);
	}

	$(document).on('click', '#pgvxbe-inquire-now', function (e) {
		e.preventDefault();
		clearErrors();
		if (!state.location_id) {
			showError('This booking form is not configured for the current location.');
			return;
		}
		state.entry_type = 'large_party_inquiry';
		state.event_type_id = null;
		state.event_type_title = '18+ Guest Inquiry';
		state.preferred_date = null;
		state.preferred_time = null;
		state.duration_hours = null;
		state.num_guests = null;
		state.food_package_id = null;
		state.food_package_title = null;
		state.beverage_package_id = null;
		state.beverage_package_title = null;
		state.beverage_option = 'cash_bar';
		state.food_total = 0;
		state.beverage_total = 0;
		state.grand_total = 0;
		state.deposit_amount = 0;
		goContact();
	});

	$(document).on('click', '.pgvxbe-book-now-btn', function () {
		clearErrors();
		state.entry_type = 'booking';
		var $card = $(this).closest('.pgvxbe-event-card');
		state.event_type_id = $card.data('id');
		state.show_beverage = Number($card.data('show-beverage'));
		state.event_type_title = $card.data('title');
		state.beverage_package_id = null;
		state.beverage_package_title = null;
		state.beverage_option = null;
		state.bev_price_per_person = 0;
		state.beverage_total = 0;
		$('.pgvxbe-event-card').removeClass('pgvxbe-card-selected');
		$card.addClass('pgvxbe-card-selected');
		renderStep2a();
	});

	$(document).on('click', '#pgvxbe-date-trigger', function (e) {
		e.preventDefault();
		e.stopPropagation();
		if ($('#pgvxbe-calendar').prop('hidden')) {
			openCalendar();
		} else {
			closeCalendar();
		}
	});

	$(document).on('click', '#pgvxbe-cal-prev', function (e) {
		e.preventDefault();
		e.stopPropagation();
		state.calendarMonth -= 1;
		if (state.calendarMonth < 0) {
			state.calendarMonth = 11;
			state.calendarYear -= 1;
		}
		renderCalendar();
	});

	$(document).on('click', '#pgvxbe-cal-next', function (e) {
		e.preventDefault();
		e.stopPropagation();
		state.calendarMonth += 1;
		if (state.calendarMonth > 11) {
			state.calendarMonth = 0;
			state.calendarYear += 1;
		}
		renderCalendar();
	});

	$(document).on('click', '.pgvxbe-cal-day', function (e) {
		e.preventDefault();
		e.stopPropagation();
		if (this.disabled) return;
		applyPreferredDate($(this).data('date'));
	});

	$(document).on('click', '#pgvxbe-calendar', function (e) {
		e.stopPropagation();
	});

	$(document).on('click', function (e) {
		if (!$(e.target).closest('.pgvxbe-date-field').length) {
			closeCalendar();
		}
		if (!$(e.target).closest('.pgvxbe-time-field').length) {
			closeTimePicker();
		}
	});

	$(document).on('click', '#pgvxbe-time-trigger', function (e) {
		e.preventDefault();
		e.stopPropagation();
		if (!state.preferred_date) return;
		if (state.timePickerOpen) {
			closeTimePicker();
		} else {
			openTimePicker();
		}
	});

	$(document).on('click', '#pgvxbe-time-picker', function (e) {
		e.stopPropagation();
	});

	$(document).on('click', '.pgvxbe-time-up', function () {
		state.slotOffset = Math.max(0, state.slotOffset - 4);
		renderTimePicker();
	});
	$(document).on('click', '.pgvxbe-time-down', function () {
		state.slotOffset = Math.min(state.timeSlots.length - 4, state.slotOffset + 4);
		renderTimePicker();
	});
	$(document).on('click', '.pgvxbe-dur', function (e) {
		e.preventDefault();
		e.stopPropagation();
		state.preferred_time = $(this).closest('.pgvxbe-time-row').data('time');
		state.duration_hours = Number($(this).data('dur'));
		renderTimePicker();
	});

	$(document).on('click', '#pgvxbe-submit-request', function () {
		clearErrors();
		state.preferred_date = $('#pgvxbe-date').val();
		state.num_guests = Number($('#pgvxbe-guests').val());
		if (!state.preferred_date) return showSectionError('2a', 'Please select a preferred date.');
		if (!state.preferred_time || !state.duration_hours) return showSectionError('2a', 'Please select a preferred time.');
		if (!state.num_guests || state.num_guests < 1) return showSectionError('2a', 'Please enter the number of guests.');
		recalcFromState();
		loadFood();
	});

	$(document).on('click', '#pgvxbe-substep-2b .pgvxbe-pkg-card', function () {
		selectFood($(this).data('id'));
	});
	$(document).on('click', '#pgvxbe-food-continue', function (e) {
		e.stopPropagation();
		clearErrors();
		if (!state.food_package_id) return showSectionError('2b', 'Please select a food package.');
		if (!hasBeverageStep()) {
			skipBeverageToContact();
			return;
		}
		loadBev();
	});

	$(document).on('click', '#pgvxbe-substep-2c .pgvxbe-pkg-card', function () {
		selectBev($(this).data('id'));
	});
	$(document).on('click', '#pgvxbe-bev-continue', function () {
		clearErrors();
		if (!hasBeverageChoice()) return showSectionError('2c', 'Please select a drink package.');
		if (!isAltBeverageOption()) state.beverage_option = 'continue';
		recalcFromState();
		goContact();
	});
	$(document).on('click', '#pgvxbe-pay-by-host, #pgvxbe-cash-bar', function (e) {
		e.preventDefault();
		e.stopPropagation();
		clearErrors();
		selectAltBeverage($(this).is('#pgvxbe-pay-by-host') ? 'pay_by_host' : 'cash_bar');
	});

	$(document).on('click', '#pgvxbe-checkout', function () {
		clearErrors();
		collectContact('');
		if (!validContact()) return;
		if (isLargePartyInquiry()) {
			submitBooking();
			return;
		}
		renderConfirm();
	});

	$(document).on('click', '#pgvxbe-submit-inquiry-contact', function () {
		clearErrors();
		collectContact('');
		if (!validContact()) return;
		submitBooking();
	});

	$(document).on('click', '#pgvxbe-cancel', function () {
		goContact();
	});

	$(document).on('click', '#pgvxbe-submit-inquiry', function () {
		clearErrors();
		collectContact('-c');
		if (!validContact()) return;
		submitBooking();
	});

	function squareBillingContact() {
		return {
			givenName: state.first_name || '',
			familyName: state.last_name || '',
			email: state.email || '',
			phone: state.phone || '',
			countryCode: 'US'
		};
	}

	function completeSquarePayment(sourceId, $btn) {
		var attempt = state.squareAttempt;
		if (!attempt) {
			$btn.prop('disabled', false);
			hideLoading();
			$('#pgvxbe-square-errors').text('Payment could not be started. Please try again.');
			return;
		}
		var cfg = squareConfig();
		squarePayments.verifyBuyer(sourceId, {
			amount: attempt.amount,
			currencyCode: cfg.currency || 'USD',
			intent: 'CHARGE',
			billingContact: squareBillingContact()
		}).then(function (verification) {
			if (!verification || !verification.token) {
				throw new Error('verify');
			}
			return ajax('pgvxbe_charge_square_payment', {
				entry_id: attempt.entry_id,
				pay_token: attempt.pay_token,
				source_id: sourceId,
				verification_token: verification.token
			});
		}).then(function (res) {
			hideLoading();
			if (!res || !res.success) {
				state.squareAttempt = null;
				$btn.prop('disabled', false);
				$('#pgvxbe-square-errors').text((res && res.data && res.data.message) || 'Payment could not be completed. Please try again or use another card.');
				return;
			}
			state.squareAttempt = null;
			showThankYou(res.data);
		}).catch(function (err) {
			hideLoading();
			var timedOut = err && err.statusText === 'timeout';
			if (!timedOut) state.squareAttempt = null;
			$btn.prop('disabled', false);
			$('#pgvxbe-square-errors').text(timedOut
				? 'We could not confirm the payment. Please try again. You will not be charged twice.'
				: 'Payment could not be completed. Please try again or use another card.');
		});
	}

	$(document).on('click', '#pgvxbe-confirm-payment', function () {
		clearErrors();
		collectContact('-c');
		if (!validContact()) return;
		if (!squareCard || !state.payments_available) {
			$('#pgvxbe-square-errors').text('Payments are unavailable for this location. Please contact the venue.');
			return;
		}
		var $btn = $(this).prop('disabled', true);
		$('#pgvxbe-square-errors').text('');
		showLoading('Processing payment…');
		var prepare = state.squareAttempt
			? $.Deferred().resolve({ success: true, data: state.squareAttempt }).promise()
			: ajax('pgvxbe_prepare_square_payment', payload());
		prepare.done(function (res) {
			if (!res.success) {
				hideLoading();
				$btn.prop('disabled', false);
				$('#pgvxbe-square-errors').text((res.data && res.data.message) || 'Payment could not be started. Please try again.');
				return;
			}
			if (Number(res.data.amount).toFixed(2) !== Number(state.deposit_amount).toFixed(2)) {
				hideLoading();
				state.squareAttempt = null;
				$btn.prop('disabled', false);
				$('#pgvxbe-square-errors').text('The deposit changed. Go back, review the total, and try again.');
				return;
			}
			state.squareAttempt = res.data;
			squareCard.tokenize().then(function (tokenResult) {
				if (tokenResult.status !== 'OK' || !tokenResult.token) {
					state.squareAttempt = null;
					hideLoading();
					$btn.prop('disabled', false);
					$('#pgvxbe-square-errors').text('Check the card number, expiration date, security code, and postal code.');
					return;
				}
				completeSquarePayment(tokenResult.token, $btn);
			}).catch(function () {
				state.squareAttempt = null;
				hideLoading();
				$btn.prop('disabled', false);
				$('#pgvxbe-square-errors').text('Check the card number, expiration date, security code, and postal code.');
			});
		}).fail(function () {
			hideLoading();
			$btn.prop('disabled', false);
			$('#pgvxbe-square-errors').text('Payment could not be started. Please try again.');
		});
	});

	$(document).on('click', '.pgvxbe-price-toggle', function () {
		state.priceExpanded = !state.priceExpanded;
		updatePriceBar();
	});

	$(window).on('scroll resize', syncPriceBarPosition);

	$(document).on('click', '.pgvxbe-back', function () {
		clearErrors();
		var to = $(this).data('to');
		if (to === 'step1') {
			showStep(1);
			hidePriceBar();
		} else if (to === '2a') {
			showSubstep('2a', { clearLater: true });
			$('#pgvxbe-summary-bar').hide();
			hidePriceBar();
			if (!$('#pgvxbe-substep-2a').children().length) renderStep2a();
		} else if (to === '2b') {
			if (!$('#pgvxbe-substep-2b').children().length) {
				if (state.food_packages.length) renderFoodStep();
				else loadFood();
			} else {
				showSubstep('2b', { clearLater: true, scroll: true });
			}
		} else if (to === '2c') {
			if (!$('#pgvxbe-substep-2c').children().length) {
				loadBev();
			} else {
				showSubstep('2c', { clearLater: true, scroll: true });
			}
		} else if (to === 'step3') {
			collectContact('-c');
			goContact();
		}
	});

	$(function () {
		if (!$('#pgvxbe-booking-form').length) return;
		loadLocation();
		syncPriceBarPosition();
	});
})(jQuery);
