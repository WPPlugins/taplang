/* global jQuery, tapLangOnboarding */
(function ($) {
	'use strict';

	// Toggling language cards in step 2
	$(document).on('change', '.taplang-lang-card input[type="checkbox"]', function () {
		$(this).closest('.taplang-lang-card').toggleClass('is-checked', this.checked);
	});

	// Validation: at least one target language required in step 2
	$('form').on('submit', function () {
		var $checkboxes = $(this).find('input[name="target_languages[]"]');
		if ($checkboxes.length && !$checkboxes.filter(':checked').length) {
			alert(tapLangOnboarding.selectLanguageError);
			return false;
		}
		return true;
	});
})(jQuery);
