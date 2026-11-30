(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var btn = e.target && e.target.closest ? e.target.closest('button[data-kintlora-confirm]') : null;
		if (!btn) {
			return;
		}
		var msg = btn.getAttribute('data-kintlora-confirm');
		if (msg && !window.confirm(msg)) {
			e.preventDefault();
		}
	});
})();
