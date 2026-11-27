import { Controller } from '@hotwired/stimulus';

/*
 * Component ThemeSwitch: cycles the colours through follow the system, light and dark, and
 * remembers the choice in this browser. The page's first paint already has the right theme:
 * templates/base.html.twig applies the stored choice before the styles load.
 */
const ORDER = ['system', 'light', 'dark'];

export default class extends Controller {
	static targets = ['icon'];
	static values = { icons: Object };

	connect() {
		this.media = matchMedia('(prefers-color-scheme: dark)');
		this.onSystemChange = () => this.apply();
		this.media.addEventListener('change', this.onSystemChange);
		this.apply();
	}

	disconnect() {
		this.media.removeEventListener('change', this.onSystemChange);
	}

	next() {
		const choice = ORDER[(ORDER.indexOf(this.choice()) + 1) % ORDER.length];
		try { localStorage.setItem('lenny.theme', choice); } catch (error) { /* storage blocked: this page only */ }
		this.current = choice;
		this.apply();
	}

	choice() {
		if (this.current) {
			return this.current;
		}
		try { return localStorage.getItem('lenny.theme') || 'system'; } catch (error) { return 'system'; }
	}

	apply() {
		const choice = this.choice();
		const dark = choice === 'dark' || (choice === 'system' && this.media.matches);
		document.documentElement.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
		this.iconTargets.forEach((icon) => { icon.hidden = icon.dataset.choice !== choice; });
	}
}
