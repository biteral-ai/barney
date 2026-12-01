import { Controller } from '@hotwired/stimulus';

/*
 * Signing in, step two: the authenticator's code (Field:Code) or, for someone without their phone,
 * a recovery code in a plain field. Both send the same parameter; the one not in use is hidden and
 * disabled, so only the other is sent.
 */
export default class extends Controller {
	static targets = ['code', 'recovery'];

	use() {
		this.swap(this.recoveryTarget, this.codeTarget);
	}

	back() {
		this.swap(this.codeTarget, this.recoveryTarget);
	}

	swap(on, off) {
		off.hidden = true;
		off.disabled = true;
		on.hidden = false;
		on.disabled = false;
		on.querySelector('input:not([type=hidden])')?.focus();
	}
}
