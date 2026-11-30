import { Controller } from '@hotwired/stimulus';

/*
 * Component Runs:Model: the button shows the chosen model's name; choosing a model in its menu
 * updates it, closes the menu (by its own toggle, as a click outside would) and remembers the
 * model in this browser (`barney.model`). On load the model chosen last is chosen again when the
 * project's program offers it; otherwise the default the page chose stays.
 */
export default class extends Controller {
	static targets = ['button', 'current', 'option'];

	connect() {
		let last = null;
		try {
			last = localStorage.getItem('barney.model');
		} catch (error) {
			// Without storage the default model stays chosen.
		}
		const option = this.optionTargets.find((each) => each.value === last);
		if (option) {
			option.checked = true;
		}
		this.show();
	}

	choose(event) {
		try {
			localStorage.setItem('barney.model', event.currentTarget.value);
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
		const name = chosen.dataset.name;
		this.currentTarget.textContent = name;
		this.buttonTarget.title = chosen.closest('.barneyModelItem').querySelector('.barneyModelName').textContent.trim();
		this.buttonTarget.setAttribute('aria-label', name);
	}
}
