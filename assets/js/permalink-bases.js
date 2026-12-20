/* global jQuery, tapLangPermalinkBases */
(function ($) {
	'use strict';

	var $button = $('#taplang-permalink-bases-auto');
	if (!$button.length || typeof tapLangPermalinkBases === 'undefined') { return; }

	var config  = tapLangPermalinkBases;
	var i18n    = config.i18n || {};
	var $status = $('#taplang-permalink-bases-status');
	var $spin   = $button.siblings('.spinner');

	function finish(message) {
		$spin.removeClass('is-active');
		$button.prop('disabled', false);
		$status.text(message);
	}

	// Pola po kolei, po jednym żądaniu — wyniki pojawiają się na bieżąco, a błąd
	// jednego pola nie przerywa reszty. Nic nie jest zapisywane bez „Zapisz zmiany”.
	$button.on('click', function () {
		var $empty = $('.taplang-permalink-base').filter(function () {
			return $.trim($(this).val()) === '';
		});

		if (!$empty.length) {
			$status.text(i18n.nothing || '');
			return;
		}

		var queue  = $empty.toArray();
		var filled = 0;
		var lastError = '';

		$button.prop('disabled', true);
		$spin.addClass('is-active');
		$status.text(i18n.working || '');

		(function next() {
			var input = queue.shift();
			if (!input) {
				var message = String(i18n.done || '').replace('%d', filled);
				finish(lastError ? message + ' ' + lastError : message);
				return;
			}

			var $input = $(input);
			$.post(config.ajaxUrl, {
				action: 'taplang_translate_permalink_base',
				nonce: config.nonce,
				prefix: $input.attr('data-prefix'),
				lang: $input.attr('data-lang')
			}).done(function (response) {
				if (response && response.success && response.data && response.data.value) {
					if ($.trim($input.val()) === '') {
						$input.val(response.data.value);
						filled++;
					}
				} else if (response && response.data && response.data.message) {
					lastError = response.data.message;
				}
			}).fail(function () {
				lastError = i18n.error || '';
			}).always(next);
		})();
	});
})(jQuery);
