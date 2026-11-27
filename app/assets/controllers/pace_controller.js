import { Controller } from '@hotwired/stimulus';

/*
 * Component Providers:WeeklyLimit: draws the week's use and the even-pace mark from the
 * component's values (percentages), so the markup carries no inline style.
 */
export default class extends Controller {
	static targets = ['used', 'pace'];
	static values = { used: Number, pace: Number };

	connect() {
		this.usedTarget.style.width = Math.max(0, Math.min(100, this.usedValue)) + '%';
		this.paceTarget.style.left = 'calc(' + Math.max(0, Math.min(100, this.paceValue)) + '% - 1px)';
	}
}
