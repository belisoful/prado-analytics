/*!
 * prado-analytics manager
 *
 * The on-page manager for a user who views the reports: a movable pill that opens a menu, and
 * a tray that slides in from the bottom or a side with the numbers of the current page. The
 * menu and the tray turn the heat-map overlays on and off: clicks, pointer movement and scroll
 * reach, drawn over the page from the cells the report service returns.
 *
 * The page sets window.PradoAnalyticsManagerConfig = {url, optOutUrl, path, dashboard, tracking,
 * optedOut, heatMaps, token} before this file runs. Everything is rendered inside one shadow
 * root, so the styles of the page and of the manager do not reach each other. The tracker
 * ignores events inside the host element, which carries data-prado-analytics-ui.
 *
 * window.PradoAnalyticsManager exposes openTray(), closeTray(), setLayer(name, on),
 * setDock(side) and refresh() for scripts and tests.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 * @since 0.1.0
 */
(function (window, document) {
	'use strict';

	if (window.PradoAnalyticsManager) {
		return;
	}

	var STORE_KEY = 'pradoAnalyticsManager';
	var SVG = 'http://www.w3.org/2000/svg';
	var KINDS = {click: 1, move: 2, scroll: 3};
	var LAYERS = [
		{name: 'click', label: 'Click heat map'},
		{name: 'move', label: 'Movement heat map'},
		{name: 'scroll', label: 'Scroll reach'}
	];
	var RANGES = [['today', 'Today'], ['7d', 'Last 7 days'], ['28d', 'Last 28 days'], ['90d', 'Last 90 days']];
	var DEVICES = [['', 'All widths'], ['0', 'Wide (1024 px and up)'], ['1', 'Medium (640 to 1023 px)'], ['2', 'Narrow (under 640 px)']];
	// One hue, light to dark: the sequential ramp of the charts.
	var RAMP = ['#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e'];

	var CSS = [
		':host{all:initial;position:fixed;top:0;left:0;width:0;height:0;z-index:2147483000;',
		'--surface:#ffffff;--plane:#f9f9f9;--ink:#191919;--ink2:#666666;--line:#e7e7e7;--axis:#c2c2c2;--accent:#257de0;--accent-ink:#ffffff;--wash:rgba(37,125,224,.10);--ring:rgba(11,11,11,.10);--shadow:0 8px 28px rgba(0,0,0,.18);--scrim:rgba(255,255,255,.55);',
		'font:13px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);color-scheme:light}',
		'@media (prefers-color-scheme:dark){:host{--surface:#191919;--plane:#0b0b0b;--ink:#efefef;--ink2:#9c9c9c;--line:#303030;--axis:#474747;--accent:#338ced;--wash:rgba(51,140,237,.14);--ring:rgba(255,255,255,.10);--shadow:0 8px 28px rgba(0,0,0,.6);--scrim:rgba(11,11,11,.55);color-scheme:dark}}',
		'*{box-sizing:border-box}',
		'button,select,input{font:inherit;color:inherit}',
		'button{cursor:pointer}',
		':focus-visible{outline:2px solid var(--accent);outline-offset:2px}',
		'.heat{position:fixed;inset:0;width:100vw;height:100vh;pointer-events:none;display:none}',
		'.heat.on{display:block;background:var(--scrim)}',
		'.outline{position:fixed;pointer-events:none;border:2px solid var(--accent);border-radius:4px;background:var(--wash);display:none}',
		'.pill{position:fixed;display:flex;align-items:center;gap:8px;height:36px;padding:0 12px 0 10px;border-radius:18px;border:1px solid var(--ring);background:var(--surface);box-shadow:var(--shadow);touch-action:none;user-select:none;-webkit-user-select:none;white-space:nowrap}',
		'.pill.dragging{cursor:grabbing;opacity:.92}',
		'.pill .dot{width:8px;height:8px;border-radius:50%;background:var(--axis)}',
		'.pill .dot.live{background:#0aac23}',
		'.pill b{font-weight:600}',
		'.pill span.sub{color:var(--ink2)}',
		'.pill .on{margin-left:2px;padding:1px 6px;border-radius:9px;background:var(--wash);color:var(--ink);font-size:11px}',
		'.menu{position:fixed;min-width:248px;max-width:320px;padding:6px;border-radius:10px;border:1px solid var(--ring);background:var(--surface);box-shadow:var(--shadow);display:none}',
		'.menu.open{display:block}',
		'.menu h2{margin:4px 8px 2px;font-size:11px;font-weight:600;color:var(--ink2);text-transform:none}',
		'.menu .path{margin:0 8px 6px;color:var(--ink2);font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
		'.menu hr{border:0;border-top:1px solid var(--line);margin:6px 2px}',
		'.item{display:flex;align-items:center;gap:8px;width:100%;padding:7px 8px;border:0;border-radius:6px;background:none;text-align:left}',
		'.item:hover,.item:focus-visible{background:var(--plane)}',
		'.item[disabled]{color:var(--ink2);cursor:default;background:none}',
		'.item .check{flex:none;width:16px;height:16px;border-radius:4px;border:1.5px solid var(--axis);display:grid;place-items:center}',
		'.item[aria-checked="true"] .check{background:var(--accent);border-color:var(--accent)}',
		'.item[aria-checked="true"] .check::after{content:"";width:8px;height:4px;border-left:2px solid var(--accent-ink);border-bottom:2px solid var(--accent-ink);transform:rotate(-45deg) translate(1px,-1px)}',
		'.item .radio{border-radius:50%}',
		'.item[aria-checked="true"] .radio::after{width:6px;height:6px;border:0;border-radius:50%;background:var(--accent-ink);transform:none}',
		'.item .hint{margin-left:auto;color:var(--ink2);font-size:12px}',
		'.tray{position:fixed;display:flex;flex-direction:column;background:var(--surface);border:1px solid var(--ring);box-shadow:var(--shadow);transition:transform .22s ease;visibility:hidden}',
		'.tray.bottom{left:0;right:0;bottom:0;height:min(336px,60vh);border-width:1px 0 0;transform:translateY(105%)}',
		'.tray.left{left:0;top:0;bottom:0;width:min(360px,92vw);border-width:0 1px 0 0;transform:translateX(-105%)}',
		'.tray.right{right:0;top:0;bottom:0;width:min(360px,92vw);border-width:0 0 0 1px;transform:translateX(105%)}',
		'.tray.open{transform:none;visibility:visible}',
		'@media (prefers-reduced-motion:reduce){.tray{transition:none}}',
		'.bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;padding:10px 14px;border-bottom:1px solid var(--line)}',
		'.bar h1{margin:0;font-size:14px;font-weight:600}',
		'.bar .path{color:var(--ink2);max-width:36ch;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
		'.bar .grow{flex:1}',
		'select{height:28px;padding:0 8px;border-radius:6px;border:1px solid var(--line);background:var(--surface)}',
		'.icon{width:28px;height:28px;border-radius:6px;border:1px solid transparent;background:none;display:grid;place-items:center;color:var(--ink2)}',
		'.icon:hover{background:var(--plane);color:var(--ink)}',
		'.icon[aria-pressed="true"]{border-color:var(--line);background:var(--plane);color:var(--ink)}',
		'.icon svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}',
		'.body{flex:1;overflow:auto;padding:12px 14px 16px;display:grid;gap:14px 20px;align-content:start}',
		'.tray.bottom .body{grid-template-columns:minmax(200px,1fr) minmax(280px,1.6fr) repeat(2,minmax(200px,1fr))}',
		'@media (max-width:900px){.tray.bottom .body{grid-template-columns:1fr 1fr}}',
		'@media (max-width:560px){.tray.bottom .body{grid-template-columns:1fr}}',
		'section h3{margin:0 0 8px;font-size:12px;font-weight:600;color:var(--ink2)}',
		'.toggles{display:grid;gap:2px}',
		'.toggles .item{padding:6px 4px}',
		'.field{display:grid;gap:4px;margin-top:10px;color:var(--ink2);font-size:12px}',
		'input[type=range]{width:100%;accent-color:var(--accent)}',
		'.scale{margin-top:10px;font-size:11px;color:var(--ink2)}',
		'.scale i{display:block;height:8px;border-radius:4px;margin-bottom:3px}',
		'.scale div{display:flex;justify-content:space-between}',
		'.tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(92px,1fr));gap:8px}',
		'.tile{padding:8px 10px;border-radius:8px;background:var(--plane)}',
		'.tile .label{font-size:11px;color:var(--ink2)}',
		'.tile .value{font-size:18px;font-weight:600;line-height:1.25}',
		'.spark{margin-top:10px;position:relative}',
		'.spark svg{display:block;width:100%;height:64px;overflow:visible}',
		'.spark .cap{display:flex;justify-content:space-between;font-size:11px;color:var(--ink2);font-variant-numeric:tabular-nums}',
		'.tip{position:absolute;top:-6px;transform:translate(-50%,-100%);padding:4px 8px;border-radius:6px;background:var(--ink);color:var(--surface);font-size:11px;white-space:nowrap;pointer-events:none;display:none}',
		'.tip b{font-weight:600;margin-right:6px}',
		'.rows{display:grid;gap:6px;margin:0;padding:0;list-style:none}',
		'.rows li{display:grid;grid-template-columns:1fr auto;gap:2px 8px;align-items:baseline}',
		'.rows .name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
		'.rows .num{font-variant-numeric:tabular-nums;font-weight:600}',
		'.rows .meter{grid-column:1/-1;height:4px;border-radius:2px;background:var(--wash)}',
		'.rows .meter i{display:block;height:100%;border-radius:2px;background:var(--accent)}',
		'.rows li[tabindex]{cursor:default;border-radius:4px}',
		'.empty,.error{color:var(--ink2);margin:0}',
		'.error{color:var(--ink)}',
		'.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}'
	].join('');

	var config = null;
	var root = null;
	var ui = {};
	var state = {x: null, y: null, dock: 'bottom', tray: false, layers: {click: false, move: false, scroll: false}, range: '28d', device: '', opacity: 0.8};
	var data = {page: null, heat: {}, realtime: null, error: ''};
	var frame = 0;
	var elements = {};

	/* ---- small helpers ---- */

	function el(tag, attributes, children) {
		var node = document.createElement(tag);
		for (var name in attributes || {}) {
			if (name === 'text') {
				node.textContent = attributes[name];
			} else if (name === 'class') {
				node.className = attributes[name];
			} else {
				node.setAttribute(name, attributes[name]);
			}
		}
		(children || []).forEach(function (child) {
			node.appendChild(child);
		});
		return node;
	}

	function svg(tag, attributes) {
		var node = document.createElementNS(SVG, tag);
		for (var name in attributes || {}) {
			node.setAttribute(name, attributes[name]);
		}
		return node;
	}

	function icon(path) {
		var node = svg('svg', {viewBox: '0 0 16 16', 'aria-hidden': 'true'});
		node.appendChild(svg('path', {d: path}));
		return node;
	}

	function compact(value) {
		value = Number(value) || 0;
		if (value >= 1e6) {
			return (value / 1e6).toFixed(value >= 1e7 ? 0 : 1) + 'M';
		}
		if (value >= 1e4) {
			return (value / 1e3).toFixed(value >= 1e5 ? 0 : 1) + 'K';
		}
		return Math.round(value).toLocaleString();
	}

	function duration(ms) {
		var seconds = Math.round((Number(ms) || 0) / 1000);
		if (seconds < 60) {
			return seconds + 's';
		}
		return Math.floor(seconds / 60) + 'm ' + (seconds % 60) + 's';
	}

	function percent(fraction) {
		return Math.round((Number(fraction) || 0) * 100) + '%';
	}

	function load() {
		try {
			var saved = JSON.parse(localStorage.getItem(STORE_KEY) || '{}');
			['x', 'y', 'dock', 'tray', 'range', 'device', 'opacity'].forEach(function (key) {
				if (saved[key] !== undefined && saved[key] !== null) {
					state[key] = saved[key];
				}
			});
			LAYERS.forEach(function (layer) {
				state.layers[layer.name] = !!(saved.layers && saved.layers[layer.name]);
			});
		} catch (e) {
			// Storage is not available; the defaults stand.
		}
		if (['bottom', 'left', 'right'].indexOf(state.dock) === -1) {
			state.dock = 'bottom';
		}
	}

	function save() {
		try {
			localStorage.setItem(STORE_KEY, JSON.stringify(state));
		} catch (e) {
			// Storage is not available.
		}
	}

	function request(report, params) {
		var url = config.url + (config.url.indexOf('?') === -1 ? '?' : '&') + 'r=' + encodeURIComponent(report);
		for (var name in params) {
			if (params[name] !== '' && params[name] !== null && params[name] !== undefined) {
				url += '&' + encodeURIComponent(name) + '=' + encodeURIComponent(params[name]);
			}
		}
		return fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(function (response) {
			if (!response.ok) {
				throw new Error(response.status === 403 ? 'You are not allowed to view the reports.' : 'The report could not be loaded (' + response.status + ').');
			}
			return response.json();
		}).then(function (reply) {
			return reply.data;
		});
	}

	/* ---- heat-map overlay ---- */

	function isDark() {
		return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
	}

	function rampColors() {
		var colors = isDark() ? RAMP.slice().reverse() : RAMP;
		return colors.map(function (hex) {
			return [parseInt(hex.slice(1, 3), 16), parseInt(hex.slice(3, 5), 16), parseInt(hex.slice(5, 7), 16)];
		});
	}

	function rampAt(colors, t) {
		var position = Math.max(0, Math.min(1, t)) * (colors.length - 1);
		var index = Math.min(colors.length - 2, Math.floor(position));
		var mix = position - index;
		return [0, 1, 2].map(function (channel) {
			return Math.round(colors[index][channel] + (colors[index + 1][channel] - colors[index][channel]) * mix);
		});
	}

	function pageWidth() {
		return Math.max(document.documentElement.scrollWidth, document.documentElement.clientWidth, 1);
	}

	function findElement(selector) {
		if (!(selector in elements)) {
			try {
				elements[selector] = document.querySelector(selector);
			} catch (e) {
				elements[selector] = null;
			}
		}
		return elements[selector];
	}

	function cellPoint(cell) {
		if (cell.s) {
			var element = findElement(cell.s);
			if (!element) {
				return null;
			}
			var box = element.getBoundingClientRect();
			if (!box.width && !box.height) {
				return null;
			}
			return [box.left + (cell.x + 0.5) / 100 * box.width, box.top + (cell.y + 0.5) / 100 * box.height];
		}
		return [(cell.x + 0.5) / 100 * pageWidth() - window.scrollX, cell.y * 20 + 10 - window.scrollY];
	}

	function drawPoints(context, heat, radius) {
		if (!heat || !heat.cells.length) {
			return;
		}
		var width = window.innerWidth, height = window.innerHeight;
		heat.cells.forEach(function (cell) {
			var point = cellPoint(cell);
			if (!point || point[0] < -radius || point[1] < -radius || point[0] > width + radius || point[1] > height + radius) {
				return;
			}
			var gradient = context.createRadialGradient(point[0], point[1], 0, point[0], point[1], radius);
			gradient.addColorStop(0, 'rgba(0,0,0,1)');
			gradient.addColorStop(1, 'rgba(0,0,0,0)');
			context.globalAlpha = Math.min(1, 0.18 + 0.82 * cell.n / heat.max);
			context.fillStyle = gradient;
			context.fillRect(point[0] - radius, point[1] - radius, radius * 2, radius * 2);
		});
		context.globalAlpha = 1;
	}

	function colorize(context, width, height) {
		var image = context.getImageData(0, 0, width, height);
		var pixels = image.data;
		var colors = rampColors();
		var palette = [];
		for (var i = 0; i < 256; i++) {
			palette.push(rampAt(colors, i / 255));
		}
		for (var offset = 0; offset < pixels.length; offset += 4) {
			var alpha = pixels[offset + 3];
			if (alpha) {
				var color = palette[alpha];
				pixels[offset] = color[0];
				pixels[offset + 1] = color[1];
				pixels[offset + 2] = color[2];
				pixels[offset + 3] = Math.round(Math.min(255, 70 + alpha * 0.73) * state.opacity);
			}
		}
		context.putImageData(image, 0, 0);
	}

	function drawScroll(context, heat) {
		if (!heat || !heat.total) {
			return;
		}
		var counts = {};
		var deepest = 0;
		heat.cells.forEach(function (cell) {
			counts[cell.y] = (counts[cell.y] || 0) + cell.n;
			deepest = Math.max(deepest, cell.y);
		});
		var colors = rampColors();
		var reached = heat.total;
		var marks = [0.75, 0.5, 0.25];
		var width = window.innerWidth;
		context.font = '12px system-ui, -apple-system, "Segoe UI", sans-serif';
		for (var band = 0; band <= deepest; band++) {
			var share = reached / heat.total;
			var top = band * 100 - window.scrollY;
			if (top < window.innerHeight && top + 100 > 0) {
				var color = rampAt(colors, share);
				context.fillStyle = 'rgba(' + color.join(',') + ',' + (0.5 * state.opacity).toFixed(3) + ')';
				// A strip down the right edge keeps the page readable under the reach map.
				context.fillRect(width - 28, top, 28, 100);
			}
			reached -= counts[band] || 0;
			var next = reached / heat.total;
			while (marks.length && next < marks[0]) {
				var mark = marks.shift();
				var y = (band + 1) * 100 - window.scrollY;
				if (y > 0 && y < window.innerHeight) {
					var ink = isDark() ? '#efefef' : '#191919';
					context.strokeStyle = ink;
					context.lineWidth = 1.5;
					context.setLineDash([6, 4]);
					context.beginPath();
					context.moveTo(0, y);
					context.lineTo(width, y);
					context.stroke();
					context.setLineDash([]);
					var label = Math.round(mark * 100) + '% of views reach this line';
					var labelWidth = context.measureText(label).width + 12;
					context.fillStyle = ink;
					context.fillRect(8, y - 20, labelWidth, 18);
					context.fillStyle = isDark() ? '#191919' : '#ffffff';
					context.fillText(label, 14, y - 7);
				}
			}
		}
	}

	function draw() {
		frame = 0;
		var canvas = ui.heat;
		var on = LAYERS.some(function (layer) {
			return state.layers[layer.name];
		});
		canvas.classList.toggle('on', on);
		if (!on) {
			return;
		}
		var width = window.innerWidth, height = window.innerHeight;
		// Half resolution: a heat map is soft, and the colorize pass touches every pixel.
		var scale = 0.5;
		canvas.width = Math.ceil(width * scale);
		canvas.height = Math.ceil(height * scale);
		var context = canvas.getContext('2d', {willReadFrequently: true});
		context.setTransform(scale, 0, 0, scale, 0, 0);
		context.clearRect(0, 0, width, height);
		if (state.layers.move) {
			drawPoints(context, data.heat.move, 34);
		}
		if (state.layers.click) {
			drawPoints(context, data.heat.click, 26);
		}
		if (state.layers.move || state.layers.click) {
			context.setTransform(1, 0, 0, 1, 0, 0);
			colorize(context, canvas.width, canvas.height);
			context.setTransform(scale, 0, 0, scale, 0, 0);
		}
		if (state.layers.scroll) {
			drawScroll(context, data.heat.scroll);
		}
	}

	function schedule() {
		if (!frame) {
			frame = requestAnimationFrame(draw);
		}
	}

	function loadHeat(name) {
		if (!config.heatMaps) {
			return Promise.resolve();
		}
		return request('heat', {path: config.path, kind: KINDS[name], device: state.device, range: state.range}).then(function (heat) {
			data.heat[name] = heat;
			elements = {};
			schedule();
			renderTray();
		});
	}

	/* ---- tray content ---- */

	function tile(label, value) {
		return el('div', {class: 'tile'}, [el('div', {class: 'label', text: label}), el('div', {class: 'value', text: value})]);
	}

	function rows(title, items, valueKey, format) {
		var section = el('section', {}, [el('h3', {text: title})]);
		if (!items || !items.length) {
			section.appendChild(el('p', {class: 'empty', text: 'Nothing in this range.'}));
			return section;
		}
		var max = Math.max.apply(null, items.map(function (item) {
			return item[valueKey];
		})) || 1;
		var list = el('ul', {class: 'rows'});
		items.slice(0, 6).forEach(function (item) {
			var meter = el('div', {class: 'meter'}, [el('i')]);
			meter.firstChild.style.width = Math.max(2, item[valueKey] / max * 100) + '%';
			var row = el('li', {}, [
				el('span', {class: 'name', text: item.label === '' ? '(none)' : item.label, title: item.label}),
				el('span', {class: 'num', text: (format || compact)(item[valueKey])}),
				meter
			]);
			if (item.element) {
				row.setAttribute('tabindex', '0');
				['mouseenter', 'focus'].forEach(function (type) {
					row.addEventListener(type, function () {
						showOutline(item.element);
					});
				});
				['mouseleave', 'blur'].forEach(function (type) {
					row.addEventListener(type, function () {
						showOutline(null);
					});
				});
			}
			list.appendChild(row);
		});
		section.appendChild(list);
		return section;
	}

	function showOutline(element) {
		var box = element && element.getBoundingClientRect();
		ui.outline.style.display = box ? 'block' : 'none';
		if (box) {
			ui.outline.style.left = box.left - 3 + 'px';
			ui.outline.style.top = box.top - 3 + 'px';
			ui.outline.style.width = box.width + 6 + 'px';
			ui.outline.style.height = box.height + 6 + 'px';
		}
	}

	function clickedElements() {
		var heat = data.heat.click;
		if (!heat) {
			return [];
		}
		var totals = {};
		heat.cells.forEach(function (cell) {
			if (cell.s) {
				totals[cell.s] = (totals[cell.s] || 0) + cell.n;
			}
		});
		return Object.keys(totals).map(function (selector) {
			var element = findElement(selector);
			var name = element ? (element.getAttribute('aria-label') || element.textContent || element.getAttribute('value') || '').replace(/\s+/g, ' ').trim() : '';
			return {label: (name || selector).slice(0, 60), clicks: totals[selector], element: element};
		}).sort(function (a, b) {
			return b.clicks - a.clicks;
		});
	}

	function sparkline(series) {
		var wrap = el('div', {class: 'spark'});
		var width = 300, height = 64, pad = 5;
		var chart = svg('svg', {viewBox: '0 0 ' + width + ' ' + height, preserveAspectRatio: 'none', role: 'img'});
		var total = series.reduce(function (sum, point) {
			return sum + point.pageviews;
		}, 0);
		chart.setAttribute('aria-label', 'Page views of each day, ' + series[0].date + ' to ' + series[series.length - 1].date + ': ' + total + ' in all.');
		var max = Math.max.apply(null, series.map(function (point) {
			return point.pageviews;
		})) || 1;
		var x = function (index) {
			return series.length === 1 ? width / 2 : pad + index / (series.length - 1) * (width - pad * 2);
		};
		var y = function (value) {
			return height - pad - value / max * (height - pad * 2);
		};
		var line = series.map(function (point, index) {
			return (index ? 'L' : 'M') + x(index).toFixed(1) + ' ' + y(point.pageviews).toFixed(1);
		}).join(' ');
		chart.appendChild(svg('line', {x1: 0, x2: width, y1: height - pad, y2: height - pad, stroke: 'var(--axis)', 'stroke-width': 1, 'vector-effect': 'non-scaling-stroke'}));
		chart.appendChild(svg('path', {d: line + ' L' + x(series.length - 1).toFixed(1) + ' ' + (height - pad) + ' L' + x(0).toFixed(1) + ' ' + (height - pad) + ' Z', fill: 'var(--wash)'}));
		chart.appendChild(svg('path', {d: line, fill: 'none', stroke: 'var(--accent)', 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', 'vector-effect': 'non-scaling-stroke'}));
		var cross = svg('line', {y1: 0, y2: height - pad, stroke: 'var(--axis)', 'stroke-width': 1, 'vector-effect': 'non-scaling-stroke', visibility: 'hidden'});
		chart.appendChild(cross);
		var tip = el('div', {class: 'tip'});
		var point = function (clientX) {
			var box = chart.getBoundingClientRect();
			var index = Math.round((clientX - box.left) / box.width * (series.length - 1));
			index = Math.max(0, Math.min(series.length - 1, index));
			cross.setAttribute('x1', x(index));
			cross.setAttribute('x2', x(index));
			cross.setAttribute('visibility', 'visible');
			tip.textContent = '';
			tip.appendChild(el('b', {text: compact(series[index].pageviews)}));
			tip.appendChild(document.createTextNode(series[index].date));
			tip.style.display = 'block';
			tip.style.left = x(index) / width * 100 + '%';
		};
		chart.addEventListener('pointermove', function (event) {
			point(event.clientX);
		});
		chart.addEventListener('pointerleave', function () {
			cross.setAttribute('visibility', 'hidden');
			tip.style.display = 'none';
		});
		wrap.appendChild(chart);
		wrap.appendChild(tip);
		wrap.appendChild(el('div', {class: 'cap'}, [el('span', {text: series[0].date}), el('span', {text: 'Peak ' + compact(max) + ' a day'}), el('span', {text: series[series.length - 1].date})]));
		return wrap;
	}

	function scaleLegend() {
		var legend = el('div', {class: 'scale'}, [el('i'), el('div', {}, [el('span', {text: 'Fewer'}), el('span', {text: 'More'})])]);
		var colors = isDark() ? RAMP.slice().reverse() : RAMP;
		legend.firstChild.style.background = 'linear-gradient(90deg,' + colors.join(',') + ')';
		return legend;
	}

	function layerToggle(layer) {
		var available = config.heatMaps;
		var button = el('button', {class: 'item', type: 'button', role: 'switch', 'aria-checked': String(!!state.layers[layer.name])}, [
			el('span', {class: 'check'}),
			el('span', {text: layer.label})
		]);
		var heat = data.heat[layer.name];
		if (state.layers[layer.name] && heat) {
			button.appendChild(el('span', {class: 'hint', text: compact(heat.total) + (layer.name === 'scroll' ? ' views' : ' points')}));
		}
		if (!available) {
			button.setAttribute('disabled', '');
		}
		button.addEventListener('click', function () {
			setLayer(layer.name, !state.layers[layer.name]);
		});
		return button;
	}

	function renderTray() {
		if (!ui.body || !state.tray) {
			return;
		}
		var body = ui.body;
		var scroll = body.scrollTop;
		body.textContent = '';

		var overlays = el('section', {}, [el('h3', {text: 'Overlays'})]);
		var toggles = el('div', {class: 'toggles'});
		LAYERS.forEach(function (layer) {
			toggles.appendChild(layerToggle(layer));
		});
		overlays.appendChild(toggles);
		if (!config.heatMaps) {
			overlays.appendChild(el('p', {class: 'empty', text: 'Heat maps are off. Set HeatMaps="true" on the analytics module.'}));
		} else {
			var slider = el('input', {type: 'range', min: '20', max: '100', step: '5', value: String(Math.round(state.opacity * 100)), 'aria-label': 'Overlay strength'});
			slider.addEventListener('input', function () {
				state.opacity = Number(slider.value) / 100;
				save();
				schedule();
			});
			overlays.appendChild(el('label', {class: 'field'}, [el('span', {text: 'Overlay strength'}), slider]));
			overlays.appendChild(scaleLegend());
		}
		body.appendChild(overlays);

		if (data.error) {
			body.appendChild(el('section', {}, [el('h3', {text: 'This page'}), el('p', {class: 'error', role: 'alert', text: data.error})]));
			return;
		}
		if (!data.page) {
			body.appendChild(el('section', {}, [el('h3', {text: 'This page'}), el('p', {class: 'empty', text: 'Loading…'})]));
			return;
		}
		var page = data.page;
		var totals = page.totals;
		var numbers = el('section', {}, [el('h3', {text: 'This page'})]);
		numbers.appendChild(el('div', {class: 'tiles'}, [
			tile('Views', compact(totals.pageviews)),
			tile('Visitors', compact(totals.visitors)),
			tile('Engaged time', duration(totals.avg_engaged)),
			tile('Scroll depth', totals.avg_scroll + '%'),
			tile('Entrances', compact(totals.entrances)),
			tile('Exits', compact(totals.exits)),
			tile('Bounce rate', percent(totals.bounce_rate)),
			tile('On site now', compact(data.realtime ? data.realtime.visitors : 0))
		]));
		if (page.series.length > 1) {
			numbers.appendChild(sparkline(page.series));
		}
		body.appendChild(numbers);

		body.appendChild(rows('Where visitors come from', page.sources, 'sessions'));
		body.appendChild(rows('Where they go next', page.next, 'pageviews'));
		var clicked = clickedElements();
		if (clicked.length) {
			body.appendChild(rows('Most clicked', clicked, 'clicks'));
		}
		body.appendChild(rows('Events on this page', page.events, 'events'));
		if (page.scroll.views) {
			body.appendChild(rows('How far they scroll', ['25', '50', '75', '100'].map(function (mark) {
				return {label: 'Reached ' + mark + '%', share: page.scroll[mark] / page.scroll.views};
			}), 'share', percent));
		}
		body.scrollTop = scroll;
	}

	function refresh() {
		data.error = '';
		var filter = {path: config.path, range: state.range};
		var jobs = [
			request('page', filter).then(function (page) {
				data.page = page;
			}),
			request('realtime', {minutes: 30}).then(function (realtime) {
				data.realtime = realtime;
			})
		];
		LAYERS.forEach(function (layer) {
			if (state.layers[layer.name] || (layer.name === 'click' && state.tray)) {
				jobs.push(loadHeat(layer.name));
			}
		});
		return Promise.all(jobs).catch(function (error) {
			data.error = error.message;
		}).then(function () {
			renderPill();
			renderTray();
			schedule();
		});
	}

	/* ---- pill, menu, tray ---- */

	function renderPill() {
		var pill = ui.pill;
		pill.textContent = '';
		pill.appendChild(el('span', {class: 'dot' + (config.tracking ? ' live' : ''), 'aria-hidden': 'true'}));
		if (data.page) {
			pill.appendChild(el('b', {text: compact(data.page.totals.pageviews)}));
			pill.appendChild(el('span', {class: 'sub', text: 'views'}));
		} else {
			pill.appendChild(el('b', {text: 'Analytics'}));
		}
		var active = LAYERS.filter(function (layer) {
			return state.layers[layer.name];
		}).length;
		if (active) {
			pill.appendChild(el('span', {class: 'on', text: active === 1 ? '1 overlay' : active + ' overlays'}));
		}
		pill.setAttribute('aria-label', 'Analytics manager' + (data.page ? ': ' + data.page.totals.pageviews + ' views of this page' : ''));
	}

	function placePill() {
		var pill = ui.pill;
		var box = pill.getBoundingClientRect();
		// An open tray takes its side of the window; the pill stays clear of it.
		var left = 8, top = 8, right = window.innerWidth - 8, bottom = window.innerHeight - 8;
		if (state.tray && state.dock === 'bottom') {
			bottom -= ui.tray.offsetHeight;
		} else if (state.tray && state.dock === 'left') {
			left += ui.tray.offsetWidth;
		} else if (state.tray) {
			right -= ui.tray.offsetWidth;
		}
		var maxX = Math.max(left, right - box.width), maxY = Math.max(top, bottom - box.height);
		var x = state.x === null ? maxX - 8 : state.x * window.innerWidth;
		var y = state.y === null ? maxY - 8 : state.y * window.innerHeight;
		pill.style.left = Math.max(left, Math.min(maxX, x)) + 'px';
		pill.style.top = Math.max(top, Math.min(maxY, y)) + 'px';
	}

	function menuItem(label, role, checked, handler, hint) {
		var button = el('button', {class: 'item', type: 'button', role: role, tabindex: '-1'});
		if (role !== 'menuitem') {
			button.setAttribute('aria-checked', String(!!checked));
			button.appendChild(el('span', {class: 'check' + (role === 'menuitemradio' ? ' radio' : '')}));
		}
		button.appendChild(el('span', {text: label}));
		if (hint) {
			button.appendChild(el('span', {class: 'hint', text: hint}));
		}
		button.addEventListener('click', handler);
		return button;
	}

	function renderMenu() {
		var menu = ui.menu;
		menu.textContent = '';
		menu.appendChild(el('h2', {text: config.tracking ? 'This visit is recorded' : 'This visit is not recorded'}));
		menu.appendChild(el('div', {class: 'path', text: config.path, title: config.path}));
		LAYERS.forEach(function (layer) {
			var item = menuItem(layer.label, 'menuitemcheckbox', state.layers[layer.name], function () {
				setLayer(layer.name, !state.layers[layer.name]);
				renderMenu();
				focusItem(layer.label);
			});
			if (!config.heatMaps) {
				item.setAttribute('disabled', '');
			}
			menu.appendChild(item);
		});
		menu.appendChild(el('hr'));
		menu.appendChild(menuItem(state.tray ? 'Close the tray' : 'Open the tray', 'menuitem', false, function () {
			closeMenu();
			if (state.tray) {
				closeTray();
			} else {
				openTray();
			}
		}, 'page numbers'));
		[['bottom', 'Tray at the bottom'], ['left', 'Tray on the left'], ['right', 'Tray on the right']].forEach(function (dock) {
			menu.appendChild(menuItem(dock[1], 'menuitemradio', state.dock === dock[0], function () {
				setDock(dock[0]);
				renderMenu();
				focusItem(dock[1]);
			}));
		});
		menu.appendChild(el('hr'));
		if (config.dashboard) {
			menu.appendChild(menuItem('Open the dashboard', 'menuitem', false, function () {
				window.location.href = config.dashboard;
			}));
		}
		menu.appendChild(menuItem('Do not record my visits', 'menuitemcheckbox', config.optedOut, function () {
			setOptOut(!config.optedOut);
		}));
		menu.appendChild(menuItem('Hide until the next page', 'menuitem', false, function () {
			closeMenu();
			closeTray();
			LAYERS.forEach(function (layer) {
				state.layers[layer.name] = false;
			});
			schedule();
			ui.pill.style.display = 'none';
		}));
	}

	function menuItems() {
		return Array.prototype.slice.call(ui.menu.querySelectorAll('.item:not([disabled])'));
	}

	function focusItem(label) {
		var items = menuItems();
		var found = items.filter(function (item) {
			return item.textContent.indexOf(label) === 0;
		})[0];
		(found || items[0]).focus();
	}

	function openMenu() {
		renderMenu();
		var menu = ui.menu;
		menu.classList.add('open');
		ui.pill.setAttribute('aria-expanded', 'true');
		var pill = ui.pill.getBoundingClientRect();
		var box = menu.getBoundingClientRect();
		var left = Math.max(8, Math.min(window.innerWidth - box.width - 8, pill.right - box.width));
		var top = pill.top - box.height - 8;
		if (top < 8) {
			top = Math.min(window.innerHeight - box.height - 8, pill.bottom + 8);
		}
		menu.style.left = left + 'px';
		menu.style.top = Math.max(8, top) + 'px';
		menuItems()[0].focus();
	}

	function closeMenu(focusPill) {
		if (!ui.menu.classList.contains('open')) {
			return;
		}
		ui.menu.classList.remove('open');
		ui.pill.setAttribute('aria-expanded', 'false');
		if (focusPill) {
			ui.pill.focus();
		}
	}

	function onMenuKey(event) {
		var items = menuItems();
		var index = items.indexOf(root.activeElement);
		if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			items[(index + (event.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
		} else if (event.key === 'Home' || event.key === 'End') {
			event.preventDefault();
			items[event.key === 'Home' ? 0 : items.length - 1].focus();
		} else if (event.key === 'Escape') {
			event.preventDefault();
			closeMenu(true);
		} else if (event.key === 'Tab') {
			closeMenu();
		}
	}

	function setLayer(name, on) {
		if (!(name in state.layers) || !config.heatMaps) {
			return;
		}
		state.layers[name] = !!on;
		save();
		renderPill();
		placePill();
		if (on) {
			loadHeat(name).catch(function (error) {
				data.error = error.message;
				renderTray();
			});
		}
		schedule();
		renderTray();
	}

	function setDock(side) {
		if (['bottom', 'left', 'right'].indexOf(side) === -1) {
			return;
		}
		state.dock = side;
		ui.tray.className = 'tray ' + side + (state.tray ? ' open' : '');
		ui.docks.forEach(function (button) {
			button.setAttribute('aria-pressed', String(button.getAttribute('data-dock') === side));
		});
		save();
		placePill();
	}

	function openTray() {
		state.tray = true;
		ui.tray.classList.add('open');
		save();
		renderTray();
		placePill();
		refresh();
	}

	function closeTray() {
		state.tray = false;
		ui.tray.classList.remove('open');
		showOutline(null);
		save();
		placePill();
	}

	function setOptOut(out) {
		fetch(config.optOutUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {'Content-Type': 'text/plain;charset=UTF-8'},
			body: JSON.stringify({out: out, token: config.token})
		}).then(function (response) {
			if (response.ok) {
				config.optedOut = out;
				renderMenu();
				focusItem('Do not record');
			}
		});
	}

	function select(options, value, label, onChange) {
		var node = el('select', {'aria-label': label});
		options.forEach(function (option) {
			var item = el('option', {value: option[0], text: option[1]});
			if (option[0] === value) {
				item.setAttribute('selected', '');
			}
			node.appendChild(item);
		});
		node.addEventListener('change', function () {
			onChange(node.value);
		});
		return node;
	}

	function buildTray() {
		var docks = [
			['left', 'Dock the tray on the left', 'M2.5 3h11v10h-11zM6 3v10'],
			['bottom', 'Dock the tray at the bottom', 'M2.5 3h11v10h-11zM2.5 9.5h11'],
			['right', 'Dock the tray on the right', 'M2.5 3h11v10h-11zM10 3v10']
		].map(function (dock) {
			var button = el('button', {class: 'icon', type: 'button', 'aria-label': dock[1], title: dock[1], 'data-dock': dock[0], 'aria-pressed': String(state.dock === dock[0])}, [icon(dock[2])]);
			button.addEventListener('click', function () {
				setDock(dock[0]);
			});
			return button;
		});
		ui.docks = docks;
		var close = el('button', {class: 'icon', type: 'button', 'aria-label': 'Close the tray', title: 'Close'}, [icon('M4 4l8 8M12 4l-8 8')]);
		close.addEventListener('click', function () {
			closeTray();
			ui.pill.focus();
		});
		var bar = el('div', {class: 'bar'}, [
			el('h1', {text: 'Page analytics'}),
			el('span', {class: 'path', text: config.path, title: config.path}),
			el('span', {class: 'grow'}),
			select(RANGES, state.range, 'Date range', function (value) {
				state.range = value;
				save();
				refresh();
			}),
			select(DEVICES, state.device, 'Viewport width of the heat maps', function (value) {
				state.device = value;
				save();
				refresh();
			})
		].concat(docks, [close]));
		ui.body = el('div', {class: 'body'});
		ui.tray = el('div', {class: 'tray ' + state.dock, role: 'region', 'aria-label': 'Page analytics'}, [bar, ui.body]);
		return ui.tray;
	}

	function watchPill() {
		var pill = ui.pill;
		var drag = null;
		pill.addEventListener('pointerdown', function (event) {
			if (event.button !== 0) {
				return;
			}
			var box = pill.getBoundingClientRect();
			drag = {dx: event.clientX - box.left, dy: event.clientY - box.top, x: event.clientX, y: event.clientY, moved: false};
			pill.setPointerCapture(event.pointerId);
		});
		pill.addEventListener('pointermove', function (event) {
			if (!drag) {
				return;
			}
			if (!drag.moved && Math.abs(event.clientX - drag.x) + Math.abs(event.clientY - drag.y) < 5) {
				return;
			}
			drag.moved = true;
			closeMenu();
			pill.classList.add('dragging');
			state.x = (event.clientX - drag.dx) / window.innerWidth;
			state.y = (event.clientY - drag.dy) / window.innerHeight;
			placePill();
		});
		var end = function (event) {
			if (!drag) {
				return;
			}
			var moved = drag.moved;
			drag = null;
			pill.classList.remove('dragging');
			if (moved) {
				var box = pill.getBoundingClientRect();
				state.x = box.left / window.innerWidth;
				state.y = box.top / window.innerHeight;
				save();
				// The click that follows a drag is not a request for the menu.
				pill.setAttribute('data-dragged', '1');
			}
		};
		pill.addEventListener('pointerup', end);
		pill.addEventListener('pointercancel', end);
		pill.addEventListener('click', function () {
			if (pill.getAttribute('data-dragged')) {
				pill.removeAttribute('data-dragged');
				return;
			}
			if (ui.menu.classList.contains('open')) {
				closeMenu();
			} else {
				openMenu();
			}
		});
		pill.addEventListener('keydown', function (event) {
			var step = event.shiftKey ? 40 : 8;
			var moves = {ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step]};
			if (event.altKey && moves[event.key]) {
				event.preventDefault();
				var box = pill.getBoundingClientRect();
				state.x = (box.left + moves[event.key][0]) / window.innerWidth;
				state.y = (box.top + moves[event.key][1]) / window.innerHeight;
				placePill();
				save();
			} else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				openMenu();
			}
		});
	}

	function start() {
		var given = window.PradoAnalyticsManagerConfig;
		if (config || !given || !given.url || !document.body) {
			return;
		}
		config = given;
		load();
		var host = el('div', {'data-prado-analytics-ui': ''});
		root = host.attachShadow({mode: 'open'});
		root.appendChild(el('style', {text: CSS}));
		ui.heat = el('canvas', {class: 'heat', 'aria-hidden': 'true'});
		ui.outline = el('div', {class: 'outline', 'aria-hidden': 'true'});
		ui.pill = el('button', {class: 'pill', type: 'button', 'aria-haspopup': 'menu', 'aria-expanded': 'false', title: 'Analytics manager. Drag to move, or hold Alt and press an arrow key.'});
		ui.menu = el('div', {class: 'menu', role: 'menu', 'aria-label': 'Analytics manager'});
		ui.menu.addEventListener('keydown', onMenuKey);
		root.appendChild(ui.heat);
		root.appendChild(ui.outline);
		root.appendChild(buildTray());
		root.appendChild(ui.pill);
		root.appendChild(ui.menu);
		document.body.appendChild(host);
		renderPill();
		placePill();
		watchPill();
		if (state.tray) {
			ui.tray.classList.add('open');
			renderTray();
		}
		document.addEventListener('pointerdown', function (event) {
			if (event.composedPath().indexOf(host) === -1) {
				closeMenu();
			}
		}, true);
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && !ui.menu.classList.contains('open') && state.tray && event.composedPath().indexOf(host) !== -1) {
				closeTray();
				ui.pill.focus();
			}
		});
		window.addEventListener('scroll', schedule, {passive: true});
		window.addEventListener('resize', function () {
			placePill();
			schedule();
		});
		if (window.matchMedia) {
			var scheme = window.matchMedia('(prefers-color-scheme: dark)');
			if (scheme.addEventListener) {
				scheme.addEventListener('change', function () {
					schedule();
					renderTray();
				});
			}
		}
		refresh().then(placePill);
	}

	window.PradoAnalyticsManager = {
		openTray: openTray,
		closeTray: closeTray,
		setLayer: setLayer,
		setDock: setDock,
		refresh: refresh,
		getState: function () {
			return JSON.parse(JSON.stringify(state));
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})(window, document);
