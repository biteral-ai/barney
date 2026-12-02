import { Controller } from '@hotwired/stimulus';
import { Tooltip } from '@tabler/core';

/*
 * Tooltips, everywhere (on <body>): anything with a `title` (or, in the dashboard's SVG,
 * `data-tooltip`) shows Tabler's tooltip, in the theme's colours, instead of the browser's own. The
 * text is read when it shows, so a script may change a `title` any time (the model and effort
 * switches do): it is taken off the element at once, so the browser never shows its own as well.
 *
 * A tooltip says what is not on the screen already: one whose text the element shows in full (a
 * link's own label, a name not cut short) never shows. The same element shows it where its label is
 * hidden (the left column folded into a rail) or cut short (`text-truncate`).
 *
 * Shown while the pointer rests on it, and on focus from the keyboard only: a click focuses what it
 * clicks, and a tooltip shown for that focus would stay until something else took it. One at a
 * time, the innermost. Hidden on a press, on Escape, when the pointer leaves, when its element is
 * taken off the page (a part refreshed, a menu closed), and when the window loses sight of it.
 */
const SELECTOR = '[title], [data-tooltip], [data-bs-original-title]';
const SHOW_AFTER = 250;

export default class extends Controller {
	connect() {
		this.shown = null;
		this.over = (event) => this.enter(this.owner(event.target), false);
		this.out = (event) => {
			const left = this.owner(event.target);
			// Still inside the same element (moving between its own children): it stays.
			if (left && !(event.relatedTarget instanceof Node && left.contains(event.relatedTarget))) {
				this.leave(left);
			}
		};
		this.focused = (event) => {
			const owner = this.owner(event.target);
			if (owner && owner.matches(':focus-visible')) {
				this.enter(owner, true);
			}
		};
		this.blurred = (event) => this.leave(this.owner(event.target));
		this.pressed = () => this.hideAll();
		this.key = (event) => {
			if (event.key === 'Escape') {
				this.hideAll();
			}
		};
		this.away = () => this.hideAll();
		this.element.addEventListener('mouseover', this.over);
		this.element.addEventListener('mouseout', this.out);
		this.element.addEventListener('focusin', this.focused);
		this.element.addEventListener('focusout', this.blurred);
		this.element.addEventListener('pointerdown', this.pressed, true);
		document.addEventListener('keydown', this.key);
		window.addEventListener('blur', this.away);
		document.addEventListener('visibilitychange', this.away);
		// An element taken off the page with its tooltip shown would leave the tooltip behind.
		this.watch = new MutationObserver(() => {
			if (this.shown && !this.shown.isConnected) {
				this.hideAll();
			}
		});
		this.watch.observe(this.element, { childList: true, subtree: true });
	}

	disconnect() {
		this.element.removeEventListener('mouseover', this.over);
		this.element.removeEventListener('mouseout', this.out);
		this.element.removeEventListener('focusin', this.focused);
		this.element.removeEventListener('focusout', this.blurred);
		this.element.removeEventListener('pointerdown', this.pressed, true);
		document.removeEventListener('keydown', this.key);
		window.removeEventListener('blur', this.away);
		document.removeEventListener('visibilitychange', this.away);
		this.watch.disconnect();
		this.hideAll();
	}

	// The element whose tooltip an event is about: the innermost with one.
	owner(target) {
		return target instanceof Element ? target.closest(SELECTOR) : null;
	}

	enter(owner, now) {
		if (!owner || owner === this.shown) {
			return;
		}
		clearTimeout(this.pending);
		this.pending = setTimeout(() => this.show(owner), now ? 0 : SHOW_AFTER);
	}

	leave(owner) {
		clearTimeout(this.pending);
		if (owner && owner === this.shown) {
			this.hideAll();
		}
	}

	show(owner) {
		if (!owner.isConnected) {
			return;
		}
		const text = this.textOf(owner);
		this.hideAll();
		if (text === '' || this.saysAlready(owner, text)) {
			return;
		}
		Tooltip.getOrCreateInstance(owner, {
			trigger: 'manual',
			container: 'body',
			customClass: 'barneyTooltip',
			title: () => this.textOf(owner),
		}).show();
		this.shown = owner;
	}

	hideAll() {
		clearTimeout(this.pending);
		if (this.shown) {
			Tooltip.getInstance(this.shown)?.dispose();
			this.shown = null;
		}
		// Whatever a tooltip left on the page (its element went first).
		document.querySelectorAll('.tooltip.barneyTooltip').forEach((tip) => tip.remove());
	}

	// The tooltip's text, the `title` moved aside so the browser never shows its own.
	textOf(owner) {
		const title = owner.getAttribute('title');
		if (title) {
			owner.setAttribute('data-bs-original-title', title);
			owner.removeAttribute('title');
		}

		return (owner.getAttribute('data-tooltip') || owner.getAttribute('data-bs-original-title') || '').trim();
	}

	// Whether the element shows this text in full already: its visible text is the same, and none of
	// it is cut short.
	saysAlready(owner, text) {
		const visible = (owner.innerText ?? owner.textContent ?? '').replace(/\s+/g, ' ').trim();
		if (visible.toLowerCase() !== text.replace(/\s+/g, ' ').trim().toLowerCase()) {
			return false;
		}
		const cut = (element) => element.scrollWidth > element.clientWidth + 1;

		return !cut(owner) && ![...owner.querySelectorAll('.text-truncate')].some(cut);
	}
}
