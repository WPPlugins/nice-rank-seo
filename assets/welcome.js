(function () {
	'use strict';
	// The welcome setup pop-up: one step at a time, each saved as it is finished.
	var root = document.getElementById('nrseo-welcome');
	if (!root || !window.nrseoWelcome) {
		return;
	}
	var cfg = window.nrseoWelcome;
	var order = ['intro', 'site', 'org', 'business', 'tracking', 'connect', 'done'];
	var steps = {};
	Array.prototype.forEach.call(root.querySelectorAll('.nrseo-wz-step'), function (el) {
		steps[el.dataset.step] = el;
	});
	var current = null;
	var busy = false;
	var opener = document.activeElement;

	function show(name) {
		Object.keys(steps).forEach(function (key) {
			steps[key].hidden = key !== name;
		});
		current = name;
		var error = steps[name].querySelector('.nrseo-wz-error');
		if (error) {
			error.hidden = true;
		}
		root.querySelector('.nrseo-wz-dialog').scrollTop = 0;
		// Focus goes to the heading so a screen reader announces the new step; the first field is one Tab away.
		var title = steps[name].querySelector('.nrseo-wz-title');
		if (title) {
			title.focus();
		}
	}

	function open() {
		root.hidden = false;
		document.body.classList.add('nrseo-wz-open');
		// Steps already finished are skipped; a first visit starts at the welcome.
		show(cfg.intro ? 'intro' : order[Math.min(cfg.start, 4) + 1]);
	}

	function close() {
		root.hidden = true;
		document.body.classList.remove('nrseo-wz-open');
		if (opener && opener.focus) {
			opener.focus();
		}
	}

	function send(data) {
		var body = 'action=nrseo_welcome&nonce=' + encodeURIComponent(cfg.nonce);
		Object.keys(data).forEach(function (key) {
			body += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(data[key]);
		});
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body }).then(function (r) {
			return r.json();
		});
	}

	function fail(message) {
		var error = steps[current].querySelector('.nrseo-wz-error');
		if (error) {
			error.textContent = message || cfg.text.fail;
			error.hidden = false;
		}
	}

	function working(button, on) {
		busy = on;
		if (!button) {
			return;
		}
		button.disabled = on;
		if (on) {
			button.dataset.label = button.textContent;
			button.textContent = cfg.text.saving;
		} else if (button.dataset.label) {
			button.textContent = button.dataset.label;
		}
	}

	function next(button) {
		var data = { do: 'save', step: current };
		Array.prototype.forEach.call(steps[current].querySelectorAll('input[name], select[name], textarea[name]'), function (field) {
			data[field.name] = field.value;
		});
		working(button, true);
		send(data)
			.then(function (r) {
				if (!r || !r.success) {
					throw new Error(r && r.data && r.data.message ? r.data.message : '');
				}
				var following = order[order.indexOf(current) + 1];
				if (following === 'done') {
					return send({ do: 'done' }).then(function () {
						show('done');
					});
				}
				show(following);
			})
			.catch(function (e) {
				fail(e.message);
			})
			.then(function () {
				working(button, false);
			});
	}

	root.addEventListener('click', function (e) {
		var el = e.target.closest('[data-wz]');
		if (!el || busy) {
			return;
		}
		var action = el.dataset.wz;
		if (action === 'start') {
			show('site');
		} else if (action === 'back') {
			show(order[Math.max(0, order.indexOf(current) - 1)]);
		} else if (action === 'next') {
			next(el);
		} else if (action === 'later') {
			send({ do: 'later' }).catch(function () {});
			close();
		} else if (action === 'standalone') {
			working(el, true);
			send({ do: 'standalone' })
				.then(function () {
					working(el, false);
					next(steps[current].querySelector('[data-wz="next"]'));
				})
				.catch(function (err) {
					working(el, false);
					fail(err.message);
				});
		} else if (action === 'connect' || action === 'done-link') {
			// A link out of the pop-up: mark the setup finished first, then follow it.
			e.preventDefault();
			var href = el.getAttribute('href');
			send({ do: 'done' })
				.catch(function () {})
				.then(function () {
					window.location.href = href;
				});
		} else if (action === 'close') {
			window.location.href = cfg.home;
		}
	});

	// Escape closes it, the same as "Finish later". Tab stays inside the pop-up.
	root.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && !busy && current !== 'done') {
			send({ do: 'later' }).catch(function () {});
			close();
			return;
		}
		if (e.key !== 'Tab') {
			return;
		}
		var items = Array.prototype.filter.call(steps[current].querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]), select, textarea'), function (el) {
			return el.offsetParent !== null;
		});
		if (!items.length) {
			return;
		}
		var first = items[0];
		var last = items[items.length - 1];
		if (e.shiftKey && (document.activeElement === first || !steps[current].contains(document.activeElement) || document.activeElement.classList.contains('nrseo-wz-title'))) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	});

	open();
})();
