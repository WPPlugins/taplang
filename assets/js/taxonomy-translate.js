/* global tapLangData, jQuery */
(function ($) {
	'use strict';

	if ( typeof tapLangData === 'undefined' ) { return; }

	function translateTerm($btn) {
		var persist = String($btn.data('persist') || '') === '1';
		var fill    = String($btn.data('fill') || '') === '1';

		if (String($btn.data('confirm') || '') === '1' && !window.confirm(tapLangData.i18n.confirmOverwrite)) {
			return;
		}

		var originalHtml = $btn.html();
		$btn.prop('disabled', true).text(tapLangData.i18n.translating);

		$.ajax({
			url: tapLangData.ajaxUrl,
			method: 'POST',
			data: {
				action:   'taplang_translate_term',
				nonce:    tapLangData.nonce,
				term_id:  $btn.data('term-id'),
				taxonomy: $btn.data('taxonomy'),
				persist:  persist ? 1 : 0,
			},
			success: function (response) {
				$btn.prop('disabled', false).html(originalHtml);

				if (!response.success) {
					window.alert((response.data && response.data.message) || tapLangData.i18n.error);
					return;
				}

				if (fill) {
					if (response.data.name) {
						$('#name').val(response.data.name);
					}
					if (response.data.slug) {
						$('#slug').val(response.data.slug);
					}
					if (response.data.description) {
						var $desc = $('#description');
						if (window.tinymce && window.tinymce.get('description')) {
							window.tinymce.get('description').setContent(response.data.description);
						} else {
							$desc.val(response.data.description);
						}
					}

					$btn.attr('title', tapLangData.i18n.translated);
					return;
				}

				// Zapis poszedł do bazy — lista pokazuje jeszcze starą nazwę i slug.
				window.location.reload();
			},
			error: function () {
				window.alert(tapLangData.i18n.error);
				$btn.prop('disabled', false).html(originalHtml);
			},
		});
	}

	$(document).on('click', '.taplang-translate-term-btn', function () {
		var $btn = $(this);

		if (!$btn.data('term-id') || !$btn.data('taxonomy')) { return; }

		translateTerm($btn);
	});
})(jQuery);
