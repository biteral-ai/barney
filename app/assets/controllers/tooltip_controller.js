import { Controller } from '@hotwired/stimulus';
import { Tooltip } from '@tabler/core';

/*
 * Tooltips, everywhere (on <body>): anything with a `title` (or, in the dashboard's SVG,
 * `data-tooltip`) shows Tabler's tooltip, in the theme's colours, instead of the browser's own. The
 * text is read when it shows, so a script may change a `title` any time (the model and effort
 * switches do): it is taken off the element at once, so the browser never shows its own as well.
 * Shown on hover and on keyboard focus; a press hides it, so it never sits over a menu just opened.
 */
const SELECTOR = '[title], [data-tooltip], [data-bs-original-title]';

export default class extends Controller {
	connect() {
		this.tooltips = new Tooltip(this.element, {
			selector: SELECTOR,
			container: 'body',
			trigger: 'hover focus',
			delay: { show: 250, hide: 0 },
			customClass: 'barneyTooltip',
			title: (element) => {
				const title = element.getAttribute('title');
				if (title) {
					element.setAttribute('data-bs-original-title', title);
					element.removeAttribute('title');
				}
				return element.getAttribute('data-tooltip') || element.getAttribute('data-bs-original-title') || '';
			},
		});
		this.hide = (event) => {
			const target = event.target instanceof Element ? event.target.closest(SELECTOR) : null;
			if (target) {
				Tooltip.getInstance(target)?.hide();
			}
		};
		this.element.addEventListener('pointerdown', this.hide);
		// One at a time: inside something with its own tooltip (a container in a project), only the
		// innermost shows; an outer one does not cover it, and a newer one replaces the one before.
		this.only = (event) => {
			const target = event.target;
			if (this.shown && this.shown !== target) {
				if (target.contains(this.shown)) {
					event.preventDefault();
					return;
				}
				Tooltip.getInstance(this.shown)?.hide();
			}
			this.shown = target;
		};
		this.gone = (event) => {
			if (event.target === this.shown) {
				this.shown = null;
			}
		};
		this.element.addEventListener('hidden.bs.tooltip', this.gone);
		this.element.addEventListener('show.bs.tooltip', this.only);
	}

	disconnect() {
		this.element.removeEventListener('pointerdown', this.hide);
		this.element.removeEventListener('show.bs.tooltip', this.only);
		this.element.removeEventListener('hidden.bs.tooltip', this.gone);
		this.tooltips.dispose();
	}
}
