(function () {
	'use strict';
	var cfg = window.nrseoAdmin || {};
	var t = cfg.text || {};

	function post(action, data) {
		var body = new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce }, data || {}));
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
			return r.json();
		});
	}

	// Confirm before destructive actions.
	document.addEventListener('click', function (e) {
		var el = e.target.closest('.nrseo-confirm');
		if (el && !window.confirm(el.getAttribute('data-confirm'))) {
			e.preventDefault();
		}
	});

	// Connect: the pop-up opens in the click itself, or the browser blocks it.
	var connect = document.getElementById('nrseo-connect');
	if (connect) {
		var notice = document.getElementById('nrseo-connect-notice');
		var timer = null;
		var done = function () {
			window.location.reload();
		};
		try {
			var channel = new BroadcastChannel('nrseo_connect');
			channel.onmessage = function (m) {
				if (m.data && m.data.ok) {
					done();
				}
			};
		} catch (err) {
			// No BroadcastChannel: the status check below still notices the connection.
		}
		connect.addEventListener('click', function () {
			var w = window.open(connect.getAttribute('data-url'), 'nrseo_connect', 'width=560,height=720');
			if (!w) {
				notice.textContent = t.blocked;
				notice.hidden = false;
				var details = document.querySelector('.nrseo-connect-code');
				if (details) {
					details.open = true;
				}
				return;
			}
			notice.hidden = true;
			var tries = 0;
			clearInterval(timer);
			timer = setInterval(function () {
				tries += 1;
				if (tries > 300) {
					clearInterval(timer);
					return;
				}
				post('nrseo_status').then(function (r) {
					if (r && r.success && r.data.connected) {
						clearInterval(timer);
						done();
					}
				}).catch(function () {});
			}, 3000);
		});
	}

	// Scan: 20 pages per request until finished.
	var scan = document.getElementById('nrseo-scan');
	if (scan) {
		var status = document.getElementById('nrseo-scan-status');
		var step = function (start) {
			scan.disabled = true;
			scan.classList.add('is-busy');
			post('nrseo_scan', start ? { start: 1 } : {}).then(function (r) {
				if (!r || !r.success) {
					throw new Error('scan');
				}
				if (r.data.running) {
					status.textContent = t.scanning + ' ' + Math.min(r.data.done, r.data.total) + ' ' + t.of + ' ' + r.data.total;
					step(false);
				} else {
					window.location.reload();
				}
			}).catch(function () {
				scan.disabled = false;
				scan.classList.remove('is-busy');
				status.textContent = t.scanFail;
			});
		};
		scan.addEventListener('click', function () {
			step(!scan.hasAttribute('data-resume'));
		});
	}

	// Image fields in Settings use the WordPress media library.
	document.addEventListener('click', function (e) {
		var pick = e.target.closest('.nrseo-image-pick');
		var remove = e.target.closest('.nrseo-image-remove');
		var field = (pick || remove) && (pick || remove).closest('.nrseo-image-field');
		if (!field) {
			return;
		}
		var input = field.querySelector('input[type="hidden"]');
		var preview = field.querySelector('.nrseo-image-preview');
		var removeBtn = field.querySelector('.nrseo-image-remove');
		if (remove) {
			input.value = '0';
			preview.textContent = '';
			removeBtn.hidden = true;
			return;
		}
		if (!window.wp || !window.wp.media) {
			return;
		}
		var frame = window.wp.media({ title: t.pick, button: { text: t.use }, library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var img = document.createElement('img');
			img.src = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
			img.alt = '';
			input.value = String(a.id);
			preview.textContent = '';
			preview.appendChild(img);
			removeBtn.hidden = false;
		});
		frame.open();
	});

	// "+N more" findings.
	document.addEventListener('click', function (e) {
		var more = e.target.closest('.nrseo-show-more');
		if (more) {
			more.parentNode.classList.add('nrseo-all');
			more.remove();
		}
	});

	// Edit search listing in place.
	function el(tag, attrs, text) {
		var n = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			n.setAttribute(k, attrs[k]);
		});
		if (text) {
			n.textContent = text;
		}
		return n;
	}

	function field(label, max, value, placeholder, rows) {
		var wrap = el('div', { class: 'nrseo-field' });
		var head = el('div', { class: 'nrseo-field-head' });
		var id = 'nrseo-f-' + Math.random().toString(36).slice(2);
		var lab = el('label', { for: id }, label);
		var count = el('span', { class: 'nrseo-count' });
		var input = rows ? el('textarea', { id: id, rows: rows }) : el('input', { id: id, type: 'text', class: 'nrseo-input' });
		input.value = value;
		if (placeholder) {
			input.setAttribute('placeholder', placeholder);
		}
		var update = function () {
			count.textContent = input.value.length + ' ' + t.of + ' ' + max;
			count.classList.toggle('nrseo-over', input.value.length > max);
		};
		input.addEventListener('input', update);
		update();
		head.appendChild(lab);
		head.appendChild(count);
		wrap.appendChild(head);
		wrap.appendChild(input);
		return { wrap: wrap, input: input };
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.nrseo-edit-seo');
		if (!btn) {
			return;
		}
		var row = btn.closest('tr');
		var open = document.querySelector('tr.nrseo-edit-row');
		if (open) {
			var same = open.previousElementSibling === row;
			open.remove();
			if (same) {
				return;
			}
		}
		var editRow = el('tr', { class: 'nrseo-edit-row' });
		var cell = el('td', { colspan: String(row.children.length) });
		var title = field(t.title, cfg.max.title, btn.getAttribute('data-title'), btn.getAttribute('data-fallback'));
		var desc = field(t.desc, cfg.max.desc, btn.getAttribute('data-description'), '', 3);
		var tip = el('p', { class: 'nrseo-muted' }, t.titleTip);
		var actions = el('div', { class: 'nrseo-edit-actions' });
		var error = el('span', { class: 'nrseo-inline-notice', role: 'alert' });
		var cancel = el('button', { type: 'button', class: 'nrseo-btn' }, t.cancel);
		var save = el('button', { type: 'button', class: 'nrseo-btn nrseo-btn-primary' }, t.save);
		cancel.addEventListener('click', function () {
			editRow.remove();
			btn.focus();
		});
		save.addEventListener('click', function () {
			save.disabled = true;
			error.textContent = '';
			post('nrseo_save_seo', { id: btn.getAttribute('data-id'), title: title.input.value, description: desc.input.value }).then(function (r) {
				if (!r || !r.success) {
					throw new Error('save');
				}
				btn.setAttribute('data-title', r.data.title);
				btn.setAttribute('data-description', r.data.description);
				var issues = row.querySelector('.nrseo-issues');
				if (issues) {
					issues.innerHTML = r.data.issues;
					issues.classList.remove('nrseo-all');
				}
				editRow.remove();
				btn.focus();
			}).catch(function () {
				save.disabled = false;
				error.textContent = t.saveFail;
			});
		});
		actions.appendChild(error);
		actions.appendChild(cancel);
		actions.appendChild(save);
		cell.appendChild(title.wrap);
		cell.appendChild(tip);
		cell.appendChild(desc.wrap);
		cell.appendChild(actions);
		editRow.appendChild(cell);
		row.parentNode.insertBefore(editRow, row.nextSibling);
		title.input.focus();
	});
})();

(function () {
	'use strict';
	// Robots.txt rules: add and remove rows. Opening hours: show the times only on days that are open.
	document.addEventListener('click', function (e) {
		var add = e.target.closest && e.target.closest('[data-nrseo-add]');
		if (add) {
			var template = document.getElementById(add.dataset.nrseoAdd);
			var into = document.getElementById(add.dataset.nrseoInto);
			if (template && into) {
				into.appendChild(template.content.cloneNode(true));
				var input = into.lastElementChild.querySelector('input');
				if (input) {
					input.focus();
				}
			}
			return;
		}
		var remove = e.target.closest && e.target.closest('.nrseo-row-remove');
		if (remove) {
			var row = remove.closest('tr');
			if (row) {
				row.parentNode.removeChild(row);
			}
		}
	});
	document.addEventListener('change', function (e) {
		if (e.target.classList && e.target.classList.contains('nrseo-hours-state')) {
			e.target.closest('.nrseo-hours-row').dataset.state = e.target.value;
		}
	});
})();

(function () {
	'use strict';
	// A button with the refresh arrows turns them from the click until the page it leads to has loaded.
	document.addEventListener('click', function (e) {
		var button = e.target.closest && e.target.closest('.nrseo-btn');
		if (button && button.querySelector('.nrseo-icon-refresh') && !button.classList.contains('nrseo-confirm')) {
			button.classList.add('is-busy');
		}
	});
	// Coming back with the browser's Back button shows the page as it was left, so the arrows are stopped.
	window.addEventListener('pageshow', function () {
		Array.prototype.forEach.call(document.querySelectorAll('a.nrseo-btn.is-busy'), function (button) {
			button.classList.remove('is-busy');
		});
	});
})();

(function () {
	'use strict';
	// Local SEO: "Scan and fill from Google" asks Nice Rank for the business details and puts them in the form.
	var fill = document.getElementById('nrseo-gbp-fill');
	if (!fill || !window.nrseoAdmin) {
		return;
	}
	var status = document.getElementById('nrseo-gbp-status');
	var form = fill.closest('form');
	function set(name, value) {
		var field = form.querySelector('[name="' + name + '"]');
		if (field && value !== undefined && value !== null && value !== '') {
			field.value = value;
			field.dispatchEvent(new Event('change', { bubbles: true }));
			return true;
		}
		return false;
	}
	fill.addEventListener('click', function () {
		fill.disabled = true;
		fill.classList.add('is-busy');
		status.textContent = nrseoAdmin.text.gbpWorking;
		var body = 'action=nrseo_gbp_fetch&nonce=' + encodeURIComponent(nrseoAdmin.nonce);
		fetch(nrseoAdmin.ajax, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body })
			.then(function (r) {
				return r.json();
			})
			.then(function (r) {
				if (!r || !r.success) {
					throw new Error(r && r.data && r.data.message ? r.data.message : nrseoAdmin.text.gbpFail);
				}
				var d = r.data;
				var count = 0;
				['name', 'type', 'phone', 'email', 'street', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'gbp_url'].forEach(function (key) {
					count += set(key, d[key]) ? 1 : 0;
				});
				Object.keys(d.hours || {}).forEach(function (day) {
					set('hours[' + day + '][open]', d.hours[day].open);
					set('hours[' + day + '][close]', d.hours[day].close);
					count += set('hours[' + day + '][state]', d.hours[day].state) ? 1 : 0;
				});
				status.textContent = nrseoAdmin.text.gbpDone.replace('%d', count);
			})
			.catch(function (e) {
				status.textContent = e.message || nrseoAdmin.text.gbpFail;
			})
			.then(function () {
				fill.disabled = false;
				fill.classList.remove('is-busy');
			});
	});
})();

