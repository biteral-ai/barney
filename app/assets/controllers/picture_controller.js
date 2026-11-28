import { Controller } from '@hotwired/stimulus';

/*
 * Component PictureField: sends the form as soon as a picture is chosen, so there is no second
 * button to press.
 */
export default class extends Controller {
	send(event) {
		if (event.currentTarget.files.length > 0) {
			this.element.requestSubmit();
		}
	}
}
