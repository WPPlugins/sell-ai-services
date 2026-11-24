/* Sell.AI Assistant for Services — chat widget. No dependencies. */
(function () {
	'use strict';

	var cfg = window.sellaiSvc;
	if (!cfg || document.getElementById('sellai-svc-root')) {
		return;
	}
	var t = cfg.i18n || {};
	var busy = false;
	var mobile = window.matchMedia ? window.matchMedia('(max-width: 600px)') : { matches: false };
	var historyLoaded = false;
	var STORE_OPEN = 'sellaiSvcOpen';
	var STORE_OFFER = 'sellaiSvcOffer'; // The assistant offered the contact form in this conversation.
	var STORE_SENT = 'sellaiSvcSent';   // The visitor sent an enquiry in this conversation.

	function store(key, val) {
		try {
			if (val === undefined) { return window.sessionStorage.getItem(key); }
			if (val === null) { window.sessionStorage.removeItem(key); } else { window.sessionStorage.setItem(key, val); }
		} catch (e) { /* storage blocked */ }
		return null;
	}

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined) { n.textContent = text; }
		return n;
	}

	// ── Markdown subset: **bold**, [label](https://...), "- " lists, line breaks. ──
	function escHtml(s) {
		return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}
	function inline(s) {
		var keep = [];
		s = s.replace(/\\([\\\[\]*_#`])/g, function (m, c) { keep.push(c); return '\u0000' + (keep.length - 1) + '\u0000'; });
		s = escHtml(s);
		s = s.replace(/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s)]{1,500})\)/g, function (m, label, url) {
			return '<a href="' + url + '" target="_blank" rel="noopener nofollow">' + label + '</a>';
		});
		s = s.replace(/\*\*([^*\n]{1,300})\*\*/g, '<strong>$1</strong>');
		return s.replace(/\u0000(\d+)\u0000/g, function (m, i) { return escHtml(keep[+i]); });
	}
	var MARKER = /\[\[FORM\]\]/g;
	var PARTIAL = /\[(?:\[(?:F(?:O(?:R(?:M(?:\])?)?)?)?)?)?$/;
	function clean(text) {
		return text.replace(MARKER, '').replace(PARTIAL, '').replace(/\s+$/, '');
	}
	function render(text) {
		text = clean(text);
		var out = [];
		var list = null;
		text.split('\n').forEach(function (line) {
			var m = /^\s*(?:[-*•]|\d+[.)])\s+(.*)$/.exec(line);
			if (m) {
				list = list || [];
				list.push('<li>' + inline(m[1]) + '</li>');
				return;
			}
			if (list) { out.push('<ul>' + list.join('') + '</ul>'); list = null; }
			out.push(line.trim() === '' ? '' : '<p>' + inline(line) + '</p>');
		});
		if (list) { out.push('<ul>' + list.join('') + '</ul>'); }
		return out.join('');
	}

	// ── DOM ──
	var root = el('div');
	root.id = 'sellai-svc-root';
	root.className = 'sellai-svc-pos-' + (cfg.position === 'left' ? 'left' : 'right')
		+ ' sellai-svc-style-' + (/^(soft|minimal|bold)$/.test(cfg.style) ? cfg.style : 'soft');

	var launcher = el('button', 'sellai-svc-launcher');
	launcher.type = 'button';
	launcher.setAttribute('aria-label', t.open || 'Open chat');
	launcher.setAttribute('aria-expanded', 'false');
	launcher.innerHTML = '<span class="sellai-svc-launcher-icon sellai-svc-icon-chat"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M12 3C6.5 3 2 6.9 2 11.7c0 2.4 1.1 4.6 3 6.2L4.3 21l3.6-1.8c1.2.4 2.6.6 4.1.6 5.5 0 10-3.9 10-8.7S17.5 3 12 3z"/></svg></span>'
		+ '<span class="sellai-svc-launcher-icon sellai-svc-icon-close"><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></span>';
	if (t.launcherLabel) { launcher.appendChild(el('span', 'sellai-svc-launcher-label', t.launcherLabel)); }

	var panel = el('div', 'sellai-svc-panel');
	panel.setAttribute('role', 'dialog');
	panel.setAttribute('aria-label', cfg.title);
	panel.hidden = true;

	var header = el('div', 'sellai-svc-header');
	var avatar = el('span', 'sellai-svc-avatar', (cfg.title || 'A').trim().charAt(0).toUpperCase());
	avatar.setAttribute('aria-hidden', 'true');
	header.appendChild(avatar);
	var titles = el('span', 'sellai-svc-titles');
	titles.appendChild(el('span', 'sellai-svc-title', cfg.title));
	if (t.subtitle) { titles.appendChild(el('span', 'sellai-svc-subtitle', t.subtitle)); }
	header.appendChild(titles);
	var btnNew = el('button', 'sellai-svc-icon');
	btnNew.type = 'button';
	btnNew.title = t.newChat || 'New conversation';
	btnNew.setAttribute('aria-label', btnNew.title);
	btnNew.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M17.65 6.35A7.96 7.96 0 0 0 12 4a8 8 0 1 0 7.75 10h-2.08A6 6 0 1 1 12 6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>';
	var btnClose = el('button', 'sellai-svc-icon');
	btnClose.type = 'button';
	btnClose.title = t.close || 'Close chat';
	btnClose.setAttribute('aria-label', btnClose.title);
	btnClose.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>';
	header.appendChild(btnNew);
	header.appendChild(btnClose);

	var log = el('div', 'sellai-svc-log');
	log.setAttribute('aria-live', 'polite');
	var chips = el('div', 'sellai-svc-chips');

	// Stays above the input once the form was offered, until an enquiry is sent.
	var bar = el('button', 'sellai-svc-bar');
	bar.type = 'button';
	bar.hidden = true;
	bar.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/></svg>';
	bar.appendChild(el('span', '', t.barCta || t.formCta));

	var form = el('form', 'sellai-svc-form');
	var input = el('textarea', 'sellai-svc-input');
	input.rows = 1;
	input.maxLength = cfg.maxLength || 1000;
	input.placeholder = t.placeholder || '';
	input.setAttribute('aria-label', t.placeholder || 'Message');
	var send = el('button', 'sellai-svc-send');
	send.type = 'submit';
	send.setAttribute('aria-label', t.send || 'Send');
	send.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M2 21 23 12 2 3v7l15 2-15 2z"/></svg>';
	form.appendChild(input);
	form.appendChild(send);

	var notice = el('div', 'sellai-svc-notice');
	notice.appendChild(el('span', '', t.aiNotice || ''));
	var enqLink = null;
	if (cfg.enquiry) {
		enqLink = el('button', 'sellai-svc-enquiry-link', t.enquiryLink);
		enqLink.type = 'button';
		enqLink.addEventListener('click', function () { openForm(); });
		notice.appendChild(enqLink);
	}

	panel.appendChild(header);
	panel.appendChild(log);
	panel.appendChild(chips);
	panel.appendChild(bar);
	panel.appendChild(form);
	panel.appendChild(notice);
	root.appendChild(panel);
	root.appendChild(launcher);
	document.body.appendChild(root);

	function scroll() { log.scrollTop = log.scrollHeight; }

	function bubble(role, text) {
		var b = el('div', 'sellai-svc-msg sellai-svc-' + role);
		if (role === 'assistant') { b.innerHTML = render(text); } else { b.textContent = text; }
		log.appendChild(b);
		scroll();
		return b;
	}

	function showChips(list) {
		chips.innerHTML = '';
		(list || []).forEach(function (q) {
			var c = el('button', 'sellai-svc-chip', q);
			c.type = 'button';
			c.addEventListener('click', function () { submit(q); });
			chips.appendChild(c);
		});
	}

	function welcome() {
		log.innerHTML = '';
		bubble('assistant', cfg.welcome);
		showChips(cfg.quickReplies);
	}

	function post(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
		return fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' });
	}

	function refreshNonce() {
		var body = new FormData();
		body.append('action', 'sellai_svc_nonce');
		return fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (j && j.success) { cfg.nonce = j.data.nonce; } });
	}

	function loadHistory() {
		if (historyLoaded) { return; }
		historyLoaded = true;
		post('sellai_svc_history', {}).then(function (r) { return r.json(); }).then(function (j) {
			if (j && j.success && j.data.messages && j.data.messages.length) {
				chips.innerHTML = '';
				j.data.messages.forEach(function (m) { bubble(m.role === 'user' ? 'user' : 'assistant', m.text); });
			}
		}).catch(function () { /* keep the welcome message */ });
	}

	// Streaming request. Resolves with { text, error, nonce } once the stream ends.
	function stream(message, onText) {
		return post('sellai_svc_chat_stream', { message: message, page_url: window.location.href }).then(function (res) {
			var type = res.headers.get('content-type') || '';
			if (!res.body || type.indexOf('text/event-stream') === -1) {
				return { text: '', error: 'no-stream' };
			}
			var reader = res.body.getReader();
			var decoder = new TextDecoder();
			var buf = '';
			var state = { text: '', error: null, done: false, form: false };
			function pump() {
				return reader.read().then(function (r) {
					if (r.done) { return state; }
					buf += decoder.decode(r.value, { stream: true });
					var parts = buf.split('\n\n');
					buf = parts.pop();
					parts.forEach(function (part) {
						part.split('\n').forEach(function (line) {
							if (line.indexOf('data: ') !== 0) { return; }
							var ev;
							try { ev = JSON.parse(line.slice(6)); } catch (e) { return; }
							if (ev.code === 'nonce') { state.error = 'nonce'; }
							else if (ev.error) { state.error = ev.error; }
							if (ev.text) { state.text += ev.text; onText(state.text); }
							if (ev.done) {
								state.done = true;
								state.form = !!ev.form;
								if (typeof ev.final === 'string' && ev.final) { state.text = ev.final; }
							}
						});
					});
					return pump();
				});
			}
			return pump();
		});
	}

	function plain(message) {
		return post('sellai_svc_chat', { message: message, page_url: window.location.href })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (j && j.success) { return { text: j.data.text, error: null, form: !!j.data.form }; }
				if (j && j.data && j.data.code === 'nonce') { return { text: '', error: 'nonce' }; }
				return { text: '', error: (j && j.data && j.data.message) || t.error };
			});
	}

	// ── Contact details typed in the chat ──
	var EMAIL = /[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i;
	var PHONE = /(?:\+|\b)\d[\d ().\-\/]{5,22}\d\b/g;
	function findContact(text) {
		var m = EMAIL.exec(text);
		if (m) { return { type: 'email', value: m[0] }; }
		var found = null;
		(text.match(PHONE) || []).some(function (c) {
			var digits = c.replace(/\D/g, '').length;
			// 9-15 digits: a phone number, not a price, a year or a date.
			if (digits >= 9 && digits <= 15 && !/^\d{1,2}[.\-\/]\d{1,2}[.\-\/]\d{2,4}/.test(c.trim())) {
				found = { type: 'phone', value: c.trim() };
				return true;
			}
			return false;
		});
		return found;
	}

	function submit(text) {
		text = (text || '').trim();
		if (!text || busy) { return; }
		chips.innerHTML = '';
		var cta = log.querySelector('.sellai-svc-cta');
		if (cta) { cta.remove(); }

		// A phone number or e-mail address is not sent to the AI: the visitor gets
		// a one-tap enquiry card instead.
		var contact = cfg.enquiry ? findContact(text) : null;
		if (contact) {
			bubble('user', text);
			input.value = '';
			post('sellai_svc_contact', { message: text, contact: contact.value, page_url: window.location.href }).catch(function () {});
			showQuick(contact);
			return;
		}

		busy = true;
		send.disabled = true;
		updateBar();
		bubble('user', text);
		input.value = '';
		var reply = bubble('assistant', '');
		reply.classList.add('sellai-svc-typing');
		reply.innerHTML = '<span class="sellai-svc-dots" role="status"><i></i><i></i><i></i><span class="sellai-svc-sr"></span></span>';
		reply.querySelector('.sellai-svc-sr').textContent = t.typing || '…';

		function show(full) {
			reply.classList.remove('sellai-svc-typing');
			reply.innerHTML = render(full);
			scroll();
		}

		function attempt(retried) {
			return stream(text, show).catch(function () { return { text: '', error: 'no-stream' }; }).then(function (r) {
				if (r.error === 'nonce' && !retried) {
					return refreshNonce().then(function () { return attempt(true); });
				}
				// Streaming blocked or cut before any text: use the plain request.
				if (!r.text && r.error === 'no-stream') {
					return plain(text).then(function (p) {
						if (p.error === 'nonce' && !retried) {
							return refreshNonce().then(function () { return attempt(true); });
						}
						return p;
					});
				}
				return r;
			});
		}

		attempt(false).then(function (r) {
			if (r.text) {
				show(r.text);
				if (r.form) { offerForm(); }
			} else {
				reply.classList.remove('sellai-svc-typing');
				reply.classList.add('sellai-svc-error');
				reply.textContent = (r.error && r.error !== 'nonce' && r.error !== 'no-stream') ? r.error : t.error;
			}
		}).catch(function () {
			reply.classList.remove('sellai-svc-typing');
			reply.classList.add('sellai-svc-error');
			reply.textContent = t.error;
		}).then(function () {
			busy = false;
			send.disabled = false;
			input.focus();
		});
	}

	// ── Enquiry form ──
	var formCard = null;

	function field(form, name, label, type, opts) {
		opts = opts || {};
		var wrap = el('div', 'sellai-svc-field');
		var id = (opts.prefix || 'sellai-svc-f-') + name;
		var lab = el('label', '', label + (opts.required ? ' *' : ''));
		lab.htmlFor = id;
		var input;
		if (type === 'textarea') {
			input = el('textarea');
			input.rows = 3;
		} else {
			input = el('input');
			input.type = type;
		}
		input.id = id;
		input.name = name;
		if (opts.list) { input.setAttribute('list', opts.list); }
		if (opts.autocomplete) { input.autocomplete = opts.autocomplete; }
		if (opts.maxLength) { input.maxLength = opts.maxLength; }
		if (opts.required) { input.required = true; }
		wrap.appendChild(lab);
		wrap.appendChild(input);
		var err = el('div', 'sellai-svc-field-error');
		err.id = id + '-error';
		input.setAttribute('aria-describedby', err.id);
		wrap.appendChild(err);
		form.appendChild(wrap);
		return input;
	}

	// The assistant offers the form: a button under the reply, or the form at once (setting).
	function offerForm() {
		if (!cfg.enquiry) { return; }
		store(STORE_OFFER, '1');
		if (cfg.enquiry.open === 'auto') { openForm(); return; }
		var old = log.querySelector('.sellai-svc-cta');
		if (old) { old.remove(); }
		var cta = el('button', 'sellai-svc-cta', t.formCta);
		cta.type = 'button';
		cta.addEventListener('click', function () { cta.remove(); openForm(); });
		log.appendChild(cta);
		updateBar();
		scroll();
	}

	function updateBar() {
		bar.hidden = !cfg.enquiry || store(STORE_OFFER) !== '1' || store(STORE_SENT) === '1'
			|| !!(formCard && formCard.parentNode) || !!(quickCard && quickCard.parentNode)
			|| !!log.querySelector('.sellai-svc-cta');
		if (enqLink) { enqLink.hidden = !bar.hidden; }
	}
	bar.addEventListener('click', function () { openForm(); });

	function enquirySent(message) {
		store(STORE_SENT, '1');
		bubble('assistant', message);
		updateBar();
	}

	function postRetry(action, data, retried) {
		return post(action, data).then(function (r) { return r.json(); }).then(function (j) {
			if (j && !j.success && j.data && j.data.code === 'nonce' && !retried) {
				return refreshNonce().then(function () { return postRetry(action, data, true); });
			}
			return j;
		});
	}

	function consentField(parent, prefix) {
		var wrap = el('div', 'sellai-svc-field sellai-svc-consent');
		var label = el('label');
		var box = el('input');
		box.type = 'checkbox';
		box.name = 'consent';
		box.value = '1';
		box.id = prefix + 'consent';
		label.appendChild(box);
		var text = el('span');
		text.innerHTML = ' ' + cfg.enquiry.consent; // Server-escaped HTML with the policy link.
		label.appendChild(text);
		wrap.appendChild(label);
		var err = el('div', 'sellai-svc-field-error');
		err.id = prefix + 'consent-error';
		box.setAttribute('aria-describedby', err.id);
		wrap.appendChild(err);
		parent.appendChild(wrap);
		return box;
	}

	// Show validation errors next to the fields; returns false when an error has no field here.
	function showErrors(errs, prefix) {
		var firstBad = null;
		var placed = true;
		Object.keys(errs).forEach(function (k) {
			var target = document.getElementById(prefix + k + '-error');
			var inp = document.getElementById(prefix + k);
			if (!target || !inp) { placed = false; return; }
			target.textContent = errs[k];
			inp.setAttribute('aria-invalid', 'true');
			firstBad = firstBad || inp;
		});
		if (firstBad) { firstBad.focus(); }
		return placed;
	}

	// ── One-tap enquiry after the visitor typed a phone number or e-mail address ──
	var quickCard = null;

	function showQuick(contact) {
		if (quickCard && quickCard.parentNode) { quickCard.remove(); }
		if (formCard && formCard.parentNode) { formCard.remove(); formCard = null; }
		var prefix = 'sellai-svc-q-';
		var prefill = post('sellai_svc_enquiry_prefill', {}).then(function (r) { return r.json(); })
			.then(function (j) { return (j && j.success) ? j.data : {}; }).catch(function () { return {}; });

		quickCard = el('div', 'sellai-svc-msg sellai-svc-assistant sellai-svc-formcard sellai-svc-quick');
		quickCard.appendChild(el('strong', 'sellai-svc-form-title', t.quickTitle));
		var intro = el('p', 'sellai-svc-form-intro');
		var parts = (t.quickIntro || '%s').split('%s');
		intro.appendChild(document.createTextNode(parts[0] || ''));
		intro.appendChild(el('strong', '', contact.value));
		intro.appendChild(document.createTextNode(parts.slice(1).join('%s')));
		quickCard.appendChild(intro);

		var f = el('form', 'sellai-svc-enquiry');
		f.noValidate = true;
		var name = field(f, 'name', t.fName, 'text', { required: true, autocomplete: 'name', maxLength: 190, prefix: prefix });
		var consent = consentField(f, prefix);
		f.appendChild(el('div', 'sellai-svc-hint', t.quickNote));
		var general = el('div', 'sellai-svc-field-error sellai-svc-form-error');
		f.appendChild(general);
		var actions = el('div', 'sellai-svc-form-actions');
		var submitBtn = el('button', 'sellai-svc-btn', t.submit);
		submitBtn.type = 'submit';
		var more = el('button', 'sellai-svc-btn-link', t.quickMore);
		more.type = 'button';
		actions.appendChild(submitBtn);
		actions.appendChild(more);
		f.appendChild(actions);
		quickCard.appendChild(f);
		log.appendChild(quickCard);
		updateBar();
		scroll();
		if (!mobile.matches) { name.focus(); }

		function preset() {
			var p = { name: name.value };
			p[contact.type] = contact.value;
			p.pref = contact.type;
			return p;
		}
		more.addEventListener('click', function () {
			var p = preset();
			quickCard.remove();
			quickCard = null;
			openForm(p);
		});

		f.addEventListener('submit', function (e) {
			e.preventDefault();
			f.querySelectorAll('.sellai-svc-field-error').forEach(function (n) { n.textContent = ''; });
			f.querySelectorAll('[aria-invalid]').forEach(function (n) { n.removeAttribute('aria-invalid'); });
			submitBtn.disabled = true;
			submitBtn.textContent = t.sending;
			prefill.then(function (pre) {
				var data = {
					service: pre.service || '', details: pre.details || '', name: name.value,
					phone: contact.type === 'phone' ? contact.value : '', email: contact.type === 'email' ? contact.value : '',
					contact_pref: contact.type, consent: consent.checked ? '1' : '', website: '', page_url: window.location.href
				};
				return postRetry('sellai_svc_enquiry_submit', data);
			}).then(function (j) {
				if (j && j.success) {
					quickCard.remove();
					quickCard = null;
					enquirySent(j.data.message);
					return;
				}
				var errs = (j && j.data && j.data.errors) || {};
				if (Object.keys(errs).length && !showErrors(errs, prefix)) {
					// e.g. a required extra field for the service: continue in the full form.
					var p = preset();
					quickCard.remove();
					quickCard = null;
					openForm(p);
					return;
				}
				if (!Object.keys(errs).length) { general.textContent = (j && j.data && j.data.message) || t.error; }
			}).catch(function () {
				general.textContent = t.error;
			}).then(function () {
				submitBtn.disabled = false;
				submitBtn.textContent = t.submit;
			});
		});
	}

	function openForm(preset) {
		if (!cfg.enquiry) { return; }
		preset = preset || {};
		if (quickCard && quickCard.parentNode) { quickCard.remove(); quickCard = null; }
		if (formCard && formCard.parentNode) {
			formCard.scrollIntoView({ block: 'nearest' });
			var first = formCard.querySelector('input, textarea');
			if (first) { first.focus(); }
			return;
		}
		chips.innerHTML = '';
		formCard = el('div', 'sellai-svc-msg sellai-svc-assistant sellai-svc-formcard');
		formCard.appendChild(el('strong', 'sellai-svc-form-title', t.formTitle));
		formCard.appendChild(el('p', 'sellai-svc-form-intro', t.formIntro));
		var f = el('form', 'sellai-svc-enquiry');
		f.noValidate = true;

		var listId = 'sellai-svc-services-list';
		var service = field(f, 'service', t.fService, 'text', { list: listId, maxLength: 190 });
		var dl = el('datalist');
		dl.id = listId;
		(cfg.enquiry.services || []).forEach(function (n) { var o = el('option'); o.value = n; dl.appendChild(o); });
		f.appendChild(dl);
		var details = field(f, 'details', t.fDetails, 'textarea', { maxLength: 2000 });

		// Extra fields (Pro), shown for the services they belong to.
		var extras = [];
		(cfg.enquiry.fields || []).forEach(function (def) {
			var wrapStart = f.children.length;
			var inp;
			if (def.type === 'select') {
				var w = el('div', 'sellai-svc-field');
				var l = el('label', '', def.label + (def.required ? ' *' : ''));
				l.htmlFor = 'sellai-svc-f-extra_' + def.key;
				inp = el('select');
				inp.id = 'sellai-svc-f-extra_' + def.key;
				inp.appendChild(el('option', '', '—')).value = '';
				def.options.forEach(function (o) { var op = el('option', '', o); op.value = o; inp.appendChild(op); });
				var er = el('div', 'sellai-svc-field-error');
				er.id = inp.id + '-error';
				inp.setAttribute('aria-describedby', er.id);
				w.appendChild(l); w.appendChild(inp); w.appendChild(er);
				f.appendChild(w);
			} else {
				inp = field(f, 'extra_' + def.key, def.label, def.type === 'textarea' ? 'textarea' : (def.type === 'date' ? 'date' : (def.type === 'number' ? 'number' : 'text')), { maxLength: 1000, required: !!def.required });
			}
			extras.push({ def: def, input: inp, wrap: f.children[wrapStart] });
		});
		function syncExtras() {
			var s = service.value.trim().toLowerCase();
			extras.forEach(function (x) {
				var on = !x.def.services.length || x.def.services.some(function (n) { return n.trim().toLowerCase() === s; });
				x.wrap.hidden = !on;
			});
		}
		service.addEventListener('input', syncExtras);
		syncExtras();
		var name = field(f, 'name', t.fName, 'text', { required: true, autocomplete: 'name', maxLength: 190 });
		var phone = field(f, 'phone', t.fPhone, 'tel', { autocomplete: 'tel', maxLength: 25 });
		var email = field(f, 'email', t.fEmail, 'email', { autocomplete: 'email', maxLength: 190 });
		name.value = preset.name || '';
		phone.value = preset.phone || '';
		email.value = preset.email || '';
		f.appendChild(el('div', 'sellai-svc-hint', t.phoneOrMail));

		var pref = el('fieldset', 'sellai-svc-pref');
		pref.appendChild(el('legend', '', t.fContact));
		[['phone', t.cPhone], ['email', t.cEmail], ['any', t.cAny]].forEach(function (c, i) {
			var l = el('label');
			var r = el('input');
			r.type = 'radio';
			r.name = 'contact_pref';
			r.value = c[0];
			if (c[0] === (preset.pref || 'any')) { r.checked = true; }
			l.appendChild(r);
			l.appendChild(document.createTextNode(' ' + c[1]));
			pref.appendChild(l);
		});
		f.appendChild(pref);

		var hp = el('input', 'sellai-svc-hp');
		hp.type = 'text';
		hp.name = 'website';
		hp.tabIndex = -1;
		hp.autocomplete = 'off';
		hp.setAttribute('aria-hidden', 'true');
		f.appendChild(hp);

		var consent = consentField(f, 'sellai-svc-f-');

		var general = el('div', 'sellai-svc-field-error sellai-svc-form-error');
		f.appendChild(general);
		var actions = el('div', 'sellai-svc-form-actions');
		var submitBtn = el('button', 'sellai-svc-btn', t.submit);
		submitBtn.type = 'submit';
		var cancel = el('button', 'sellai-svc-btn-link', t.cancel);
		cancel.type = 'button';
		actions.appendChild(submitBtn);
		actions.appendChild(cancel);
		f.appendChild(actions);
		formCard.appendChild(f);
		log.appendChild(formCard);
		updateBar();
		scroll();

		// Pre-fill service and details from the conversation.
		var status = el('div', 'sellai-svc-hint', t.preparing);
		f.insertBefore(status, f.firstChild);
		post('sellai_svc_enquiry_prefill', {}).then(function (r) { return r.json(); }).then(function (j) {
			if (j && j.success) {
				if (j.data.service && !service.value) { service.value = j.data.service; }
				if (j.data.details && !details.value) { details.value = j.data.details; }
				syncExtras();
			}
		}).catch(function () {}).then(function () {
			status.remove();
			if (!mobile.matches) { (service.value ? (name.value ? consent : name) : service).focus(); }
		});

		cancel.addEventListener('click', function () {
			formCard.remove();
			formCard = null;
			updateBar();
			if (!mobile.matches) { input.focus(); }
		});

		f.addEventListener('submit', function (e) {
			e.preventDefault();
			f.querySelectorAll('.sellai-svc-field-error').forEach(function (n) { n.textContent = ''; });
			f.querySelectorAll('[aria-invalid]').forEach(function (n) { n.removeAttribute('aria-invalid'); });
			var data = {
				service: service.value, details: details.value, name: name.value, phone: phone.value,
				email: email.value, website: hp.value, page_url: window.location.href,
				contact_pref: (f.querySelector('input[name="contact_pref"]:checked') || {}).value || 'any',
				consent: consent.checked ? '1' : ''
			};
			extras.forEach(function (x) { if (!x.wrap.hidden) { data['extra[' + x.def.key + ']'] = x.input.value; } });
			submitBtn.disabled = true;
			submitBtn.textContent = t.sending;
			postRetry('sellai_svc_enquiry_submit', data).then(function (j) {
				if (j && j.success) {
					formCard.remove();
					formCard = null;
					enquirySent(j.data.message);
					return;
				}
				var errs = (j && j.data && j.data.errors) || {};
				showErrors(errs, 'sellai-svc-f-');
				if (!Object.keys(errs).length) { general.textContent = (j && j.data && j.data.message) || t.error; }
			}).catch(function () {
				general.textContent = t.error;
			}).then(function () {
				submitBtn.disabled = false;
				submitBtn.textContent = t.submit;
			});
		});
	}

	// Phones: the chat covers the screen. Its height follows the visible viewport
	// (shrinks when the keyboard opens) and the page behind does not scroll.
	function fitViewport() {
		if (!mobile.matches || panel.hidden) { root.style.removeProperty('--sellai-svc-vh'); root.classList.remove('sellai-svc-kb'); lastVh = 0; return; }
		var vv = window.visualViewport;
		var h = Math.round(vv ? vv.height : window.innerHeight);
		// Chromium on Android (VirtualKeyboard API): the keyboard overlays the page and
		// reports where it starts. More reliable than the visual viewport, which some
		// browsers (Edge with a bottom toolbar) shrink too much.
		var kb = vk && vk.overlaysContent ? vk.boundingRect : null;
		if (kb && kb.height > 0 && kb.y > 100) {
			h = Math.round(kb.y);
			panel.style.transform = '';
		} else if (vv) { panel.style.transform = vv.offsetTop ? 'translateY(' + Math.round(vv.offsetTop) + 'px)' : ''; }
		// Keyboard open: hide the suggested questions so the conversation keeps its room.
		root.classList.toggle('sellai-svc-kb', h < window.innerHeight - 120);
		if (h === lastVh) { return; }
		lastVh = h;
		root.style.setProperty('--sellai-svc-vh', h + 'px');
		// Keep what the visitor is typing in view: a form field inside the log, or the newest message.
		var el = document.activeElement;
		if (el && el !== input && log.contains(el) && el.scrollIntoView) {
			el.scrollIntoView({ block: 'nearest' });
		} else {
			scroll();
		}
	}
	var lastVh = 0;
	var vk = ('virtualKeyboard' in navigator) ? navigator.virtualKeyboard : null;
	var vkBefore = vk ? vk.overlaysContent : false;
	// Let the keyboard overlay the page only while the full-screen chat is open.
	function setKeyboardMode(open) {
		if (!vk) { return; }
		try { vk.overlaysContent = open ? true : vkBefore; } catch (e) { vk = null; }
	}
	if (vk) { vk.addEventListener('geometrychange', refit); }
	// Some Android browsers (bottom address bar, keyboard toolbars) settle the
	// viewport after the last resize event: measure again a moment later.
	var fitTimers = [];
	function refit() {
		fitViewport();
		fitTimers.forEach(clearTimeout);
		fitTimers = [120, 350, 800].map(function (ms) { return setTimeout(fitViewport, ms); });
	}
	if (window.visualViewport) {
		window.visualViewport.addEventListener('resize', refit);
		window.visualViewport.addEventListener('scroll', fitViewport);
	}
	window.addEventListener('resize', refit);
	panel.addEventListener('focusin', refit);
	panel.addEventListener('focusout', refit);
	window.addEventListener('orientationchange', function () { setTimeout(fitViewport, 300); });

	var historyPushed = false;
	function setOpen(open) {
		document.documentElement.classList.toggle('sellai-svc-lock', open && mobile.matches);
		if (open && mobile.matches && !historyPushed && window.history && history.pushState) {
			try { history.pushState({ sellaiSvc: 1 }, ''); historyPushed = true; } catch (e) { /* ignore */ }
		} else if (!open && historyPushed) {
			historyPushed = false;
			try { history.back(); } catch (e) { /* ignore */ }
		}
		if (!open) { panel.style.transform = ''; }
		setKeyboardMode(open && mobile.matches);
		panel.hidden = !open;
		root.classList.toggle('sellai-svc-open', open);
		launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
		launcher.setAttribute('aria-label', open ? (t.close || '') : (t.open || ''));
		store(STORE_OPEN, open ? '1' : null);
		if (open) {
			loadHistory();
			fitViewport();
			// On phones the keyboard would cover half of the chat at once: focus on tap only.
			if (!mobile.matches) { input.focus(); }
			scroll();
		}
	}

	launcher.addEventListener('click', function () { setOpen(panel.hidden); });
	btnClose.addEventListener('click', function () { setOpen(false); if (!mobile.matches) { launcher.focus(); } });
	btnNew.addEventListener('click', function () {
		if (busy) { return; }
		post('sellai_svc_reset', {}).catch(function () {});
		store(STORE_OFFER, null);
		store(STORE_SENT, null);
		formCard = null;
		quickCard = null;
		welcome();
		updateBar();
	});
	form.addEventListener('submit', function (e) { e.preventDefault(); submit(input.value); });
	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submit(input.value); }
	});
	panel.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') { setOpen(false); launcher.focus(); }
	});

	welcome();
	updateBar();
	// Reopen after a page change on desktop only: on a phone it would cover every page.
	if (store(STORE_OPEN) === '1' && !mobile.matches) { setOpen(true); }

	// Phones: the system Back button closes the chat instead of leaving the page.
	window.addEventListener('popstate', function () {
		if (!panel.hidden && mobile.matches) { historyPushed = false; setOpen(false); }
	});
})();
