import { Controller } from '@hotwired/stimulus';
import { Modal } from '@tabler/core';

/*
 * Component Access:Confirm: sending its form opens the popup first. The form's own checks run as
 * usual; then, while the popup's field is empty, the sending is held, the button that sent it kept,
 * and the popup asks for the code (or the password). A full code, or Confirm, sends the form again
 * with that same button, so its name and value (an action such as "disconnect") go with it. A popup
 * inside a disabled panel of a switch (its fieldset disabled) does nothing: its form is sent by the
 * enabled one's.
 */
export default class extends Controller {
	static targets = ['dialog', 'field'];

	connect() {
		this.form = this.element.closest('form');
		this.modal = new Modal(this.dialogTarget);
		this.onSubmit = (event) => this.hold(event);
		this.form?.addEventListener('submit', this.onSubmit);
		this.onShown = () => this.dialogTarget.querySelector('input:not([type=hidden])')?.focus();
		this.dialogTarget.addEventListener('shown.bs.modal', this.onShown);
	}

	disconnect() {
		this.form?.removeEventListener('submit', this.onSubmit);
		this.dialogTarget.removeEventListener('shown.bs.modal', this.onShown);
		this.modal.dispose();
	}

	hold(event) {
		if (this.fieldTarget.matches(':disabled') || this.fieldTarget.value.trim() !== '') {
			return;
		}
		event.preventDefault();
		this.submitter = event.submitter ?? null;
		this.modal.show();
	}

	send() {
		if (this.fieldTarget.value.trim() === '') {
			this.dialogTarget.querySelector('input:not([type=hidden])')?.focus();
			return;
		}
		this.modal.hide();
		this.form.requestSubmit(this.submitter);
	}
}
