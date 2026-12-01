/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';

const HEX_COLOR = /^#[0-9A-Fa-f]{6}$/;

const UNAVAILABLE_AFTER_MS = 15 * 60 * 1000;

export default class extends Controller {
    static targets = ['content', 'screen', 'clock', 'countdown', 'minutes', 'busAtStop', 'route', 'passage', 'passages', 'noPassage', 'unavailable'];

    static values = { url: String, timeZone: String, now: Number, rotation: { type: Boolean, default: true } };

    connect() {
        this.index = 0;
        this.lastSuccess = this.#offline() ? null : Date.now();
        this.clockFormat = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit', timeZone: this.timeZoneValue || undefined });
        this.#prepare();
        this.clockTimer = setInterval(() => this.#tick(), 1000);

        if (this.rotationValue) {
            this.#scheduleRotation();
        }

        if (this.urlValue) {
            this.#scheduleRefresh();
        }
    }

    play() {
        this.index = 0;
        this.#show();
        this.#scheduleRotation();
    }

    stop() {
        clearTimeout(this.rotationTimer);
    }

    disconnect() {
        clearInterval(this.clockTimer);
        clearTimeout(this.rotationTimer);
        clearTimeout(this.refreshTimer);
        this.request?.abort();
    }

    async refresh() {
        this.request = new AbortController();

        try {
            const response = await fetch(this.urlValue, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: this.request.signal,
            });

            if (response.status === 401) {
                window.location.reload();

                return;
            }

            if (!response.ok) {
                throw new Error(`Réponse ${response.status}`);
            }

            const content = new DOMParser()
                .parseFromString(await response.text(), 'text/html')
                .querySelector('[data-display-target="content"]');

            if (!content) {
                throw new Error('Écrans absents de la réponse');
            }

            this.contentTarget.replaceWith(document.adoptNode(content));
            delete this.element.dataset.displayOffline;
            this.lastSuccess = Date.now();
            this.#prepare();
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            this.element.dataset.displayOffline = '';
            this.#tick();
        }

        this.#scheduleRefresh();
    }

    rotate() {
        this.index += 1;
        this.#show();
        this.#scheduleRotation();
    }

    #prepare() {
        this.#show();
        this.routeTargets.forEach((route) => {
            for (const [attribute, property] of [['routeColor', '--route-color'], ['routeTextColor', '--route-text-color']]) {
                const color = route.dataset[attribute];

                if (color && HEX_COLOR.test(color)) {
                    route.style.setProperty(property, color);
                }
            }
        });
        this.#tick();
    }

    #show() {
        if (this.index >= this.screenTargets.length) {
            this.index = 0;
        }

        this.screenTargets.forEach((screen, index) => {
            screen.hidden = index !== this.index;
        });
        this.dispatch('shown', { detail: { index: this.index } });
    }

    #tick() {
        const now = this.nowValue ? this.nowValue * 1000 : Date.now();
        const time = this.clockFormat.format(now);

        this.clockTargets.forEach((clock) => {
            if (clock.textContent !== time) {
                clock.textContent = time;
            }
        });

        const overdueGrace = this.#seconds('overdueGrace', 300) * 1000;

        this.passageTargets.forEach((passage) => {
            const expectedAt = Number(passage.dataset.expectedAt) * 1000;

            if (expectedAt + overdueGrace < now) {
                passage.remove();

                return;
            }

            const delay = Math.max(0, Math.floor((expectedAt - now) / 60000));
            const minutes = passage.querySelector('[data-display-target="minutes"]');
            const text = String(delay);

            if (minutes && minutes.textContent !== text) {
                minutes.textContent = text;
            }

            const countdown = passage.querySelector('[data-display-target="countdown"]');
            const busAtStop = passage.querySelector('[data-display-target="busAtStop"]');
            const atStop = delay === 0;

            if (countdown && busAtStop && busAtStop.hasAttribute('hidden') === atStop) {
                busAtStop.toggleAttribute('hidden', !atStop);
                countdown.toggleAttribute('hidden', atStop);
            }
        });

        this.#showStates(now);
    }

    #showStates(now) {
        const offline = this.#offline();
        const expired = offline && (this.lastSuccess === null || now - this.lastSuccess >= UNAVAILABLE_AFTER_MS);

        this.screenTargets.forEach((screen) => {
            const noPassage = screen.querySelector('[data-display-target="noPassage"]');
            const unavailable = screen.querySelector('[data-display-target="unavailable"]');

            if (!noPassage || !unavailable) {
                return;
            }

            const passages = screen.querySelector('[data-display-target="passages"]');
            const hasPassages = Boolean(passages?.querySelector('[data-display-target="passage"]'));
            let shown = hasPassages ? passages : noPassage;

            if (offline && (expired || !hasPassages)) {
                shown = unavailable;
            }

            for (const element of [passages, noPassage, unavailable]) {
                if (element && element.hidden !== (element !== shown)) {
                    element.hidden = element !== shown;
                }
            }
        });
    }

    #offline() {
        return 'displayOffline' in this.element.dataset;
    }

    #scheduleRotation() {
        clearTimeout(this.rotationTimer);
        this.rotationTimer = setTimeout(() => this.rotate(), this.#seconds('screenDuration', 5) * 1000);
    }

    #scheduleRefresh() {
        clearTimeout(this.refreshTimer);
        this.refreshTimer = setTimeout(() => this.refresh(), this.#seconds('refreshInterval', 60) * 1000);
    }

    #seconds(name, fallback) {
        const seconds = Number(this.contentTarget.dataset[name]);

        return Number.isFinite(seconds) && seconds > 0 ? seconds : fallback;
    }
}
