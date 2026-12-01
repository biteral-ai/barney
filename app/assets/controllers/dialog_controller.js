import { Controller } from '@hotwired/stimulus';

/*
 * Component Dialogs (on Page's root): fills the shared dialogs from the button that opens them,
 * before Tabler's own script shows them (the button also carries data-bs-toggle="modal"). The
 * button's params give the URL the dialog posts to, its title, and either the label and current
 * value of the name asked for, or the sentence to confirm, and the form token of the page's own
 * actions when they are not job actions (`token`; job actions' otherwise). The
 * name's field is focused once the dialog shows.
 */
export default class extends Controller {
	static targets = ['nameDialog', 'nameForm', 'nameTitle', 'nameLabel', 'nameInput', 'nameAction', 'confirmDialog', 'confirmForm', 'confirmTitle', 'confirmText', 'confirmAction'];

	connect() {
		this.focusName = () => {
			this.nameInputTarget.focus();
			this.nameInputTarget.select();
		};
		this.nameDialogTarget.addEventListener('shown.bs.modal', this.focusName);
	}

	disconnect() {
		this.nameDialogTarget.removeEventListener('shown.bs.modal', this.focusName);
	}

	name({ params }) {
		this.useToken(this.nameFormTarget, params.token);
		this.nameFormTarget.action = params.url;
		this.nameTitleTarget.textContent = params.title;
		this.nameLabelTarget.textContent = params.label;
		this.nameInputTarget.value = params.value ?? '';
		this.nameActionTarget.textContent = params.action;
	}

	confirm({ params }) {
		this.useToken(this.confirmFormTarget, params.token);
		this.confirmFormTarget.action = params.url;
		this.confirmTitleTarget.textContent = params.title;
		this.confirmTextTarget.textContent = params.text;
		this.confirmActionTarget.textContent = params.action;
	}

	// The form posts with the button's token, or the job actions' it was drawn with.
	useToken(form, token) {
		const field = form.querySelector('input[name="_token"]');
		field.dataset.jobs ??= field.value;
		field.value = token ?? field.dataset.jobs;
	}
}
