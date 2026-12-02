import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['captcha'];

    static values = { open: Boolean };

    connect() {
        if (this.openValue && !this.element.matches(':popover-open')) {
            this.element.showPopover();
        }

        this.beforeCache = this.#resetForCache.bind(this);
        document.addEventListener('turbo:before-cache', this.beforeCache);
    }

    disconnect() {
        document.removeEventListener('turbo:before-cache', this.beforeCache);
    }

    toggled(event) {
        if (event.newState !== 'open' || !this.hasCaptchaTarget) {
            return;
        }

        const controllers = this.captchaTarget.dataset.controller?.split(' ') ?? [];

        if (!controllers.includes('turnstile')) {
            this.captchaTarget.dataset.controller = [...controllers, 'turnstile'].join(' ');
        }
    }

    #resetForCache() {
        if (this.element.matches(':popover-open')) {
            this.element.hidePopover();
        }

        this.openValue = false;

        if (this.hasCaptchaTarget) {
            const controllers = (this.captchaTarget.dataset.controller ?? '').split(' ').filter((name) => name && name !== 'turnstile');
            this.captchaTarget.dataset.controller = controllers.join(' ');
        }
    }
}
