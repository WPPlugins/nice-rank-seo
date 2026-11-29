(function () {
	'use strict';
	// The Nice Rank SEO box under the editor: tabs, live Google preview, length bars and insert buttons.
	var box = document.querySelector('.nrseo-mb');
	if (!box) {
		return;
	}
	var d = box.dataset;
	var title = box.querySelector('#nrseo-mb-title');
	var desc = box.querySelector('#nrseo-mb-desc');
	var serp = box.querySelector('.nrseo-serp');
	var serpTitle = box.querySelector('.nrseo-serp-title');
	var serpDesc = box.querySelector('.nrseo-serp-desc');
	var titleMax = Number(d.titleMax);
	var descMax = Number(d.descMax);
	var descMin = Number(d.descMin);

	function remember(key, value) {
		try {
			if (value === undefined) {
				return window.sessionStorage.getItem(key);
			}
			window.sessionStorage.setItem(key, value);
		} catch (e) {
			return null;
		}
		return null;
	}

	// Tabs.
	var tabs = Array.prototype.slice.call(box.querySelectorAll('.nrseo-mb-tab'));
	function showTab(name, focus) {
		tabs.forEach(function (tab) {
			var on = tab.dataset.tab === name;
			tab.classList.toggle('is-on', on);
			tab.setAttribute('aria-selected', on ? 'true' : 'false');
			tab.tabIndex = on ? 0 : -1;
			box.querySelector('#nrseo-panel-' + tab.dataset.tab).hidden = !on;
			if (on && focus) {
				tab.focus();
			}
		});
		remember('nrseoTab', name);
	}
	tabs.forEach(function (tab, i) {
		tab.addEventListener('click', function () {
			showTab(tab.dataset.tab);
		});
		tab.addEventListener('keydown', function (e) {
			var step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
			if (step) {
				e.preventDefault();
				showTab(tabs[(i + step + tabs.length) % tabs.length].dataset.tab, true);
			}
		});
	});
	var lastTab = remember('nrseoTab');
	if (lastTab && box.querySelector('#nrseo-panel-' + lastTab)) {
		showTab(lastTab);
	}

	// Mobile or desktop preview.
	var devices = Array.prototype.slice.call(box.querySelectorAll('.nrseo-mb-seg button'));
	function showDevice(name) {
		devices.forEach(function (b) {
			var on = b.dataset.device === name;
			b.classList.toggle('is-on', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		serp.classList.toggle('is-mobile', name === 'mobile');
		remember('nrseoDevice', name);
		update();
	}
	devices.forEach(function (b) {
		b.addEventListener('click', function () {
			showDevice(b.dataset.device);
		});
	});

	function pageTitle() {
		var live = document.querySelector('.editor-post-title__input, #title');
		var text = live ? (live.value !== undefined && live.tagName !== 'H1' ? live.value : live.textContent) : '';
		return (text || d.postTitle || '').trim();
	}

	function fill(template) {
		var sep = d.sep;
		var out = template.split('%title%').join(pageTitle()).split('%sitename%').join(d.sitename).split('%sep%').join(sep).split('%tagline%').join('').split('%excerpt%').join('');
		out = out.replace(/\s+/g, ' ').trim();
		if (out.indexOf(sep) === 0) {
			out = out.slice(sep.length).trim();
		}
		if (out.slice(-sep.length) === sep) {
			out = out.slice(0, -sep.length).trim();
		}
		return out;
	}

	function meter(el, name, length, min, max) {
		var span = el.parentNode.querySelector('.nrseo-bar span');
		span.style.width = Math.min(100, Math.round((length / max) * 100)) + '%';
		span.className = length === 0 ? '' : length > max ? 'is-over' : length < min ? 'is-short' : 'is-good';
		var count = box.querySelector('.nrseo-mb-len[data-for="' + name + '"]');
		count.textContent = length + ' / ' + max;
		count.classList.toggle('is-over', length > max);
	}

	function clip(text, max) {
		return text.length > max ? text.slice(0, max - 1).trim() + '…' : text;
	}

	function update() {
		var t = fill(title.value.trim() || '%title% %sep% %sitename%');
		if (!title.value.trim() && d.titleFallback && !pageTitle()) {
			t = d.titleFallback;
		}
		var x = desc.value.trim();
		var mobile = serp.classList.contains('is-mobile');
		serpTitle.textContent = clip(t, titleMax + 5);
		serpDesc.textContent = clip(x || d.descFallback || '', mobile ? 120 : descMax + 5);
		meter(title, 'title', t.length, 20, titleMax);
		meter(desc, 'desc', x.length, descMin, descMax);
	}

	// Insert buttons put a placeholder where the cursor is in the search title.
	Array.prototype.slice.call(box.querySelectorAll('.nrseo-mb-chip')).forEach(function (chip) {
		chip.addEventListener('click', function () {
			var token = chip.dataset.insert;
			var start = title.selectionStart === null ? title.value.length : title.selectionStart;
			var end = title.selectionEnd === null ? title.value.length : title.selectionEnd;
			var before = title.value.slice(0, start);
			var after = title.value.slice(end);
			var text = (before && !/\s$/.test(before) ? ' ' : '') + token + (after && !/^\s/.test(after) ? ' ' : '');
			title.value = before + text + after;
			title.focus();
			title.setSelectionRange(before.length + text.length, before.length + text.length);
			update();
		});
	});

	title.addEventListener('input', update);
	desc.addEventListener('input', update);
	document.addEventListener('input', function (e) {
		if (e.target.closest && e.target.closest('.editor-post-title__input, #title')) {
			update();
		}
	});
	showDevice(remember('nrseoDevice') === 'desktop' ? 'desktop' : 'mobile');
})();
