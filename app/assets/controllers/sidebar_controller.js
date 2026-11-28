import { Controller } from '@hotwired/stimulus';

/*
 * Component Sidebar: folds the left column into a rail of icons and badges, and back. The choice
 * is kept by the browser (`barney.sidebar`) and lives on <html> as `data-barney-sidebar="rail"`,
 * which the inline script of base.html.twig sets again before the next page paints.
 *
 * While it is a rail, pointing at it or reaching it with the keyboard unfolds it over the page
 * (`isPeek`), after a moment so that crossing it does nothing; it folds again a moment after the
 * pointer and the focus have left, unless one of its menus is still open. A link followed from the
 * unfolded rail opens its page unfolded (`barney.sidebar.peek`, for this tab, once), and the first
 * move of the pointer outside the column folds it.
 */
export default class extends Controller {
	static OPEN_AFTER = 90;
	static CLOSE_AFTER = 220;

	connect() {
		const root = document.documentElement;
		this.enter = () => this.peek(true);
		this.leave = () => this.peek(false);
		this.remember = (event) => {
			if (this.isRail && this.element.classList.contains('isPeek') && event.target.closest('a[href]:not([href^="#"]), button[type="submit"]')) {
				try {
					sessionStorage.setItem('barney.sidebar.peek', '1');
				} catch (error) {
					// Without storage the next page opens folded.
				}
			}
		};
		this.element.addEventListener('mouseenter', this.enter);
		this.element.addEventListener('mouseleave', this.leave);
		this.element.addEventListener('focusin', this.enter);
		this.element.addEventListener('focusout', this.leave);
		this.element.addEventListener('hidden.bs.dropdown', this.leave);
		this.element.addEventListener('click', this.remember);

		if (root.hasAttribute('data-barney-peek')) {
			this.element.classList.add('isPeek');
			root.removeAttribute('data-barney-peek');
			this.settle = (event) => {
				if (!this.element.contains(event.target)) {
					this.peek(false);
				}
			};
			document.addEventListener('mousemove', this.settle, { once: true });
		}
	}

	disconnect() {
		clearTimeout(this.timer);
		this.element.removeEventListener('mouseenter', this.enter);
		this.element.removeEventListener('mouseleave', this.leave);
		this.element.removeEventListener('focusin', this.enter);
		this.element.removeEventListener('focusout', this.leave);
		this.element.removeEventListener('hidden.bs.dropdown', this.leave);
		this.element.removeEventListener('click', this.remember);
		if (this.settle) {
			document.removeEventListener('mousemove', this.settle);
		}
	}

	get isRail() {
		return document.documentElement.getAttribute('data-barney-sidebar') === 'rail';
	}

	peek(open) {
		clearTimeout(this.timer);
		this.timer = setTimeout(() => {
			if (open) {
				this.element.classList.toggle('isPeek', this.isRail);
			} else if (!this.element.matches(':hover') && !this.element.contains(document.activeElement) && !this.element.querySelector('.barneyRowMenu .show, .projectHeader .show, .dropup .show')) {
				this.element.classList.remove('isPeek');
			}
		}, open ? this.constructor.OPEN_AFTER : this.constructor.CLOSE_AFTER);
	}

	fold() {
		this.set(true);
		this.element.classList.remove('isPeek');
		if (this.element.contains(document.activeElement)) {
			document.activeElement.blur();
		}
	}

	unfold() {
		this.set(false);
		this.element.classList.remove('isPeek');
	}

	set(rail) {
		if (rail) {
			document.documentElement.setAttribute('data-barney-sidebar', 'rail');
		} else {
			document.documentElement.removeAttribute('data-barney-sidebar');
		}
		try {
			localStorage.setItem('barney.sidebar', rail ? 'rail' : 'full');
		} catch (error) {
			// Without storage the choice lasts for this page only.
		}
	}
}
