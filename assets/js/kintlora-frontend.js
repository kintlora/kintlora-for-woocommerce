(function () {
	'use strict';

	function initPortalForm() {
		var root = document.getElementById('kintlora-portal-root');
		var lookupForm = document.getElementById('kl-lookup-form');
		var returnForm = document.getElementById('kintlora-return-form');
		if (!root || !lookupForm || !returnForm) {
			return;
		}

		var lookupUrl = root.getAttribute('data-lookup-endpoint');
		var submitUrl = root.getAttribute('data-submit-endpoint');
		var acceptUrl = root.getAttribute('data-accept-endpoint');
		var feedback = document.getElementById('kl-feedback');
		var itemsList = document.getElementById('kl-items-list');
		var selectedTotalEl = document.getElementById('kl-selected-total');
		var orderSummaryEl = document.getElementById('kl-order-summary');
		var backBtn = document.getElementById('kl-back-btn');
		var offerBox = document.getElementById('kl-credit-offer-box');
		var offerTitle = document.getElementById('kl-offer-title');
		var offerDesc = document.getElementById('kl-offer-desc');
		var acceptBtn = document.getElementById('kl-accept-credit-btn');
		var declineBtn = document.getElementById('kl-decline-credit-btn');
		var couponBox = document.getElementById('kl-coupon-result-box');
		var couponCodeEl = document.getElementById('kl-coupon-code');
		var couponDescEl = document.getElementById('kl-coupon-desc');

		var currentOrder = null;
		var currentEmail = '';
		var activeOffer = null;

		function updateSelectedTotal() {
			if (!currentOrder || !selectedTotalEl) {
				return;
			}
			var checks = itemsList.querySelectorAll('input[type="checkbox"][data-item-id]');
			var sum = 0;
			var count = 0;
			checks.forEach(function (cb) {
				if (!cb.checked) {
					return;
				}
				var itemId = cb.getAttribute('data-item-id');
				var unit = parseFloat(cb.getAttribute('data-unit-total')) || 0;
				var qtyInput = itemsList.querySelector('input[type="number"][data-qty-for="' + itemId + '"]');
				var qty = qtyInput ? Math.max(1, parseInt(qtyInput.value, 10) || 1) : 1;
				sum += unit * qty;
				count += qty;
			});
			selectedTotalEl.textContent = count > 0
				? 'Selected Return Value: ' + currentOrder.currency + ' ' + sum.toFixed(2)
				: 'Please select at least one item.';
		}

		function renderItems(orderData) {
			itemsList.innerHTML = '';
			(orderData.items || []).forEach(function (item) {
				var row = document.createElement('div');
				row.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid #e5e7eb;border-radius:6px;background:#f9fafb;';

				var left = document.createElement('label');
				left.style.cssText = 'display:flex;align-items:center;gap:8px;cursor:pointer;flex:1;';

				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.checked = true;
				cb.setAttribute('data-item-id', String(item.item_id));
				cb.setAttribute('data-unit-total', String(item.unit_total));
				cb.addEventListener('change', updateSelectedTotal);

				var textWrap = document.createElement('span');
				textWrap.textContent = item.name + ' (' + orderData.currency + ' ' + Number(item.unit_total).toFixed(2) + ' each)';

				left.appendChild(cb);
				left.appendChild(textWrap);
				row.appendChild(left);

				var qtyWrap = document.createElement('span');
				qtyWrap.style.cssText = 'display:inline-flex;align-items:center;gap:6px;font-size:13px;';
				var qtyLabel = document.createElement('span');
				qtyLabel.textContent = 'Qty:';
				var qtyInput = document.createElement('input');
				qtyInput.type = 'number';
				qtyInput.min = '1';
				qtyInput.max = String(item.quantity);
				qtyInput.value = String(item.quantity);
				qtyInput.setAttribute('data-qty-for', String(item.item_id));
				qtyInput.style.cssText = 'width:58px;padding:4px 6px;';
				qtyInput.addEventListener('change', updateSelectedTotal);

				qtyWrap.appendChild(qtyLabel);
				qtyWrap.appendChild(qtyInput);
				row.appendChild(qtyWrap);
				itemsList.appendChild(row);
			});
			updateSelectedTotal();
		}

		lookupForm.addEventListener('submit', function (e) {
			e.preventDefault();
			feedback.textContent = root.getAttribute('data-looking-up') || 'Looking up your order...';
			offerBox.style.display = 'none';
			couponBox.style.display = 'none';

			currentEmail = lookupForm.email.value;

			fetch(lookupUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					order_id: lookupForm.order_id.value,
					email: currentEmail
				})
			})
				.then(function (r) {
					return r.json().then(function (d) {
						return { ok: r.ok, data: d };
					});
				})
				.then(function (res) {
					if (!res.ok) {
						feedback.textContent = (res.data && res.data.message) || 'Order not found.';
						return;
					}
					currentOrder = res.data;
					feedback.textContent = '';
					orderSummaryEl.textContent = 'Order #' + currentOrder.order_id + ' · ' + currentOrder.currency + ' ' + Number(currentOrder.order_total).toFixed(2);
					renderItems(currentOrder);
					lookupForm.style.display = 'none';
					returnForm.style.display = 'block';
				})
				.catch(function () {
					feedback.textContent = root.getAttribute('data-error') || 'Unable to process request right now.';
				});
		});

		if (backBtn) {
			backBtn.addEventListener('click', function () {
				returnForm.style.display = 'none';
				lookupForm.style.display = 'block';
				feedback.textContent = '';
			});
		}

		returnForm.addEventListener('submit', function (e) {
			e.preventDefault();
			if (!currentOrder) {
				return;
			}

			var selectedItems = [];
			var checks = itemsList.querySelectorAll('input[type="checkbox"][data-item-id]');
			checks.forEach(function (cb) {
				if (!cb.checked) {
					return;
				}
				var itemId = parseInt(cb.getAttribute('data-item-id'), 10);
				var qtyInput = itemsList.querySelector('input[type="number"][data-qty-for="' + itemId + '"]');
				var qty = qtyInput ? Math.max(1, parseInt(qtyInput.value, 10) || 1) : 1;
				selectedItems.push({ item_id: itemId, qty: qty });
			});

			if (selectedItems.length === 0) {
				feedback.textContent = 'Please select at least one item to return.';
				return;
			}

			feedback.textContent = root.getAttribute('data-submitting') || 'Submitting return request...';

			fetch(submitUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					order_id: currentOrder.order_id,
					email: currentEmail,
					reason: returnForm.reason.value,
					note: returnForm.note.value,
					items: selectedItems
				})
			})
				.then(function (r) {
					return r.json().then(function (d) {
						return { ok: r.ok, data: d };
					});
				})
				.then(function (res) {
					if (!res.ok) {
						feedback.textContent = (res.data && res.data.message) || 'Unable to submit request.';
						return;
					}
					returnForm.style.display = 'none';
					feedback.textContent = res.data.message || 'Return request submitted.';

					if (res.data.credit_offer && res.data.credit_offer.accept_token) {
						activeOffer = res.data.credit_offer;
						offerTitle.textContent = 'Skip the wait! Get ' + activeOffer.currency + ' ' + Number(activeOffer.credit_amount).toFixed(2) + ' instant store credit (+' + activeOffer.bonus_pct + '% bonus)';
						offerDesc.textContent = 'Accept now to receive a single-use store credit coupon immediately — no waiting for manual review.';
						acceptBtn.textContent = 'Accept ' + activeOffer.currency + ' ' + Number(activeOffer.credit_amount).toFixed(2) + ' Store Credit Now';
						offerBox.style.display = 'block';
					}
				})
				.catch(function () {
					feedback.textContent = root.getAttribute('data-error') || 'Unable to submit request right now.';
				});
		});

		if (acceptBtn) {
			acceptBtn.addEventListener('click', function () {
				if (!activeOffer) {
					return;
				}
				acceptBtn.disabled = true;
				feedback.textContent = root.getAttribute('data-issuing') || 'Issuing your instant store credit coupon...';

				fetch(acceptUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({
						return_id: activeOffer.return_id,
						email: currentEmail,
						accept_token: activeOffer.accept_token
					})
				})
					.then(function (r) {
						return r.json().then(function (d) {
							return { ok: r.ok, data: d };
						});
					})
					.then(function (res) {
						if (!res.ok) {
							acceptBtn.disabled = false;
							feedback.textContent = (res.data && res.data.message) || 'Unable to issue credit right now.';
							return;
						}
						offerBox.style.display = 'none';
						feedback.textContent = '';
						couponCodeEl.textContent = res.data.coupon_code;
						couponDescEl.textContent = res.data.message;
						couponBox.style.display = 'block';
					})
					.catch(function () {
						acceptBtn.disabled = false;
						feedback.textContent = root.getAttribute('data-error') || 'Unable to issue credit right now.';
					});
			});
		}

		if (declineBtn) {
			declineBtn.addEventListener('click', function () {
				offerBox.style.display = 'none';
				feedback.textContent = 'Your return request remains queued for standard merchant review.';
			});
		}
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
