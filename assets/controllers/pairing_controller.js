/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';

const POLL_INTERVAL = 5000;
const THROTTLED_RETRY = 60000;

export default class extends Controller {
    static targets = ['content', 'countdown'];

    static values = { url: String };

    connect() {
        this.#start();
        this.#animate();
        this.#schedulePoll();
    }

    disconnect() {
        cancelAnimationFrame(this.frame);
        clearTimeout(this.pollTimer);
        this.request?.abort();
    }

    async poll() {
        this.request = new AbortController();

        try {
            const response = await fetch(this.urlValue, {
                headers: { Accept: 'text/html' },
                cache: 'no-store',
                signal: this.request.signal,
            });

            if (response.status === 205 || response.status === 401) {
                window.location.reload();

                return;
            }

            const content = new DOMParser()
                .parseFromString(await response.text(), 'text/html')
                .querySelector('[data-pairing-target="content"]');

            if (content && content.dataset.code !== this.contentTarget.dataset.code) {
                this.contentTarget.replaceWith(document.adoptNode(content));
                this.#start();
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
        }

        this.#schedulePoll();
    }

    #start() {
        const { remainingSeconds, durationSeconds } = this.contentTarget.dataset;

        this.expiresAt = remainingSeconds === undefined ? null : performance.now() + Number(remainingSeconds) * 1000;
        this.duration = Number(durationSeconds) * 1000 || 60000;
        this.#tick();
    }

    #animate() {
        this.#tick();
        this.frame = requestAnimationFrame(() => this.#animate());
    }

    #tick() {
        if (this.expiresAt === null || !this.hasCountdownTarget) {
            return;
        }

        const remaining = Math.min(1, Math.max(0, (this.expiresAt - performance.now()) / this.duration));

        this.countdownTarget.style.setProperty('--elapsed', `${((1 - remaining) * 360).toFixed(2)}deg`);
    }

    #schedulePoll() {
        clearTimeout(this.pollTimer);

        let delay = this.expiresAt === null ? THROTTLED_RETRY : POLL_INTERVAL;

        if (this.expiresAt !== null) {
            delay = Math.min(delay, Math.max(0, this.expiresAt - performance.now()) + 250);
        }

        this.pollTimer = setTimeout(() => this.poll(), delay);
    }
}
