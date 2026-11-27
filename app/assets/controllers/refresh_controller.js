import { Controller } from '@hotwired/stimulus';

/*
 * Keeps a part of the page current while something runs on a host: every few seconds it asks the
 * page again and replaces this element with the same element of the answer. It stops when the
 * answer's element no longer asks to be refreshed (the work ended). Nothing is sent but a GET.
 */
export default class extends Controller {
	static values = { every: { type: Number, default: 2000 } };

	connect() {
		this.timer = setTimeout(() => this.reload(), this.everyValue);
	}

	disconnect() {
		clearTimeout(this.timer);
	}

	async reload() {
		try {
			const answer = await fetch(window.location.href, { headers: { 'X-Requested-With': 'refresh' }, credentials: 'same-origin' });
			if (!answer.ok) {
				return;
			}
			const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
			const fresh = page.getElementById(this.element.id);
			if (fresh) {
				this.element.replaceWith(fresh);
			}
		} catch (error) {
			this.timer = setTimeout(() => this.reload(), this.everyValue * 2);
		}
	}
}
