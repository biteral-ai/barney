import { Controller } from '@hotwired/stimulus';

/*
 * Component Log: shows the end of the output, where the newest lines are.
 */
export default class extends Controller {
	connect() {
		this.element.scrollTop = this.element.scrollHeight;
	}
}
