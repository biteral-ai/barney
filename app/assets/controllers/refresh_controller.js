import { Controller } from '@hotwired/stimulus';

/*
 * Keeps a part of the page current while something runs (a step on a host, an agent's turn): every
 * few seconds it asks the page again and puts the answer's copy of this element in its place. It
 * stops when the answer's copy no longer asks to be refreshed (the work ended).
 *
 * What the person sees is kept across a refresh: a part they unfolded (`details` with an id) stays
 * unfolded, a scrolled area (`scroll-end`) they scrolled up in stays where they are, and a notice
 * already shown (inside a `data-refresh-slot`) stays when the fresh copy brings none. Elements of
 * the page marked `data-refresh-also` (with an id) are brought up to date at the same time, so the
 * rest of the page does not lag behind (a job's cost when its turn ends); never a part that holds
 * a form, which would lose what is being typed. When the rest of the page must follow a change
 * this part cannot carry (other panes appear, forms are no longer what the server holds), the part
 * carries a `data-refresh-stamp`: once the answer's stamp differs, the whole page is loaded again.
 *
 * It waits while the tab is hidden, tries again more slowly when the page does not answer (a
 * restart, a restore), and reloads the whole page when the answer is somewhere else (signed out):
 * it never stops silently. Nothing is sent but a GET.
 */
export default class extends Controller {
	static values = { every: { type: Number, default: 2000 } };

	connect() {
		this.failures = 0;
		this.onVisible = () => {
			if (!document.hidden && !this.timer) {
				this.reload();
			}
		};
		document.addEventListener('visibilitychange', this.onVisible);
		this.schedule(this.everyValue);
	}

	disconnect() {
		clearTimeout(this.timer);
		this.timer = null;
		document.removeEventListener('visibilitychange', this.onVisible);
	}

	schedule(delay) {
		clearTimeout(this.timer);
		this.timer = setTimeout(() => {
			this.timer = null;
			if (!document.hidden) {
				this.reload();
			}
		}, delay);
	}

	async reload() {
		let answer;
		try {
			answer = await fetch(window.location.href, { headers: { 'X-Requested-With': 'refresh' }, credentials: 'same-origin' });
		} catch (error) {
			this.retry();
			return;
		}
		if (answer.redirected) {
			window.location.reload();
			return;
		}
		// The page is gone (what it showed was removed elsewhere): loaded again, to say so, instead of
		// asked for again for ever.
		if (answer.status === 404 || answer.status === 410) {
			window.location.reload();
			return;
		}
		if (!answer.ok) {
			this.retry();
			return;
		}
		this.failures = 0;
		const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
		const fresh = page.getElementById(this.element.id);
		if (!fresh) {
			window.location.reload();
			return;
		}
		if ((fresh.dataset.refreshStamp ?? '') !== (this.element.dataset.refreshStamp ?? '')) {
			window.location.reload();
			return;
		}
		this.keep(this.element, fresh);
		page.querySelectorAll('[data-refresh-also][id]').forEach((also) => {
			document.getElementById(also.id)?.replaceWith(document.importNode(also, true));
		});
		this.element.replaceWith(document.importNode(fresh, true));
	}

	retry() {
		this.failures += 1;
		this.schedule(Math.min(this.everyValue * 2 ** this.failures, 30000));
	}

	/*
	 * Carries into the fresh copy what the person has done with the current one.
	 */
	keep(current, fresh) {
		current.querySelectorAll('details[id][open]').forEach((details) => {
			fresh.querySelector('#' + CSS.escape(details.id))?.setAttribute('open', '');
		});
		const scrolled = current.querySelector('[data-controller~="scroll-end"]');
		const freshScrolled = fresh.querySelector('[data-controller~="scroll-end"]');
		if (scrolled && freshScrolled && scrolled.scrollHeight - scrolled.scrollTop - scrolled.clientHeight > 24) {
			freshScrolled.dataset.scrollAt = String(scrolled.scrollTop);
		}
		current.querySelectorAll('[data-refresh-slot]').forEach((slot) => {
			const freshSlot = fresh.querySelector('[data-refresh-slot="' + CSS.escape(slot.dataset.refreshSlot) + '"]');
			if (freshSlot && freshSlot.children.length === 0 && slot.children.length > 0) {
				freshSlot.replaceChildren(...Array.from(slot.childNodes).map((node) => node.cloneNode(true)));
			}
		});
	}
}
