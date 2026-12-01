import { Controller } from '@hotwired/stimulus';

/*
 * Component Field:Code: one box per digit of an authenticator code, kept in the hidden input the
 * form sends. A digit typed fills its box and moves on; anything else is dropped. Several digits at
 * once (a paste, the phone filling in the code) are spread from the box they land in, or from the
 * first when they fill the whole code. Backspace clears the box, or, on an empty one, goes back and
 * clears that one; the arrows, Home and End move. Once every box holds a digit, `code:complete` is
 * dispatched and, unless it is cancelled, the form is sent; Enter does the same on a full code and
 * nothing on a partial one, so a half-typed code is never sent.
 */
export default class extends Controller {
	static targets = ['box', 'value'];

	typed(event) {
		const box = event.target;
		const digits = box.value.replace(/\D/g, '');
		if (digits.length > 1) {
			this.spread(digits, this.boxTargets.indexOf(box));
			return;
		}
		box.value = digits;
		this.changed();
		if (digits !== '') {
			this.focus(this.boxTargets.indexOf(box) + 1);
		}
	}

	paste(event) {
		event.preventDefault();
		const digits = (event.clipboardData?.getData('text') ?? '').replace(/\D/g, '');
		if (digits !== '') {
			this.spread(digits, this.boxTargets.indexOf(event.target));
		}
	}

	key(event) {
		const at = this.boxTargets.indexOf(event.target);
		switch (event.key) {
			case 'Backspace':
				event.preventDefault();
				if (event.target.value === '' && at > 0) {
					this.boxTargets[at - 1].value = '';
					this.focus(at - 1);
				} else {
					event.target.value = '';
				}
				this.changed();
				break;
			case 'Delete':
				event.preventDefault();
				event.target.value = '';
				this.changed();
				break;
			case 'ArrowLeft':
				event.preventDefault();
				this.focus(at - 1);
				break;
			case 'ArrowRight':
				event.preventDefault();
				this.focus(at + 1);
				break;
			case 'Home':
				event.preventDefault();
				this.focus(0);
				break;
			case 'End':
				event.preventDefault();
				this.focus(this.boxTargets.length - 1);
				break;
			case 'Enter':
				event.preventDefault();
				if (this.complete()) {
					this.send();
				}
				break;
		}
	}

	select(event) {
		event.target.select();
	}

	spread(digits, from) {
		const boxes = this.boxTargets;
		const start = digits.length >= boxes.length ? 0 : Math.max(0, from);
		[...digits].slice(0, boxes.length - start).forEach((digit, offset) => {
			boxes[start + offset].value = digit;
		});
		const empty = boxes.findIndex((box) => box.value === '');
		this.focus(empty === -1 ? boxes.length - 1 : empty);
		this.changed();
	}

	changed() {
		this.valueTarget.value = this.boxTargets.map((box) => box.value).join('');
		if (this.complete()) {
			this.send();
		}
	}

	complete() {
		return this.boxTargets.every((box) => /^\d$/.test(box.value));
	}

	send() {
		const event = this.dispatch('complete', { cancelable: true });
		if (!event.defaultPrevented) {
			this.element.closest('form')?.requestSubmit();
		}
	}

	focus(at) {
		const box = this.boxTargets[Math.min(Math.max(at, 0), this.boxTargets.length - 1)];
		box.focus();
		box.select();
	}
}
