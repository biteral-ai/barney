import { Controller } from '@hotwired/stimulus';

/*
 * Component Terminals:Panel: the terminal logs panel at the foot of every page. A tab per source of
 * output on the work hosts (a project's environment), its output under the tabs, all drawn here
 * from the page's `snapshot` and kept current by asking `url` every `every` milliseconds while the
 * browser tab is shown (TerminalsController). Each answer names every terminal with its `version`;
 * the text comes only for those whose version changed since the last answer (`known`).
 *
 * - A terminal's tab shows unless the person closed it during this same run of its source: a new
 *   run (a step started again) opens it again, and so does asking for it (`terminals:show` on the
 *   window, from Terminals:Show on its project's page). With no tab to show, the panel is hidden.
 * - The panel folds to its bar and back. A step this browser has not seen start (building,
 *   cloning, setting up a project) unfolds it on that step's tab, whatever Follow says; a browser
 *   seeing the panel for the first time starts folded.
 * - A tab not shown whose output changed carries a badge until it is shown.
 * - "Follow" shows the tab that got output last, as each answer arrives.
 * - The output is drawn as a terminal draws it: a carriage return starts its line again (a
 *   progress line ends as its last state), colour and cursor codes are left out. It stays at its
 *   end as lines arrive, unless the person scrolled up to read.
 *
 * What the person chose (closed tabs, the tab shown, what they have seen, the runs seen start,
 * folded or not, Follow) is kept by the
 * browser as `barney.terminals`, so it survives going from page to page; without storage the panel
 * still works, forgetting it on the next page. Nothing is sent but a GET.
 */
const STORAGE = 'barney.terminals';
const ANSI = /\u001b\[[0-9;?]*[ -\/]*[@-~]|\u001b[@-Z\\-_]/g;

export default class extends Controller {
	static targets = ['tabs', 'outputs', 'follow', 'tab', 'collapse', 'expand'];
	static values = { snapshot: Object, url: String, every: { type: Number, default: 2000 } };

	connect() {
		this.terminals = new Map();
		this.tabs = new Map();
		this.outputs = new Map();
		this.choices = this.load();
		this.followTarget.checked = this.choices.follow;
		this.update(this.snapshotValue.terminals ?? [], true);

		this.failures = 0;
		this.onVisible = () => {
			if (!document.hidden && !this.timer) {
				this.poll();
			}
		};
		document.addEventListener('visibilitychange', this.onVisible);
		// Another tab of Barney changed the choices (a tab closed there, the panel folded): they are
		// this browser's, not this page's, so this page takes them instead of writing its own over them.
		this.onStorage = (event) => {
			if (event.key === STORAGE) {
				this.choices = this.load();
				this.kept = event.newValue;
				this.followTarget.checked = this.choices.follow;
				this.draw();
			}
		};
		window.addEventListener('storage', this.onStorage);
		this.schedule(this.everyValue);
	}

	disconnect() {
		clearTimeout(this.timer);
		this.timer = null;
		document.removeEventListener('visibilitychange', this.onVisible);
		window.removeEventListener('storage', this.onStorage);
	}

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
		const url = new URL(this.urlValue, window.location.href);
		this.terminals.forEach((terminal, key) => url.searchParams.set('known[' + key + ']', terminal.version));
		let answer;
		try {
			answer = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
		} catch (error) {
			this.retry();
			return;
		}
		if (answer.redirected) {
			window.location.reload();
			return;
		}
		if (!answer.ok) {
			this.retry();
			return;
		}
		let body;
		try {
			body = await answer.json();
		} catch (error) {
			this.retry();
			return;
		}
		this.failures = 0;
		this.update(body.terminals ?? [], false);
		this.schedule(this.everyValue);
	}

	retry() {
		this.failures += 1;
		this.schedule(Math.min(this.everyValue * 2 ** this.failures, 30000));
	}

	/*
	 * Takes an answer's terminals in: their text where it came, which ones got output since the
	 * last answer, then what to show.
	 */
	update(list, first) {
		const fresh = new Map();
		let newest = null;
		let started = null;
		list.forEach((each) => {
			const before = this.terminals.get(each.key);
			const text = each.text ?? before?.text ?? '';
			const terminal = { ...each, text };
			fresh.set(each.key, terminal);
			const changed = before === undefined ? !first : before.version !== each.version || before.run !== each.run;
			if (changed && (newest === null || terminal.heard >= newest.heard)) {
				newest = terminal;
			}
			if (each.state === 'running' && this.choices.runs[each.key] !== each.run && (started === null || terminal.heard >= started.heard)) {
				started = terminal;
			}
			this.choices.runs[each.key] = each.run;
		});
		this.terminals = fresh;

		if (first && this.choices.firstVisit) {
			// A browser that has never seen the panel starts with nothing marked new.
			fresh.forEach((terminal, key) => {
				this.choices.seen[key] = terminal.version;
			});
		}
		this.forgetGone();

		const open = this.openKeys();
		if (newest !== null && open.includes(newest.key) && (this.choices.follow || !open.includes(this.choices.selected))) {
			this.choices.selected = newest.key;
		}
		if (started !== null) {
			this.choices.selected = started.key;
			this.choices.collapsed = false;
		}
		if (!open.includes(this.choices.selected)) {
			this.choices.selected = this.latestOf(open);
		}
		this.draw();
		// A tab asked for before the panel had heard of it (Terminals:Show, a step just started).
		if (this.wanted && this.terminals.has(this.wanted)) {
			this.reveal({ detail: { key: this.wanted } });
		}
	}

	/* The keys of the tabs to show, in the answer's order. */
	openKeys() {
		return Array.from(this.terminals.values())
			.filter((terminal) => this.choices.closed[terminal.key] !== terminal.run)
			.map((terminal) => terminal.key);
	}

	latestOf(keys) {
		let latest = null;
		keys.forEach((key) => {
			const terminal = this.terminals.get(key);
			if (latest === null || terminal.heard > this.terminals.get(latest).heard) {
				latest = key;
			}
		});
		return latest;
	}

	draw() {
		const open = this.openKeys();
		const selected = this.choices.selected;
		if (selected !== null && !this.choices.collapsed) {
			this.choices.seen[selected] = this.terminals.get(selected).version;
		}
		this.save();

		this.element.hidden = open.length === 0;
		const collapsed = this.choices.collapsed;
		this.element.classList.toggle('isCollapsed', collapsed);
		this.collapseTarget.hidden = collapsed;
		this.expandTarget.hidden = !collapsed;
		this.tabs.forEach((tab, key) => {
			if (!open.includes(key)) {
				tab.remove();
				this.tabs.delete(key);
				this.outputs.get(key)?.remove();
				this.outputs.delete(key);
			}
		});
		open.forEach((key) => {
			const terminal = this.terminals.get(key);
			const tab = this.tabs.get(key) ?? this.makeTab(key);
			const output = this.outputs.get(key) ?? this.makeOutput(key);
			this.tabsTarget.appendChild(tab);
			const on = key === selected;
			const shown = on && !collapsed;
			tab.classList.toggle('isSelected', on);
			const button = tab.querySelector('[role=tab]');
			button.setAttribute('aria-selected', on ? 'true' : 'false');
			button.tabIndex = on ? 0 : -1;
			tab.querySelector('.terminalsTabTitle').textContent = terminal.title;
			tab.querySelector('.terminalsTabRunning').hidden = terminal.state !== 'running';
			tab.querySelector('.terminalsTabFailed').hidden = terminal.state !== 'failed';
			tab.querySelector('.terminalsTabNew').hidden = shown || this.choices.seen[key] === terminal.version;
			this.write(output, terminal);
			const wasHidden = output.hidden;
			output.hidden = !shown;
			if (shown && wasHidden) {
				output.scrollTop = output.scrollHeight;
			}
		});
	}

	makeTab(key) {
		const tab = this.tabTarget.content.firstElementChild.cloneNode(true);
		tab.dataset.key = key;
		tab.querySelector('[role=tab]').setAttribute('aria-controls', this.outputId(key));
		this.tabs.set(key, tab);
		return tab;
	}

	makeOutput(key) {
		const output = document.createElement('pre');
		output.className = 'terminalsOutput';
		output.id = this.outputId(key);
		output.setAttribute('role', 'tabpanel');
		output.tabIndex = 0;
		output.hidden = true;
		this.outputsTarget.appendChild(output);
		this.outputs.set(key, output);
		return output;
	}

	outputId(key) {
		return 'terminal-' + key.replace(/[^a-z0-9-]/g, '-');
	}

	/* Puts a terminal's text in its place when it changed, staying at the end if it was there. */
	write(output, terminal) {
		if (output.dataset.version === terminal.version) {
			return;
		}
		const atEnd = output.scrollHeight - output.scrollTop - output.clientHeight < 24;
		output.dataset.version = terminal.version;
		output.textContent = this.screen(terminal.text);
		if (atEnd) {
			output.scrollTop = output.scrollHeight;
		}
	}

	/* What a terminal would show for this text. */
	screen(text) {
		return text
			.replace(ANSI, '')
			.replace(/\r\n/g, '\n')
			.split('\n')
			.map((line) => {
				const parts = line.split('\r').filter((part) => part !== '');
				return parts.length > 0 ? parts[parts.length - 1] : '';
			})
			.join('\n');
	}

	select(event) {
		this.choices.selected = event.currentTarget.closest('[data-key]').dataset.key;
		this.choices.collapsed = false;
		this.draw();
	}

	collapse() {
		this.choices.collapsed = true;
		this.draw();
		this.expandTarget.querySelector('button')?.focus();
	}

	expand() {
		this.choices.collapsed = false;
		this.draw();
		this.collapseTarget.querySelector('button')?.focus();
	}

	/* The arrow keys move between tabs, as in any tab list. */
	move(event) {
		const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
		if (step === undefined) {
			return;
		}
		event.preventDefault();
		const open = this.openKeys();
		const at = open.indexOf(this.choices.selected);
		this.choices.selected = open[(at + step + open.length) % open.length];
		this.draw();
		this.tabs.get(this.choices.selected)?.querySelector('[role=tab]').focus();
	}

	close(event) {
		const key = event.currentTarget.closest('[data-key]').dataset.key;
		const terminal = this.terminals.get(key);
		if (terminal === undefined) {
			return;
		}
		this.choices.closed[key] = terminal.run;
		if (this.choices.selected === key) {
			this.choices.selected = this.latestOf(this.openKeys());
		}
		this.draw();
	}

	/*
	 * A source's tab asked for from elsewhere (Terminals:Show on a project's page, `terminals:show`
	 * on the window): opened again if it was closed, selected, the panel unfolded.
	 */
	reveal(event) {
		const key = event.detail?.key;
		if (!this.terminals.has(key)) {
			// Not heard of yet (its step started a moment ago): shown as soon as it is.
			this.wanted = key;

			return;
		}
		this.wanted = null;
		delete this.choices.closed[key];
		this.choices.selected = key;
		this.choices.collapsed = false;
		// Asked for by name: shown on this page even where the panel is hidden for good.
		this.element.classList.add('isAsked');
		this.draw();
		this.tabs.get(key)?.querySelector('[role=tab]').focus();
	}

	follow() {
		this.choices.follow = this.followTarget.checked;
		if (this.choices.follow) {
			this.choices.selected = this.latestOf(this.openKeys());
		}
		this.draw();
	}

	/* Drops what is remembered about sources that are gone (a project removed). */
	forgetGone() {
		['closed', 'seen', 'runs'].forEach((which) => {
			Object.keys(this.choices[which]).forEach((key) => {
				if (!this.terminals.has(key)) {
					delete this.choices[which][key];
				}
			});
		});
	}

	load() {
		const choices = { closed: {}, seen: {}, runs: {}, follow: false, collapsed: true, selected: null, firstVisit: true };
		try {
			const kept = JSON.parse(window.localStorage.getItem(STORAGE) ?? 'null');
			if (kept && typeof kept === 'object') {
				choices.closed = kept.closed && typeof kept.closed === 'object' ? kept.closed : {};
				choices.seen = kept.seen && typeof kept.seen === 'object' ? kept.seen : {};
				choices.runs = kept.runs && typeof kept.runs === 'object' ? kept.runs : {};
				choices.follow = kept.follow === true;
				choices.collapsed = kept.collapsed !== false;
				choices.selected = typeof kept.selected === 'string' ? kept.selected : null;
				choices.firstVisit = false;
			}
		} catch (error) {
			// No storage (a private window, blocked site data): start afresh on each page.
		}
		return choices;
	}

	save() {
		const choices = JSON.stringify({
			closed: this.choices.closed,
			seen: this.choices.seen,
			runs: this.choices.runs,
			follow: this.choices.follow,
			collapsed: this.choices.collapsed,
			selected: this.choices.selected,
		});
		// Only what changed is written: a page that merely draws does not overwrite another tab's choices.
		if (choices === this.kept) {
			return;
		}
		this.kept = choices;
		try {
			window.localStorage.setItem(STORAGE, choices);
		} catch (error) {
			// No storage: the panel keeps working on this page.
		}
	}
}
