import { Controller } from '@hotwired/stimulus';

/*
 * Component Conversations:Thread, the box to write in: Enter sends, Shift+Enter starts a new line,
 * and the box grows with what is written (up to its maximum, then it scrolls).
 */
export default class extends Controller {
	static targets = ['field'];

	connect() {
		this.grow();
	}

	key(event) {
		if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
			event.preventDefault();
			if (this.fieldTarget.value.trim() !== '') {
				this.element.requestSubmit();
			}
		}
	}

	grow() {
		this.fieldTarget.style.height = 'auto';
		this.fieldTarget.style.height = this.fieldTarget.scrollHeight + 'px';
	}
}
