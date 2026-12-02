import './stimulus_bootstrap.js';

document.addEventListener('turbo:render', () => {
    const toolbar = document.querySelector('[id^="sfwdt"]');
    const token = toolbar?.id.slice('sfwdt'.length);

    if (token && window.Sfjs && document.getElementById(`sfLoadCancel-${token}`)) {
        window.Sfjs.loadToolbar(token);
    }
});
