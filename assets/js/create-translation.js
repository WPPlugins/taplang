/* global tapLangCreate, jQuery */
/**
 * Modal „Utwórz tłumaczenie” dla każdego przycisku `.taplang-create-btn`:
 * wpisy, termy i menu. Wybór „przetłumacz” albo „sama kopia” zapada w modalu,
 * a nie w ustawieniach. Wpis tłumaczy się po utworzeniu paczkami pól
 * (window.tapLangRunTranslation), żeby długa strona nie wpadła w limit
 * czasu jednego żądania i żeby zerwane połączenie nie gubiło całej pracy.
 */
(function ($) {
	'use strict';

	if (typeof tapLangCreate === 'undefined') { return; }

	var $modal = $('.taplang-create-modal');
	if (!$modal.length) { return; }

	var i18n          = tapLangCreate.i18n;
	var $title        = $modal.find('#taplang-create-modal-title');
	var $intro        = $modal.find('.taplang-create-modal__intro');
	var $translateBtn = $modal.find('.taplang-create-modal__translate');
	var $copyBtn      = $modal.find('.taplang-create-modal__copy');
	var $retryBtn     = $modal.find('.taplang-create-modal__retry');
	var $progress     = $modal.find('.taplang-progress');
	var $bar          = $progress.find('.taplang-progress__bar');
	var $text         = $progress.find('.taplang-progress__text');
	var $result       = $progress.find('.taplang-progress__result');

	// created = obiekt już powstał — zamknięcie modala musi odświeżyć stronę.
	var state = { data: null, busy: false, created: null };

	function format(template, a, b) {
		return template.replace('%s', a).replace('%1$d', a).replace('%2$d', b);
	}

	function open(data) {
		state = { data: data, busy: false, created: null };

		var canTranslate = tapLangCreate.canTranslate && data.targetLang !== tapLangCreate.defaultLang;

		$title.text(format(i18n.title, data.langName || data.targetLang.toUpperCase()));
		$intro.prop('hidden', false);
		$translateBtn.prop('hidden', false).prop('disabled', !canTranslate);
		$copyBtn.prop('hidden', false).prop('disabled', false);
		$retryBtn.prop('hidden', true);
		$progress.prop('hidden', true);
		$result.prop('hidden', true).text('');

		$modal.prop('hidden', false);
		$('body').addClass('taplang-modal-open');
		( canTranslate ? $translateBtn : $copyBtn ).trigger('focus');
	}

	function close() {
		if (state.busy) { return; }

		$modal.prop('hidden', true);
		$('body').removeClass('taplang-modal-open');

		if (state.created) {
			window.location.reload();
		}
	}

	function setBusy(busy, message) {
		state.busy = busy;
		$translateBtn.prop('disabled', busy);
		$copyBtn.prop('disabled', busy);
		$retryBtn.prop('disabled', busy);

		if (message) {
			$intro.prop('hidden', true);
			$progress.prop('hidden', false);
			$bar.removeAttr('value');
			$text.text(message);
		}
	}

	function fail(message) {
		setBusy(false);
		$progress.prop('hidden', true);
		$intro.prop('hidden', false);
		window.alert(message || i18n.error);
	}

	function finish(editUrl) {
		state.busy = false;
		if (state.data.redirect && editUrl) {
			window.location.href = editUrl;
		} else {
			window.location.reload();
		}
	}

	function ajax(payload) {
		payload.nonce = tapLangCreate.nonce;

		return $.ajax({ url: tapLangCreate.ajaxUrl, method: 'POST', data: payload }).then(function (response) {
			if (!response || !response.success) {
				return $.Deferred().reject((response && response.data && response.data.message) || i18n.error);
			}
			return response.data;
		}, function () {
			return $.Deferred().reject(i18n.error);
		});
	}

	function translatePostFields(keys) {
		var created = state.created;
		var total   = keys.length;

		if (!total) {
			finish(created.editUrl);
			return;
		}

		setBusy(true);
		$retryBtn.prop('hidden', true);
		$result.prop('hidden', true).text('');
		$bar.attr('max', total).prop('value', 0);
		$text.text(format(i18n.translatingCount, 0, total));

		window.tapLangRunTranslation(keys, {
			chunkSize:    tapLangCreate.chunkSize,
			restUrl:      tapLangCreate.restUrl,
			restNonce:    tapLangCreate.restNonce,
			postId:       created.id,
			sourcePostId: created.sourceId,
			onProgress: function (progress) {
				$bar.prop('value', progress.done);
				$text.text(format(i18n.translatingCount, progress.done, total));
			},
		}).then(function (result) {
			if (result.aborted) {
				setBusy(false);
				$translateBtn.prop('hidden', true);
				$copyBtn.prop('hidden', true);
				$result.prop('hidden', false).text(format(i18n.partialSaved, result.doneKeys.length, total));
				if (result.remainingKeys.length) {
					$retryBtn.prop('hidden', false).data('remaining-keys', result.remainingKeys);
				}
				return;
			}

			finish(created.editUrl);
		});
	}

	function createPost(translate) {
		var data = state.data;

		ajax({
			action:          'taplang_clone_post',
			post_id:         data.id,
			target_lang:     data.targetLang,
			auto_translate:  0,
			translate_terms: translate ? 1 : 0,
		}).then(function (res) {
			state.created = { id: res.post_id, sourceId: res.source_id, editUrl: res.edit_url };

			if (!translate) {
				finish(res.edit_url);
				return;
			}

			window.fetch(tapLangCreate.restUrl + 'taplang/v1/translatable-fields/' + res.source_id, {
				method:      'GET',
				credentials: 'same-origin',
				headers:     { 'X-WP-Nonce': tapLangCreate.restNonce },
			})
				.then(function (r) { return r.json(); })
				.then(function (json) {
					translatePostFields((json.fields || []).map(function (field) { return String(field.key); }));
				})
				.catch(function () { fail(i18n.error); });
		}, fail);
	}

	function createOther(translate) {
		var data    = state.data;
		var payload = data.kind === 'menu'
			? { action: 'taplang_clone_menu', menu_id: data.id }
			: { action: 'taplang_clone_term', term_id: data.id, taxonomy: data.taxonomy };

		payload.target_lang    = data.targetLang;
		payload.auto_translate = translate ? 1 : 0;

		ajax(payload).then(function (res) {
			state.created = { editUrl: res.edit_url };
			finish(res.edit_url);
		}, fail);
	}

	function create(translate) {
		if (state.busy || !state.data) { return; }

		setBusy(true, translate ? i18n.creatingTranslating : i18n.creating);

		if (state.data.kind === 'post') {
			createPost(translate);
		} else {
			createOther(translate);
		}
	}

	$(document).on('click', '.taplang-create-btn', function (e) {
		e.preventDefault();

		var $btn = $(this);
		var data = {
			kind:       String($btn.data('kind') || ''),
			id:         parseInt($btn.data('object-id'), 10) || 0,
			taxonomy:   String($btn.data('taxonomy') || ''),
			targetLang: String($btn.data('target-lang') || ''),
			langName:   String($btn.data('lang-name') || ''),
			redirect:   String($btn.data('redirect') || '') === '1',
		};

		if (!data.kind || !data.id || !data.targetLang) { return; }

		open(data);
	});

	$translateBtn.on('click', function () { create(true); });
	$copyBtn.on('click', function () { create(false); });
	$retryBtn.on('click', function () {
		translatePostFields($(this).data('remaining-keys') || []);
	});

	$modal.on('click', '[data-taplang-close]', close);
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && !$modal.prop('hidden')) {
			close();
		}
	});
})(jQuery);
