import { Controller } from '@hotwired/stimulus';

/*
 * Components CopyBlock and Facts: copies the source's text to the clipboard. The button says it
 * worked for a moment (green: Tabler's on a button, `isDone` on an IconButton).
 */
export default class extends Controller {
	static targets = ['source'];

	async copy(event) {
		const button = event.currentTarget;
		let copied = false;
		try {
			await navigator.clipboard.writeText(this.sourceTarget.textContent.trim());
			copied = true;
		} catch (error) {
			// No clipboard API outside a secure context (Barney opened over plain http by a name or an
			// address other than localhost): the text is selected, and copied as a selection is.
			window.getSelection().selectAllChildren(this.sourceTarget);
			copied = document.execCommand('copy');
		}
		if (copied) {
			const done = button.classList.contains('btn') ? 'btn-success' : 'isDone';
			button.classList.add(done);
			setTimeout(() => button.classList.remove(done), 1200);
		}
	}
}
