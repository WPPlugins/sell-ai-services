/* Sell.AI Assistant for Services — admin. */
(function () {
	'use strict';
	var cfg = window.sellaiSvcAdmin || {};
	var t = cfg.i18n || {};

	var btn = document.getElementById('sellai-svc-test-key');
	if (btn) {
		btn.addEventListener('click', function () {
			var out = document.getElementById('sellai-svc-test-result');
			var field = document.getElementById('sellai-svc-openai_api_key');
			var body = new FormData();
			body.append('action', 'sellai_svc_test_key');
			body.append('nonce', cfg.nonce);
			body.append('key', field ? field.value : '');
			out.className = 'sellai-svc-test-result';
			out.textContent = t.testing;
			btn.disabled = true;
			fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (j && j.success) {
						out.classList.add('is-ok');
						out.textContent = t.ok;
					} else {
						out.classList.add('is-fail');
						out.textContent = t.fail + ' ' + ((j && j.data && j.data.message) || '');
					}
				})
				.catch(function () { out.classList.add('is-fail'); out.textContent = t.fail; })
				.then(function () { btn.disabled = false; });
		});
	}

	document.querySelectorAll('#sellai-svc-conversations, .sellai-svc-delete-form').forEach(function (form) {
		form.addEventListener('submit', function (e) {
			var sel = form.querySelector('select[name="action"]');
			var sel2 = form.querySelector('select[name="action2"]');
			var bulk = (sel && sel.value === 'delete') || (sel2 && sel2.value === 'delete');
			if ((form.classList.contains('sellai-svc-delete-form') || bulk) && !window.confirm(form.getAttribute('data-confirm') || t.confirm)) {
				e.preventDefault();
			}
		});
	});
})();

/* Services table: add, remove, reorder rows. */
(function () {
	'use strict';
	var body = document.getElementById('sellai-svc-service-rows');
	var tpl = document.getElementById('sellai-svc-service-template');
	var add = document.getElementById('sellai-svc-add-service');
	if (!body || !tpl || !add) { return; }
	var next = body.children.length;
	add.addEventListener('click', function () {
		var html = tpl.innerHTML.replace(/__i__/g, 'n' + (next++));
		body.insertAdjacentHTML('beforeend', html);
		var row = body.lastElementChild;
		var first = row && row.querySelector('input[type="text"]');
		if (first) { first.focus(); }
	});
	body.addEventListener('click', function (e) {
		var btn = e.target.closest('button');
		if (!btn) { return; }
		var row = btn.closest('tr');
		if (btn.classList.contains('sellai-svc-remove')) {
			if (body.children.length > 1) {
				row.remove();
			} else {
				row.querySelectorAll('input[type="text"], input[type="url"], textarea').forEach(function (f) { f.value = ''; });
			}
		} else if (btn.classList.contains('sellai-svc-move')) {
			if (btn.dataset.dir === 'up' && row.previousElementSibling) {
				body.insertBefore(row, row.previousElementSibling);
			} else if (btn.dataset.dir === 'down' && row.nextElementSibling) {
				body.insertBefore(row.nextElementSibling, row);
			}
			btn.focus();
		}
	});
})();

/* Select all / Deselect all. */
document.addEventListener('click', function (e) {
	var btn = e.target.closest('[data-sellai-svc-check]');
	if (!btn) { return; }
	var scope = btn.closest(btn.getAttribute('data-scope') || 'form') || document;
	var on = btn.getAttribute('data-sellai-svc-check') === 'all';
	scope.querySelectorAll('input[type="checkbox"]').forEach(function (c) {
		if (!c.disabled && c.offsetParent !== null) { c.checked = on; c.dispatchEvent(new Event('change', { bubbles: true })); }
	});
});
