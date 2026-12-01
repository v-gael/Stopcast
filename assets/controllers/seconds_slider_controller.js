import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'output'];

    update() {
        const seconds = this.inputTarget.value;
        this.outputTarget.textContent = `${seconds} s`;
        this.inputTarget.setAttribute('aria-valuetext', `${seconds} secondes`);
    }
}
