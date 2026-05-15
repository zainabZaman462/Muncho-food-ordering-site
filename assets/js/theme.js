(function () {
    const root = document.documentElement;
    const storageKey = 'muncho-theme';
    localStorage.removeItem('muncho-style');
    root.removeAttribute('data-style');

    function apply(theme, buttons) {
        const selected = theme === 'dark' ? 'dark' : 'light';
        root.dataset.theme = selected;
        (buttons || document.querySelectorAll('[data-theme-toggle]')).forEach(function (button) {
            button.textContent = selected === 'dark' ? 'Dark' : 'Light';
            button.setAttribute('aria-pressed', selected === 'dark' ? 'true' : 'false');
        });
    }

    function bind(buttons) {
        const themeButtons = Array.from(buttons || document.querySelectorAll('[data-theme-toggle]'));
        apply(localStorage.getItem(storageKey) || 'light', themeButtons);
        themeButtons.forEach(function (button) {
            if (button.dataset.themeBound === '1') {
                return;
            }
            button.dataset.themeBound = '1';
            button.addEventListener('click', function () {
                const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
                localStorage.setItem(storageKey, next);
                apply(next, themeButtons);
            });
        });
    }

    window.MunchoTheme = { apply: apply, bind: bind };
    bind();
})();
