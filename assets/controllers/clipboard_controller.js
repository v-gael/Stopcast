import { Controller } from '@hotwired/stimulus';

const LABEL = 'Copier';
const FEEDBACK_DURATION_MS = 2000;

export default class extends Controller {
    static targets = ['source', 'button', 'status'];

    connect() {
        this.#reset();
        this.buttonTarget.hidden = !navigator.clipboard;
    }

    disconnect() {
        clearTimeout(this.timeout);
    }

    async copy() {
        try {
            await navigator.clipboard.writeText(this.sourceTarget.textContent);
            this.#showFeedback('Copié');
        } catch {
            this.#showFeedback('Copie impossible');
        }
    }

    #reset() {
        clearTimeout(this.timeout);
        this.buttonTarget.textContent = LABEL;
        this.statusTarget.textContent = '';
    }

    #showFeedback(message) {
        clearTimeout(this.timeout);
        this.buttonTarget.textContent = message;
        this.statusTarget.textContent = message;
        this.timeout = setTimeout(() => this.#reset(), FEEDBACK_DURATION_MS);
    }
}
