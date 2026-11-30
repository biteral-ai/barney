import { Controller } from '@hotwired/stimulus';

/*
 * Component Meter: lays out as many square boxes as fit the meter's width (their size is the
 * meter's height, meter.css), lights them as far as `value` (0 to 1) goes, a box from any use at
 * all, and ticks the box `mark` falls in (-1: none). Laid out again when the width changes.
 */
const GAP = 2;

export default class extends Controller {
	static values = { value: Number, mark: { type: Number, default: -1 } };

	connect() {
		this.resized = new ResizeObserver(() => this.draw());
		this.resized.observe(this.element);
		this.draw();
	}

	disconnect() {
		this.resized.disconnect();
	}

	draw() {
		const size = this.element.clientHeight;
		const count = size > 0 ? Math.max(1, Math.floor((this.element.clientWidth + GAP) / (size + GAP))) : 0;
		if (count !== this.element.childElementCount) {
			this.element.replaceChildren(...Array.from({ length: count }, () => {
				const box = document.createElement('span');
				box.className = 'barneyMeterBox';
				return box;
			}));
		}
		const lit = this.valueValue > 0 ? Math.max(1, Math.min(count, Math.round(this.valueValue * count))) : 0;
		const mark = this.markValue < 0 ? -1 : Math.min(count - 1, Math.floor(this.markValue * count));
		[...this.element.children].forEach((box, i) => {
			box.classList.toggle('isOn', i < lit);
			box.classList.toggle('isMark', i === mark);
		});
	}
}
