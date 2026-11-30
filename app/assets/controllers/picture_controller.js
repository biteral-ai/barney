import { Controller } from '@hotwired/stimulus';
import { Modal } from '@tabler/core';
import { hexagonPath } from '../lib/hexagon.js';

/*
 * Component PictureField: a chosen picture opens a dialog to frame it before it is sent.
 *
 * The picture is shown in the square it will be saved as, behind the mask it will be shown in
 * (`shape`: a project's hexagon, a host's rounded square, a person's circle), what falls outside
 * the mask shaded. It is moved by dragging (or the arrow keys, Shift for bigger steps), sized with
 * the slider, the wheel or + and -, and drawn over its background colour: detected from the
 * picture's own top-left area (14% in, inside any rounded corner), changeable, or none (a picture
 * whose corner is transparent starts with none). A project's starts as hexagons have shown logos:
 * the whole picture at three quarters of the square, centred on that colour; the others start
 * filling the square. Saving draws exactly what is shown to a SIZE-pixel square and sends it in
 * place of the chosen file; the server draws it again as WebP. Cancelling sends nothing.
 */
const SIZE = 512;
const MASKS = {
	hexagon: hexagonPath(50, 50, 50),
	square: 'M25,0 H75 A25,25 0 0 1 100,25 V75 A25,25 0 0 1 75,100 H25 A25,25 0 0 1 0,75 V25 A25,25 0 0 1 25,0 Z',
	circle: 'M50,0 A50,50 0 1 1 49.99,0 Z',
};

export default class extends Controller {
	static targets = ['input', 'dialog', 'stage', 'canvas', 'shade', 'edge', 'zoom', 'filled', 'colour'];
	static values = { shape: { type: String, default: 'circle' } };

	connect() {
		const mask = MASKS[this.shapeValue] || MASKS.circle;
		this.shadeTarget.setAttribute('d', 'M0,0 H100 V100 H0 Z ' + mask);
		this.edgeTarget.setAttribute('d', mask);
		this.modal = new Modal(this.dialogTarget);
		this.dialogTarget.addEventListener('shown.bs.modal', () => this.fit());
		this.dialogTarget.addEventListener('hidden.bs.modal', () => {
			if (!this.sending) {
				this.inputTarget.value = '';
			}
			URL.revokeObjectURL(this.url);
		});
	}

	disconnect() {
		this.modal.dispose();
	}

	/** A file was chosen: read it, detect its ground, open the dialog. */
	choose(event) {
		const file = event.currentTarget.files[0];
		if (!file) {
			return;
		}
		this.sending = false;
		this.url = URL.createObjectURL(file);
		this.image = new Image();
		this.image.onload = () => {
			this.detect();
			this.modal.show();
		};
		this.image.onerror = () => {
			// Not a picture the browser can draw: the server says why.
			this.sending = true;
			this.element.requestSubmit();
		};
		this.image.src = this.url;
	}

	/** The colour 14% in from the top-left corner; none when it is mostly transparent. */
	detect() {
		const probe = document.createElement('canvas');
		probe.width = 50;
		probe.height = 50;
		const context = probe.getContext('2d', { willReadFrequently: true });
		context.drawImage(this.image, 0, 0, 50, 50);
		const [r, g, b, a] = context.getImageData(7, 7, 1, 1).data;
		const hex = (n) => n.toString(16).padStart(2, '0');
		this.colourTarget.value = a < 128 ? '#ffffff' : `#${hex(r)}${hex(g)}${hex(b)}`;
		this.filledTarget.checked = a >= 128;
	}

	/** The starting framing, once the stage has its size. */
	fit() {
		const side = this.stageTarget.clientWidth;
		const dpr = window.devicePixelRatio || 1;
		this.canvasTarget.width = Math.round(side * dpr);
		this.canvasTarget.height = Math.round(side * dpr);
		this.side = side;
		const contain = Math.min(side / this.image.naturalWidth, side / this.image.naturalHeight);
		const cover = Math.max(side / this.image.naturalWidth, side / this.image.naturalHeight);
		this.min = contain * 0.25;
		this.max = cover * 4;
		this.scale = 'hexagon' === this.shapeValue ? contain * 0.76 : cover;
		this.centre();
	}

	centre() {
		this.x = (this.side - this.image.naturalWidth * this.scale) / 2;
		this.y = (this.side - this.image.naturalHeight * this.scale) / 2;
		this.draw();
	}

	/** Sizes the picture about a point of the stage (its centre by default). */
	resize(scale, px = this.side / 2, py = this.side / 2) {
		const next = Math.min(this.max, Math.max(this.min, scale));
		this.x = px - (px - this.x) * (next / this.scale);
		this.y = py - (py - this.y) * (next / this.scale);
		this.scale = next;
		this.draw();
	}

	zoomTo() {
		const t = this.zoomTarget.value / 1000;
		this.resize(this.min * Math.pow(this.max / this.min, t));
	}

	wheel(event) {
		event.preventDefault();
		const box = this.stageTarget.getBoundingClientRect();
		this.resize(this.scale * Math.exp(-event.deltaY * 0.0015), event.clientX - box.left, event.clientY - box.top);
	}

	grab(event) {
		event.preventDefault();
		this.stageTarget.setPointerCapture(event.pointerId);
		const start = { px: event.clientX, py: event.clientY, x: this.x, y: this.y };
		const move = (e) => {
			this.x = start.x + e.clientX - start.px;
			this.y = start.y + e.clientY - start.py;
			this.draw();
		};
		const drop = () => {
			this.stageTarget.removeEventListener('pointermove', move);
			this.stageTarget.removeEventListener('pointerup', drop);
			this.stageTarget.removeEventListener('pointercancel', drop);
		};
		this.stageTarget.addEventListener('pointermove', move);
		this.stageTarget.addEventListener('pointerup', drop);
		this.stageTarget.addEventListener('pointercancel', drop);
	}

	key(event) {
		const step = event.shiftKey ? 20 : 4;
		const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
		if (moves[event.key]) {
			event.preventDefault();
			this.x += moves[event.key][0];
			this.y += moves[event.key][1];
			this.draw();
		} else if ('+' === event.key || '=' === event.key || '-' === event.key) {
			event.preventDefault();
			this.resize(this.scale * ('-' === event.key ? 1 / 1.08 : 1.08));
		}
	}

	paint() {
		this.filledTarget.checked = true;
		this.draw();
	}

	/** The square as it will be saved, `side` wide (the stage's, or SIZE). */
	render(context, side) {
		const k = side / this.side;
		context.clearRect(0, 0, side, side);
		if (this.filledTarget.checked) {
			context.fillStyle = this.colourTarget.value;
			context.fillRect(0, 0, side, side);
		}
		context.imageSmoothingQuality = 'high';
		context.drawImage(this.image, this.x * k, this.y * k, this.image.naturalWidth * this.scale * k, this.image.naturalHeight * this.scale * k);
	}

	draw() {
		if (!this.image || !this.side) {
			return;
		}
		const context = this.canvasTarget.getContext('2d');
		this.render(context, this.canvasTarget.width);
		this.zoomTarget.value = Math.round(1000 * Math.log(this.scale / this.min) / Math.log(this.max / this.min));
	}

	/** Sends the framed square in place of the chosen file. */
	save() {
		const out = document.createElement('canvas');
		out.width = SIZE;
		out.height = SIZE;
		this.render(out.getContext('2d'), SIZE);
		out.toBlob((blob) => {
			const files = new DataTransfer();
			files.items.add(new File([blob], 'picture.png', { type: 'image/png' }));
			this.inputTarget.files = files.files;
			this.sending = true;
			this.modal.hide();
			this.element.requestSubmit();
		}, 'image/png');
	}
}
