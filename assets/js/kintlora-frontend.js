(function () {
	'use strict';

	function getHoneypotValue(formEl) {
		if (!formEl) {
			return '';
		}
		var hp = formEl.querySelector('input[name="kl_website"]');
		return hp ? String(hp.value || '') : '';
	}

	function getTurnstileToken(formEl) {
		if (!formEl) {
			return '';
		}
		var input = formEl.querySelector('input[name="cf-turnstile-response"]');
		return input ? String(input.value || '') : '';
	}

	function resetTurnstileIfAvailable() {
		if (window.turnstile && typeof window.turnstile.reset === 'function') {
			try {
				window.turnstile.reset();
			} catch (err) {
				// Ignore widget reset errors.
			}
		}
	}

	function initPortalForm() {
		var root = document.getElementById('kintlora-portal-root');
		var lookupForm = document.getElementById('kl-lookup-form');
		var orderPanel = document.getElementById('kl-order-panel');
		var returnForm = document.getElementById('kintlora-return-form');
		if (!root || !lookupForm || !returnForm || !orderPanel) {
			return;
		}

		var lookupUrl = root.getAttribute('data-lookup-endpoint');
		var submitUrl = root.getAttribute('data-submit-endpoint');
		var acceptUrl = root.getAttribute('data-accept-endpoint');
		var feedback = document.getElementById('kl-feedback');
		var itemsList = document.getElementById('kl-items-list');
		var selectedTotalEl = document.getElementById('kl-selected-total');
		var orderSummaryEl = document.getElementById('kl-order-summary');
		var statusBadgeEl = document.getElementById('kl-order-status-badge');
		var orderMetaEl = document.getElementById('kl-order-meta');
		var trackingListEl = document.getElementById('kl-tracking-list');
		var existingReturnBox = document.getElementById('kl-existing-return-box');
		var ineligibleBox = document.getElementById('kl-ineligible-box');
		var ineligibleText = document.getElementById('kl-ineligible-text');
		var backBtn = document.getElementById('kl-back-btn');
		var backIneligibleBtn = document.getElementById('kl-back-ineligible-btn');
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

		function resetToLookup() {
			orderPanel.style.display = 'none';
			returnForm.style.display = 'none';
			ineligibleBox.style.display = 'none';
			existingReturnBox.style.display = 'none';
			offerBox.style.display = 'none';
			couponBox.style.display = 'none';
			lookupForm.style.display = 'block';
			feedback.textContent = '';
		}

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
			if (count <= 0) {
				selectedTotalEl.textContent = 'Please select at least one item.';
				return;
			}

			var text = 'Selected Return Value: ' + currentOrder.currency + ' ' + sum.toFixed(2);
			var feeType = currentOrder.restocking_fee_type || 'none';
			var feeVal = parseFloat(currentOrder.restocking_fee_value) || 0;
			var fee = 0;
			if (feeType === 'percent' && feeVal > 0) {
				fee = Math.min(sum, +(sum * (Math.min(50, feeVal) / 100)).toFixed(2));
			} else if (feeType === 'fixed' && feeVal > 0) {
				fee = Math.min(sum, +feeVal.toFixed(2));
			}
			if (fee > 0) {
				var netCash = Math.max(0, sum - fee);
				var bonusPct = parseInt(currentOrder.credit_bonus_pct, 10) || 0;
				var creditVal = +(sum * (1 + bonusPct / 100)).toFixed(2);
				text += ' · Est. Cash Refund after fee: ' + currentOrder.currency + ' ' + netCash.toFixed(2)
					+ ' (or ' + currentOrder.currency + ' ' + creditVal.toFixed(2) + ' in 0-fee Store Credit)';
			}
			selectedTotalEl.textContent = text;
		}

		function renderWismo(orderData) {
			orderSummaryEl.textContent = 'Order #' + orderData.order_id + ' · ' + orderData.currency + ' ' + Number(orderData.order_total).toFixed(2);
			if (statusBadgeEl) {
				statusBadgeEl.textContent = orderData.order_status_label || orderData.order_status || 'Active';
			}

			var metaParts = [];
			if (orderData.order_date) {
				metaParts.push('Placed: ' + orderData.order_date);
			}
			if (orderData.shipping_destination) {
				metaParts.push('Destination: ' + orderData.shipping_destination);
			}
			if (orderMetaEl) {
				orderMetaEl.textContent = metaParts.join(' · ');
			}

			if (trackingListEl) {
				trackingListEl.innerHTML = '';
				var tracks = orderData.tracking_items || [];
				if (tracks.length === 0) {
					var emptyNote = document.createElement('div');
					emptyNote.style.cssText = 'font-size:13px;color:#4b5563;';
					emptyNote.textContent = (orderData.order_status === 'processing' || orderData.order_status === 'on-hold')
						? 'Your order is currently being prepared for shipment. Tracking details will appear here once dispatched.'
						: 'No carrier tracking number is attached to this order yet.';
					trackingListEl.appendChild(emptyNote);
				} else {
					tracks.forEach(function (t) {
						var line = document.createElement('div');
						line.style.cssText = 'display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;padding:8px 10px;border-radius:6px;background:#ffffff;border:1px solid #e5e7eb;font-size:13px;';

						var left = document.createElement('span');
						var prov = document.createElement('strong');
						prov.textContent = (t.provider || 'Carrier') + ': ';
						var code = document.createElement('code');
						code.textContent = t.tracking_number;
						left.appendChild(prov);
						left.appendChild(code);
						if (t.date_shipped) {
							var dt = document.createElement('span');
							dt.style.cssText = 'color:#6b7280;margin-left:6px;font-size:12px;';
							dt.textContent = '(Shipped ' + t.date_shipped + ')';
							left.appendChild(dt);
						}
						line.appendChild(left);

						if (t.tracking_url) {
							var link = document.createElement('a');
							link.href = t.tracking_url;
							link.target = '_blank';
							link.rel = 'noopener noreferrer';
							link.textContent = 'Track Package ↗';
							link.style.cssText = 'color:#047857;font-weight:600;text-decoration:underline;';
							line.appendChild(link);
						}

						trackingListEl.appendChild(line);
					});
				}
			}

			if (orderData.existing_return && existingReturnBox) {
				var er = orderData.existing_return;
				var summary = 'Return Request #' + er.id + ' — Status: ' + (er.status_label || er.status);
				if (er.return_amount) {
					summary += ' (' + orderData.currency + ' ' + Number(er.return_amount).toFixed(2) + ')';
				}
				if (er.refund_id) {
					summary += ' · WooCommerce Refund #' + er.refund_id;
				}
				existingReturnBox.textContent = summary;
				existingReturnBox.style.display = 'block';
			} else if (existingReturnBox) {
				existingReturnBox.style.display = 'none';
			}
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
					email: currentEmail,
					kl_website: getHoneypotValue(lookupForm),
					turnstile_token: getTurnstileToken(lookupForm)
				})
			})
				.then(function (r) {
					return r.json().then(function (d) {
						return { ok: r.ok, data: d };
					});
				})
				.then(function (res) {
					if (!res.ok) {
						resetTurnstileIfAvailable();
						feedback.textContent = (res.data && res.data.message) || 'Order not found.';
						return;
					}
					currentOrder = res.data;
					feedback.textContent = '';
					renderWismo(currentOrder);
					lookupForm.style.display = 'none';
					orderPanel.style.display = 'block';

					if (currentOrder.can_request_return && (currentOrder.items || []).length > 0) {
						ineligibleBox.style.display = 'none';
						renderItems(currentOrder);
						returnForm.style.display = 'block';
					} else {
						returnForm.style.display = 'none';
						ineligibleText.textContent = currentOrder.return_ineligible_reason || 'This order is not currently eligible for a new return request.';
						ineligibleBox.style.display = 'block';
					}
				})
				.catch(function () {
					feedback.textContent = root.getAttribute('data-error') || 'Unable to process request right now.';
				});
		});

		if (backBtn) {
			backBtn.addEventListener('click', resetToLookup);
		}
		if (backIneligibleBtn) {
			backIneligibleBtn.addEventListener('click', resetToLookup);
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
					items: selectedItems,
					kl_website: getHoneypotValue(returnForm)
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
		var root = document.getElementById('kintlora-eu-root');
		var startBtn = document.getElementById('kl-eu-start-btn');
		var step1 = document.getElementById('kl-eu-step-1');
		var lookupForm = document.getElementById('kl-eu-lookup-form');
		var confirmForm = document.getElementById('kl-eu-confirm-form');
		var itemsList = document.getElementById('kl-eu-items-list');
		var summaryEl = document.getElementById('kl-eu-summary');
		var selectedTotalEl = document.getElementById('kl-eu-selected-total');
		var backBtn = document.getElementById('kl-eu-back-btn');
		var receiptBox = document.getElementById('kl-eu-receipt-box');
		var msg = document.getElementById('kl-eu-msg');
		if (!root || !startBtn || !lookupForm || !confirmForm) {
			return;
		}

		var lookupUrl = root.getAttribute('data-lookup-endpoint');
		var submitUrl = root.getAttribute('data-submit-endpoint');
		var currentOrder = null;
		var currentCustomerName = '';
		var currentEmail = '';

		function updateEuTotal() {
			if (!currentOrder || !selectedTotalEl) {
				return;
			}
			var checks = itemsList.querySelectorAll('input[type="checkbox"][data-eu-item-id]');
			var sum = 0;
			var count = 0;
			checks.forEach(function (cb) {
				if (!cb.checked || cb.disabled) {
					return;
				}
				var itemId = cb.getAttribute('data-eu-item-id');
				var unit = parseFloat(cb.getAttribute('data-unit-total')) || 0;
				var qtyInput = itemsList.querySelector('input[type="number"][data-eu-qty-for="' + itemId + '"]');
				var qty = qtyInput ? Math.max(1, parseInt(qtyInput.value, 10) || 1) : 1;
				sum += unit * qty;
				count += qty;
			});
			selectedTotalEl.textContent = count > 0
				? 'Selected Withdrawal Value: ' + currentOrder.currency + ' ' + sum.toFixed(2)
				: 'Please select at least one eligible item to withdraw.';
		}

		function renderEuItems(orderData) {
			itemsList.innerHTML = '';
			(orderData.items || []).forEach(function (item) {
				var row = document.createElement('div');
				row.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid #e5e7eb;border-radius:6px;background:' + (item.eligible ? '#f9fafb' : '#fef2f2') + ';';

				var left = document.createElement('label');
				left.style.cssText = 'display:flex;align-items:center;gap:8px;flex:1;' + (item.eligible ? 'cursor:pointer;' : 'opacity:0.75;');

				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.checked = Boolean(item.eligible);
				cb.disabled = !item.eligible;
				cb.setAttribute('data-eu-item-id', String(item.item_id));
				cb.setAttribute('data-unit-total', String(item.unit_total));
				cb.addEventListener('change', updateEuTotal);

				var textWrap = document.createElement('span');
				textWrap.textContent = item.name + ' (' + orderData.currency + ' ' + Number(item.unit_total).toFixed(2) + ' each)';
				if (!item.eligible && item.exempt_reason) {
					var note = document.createElement('div');
					note.style.cssText = 'font-size:12px;color:#991b1b;margin-top:2px;';
					note.textContent = item.exempt_reason;
					textWrap.appendChild(note);
				}

				left.appendChild(cb);
				left.appendChild(textWrap);
				row.appendChild(left);

				if (item.eligible) {
					var qtyWrap = document.createElement('span');
					qtyWrap.style.cssText = 'display:inline-flex;align-items:center;gap:6px;font-size:13px;';
					var qtyLabel = document.createElement('span');
					qtyLabel.textContent = 'Qty:';
					var qtyInput = document.createElement('input');
					qtyInput.type = 'number';
					qtyInput.min = '1';
					qtyInput.max = String(item.quantity);
					qtyInput.value = String(item.quantity);
					qtyInput.setAttribute('data-eu-qty-for', String(item.item_id));
					qtyInput.style.cssText = 'width:58px;padding:4px 6px;';
					qtyInput.addEventListener('change', updateEuTotal);
					qtyWrap.appendChild(qtyLabel);
					qtyWrap.appendChild(qtyInput);
					row.appendChild(qtyWrap);
				}

				itemsList.appendChild(row);
			});
			updateEuTotal();
		}

		startBtn.addEventListener('click', function () {
			if (step1) {
				step1.style.display = 'none';
			}
			lookupForm.style.display = 'block';
		});

		if (backBtn) {
			backBtn.addEventListener('click', function () {
				confirmForm.style.display = 'none';
				lookupForm.style.display = 'block';
				if (msg) {
					msg.textContent = '';
				}
			});
		}

		lookupForm.addEventListener('submit', function (e) {
			e.preventDefault();
			if (msg) {
				msg.textContent = root.getAttribute('data-looking-up') || 'Checking order eligibility...';
			}
			if (receiptBox) {
				receiptBox.style.display = 'none';
			}

			currentCustomerName = lookupForm.customer_name.value;
			currentEmail = lookupForm.email.value;

			fetch(lookupUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					customer_name: currentCustomerName,
					order_id: lookupForm.order_id.value,
					email: currentEmail,
					kl_website: getHoneypotValue(lookupForm),
					turnstile_token: getTurnstileToken(lookupForm)
				})
			})
				.then(function (r) {
					return r.json().then(function (d) {
						return { ok: r.ok, data: d };
					});
				})
				.then(function (res) {
					if (!res.ok) {
						resetTurnstileIfAvailable();
						if (msg) {
							msg.textContent = (res.data && res.data.message) || 'Order could not be verified.';
						}
						return;
					}
					currentOrder = res.data;
					if (msg) {
						msg.textContent = '';
					}
					if (summaryEl) {
						summaryEl.textContent = 'Order #' + currentOrder.order_id + ' · ' + currentOrder.currency + ' ' + Number(currentOrder.order_total).toFixed(2) + ' (' + currentOrder.days_since + ' day(s) since order)';
					}
					renderEuItems(currentOrder);
					lookupForm.style.display = 'none';
					confirmForm.style.display = 'block';
				})
				.catch(function () {
					if (msg) {
						msg.textContent = root.getAttribute('data-error') || 'Unable to submit right now. Please try again.';
					}
				});
		});

		confirmForm.addEventListener('submit', function (e) {
			e.preventDefault();
			if (!currentOrder) {
				return;
			}

			var selectedItems = [];
			var checks = itemsList.querySelectorAll('input[type="checkbox"][data-eu-item-id]');
			checks.forEach(function (cb) {
				if (!cb.checked || cb.disabled) {
					return;
				}
				var itemId = parseInt(cb.getAttribute('data-eu-item-id'), 10);
				var qtyInput = itemsList.querySelector('input[type="number"][data-eu-qty-for="' + itemId + '"]');
				var qty = qtyInput ? Math.max(1, parseInt(qtyInput.value, 10) || 1) : 1;
				selectedItems.push({ item_id: itemId, qty: qty });
			});

			if (selectedItems.length === 0) {
				if (msg) {
					msg.textContent = 'Please select at least one eligible item to withdraw.';
				}
				return;
			}

			if (msg) {
				msg.textContent = root.getAttribute('data-submitting') || 'Confirming withdrawal declaration...';
			}

			fetch(submitUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					customer_name: currentCustomerName,
					order_id: currentOrder.order_id,
					email: currentEmail,
					items: selectedItems,
					confirmed: true,
					kl_website: getHoneypotValue(confirmForm)
				})
			})
				.then(function (r) {
					return r.json().then(function (d) {
						return { ok: r.ok, data: d };
					});
				})
				.then(function (res) {
					if (!res.ok) {
						if (msg) {
							msg.textContent = (res.data && res.data.message) || 'Unable to submit withdrawal.';
						}
						return;
					}
					confirmForm.style.display = 'none';
					if (msg) {
						msg.textContent = '';
					}
					if (receiptBox) {
						var d = res.data;
						receiptBox.textContent = (d.message || 'Withdrawal confirmed.')
							+ ' Reference #' + d.reference_id
							+ ' · Received: ' + d.declared_at
							+ (d.audit_hash ? ' · SHA-256: ' + String(d.audit_hash).slice(0, 16) : '');
						receiptBox.style.display = 'block';
					}
				})
				.catch(function () {
					if (msg) {
						msg.textContent = root.getAttribute('data-error') || 'Unable to submit right now. Please try again.';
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
