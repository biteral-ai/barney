import { Controller } from '@hotwired/stimulus';

/*
 * Shows the panels made for the option chosen in a Field:Segments or Field:Options inside this element (its radios act on `switch#show`), and hides
 * and disables the others, so their fields are neither seen, checked nor sent. The page draws the
 * right panels already; this keeps them right as the person chooses (and after going back).
 */
export default class extends Controller {
	static targets = ['panel'];

	connect() {
		this.show();
	}

	show() {
		const chosen = this.element.querySelector('input[type="radio"][data-action~="switch#show"]:checked');
		if (!chosen) {
			return;
		}
		this.panelTargets.forEach((panel) => {
			const on = panel.dataset.switchFor === chosen.value;
			panel.hidden = !on;
			panel.disabled = !on;
		});
	}
}
