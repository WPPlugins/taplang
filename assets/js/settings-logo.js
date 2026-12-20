/* global jQuery, wp, tapLangLogos */
(function ($) {
	'use strict';

	var $rows = $('.taplang-logo-row');
	if (!$rows.length || !wp || !wp.media) { return; }

	var i18n  = (typeof tapLangLogos !== 'undefined' && tapLangLogos.i18n) ? tapLangLogos.i18n : {};
	var frame = null;

	$rows.on('click', '.taplang-logo-select', function () {
		var $row = $(this).closest('.taplang-logo-row');

		// Jedna ramka na całą stronę — otwieranie osobnej dla każdego wiersza
		// zostawia w pamięci tyle instancji, ile jest języków.
		if (!frame) {
			frame = wp.media({
				title: i18n.selectTitle || '',
				button: { text: i18n.selectButton || '' },
				library: { type: 'image' },
				multiple: false,
			});
		}

		frame.off('select').on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			var url = (attachment.sizes && attachment.sizes.medium)
				? attachment.sizes.medium.url
				: attachment.url;

			$row.find('.taplang-logo-row__input').val(attachment.id);
			$row.find('.taplang-logo-row__preview').attr('src', url).show();
			$row.find('.taplang-logo-row__inherited').hide();
			$row.find('.taplang-logo-clear').prop('disabled', false);
		});

		frame.open();
	});

	$rows.on('click', '.taplang-logo-clear', function () {
		var $row = $(this).closest('.taplang-logo-row');

		$row.find('.taplang-logo-row__input').val('');
		$row.find('.taplang-logo-row__preview').removeAttr('src').hide();
		$row.find('.taplang-logo-row__inherited').show();
		$(this).prop('disabled', true);
	});
})(jQuery);
