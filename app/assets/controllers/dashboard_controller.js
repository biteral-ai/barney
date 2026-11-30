import { Controller } from '@hotwired/stimulus';
import { hexagonPath } from '../lib/hexagon.js';

/*
 * The dashboard (templates/dashboard/show.html.twig): draws the installation as one SVG map and
 * keeps it live.
 *
 * Every `every` milliseconds, while the tab is shown, it asks `url` for the picture again
 * (DashboardController::live) and moves the map towards it: what appeared grows in, what went
 * away shrinks out, what moved glides, numbers ease. Nothing is redrawn from scratch, so a change
 * is seen as a change. While an agent answers, dots run from its provider through Barney to the
 * project. When the page does not answer it says so and tries again more slowly; when the answer
 * is not the picture (signed out) it reloads the page. Reduced motion: no dots, no easing. On
 * opening, nothing moves: the map is drawn where it belongs and only later changes ease.
 *
 * Layout, one SVG unit to a pixel at the sheet's width (MIN_WIDTH at least, scrolling sideways
 * below it), as tall as it needs: the providers in a column on the left, Barney beside them with
 * its four workers around it, and on the right each work host framing its projects, in two
 * columns when they fit, each project a panel with chamfered corners and its containers in rows.
 *
 * A container is a meter of METER x METER boxes, like a VU meter on its side, and nothing around
 * it: each column one reading of the sampler's last ones (two seconds apart), the newest on the
 * right, so the chart moves left as readings come. A column lights from the bottom one box per
 * tenth of a processor (a box from half a percent); under it, in a second colour, the memory rises
 * one box per tenth of the container's own limit, or per 100 MB when it has none (the sampler's
 * reckoning), shown only in the boxes the CPU leaves; the rest are faint. Its name turns red when
 * its memory nears its limit. A provider's last 24 hours of tokens are a grid the same way, an
 * hour a column, HOUR_LEVELS boxes for the busiest hour.
 */
const NS = 'http://www.w3.org/2000/svg';
const MIN_WIDTH = 1080;
const CORE = { x: 470, r: 62 };
const HOSTS = { x: 660, gap: 28, header: 64, inset: 22, right: 8 };
const PANEL = { gap: 18, head: 100, row: 108, least: 330, chamfer: 16 };
const METER = 10;
/** Every box of every meter and grid: BOX units square, BOX_GAP apart, as the page's Meter's (meter.css). */
const BOX = 6;
const BOX_GAP = 2;
const PITCH = BOX + BOX_GAP;
const CELL = METER * PITCH - BOX_GAP;
const CELL_STEP = CELL + 20;
const HOUR_LEVELS = 6;
// A provider's panel is as wide as its 24 hours' grid and its margins.
const PROVIDER = { x: 16, w: 24 * PITCH - BOX_GAP + 36, h: 156, gap: 24 };
const PULSE_EVERY = [160, 420];

const svg = (tag, attributes = {}, parent = null, text = null) => {
	const node = document.createElementNS(NS, tag);
	for (const [name, value] of Object.entries(attributes)) {
		node.setAttribute(name, value);
	}
	if (null !== text) {
		node.textContent = text;
	}
	if (parent) {
		parent.appendChild(node);
	}
	return node;
};
/**
 * One box of a meter or a grid: a rectangle, the corners named in `cut` (tl, tr, br, bl) cut by `c`.
 * The grids' corner boxes and a meter's end boxes are cut on their outer side, so the whole reads
 * as chamfered, as Barney's hexagons (the page's Meter component, meter.css, does the same).
 */
const boxPath = (x, y, w, h, cut = '', c = 2) => {
	const has = (corner) => cut.includes(corner);
	const p = (px, py) => `${px.toFixed(2)},${py.toFixed(2)}`;
	return 'M' + [
		has('tl') ? p(x + c, y) : p(x, y),
		...(has('tr') ? [p(x + w - c, y), p(x + w, y + c)] : [p(x + w, y)]),
		...(has('br') ? [p(x + w, y + h - c), p(x + w - c, y + h)] : [p(x + w, y + h)]),
		...(has('bl') ? [p(x + c, y + h), p(x, y + h - c)] : [p(x, y + h)]),
		...(has('tl') ? [p(x, y + c)] : []),
	].join('L') + 'Z';
};
/**
 * A meter: as many BOX-unit square boxes as fit `width`, as the page's Meter's, centred on `middle`,
 * its ends deeply chamfered (meterShow lights it).
 */
const meterRow = (parent, x, middle, width) => {
	const size = BOX;
	const pitch = PITCH;
	const boxes = Math.max(1, Math.floor((width + BOX_GAP) / pitch));
	const group = svg('g', {}, parent);
	const cells = Array.from({ length: boxes }, (_, i) => svg('path', {
		class: 'dashboardMeterBox',
		d: boxPath(x + i * pitch, middle - size / 2, size, size, 0 === i ? 'tlbl' : (boxes - 1 === i ? 'trbr' : ''), size * 0.4),
	}, group));
	return { group, cells, lit: -1 };
};
/** Lights a meter row as far as `share` (0 to 1) goes, a box from any use at all. */
const meterShow = (row, share) => {
	const n = row.cells.length;
	const lit = share > 0.001 ? Math.max(1, Math.min(n, Math.round(share * n))) : 0;
	if (lit !== row.lit) {
		row.lit = lit;
		row.cells.forEach((cell, i) => cell.classList.toggle('isOn', i < lit));
	}
};
/**
 * A grid of `columns` x `levels` BOX-unit square boxes, its bottom-left at (left, bottom): a
 * list of columns, each its boxes from the bottom up. The four corner boxes are cut on their outer
 * corner, so the grid reads as chamfered.
 */
const boxGrid = (parent, left, bottom, columns, levels) => {
	const size = BOX;
	const pitch = PITCH;
	const corner = (column, level) => (0 === column ? (0 === level ? 'bl' : (levels - 1 === level ? 'tl' : '')) : (columns - 1 === column ? (0 === level ? 'br' : (levels - 1 === level ? 'tr' : '')) : ''));
	return Array.from({ length: columns }, (_, column) => Array.from({ length: levels }, (_, level) => svg('path', {
		class: 'dashboardMeterBox',
		d: boxPath(left + column * pitch, bottom - (level + 1) * pitch + BOX_GAP, size, size, corner(column, level), size / 2),
	}, parent)));
};
/** A panel's outline: a rectangle with its corners cut at 45 degrees. */
const chamfered = (w, h, c = PANEL.chamfer) => `M${c},0H${(w - c).toFixed(1)}L${w.toFixed(1)},${c}V${(h - c).toFixed(1)}L${(w - c).toFixed(1)},${h.toFixed(1)}H${c}L0,${(h - c).toFixed(1)}V${c}Z`;
const cut = (text, max) => (text.length > max ? text.slice(0, max - 1) + '…' : text);
const ease = (from, to, k) => from + (to - from) * k;

export default class extends Controller {
	static targets = ['map', 'agents', 'containers', 'memory', 'tokens', 'notice', 'summary', 'choose', 'chooseProject'];
	static values = { snapshot: Object, labels: Object, url: String, every: { type: Number, default: 2000 }, chosen: String };

	connect() {
		this.still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		// The page opens with everything where it belongs: nothing eases until the page has settled
		// (its fonts loaded, its first size known, a frame drawn); what changes after that moves.
		this.settling = true;
		const sized = new Promise((resolve) => {
			this.sized = resolve;
		});
		Promise.all([document.fonts ? document.fonts.ready : Promise.resolve(), sized]).then(() => {
			requestAnimationFrame(() => requestAnimationFrame(() => {
				this.settling = false;
			}));
		});
		this.providers = new Map();
		this.hosts = new Map();
		this.projects = new Map();
		this.pulses = [];
		this.failures = 0;
		this.offset = 0;
		this.measure();
		this.build();
		this.apply(this.snapshotValue);
		this.resized = new ResizeObserver(() => {
			if (this.measure()) {
				this.reflow();
			}
			this.sized();
		});
		this.resized.observe(this.mapTarget.parentElement);
		this.last = performance.now();
		this.frameRequest = requestAnimationFrame((now) => this.frame(now));
		this.onVisible = () => {
			if (!document.hidden && !this.timer) {
				this.poll();
			}
		};
		document.addEventListener('visibilitychange', this.onVisible);
		this.schedule(this.everyValue);
		this.clock = setInterval(() => this.tickTexts(), 1000);
	}

	disconnect() {
		cancelAnimationFrame(this.frameRequest);
		this.resized.disconnect();
		clearTimeout(this.timer);
		clearInterval(this.clock);
		this.timer = null;
		document.removeEventListener('visibilitychange', this.onVisible);
	}

	// ── Asking for the picture ──

	schedule(delay) {
		clearTimeout(this.timer);
		this.timer = setTimeout(() => {
			this.timer = null;
			if (!document.hidden) {
				this.poll();
			}
		}, delay);
	}

	async poll() {
		let answer;
		try {
			answer = await fetch(this.urlValue, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
		} catch (error) {
			this.failed();
			return;
		}
		if (answer.redirected || !(answer.headers.get('Content-Type') || '').includes('application/json')) {
			window.location.reload();
			return;
		}
		if (!answer.ok) {
			this.failed();
			return;
		}
		try {
			this.apply(await answer.json());
		} catch (error) {
			this.failed();
			return;
		}
		this.failures = 0;
		this.schedule(this.everyValue);
	}

	failed() {
		this.failures += 1;
		this.offline = true;
		this.showNotice();
		this.schedule(Math.min(30000, this.everyValue * 2 ** this.failures));
	}

	// ── Words ──

	say(key, values = {}) {
		let text = this.labelsValue[key] ?? key;
		for (const [name, value] of Object.entries(values)) {
			text = text.split('{' + name + '}').join(String(value));
		}
		return text;
	}

	count(key, count, values = {}) {
		return this.say(key + (1 === count ? '_one' : '_other'), { count, ...values });
	}

	static tokens(n) {
		if (n >= 1e6) {
			return (n / 1e6).toFixed(n >= 1e7 ? 1 : 2) + 'M';
		}
		if (n >= 1e3) {
			return (n / 1e3).toFixed(n >= 1e4 ? 0 : 1) + 'k';
		}
		return String(Math.round(n));
	}

	static bytes(n) {
		if (n >= 1024 ** 3) {
			return (n / 1024 ** 3).toFixed(1) + ' GB';
		}
		return Math.round(n / 1024 ** 2) + ' MB';
	}

	ago(seconds) {
		seconds = Math.max(0, Math.round(seconds));
		if (seconds < 90) {
			return this.say('seconds', { count: seconds });
		}
		if (seconds < 5400) {
			return this.say('minutes', { count: Math.round(seconds / 60) });
		}
		return this.say('hours', { count: Math.round(seconds / 3600) });
	}

	static clock(seconds) {
		seconds = Math.max(0, Math.floor(seconds));
		return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
	}

	now() {
		return Date.now() / 1000 + this.offset;
	}

	showNotice() {
		const old = this.picture && !this.picture.figuresCurrent && this.projects.size > 0;
		const text = this.offline ? this.mapTarget.dataset.offline : (old ? this.mapTarget.dataset.figuresOld : '');
		this.noticeTarget.textContent = text;
		this.noticeTarget.hidden = '' === text;
	}

	// ── Geometry ──

	/** Answers whether the width changed. */
	measure() {
		const width = Math.max(MIN_WIDTH, Math.floor(this.mapTarget.parentElement.clientWidth));
		if (width === this.width) {
			return false;
		}
		this.width = width;
		const hosts = width - HOSTS.x - HOSTS.right;
		const columns = hosts - 2 * HOSTS.inset - PANEL.gap >= 2 * PANEL.least ? 2 : 1;
		this.g = {
			hostsW: hosts,
			columns,
			panelW: Math.floor((hosts - 2 * HOSTS.inset - (columns - 1) * PANEL.gap) / columns),
		};
		this.g.perRow = Math.max(2, Math.floor((this.g.panelW - 44 - CELL) / CELL_STEP) + 1);
		return true;
	}

	/** After a change of width: every size and place that depends on it. */
	reflow() {
		for (const shape of this.hosts.values()) {
			this.sizeHost(shape);
		}
		for (const shape of this.projects.values()) {
			this.sizeProject(shape);
			if (shape.data) {
				this.updateCells(shape, shape.data.figures ? shape.data.figures.containers : []);
			}
		}
		this.layout();
	}

	// ── The fixed parts ──

	build() {
		const map = this.mapTarget;
		const defs = svg('defs', {}, map);
		const dots = svg('pattern', { id: 'dashboardDots', width: 28, height: 48.5, patternUnits: 'userSpaceOnUse' }, defs);
		for (const [cx, cy] of [[14, 0], [0, 24.25], [28, 24.25], [14, 48.5]]) {
			svg('circle', { class: 'dashboardGridDot', cx, cy, r: 1 }, dots);
		}
		const halo = svg('radialGradient', { id: 'dashboardHalo' }, defs);
		svg('stop', { offset: 0, class: 'dashboardHaloInner' }, halo);
		svg('stop', { offset: 1, class: 'dashboardHaloOuter' }, halo);
		this.grid = svg('rect', { width: 4000, height: 800, fill: 'url(#dashboardDots)' }, map);
		this.halo = svg('circle', { class: 'dashboardHalo', r: 230, cx: CORE.x, fill: 'url(#dashboardHalo)' }, map);
		this.layers = {};
		for (const name of ['hosts', 'links', 'pulses', 'core', 'providers', 'projects']) {
			this.layers[name] = svg('g', {}, map);
		}
		this.core = svg('g', { class: 'dashboardCore' }, this.layers.core);
		this.workers = {};
		for (const [key, angle] of [['answers', 60], ['builds', 120], ['naming', 240], ['bucket', 300]]) {
			const a = Math.PI / 180 * angle;
			const x = 112 * Math.cos(a);
			const y = 112 * Math.sin(a);
			svg('line', { class: 'dashboardSpoke', x1: 0, y1: 0, x2: x.toFixed(1), y2: y.toFixed(1) }, this.core);
			const node = svg('g', { class: 'dashboardWorker', transform: `translate(${x.toFixed(1)},${y.toFixed(1)})` }, this.core);
			svg('path', { class: 'dashboardWorkerCell', d: hexagonPath(27) }, node);
			svg('text', { class: 'dashboardWorkerLabel', y: angle > 180 ? -36 : 46 }, node, this.say('worker_' + key));
			this.workers[key] = node;
		}
		svg('path', { class: 'dashboardCoreCell', d: hexagonPath(CORE.r) }, this.core);
		const mark = svg('g', { class: 'dashboardCoreMark', transform: 'translate(-39,-41) scale(3.25)' }, this.core);
		svg('path', { d: 'M12 3.67L15.68 5.8L15.68 10.05L12 12.17L8.32 10.05L8.32 5.8Z', class: 'isFilled' }, mark);
		svg('path', { d: 'M7.06 12.73L10.31 14.6L10.31 18.35L7.06 20.23L3.82 18.35L3.82 14.6Z' }, mark);
		svg('path', { d: 'M16.94 12.73L20.18 14.6L20.18 18.35L16.94 20.23L13.69 18.35L13.69 14.6Z' }, mark);
		svg('text', { class: 'dashboardCoreName', y: 190 }, this.core, this.say('barney'));
		this.coreState = svg('text', { class: 'dashboardCoreState', y: 212 }, this.core, '');
		this.coreY = 400;
		this.coreYTo = 400;
	}

	// ── A new picture ──

	apply(picture) {
		this.picture = picture;
		this.offset = picture.now - Date.now() / 1000;
		this.offline = false;
		this.showNotice();
		const kinds = new Map(picture.providers.map((provider) => [provider.key, provider.kind]));
		this.kinds = kinds;

		this.reconcile(this.providers, picture.providers, (provider) => provider.key, (provider) => this.addProvider(provider), (shape, provider) => this.updateProvider(shape, provider));
		const hosts = [...picture.hosts];
		if (picture.projects.some((project) => null === project.host || !picture.hosts.some((host) => host.id === project.host))) {
			hosts.push({ id: '', name: this.say('no_host'), memory: null, processors: null, url: null });
		}
		this.reconcile(this.hosts, hosts.filter((host) => '' === host.id || picture.projects.some((project) => project.host === host.id)), (host) => host.id, (host) => this.addHost(host), (shape, host) => this.updateHost(shape, host));
		this.reconcile(this.projects, picture.projects, (project) => project.key, (project) => this.addProject(project), (shape, project) => this.updateProject(shape, project));
		this.updateCore(picture);
		this.layout();
		this.updateStats(picture);
		this.updateSummary(picture);
	}

	reconcile(shapes, items, keyOf, add, update) {
		const seen = new Set();
		for (const item of items) {
			const key = keyOf(item);
			seen.add(key);
			if (!shapes.has(key)) {
				shapes.set(key, add(item));
			}
			const shape = shapes.get(key);
			shape.leaving = false;
			update(shape, item);
		}
		for (const [key, shape] of shapes) {
			if (!seen.has(key)) {
				shape.leaving = true;
			}
		}
	}

	flowOf(kind) {
		return 'opencode-google' === kind ? 'isFlowGemini' : 'isFlowClaude';
	}

	// ── Providers ──

	addProvider(provider) {
		const node = svg('a', { class: 'dashboardProvider ' + this.flowOf(provider.kind), opacity: 0 }, this.layers.providers);
		const link = svg('path', { class: 'dashboardLink ' + this.flowOf(provider.kind) }, this.layers.links);
		svg('rect', { class: 'dashboardBox', width: PROVIDER.w, height: PROVIDER.h, rx: 14 }, node);
		const shape = {
			node,
			link,
			name: svg('text', { class: 'dashboardBoxName', x: 18, y: 32 }, node, ''),
			kind: svg('text', { class: 'dashboardSmall isMuted', x: 18, y: 51 }, node, ''),
			tokens: svg('text', { class: 'dashboardSmall dashboardMono', x: PROVIDER.w - 18, y: 32, 'text-anchor': 'end' }, node, ''),
			hours: null,
			week: svg('g', {}, node),
			alpha: 0, y: null, yTo: 0,
		};
		// The last 24 hours' tokens, an hour a column, the newest on the right, as the containers' grids.
		shape.hours = boxGrid(svg('g', {}, node), 18, 108, 24, HOUR_LEVELS);
		shape.lit = Array(24).fill(-1);
		return shape;
	}

	updateProvider(shape, provider) {
		shape.data = provider;
		shape.node.setAttribute('href', provider.url);
		shape.name.textContent = cut(provider.name, 22);
		shape.kind.textContent = this.say('kind_' + provider.kind);
		shape.tokens.textContent = this.say('provider_tokens', { count: this.constructor.tokens(provider.tokens) });
		// Each hour lights as many boxes as its share of the busiest hour, a box from any use at all.
		const top = Math.max(1, ...provider.tokensByHour);
		provider.tokensByHour.forEach((n, hour) => {
			const lit = 0 === n ? 0 : Math.max(1, Math.ceil(HOUR_LEVELS * n / top));
			if (lit !== shape.lit[hour]) {
				shape.lit[hour] = lit;
				shape.hours[hour].forEach((box, level) => box.classList.toggle('isOn', level < lit));
			}
		});
		shape.week.replaceChildren();
		// A subscription: the week's limit as a meter. An API key: what was spent this month and today.
		if (provider.reportsLimits && null !== provider.weekly) {
			svg('text', { class: 'dashboardSmall isMuted', x: 18, y: 132 }, shape.week, this.say('week'));
			svg('text', { class: 'dashboardSmall dashboardMono', x: PROVIDER.w - 18, y: 132, 'text-anchor': 'end' }, shape.week, Math.round(provider.weekly * 100) + '%');
			meterShow(meterRow(shape.week, 18, 142, PROVIDER.w - 36), Math.min(1, provider.weekly));
		} else if (provider.reportsLimits) {
			svg('text', { class: 'dashboardSmall isFaint', x: 18, y: 140 }, shape.week, this.say('limits_pending'));
		} else {
			svg('text', { class: 'dashboardSmall isMuted', x: 18, y: 128 }, shape.week, this.say('month'));
			svg('text', { class: 'dashboardSmall dashboardMono', x: PROVIDER.w - 18, y: 128, 'text-anchor': 'end' }, shape.week, '$' + provider.spent.month.toFixed(2));
			svg('text', { class: 'dashboardSmall isFaint', x: 18, y: 145 }, shape.week, this.say('spent_today', { amount: '$' + provider.spent.today.toFixed(2) }));
		}
		const flowing = provider.working > 0;
		shape.node.classList.toggle('isFlowing', flowing);
		shape.link.classList.toggle('isFlowing', flowing);
	}

	// ── Hosts ──

	addHost(host) {
		const node = svg('g', { class: 'dashboardHost', opacity: 0 }, this.layers.hosts);
		const shape = {
			node,
			frame: svg('rect', { class: 'dashboardHostFrame', x: 0, y: 0, width: 100, height: 100, rx: 22 }, node),
			title: svg('a', {}, node),
			meters: svg('g', {}, node),
			alpha: 0, y: null, yTo: 0, h: 100, hTo: 100,
		};
		// Its picture, a rounded square before its name (a host's shape everywhere), or its initial.
		const clip = 'dashboardHostPicture-' + Math.random().toString(36).slice(2);
		svg('rect', { x: 24, y: 20, width: 22, height: 22, rx: 5.5 }, svg('clipPath', { id: clip }, node));
		shape.ground = svg('rect', { class: 'dashboardLogo', x: 24, y: 20, width: 22, height: 22, rx: 5.5 }, shape.title);
		shape.letter = svg('text', { class: 'dashboardLogoLetter dashboardHostLetter', x: 35, y: 35.5 }, shape.title, '');
		shape.picture = svg('image', { x: 24, y: 20, width: 22, height: 22, 'clip-path': `url(#${clip})`, preserveAspectRatio: 'xMidYMid slice' }, shape.title);
		shape.name = svg('text', { class: 'dashboardHostName', x: 24, y: 36 }, shape.title, '');
		shape.what = svg('text', { class: 'dashboardSmall isMuted', y: 36 }, shape.title, '');
		shape.cpu = this.meter(shape.meters, 0, this.say('cpu'));
		shape.memory = this.meter(shape.meters, 190, this.say('memory_label'));
		this.sizeHost(shape);
		return shape;
	}

	sizeHost(shape) {
		shape.frame.setAttribute('width', this.g.hostsW);
		this.fitHostTitle(shape);
	}

	/**
	 * The host's header, measured: its name, then "work host" when it fits, and the meters on the
	 * right, with their bars when there is room for them, as words and numbers only otherwise.
	 */
	fitHostTitle(shape) {
		const nameEnd = parseFloat(shape.name.getAttribute('x')) + shape.name.getComputedTextLength();
		const wide = this.g.hostsW - 404 >= nameEnd + 24;
		for (const meter of [shape.cpu, shape.memory]) {
			const x = wide ? meter.x : (meter === shape.cpu ? 0 : 96);
			meter.label.setAttribute('x', x);
			meter.value.setAttribute('x', x + (wide ? 136 : (meter === shape.cpu ? 34 : 60)));
			meter.row.group.classList.toggle('isHidden', !wide);
		}
		const metersX = wide ? this.g.hostsW - 404 : this.g.hostsW - 24 - 232;
		shape.meters.setAttribute('transform', `translate(${metersX},0)`);
		const x = nameEnd + 10;
		shape.what.setAttribute('x', x.toFixed(1));
		const room = shape.meters.classList.contains('isHidden') ? this.g.hostsW - 24 : metersX - 16;
		// Measured shown: a hidden text has no length, and would always seem to fit.
		shape.what.classList.remove('isHidden');
		shape.what.classList.toggle('isHidden', x + shape.what.getComputedTextLength() > room);
	}

	meter(parent, x, label) {
		return {
			x,
			label: svg('text', { class: 'dashboardSmall isMuted', x, y: 36 }, parent, label),
			row: meterRow(parent, x + 58, 31.5, 70),
			value: svg('text', { class: 'dashboardSmall dashboardMono', x: x + 136, y: 36 }, parent, ''),
			shown: 0, to: 0,
		};
	}

	updateHost(shape, host) {
		shape.data = host;
		shape.name.textContent = host.name;
		if (host.url) {
			shape.title.setAttribute('href', host.url);
		}
		if (host.image) {
			shape.picture.setAttribute('href', host.image);
		} else {
			shape.picture.removeAttribute('href');
		}
		// The unplaced projects' frame ('Not set up') is no host: no picture there.
		const pictured = '' !== host.id;
		shape.ground.classList.toggle('isHidden', !pictured);
		shape.letter.classList.toggle('isHidden', !pictured || !!host.image);
		shape.letter.textContent = host.name.slice(0, 1).toUpperCase();
		shape.name.setAttribute('x', pictured ? 54 : 24);
		shape.what.textContent = '' === host.id ? '' : this.say('host');
		const projects = this.picture.projects.filter((project) => project.host === host.id && project.figures && project.figures.total);
		const cpu = projects.reduce((sum, project) => sum + project.figures.total.cpu, 0);
		const memory = projects.reduce((sum, project) => sum + project.figures.total.memory, 0);
		shape.meters.classList.toggle('isHidden', null === host.memory);
		if (null !== host.memory) {
			shape.cpu.to = Math.min(1, cpu / (100 * Math.max(1, host.processors)));
			shape.cpu.value.textContent = Math.round(cpu) + '%';
			shape.memory.to = Math.min(1, memory / host.memory);
			shape.memory.value.textContent = this.constructor.bytes(memory);
		}
		this.fitHostTitle(shape);
	}

	// ── Projects ──

	addProject(project) {
		const node = svg('g', { class: 'dashboardProject', opacity: 0, tabindex: 0, role: 'link' }, this.layers.projects);
		const shape = {
			node,
			link: svg('path', { class: 'dashboardLink' }, this.layers.links),
			box: svg('path', { class: 'dashboardBox' }, node),
			cells: new Map(),
			alpha: 0, x: null, y: null, h: PANEL.head,
		};
		const clip = svg('clipPath', { id: 'dashboardLogo-' + project.key }, node);
		// A project's picture is a hexagon standing on a point, as everywhere a project is shown.
		svg('path', { d: hexagonPath(16, 31, 29) }, clip);
		svg('path', { class: 'dashboardLogo', d: hexagonPath(16, 31, 29) }, node);
		shape.letter = svg('text', { class: 'dashboardLogoLetter', x: 31, y: 34.5 }, node, project.name.slice(0, 1).toUpperCase());
		// The logo as it was framed when uploaded, cut to the hexagon.
		shape.logo = svg('image', { x: 15, y: 13, width: 32, height: 32, 'clip-path': `url(#dashboardLogo-${project.key})`, preserveAspectRatio: 'xMidYMid slice' }, node);
		shape.name = svg('text', { class: 'dashboardBoxName', x: 58, y: 35 }, node, '');
		shape.memory = svg('text', { class: 'dashboardSmall dashboardMono isMuted', y: 35, 'text-anchor': 'end' }, node, '');
		shape.dot = svg('circle', { class: 'dashboardDot', cx: 22, cy: 64, r: 4 }, node);
		shape.line = svg('text', { class: 'dashboardLine', x: 35, y: 68.5 }, node, '');
		shape.elapsed = svg('text', { class: 'dashboardSmall dashboardMono isMuted', y: 68.5, 'text-anchor': 'end' }, node, '');
		shape.action = svg('text', { class: 'dashboardAction dashboardMono isMuted', x: 35, y: 87 }, node, '');
		shape.comb = svg('g', {}, node);
		this.sizeProject(shape);
		const open = () => {
			this.chooseProjectTarget.value = shape.data.id;
			this.chooseTarget.requestSubmit();
		};
		node.addEventListener('click', open);
		node.addEventListener('keydown', (event) => {
			if ('Enter' === event.key || ' ' === event.key) {
				event.preventDefault();
				open();
			}
		});
		return shape;
	}

	sizeProject(shape) {
		shape.box.setAttribute('d', chamfered(this.g.panelW, shape.h));
		shape.memory.setAttribute('x', this.g.panelW - 16);
		shape.elapsed.setAttribute('x', this.g.panelW - 16);
		shape.room = Math.floor((this.g.panelW - 60) / 7.2);
	}

	updateProject(shape, project) {
		shape.data = project;
		shape.name.textContent = cut(project.name, 24);
		shape.node.setAttribute('aria-label', this.say('open_project', { name: project.name }));
		if (project.logo) {
			shape.logo.setAttribute('href', project.logo);
		} else {
			shape.logo.removeAttribute('href');
		}
		shape.letter.classList.toggle('isHidden', !!project.logo);
		const answering = project.turns.find((turn) => 'running' === turn.status) || null;
		shape.turn = answering;
		const kind = answering ? this.kinds.get(answering.provider) : this.kinds.get(project.provider);
		for (const name of ['isFlowClaude', 'isFlowGemini']) {
			shape.node.classList.remove(name);
			shape.link.classList.remove(name);
		}
		shape.node.classList.add(this.flowOf(kind));
		shape.link.classList.add(this.flowOf(kind));
		const needsYou = !answering && (project.waiting > 0 || null !== project.failure);
		shape.node.classList.toggle('isWorking', !!answering);
		shape.node.classList.toggle('isBuilding', !answering && null !== project.building);
		shape.node.classList.toggle('isWaiting', needsYou);
		shape.node.classList.toggle('isChosen', project.key === this.chosenValue);
		shape.link.classList.toggle('isFlowing', !!answering);
		shape.link.classList.toggle('isAbsent', null === project.stage);
		const figures = project.figures;
		shape.memory.textContent = figures && figures.total ? this.constructor.bytes(figures.total.memory) : '';
		shape.node.setAttribute('data-tooltip', figures && figures.total ? this.say('everything', { name: project.name, cpu: figures.total.cpu, memory: this.constructor.bytes(figures.total.memory) }) : project.name);
		this.updateCells(shape, figures ? figures.containers : []);
		this.writeProject(shape);
	}

	writeProject(shape) {
		const project = shape.data;
		const turn = shape.turn;
		const queued = project.turns.filter((t) => 'queued' === t.status);
		let line;
		let action = '';
		let elapsed = '';
		if (turn) {
			line = 'answer' === turn.purpose ? (turn.job || this.say('untitled')) : this.say('purpose_' + turn.purpose);
			action = turn.action || this.say('starting');
			elapsed = this.constructor.clock(this.now() - (turn.startedAt ?? turn.queuedAt));
			if (queued.length > 0) {
				action = cut(action, shape.room - 14) + '  ' + this.say('more_queued', { count: queued.length });
			}
		} else if (queued.length > 0) {
			line = queued[0].job || this.say('untitled');
			action = this.say('queued');
		} else if (null !== project.building) {
			line = this.say('building', { step: project.building });
		} else if (null !== project.failure) {
			line = project.failure.split('\n').find((text) => '' !== text.trim()) || project.failure;
		} else if (project.waiting > 0) {
			line = this.count('waiting', project.waiting);
		} else if (null === project.stage) {
			line = this.say('not_set_up');
		} else {
			line = this.say('idle');
		}
		if (!turn && 0 === queued.length) {
			action = null === project.lastTurnEndedAt ? this.say('no_answers') : this.say('last', { ago: this.ago(this.now() - project.lastTurnEndedAt), tokens: this.constructor.tokens(project.tokens) });
			if (null === project.stage) {
				action = '';
			}
		}
		shape.line.textContent = cut(line, turn ? shape.room - 8 : shape.room);
		shape.action.textContent = cut(action, shape.room);
		shape.elapsed.textContent = elapsed;
	}

	tickTexts() {
		for (const shape of this.projects.values()) {
			if (!shape.leaving) {
				this.writeProject(shape);
			}
		}
	}

	/** Where the index-th container goes (its centre): rows of perRow. */
	slot(index) {
		const row = Math.floor(index / this.g.perRow);
		const left = index % this.g.perRow;
		return { x: 22 + CELL / 2 + left * CELL_STEP, y: PANEL.head + 8 + CELL / 2 + row * PANEL.row, row };
	}

	/** The part of the containers' names they all share (`litmind-web-`), which says nothing in its own project. */
	static sharedPrefix(names) {
		if (names.length < 2) {
			return '';
		}
		let prefix = names[0];
		for (const name of names) {
			while (!name.startsWith(prefix)) {
				prefix = prefix.slice(0, -1);
			}
		}
		const end = prefix.lastIndexOf('-');
		return -1 === end ? '' : prefix.slice(0, end + 1);
	}

	updateCells(shape, containers) {
		const prefix = this.constructor.sharedPrefix(containers.map((container) => container.name));
		const seen = new Set();
		containers.forEach((container) => {
			seen.add(container.name);
			if (!shape.cells.has(container.name)) {
				shape.cells.set(container.name, this.addCell(shape, container));
			}
			const cell = shape.cells.get(container.name);
			cell.leaving = false;
			cell.data = container;
			cell.label.textContent = cut(container.name.slice(prefix.length) || container.name, 11);
			cell.node.setAttribute('data-tooltip', this.say('container', { name: container.name, cpu: container.cpu, memory: this.constructor.bytes(container.memory), processes: container.processes }));
			cell.node.classList.toggle('isHot', container.limit > 0 && container.memory > 0.9 * container.limit);
			this.drawMeter(cell, container.recent && container.recent.length > 0 ? container.recent : [[container.cpu, 100 * container.memory / 1024 ** 3]]);
		});
		for (const [name, cell] of shape.cells) {
			if (!seen.has(name)) {
				cell.leaving = true;
			}
		}
		let index = 0;
		for (const cell of shape.cells.values()) {
			if (!cell.leaving) {
				const place = this.slot(index);
				cell.xTo = place.x;
				cell.yTo = place.y;
				if (null === cell.x) {
					cell.x = place.x;
					cell.y = place.y;
				}
				index += 1;
			}
		}
		shape.rows = 0 === index ? 0 : this.slot(index - 1).row + 1;
	}

	addCell(shape, container) {
		const node = svg('g', { class: 'dashboardCell', transform: 'scale(0)' }, shape.comb);
		// The whole cell answers the pointer, gaps between its boxes and its name included, so its
		// tooltip holds while the pointer crosses the grid.
		svg('rect', { class: 'dashboardCellHit', x: -CELL / 2, y: -CELL / 2, width: CELL, height: CELL + 22 }, node);
		const columns = boxGrid(svg('g', {}, node), -CELL / 2, CELL / 2, METER, METER);
		return {
			node,
			columns,
			lit: Array(METER).fill(''),
			label: svg('text', { class: 'dashboardCellLabel dashboardMono', y: CELL / 2 + 15 }, node, ''),
			x: null, y: null, scale: this.still ? 1 : 0,
		};
	}

	/** The last METER readings ([CPU, memory share], in percent), the newest in the right column; a column without a reading stays empty. */
	drawMeter(cell, readings) {
		const boxes = (percent) => (percent < 0.5 ? 0 : Math.min(METER, Math.ceil(percent / (100 / METER))));
		const shown = readings.slice(-METER);
		for (let column = 0; column < METER; column += 1) {
			const reading = shown[column - (METER - shown.length)];
			const cpu = reading ? boxes(reading[0]) : 0;
			const memory = reading ? boxes(reading[1]) : 0;
			if (cpu + ',' + memory === cell.lit[column]) {
				continue;
			}
			cell.lit[column] = cpu + ',' + memory;
			cell.columns[column].forEach((box, level) => {
				box.classList.toggle('isOn', level < cpu);
				box.classList.toggle('isMemory', level >= cpu && level < memory);
			});
		}
	}

	// ── Barney and the totals ──

	updateCore(picture) {
		const barney = picture.barney;
		this.workers.answers.classList.toggle('isBusy', barney.answering > 0);
		this.workers.builds.classList.toggle('isBusy', barney.building > 0);
		this.workers.naming.classList.toggle('isBusy', barney.naming > 0);
		this.workers.bucket.classList.toggle('isBusy', barney.bucket);
		this.workers.bucket.classList.toggle('isAbsent', !barney.bucket);
		this.coreState.textContent = this.say('barney_state', { running: barney.answering, queued: barney.queued });
	}

	updateStats(picture) {
		const working = picture.projects.reduce((sum, project) => sum + project.turns.filter((turn) => 'running' === turn.status && 'answer' === turn.purpose).length, 0);
		const containers = picture.projects.reduce((sum, project) => sum + (project.figures ? project.figures.containers.length : 0), 0);
		const used = picture.projects.reduce((sum, project) => sum + (project.figures && project.figures.total ? project.figures.total.memory : 0), 0);
		const total = picture.hosts.reduce((sum, host) => sum + (host.memory ?? 0), 0);
		const tokens = picture.providers.reduce((sum, provider) => sum + provider.tokens, 0);
		this.agentsTarget.textContent = this.count('agents', working);
		this.containersTarget.textContent = this.count('containers', containers);
		this.memoryTarget.textContent = total > 0 ? this.say('memory', { used: this.constructor.bytes(used), total: this.constructor.bytes(total) }) : '';
		this.memoryTarget.hidden = 0 === total;
		this.tokensTarget.textContent = this.say('tokens', { count: this.constructor.tokens(tokens) });
	}

	updateSummary(picture) {
		this.summaryTarget.replaceChildren(...picture.projects.map((project) => {
			const item = document.createElement('li');
			const shape = this.projects.get(project.key);
			item.textContent = project.name + ': ' + (shape ? shape.line.textContent + (shape.action.textContent ? ', ' + shape.action.textContent : '') : '');
			return item;
		}));
	}

	// ── Where everything goes ──

	layout() {
		const hosts = [...this.hosts.entries()].filter(([, shape]) => !shape.leaving).sort(([a], [b]) => ('' === a) - ('' === b));
		let top = 24;
		for (const [id, host] of hosts) {
			const columns = [top + HOSTS.header, top + HOSTS.header];
			for (const project of this.picture.projects) {
				const belongs = '' === id ? (null === project.host || !this.hosts.has(project.host) || this.hosts.get(project.host).leaving) : project.host === id;
				if (!belongs) {
					continue;
				}
				const shape = this.projects.get(project.key);
				const column = 2 === this.g.columns && columns[1] < columns[0] ? 1 : 0;
				shape.xTo = HOSTS.x + HOSTS.inset + column * (this.g.panelW + PANEL.gap);
				shape.yTo = columns[column];
				shape.hTo = PANEL.head + 8 + Math.max(project.figures ? 1 : 0, shape.rows) * PANEL.row;
				if (null === shape.x) {
					shape.x = shape.xTo + 40;
					shape.y = shape.yTo;
					shape.h = shape.hTo;
				}
				columns[column] += shape.hTo + PANEL.gap;
			}
			host.yTo = top;
			host.hTo = Math.max(columns[0], columns[1]) - top + 4;
			if (null === host.y) {
				host.y = host.yTo;
				host.h = host.hTo;
			}
			top += host.hTo + HOSTS.gap;
		}
		const right = Math.max(top - HOSTS.gap, 520);
		const providers = [...this.providers.values()].filter((shape) => !shape.leaving);
		const stack = providers.length * PROVIDER.h + Math.max(0, providers.length - 1) * PROVIDER.gap;
		this.coreYTo = Math.max(300, Math.min(right / 2, 420));
		let y = Math.max(24, this.coreYTo - stack / 2);
		for (const shape of providers) {
			shape.yTo = y;
			if (null === shape.y) {
				shape.y = y;
			}
			y += PROVIDER.h + PROVIDER.gap;
		}
		this.heightTo = Math.max(right, y, this.coreYTo + 240) + 24;
		if (undefined === this.height) {
			this.height = this.heightTo;
			this.coreY = this.coreYTo;
		}
	}

	// ── Every frame ──

	frame(now) {
		const dt = Math.max(0, Math.min(0.1, (now - this.last) / 1000));
		this.last = now;
		const k = this.still || this.settling ? 1 : 1 - Math.exp(-dt * 7);
		this.height = ease(this.height, this.heightTo, k);
		this.coreY = ease(this.coreY, this.coreYTo, k);
		this.mapTarget.setAttribute('viewBox', `0 0 ${this.width} ${this.height.toFixed(1)}`);
		this.mapTarget.setAttribute('width', this.width);
		this.mapTarget.setAttribute('height', this.height.toFixed(0));
		this.grid.setAttribute('height', this.height.toFixed(1));
		this.halo.setAttribute('cy', this.coreY.toFixed(1));
		this.core.setAttribute('transform', `translate(${CORE.x},${this.coreY.toFixed(1)})`);

		this.step(this.providers, k, (shape) => {
			shape.node.setAttribute('transform', `translate(${PROVIDER.x},${shape.y.toFixed(1)})`);
			const from = shape.y + PROVIDER.h / 2;
			shape.link.setAttribute('d', `M${PROVIDER.x + PROVIDER.w},${from.toFixed(1)} C${CORE.x - 130},${from.toFixed(1)} ${CORE.x - 130},${this.coreY.toFixed(1)} ${CORE.x - CORE.r},${this.coreY.toFixed(1)}`);
		}, (shape) => shape.link.remove());

		this.step(this.hosts, k, (shape) => {
			shape.h = ease(shape.h, shape.hTo, k);
			shape.node.setAttribute('transform', `translate(${HOSTS.x},${shape.y.toFixed(1)})`);
			shape.frame.setAttribute('height', shape.h.toFixed(1));
			for (const meter of [shape.cpu, shape.memory]) {
				meter.shown = ease(meter.shown, meter.to, k);
				meterShow(meter.row, meter.shown);
			}
		});

		this.step(this.projects, k, (shape) => {
			shape.x = ease(shape.x, shape.xTo, k);
			shape.h = ease(shape.h, shape.hTo, k);
			shape.node.setAttribute('transform', `translate(${shape.x.toFixed(1)},${shape.y.toFixed(1)})`);
			shape.box.setAttribute('d', chamfered(this.g.panelW, shape.h));
			this.drawProjectLink(shape);
			for (const [name, cell] of shape.cells) {
				cell.scale = ease(cell.scale, cell.leaving ? 0 : 1, k);
				if (cell.leaving && cell.scale < 0.03) {
					cell.node.remove();
					shape.cells.delete(name);
					continue;
				}
				cell.x = ease(cell.x, cell.xTo, k);
				cell.y = ease(cell.y, cell.yTo, k);
				cell.node.setAttribute('transform', `translate(${cell.x.toFixed(1)},${cell.y.toFixed(1)}) scale(${cell.scale.toFixed(3)})`);
			}
			if (shape.turn && !this.still && !this.settling && !shape.leaving && now > (shape.nextPulse ?? 0)) {
				shape.nextPulse = now + PULSE_EVERY[0] + Math.random() * (PULSE_EVERY[1] - PULSE_EVERY[0]);
				const provider = this.providers.get(shape.turn.provider);
				if (provider && !provider.leaving) {
					this.pulses.push({ paths: [provider.link, shape.link], stage: 0, t: 0, node: svg('circle', { class: 'dashboardPulse ' + this.flowOf(this.kinds.get(shape.turn.provider)), r: 3 }, this.layers.pulses) });
				}
			}
		}, (shape) => {
			shape.link.remove();
		});

		for (let i = this.pulses.length - 1; i >= 0; i -= 1) {
			const pulse = this.pulses[i];
			pulse.t += dt * (0 === pulse.stage ? 1.4 : 1.1);
			if (pulse.t >= 1) {
				pulse.stage += 1;
				pulse.t = 0;
			}
			const path = pulse.paths[pulse.stage];
			if (!path || !path.isConnected) {
				pulse.node.remove();
				this.pulses.splice(i, 1);
				continue;
			}
			const at = path.getPointAtLength(path.getTotalLength() * pulse.t);
			pulse.node.setAttribute('cx', at.x.toFixed(1));
			pulse.node.setAttribute('cy', at.y.toFixed(1));
		}
		this.frameRequest = requestAnimationFrame((next) => this.frame(next));
	}

	drawProjectLink(shape) {
		const fromX = CORE.x + CORE.r;
		const fromY = this.coreY.toFixed(1);
		const to = (shape.y + 36).toFixed(1);
		const firstColumn = shape.xTo < HOSTS.x + HOSTS.inset + this.g.panelW;
		if (firstColumn) {
			shape.link.setAttribute('d', `M${fromX},${fromY} C${HOSTS.x - 60},${fromY} ${HOSTS.x - 80},${to} ${shape.x.toFixed(1)},${to}`);
			return;
		}
		const lane = HOSTS.x + HOSTS.inset + this.g.panelW + PANEL.gap / 2;
		const host = this.hosts.get(shape.data.host ?? '') || this.hosts.get('');
		const bus = ((host ? host.y : 24) + HOSTS.header - 10).toFixed(1);
		shape.link.setAttribute('d', `M${fromX},${fromY} C${HOSTS.x - 60},${fromY} ${HOSTS.x - 80},${bus} ${HOSTS.x},${bus} L${lane - 9},${bus} Q${lane},${bus} ${lane},${(+bus + 9).toFixed(1)} L${lane},${(+to - 9).toFixed(1)} Q${lane},${to} ${shape.x.toFixed(1)},${to}`);
	}

	step(shapes, k, draw, gone = () => {}) {
		for (const [key, shape] of shapes) {
			shape.alpha = ease(shape.alpha, shape.leaving ? 0 : 1, k);
			if (shape.leaving && shape.alpha < 0.03) {
				shape.node.remove();
				gone(shape);
				shapes.delete(key);
				continue;
			}
			if (null === shape.y || undefined === shape.y) {
				continue;
			}
			shape.y = ease(shape.y, shape.yTo, k);
			shape.node.setAttribute('opacity', shape.alpha.toFixed(2));
			if (shape.link) {
				shape.link.setAttribute('opacity', shape.alpha.toFixed(2));
			}
			draw(shape);
		}
	}
}
