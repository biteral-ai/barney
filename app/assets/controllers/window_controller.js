import { Controller } from '@hotwired/stimulus';

/*
 * Component Window: minimizes and restores its panels, from their buttons or the keys \ [ ],
 * and remembers the choice in this browser. Moves to the person's account once people have
 * accounts, so it follows them to another browser.
 */
const PANELS = { rail: 'isRailMin', list: 'isListMin', facts: 'isFactsMin' };
const KEYS = { '\\': 'rail', '[': 'list', ']': 'facts' };

function recall(key) {
	try { return localStorage.getItem('lenny.window.'+key); } catch (error) { return null; }
}

function keep(key, value) {
	try { localStorage.setItem('lenny.window.'+key, value); } catch (error) { /* storage blocked: the choice lasts this page only */ }
}

export default class extends Controller {
	connect() {
		for (const [panel, className] of Object.entries(PANELS)) {
			this.element.classList.toggle(className, recall(panel) === '1');
		}
		this.onKey = (event) => {
			if (event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input, textarea, select, [contenteditable]')) {
				return;
			}
			if (KEYS[event.key]) {
				this.flip(KEYS[event.key]);
			}
		};
		document.addEventListener('keydown', this.onKey);
	}

	disconnect() {
		document.removeEventListener('keydown', this.onKey);
	}

	toggle(event) {
		this.flip(event.params.panel);
	}

	flip(panel) {
		keep(panel, this.element.classList.toggle(PANELS[panel]) ? '1' : '0');
	}
}
