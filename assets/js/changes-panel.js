/* global tapLangData, jQuery */
(function ($) {
	'use strict';

	if ( typeof tapLangData === 'undefined' ) { return; }

	var $panel = $('.taplang-changes');
	if ( ! $panel.length ) { return; }

	var postId       = $panel.data('post-id');
	var sourcePostId = $panel.data('source-post-id');
	var $modal       = $panel.find('.taplang-modal');

	// Okno na poziomie strony: panel boczny edytora blokowego (WP 7.2) ma własną warstwę
	// i jego nagłówek zakrywał przycisk zamykania. Panel i okno dalej obsługujemy razem.
	$modal.appendTo(document.body);
	$panel = $panel.add($modal);

	function openModal() {
		if ( ! $modal.length ) { return; }
		$modal.prop('hidden', false);
		$('body').addClass('taplang-modal-open');
		$modal.find('.taplang-modal__close').trigger('focus');
	}

	function closeModal() {
		if ( ! $modal.length ) { return; }
		$modal.prop('hidden', true);
		$('body').removeClass('taplang-modal-open');
		$panel.find('.taplang-changes-open').trigger('focus');
	}

	$panel.on('click', '.taplang-changes-open', openModal);
	$panel.on('click', '[data-taplang-close]', closeModal);
	$(document).on('keydown', function (e) {
		if ( e.key === 'Escape' && $modal.length && ! $modal.prop('hidden') ) {
			closeModal();
		}
	});

	var $progress     = $modal.find('.taplang-progress');
	var $progressBar  = $progress.find('.taplang-progress__bar');
	var $progressText = $progress.find('.taplang-progress__text');
	var $progressResult = $progress.find('.taplang-progress__result');
	var $retryBtn     = $modal.find('.taplang-changes-retry');

	function formatCount(template, done, total) {
		return template.replace('%1$d', done).replace('%2$d', total);
	}

	function itemFor(key) {
		return $panel.find('.taplang-changes__item[data-field-key="' + key + '"]');
	}

	function setItemStatus(key, state) {
		var icon = state === 'ok' ? 'yes-alt' : ( state === 'error' ? 'dismiss' : 'clock' );
		itemFor(key).find('.taplang-changes__status')
			.attr('class', 'taplang-changes__status dashicons dashicons-' + icon + ' taplang-changes__status--' + state);
	}

	function translateFields(keys, $btn) {
		if ( ! keys.length ) { return; }

		var total = keys.length;

		$panel.find('.taplang-changes__checkbox').prop('disabled', true);
		$btn.prop('disabled', true);
		$panel.find('.taplang-changes-mark-synced').prop('disabled', true);
		$retryBtn.prop('hidden', true);
		$progressResult.prop('hidden', true).text('');
		keys.forEach(function (key) { setItemStatus(key, 'pending'); });

		$progressBar.attr('max', total).prop('value', 0);
		$progressText.text(formatCount(tapLangData.i18n.translatingCount, 0, total));
		$progress.prop('hidden', false);

		return window.tapLangRunTranslation(keys, {
			chunkSize:      tapLangData.chunkSize,
			restUrl:        tapLangData.restUrl,
			restNonce:      tapLangData.restNonce,
			postId:         postId,
			sourcePostId:   sourcePostId,
			onProgress: function (progress) {
				progress.okKeys.forEach(function (key) { setItemStatus(key, 'ok'); });
				progress.failedKeys.forEach(function (key) { setItemStatus(key, 'error'); });
				$progressBar.prop('value', progress.done);
				$progressText.text(formatCount(tapLangData.i18n.translatingCount, progress.done, total));
			},
		}).then(function (result) {
			if (result.failedKeys.length) {
				console.warn('[TapLang] ' + result.failedKeys.length + ' fields could not be translated.');
			}

			if (result.aborted) {
				$btn.prop('disabled', false);
				$panel.find('.taplang-changes-mark-synced').prop('disabled', false);
				$panel.find('.taplang-changes__checkbox').prop('disabled', false);
				$progressResult.prop('hidden', false)
					.text(formatCount(tapLangData.i18n.partialSaved, result.doneKeys.length, total));
				if (result.remainingKeys.length) {
					$retryBtn.prop('hidden', false).data('remaining-keys', result.remainingKeys);
				}
				return;
			}

			window.location.reload();
		});
	}

	$panel.on('click', '.taplang-changes-translate-selected', function () {
		var fields = $panel.find('.taplang-changes__item').filter(function () {
			return $(this).find('.taplang-changes__checkbox').is(':checked');
		}).map(function () {
			return String($(this).data('field-key'));
		}).get();

		translateFields(fields, $(this));
	});

	$panel.on('click', '.taplang-changes-retry', function () {
		var $btn = $(this);
		var remaining = $btn.data('remaining-keys') || [];
		translateFields(remaining, $panel.find('.taplang-changes-translate-selected'));
	});

	$panel.on('click', '.taplang-sync-template-btn', function () {
		var $btn = $(this);
		$btn.prop('disabled', true);

		$.post(tapLangData.ajaxUrl, {
			action:  'taplang_sync_template',
			nonce:   tapLangData.nonce,
			post_id: postId,
		}).done(function (response) {
			if (response.success) {
				window.location.reload();
			} else {
				alert((response.data && response.data.message) || tapLangData.i18n.error);
				$btn.prop('disabled', false);
			}
		}).fail(function () {
			alert(tapLangData.i18n.error);
			$btn.prop('disabled', false);
		});
	});

	$panel.on('click', '.taplang-changes-mark-synced', function () {
		var $btn = $(this);
		$btn.prop('disabled', true);

		$.post(tapLangData.ajaxUrl, {
			action:  'taplang_mark_synced',
			nonce:   tapLangData.nonce,
			post_id: postId,
		}).done(function (response) {
			if (response.success) {
				window.location.reload();
			} else {
				alert((response.data && response.data.message) || tapLangData.i18n.error);
				$btn.prop('disabled', false);
			}
		}).fail(function () {
			alert(tapLangData.i18n.error);
			$btn.prop('disabled', false);
		});
	});
})(jQuery);
