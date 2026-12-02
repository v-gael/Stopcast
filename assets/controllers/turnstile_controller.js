import { Controller } from '@hotwired/stimulus';


const nonce = document.querySelector('meta[name="csp-nonce"]')?.content;

let api;

function loadApi() {
    api ??= new Promise((resolve, reject) => {
        window.onTurnstileLoad = () => {
            delete window.onTurnstileLoad;
            resolve(window.turnstile);
        };

        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=onTurnstileLoad';
        script.async = true;
        if (nonce) {
            script.nonce = nonce;
        }
        script.addEventListener('error', () => {
            api = undefined;
            script.remove();
            reject(new Error('Turnstile could not be loaded.'));
        });
        document.head.append(script);
    });

    return api;
}

export default class extends Controller {
    static values = { siteKey: String, action: String };

    async connect() {
        const turnstile = await loadApi();

        if (!this.element.isConnected || this.widgetId !== undefined) {
            return;
        }

        this.element.replaceChildren();
        this.widgetId = turnstile.render(this.element, {
            sitekey: this.siteKeyValue,
            action: this.actionValue,
            theme: 'light',
            language: 'fr',
            size: 'flexible',
            appearance: 'always',
            'expired-callback': () => turnstile.reset(this.widgetId),
        });
    }

    disconnect() {
        if (this.widgetId !== undefined) {
            window.turnstile?.remove(this.widgetId);
            this.widgetId = undefined;
        }
    }
}
