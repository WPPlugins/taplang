/* global tapLangData, jQuery */
(function ($) {
	'use strict';

	$(document).on('click', '.taplang-translate-title-btn', function () {
		var $btn       = $(this);
		var sourceLang = $btn.data('source-lang');
		var targetLang = $btn.data('target-lang');

		// Classic Editor: #title; Gutenberg: wp.data store
		var text = $('#title').val();
		if ( (!text || !text.trim()) && typeof wp !== 'undefined' && wp.data && wp.data.select('core/editor') ) {
			text = wp.data.select('core/editor').getEditedPostAttribute('title') || '';
		}
		if (!text || !text.trim()) return;

		var origText = $btn.text();
		$btn.prop('disabled', true).text(tapLangData.i18n.translating);

		$.ajax({
			url: tapLangData.restUrl + 'taplang/v1/translate',
			method: 'POST',
			beforeSend: function (xhr) {
				xhr.setRequestHeader('X-WP-Nonce', tapLangData.restNonce);
			},
			contentType: 'application/json',
			data: JSON.stringify({
				text:        text,
				source_lang: sourceLang,
				target_lang: targetLang,
			}),
			success: function (response) {
				$btn.prop('disabled', false).text(origText);
				if (response && response.translated_text) {
					if ($('#title').length) {
						$('#title').val(response.translated_text);
					}
					if (typeof wp !== 'undefined' && wp.data && wp.data.dispatch('core/editor')) {
						var editData = { title: response.translated_text };
						if (wp.url && wp.url.cleanForSlug) {
							editData.slug = wp.url.cleanForSlug(response.translated_text);
						}
						wp.data.dispatch('core/editor').editPost(editData);
					}
				}
			},
			error: function () { $btn.prop('disabled', false).text(origText); },
		});
	});

	function formatCount(template, done, total) {
		return template.replace('%1$d', done).replace('%2$d', total);
	}

	// „Przetłumacz tę stronę" -- zamiast tłumaczyć od razu po kliknięciu, otwiera
	// modal z liczbą pól i ostrzeżeniem o nadpisaniu; tłumaczenie startuje dopiero
	// z przycisku potwierdzenia w modalu (ten sam wzorzec co changes-panel.js).
	// Na poziomie strony — z tego samego powodu co okno zmian w changes-panel.js.
	var $pageModal        = $('.taplang-translate-page-modal').appendTo(document.body);
	var $pageList         = $pageModal.find('.taplang-translate-page__list');
	var $pageCount        = $pageModal.find('.taplang-translate-page__count');
	var $pageConfirmBtn   = $pageModal.find('.taplang-translate-page-confirm');
	var $pageRetryBtn     = $pageModal.find('.taplang-translate-page-retry');
	var $pageProgress     = $pageModal.find('.taplang-progress');
	var $pageProgressBar  = $pageProgress.find('.taplang-progress__bar');
	var $pageProgressText = $pageProgress.find('.taplang-progress__text');
	var $pageProgressResult = $pageProgress.find('.taplang-progress__result');
	var pageModalState    = { postId: null, sourcePostId: null, busy: false };

	function openPageModal() {
		if (!$pageModal.length) { return; }
		$pageModal.prop('hidden', false);
		$('body').addClass('taplang-modal-open');
	}

	function closePageModal() {
		if (!$pageModal.length) { return; }
		$pageModal.prop('hidden', true);
		$('body').removeClass('taplang-modal-open');
	}

	$pageModal.on('click', '[data-taplang-close]', function () {
		if (pageModalState.busy) { return; }
		closePageModal();
	});
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $pageModal.length && !$pageModal.prop('hidden')) {
			closePageModal();
		}
	});

	function pageFieldItem(key, label) {
		var $li    = $('<li>', { 'class': 'taplang-changes__item', 'data-field-key': key });
		var $label = $('<span>', { 'class': 'taplang-changes__label' }).appendTo($li);
		$('<strong>').text(label).appendTo($label);
		$('<span>', { 'class': 'taplang-changes__status', 'aria-hidden': 'true' }).appendTo($label);
		return $li;
	}

	function setPageItemStatus(key, state) {
		var icon = state === 'ok' ? 'yes-alt' : ( state === 'error' ? 'dismiss' : 'clock' );
		$pageList.find('li[data-field-key="' + key + '"] .taplang-changes__status')
			.attr('class', 'taplang-changes__status dashicons dashicons-' + icon + ' taplang-changes__status--' + state);
	}

	function runPageTranslation(keys) {
		if (!keys.length) { return; }

		var total = keys.length;
		pageModalState.busy = true;
		$pageConfirmBtn.prop('disabled', true);
		$pageRetryBtn.prop('hidden', true);
		$pageProgressResult.prop('hidden', true).text('');
		keys.forEach(function (key) { setPageItemStatus(key, 'pending'); });

		$pageProgressBar.attr('max', total).prop('value', 0);
		$pageProgressText.text(formatCount(tapLangData.i18n.translatingCount, 0, total));
		$pageProgress.prop('hidden', false);

		window.tapLangRunTranslation(keys, {
			chunkSize:    tapLangData.chunkSize,
			restUrl:      tapLangData.restUrl,
			restNonce:    tapLangData.restNonce,
			postId:       pageModalState.postId,
			sourcePostId: pageModalState.sourcePostId,
			onProgress: function (progress) {
				progress.okKeys.forEach(function (key) { setPageItemStatus(key, 'ok'); });
				progress.failedKeys.forEach(function (key) { setPageItemStatus(key, 'error'); });
				$pageProgressBar.prop('value', progress.done);
				$pageProgressText.text(formatCount(tapLangData.i18n.translatingCount, progress.done, total));
			},
		}).then(function (result) {
			if (result.failedKeys.length) {
				console.warn('[TapLang] ' + result.failedKeys.length + ' fields could not be translated.');
			}

			if (result.aborted) {
				pageModalState.busy = false;
				$pageConfirmBtn.prop('disabled', false);
				$pageProgressResult.prop('hidden', false)
					.text(formatCount(tapLangData.i18n.partialSaved, result.doneKeys.length, total));
				if (result.remainingKeys.length) {
					$pageRetryBtn.prop('hidden', false).data('remaining-keys', result.remainingKeys);
				}
				return;
			}

			window.location.reload();
		});
	}

	$pageConfirmBtn.on('click', function () {
		var keys = $pageList.find('li').map(function () {
			return String($(this).data('field-key'));
		}).get();

		runPageTranslation(keys);
	});

	$pageRetryBtn.on('click', function () {
		runPageTranslation($(this).data('remaining-keys') || []);
	});

	$(document).on('click', '.taplang-translate-page-btn', function () {
		var $btn         = $(this);
		var postId       = $btn.data('post-id');
		var sourcePostId = $btn.data('source-post-id');

		if (!postId || !sourcePostId || !$pageModal.length) return;

		pageModalState.postId       = postId;
		pageModalState.sourcePostId = sourcePostId;

		$pageList.empty();
		$pageCount.text('');
		$pageProgress.prop('hidden', true);
		$pageProgressResult.prop('hidden', true).text('');
		$pageRetryBtn.prop('hidden', true);
		$pageConfirmBtn.prop('disabled', true);

		openPageModal();

		// Przy prostych bezpośrednich odnośnikach adres REST ma już `?rest_route=`.
		var fieldsUrl = tapLangData.restUrl + 'taplang/v1/translatable-fields/' + sourcePostId;
		fieldsUrl += (fieldsUrl.indexOf('?') === -1 ? '?' : '&') + 'translation_id=' + postId;

		window.fetch(fieldsUrl, {
			method:      'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': tapLangData.restNonce },
		})
		.then(function (res) { return res.json(); })
		.then(function (json) {
			var fields = json.fields || [];

			fields.forEach(function (field) {
				$pageList.append(pageFieldItem(field.key, field.label));
			});
			$pageCount.text(formatCount(tapLangData.i18n.translatePageConfirm, fields.length, fields.length));
			$pageConfirmBtn.prop('disabled', !fields.length);
		})
		.catch(function () {
			closePageModal();
			alert(tapLangData.i18n.error);
		});
	});
})(jQuery);
