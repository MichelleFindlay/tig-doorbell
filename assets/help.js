/* "?" help tips: tap to show a short explanation, tap again / outside / Escape to close. */
(() => {
    const tips = Array.from(document.querySelectorAll('.help-tip'));

    function close(tip) {
        const btn = tip.querySelector('.help-tip-btn');
        const pop = tip.querySelector('.help-tip-pop');
        btn.setAttribute('aria-expanded', 'false');
        pop.hidden = true;
        pop.style.removeProperty('left');
    }

    function open(tip) {
        tips.forEach((t) => t !== tip && close(t));
        const btn = tip.querySelector('.help-tip-btn');
        const pop = tip.querySelector('.help-tip-pop');
        btn.setAttribute('aria-expanded', 'true');
        pop.hidden = false;
        // Keep the bubble on screen on narrow phones.
        const r = pop.getBoundingClientRect();
        const gap = 12;
        if (r.right > window.innerWidth - gap) {
            pop.style.left = (pop.offsetLeft - (r.right - window.innerWidth + gap)) + 'px';
        }
        if (pop.getBoundingClientRect().left < gap) {
            pop.style.left = (pop.offsetLeft + gap - pop.getBoundingClientRect().left) + 'px';
        }
    }

    tips.forEach((tip) => {
        tip.querySelector('.help-tip-btn').addEventListener('click', (e) => {
            e.preventDefault();   // don't tick a checkbox when the tip sits inside its label
            e.stopPropagation();
            tip.querySelector('.help-tip-pop').hidden ? open(tip) : close(tip);
        });
        tip.querySelector('.help-tip-pop').addEventListener('click', (e) => e.stopPropagation());
    });

    document.addEventListener('click', () => tips.forEach(close));
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const openTip = tips.find((t) => !t.querySelector('.help-tip-pop').hidden);
        if (openTip) {
            close(openTip);
            openTip.querySelector('.help-tip-btn').focus();
        }
    });
})();
