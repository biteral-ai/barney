import { Controller } from '@hotwired/stimulus';

/*
 * Component Terminals:Show: asks the terminal logs panel (terminals_controller.js, listening on the
 * window for `terminals:show`) to show the tab of `key`, opened again if it was closed, the panel
 * unfolded on it.
 */
export default class extends Controller {
	static values = { key: String };

	show() {
		this.dispatch('show', { target: window, prefix: 'terminals', detail: { key: this.keyValue } });
	}
}
