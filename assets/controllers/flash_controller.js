import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { dismissAfter: Number };

    connect() {
        this.resume();
    }

    disconnect() {
        this.pause();
    }

    pause() {
        clearTimeout(this.timeout);
    }

    resume(event) {
        this.pause();

        if (!this.hasDismissAfterValue || this.#isHovered(event) || this.#isFocused(event)) {
            return;
        }

        this.timeout = setTimeout(() => this.close(), this.dismissAfterValue);
    }

    close() {
        this.pause();

        this.element.addEventListener('transitionend', (event) => {
            if (event.target === this.element) {
                this.element.remove();
            }
        });
        this.element.classList.add('opacity-0');
    }

    #isHovered(event) {
        return event?.type !== 'mouseleave' && this.element.matches(':hover');
    }

    #isFocused(event) {
        return this.element.contains(event?.type === 'focusout' ? event.relatedTarget : document.activeElement);
    }
}
