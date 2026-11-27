import { Controller } from '@hotwired/stimulus';

/*
 * Component CopyBlock: copies its text to the clipboard. The button says it worked for a moment.
 */
export default class extends Controller {
	static targets = ['source'];

	async copy(event) {
		const button = event.currentTarget;
		try {
			await navigator.clipboard.writeText(this.sourceTarget.textContent.trim());
			button.classList.add('btn-success');
			setTimeout(() => button.classList.remove('btn-success'), 1200);
		} catch (error) {
			window.getSelection().selectAllChildren(this.sourceTarget);
		}
	}
}
