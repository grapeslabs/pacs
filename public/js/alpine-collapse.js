document.addEventListener('alpine:init', () => {
    if (!window.Alpine || window.__pacsCollapse) return;
    window.__pacsCollapse = true;

    window.Alpine.directive('collapse', (el, {modifiers}, {effect, evaluateLater}) => {
        const duration = 250;
        const evalShow = evaluateLater(el.getAttribute('x-show') ?? 'true');
        let first = true;

        el.style.overflow = 'hidden';
        el.style.transition = `height ${duration}ms ease`;

        const open = () => {
            el.style.display = '';
            el.style.height = '0px';
            requestAnimationFrame(() => {
                el.style.height = el.scrollHeight + 'px';
                setTimeout(() => { el.style.height = ''; }, duration);
            });
        };
        const close = () => {
            el.style.height = el.scrollHeight + 'px';
            requestAnimationFrame(() => {
                el.style.height = '0px';
                setTimeout(() => {
                    if (el.style.height === '0px') el.style.display = 'none';
                }, duration);
            });
        };

        effect(() => evalShow((shown) => {
            if (first) { first = false; if (!shown) { el.style.height = '0px'; } return; }
            shown ? open() : close();
        }));
    });
});
