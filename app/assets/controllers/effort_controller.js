import { Controller } from '@hotwired/stimulus';

/*
 * Component Runs:Effort: the button shows the chosen level's icon and name; choosing a level in its
 * menu updates it, closes the menu (by its own toggle, as a click outside would) and remembers the
 * level in this browser (`barney.effort`). On load the level chosen last is chosen again when the
 * project's program offers it; otherwise the recommended one the page chose stays.
 *
 * It offers only the levels the chosen model accepts, as the model switch of the same form says
 * (its chosen radio's `data-efforts` on load, then `model:changed`): the others are hidden and
 * disabled, so they are never sent; a chosen level the model refuses moves to the nearest one below
 * it that it accepts. A model that accepts none hides the switch, and the turn takes the program's
 * own default. A model whose levels are not known keeps them all.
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
		this.locked = this.buttonTarget.disabled;
		this.form = this.element.closest('form');
		this.onModel = (event) => this.limit(event.detail.efforts);
		if (this.form) {
			this.form.addEventListener('model:changed', this.onModel);
			const model = this.form.querySelector('input[name="model"]:checked');
			this.limit(model && model.dataset.efforts ? JSON.parse(model.dataset.efforts) : null);
		} else {
			this.show();
		}
	}

	disconnect() {
		if (this.form) {
			this.form.removeEventListener('model:changed', this.onModel);
		}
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

	limit(efforts) {
		const accepted = (each) => efforts === null || efforts.includes(each.value);
		this.optionTargets.forEach((each) => {
			each.closest('.barneyEffortItem').hidden = !accepted(each);
			each.disabled = this.locked || !accepted(each);
		});
		this.element.hidden = efforts !== null && efforts.length === 0;
		const index = this.optionTargets.findIndex((each) => each.checked);
		if (index >= 0 && !accepted(this.optionTargets[index])) {
			const below = this.optionTargets.slice(0, index).filter(accepted);
			const nearest = below.length > 0 ? below[below.length - 1] : this.optionTargets.find(accepted);
			if (nearest) {
				nearest.checked = true;
			}
		}
		this.show();
	}

	show() {
		const chosen = this.optionTargets.find((each) => each.checked && !each.closest('.barneyEffortItem').hidden);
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
