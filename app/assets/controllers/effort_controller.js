import { Controller } from '@hotwired/stimulus';

/*
 * Component Runs:Effort: chooses again the effort this browser chose last (`barney.effort`), when
 * the project's program offers it; otherwise the recommended one the page already chose stays.
 */
export default class extends Controller {
	static targets = ['option'];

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
	}

	remember(event) {
		try {
			localStorage.setItem('barney.effort', event.currentTarget.value);
		} catch (error) {
			// Without storage the choice lasts for this page only.
		}
	}
}
