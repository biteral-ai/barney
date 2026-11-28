import { Controller } from '@hotwired/stimulus';

/*
 * Components CopyBlock and Facts: copies the source's text to the clipboard. The button says it
 * worked for a moment (green: Tabler's on a button, `isDone` on an IconButton).
 */
export default class extends Controller {
	static targets = ['source'];

	async copy(event) {
		const button = event.currentTarget;
		try {
			await navigator.clipboard.writeText(this.sourceTarget.textContent.trim());
			const done = button.classList.contains('btn') ? 'btn-success' : 'isDone';
			button.classList.add(done);
			setTimeout(() => button.classList.remove(done), 1200);
		} catch (error) {
			window.getSelection().selectAllChildren(this.sourceTarget);
		}
	}
}
