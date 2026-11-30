import { Controller } from '@hotwired/stimulus';

/*
 * Component Runs:Model: the button shows the chosen model's name; choosing a model in its menu
 * updates it, closes the menu (by its own toggle: the menu stays open on clicks inside it, so
 * "More models" can open the rest of the list) and remembers the model in this browser
 * (`barney.model`). On load the model chosen last is chosen again when the project's provider
 * offers it, opening "More models" when it is one of those; otherwise the default the page chose
 * stays. Each time the chosen model changes it says which effort levels it accepts
 * (`model:changed`, `detail.efforts`: a list, or null when not known), for the effort switch.
 */
export default class extends Controller {
	static targets = ['button', 'current', 'option', 'moreButton', 'others'];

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
			if (this.hasOthersTarget && this.othersTarget.contains(option)) {
				this.open(true);
			}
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

	more() {
		this.open(this.othersTarget.hidden);
	}

	open(shown) {
		this.othersTarget.hidden = !shown;
		this.moreButtonTarget.setAttribute('aria-expanded', shown ? 'true' : 'false');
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
		this.dispatch('changed', { detail: { efforts: chosen.dataset.efforts ? JSON.parse(chosen.dataset.efforts) : null } });
	}
}
