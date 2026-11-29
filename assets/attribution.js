(function () {
	'use strict';
	// Remembers the first page of a visit and where the visitor came from, so a lead can say which page or campaign brought it.
	try {
		if (document.cookie.indexOf('nrseo_attr=') !== -1) {
			return;
		}
		var utm = {};
		new URLSearchParams(window.location.search).forEach(function (value, key) {
			if (/^utm_[a-z_]{1,30}$/.test(key)) {
				utm[key] = String(value).slice(0, 200);
			}
		});
		var ref = document.referrer || '';
		if (ref && ref.indexOf(window.location.origin) === 0) {
			ref = '';
		}
		var data = { l: (window.location.origin + window.location.pathname).slice(0, 500), r: ref.slice(0, 500), u: utm };
		document.cookie = 'nrseo_attr=' + encodeURIComponent(JSON.stringify(data)) + '; path=/; max-age=2592000; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
	} catch (e) {
		// Attribution is optional; never break the page.
	}
})();
