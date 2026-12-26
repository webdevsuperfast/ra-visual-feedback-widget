(function () {
	'use strict';

	var authRuleSelect = document.getElementById('ra-visual-feedback-widget-auth-rule');
	var guestParamWrapper = document.getElementById('ra-visual-feedback-widget-guest-url-param-wrapper');

	function updateGuestParamWrapper() {
		if (guestParamWrapper) {
			guestParamWrapper.style.display = authRuleSelect && (authRuleSelect.value === 'guests' || authRuleSelect.value === 'guests_view') ? '' : 'none';
		}
	}

	if (authRuleSelect) {
		authRuleSelect.addEventListener('change', updateGuestParamWrapper);
	}

	updateGuestParamWrapper();

	var providerSelect = document.getElementById('ra-visual-feedback-widget-storage-provider');
	var providerContainer = document.getElementById('ra-visual-feedback-widget-storage-settings');

	function updateStorageGroups() {
		var provider = providerSelect ? providerSelect.value : 'wp_media_library';
		var groups = providerContainer ? providerContainer.querySelectorAll('.ra-visual-feedback-storage-group') : [];
		Array.prototype.forEach.call(groups, function (group) {
			group.classList.toggle('is-active', group.getAttribute('data-provider') === provider);
		});
	}

	if (providerSelect) {
		providerSelect.addEventListener('change', updateStorageGroups);
	}

	updateStorageGroups();
})();
