/* global jQuery, tapLangStrings */
(function ($) {
	'use strict';

	var $app = $('#taplang-strings-app');
	if (!$app.length) { return; }

	var ajaxUrl = $app.data('ajax-url');
	var nonce   = $app.data('nonce');
	var lang    = $app.data('lang');
	var i18n    = (typeof tapLangStrings !== 'undefined' && tapLangStrings.i18n) ? tapLangStrings.i18n : {};

	var BATCH_SIZE = 10;

	var $selectedBtn  = $('#taplang-strings-translate-selected');
	var $stopBtn      = $('#taplang-strings-stop');
	var $progress     = $('.taplang-strings-progress');
	var $progressBar  = $('#taplang-strings-progress-bar');
	var $progressText = $('#taplang-strings-progress-text');
	var $progressPct  = $('#taplang-strings-progress-pct');
	var $progressNote = $('#taplang-strings-progress-note');

	var run = { active: false, stopRequested: false, total: 0, processed: 0, failed: 0 };

	function sprintf(template, values) {
		var i = 0;
		return String(template || '').replace(/%(\d+\$)?d/g, function (match, position) {
			var index = position ? parseInt(position, 10) - 1 : i++;
			return values[index];
		});
	}

	function post(action, data) {
		return $.ajax({
			url: ajaxUrl,
			method: 'POST',
			data: $.extend({ action: action, nonce: nonce, lang: lang }, data || {}),
		});
	}

	function rowFor(hash) {
		return $app.find('tr[data-hash="' + hash + '"]');
	}

	function setRowMessage($row, message) {
		$row.find('.taplang-string-message').text(message ? ' ' + message : '');
	}

	function applyTranslation(hash, text) {
		var $row = rowFor(hash);
		$row.find('.taplang-string-value').val(text);
		setRowMessage($row, '');
	}

	function renderProgress(note) {
		var pct = run.total ? Math.min(100, Math.round((run.processed / run.total) * 100)) : 0;
		$progress.prop('hidden', false);
		$progressBar.css('width', pct + '%');
		$progressPct.text(pct + '%');
		$progressText.text(sprintf(i18n.progress, [run.processed, run.total]));
		$progressNote.text(note || (run.failed ? sprintf(i18n.failedInfo, [run.failed]) : ''));
	}

	// --- Pojedynczy wiersz ---

	$app.on('click', '.taplang-string-translate', function (event) {
		event.preventDefault();

		var $button = $(this);
		var $row    = $button.closest('tr');
		var hash    = $row.data('hash');
		var label   = $button.text();

		$button.prop('disabled', true).text(i18n.translating || '…');
		setRowMessage($row, '');

		post('taplang_translate_string', { hash: hash })
			.done(function (response) {
				if (response && response.success) {
					applyTranslation(hash, response.data.translated);
				} else {
					setRowMessage($row, (response && response.data && response.data.message) || i18n.error);
				}
			})
			.fail(function () {
				setRowMessage($row, i18n.error);
			})
			.always(function () {
				$button.prop('disabled', false).text(label);
			});
	});

	// --- Zaznaczanie ---

	$('#taplang-strings-check-all').on('change', function () {
		$app.find('.taplang-string-check').prop('checked', $(this).prop('checked'));
	});

	// --- Tłumaczenie masowe partiami ---

	function selectedHashes() {
		return $app.find('.taplang-string-check:checked').map(function () {
			return String($(this).val());
		}).get();
	}

	function processBatches(queue) {
		if (run.stopRequested || !queue.length) {
			finish(run.stopRequested ? i18n.stopped : i18n.finished);
			return;
		}

		var batch = queue.splice(0, BATCH_SIZE);

		post('taplang_translate_strings_batch', { hashes: batch })
			.done(function (response) {
				if (!response || !response.success) {
					finish((response && response.data && response.data.message) || i18n.error);
					return;
				}

				$.each(response.data.done || {}, function (hash, text) {
					applyTranslation(hash, text);
				});

				$.each(response.data.failed || {}, function (hash, message) {
					setRowMessage(rowFor(hash), message);
					run.failed++;
				});

				run.processed += batch.length;
				renderProgress();

				processBatches(queue);
			})
			.fail(function () {
				finish(i18n.error);
			});
	}

	function finish(note) {
		run.active = false;
		$stopBtn.prop('hidden', true);
		$selectedBtn.prop('disabled', false);
		renderProgress(note);
	}

	$selectedBtn.on('click', function () {
		if (run.active) { return; }

		var hashes = selectedHashes();
		if (!hashes.length) {
			window.alert(i18n.selectSomething);
			return;
		}

		run = { active: true, stopRequested: false, total: hashes.length, processed: 0, failed: 0 };
		$selectedBtn.prop('disabled', true);
		$stopBtn.prop('hidden', false);
		renderProgress();

		processBatches(hashes.slice());
	});

	$stopBtn.on('click', function () {
		run.stopRequested = true;
		$stopBtn.prop('disabled', true).prop('hidden', true);
	});

	// Wyjście ze strony w trakcie biegu gubi nie tylko postęp, ale i wpisane ręcznie
	// tłumaczenia — one żyją w formularzu do czasu „Zapisz tłumaczenia".
	$(window).on('beforeunload', function () {
		if (run.active) {
			return i18n.leaveWarning;
		}
	});

	// --- Podpowiadanie nazw opcji w polu „Dodaj opcję" ---
	(function optionKeySuggestions() {
		var $input    = $('#taplang-option-key');
		var $datalist = $('#taplang-option-suggestions');
		if (!$input.length || !$datalist.length) { return; }

		var timer   = null;
		var lastRun = '';

		$input.on('input', function () {
			var term = $input.val().replace(/\*+$/, '').trim();

			if (term.length < 2 || term === lastRun) { return; }

			if (timer) { clearTimeout(timer); }
			timer = setTimeout(function () {
				lastRun = term;
				$.post(ajaxUrl, { action: 'taplang_search_options', nonce: nonce, term: term })
					.done(function (response) {
						if (!response || !response.success) { return; }
						$datalist.empty();
						(response.data.names || []).forEach(function (name) {
							$datalist.append($('<option>').attr('value', name));
						});
					});
			}, 250);
		});
	})();
})(jQuery);
