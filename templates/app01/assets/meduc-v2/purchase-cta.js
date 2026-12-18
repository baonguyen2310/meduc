(() => {
  "use strict";
  const buttons = document.querySelectorAll(".meduc-purchase-cta, .mcr-lesson-action--trial");
  if (!buttons.length || !("IntersectionObserver" in window)) return;

  const observer = new IntersectionObserver(entries => {
    entries.forEach(({ target, isIntersecting, intersectionRatio }) => {
      target.classList.toggle("is-purchase-visible", isIntersecting && intersectionRatio >= .7);
    });
  }, { threshold: .7 });

  buttons.forEach(button => {
    observer.observe(button);
    button.addEventListener("animationend", event => {
      if (event.target !== button || event.animationName !== "meduc-purchase-glow") return;
      observer.unobserve(button);
      button.classList.remove("is-purchase-visible");
    });
  });
})();
