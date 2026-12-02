import { Controller } from '@hotwired/stimulus';

const RELOAD_DELAY = 3000;

export default class extends Controller {
    connect() {
        this.timer = setTimeout(() => this.#reload(), RELOAD_DELAY);
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    #reload() {
        const frame = this.element.closest('turbo-frame');

        if (!frame) {
            return;
        }

        if (frame.src) {
            frame.reload();
        } else {
            frame.src = window.location.href;
        }
    }
}
