import { Controller } from '@hotwired/stimulus';

/*
 * Components Log and Conversations:Thread: shows the end, where the newest lines are. When the
 * part was just refreshed while the person had scrolled up to read (refresh_controller.js sets
 * `data-scroll-at`), it stays where they were instead.
 */
export default class extends Controller {
	connect() {
		const kept = this.element.dataset.scrollAt;
		if (kept !== undefined) {
			delete this.element.dataset.scrollAt;
			this.element.scrollTop = Number(kept);
			return;
		}
		this.element.scrollTop = this.element.scrollHeight;
	}
}
