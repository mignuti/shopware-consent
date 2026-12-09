/*!
 * Mignuti Consent for Shopware – bridge to Shopware's cookie consent and the 2-click embed placeholders.
 * (c) 2026 Mignuti Media. Runs after mignuti-consent.min.js (both in one deferred file).
 *  - Mirrors the Mignuti decision (categories) onto the cookies of Shopware's cookie consent (CookieProvider): sets or
 *    removes them with the value/lifetime Shopware declares, sets "cookie-preference" and publishes
 *    "CookieConfiguration_Update" – the same as Shopware's own cookie bar. Google Analytics, CMS videos, the wishlist
 *    and other extensions that listen to it keep working.
 *  - Cookies allowed one by one through Shopware's own buttons (e.g. "Video laden" on a CMS YouTube element) are kept
 *    in the cookie mignuti_consent_items until the visitor decides again in the Mignuti banner.
 *  - Shopware's links/buttons that open its cookie settings open the Mignuti dialog instead.
 *  - Embed placeholders: "load once" (no storage) and "always" (allows the category, logged like any decision).
 *  - Bootstrap modals (privacy policy as popup in 6.5): the banner steps back while one is open; the settings links
 *    inside close the modal before the dialog opens.
 * No external requests.
 */
(function (w, d) {
	'use strict';

	var el = d.getElementById('mig-consent-sw');
	var MC = w.MignutiConsent;
	if (!el || !MC) {
		return;
	}
	var C = {};
	try {
		C = JSON.parse(el.textContent || '{}');
	} catch (e) {
		return;
	}
	var COOKIES = C.k || {}; // name → [category, value, expiration days]
	var ITEMS_COOKIE = 'mignuti_consent_items';
	var UPDATE = 'CookieConfiguration_Update';
	var GDPR_VIDEO = 'CmsGdprVideoElement_replaceElementWithVideo';
	var syncing = false;

	function getCookie(name) {
		var m = d.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
		if (!m) {
			return null;
		}
		try {
			return decodeURIComponent(m[1]);
		} catch (e) {
			return m[1]; // malformed (e.g. "%E0"): set, but not readable
		}
	}

	function setCookie(name, value, days) {
		var secure = w.location.protocol === 'https:' ? '; Secure' : '';
		d.cookie = name + '=' + encodeURIComponent(value) + '; path=/; max-age=' + Math.round(days * 86400) + '; SameSite=Lax' + secure;
	}

	function removeCookie(name) {
		d.cookie = name + '=; path=/; max-age=0; SameSite=Lax';
	}

	function single() {
		var v = getCookie(ITEMS_COOKIE);
		return v ? v.split('.').filter(function (x) { return /^[\w-]{1,100}$/.test(x); }) : [];
	}

	function writeSingle(list) {
		if (list.length) {
			setCookie(ITEMS_COOKIE, list.join('.'), parseInt(C.d, 10) || 365);
		} else {
			removeCookie(ITEMS_COOKIE);
		}
	}

	function allowedCat(cat) {
		return cat === 'necessary' || MC.has(cat);
	}

	function publish(name, detail) {
		var em = d.$emitter;
		if (em && typeof em.publish === 'function') {
			syncing = true;
			try {
				em.publish(name, detail);
			} catch (e) {}
			syncing = false;
		}
	}

	// Push the Mignuti decision into Shopware's cookies when they differ; publish the changed ones.
	function sync() {
		if (!MC.hasDecided()) {
			return;
		}
		var s = single();
		var changed = {};
		var any = false;
		for (var name in COOKIES) {
			if (!Object.prototype.hasOwnProperty.call(COOKIES, name)) {
				continue;
			}
			var c = COOKIES[name];
			if (c[0] === 'necessary') {
				continue; // Shopware's required cookies (session, timezone, …) are not ours to set
			}
			var want = allowedCat(c[0]) || s.indexOf(name) > -1;
			var have = getCookie(name) !== null;
			if (want !== have) {
				if (want) {
					setCookie(name, c[1] || '1', c[2] || 30);
				} else {
					removeCookie(name);
				}
				changed[name] = want;
				any = true;
			}
		}
		if (getCookie('cookie-preference') !== '1') {
			setCookie('cookie-preference', '1', parseInt(C.d, 10) || 365);
		}
		if (any) {
			publish(UPDATE, changed);
			releaseCmsVideos();
		}
	}

	// Shopware's CMS video elements (CmsGdprVideoElement) only look at their cookie on page load. Its own event
	// "CookieConfiguration_CloseOffCanvas" is no option: in 6.5 every element then loads its video WITHOUT checking the
	// cookie. → Ask each instance directly, and only when its cookie (youtube-video / vimeo-video) is set.
	function releaseCmsVideos() {
		var pm = w.PluginManager;
		var list = [];
		try {
			list = pm && typeof pm.getPluginInstances === 'function' ? pm.getPluginInstances('CmsGdprVideoElement') || [] : [];
		} catch (e) {
			list = [];
		}
		Array.prototype.forEach.call(list, function (p) {
			var name = (p && p.options && p.options.cookieName) || 'youtube-video';
			if (p && p.el && p.el.parentNode && getCookie(name) !== null && typeof p._replaceElementWithVideo === 'function') {
				try {
					p._replaceElementWithVideo();
				} catch (e) {}
			}
		});
	}

	// Third-party content that runs in THIS page and cannot be stopped without a reload: Shopware's CMS videos and
	// placeholders released by this script (scripts/iframes released by the shared script are checked there).
	var VIDEOS = { 'youtube-video': 'iframe[src*="youtube"]', 'vimeo-video': 'iframe[src*="vimeo"]' };
	var videoAllowed = {};

	function noteVideos() {
		for (var name in VIDEOS) {
			videoAllowed[name] = getCookie(name) !== null;
		}
	}

	// A video is in the page although its cookie (present at the last look) is gone, or a released placeholder is no
	// longer allowed.
	function staleContent() {
		for (var name in VIDEOS) {
			if (videoAllowed[name] && getCookie(name) === null && d.querySelector(VIDEOS[name])) {
				return true;
			}
		}
		return Array.prototype.some.call(d.querySelectorAll('.mig-cs-embed iframe[data-mig-cs-cat]'), function (f) {
			return !allowedCat(f.getAttribute('data-mig-cs-cat'));
		});
	}

	function reload() {
		if (!reloading) {
			reloading = true;
			w.setTimeout(function () { w.location.reload(); }, 300);
		}
	}

	// Back/forward cache: the shared script re-reads its cookie and may publish a change that was decided on another
	// page – that is no new decision, single consents stay. (Set on pagehide: the shared script's pageshow listener runs
	// before the one below, capture makes no difference on window.)
	var restoring = false;
	w.addEventListener('pagehide', function (e) {
		restoring = e.persisted;
	});
	w.addEventListener('pageshow', function (e) {
		if (!e.persisted) {
			return;
		}
		restoring = false;
		var stale = staleContent();
		sync();
		noteVideos();
		settleAll();
		if (stale) {
			reload();
		}
	});

	// Every new decision in the Mignuti banner/dialog replaces single consents: a cookie stays only through its
	// category (a withdrawal must also withdraw a video allowed earlier with Shopware's own button).
	var reloading = false;
	d.addEventListener('mignuti:consent:changed', function () {
		if (restoring) {
			return;
		}
		// Single consents (e.g. a CMS video loaded with Shopware's button) withdrawn now; a video counts only if it is
		// on this page (see staleContent()).
		var revoked = single().filter(function (name) {
			return COOKIES[name] && !allowedCat(COOKIES[name][0]) && !VIDEOS[name];
		});
		if (single().length) {
			writeSingle([]);
		}
		sync();
		var stale = staleContent();
		noteVideos();
		settleAll();
		// Reload so withdrawn content leaves the page (an iframe or script already running cannot be unloaded).
		if (revoked.length || stale) {
			reload();
		}
	});

	// Shopware's own buttons (CMS video "Video laden", other extensions) set a cookie of its consent and publish an
	// event: keep every such cookie whose category is not allowed as a single consent (else the next sync removes it).
	function captureSingles() {
		if (syncing) {
			return;
		}
		var s = single();
		var changed = false;
		for (var name in COOKIES) {
			if (Object.prototype.hasOwnProperty.call(COOKIES, name) && COOKIES[name][0] !== 'necessary'
				&& getCookie(name) !== null && !allowedCat(COOKIES[name][0]) && s.indexOf(name) < 0 && /^[\w-]{1,100}$/.test(name)) {
				s.push(name);
				changed = true;
			}
		}
		if (changed) {
			writeSingle(s.slice(0, 50));
		}
		noteVideos();
	}

	function hookEmitter() {
		var em = d.$emitter;
		if (em && typeof em.subscribe === 'function') {
			em.subscribe(UPDATE, captureSingles);
			em.subscribe(GDPR_VIDEO, captureSingles);
			return true;
		}
		return false;
	}

	// Shopware's triggers for its cookie settings (footer link, CMS video placeholder link) → Mignuti dialog.
	var TRIGGERS = '.js-cookie-configuration-button,[data-cookie-configuration-button],.cookie-configuration-button,a[href="#cookie-settings"],a[href="#consent-settings"]';
	d.addEventListener('click', function (e) {
		var t = e.target;
		var a = t && t.closest ? t.closest(TRIGGERS) : null;
		if (!a) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		// Inside a Bootstrap modal (e.g. the privacy policy Shopware opens as a popup): its focus trap would pull the
		// focus out of the Mignuti dialog – close the modal first, then open the dialog.
		var modal = a.closest('.modal.show');
		if (modal) {
			modal.addEventListener('hidden.bs.modal', function () { MC.open(); }, { once: true });
			var B = w.bootstrap && w.bootstrap.Modal;
			var inst = B && B.getInstance ? B.getInstance(modal) : null;
			var x = modal.querySelector('[data-bs-dismiss="modal"],[data-dismiss="modal"]');
			if (inst) {
				inst.hide();
			} else if (x) {
				x.click();
			} else {
				MC.open();
			}
			return;
		}
		MC.open();
	}, true);

	// --- Bootstrap modals (privacy policy / imprint as popup, Shopware 6.5) -----------------------------------
	// While a modal is open, the banner steps back: hidden and inert, so it covers neither the modal's text nor its
	// buttons and takes no focus. It comes back when the last modal closes and the visitor has not decided yet.
	var underModal = false;
	function bannerEl() {
		return d.getElementById('mig-consent-banner');
	}
	d.addEventListener('shown.bs.modal', function () {
		var b = bannerEl();
		if (!b || b.hidden || underModal) {
			return;
		}
		underModal = true;
		b.style.visibility = 'hidden';
		b.inert = true;
		b.setAttribute('aria-hidden', 'true');
	});
	d.addEventListener('hidden.bs.modal', function () {
		if (!underModal || d.querySelector('.modal.show')) {
			return;
		}
		underModal = false;
		var b = bannerEl();
		if (b) {
			b.style.visibility = '';
			b.inert = false;
			b.removeAttribute('aria-hidden');
		}
	});

	// --- Embed placeholders -------------------------------------------------

	function load(box) {
		var frame = box.querySelector('iframe[data-mignuti-src]');
		var ph = box.querySelector('.mig-cs-embed__ph');
		if (frame) {
			frame.setAttribute('src', frame.getAttribute('data-mignuti-src'));
			frame.removeAttribute('data-mignuti-src');
			if (frame.parentNode) {
				// "important": the head snippet hides opt-in elements without consent with !important
				frame.parentNode.style.setProperty('display', 'block', 'important');
			}
		}
		if (ph) {
			ph.style.display = 'none';
		}
		return frame;
	}

	d.addEventListener('click', function (e) {
		var t = e.target;
		var btn = t && t.closest ? t.closest('[data-mig-cs-load],[data-mig-cs-allow]') : null;
		if (!btn) {
			return;
		}
		e.preventDefault();
		var box = btn.closest('.mig-cs-embed');
		if (btn.hasAttribute('data-mig-cs-allow')) {
			MC.set(btn.getAttribute('data-mig-cs-allow'), true);
		} else if (box) {
			var frame = load(box);
			if (frame) {
				frame.setAttribute('tabindex', '0');
				try {
					frame.focus();
				} catch (err) {}
			}
		}
	});

	// --- Content added later (AJAX: variant switch, off-canvas, quick view, other extensions) -----------------------
	// HTML fetched from the shop already went through the server filter → its placeholders only need the current
	// decision. Raw iframes of YouTube/Vimeo/Google Maps – and of hosts from the service catalog (E.h: prefix → E.s
	// entry, host compared without "www.", label of the longest matching prefix) – that a script inserts without
	// consent are turned into a placeholder right away (the browser may have started the request already – the server
	// filter is the real protection; this keeps the content from staying loaded and visible). Unknown hosts: untouched.
	var E = C.e || null;
	var HOST = /^(?:https?:)?\/\/(?:www\.)?(?:youtube(?:-nocookie)?\.com\/embed\/|player\.vimeo\.com\/video\/|google\.[a-z.]{2,6}\/maps\/embed|maps\.google\.[a-z.]{2,6}\/)/i;
	var PFX = (E && E.h) || {};

	function kindOf(src) {
		return /vimeo/i.test(src) ? 'vimeo' : (/\/maps|maps\.google/i.test(src) ? 'maps' : 'youtube');
	}

	// catalog entry [key, label, category, USA 1/0] of an iframe URL, or null
	function svcOf(src) {
		var m = /^(?:https?:)?\/\/([^\/?#:]+)(?::\d+)?([^?#]*)/i.exec(src);
		if (!m || !E || !E.s) {
			return null;
		}
		var host = m[1].toLowerCase().replace(/^www\./, '');
		var target = host + m[2];
		var best = '';
		var hostHit = null;
		for (var p in PFX) {
			if (!Object.prototype.hasOwnProperty.call(PFX, p) || p.split('/')[0] !== host) {
				continue;
			}
			if (hostHit === null) {
				hostHit = PFX[p];
			}
			if (p.length > best.length && target.indexOf(p) === 0) {
				best = p;
			}
		}
		var i = best ? PFX[best] : hostHit;
		return i === null ? null : E.s[i] || null;
	}

	function blockable(src) {
		return HOST.test(src) || !!svcOf(src);
	}

	function catOf(item) {
		return (E && E.g && E.g[item]) || 'marketing';
	}

	function settle(box) {
		var frame = box.querySelector('iframe[data-mignuti-src]');
		if (frame && allowedCat(frame.getAttribute('data-mignuti-consent') || catOf(box.getAttribute('data-mig-cs-item')))) {
			load(box);
			frame.setAttribute('data-mig-cs-cat', frame.getAttribute('data-mignuti-consent') || catOf(box.getAttribute('data-mig-cs-item')));
		}
	}

	function settleAll() {
		Array.prototype.forEach.call(d.querySelectorAll('.mig-cs-embed[data-mig-cs-item]'), settle);
	}

	function mk(tag, cls, text) {
		var n = d.createElement(tag);
		if (cls) {
			n.className = cls;
		}
		if (text) {
			n.textContent = text;
		}
		return n;
	}

	// Shopware's own video element, allowed one by one with its button: its cookie is set, the category is not.
	function allowedVideo(frame) {
		var m = /\bcms-element-(youtube|vimeo)-video__video\b/.exec(frame.className || '');
		return !!m && getCookie(m[1] + '-video') !== null;
	}

	function wrap(frame) {
		if (allowedVideo(frame)) {
			return;
		}
		var src = frame.getAttribute('src') || '';
		var kind, item, cat, t;
		if (HOST.test(src)) {
			kind = kindOf(src);
			item = kind === 'maps' ? 'googlemaps' : kind;
			cat = catOf(item);
			t = E && E[kind];
		} else {
			var svc = svcOf(src);
			if (!svc) {
				return;
			}
			var gt = E.gt || [];
			item = svc[0];
			cat = svc[2];
			t = [String(gt[0] || '%s').replace('%s', svc[1]), String(gt[svc[3] ? 1 : 2] || '').replace('%s', svc[1]), gt[3] || ''];
		}
		if (cat === 'necessary' || allowedCat(cat) || !E || !t || frame.closest('.mig-cs-embed') || frame.hasAttribute('data-mig-cs-skip')) {
			return;
		}
		frame.setAttribute('data-mignuti-src', src);
		frame.setAttribute('data-mignuti-consent', cat);
		frame.removeAttribute('src');
		try {
			frame.contentWindow && frame.contentWindow.location.replace('about:blank');
		} catch (e) {}
		var box = mk('div', 'mig-cs-embed');
		box.setAttribute('data-mig-cs-item', item);
		box.setAttribute('data-nosnippet', '');
		var ph = mk('div', 'mig-cs-embed__ph mig-consent-optout-' + cat);
		var p1 = mk('p');
		p1.appendChild(mk('strong', '', t[0]));
		ph.appendChild(p1);
		ph.appendChild(mk('p', '', t[1]));
		var b = mk('button', 'mig-cs-embed__btn', t[2]);
		b.type = 'button';
		b.setAttribute('data-mig-cs-load', '');
		ph.appendChild(b);
		var p3 = mk('p');
		var a = mk('button', 'mig-cs-embed__link', (E.a || '').replace('%s', (E.c && E.c[cat]) || cat));
		a.type = 'button';
		a.setAttribute('data-mig-cs-allow', cat);
		p3.appendChild(a);
		ph.appendChild(p3);
		var inner = mk('div', 'mig-consent-optin-' + cat);
		frame.parentNode.insertBefore(box, frame);
		inner.appendChild(frame);
		box.appendChild(ph);
		box.appendChild(inner);
	}

	function scanNode(n) {
		if (n.nodeType !== 1) {
			return;
		}
		if (n.tagName === 'IFRAME') {
			if (blockable(n.getAttribute('src') || '')) {
				wrap(n);
			}
			return;
		}
		if (n.matches && n.matches('.mig-cs-embed[data-mig-cs-item]')) {
			settle(n);
			return;
		}
		if (!n.querySelector) {
			return;
		}
		Array.prototype.forEach.call(n.querySelectorAll('.mig-cs-embed[data-mig-cs-item]'), settle);
		Array.prototype.forEach.call(n.querySelectorAll('iframe[src]'), function (f) {
			if (blockable(f.getAttribute('src') || '')) {
				wrap(f);
			}
		});
	}

	if (w.MutationObserver && d.body) {
		new MutationObserver(function (list) {
			for (var i = 0; i < list.length; i++) {
				var added = list[i].addedNodes;
				for (var j = 0; j < added.length; j++) {
					scanNode(added[j]);
				}
			}
		}).observe(d.body, { childList: true, subtree: true });
	}
	// iframes the server filter could not see (inserted by inline scripts before this one ran)
	if (E) {
		Array.prototype.forEach.call(d.querySelectorAll('iframe[src]'), function (f) {
			if (blockable(f.getAttribute('src') || '')) {
				wrap(f);
			}
		});
	}

	// Shopware's storefront script (with document.$emitter) is deferred in <head> and has run before this one.
	if (!hookEmitter()) {
		d.addEventListener('DOMContentLoaded', hookEmitter);
	}
	sync();
	noteVideos();
})(window, document);
