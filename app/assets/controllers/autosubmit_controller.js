import { Controller } from '@hotwired/stimulus';

/*
 * Submits the field's form as soon as its value changes (the project selector). Without
 * JavaScript, the form's own button does it.
 */
export default class extends Controller {
	submit() {
		this.element.form.requestSubmit();
	}
}
