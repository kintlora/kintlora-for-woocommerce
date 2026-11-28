(function () {
	'use strict';

	function initPortalForm() {
		var form = document.getElementById('kintlora-return-form');
		if (!form) {
			return;
		}
		var endpoint = form.getAttribute('data-endpoint');
		var feedback = document.getElementById('kl-feedback');

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (feedback) {
				feedback.textContent = form.getAttribute('data-submitting') || 'Submitting...';
			}
			fetch(endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					order_id: form.order_id.value,
					email: form.email.value,
					reason: form.reason.value,
					note: form.note.value
				})
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (d) {
					if (feedback) {
						feedback.textContent = d.message || 'Done.';
					}
				})
				.catch(function () {
					if (feedback) {
						feedback.textContent = form.getAttribute('data-error') || 'Unable to submit request right now.';
					}
				});
		});
	}

	function initEuWithdrawalForm() {
		var startBtn = document.getElementById('kl-eu-start-btn');
		var step1 = document.getElementById('kl-eu-step-1');
		var form = document.getElementById('kl-eu-step-2');
		var msg = document.getElementById('kl-eu-msg');
		if (!startBtn || !form) {
			return;
		}
		var endpoint = form.getAttribute('data-endpoint');

		startBtn.addEventListener('click', function () {
			if (step1) {
				step1.style.display = 'none';
			}
			form.style.display = 'block';
		});

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (msg) {
				msg.textContent = form.getAttribute('data-submitting') || 'Submitting withdrawal declaration...';
			}
			fetch(endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					customer_name: form.customer_name.value,
					order_id: form.order_id.value,
					email: form.email.value,
					confirmed: true
				})
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (d) {
					if (msg) {
						msg.textContent = d.message || 'Done.';
					}
				})
				.catch(function () {
					if (msg) {
						msg.textContent = form.getAttribute('data-error') || 'Unable to submit right now. Please try again.';
					}
				});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			initPortalForm();
			initEuWithdrawalForm();
		});
	} else {
		initPortalForm();
		initEuWithdrawalForm();
	}
})();
