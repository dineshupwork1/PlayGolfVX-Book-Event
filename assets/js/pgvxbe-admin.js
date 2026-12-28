(function ($) {
	'use strict';

	function slugify(value) {
		return value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
	}

	$(document).on('input', '.pgvxbe-slug-source', function () {
		var $target = $('.pgvxbe-slug-target');
		if (!$target.data('manual')) {
			$target.val(slugify($(this).val()));
		}
	});

	$(document).on('input', '.pgvxbe-slug-target', function () {
		$(this).data('manual', true);
	});

	$(document).on('click', '.pgvxbe-confirm-delete', function (e) {
		if (!window.confirm('Are you sure you want to delete this item?')) {
			e.preventDefault();
		}
	});

	$(document).on('click', '.pgvxbe-upload-image', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('td, .pgvxbe-image-field');
		var frame = wp.media({ title: 'Select Image', multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			$wrap.find('.pgvxbe-image-id').val(att.id);
			$wrap.find('.pgvxbe-image-preview').html('<img src="' + att.url + '" alt="">');
		});
		frame.open();
	});

	$(document).on('click', '.pgvxbe-remove-image', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('td');
		$wrap.find('.pgvxbe-image-id').val('');
		$wrap.find('.pgvxbe-image-preview').empty();
	});

	$(document).on('click', '.pgvxbe-upload-pdf', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('td');
		var frame = wp.media({
			title: 'Select Menu PDF',
			multiple: false,
			library: { type: 'application/pdf' }
		});
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			$wrap.find('.pgvxbe-pdf-id').val(att.id);
			$wrap.find('.pgvxbe-pdf-preview').html('<p class="pgvxbe-pdf-filename"><a href="' + att.url + '" target="_blank" rel="noopener noreferrer">' + (att.filename || att.title || 'View PDF') + '</a></p>');
			$wrap.find('.pgvxbe-remove-pdf').show();
		});
		frame.open();
	});

	$(document).on('click', '.pgvxbe-remove-pdf', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('td');
		$wrap.find('.pgvxbe-pdf-id').val('0');
		$wrap.find('.pgvxbe-pdf-preview').empty();
		$(this).hide();
	});

	$(document).on('click', '.pgvxbe-add-line', function (e) {
		e.preventDefault();
		var name = $(this).data('name');
		$(this).prev('.pgvxbe-desc-lines').append(
			'<div class="pgvxbe-desc-row"><input type="text" class="regular-text" name="' + name + '" value=""><button type="button" class="button pgvxbe-remove-line">× Remove</button></div>'
		);
	});

	$(document).on('click', '.pgvxbe-remove-line', function (e) {
		e.preventDefault();
		var $rows = $(this).closest('.pgvxbe-desc-lines').find('.pgvxbe-desc-row');
		if ($rows.length > 1) {
			$(this).closest('.pgvxbe-desc-row').remove();
		} else {
			$(this).closest('.pgvxbe-desc-row').find('input').val('');
		}
	});

	function ajax(action, data, cb) {
		data = data || {};
		data.action = action;
		data.nonce = pgvxbeAdmin.nonce;
		$.post(pgvxbeAdmin.ajaxUrl, data, cb);
	}

	function toTimeInput(value) {
		if (!value) return '';
		return String(value).substring(0, 5);
	}

	$(document).on('click', '.pgvxbe-open-hours', function (e) {
		e.preventDefault();
		var id = $(this).data('location-id');
		var name = $(this).data('location-name');
		$('#pgvxbe-hours-title').text('Hours — ' + name);
		$('#pgvxbe-hours-modal').data('location-id', id).show();
		ajax('pgvxbe_get_hours', { location_id: id }, function (res) {
			if (!res.success) return;
			var html = '';
			(res.data.hours || []).forEach(function (row) {
				html += '<tr><td>' + row.day_name + '</td><td><input type="time" data-day="' + row.day_number + '" class="pgvxbe-hour-start" value="' + toTimeInput(row.start_time) + '"></td><td><input type="time" class="pgvxbe-hour-end" value="' + toTimeInput(row.end_time) + '"></td></tr>';
			});
			$('#pgvxbe-hours-table tbody').html(html);
		});
	});

	$(document).on('click', '#pgvxbe-save-hours', function () {
		var hours = [];
		$('#pgvxbe-hours-table tbody tr').each(function () {
			hours.push({
				day_number: $(this).find('.pgvxbe-hour-start').data('day'),
				start_time: $(this).find('.pgvxbe-hour-start').val(),
				end_time: $(this).find('.pgvxbe-hour-end').val()
			});
		});
		ajax('pgvxbe_save_hours', { location_id: $('#pgvxbe-hours-modal').data('location-id'), hours: hours }, function (res) {
			alert(res.success ? 'Hours saved.' : (res.data && res.data.message) || 'Save failed.');
			if (res.success) $('#pgvxbe-hours-modal').hide();
		});
	});

	var dayOptions = ['All Days', 'Mon-Fri', 'Sat-Sun', 'Mon-Thurs', 'Friday'];

	function daysSelect(selected) {
		return '<select class="pgvxbe-timing-days">' + dayOptions.map(function (d) {
			return '<option value="' + d + '"' + (d === selected ? ' selected' : '') + '>' + d + '</option>';
		}).join('') + '</select>';
	}

	function renderTimingRow(type, row) {
		row = row || { id: 0, days: 'Mon-Fri', start_time: type === 'peak' ? '18:00:00' : null, end_time: type === 'off_peak' ? '17:59:00' : null };
		var start = type === 'off_peak'
			? '<input type="text" value="Open" disabled>'
			: '<input type="time" class="pgvxbe-timing-start" value="' + toTimeInput(row.start_time || '18:00') + '">';
		var end = type === 'peak'
			? '<input type="text" value="Close" disabled>'
			: '<input type="time" class="pgvxbe-timing-end" value="' + toTimeInput(row.end_time || '17:59') + '">';
		return '<div class="pgvxbe-timing-row" data-id="' + (row.id || 0) + '" data-type="' + type + '">' +
			daysSelect(row.days) + start + end +
			'<button type="button" class="button button-primary pgvxbe-save-timing">Save</button>' +
			'<button type="button" class="button pgvxbe-timing-delete">×</button></div>';
	}

	function loadTiming(id) {
		ajax('pgvxbe_get_timing', { location_id: id }, function (res) {
			if (!res.success) return;
			var off = (res.data.off_peak || []).map(function (r) { return renderTimingRow('off_peak', r); }).join('');
			var peak = (res.data.peak || []).map(function (r) { return renderTimingRow('peak', r); }).join('');
			$('#pgvxbe-off-peak-rows').html(off);
			$('#pgvxbe-peak-rows').html(peak);
		});
	}

	$(document).on('click', '.pgvxbe-open-timing', function (e) {
		e.preventDefault();
		var id = $(this).data('location-id');
		var name = $(this).data('location-name');
		$('#pgvxbe-timing-title').text('Timing — ' + name);
		$('#pgvxbe-timing-modal').data('location-id', id).show();
		loadTiming(id);
	});

	$(document).on('click', '.pgvxbe-tab', function () {
		$('.pgvxbe-tab').removeClass('is-active');
		$(this).addClass('is-active');
		$('.pgvxbe-tab-panel').hide();
		$('#pgvxbe-panel-' + $(this).data('tab')).show();
	});

	$(document).on('click', '#pgvxbe-add-off-peak', function () {
		$('#pgvxbe-off-peak-rows').append(renderTimingRow('off_peak'));
	});
	$(document).on('click', '#pgvxbe-add-peak', function () {
		$('#pgvxbe-peak-rows').append(renderTimingRow('peak'));
	});

	$(document).on('click', '.pgvxbe-save-timing', function () {
		var $row = $(this).closest('.pgvxbe-timing-row');
		var type = $row.data('type');
		ajax('pgvxbe_save_timing_row', {
			location_id: $('#pgvxbe-timing-modal').data('location-id'),
			timing_type: type,
			days: $row.find('.pgvxbe-timing-days').val(),
			start_time: $row.find('.pgvxbe-timing-start').val() || '',
			end_time: $row.find('.pgvxbe-timing-end').val() || '',
			row_id: $row.data('id') || 0
		}, function (res) {
			if (res.success) {
				$row.attr('data-id', res.data.row_id);
				alert('Saved.');
			} else {
				alert((res.data && res.data.message) || 'Save failed.');
			}
		});
	});

	$(document).on('click', '.pgvxbe-timing-delete', function () {
		if (!window.confirm('Delete this row?')) return;
		var $row = $(this).closest('.pgvxbe-timing-row');
		var id = $row.data('id');
		if (!id) {
			$row.remove();
			return;
		}
		ajax('pgvxbe_delete_timing_row', {
			row_id: id,
			location_id: $('#pgvxbe-timing-modal').data('location-id')
		}, function (res) {
			if (res.success) $row.remove();
		});
	});

	$(document).on('click', '.pgvxbe-modal-close', function () {
		$(this).closest('.pgvxbe-modal').hide();
	});

})(jQuery);
