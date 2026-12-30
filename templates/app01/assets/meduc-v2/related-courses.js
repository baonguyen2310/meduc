// Reuse the already ranked, public course cards. No second request or per-slide queries.
(() => {
  'use strict';
  const source = document.querySelector('[data-related-kind="knowledge"]');
  if (!source) return;
  const cards = [...source.querySelectorAll('[data-course-card]')];
  if (!cards.length) return;
  const matched = Number(source.dataset.matchedCourses);
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  for (const box of document.querySelectorAll('[data-course-picks]:not([data-course-picks="blog"])')) {
    const controls = box.querySelector('[data-slide-controls]');
    const limit = controls ? Math.max(2, Math.min(3, matched || 3)) : Math.min(2, matched || 2);
    const items = cards.slice(0, limit).map(card => card.cloneNode(true));
    box.querySelector('.meduc-inline-cards').append(...items);
    box.hidden = false;
    if (!controls || items.length === 1) continue;
    controls.hidden = false;
    const toggle = controls.querySelector('[data-slide-toggle]');
    let index = 0, paused = motion.matches, visible = false, timer;
    function show(next) {
      index = (next + items.length) % items.length;
      items.forEach((item, i) => {
        item.setAttribute('aria-hidden', String(i !== index));
        item.inert = i !== index;
      });
    }
    function sync() {
      clearInterval(timer);
      toggle.textContent = paused ? '▶' : 'Ⅱ';
      toggle.setAttribute('aria-label', paused ? 'Bật tự chuyển' : 'Tạm dừng tự chuyển');
      if (paused || !visible || document.hidden || box.querySelector('.meduc-inline-cards').matches(':hover, :focus-within')) return;
      timer = setInterval(() => show(index + 1), 3000);
    }
    show(0);
    controls.querySelector('[data-slide-prev]').addEventListener('click', () => show(index - 1));
    controls.querySelector('[data-slide-next]').addEventListener('click', () => show(index + 1));
    toggle.addEventListener('click', () => { paused = !paused; sync(); });
    motion.addEventListener('change', () => { paused = motion.matches; sync(); });
    box.querySelector('.meduc-inline-cards').addEventListener('mouseenter', sync);
    box.querySelector('.meduc-inline-cards').addEventListener('mouseleave', sync);
    box.addEventListener('focusin', sync);
    box.addEventListener('focusout', () => queueMicrotask(sync));
    document.addEventListener('visibilitychange', sync);
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; sync(); }).observe(box);
  }
})();
