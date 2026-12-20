/* global tapLangData, jQuery */
(function ($) {
	'use strict';

	if ( typeof tapLangData === 'undefined' ) { return; }

	/**
	 * Panel renderowany jest przez admin_notices, czyli poza formularzem menu.
	 * Przenosimy go do środka, żeby select z językiem trafił do POST-a.
	 */
	function relocatePanel() {
		var $panel = $('.taplang-menu-panel');
		var $form  = $('#update-nav-menu');

		if (!$panel.length || !$form.length) { return; }

		var $header = $form.find('#nav-menu-header');
		if ($header.length) {
			$header.after($panel);
		} else {
			$form.prepend($panel);
		}
	}

	/** Wypełnia pola pozycji menu bez zapisu — utrwala je dopiero „Zapisz menu”. */
	function fillItemFields(itemId, data) {
		var map = {
			title:       '#edit-menu-item-title-' + itemId,
			description: '#edit-menu-item-description-' + itemId,
			attr_title:  '#edit-menu-item-attr-title-' + itemId,
		};

		Object.keys(map).forEach(function (key) {
			if (data[key]) {
				$(map[key]).val(data[key]).trigger('change');
			}
		});
	}

	function itemHasContent(itemId) {
		return [
			'#edit-menu-item-title-' + itemId,
			'#edit-menu-item-description-' + itemId,
			'#edit-menu-item-attr-title-' + itemId,
		].some(function (selector) {
			return $.trim($(selector).val() || '') !== '';
		});
	}

	/** @param {function(boolean)} [done] wywoływane po zakończeniu (tryb wsadowy) */
	function translateItem($btn, skipConfirm, done) {
		var itemId = $btn.data('item-id');

		if (!skipConfirm && itemHasContent(itemId) && !window.confirm(tapLangData.i18n.confirmOverwrite)) {
			if (done) { done(false); }
			return;
		}

		var originalHtml = $btn.html();
		$btn.prop('disabled', true).text(tapLangData.i18n.translating);

		$.ajax({
			url: tapLangData.ajaxUrl,
			method: 'POST',
			data: {
				action:         'taplang_translate_menu_item',
				nonce:          tapLangData.nonce,
				item_id:        itemId,
				source_item_id: $btn.data('source-item-id') || 0,
				persist:        0,
			},
			success: function (response) {
				$btn.prop('disabled', false).html(originalHtml);

				if (response.success) {
					fillItemFields(itemId, response.data);
				} else if (!done) {
					window.alert((response.data && response.data.message) || tapLangData.i18n.error);
				}

				if (done) { done(!!response.success); }
			},
			error: function () {
				$btn.prop('disabled', false).html(originalHtml);
				if (done) {
					done(false);
				} else {
					window.alert(tapLangData.i18n.error);
				}
			},
		});
	}

	/**
	 * Tłumaczy pozycje po kolei, nie równolegle — dostawca MyMemory ma dzienny
	 * limit i odstęp między żądaniami, a seria równoległych zapytań kończy się
	 * błędami limitu.
	 */
	function translateAllItems($btn) {
		var $items = $('.taplang-translate-item-btn');

		if (!$items.length || !window.confirm(tapLangData.i18n.confirmOverwrite)) { return; }

		var originalHtml = $btn.html();
		var index        = 0;

		function next() {
			if (index >= $items.length) {
				$btn.prop('disabled', false).html(originalHtml);
				return;
			}

			$btn.text(tapLangData.i18n.translating + ' (' + (index + 1) + '/' + $items.length + ')');
			translateItem($items.eq(index), true, function () {
				index++;
				next();
			});
		}

		$btn.prop('disabled', true);
		next();
	}

	$(function () {
		relocatePanel();
	});

	$(document).on('click', '.taplang-translate-item-btn', function () {
		var $btn = $(this);

		if (!$btn.data('item-id')) { return; }

		translateItem($btn, false);
	});

	$(document).on('click', '.taplang-translate-menu-btn', function () {
		translateAllItems($(this));
	});
})(jQuery);
