import { Controller } from '@hotwired/stimulus';

/*
 * Component Jobs:List: drags a job into a folder, or out of one onto "Jobs" or the jobs in no
 * folder. A row carries where it is filed (`data-folder`) and where to post (`data-file-url`, the
 * same address as its "Move to folder" menu); a place to drop carries the folder it stands for
 * (`data-jobs-drag-folder`, empty for none). Dropping posts the form, and the page comes back as
 * after the menu. Hovering a closed folder for a moment opens it.
 */
export default class extends Controller {
	static targets = ['form'];

	connect() {
		this.handlers = {
			dragstart: (event) => this.start(event),
			dragover: (event) => this.over(event),
			dragleave: (event) => this.leave(event),
			drop: (event) => this.drop(event),
			dragend: () => this.end(),
		};
		for (const [name, handler] of Object.entries(this.handlers)) {
			this.element.addEventListener(name, handler);
		}
	}

	disconnect() {
		for (const [name, handler] of Object.entries(this.handlers)) {
			this.element.removeEventListener(name, handler);
		}
		this.end();
	}

	start(event) {
		const row = event.target.closest?.('.barneyJobRow[data-file-url]');
		if (!row) {
			return;
		}
		this.row = row;
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData('text/plain', row.querySelector('.barneyJobRowTitle')?.textContent.trim() ?? '');
		requestAnimationFrame(() => {
			this.element.classList.add('isDragging');
			row.classList.add('isDragged');
		});
	}

	place(event) {
		if (!this.row) {
			return null;
		}
		const place = event.target.closest?.('[data-jobs-drag-folder]');

		return place && place.dataset.jobsDragFolder !== this.row.dataset.folder ? place : null;
	}

	over(event) {
		const place = this.place(event);
		if (!place) {
			this.mark(null);
			return;
		}
		event.preventDefault();
		event.dataTransfer.dropEffect = 'move';
		this.mark(place);
	}

	leave(event) {
		if (this.marked && !this.marked.contains(event.relatedTarget)) {
			this.mark(null);
		}
	}

	drop(event) {
		const place = this.place(event);
		if (!place) {
			return;
		}
		event.preventDefault();
		const form = this.formTarget;
		form.action = this.row.dataset.fileUrl;
		form.elements.folder.value = place.dataset.jobsDragFolder;
		this.end();
		form.requestSubmit();
	}

	end() {
		clearTimeout(this.opening);
		this.mark(null);
		this.element.classList.remove('isDragging');
		this.row?.classList.remove('isDragged');
		this.row = null;
	}

	mark(place) {
		if (place === this.marked) {
			return;
		}
		clearTimeout(this.opening);
		this.marked?.classList.remove('isDropTarget');
		this.marked = place;
		if (place) {
			place.classList.add('isDropTarget');
			if (place.tagName === 'DETAILS' && !place.open) {
				this.opening = setTimeout(() => { place.open = true; }, 600);
			}
		}
	}
}
