/* global jQuery, tapLangBulk */
(function ($) {
	'use strict';

	var $app = $('#taplang-bulk-app');
	if (!$app.length) { return; }

	var ajaxUrl = $app.data('ajax-url');
	var nonce   = $app.data('nonce');
	var i18n    = (typeof tapLangBulk !== 'undefined' && tapLangBulk.i18n) ? tapLangBulk.i18n : {};

	var $processBtn    = $('#taplang-bulk-process-now');
	var $stopBtn       = $('#taplang-bulk-stop');
	var $progress      = $('.taplang-bulk-progress');
	var $progressBar   = $('#taplang-bulk-progress-bar');
	var $progressText  = $('#taplang-bulk-progress-text');
	var $progressPct   = $('#taplang-bulk-progress-pct');
	var $progressNote  = $('#taplang-bulk-progress-note');

	var processBtnLabel = $processBtn.text();
	var statusTimer     = null;

	// Stan biegu pętli "Przetwórz teraz". `total` zamraża się na starcie, żeby pasek
	// nie skakał, gdy ktoś w trakcie dorzuci coś do kolejki.
	var run = { active: false, stopRequested: false, total: 0, processed: 0, failed: 0 };

	function sprintf(template, values) {
		var i = 0;
		return String(template || '').replace(/%(\d+\$)?d/g, function (match, position) {
			var index = position ? parseInt(position, 10) - 1 : i++;
			return values[index];
		});
	}

	function updateCounts(counts) {
		counts = counts || {};
		['pending', 'running', 'done', 'failed', 'skipped'].forEach(function (status) {
			$('.taplang-count-' + status).text(counts[status] || 0);
		});
	}

	function updateUsage(today, limit) {
		if (typeof today !== 'number' || typeof limit !== 'number') { return; }
		var pct = Math.min(100, Math.round((today / Math.max(1, limit)) * 100));
		$('#taplang-bulk-usage-text').text(today + ' / ' + limit);
		$('#taplang-bulk-usage-bar').css('width', pct + '%').css('background', pct >= 80 ? '#d63638' : '#2271b1');
	}

	function post(action, data) {
		return $.ajax({
			url: ajaxUrl,
			method: 'POST',
			data: $.extend({ action: action, nonce: nonce }, data || {}),
		});
	}

	function renderProgress(note) {
		var total = Math.max(run.total, run.processed);
		var pct   = total ? Math.min(100, Math.round((run.processed / total) * 100)) : 0;

		$progress.prop('hidden', false);
		$progressBar.css('width', pct + '%').css('background', run.failed ? '#dba617' : '#2271b1');
		$progressText.text(sprintf(i18n.progress, [run.processed, total]));
		$progressPct.text(pct + '%');

		var parts = [];
		if (note) { parts.push(note); }
		if (run.failed) { parts.push(sprintf(i18n.failedInfo, [run.failed])); }
		$progressNote.text(parts.join(' '));
	}

	function setRunning(isRunning) {
		run.active = isRunning;
		$processBtn.prop('disabled', isRunning)
			.text(isRunning ? ($processBtn.data('loading') || processBtnLabel) : processBtnLabel);
		$stopBtn.prop('hidden', !isRunning).prop('disabled', false);
		scheduleStatusRefresh();
	}

	/** Jedna partia. Zwraca obietnicę rozwiązywaną komunikatem końcowym albo null, gdy jedziemy dalej. */
	function processBatch() {
		return post('taplang_process_queue_now').then(function (response) {
			if (!response || !response.success) {
				return i18n.error;
			}

			var result = response.data || {};
			run.processed += (result.processed || 0);
			run.failed    += (result.failed || 0);
			updateCounts(result.counts);
			renderProgress('');

			if (result.stopped_reason === 'api_limit') { return i18n.apiLimit; }
			if (!result.processed) {
				// Zero przetworzonych pozycji przy niepustej kolejce = same pozycje,
				// których nie da się ruszyć; inaczej po prostu koniec roboty.
				var pending = (result.counts && result.counts.pending) || 0;
				return pending ? i18n.stalled : i18n.finished;
			}
			if (run.stopRequested) { return i18n.stopped; }

			return null;
		});
	}

	function runLoop() {
		processBatch().then(function (finalNote) {
			if (finalNote === null) {
				runLoop();
				return;
			}
			renderProgress(finalNote);
			setRunning(false);
			refreshStatus();
		}, function () {
			renderProgress(i18n.error);
			setRunning(false);
		});
	}

	$processBtn.on('click', function () {
		if (run.active) { return; }

		// Punkt startu bierzemy z serwera, żeby pasek liczył realną robotę, a nie
		// to, co akurat wisi w DOM-ie z poprzedniego odświeżenia strony.
		post('taplang_queue_status').done(function (response) {
			var counts = (response && response.success && response.data.counts) || {};
			var total  = (counts.pending || 0) + (counts.running || 0);

			updateCounts(counts);

			if (!total) {
				run = { active: false, stopRequested: false, total: 0, processed: 0, failed: 0 };
				$progress.prop('hidden', false);
				$progressBar.css('width', '100%');
				$progressText.text('');
				$progressPct.text('');
				$progressNote.text(i18n.finished);
				return;
			}

			run = { active: false, stopRequested: false, total: total, processed: 0, failed: 0 };
			renderProgress('');
			setRunning(true);
			runLoop();
		});
	});

	$stopBtn.on('click', function () {
		run.stopRequested = true;
		$stopBtn.prop('disabled', true);
	});

	$('#taplang-bulk-start').on('click', function () {
		var $btn = $(this);
		var langs = $('.taplang-bulk-lang:checked').map(function () { return $(this).val(); }).get();
		var postTypes = $('.taplang-bulk-post-type:checked').map(function () { return $(this).val(); }).get();
		var taxonomies = $('.taplang-bulk-taxonomy:checked').map(function () { return $(this).val(); }).get();
		var menus = $('.taplang-bulk-menu:checked').map(function () { return $(this).val(); }).get();
		var sources = $('.taplang-bulk-source:checked').map(function () { return $(this).val(); }).get();
		var onlyMissing = $('#taplang-bulk-only-missing').is(':checked');

		if (!langs.length) { return; }

		$progress.prop('hidden', false);
		$progressBar.css('width', '0');
		$progressText.text('');
		$progressPct.text('');

		if (!postTypes.length && !taxonomies.length && !menus.length && !sources.length) {
			$progressNote.text(i18n.nothingSelected);
			return;
		}

		$btn.prop('disabled', true);
		$progressNote.text(i18n.enqueuing);
		post('taplang_enqueue_all', {
			langs: langs,
			post_types: postTypes,
			taxonomies: taxonomies,
			menus: menus,
			sources: sources,
			only_missing: onlyMissing ? 1 : 0
		})
			.done(function (response) {
				$btn.prop('disabled', false);
				if (response.success) {
					var queued = response.data.queued || 0;
					$progressNote.text(queued ? sprintf(i18n.queued, [queued]) : i18n.nothingQueued);
					updateCounts(response.data.counts);
					refreshStatus();
				} else {
					$progressNote.text('');
					alert((response.data && response.data.message) || i18n.error);
				}
			})
			.fail(function () {
				$btn.prop('disabled', false);
				$progressNote.text(i18n.error);
			});
	});

	$('#taplang-bulk-requeue-failed').on('click', function () {
		post('taplang_queue_requeue_failed').done(function (response) {
			if (response.success) { updateCounts(response.data.counts); }
		});
	});

	$('#taplang-bulk-clear').on('click', function () {
		post('taplang_queue_clear_finished').done(function (response) {
			if (response.success) { updateCounts(response.data.counts); }
		});
	});

	function refreshStatus() {
		post('taplang_queue_status').done(function (response) {
			if (response.success) {
				updateCounts(response.data.counts);
				updateUsage(response.data.usageToday, response.data.usageLimit);
			}
		});
	}

	function scheduleStatusRefresh() {
		if (statusTimer) { clearInterval(statusTimer); }
		statusTimer = setInterval(refreshStatus, run.active ? 3000 : 10000);
	}

	$stopBtn.prop('hidden', true);
	scheduleStatusRefresh();
})(jQuery);
