(function () {
	'use strict';
	// The small window Nice Rank sends people back to after they connect: tells the window that opened it how it went.
	var ok = document.body.getAttribute('data-ok') === '1';
	try {
		var channel = new BroadcastChannel('nrseo_connect');
		channel.postMessage({ ok: ok });
		channel.close();
	} catch (e) {
		// No BroadcastChannel: the opener notices the connection by checking its status.
	}
	var close = document.querySelector('.nrseo-popup-close');
	if (close) {
		close.addEventListener('click', function () {
			window.close();
		});
	}
	if (ok) {
		window.setTimeout(function () {
			window.close();
		}, 1200);
	}
})();
