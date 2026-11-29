import { Controller } from '@hotwired/stimulus';

/*
 * Component Runs:Effort: the button shows the chosen level's icon and name; choosing a level in its
 * menu updates it, closes the menu (by its own toggle, as a click outside would) and remembers the
 * level in this browser (`barney.effort`). On load the level chosen last is chosen again when the
 * project's program offers it; otherwise the recommended one the page chose stays.
 */
export default class extends Controller {
	static targets = ['button', 'current', 'option'];

	connect() {
		let last = null;
		try {
			last = localStorage.getItem('barney.effort');
		} catch (error) {
			// Without storage the recommended level stays chosen.
		}
		const option = this.optionTargets.find((each) => each.value === last);
		if (option) {
			option.checked = true;
		}
		this.show();
	}

	choose(event) {
		try {
			localStorage.setItem('barney.effort', event.currentTarget.value);
		} catch (error) {
			// Without storage the choice lasts for this page only.
		}
		this.show();
		if (this.buttonTarget.getAttribute('aria-expanded') === 'true') {
			this.buttonTarget.click();
		}
		this.buttonTarget.focus();
	}

	show() {
		const chosen = this.optionTargets.find((each) => each.checked);
		if (!chosen) {
			return;
		}
		const row = chosen.closest('.barneyEffortItem');
		this.currentTarget.replaceChildren(row.querySelector('.barneyEffortBars').cloneNode(true));
		const name = row.querySelector('.barneyEffortName').textContent.trim();
		this.buttonTarget.title = name;
		this.buttonTarget.setAttribute('aria-label', name);
	}
}
