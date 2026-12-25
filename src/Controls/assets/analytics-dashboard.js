/*!
 * prado-analytics dashboard
 *
 * Renders the reports of the report service into the element TAnalyticsDashboard writes:
 * the totals of a range beside the range before, the visitors and page views over time, the
 * breakdowns by page, source, technology and place, events, goals, funnels, retention, the web
 * vitals and the visitors on the site now. A click on a row holds every report to that value.
 *
 * A host is an element with the attribute data-prado-analytics-dashboard; data-url is the URL of
 * the report service and data-range the range shown first. Each host gets a shadow root, so the
 * styles of the page and of the dashboard stay apart.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 * @since 0.1.0
 */
(function (window, document) {
	'use strict';

	if (window.PradoAnalyticsDashboard) {
		return;
	}

	var SVG = 'http://www.w3.org/2000/svg';
	var RANGES = [['today', 'Today'], ['yesterday', 'Yesterday'], ['7d', 'Last 7 days'], ['28d', 'Last 28 days'], ['90d', 'Last 90 days'], ['12m', 'Last 12 months'], ['mtd', 'Month to date'], ['ytd', 'Year to date']];
	var SERIES = [{key: 'visitors', label: 'Visitors', color: 'var(--series-1)'}, {key: 'pageviews', label: 'Page views', color: 'var(--series-2)'}];
	// metric, label, format, whether a rise is good (null: neither)
	var TILES = [
		['visitors', 'Visitors', 'count', true],
		['sessions', 'Sessions', 'count', true],
		['pageviews', 'Page views', 'count', true],
		['pages_per_session', 'Pages per session', 'decimal', true],
		['bounce_rate', 'Bounce rate', 'percent', false],
		['avg_duration', 'Session duration', 'seconds', true],
		['avg_engaged', 'Engaged time', 'ms', true],
		['events', 'Events', 'count', null]
	];
	// dimension, title, primary metric, its label, secondary metric, its label, its format
	var TABLES = [
		['path', 'Pages', 'pageviews', 'Views', 'visitors', 'Visitors', 'count'],
		['entry', 'Landing pages', 'sessions', 'Sessions', 'bounce_rate', 'Bounce', 'percent'],
		['channel', 'Channels', 'sessions', 'Sessions', 'bounce_rate', 'Bounce', 'percent'],
		['source', 'Sources', 'sessions', 'Sessions', 'bounce_rate', 'Bounce', 'percent'],
		['referrer', 'Referring sites', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['campaign', 'Campaigns', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['device', 'Devices', 'sessions', 'Sessions', 'bounce_rate', 'Bounce', 'percent'],
		['browser', 'Browsers', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['os', 'Operating systems', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['country', 'Countries', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['language', 'Languages', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['screen', 'Screens', 'sessions', 'Sessions', 'visitors', 'Visitors', 'count'],
		['event', 'Events', 'events', 'Events', 'visitors', 'Visitors', 'count']
	];
	var VITALS = [['lcp', 'LCP', 'Largest contentful paint', 'ms'], ['inp', 'INP', 'Interaction to next paint', 'ms'], ['cls', 'CLS', 'Cumulative layout shift', 'cls'], ['fcp', 'FCP', 'First contentful paint', 'ms'], ['ttfb', 'TTFB', 'Time to first byte', 'ms']];
	var RATINGS = {good: ['Good', 'var(--good)'], 'needs-improvement': ['Needs improvement', 'var(--warning)'], poor: ['Poor', 'var(--critical)']};
	var RAMP = ['#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e'];

	var CSS = [
		':host{display:block;--surface:#ffffff;--plane:#f9f9f9;--ink:#191919;--ink2:#666666;--line:#e7e7e7;--axis:#c2c2c2;--accent:#257de0;--wash:rgba(37,125,224,.10);--ring:rgba(11,11,11,.10);',
		'--series-1:#257de0;--series-2:#f47230;--up:#006c10;--down:#b3261e;--good:#0aac23;--warning:#fbb315;--critical:#dc3c3d;',
		'font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);color-scheme:light}',
		'@media (prefers-color-scheme:dark){:host{--surface:#191919;--plane:#0b0b0b;--ink:#efefef;--ink2:#9c9c9c;--line:#303030;--axis:#474747;--accent:#338ced;--wash:rgba(51,140,237,.14);--ring:rgba(255,255,255,.10);--series-1:#338ced;--series-2:#e76624;--up:#53c556;--down:#eb6263;color-scheme:dark}}',
		'*{box-sizing:border-box}',
		'button,select{font:inherit;color:inherit}',
		':focus-visible{outline:2px solid var(--accent);outline-offset:2px}',
		'.wrap{display:grid;gap:16px;transition:opacity .15s}',
		'.wrap.busy{opacity:.55}',
		'.filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center}',
		'select{height:32px;padding:0 10px;border-radius:8px;border:1px solid var(--line);background:var(--surface)}',
		'.chip{display:inline-flex;align-items:center;gap:6px;height:28px;padding:0 6px 0 10px;border-radius:14px;border:1px solid var(--line);background:var(--surface);cursor:pointer}',
		'.chip i{font-style:normal;color:var(--ink2)}',
		'.chip span.x{color:var(--ink2);font-size:16px;line-height:1}',
		'.dates{margin-left:auto;color:var(--ink2);font-size:13px}',
		'.tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}',
		'.card{background:var(--surface);border:1px solid var(--ring);border-radius:12px;padding:14px 16px;min-width:0}',
		'.tile .label{color:var(--ink2);font-size:13px}',
		'.tile .value{font-size:26px;font-weight:600;line-height:1.2;margin-top:2px}',
		'.delta{display:inline-flex;align-items:center;gap:4px;font-size:12px;color:var(--ink2);margin-top:2px}',
		'.delta.up{color:var(--up)}.delta.down{color:var(--down)}',
		'.delta svg{width:10px;height:10px;fill:currentColor}',
				'.head{display:flex;align-items:center;gap:12px;margin-bottom:10px}',
		'.head h2{margin:0;font-size:14px;font-weight:600}',
		'.head .grow{flex:1}',
		'.legend{display:flex;gap:14px;color:var(--ink2);font-size:12px}',
		'.legend span{display:inline-flex;align-items:center;gap:6px}',
		'.legend i{width:14px;height:2px;border-radius:1px}',
		'.ghost{height:26px;padding:0 10px;border-radius:6px;border:1px solid var(--line);background:none;cursor:pointer;font-size:12px}',
		'.chart{position:relative}',
		'.chart svg{display:block;width:100%;overflow:visible}',
		'.chart text{fill:var(--ink2);font-size:11px;font-variant-numeric:tabular-nums}',
		'.chart text.end{fill:var(--ink);font-size:12px}',
		'.tip{position:absolute;top:0;padding:8px 10px;border-radius:8px;background:var(--surface);border:1px solid var(--ring);box-shadow:0 6px 20px rgba(0,0,0,.16);font-size:12px;pointer-events:none;display:none;white-space:nowrap;z-index:1}',
		'.tip .when{color:var(--ink2);margin-bottom:4px}',
		'.tip div.row{display:flex;align-items:center;gap:8px}',
		'.tip i{width:12px;height:2px;border-radius:1px}',
		'.tip b{font-weight:600;font-variant-numeric:tabular-nums}',
		'.tip span{color:var(--ink2)}',
		'.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px}',
		'table{width:100%;border-collapse:collapse;font-size:13px}',
		'th{font-weight:500;color:var(--ink2);text-align:left;padding:0 0 6px;font-size:12px}',
		'th.num,td.num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap;padding-left:12px}',
		'td{padding:5px 0;border-top:1px solid var(--line);vertical-align:top}',
		'td.name{max-width:0;width:100%}',
		'.pick{display:block;width:100%;padding:0;border:0;background:none;text-align:left;cursor:pointer;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
		'.pick:hover{color:var(--accent)}','.pick.none{cursor:default;color:var(--ink2)}',
		'.meter{height:4px;border-radius:2px;background:var(--wash);margin-top:4px}',
		'.meter i{display:block;height:100%;border-radius:2px;background:var(--accent)}',
		'.empty{color:var(--ink2);margin:0}',
		'.error{margin:0}',
		'.now{display:flex;align-items:flex-end;gap:16px}',
		'.now .value{font-size:26px;font-weight:600;line-height:1.1}',
		'.bars{flex:1;display:flex;align-items:flex-end;gap:2px;height:40px}',
		'.bars i{flex:1;min-height:1px;max-width:24px;background:var(--accent);border-radius:2px 2px 0 0}',
		'.rating{display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--ink2)}',
		'.rating svg{width:12px;height:12px}',
		'.step{display:grid;grid-template-columns:1fr auto auto;gap:4px 12px;align-items:baseline;padding:6px 0;border-top:1px solid var(--line)}',
		'.step .name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}',
		'.step .track{grid-column:1/-1;height:12px}',
		'.step .track i{display:block;height:100%;border-radius:0 4px 4px 0;background:var(--accent);min-width:2px}',
		'.step .num{font-variant-numeric:tabular-nums;font-weight:600}',
		'.step .drop{color:var(--ink2);font-size:12px;font-variant-numeric:tabular-nums;min-width:9ch;text-align:right}',
		'.vital b{font-weight:600}','td.wrap{white-space:normal}','td.vital{width:100%}',
		'.vital small{display:block;color:var(--ink2);font-size:12px}',
		'.cohort td,.cohort th{padding:3px 4px;text-align:center;border:0;font-variant-numeric:tabular-nums;font-size:12px}',
		'.cohort th:first-child,.cohort td:first-child{text-align:left;white-space:nowrap}',
		'.cohort td.cell{border-radius:4px;border:2px solid var(--surface)}',
		'.scroll{overflow-x:auto}'
	].join('');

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
			if (child) {
				node.appendChild(child);
			}
		});
		return node;
	}

	function svg(tag, attributes, text) {
		var node = document.createElementNS(SVG, tag);
		for (var name in attributes || {}) {
			node.setAttribute(name, attributes[name]);
		}
		if (text !== undefined) {
			node.textContent = text;
		}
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

	function format(value, kind) {
		value = Number(value) || 0;
		if (kind === 'percent') {
			return (value * 100).toFixed(value > 0 && value < 0.1 ? 1 : 0) + '%';
		}
		if (kind === 'decimal') {
			return value.toFixed(2);
		}
		if (kind === 'cls') {
			return (value / 1000).toFixed(2);
		}
		if (kind === 'ms' && value < 1000) {
			return Math.round(value) + ' ms';
		}
		if (kind === 'ms' && value < 10000) {
			return (value / 1000).toFixed(1) + 's';
		}
		if (kind === 'ms' || kind === 'seconds') {
			var seconds = Math.round(kind === 'ms' ? value / 1000 : value);
			return seconds < 60 ? seconds + 's' : Math.floor(seconds / 60) + 'm ' + (seconds % 60) + 's';
		}
		return compact(value);
	}

	function niceMax(value) {
		if (value <= 4) {
			return 4;
		}
		var power = Math.pow(10, Math.floor(Math.log10(value)));
		var steps = [1, 2, 4, 5, 8, 10];
		for (var i = 0; i < steps.length; i++) {
			if (value <= steps[i] * power) {
				return steps[i] * power;
			}
		}
		return 10 * power;
	}

	function Dashboard(host, config) {
		this.config = config;
		this.range = config.range || '28d';
		this.filters = {};
		this.data = null;
		this.extra = {funnels: {}, retention: null, meta: null};
		this.table = false;
		this.root = host.attachShadow({mode: 'open'});
		this.root.appendChild(el('style', {text: CSS}));
		this.wrap = el('div', {class: 'wrap'});
		this.root.appendChild(this.wrap);
		var self = this;
		if (window.ResizeObserver) {
			var width = 0;
			new ResizeObserver(function () {
				if (self.data && Math.abs(host.clientWidth - width) > 8) {
					width = host.clientWidth;
					self.render();
				}
			}).observe(host);
		}
		this.load();
	}

	Dashboard.prototype.request = function (report, params) {
		var url = this.config.url + (this.config.url.indexOf('?') === -1 ? '?' : '&') + 'r=' + encodeURIComponent(report) + '&range=' + encodeURIComponent(this.range);
		for (var dimension in this.filters) {
			url += '&' + encodeURIComponent('f[' + dimension + ']') + '=' + encodeURIComponent(this.filters[dimension]);
		}
		for (var name in params || {}) {
			url += '&' + encodeURIComponent(name) + '=' + encodeURIComponent(params[name]);
		}
		return fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(function (response) {
			if (!response.ok) {
				throw new Error(response.status === 403 ? 'You are not allowed to view the reports.' : 'The report could not be loaded (' + response.status + ').');
			}
			return response.json();
		});
	};

	Dashboard.prototype.load = function () {
		var self = this;
		// The previous render stays in place, dimmed, until the new data arrives.
		this.wrap.classList.add('busy');
		this.request('overview').then(function (reply) {
			self.data = reply.data;
			self.dates = [reply.from, reply.to];
			self.error = '';
			return self.request('meta');
		}).then(function (reply) {
			self.extra.meta = reply.data;
			var jobs = Object.keys(reply.data.funnels || {}).map(function (name) {
				return self.request('funnel', {name: name}).then(function (funnel) {
					self.extra.funnels[name] = funnel.data;
				});
			});
			jobs.push(self.request('retention').then(function (retention) {
				self.extra.retention = retention.data;
			}));
			return Promise.all(jobs);
		}).catch(function (error) {
			self.error = error.message;
		}).then(function () {
			self.wrap.classList.remove('busy');
			self.render();
		});
	};

	Dashboard.prototype.setFilter = function (dimension, value) {
		if (value === null) {
			delete this.filters[dimension];
		} else {
			this.filters[dimension] = value;
		}
		this.load();
	};

	Dashboard.prototype.render = function () {
		var self = this;
		var wrap = this.wrap;
		wrap.textContent = '';
		wrap.appendChild(this.renderFilters());
		if (this.error) {
			wrap.appendChild(el('div', {class: 'card'}, [el('p', {class: 'error', role: 'alert', text: this.error})]));
			return;
		}
		if (!this.data) {
			return;
		}
		var data = this.data;
		wrap.appendChild(el('div', {class: 'tiles'}, TILES.map(function (tile) {
			return self.renderTile(tile, data);
		})));
		wrap.appendChild(this.renderNow(data.realtime));
		wrap.appendChild(this.renderChart(data));
		var grid = el('div', {class: 'grid'});
		TABLES.forEach(function (table) {
			grid.appendChild(self.renderTable(table, data.breakdowns[table[0]] || []));
		});
		wrap.appendChild(grid);
		var more = el('div', {class: 'grid'});
		if (data.goals.length) {
			more.appendChild(this.renderGoals(data.goals));
		}
		Object.keys(this.extra.funnels).forEach(function (name) {
			more.appendChild(self.renderFunnel(name, self.extra.funnels[name]));
		});
		more.appendChild(this.renderVitals(data.vitals));
		wrap.appendChild(more);
		if (this.extra.retention && this.extra.retention.length > 1) {
			wrap.appendChild(this.renderRetention(this.extra.retention));
		}
	};

	Dashboard.prototype.renderFilters = function () {
		var self = this;
		var select = el('select', {'aria-label': 'Date range'});
		RANGES.forEach(function (range) {
			var option = el('option', {value: range[0], text: range[1]});
			if (range[0] === self.range) {
				option.setAttribute('selected', '');
			}
			select.appendChild(option);
		});
		select.addEventListener('change', function () {
			self.range = select.value;
			self.load();
		});
		var row = el('div', {class: 'filters'}, [select]);
		Object.keys(this.filters).forEach(function (dimension) {
			var chip = el('button', {class: 'chip', type: 'button', 'aria-label': 'Remove the filter ' + dimension + ' is ' + self.filters[dimension]}, [
				el('i', {text: dimension}),
				el('span', {text: self.filters[dimension] === '' ? '(none)' : self.filters[dimension]}),
				el('span', {class: 'x', text: '×', 'aria-hidden': 'true'})
			]);
			chip.addEventListener('click', function () {
				self.setFilter(dimension, null);
			});
			row.appendChild(chip);
		});
		if (this.dates) {
			row.appendChild(el('span', {class: 'dates', text: (this.dates[0] === this.dates[1] ? this.dates[0] : this.dates[0] + ' to ' + this.dates[1]) + ', compared with the days before'}));
		}
		return row;
	};

	Dashboard.prototype.renderTile = function (tile, data) {
		var change = data.change[tile[0]];
		var card = el('div', {class: 'card tile'}, [
			el('div', {class: 'label', text: tile[1]}),
			el('div', {class: 'value', text: format(data.current[tile[0]], tile[2])})
		]);
		if (change !== null && change !== undefined) {
			var rising = change > 0;
			var tone = change === 0 || tile[3] === null ? '' : (rising === tile[3] ? ' up' : ' down');
			var delta = el('div', {class: 'delta' + tone, title: 'Against the same number of days before this range: ' + format(data.previous[tile[0]], tile[2])});
			if (change !== 0) {
				var arrow = svg('svg', {viewBox: '0 0 10 10', 'aria-hidden': 'true'});
				arrow.appendChild(svg('path', {d: rising ? 'M5 1l4 6H1z' : 'M5 9L1 3h8z'}));
				delta.appendChild(arrow);
			}
			delta.appendChild(document.createTextNode((rising ? '+' : '') + (change * 100).toFixed(Math.abs(change) < 0.1 ? 1 : 0) + '%'));
			card.appendChild(delta);
		} else {
			card.appendChild(el('div', {class: 'delta', text: 'No earlier data'}));
		}
		return card;
	};

	Dashboard.prototype.renderNow = function (realtime) {
		var max = Math.max.apply(null, realtime.minutes) || 1;
		var bars = el('div', {class: 'bars', role: 'img', 'aria-label': 'Page views of each of the last ' + realtime.minutes.length + ' minutes: ' + realtime.pageviews + ' in all.'});
		realtime.minutes.forEach(function (count, index) {
			var bar = el('i', {title: (realtime.minutes.length - index) + ' min ago: ' + count});
			bar.style.height = Math.max(2, count / max * 100) + '%';
			bars.appendChild(bar);
		});
		return el('div', {class: 'card'}, [
			el('div', {class: 'head'}, [el('h2', {text: 'On the site now'})]),
			el('div', {class: 'now'}, [
				el('div', {}, [el('div', {class: 'value', text: compact(realtime.visitors)}), el('div', {class: 'delta', text: 'visitors in the last 5 minutes'})]),
				bars
			])
		]);
	};

	Dashboard.prototype.renderChart = function (data) {
		var self = this;
		var series = data.series;
		var toggle = el('button', {class: 'ghost', type: 'button', 'aria-pressed': String(this.table), text: this.table ? 'Show chart' : 'Show table'});
		toggle.addEventListener('click', function () {
			self.table = !self.table;
			self.render();
		});
		var legend = el('div', {class: 'legend'}, SERIES.map(function (item) {
			var key = el('i');
			key.style.background = item.color;
			return el('span', {}, [key, document.createTextNode(item.label)]);
		}));
		var card = el('div', {class: 'card'}, [el('div', {class: 'head'}, [el('h2', {text: data.hourly ? 'Visitors and page views by hour' : 'Visitors and page views by day'}), el('span', {class: 'grow'}), legend, toggle])]);
		var when = function (point) {
			return data.hourly ? point.date + ' ' + ('0' + point.hour).slice(-2) + ':00' : point.date;
		};
		if (this.table) {
			var table = el('table', {}, [el('thead', {}, [el('tr', {}, [el('th', {text: data.hourly ? 'Hour' : 'Day'}), el('th', {class: 'num', text: 'Visitors'}), el('th', {class: 'num', text: 'Sessions'}), el('th', {class: 'num', text: 'Page views'}), el('th', {class: 'num', text: 'Events'})])])]);
			var body = el('tbody');
			series.forEach(function (point) {
				body.appendChild(el('tr', {}, [el('td', {text: when(point)}), el('td', {class: 'num', text: point.visitors.toLocaleString()}), el('td', {class: 'num', text: point.sessions.toLocaleString()}), el('td', {class: 'num', text: point.pageviews.toLocaleString()}), el('td', {class: 'num', text: point.events.toLocaleString()})]));
			});
			table.appendChild(body);
			card.appendChild(el('div', {class: 'scroll'}, [table]));
			return card;
		}
		var width = Math.max(320, (this.root.host.clientWidth || 900) - 34);
		var height = 240, left = 44, right = 84, top = 10, bottom = 26;
		var max = niceMax(Math.max.apply(null, series.map(function (point) {
			return Math.max(point.visitors, point.pageviews);
		})));
		var x = function (index) {
			return series.length === 1 ? left + (width - left - right) / 2 : left + index / (series.length - 1) * (width - left - right);
		};
		var y = function (value) {
			return top + (1 - value / max) * (height - top - bottom);
		};
		var chart = svg('svg', {viewBox: '0 0 ' + width + ' ' + height, height: height, role: 'img', tabindex: '0', 'aria-label': 'Line chart of visitors and page views. Use the arrow keys to read each point, or show the table.'});
		for (var tick = 0; tick <= 4; tick++) {
			var value = max / 4 * tick;
			chart.appendChild(svg('line', {x1: left, x2: width - right, y1: y(value), y2: y(value), stroke: tick ? 'var(--line)' : 'var(--axis)', 'stroke-width': 1}));
			chart.appendChild(svg('text', {x: left - 8, y: y(value) + 4, 'text-anchor': 'end'}, compact(value)));
		}
		var labels = Math.min(series.length, Math.max(2, Math.floor((width - left - right) / 110)));
		for (var i = 0; i < labels; i++) {
			var index = labels === 1 ? 0 : Math.round(i / (labels - 1) * (series.length - 1));
			chart.appendChild(svg('text', {x: x(index), y: height - 6, 'text-anchor': i === 0 ? 'start' : (i === labels - 1 ? 'end' : 'middle')}, data.hourly ? ('0' + series[index].hour).slice(-2) + ':00' : series[index].date.slice(5)));
		}
		var cross = svg('line', {y1: top, y2: height - bottom, stroke: 'var(--axis)', 'stroke-width': 1, visibility: 'hidden'});
		chart.appendChild(cross);
		var ends = SERIES.map(function (item) {
			return y(series[series.length - 1][item.key]);
		});
		var dots = [];
		SERIES.forEach(function (item, order) {
			var path = series.map(function (point, index) {
				return (index ? 'L' : 'M') + x(index).toFixed(1) + ' ' + y(point[item.key]).toFixed(1);
			}).join(' ');
			chart.appendChild(svg('path', {d: path, fill: 'none', stroke: item.color, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round'}));
			chart.appendChild(svg('circle', {cx: x(series.length - 1), cy: ends[order], r: 4, fill: item.color, stroke: 'var(--surface)', 'stroke-width': 2}));
			// End labels only where the two line ends sit apart; the legend names them otherwise.
			if (Math.abs(ends[0] - ends[1]) >= 16) {
				chart.appendChild(svg('text', {class: 'end', x: x(series.length - 1) + 10, y: ends[order] + 4}, item.label));
			}
			var dot = svg('circle', {r: 4, fill: item.color, stroke: 'var(--surface)', 'stroke-width': 2, visibility: 'hidden'});
			chart.appendChild(dot);
			dots.push(dot);
		});
		var tip = el('div', {class: 'tip'});
		var holder = el('div', {class: 'chart'}, [chart, tip]);
		var at = -1;
		var show = function (index) {
			at = Math.max(0, Math.min(series.length - 1, index));
			var point = series[at];
			cross.setAttribute('x1', x(at));
			cross.setAttribute('x2', x(at));
			cross.setAttribute('visibility', 'visible');
			tip.textContent = '';
			tip.appendChild(el('div', {class: 'when', text: when(point)}));
			SERIES.forEach(function (item, order) {
				dots[order].setAttribute('cx', x(at));
				dots[order].setAttribute('cy', y(point[item.key]));
				dots[order].setAttribute('visibility', 'visible');
				var key = el('i');
				key.style.background = item.color;
				tip.appendChild(el('div', {class: 'row'}, [key, el('b', {text: point[item.key].toLocaleString()}), el('span', {text: item.label})]));
			});
			tip.style.display = 'block';
			var scale = chart.getBoundingClientRect().width / width;
			var px = x(at) * scale;
			tip.style.left = (px > chart.getBoundingClientRect().width / 2 ? px - tip.offsetWidth - 12 : px + 12) + 'px';
		};
		var hide = function () {
			at = -1;
			cross.setAttribute('visibility', 'hidden');
			dots.forEach(function (dot) {
				dot.setAttribute('visibility', 'hidden');
			});
			tip.style.display = 'none';
		};
		chart.addEventListener('pointermove', function (event) {
			var box = chart.getBoundingClientRect();
			var position = (event.clientX - box.left) / box.width * width;
			show(Math.round((position - left) / Math.max(1, width - left - right) * (series.length - 1)));
		});
		chart.addEventListener('pointerleave', hide);
		chart.addEventListener('blur', hide);
		chart.addEventListener('keydown', function (event) {
			if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
				event.preventDefault();
				show(at < 0 ? series.length - 1 : at + (event.key === 'ArrowRight' ? 1 : -1));
			} else if (event.key === 'Escape') {
				hide();
			}
		});
		card.appendChild(holder);
		return card;
	};

	Dashboard.prototype.renderTable = function (table, rows) {
		var self = this;
		var dimension = table[0];
		var card = el('div', {class: 'card'}, [el('div', {class: 'head'}, [el('h2', {text: table[1]})])]);
		if (!rows.length) {
			card.appendChild(el('p', {class: 'empty', text: 'Nothing in this range.'}));
			return card;
		}
		var max = Math.max.apply(null, rows.map(function (row) {
			return row[table[2]];
		})) || 1;
		var body = el('tbody');
		rows.forEach(function (row) {
			// A row with no value is not a filter: the report service ignores an empty one.
			var pick = row.label === '' ? el('span', {class: 'pick none', text: '(none)'}) : el('button', {class: 'pick', type: 'button', text: row.label, title: 'Show only ' + row.label});
			if (row.label !== '') {
				pick.addEventListener('click', function () {
					self.setFilter(dimension, row.label);
				});
			}
			var meter = el('div', {class: 'meter'}, [el('i')]);
			meter.firstChild.style.width = Math.max(1, row[table[2]] / max * 100) + '%';
			body.appendChild(el('tr', {}, [
				el('td', {class: 'name'}, [pick, meter]),
				el('td', {class: 'num', text: compact(row[table[2]])}),
				el('td', {class: 'num', text: format(row[table[4]], table[6])})
			]));
		});
		card.appendChild(el('table', {}, [
			el('thead', {}, [el('tr', {}, [el('th', {text: table[1]}), el('th', {class: 'num', text: table[3]}), el('th', {class: 'num', text: table[5]})])]),
			body
		]));
		return card;
	};

	Dashboard.prototype.renderGoals = function (goals) {
		var body = el('tbody');
		goals.forEach(function (goal) {
			body.appendChild(el('tr', {}, [
				el('td', {text: goal.goal, title: goal.match}),
				el('td', {class: 'num', text: compact(goal.conversions)}),
				el('td', {class: 'num', text: format(goal.rate, 'percent')})
			]));
		});
		return el('div', {class: 'card'}, [
			el('div', {class: 'head'}, [el('h2', {text: 'Goals'})]),
			el('table', {}, [el('thead', {}, [el('tr', {}, [el('th', {text: 'Goal'}), el('th', {class: 'num', text: 'Sessions'}), el('th', {class: 'num', text: 'Rate'})])]), body])
		]);
	};

	Dashboard.prototype.renderFunnel = function (name, steps) {
		var card = el('div', {class: 'card'}, [el('div', {class: 'head'}, [el('h2', {text: 'Funnel: ' + name})])]);
		var first = steps.length ? steps[0].sessions : 0;
		steps.forEach(function (step, index) {
			var track = el('div', {class: 'track'}, [el('i')]);
			track.firstChild.style.width = (first ? step.sessions / first * 100 : 0) + '%';
			card.appendChild(el('div', {class: 'step'}, [
				el('span', {class: 'name', text: (index + 1) + '. ' + step.step, title: step.step}),
				el('span', {class: 'num', text: compact(step.sessions)}),
				el('span', {class: 'drop', text: index ? format(step.drop, 'percent') + ' left' : 'sessions'}),
				track
			]));
		});
		return card;
	};

	Dashboard.prototype.renderVitals = function (vitals) {
		var body = el('tbody');
		VITALS.forEach(function (vital) {
			var row = vitals[vital[0]];
			var rating = RATINGS[row.rating];
			var status = el('span', {class: 'rating', text: rating ? '' : 'No data'});
			if (rating) {
				// The status color never stands alone: a shape and a word go with it.
				var mark = svg('svg', {viewBox: '0 0 12 12', 'aria-hidden': 'true'});
				mark.appendChild(row.rating === 'good' ? svg('circle', {cx: 6, cy: 6, r: 5, fill: rating[1]}) : (row.rating === 'poor' ? svg('rect', {x: 1, y: 1, width: 10, height: 10, fill: rating[1]}) : svg('path', {d: 'M6 1l5 10H1z', fill: rating[1]})));
				status.appendChild(mark);
				status.appendChild(document.createTextNode(rating[0]));
			}
			body.appendChild(el('tr', {title: row.samples ? row.samples.toLocaleString() + ' page views measured' : ''}, [
				el('td', {class: 'vital'}, [el('b', {text: vital[1]}), el('small', {text: vital[2]})]),
				el('td', {class: 'num', text: row.p75 === null ? '' : format(row.p75, vital[3])}),
				el('td', {class: 'num wrap'}, [status])
			]));
		});
		return el('div', {class: 'card'}, [
			el('div', {class: 'head'}, [el('h2', {text: 'Web vitals'})]),
			el('table', {}, [el('thead', {}, [el('tr', {}, [el('th', {text: 'Vital'}), el('th', {class: 'num', text: 'P75', title: 'The 75th percentile of the page views measured'}), el('th', {class: 'num', text: 'Rating'})])]), body])
		]);
	};

	Dashboard.prototype.renderRetention = function (cohorts) {
		var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
		var ramp = dark ? RAMP.slice().reverse() : RAMP;
		var weeks = cohorts.length;
		var head = el('tr', {}, [el('th', {text: 'First visit, week of'}), el('th', {text: 'Visitors'})]);
		for (var week = 0; week < weeks; week++) {
			head.appendChild(el('th', {text: week ? 'Week ' + week : 'Same week'}));
		}
		var body = el('tbody');
		cohorts.forEach(function (cohort) {
			var row = el('tr', {}, [el('td', {text: cohort.date}), el('td', {text: compact(cohort.visitors)})]);
			cohort.rates.forEach(function (rate, later) {
				var step = Math.min(ramp.length - 1, Math.floor(rate * ramp.length));
				var cell = el('td', {class: 'cell', text: cohort.visitors ? format(rate, 'percent') : '', title: cohort.returned[later] + ' of ' + cohort.visitors + ' visitors'});
				if (cohort.visitors && rate > 0) {
					cell.style.background = ramp[step];
					// White on the dark steps of the ramp, near-black on the light ones.
					cell.style.color = (dark ? step < 3 : step > 2) ? '#ffffff' : '#0b0b0b';
				}
				row.appendChild(cell);
			});
			body.appendChild(row);
		});
		return el('div', {class: 'card'}, [
			el('div', {class: 'head'}, [el('h2', {text: 'Retention: new visitors who return'})]),
			el('div', {class: 'scroll'}, [el('table', {class: 'cohort'}, [el('thead', {}, [head]), body])])
		]);
	};

	var boards = [];

	function start() {
		var hosts = document.querySelectorAll('[data-prado-analytics-dashboard]');
		for (var i = 0; i < hosts.length; i++) {
			var host = hosts[i];
			var url = host.getAttribute('data-url');
			if (url && !host.shadowRoot) {
				boards.push(new Dashboard(host, {url: url, range: host.getAttribute('data-range') || '28d'}));
			}
		}
	}

	window.PradoAnalyticsDashboard = {
		start: start,
		reload: function () {
			boards.forEach(function (board) {
				board.load();
			});
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})(window, document);
