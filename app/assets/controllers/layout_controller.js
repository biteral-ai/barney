import { Controller } from '@hotwired/stimulus';

/*
 * Component Page: the panels of the window as the person arranges them. The edges between panels
 * are dragged (`grab`), moved with the arrow keys (`nudge`) and put back with a double click
 * (`reset`): the left column, the list, the details, and the terminal logs (their height at the
 * bottom, their width on the right). The terminal logs dock at the bottom or on the right (`dock`,
 * `place`), or stay hidden until asked for (`place`, from Settings, Appearance). The list and the
 * details are never hidden: they hold the navigation and what matters.
 *
 * What was chosen is kept by this browser (`barney.layout`: sizes in pixels, `dock`, `terminals`)
 * and lives on <html> as the `--barney-layout-*` variables and `data-barney-dock` /
 * `data-barney-terminals`, which the inline script of base.html.twig sets again before the next
 * page paints (`window.barneyApplyLayout`), so nothing jumps. The main pane always keeps a least
 * width: in a window too narrow for what was chosen, the terminal logs give way first, then the
 * details, then the list, then the left column, each down to its own least (`fit`); what was
 * chosen stays kept for a wider window. Below 992px the panes stack and there are no edges.
 */
const STORAGE = 'barney.layout';
const SIZES = ['sidebar', 'list', 'details', 'terminal', 'terminalWidth'];
const DEFAULT = { sidebar: 18.5, list: 21, details: 19, terminal: 14, terminalWidth: 28 };
const NARROW = { list: 17, details: 15 };
const LEAST = { sidebar: 14, list: 13, details: 15, terminal: 6, terminalWidth: 18 };
const MOST = { sidebar: 28, list: 34, details: 34, terminal: 48, terminalWidth: 60 };
const MAIN_LEAST = 25;
const GIVE_WAY = ['terminalWidth', 'details', 'list', 'sidebar'];
const PANES = { sidebar: '.barneySidebar', list: '.workspaceList', details: '.workspaceDetails', terminalWidth: '.terminals' };

export default class extends Controller {
	static targets = ['place'];

	connect() {
		this.kept = this.read();
		this.refit = () => this.fit();
		window.addEventListener('resize', this.refit);
		this.fit();
		this.show();
	}

	disconnect() {
		window.removeEventListener('resize', this.refit);
	}

	grab(event) {
		if (event.button !== 0) {
			return;
		}
		event.preventDefault();
		const edge = event.currentTarget;
		const key = this.keyOf(edge);
		const from = { x: event.clientX, y: event.clientY, size: this.sizeOf(key) };
		edge.setPointerCapture(event.pointerId);
		edge.classList.add('isGrabbed');
		document.body.classList.add('isResizing', key === 'terminal' ? 'isResizingRows' : 'isResizingColumns');
		const move = (moved) => {
			const grown = { sidebar: moved.clientX - from.x, list: moved.clientX - from.x, details: from.x - moved.clientX, terminal: from.y - moved.clientY, terminalWidth: from.x - moved.clientX }[key];
			this.set(key, from.size + grown);
		};
		const drop = () => {
			edge.removeEventListener('pointermove', move);
			edge.removeEventListener('pointerup', drop);
			edge.removeEventListener('pointercancel', drop);
			edge.classList.remove('isGrabbed');
			document.body.classList.remove('isResizing', 'isResizingRows', 'isResizingColumns');
			this.write();
		};
		edge.addEventListener('pointermove', move);
		edge.addEventListener('pointerup', drop);
		edge.addEventListener('pointercancel', drop);
	}

	nudge(event) {
		const key = this.keyOf(event.currentTarget);
		const step = this.rem();
		const grown = {
			sidebar: { ArrowLeft: -step, ArrowRight: step },
			list: { ArrowLeft: -step, ArrowRight: step },
			details: { ArrowLeft: step, ArrowRight: -step },
			terminal: { ArrowUp: step, ArrowDown: -step },
			terminalWidth: { ArrowLeft: step, ArrowRight: -step },
		}[key][event.key];
		if (grown === undefined) {
			return;
		}
		event.preventDefault();
		this.set(key, this.sizeOf(key) + grown);
		this.write();
	}

	reset(event) {
		delete this.kept[this.keyOf(event.currentTarget)];
		this.write();
		this.fit();
	}

	// The terminal logs, from the bottom to the right and back (the button on their bar).
	dock() {
		this.kept.dock = this.kept.dock === 'right' ? 'bottom' : 'right';
		this.place();
	}

	// Where the terminal logs are: `bottom`, `right` or `hidden` (Settings, Appearance).
	choose(event) {
		const { value } = event.params;
		this.kept.terminals = value === 'hidden' ? 'hidden' : 'shown';
		if (value !== 'hidden') {
			this.kept.dock = value;
		}
		this.place();
	}

	// Every size back to its own, the terminal logs where they were.
	forget() {
		SIZES.forEach((key) => delete this.kept[key]);
		this.place();
	}

	place() {
		this.write();
		if (window.barneyApplyLayout) {
			window.barneyApplyLayout();
		}
		this.fit();
		this.show();
	}

	show() {
		const now = this.kept.terminals === 'hidden' ? 'hidden' : (this.kept.dock === 'right' ? 'right' : 'bottom');
		for (const card of this.placeTargets) {
			const on = card.dataset.layoutValueParam === now;
			card.classList.toggle('isChosen', on);
			card.setAttribute('aria-pressed', String(on));
		}
	}

	set(key, pixels) {
		const rem = this.rem();
		this.kept[key] = Math.round(Math.min(MOST[key] * rem, Math.max(LEAST[key] * rem, pixels)));
		this.fit();
	}

	// Applies what is kept, then takes from the side panels what the main pane lacks.
	fit() {
		const size = {};
		SIZES.forEach((key) => { size[key] = this.kept[key]; });
		this.apply(size);
		const main = this.element.querySelector('.workspaceMain');
		if (!main || window.innerWidth < 992) {
			return;
		}
		const rem = this.rem();
		let lacking = MAIN_LEAST * rem - main.getBoundingClientRect().width;
		for (const key of GIVE_WAY) {
			if (lacking <= 0) {
				break;
			}
			const pane = this.paneOf(key);
			if (!pane) {
				continue;
			}
			const width = pane.getBoundingClientRect().width;
			const given = Math.min(lacking, Math.max(0, width - LEAST[key] * rem));
			if (given > 0) {
				size[key] = Math.floor(width - given);
				lacking -= given;
			}
		}
		this.apply(size);
	}

	apply(size) {
		const root = document.documentElement;
		SIZES.forEach((key) => {
			const name = '--barney-layout-' + key.replace(/[A-Z]/g, (letter) => '-' + letter.toLowerCase());
			if (Number.isFinite(size[key])) {
				root.style.setProperty(name, size[key] + 'px');
			} else {
				root.style.removeProperty(name);
			}
		});
	}

	// The panel a size is the width of, when it is there to give way.
	paneOf(key) {
		const root = document.documentElement;
		if (key === 'sidebar' && root.getAttribute('data-barney-sidebar') === 'rail') {
			return null;
		}
		if (key === 'terminalWidth' && root.getAttribute('data-barney-dock') !== 'right') {
			return null;
		}
		const pane = this.element.querySelector(PANES[key]);

		return pane && pane.getClientRects().length > 0 ? pane : null;
	}

	keyOf(edge) {
		const key = edge.dataset.layoutEdge;

		return key === 'terminal' && document.documentElement.getAttribute('data-barney-dock') === 'right' ? 'terminalWidth' : key;
	}

	sizeOf(key) {
		if (Number.isFinite(this.kept[key])) {
			return this.kept[key];
		}
		const pane = PANES[key] ? this.element.querySelector(PANES[key]) : null;
		if (pane && pane.getClientRects().length > 0) {
			return pane.getBoundingClientRect().width;
		}

		return ((window.innerWidth < 1200 ? NARROW[key] : undefined) ?? DEFAULT[key]) * this.rem();
	}

	rem() {
		return parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
	}

	read() {
		try {
			const kept = JSON.parse(window.localStorage.getItem(STORAGE) ?? '{}');

			return kept && typeof kept === 'object' ? kept : {};
		} catch (error) {
			return {};
		}
	}

	write() {
		try {
			window.localStorage.setItem(STORAGE, JSON.stringify(this.kept));
		} catch (error) {
			// Storage blocked: the arrangement lasts for this page only.
		}
	}
}
