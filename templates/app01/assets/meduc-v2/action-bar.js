/* Bottom shortcuts or the detail page's purchase action, shown after scrolling. */
(() => {
  "use strict";
  const bar = document.querySelector("#meduc-action-bar");
  if (!bar) return;
  const source = document.querySelector("[data-mhb-action]");
  const kind = source?.dataset.mhbAction;
  const purchase = {
    course: { label: "Đăng kí khoá học", icon: "users" },
    quiz: { label: "Đăng kí đề thi", icon: "journal" },
    document: { label: "Mua lượt tải", icon: "document" },
  }[kind];
  if (purchase) {
    const button = bar.querySelector("[data-mhb-purchase]");
    button.querySelector("span").textContent = purchase.label;
    button.querySelector("use").setAttribute("href", `#mhi-icon-${purchase.icon}`);
    bar.querySelector("[data-mhb-shortcuts]").hidden = true;
    bar.querySelector("[data-mhb-purchase-actions]").hidden = false;
    if (kind === "document") button.setAttribute("aria-haspopup", "dialog");
    else button.addEventListener("click", () => source.click());
  } else if (document.querySelector("[data-mcr]")) {
    bar.hidden = true;
    return;
  }
  const root = document.documentElement;

  // The page keeps room for the bar, and floating buttons move above it, using its real height.
  const setHeight = () => root.style.setProperty("--mhb-h", `${bar.offsetHeight}px`);
  setHeight();
  if ("ResizeObserver" in window) new ResizeObserver(() => { setHeight(); scheduleUpdate(); }).observe(bar);
  document.body.classList.add("mhb-ready");

  // A small gap between show/hide thresholds avoids flicker around the boundary.
  const showAfter = 320, hideBefore = 280;
  let shown = false, pendingFrame = false;
  function update() {
    pendingFrame = false;
    const visible = getComputedStyle(bar).display !== "none" && bar.offsetHeight > 0;
    const next = visible && window.scrollY > (shown ? hideBefore : showAfter);
    if (next === shown) return;
    shown = next;
    bar.classList.toggle("is-shown", shown);
    document.body.classList.toggle("mhb-on", shown);
    document.dispatchEvent(new CustomEvent("meduc:action-bar", {detail:{shown}}));
  }
  function scheduleUpdate() {
    if (pendingFrame) return;
    pendingFrame = true;
    requestAnimationFrame(update);
  }
  window.addEventListener("scroll", scheduleUpdate, {passive:true});
  window.addEventListener("resize", scheduleUpdate);
  window.addEventListener("pageshow", scheduleUpdate);
  update();
})();
