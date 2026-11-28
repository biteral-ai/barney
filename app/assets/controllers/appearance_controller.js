import { Controller } from '@hotwired/stimulus';

/*
 * Settings, Appearance: chooses the theme, the light or dark side and the conversations' typeface,
 * remembers them in this browser and applies them at once (the page's first paint applies them too: base.html.twig).
 * A theme that only exists dark (Dracula, Nord) makes the mode choice moot; the screen says so.
 */
export default class extends Controller {
	static targets = ['theme', 'mode', 'darkOnly', 'chatFont'];

	static KEYS = { theme: 'barney.theme', mode: 'barney.mode', chatFont: 'barney.chatFont' };

	connect() {
		this.show();
	}

	choose(event) {
		const { kind, value } = event.params;
		try { localStorage.setItem(this.constructor.KEYS[kind], value); } catch (error) { /* storage blocked: this page only */ }
		if (window.barneyApplyTheme) { window.barneyApplyTheme(); }
		this.show();
	}

	show() {
		let theme = 'iris';
		let mode = 'system';
		const chatFont = document.documentElement.getAttribute('data-barney-chat-font') || 'atkinson-hyperlegible';
		try {
			theme = localStorage.getItem('barney.theme') || 'iris';
			mode = localStorage.getItem('barney.mode') || 'system';
		} catch (error) { /* storage blocked: the defaults */ }
		let darkOnly = false;
		for (const card of this.themeTargets) {
			const on = card.dataset.appearanceValueParam === theme;
			card.classList.toggle('isChosen', on);
			card.setAttribute('aria-pressed', String(on));
			if (on && card.dataset.darkOnly === 'yes') { darkOnly = true; }
		}
		for (const card of this.modeTargets) {
			const on = card.dataset.appearanceValueParam === mode;
			card.classList.toggle('isChosen', on);
			card.setAttribute('aria-pressed', String(on));
			card.disabled = darkOnly;
		}
		for (const note of this.darkOnlyTargets) { note.hidden = !darkOnly; }
		for (const card of this.chatFontTargets) {
			const on = card.dataset.appearanceValueParam === chatFont;
			card.classList.toggle('isChosen', on);
			card.setAttribute('aria-pressed', String(on));
		}
	}
}
