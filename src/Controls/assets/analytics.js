/*!
 * prado-analytics tracker
 *
 * Adds what only the browser knows to the hit the server recorded for this page: the screen
 * and viewport, the time zone, the engaged time, the scroll depth, the web vitals, events and,
 * where the page is configured for them, heat-map points.
 *
 * The page sets window.PradoAnalyticsConfig = {url, key, path, heat} before this file runs.
 * The public interface is window.PradoAnalytics:
 *
 *   PradoAnalytics.event('sign_up', {label: 'newsletter', value: 1, category: 'forms', params: {plan: 'pro'}})
 *   PradoAnalytics.page('/checkout/step-2', 'Checkout: shipping')   // a virtual page view
 *   PradoAnalytics.flush()
 *
 * An element with data-analytics-event="name" raises that event when it is clicked; its
 * data-analytics-label, data-analytics-value and data-analytics-category fill the event in.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 * @since 0.1.0
 */
(function (window, document) {
	'use strict';

	if (window.PradoAnalytics && window.PradoAnalytics.loaded) {
		return;
	}

	var KIND_CLICK = 1, KIND_MOVE = 2;
	var MAX_EVENTS = 150, MAX_POINTS = 4000, MAX_MOVES = 1500, MAX_ERRORS = 5;
	var FLUSH_MS = 10000, MOVE_MS = 120, IDLE_MS = 30000;
	var DOWNLOADS = /\.(?:pdf|zip|gz|tgz|rar|7z|dmg|pkg|exe|msi|apk|csv|xlsx?|docx?|pptx?|txt|rtf|mp3|mp4|mov|avi|wav|epub|ics)(?:$|[?#])/i;
	var INTERACTIVE = 'a,button,input,select,textarea,label,summary,[role="button"],[role="link"],[role="tab"],[onclick]';

	var config = null;
	var queue = {events: [], points: []};
	var sent = {events: 0, points: 0, moves: 0, errors: 0};
	var state = {
		clientSent: false,
		engaged: 0,
		activeSince: 0,
		lastActivity: 0,
		engagedSent: -1,
		scrollPercent: 0,
		scrollDepth: 0,
		scrollSent: -1,
		vitals: {},
		vitalsDirty: false,
		lastMove: 0,
		clicks: [],
		busy: false
	};

	function now() {
		return Date.now();
	}

	function isOwnUi(event) {
		var path = event.composedPath ? event.composedPath() : [];
		for (var i = 0; i < path.length; i++) {
			if (path[i] && path[i].hasAttribute && path[i].hasAttribute('data-prado-analytics-ui')) {
				return true;
			}
		}
		return false;
	}

	function pageWidth() {
		return Math.max(document.documentElement.scrollWidth, document.documentElement.clientWidth, 1);
	}

	function pageHeight() {
		var body = document.body || document.documentElement;
		return Math.max(document.documentElement.scrollHeight, body.scrollHeight, document.documentElement.clientHeight, 1);
	}

	/* ---- engaged time: the page is visible, focused and the visitor was active recently ---- */

	function isActive() {
		return document.visibilityState === 'visible' && document.hasFocus();
	}

	function settleEngaged() {
		var t = now();
		if (state.activeSince) {
			var until = Math.min(t, state.lastActivity + IDLE_MS);
			if (until > state.activeSince) {
				state.engaged += until - state.activeSince;
			}
		}
		state.activeSince = isActive() ? t : 0;
	}

	function noteActivity() {
		var t = now();
		if (state.activeSince && t - state.lastActivity > IDLE_MS) {
			settleEngaged();
		}
		state.lastActivity = t;
		if (!state.activeSince && isActive()) {
			state.activeSince = t;
		}
	}

	/* ---- scroll depth ---- */

	function noteScroll() {
		var bottom = Math.round((window.scrollY || window.pageYOffset || 0) + window.innerHeight);
		var height = pageHeight();
		state.scrollDepth = Math.max(state.scrollDepth, Math.min(bottom, height));
		state.scrollPercent = Math.max(state.scrollPercent, Math.min(100, Math.round(bottom / height * 100)));
	}

	/* ---- web vitals ---- */

	function setVital(name, value) {
		value = Math.round(value);
		if (isFinite(value) && value >= 0 && state.vitals[name] !== value) {
			state.vitals[name] = value;
			state.vitalsDirty = true;
		}
	}

	function observe(type, callback, options) {
		try {
			var observer = new PerformanceObserver(function (list) {
				list.getEntries().forEach(callback);
			});
			var init = {type: type, buffered: true};
			for (var key in options || {}) {
				init[key] = options[key];
			}
			observer.observe(init);
		} catch (e) {
			// The entry type is not supported by this browser.
		}
	}

	function watchVitals() {
		if (!window.PerformanceObserver || !window.performance) {
			return;
		}
		var navigation = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
		if (navigation) {
			setVital('ttfb', navigation.responseStart);
			var loaded = function () {
				setTimeout(function () {
					if (navigation.loadEventEnd > 0) {
						setVital('load', navigation.loadEventEnd);
					}
				}, 0);
			};
			if (document.readyState === 'complete') {
				loaded();
			} else {
				window.addEventListener('load', loaded);
			}
		}
		observe('paint', function (entry) {
			if (entry.name === 'first-contentful-paint') {
				setVital('fcp', entry.startTime);
			}
		});
		observe('largest-contentful-paint', function (entry) {
			setVital('lcp', entry.startTime);
		});
		// Cumulative layout shift: the largest session window, as the Core Web Vitals define it.
		var windowValue = 0, windowStart = 0, windowLast = 0, worst = 0;
		observe('layout-shift', function (entry) {
			if (entry.hadRecentInput) {
				return;
			}
			if (windowValue && entry.startTime - windowLast < 1000 && entry.startTime - windowStart < 5000) {
				windowValue += entry.value;
			} else {
				windowValue = entry.value;
				windowStart = entry.startTime;
			}
			windowLast = entry.startTime;
			if (windowValue > worst) {
				worst = windowValue;
				setVital('cls', worst * 1000);
			}
		});
		// Interaction to next paint: the longest interaction of the page.
		var longest = 0;
		observe('event', function (entry) {
			if (entry.interactionId && entry.duration > longest) {
				longest = entry.duration;
				setVital('inp', longest);
			}
		}, {durationThreshold: 40});
	}

	/* ---- events ---- */

	function text(value, length) {
		return value === undefined || value === null ? '' : String(value).slice(0, length || 255);
	}

	function trackEvent(name, options) {
		if (!config || sent.events >= MAX_EVENTS || !name) {
			return false;
		}
		options = options || {};
		var event = {n: text(name, 64)};
		if (options.category) {
			event.c = text(options.category, 64);
		}
		if (options.label) {
			event.l = text(options.label);
		}
		if (typeof options.value === 'number' && isFinite(options.value)) {
			event.v = options.value;
		}
		if (options.params && typeof options.params === 'object') {
			event.p = options.params;
		}
		queue.events.push(event);
		sent.events++;
		if (queue.events.length >= 20) {
			flush();
		}
		return true;
	}

	function linkLabel(link) {
		return (link.host + link.pathname).slice(0, 255);
	}

	function onClickEvents(event) {
		var target = event.target && event.target.closest ? event.target : null;
		if (!target) {
			return;
		}
		var marked = target.closest('[data-analytics-event]');
		if (marked) {
			var value = parseFloat(marked.getAttribute('data-analytics-value'));
			trackEvent(marked.getAttribute('data-analytics-event'), {
				label: marked.getAttribute('data-analytics-label') || '',
				category: marked.getAttribute('data-analytics-category') || '',
				value: isNaN(value) ? undefined : value
			});
		}
		var link = target.closest('a[href]');
		if (!link || !/^https?:$/.test(link.protocol)) {
			return;
		}
		if (link.hasAttribute('download') || DOWNLOADS.test(link.pathname)) {
			trackEvent('file_download', {category: 'downloads', label: linkLabel(link)});
		} else if (link.host !== location.host) {
			trackEvent('outbound_click', {category: 'outbound', label: linkLabel(link)});
			flush();
		}
	}

	function onSubmit(event) {
		var form = event.target;
		if (!form || form.tagName !== 'FORM' || isOwnUi(event)) {
			return;
		}
		var label = form.getAttribute('data-analytics-label') || form.id || form.getAttribute('name') || '';
		trackEvent('form_submit', {category: 'forms', label: label});
		flush();
	}

	function onError(event) {
		if (sent.errors >= MAX_ERRORS) {
			return;
		}
		sent.errors++;
		var file = text(event.filename || '', 120).replace(/^https?:\/\/[^/]+/, '');
		trackEvent('js_error', {category: 'errors', label: text(event.message, 160) + (file ? ' @ ' + file + ':' + (event.lineno || 0) : '')});
	}

	/* ---- heat-map points ---- */

	function collects(kind) {
		return !!config && config.heat.indexOf(kind) !== -1;
	}

	function isUnique(selector) {
		try {
			return document.querySelectorAll(selector).length === 1;
		} catch (e) {
			return false;
		}
	}

	function selectorOf(element) {
		var parts = [];
		for (var node = element; node && node.nodeType === 1 && node !== document.documentElement; node = node.parentElement) {
			if (node.id && /^[A-Za-z][\w-]*$/.test(node.id) && isUnique('#' + node.id)) {
				parts.unshift('#' + node.id);
				break;
			}
			if (node === document.body) {
				parts.unshift('body');
				break;
			}
			var tag = node.tagName.toLowerCase();
			var index = 1;
			for (var sibling = node.previousElementSibling; sibling; sibling = sibling.previousElementSibling) {
				if (sibling.tagName === node.tagName) {
					index++;
				}
			}
			parts.unshift(tag + ':nth-of-type(' + index + ')');
			if (parts.length > 8) {
				return '';
			}
		}
		var selector = parts.join('>');
		return selector.length <= 255 && isUnique(selector) ? selector : '';
	}

	function addPoint(point) {
		if (sent.points >= MAX_POINTS) {
			return;
		}
		queue.points.push(point);
		sent.points++;
		if (queue.points.length >= 60) {
			flush();
		}
	}

	function onClickHeat(event) {
		var x = Math.round(event.pageX), y = Math.round(event.pageY);
		var target = event.target && event.target.closest ? (event.target.closest(INTERACTIVE) || event.target) : null;
		var selector = target ? selectorOf(target) : '';
		if (collects('click')) {
			if (selector) {
				var box = target.getBoundingClientRect();
				var ex = box.width > 0 ? Math.floor((event.clientX - box.left) / box.width * 100) : 50;
				var ey = box.height > 0 ? Math.floor((event.clientY - box.top) / box.height * 100) : 50;
				addPoint([KIND_CLICK, x, y, selector, Math.max(0, Math.min(99, ex)), Math.max(0, Math.min(99, ey))]);
			} else {
				addPoint([KIND_CLICK, x, y]);
			}
		}
		// Three clicks within a second in one small area mean the page did not respond as expected.
		var t = now();
		state.clicks = state.clicks.filter(function (click) {
			return t - click.t < 1000 && Math.abs(click.x - x) < 30 && Math.abs(click.y - y) < 30;
		});
		state.clicks.push({t: t, x: x, y: y});
		if (state.clicks.length === 3) {
			trackEvent('rage_click', {category: 'frustration', label: selector || (x + ',' + y)});
		}
	}

	function onMove(event) {
		var t = now();
		if (t - state.lastMove < MOVE_MS || sent.moves >= MAX_MOVES) {
			return;
		}
		state.lastMove = t;
		sent.moves++;
		addPoint([KIND_MOVE, Math.round(event.pageX), Math.round(event.pageY)]);
	}

	/* ---- sending ---- */

	function post(body, onReply) {
		var payload = JSON.stringify(body);
		if (!onReply && navigator.sendBeacon) {
			try {
				if (navigator.sendBeacon(config.url, payload)) {
					return;
				}
			} catch (e) {
				// Fall through to fetch.
			}
		}
		if (!window.fetch) {
			return;
		}
		fetch(config.url, {
			method: 'POST',
			body: payload,
			keepalive: payload.length < 60000,
			credentials: 'same-origin',
			headers: {'Content-Type': 'text/plain;charset=UTF-8'}
		}).then(function (response) {
			return onReply && response.status === 200 ? response.json() : null;
		}).then(function (reply) {
			if (onReply) {
				onReply(reply);
			}
		}).catch(function () {
			if (onReply) {
				onReply(null);
			}
		});
	}

	function collect(force) {
		if (!config || !config.key) {
			return null;
		}
		settleEngaged();
		noteScroll();
		var body = {k: config.key};
		var changed = false;
		if (!state.clientSent) {
			var zone = '';
			try {
				zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
			} catch (e) {
				// No time zone.
			}
			body.c = {
				sw: screen.width, sh: screen.height,
				vw: window.innerWidth, vh: window.innerHeight,
				tz: zone, t: text(document.title)
			};
			state.clientSent = true;
			changed = true;
		}
		var engaged = Math.round(state.engaged);
		if (engaged - state.engagedSent >= (force ? 1 : 1000) || state.scrollPercent !== state.scrollSent) {
			body.p = {e: engaged, s: state.scrollPercent};
			if (collects('scroll')) {
				body.p.d = state.scrollDepth;
			}
			state.engagedSent = engaged;
			state.scrollSent = state.scrollPercent;
			changed = true;
		}
		if (state.vitalsDirty) {
			body.v = state.vitals;
			state.vitalsDirty = false;
			changed = true;
		}
		if (queue.events.length) {
			body.e = queue.events;
			queue.events = [];
			changed = true;
		}
		if (queue.points.length || body.p) {
			body.h = {w: pageWidth(), vw: window.innerWidth, pts: queue.points};
			queue.points = [];
		}
		return changed || (body.h && body.h.pts.length) ? body : null;
	}

	function flush(force) {
		if (state.busy) {
			return;
		}
		var body = collect(force);
		if (body) {
			post(body);
		}
	}

	function virtualPage(path, title) {
		if (!config || !config.key || state.busy || typeof path !== 'string' || path.charAt(0) !== '/') {
			return false;
		}
		var body = collect(true) || {k: config.key};
		body.n = {p: path.slice(0, 255), t: text(title === undefined ? document.title : title)};
		state.busy = true;
		post(body, function (reply) {
			state.busy = false;
			if (reply && reply.k) {
				config.key = reply.k;
				config.path = path;
				state.engaged = 0;
				state.engagedSent = -1;
				state.activeSince = isActive() ? now() : 0;
				state.scrollPercent = state.scrollDepth = 0;
				state.scrollSent = -1;
				state.clientSent = true;
				sent = {events: 0, points: 0, moves: 0, errors: 0};
				noteScroll();
			}
		});
		return true;
	}

	/* ---- start ---- */

	function start() {
		var given = window.PradoAnalyticsConfig;
		if (config || !given || !given.url || !given.key) {
			return;
		}
		config = {url: given.url, key: given.key, path: given.path || location.pathname, heat: given.heat || []};
		state.lastActivity = now();
		state.activeSince = isActive() ? now() : 0;
		noteScroll();
		watchVitals();

		['pointerdown', 'keydown', 'scroll', 'pointermove', 'touchstart', 'wheel'].forEach(function (type) {
			window.addEventListener(type, noteActivity, {passive: true, capture: true});
		});
		window.addEventListener('scroll', noteScroll, {passive: true});
		window.addEventListener('resize', noteScroll, {passive: true});
		window.addEventListener('focus', settleEngaged);
		window.addEventListener('blur', settleEngaged);
		document.addEventListener('click', function (event) {
			if (isOwnUi(event)) {
				return;
			}
			onClickEvents(event);
			if (config.heat.length) {
				onClickHeat(event);
			}
		}, true);
		document.addEventListener('submit', onSubmit, true);
		window.addEventListener('error', onError);
		if (collects('move')) {
			document.addEventListener('pointermove', function (event) {
				if (event.pointerType === 'mouse' && !isOwnUi(event)) {
					onMove(event);
				}
			}, {passive: true});
		}
		document.addEventListener('visibilitychange', function () {
			if (document.visibilityState === 'hidden') {
				flush(true);
			} else {
				settleEngaged();
			}
		});
		window.addEventListener('pagehide', function () {
			flush(true);
		});
		setInterval(function () {
			if (document.visibilityState === 'visible') {
				flush();
			}
		}, FLUSH_MS);
		setTimeout(flush, 800);
	}

	window.PradoAnalytics = {
		loaded: true,
		event: trackEvent,
		page: virtualPage,
		flush: function () {
			flush(true);
		},
		getPath: function () {
			return config ? config.path : null;
		},
		isTracking: function () {
			return !!config;
		}
	};

	function boot() {
		if (document.prerendering) {
			document.addEventListener('prerenderingchange', start, {once: true});
		} else {
			start();
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})(window, document);
