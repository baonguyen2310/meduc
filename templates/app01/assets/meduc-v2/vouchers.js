(() => {
  'use strict';

  const referralKey = 'meduc-voucher-referral';
  const fromLink = new URLSearchParams(location.search).get('a');
  let referral = fromLink || '';
  try {
    if (fromLink) sessionStorage.setItem(referralKey, fromLink);
    else referral = sessionStorage.getItem(referralKey) || '';
  } catch (_) {}
  referral ||= document.cookie.split('; ').find(cookie => cookie.startsWith('affiliate='))?.slice('affiliate='.length) || '';

  const digits = new Intl.NumberFormat('vi-VN');
  const money = amount => digits.format(amount) + 'đ';
  const date = new Intl.DateTimeFormat('vi-VN', {dateStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh'});
  const headers = () => ({
    'X-CSRF-Token': document.documentElement.getAttribute('csrf-token') || '',
    'X-Requested-With': 'XMLHttpRequest'
  });

  function node(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function button(text, action, className = 'mv-button') {
    const element = node('button', className, text);
    element.type = 'button';
    element.addEventListener('click', action);
    return element;
  }

  async function post(path, body) {
    const response = await fetch(path, {
      method: 'POST', credentials: 'same-origin', body, headers: headers(), cache: 'no-store'
    });
    const result = await response.json().catch(() => null);
    if (!response.ok || result?.code !== 'success') {
      throw new Error(result?.message || 'Chưa kiểm tra được ưu đãi. Vui lòng thử lại.');
    }
    return result.data;
  }

  function request(context, codes = [], skipReferral = false, automatic = true, studyGrant) {
    const body = new FormData();
    body.set('source', context.source);
    if (context.source === 'shop') {
      body.set('items', JSON.stringify(context.items));
    } else {
      body.set('package_id', context.packageId);
      context.courseIds.forEach(id => body.append('course_ids[]', id));
    }
    body.set('voucher_codes', JSON.stringify(codes));
    body.set('voucher_referral', referral);
    if (context.kind === 'knowledge' && studyGrant != null) body.set('voucher_study_grant', studyGrant);
    if (automatic) body.set('voucher_auto', '1');
    if (skipReferral) body.set('voucher_skip_referral', '1');
    return post('/uu-dai/xem-truoc', body);
  }

  function panel(host, onChange, {compact = false} = {}) {
    host.classList.add(compact ? 'mv-inline' : 'mv-panel');
    const title = node('h3', 'mv-title', 'Mã ưu đãi');
    const entry = node('div', 'mv-entry');
    const input = node('input', 'mv-input');
    input.placeholder = 'Nhập mã ưu đãi';
    input.setAttribute('aria-label', 'Nhập mã ưu đãi');
    input.autocomplete = 'off';
    input.maxLength = 32;
    const apply = button('Áp dụng', () => applyCode(input.value));
    const message = node('p', 'mv-message');
    message.setAttribute('role', 'status');
    const retry = compact ? button('Tải lại giá', () => refresh(context), 'mv-choice-button') : null;
    if (retry) retry.hidden = true;
    const applied = node('ul', 'mv-applied');
    const offers = node('div', 'mv-offers');
    const autoChoice = node('label', 'mv-auto');
    const autoToggle = node('input');
    autoToggle.type = 'checkbox';
    autoToggle.checked = true;
    autoChoice.append(autoToggle, node('span', '', 'Dùng ưu đãi tốt nhất'));
    entry.append(input, apply);
    host.replaceChildren(...(compact ? [entry, autoChoice, message, retry] : [title, autoChoice, entry, message]), applied, offers);

    let context, quote, codes = [], skipReferral = false, automatic = true, revision = 0, pending = false;
    host.hidden = true;
    let studyGrant = new URLSearchParams(location.search).get('giu_thuong') === '1' ? '0' : null;
    function payload() {
      if (!quote || (!compact && !quote.enabled)) return referral ? {voucher_referral: referral, voucher_skip_referral: '1'} : {};
      return {
        voucher_codes: JSON.stringify(codes),
        voucher_referral: referral,
        voucher_skip_referral: skipReferral ? '1' : '',
        voucher_auto: automatic && quote.auto_available ? '1' : '',
        // Pin the displayed online tier when the learner starts a transfer.
        voucher_study_grant: context.kind === 'knowledge'
          ? String(quote.discounts.find(line => line.kind === 'study')?.grant_id || 0) : '',
        voucher_expected_amount: String(quote.total)
      };
    }

    function draw() {
      host.hidden = !compact && !quote?.enabled;
      autoChoice.hidden = !quote?.auto_available;
      autoToggle.checked = automatic;
      applied.replaceChildren();
      offers.replaceChildren();
      for (const discount of quote?.discounts || []) {
        if (compact && discount.kind === 'flash') continue;
        const line = node('li', 'mv-applied-line');
        const label = node('div');
        label.append(node('strong', '', discount.label), node('small', '', discount.name || discount.code));
        line.append(label);
        if (!compact) line.append(node('strong', 'mv-amount', '−' + money(discount.amount)));
        if (discount.kind !== 'flash') {
          const remove = button('Bỏ', () => {
            if (pending) return;
            const next = quote.discounts.filter(line => line !== discount && line.kind !== 'flash' && line.code)
              .map(line => line.code);
            return refresh(context, {
              nextCodes: next, nextSkip: skipReferral || discount.kind === 'referral', nextAuto: false, editing: true
            });
          }, 'mv-remove');
          remove.setAttribute('aria-label', 'Bỏ ưu đãi ' + (discount.name || discount.code));
          line.append(remove);
        }
        applied.append(line);
      }
      if (quote?.partner && !quote.discounts.some(discount => discount.kind === 'referral')) {
        offers.append(node('p', 'mv-message', 'Đã ghi nhận link giới thiệu.'));
      }
      for (const offer of quote?.offers || []) {
        if (quote.discounts.some(discount => discount.code === offer.code)) continue;
        const value = offer.type === 'percent' ? offer.value + '%' : money(offer.value);
        const choice = node('div', 'mv-choice');
        const description = node('div');
        description.append(node('strong', '', offer.name + ' · Giảm ' + value));
        if (offer.expires_at) {
          description.append(node('small', '', 'Dùng đến hết ' + date.format((offer.expires_at - 1) * 1000)));
        }
        choice.append(description, button('Dùng', () => applyCode(offer.code), 'mv-choice-button'));
        offers.append(choice);
      }
      onChange?.(quote, pending, payload());
    }

    function applyCode(value) {
      const code = value.trim().toUpperCase();
      if (!code || pending) return;
      return refresh(context, {nextCodes: codes.includes(code) ? codes : [...codes, code], editing: true});
    }

    async function refresh(nextContext, {
      nextCodes = codes, nextSkip = skipReferral, nextAuto = automatic, nextStudy = studyGrant, editing = false, initial = null
    } = {}) {
      context = nextContext;
      const run = ++revision;
      const previous = editing ? quote : null;
      if (!editing) quote = null;
      pending = !initial;
      apply.disabled = autoToggle.disabled = pending;
      message.textContent = '';
      if (retry) retry.hidden = true;
      onChange?.(quote, pending, {});
      try {
        const result = initial || await request(context, nextCodes, nextSkip, nextAuto, nextStudy);
        if (run !== revision) return;
        quote = result;
        codes = nextCodes;
        skipReferral = nextSkip;
        automatic = nextAuto;
        studyGrant = nextStudy;
        if (editing) input.value = '';
      } catch (error) {
        if (run !== revision) return;
        quote = previous;
        host.hidden = false;
        message.textContent = error.message || 'Chưa tải được mã ưu đãi.';
        if (retry && !quote) retry.hidden = false;
        onChange?.(null, false, {});
      } finally {
        if (run === revision) {
          pending = false;
          apply.disabled = autoToggle.disabled = false;
          if (quote) draw();
        }
      }
    }

    autoToggle.addEventListener('change', () => {
      if (pending || !context) return;
      refresh(context, {nextAuto: autoToggle.checked, nextStudy: null, nextSkip: false, editing: true});
    });
    input.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        applyCode(input.value);
      }
    });
    return {refresh, payload};
  }

  async function review(context, trigger, requireVoucher = false) {
    const initial = await request(context);
    if (!initial.enabled) {
      if (requireVoucher) throw new Error('Gói này hiện chưa có chương trình ưu đãi.');
      return referral ? {voucher_referral: referral, voucher_skip_referral: '1'} : {};
    }
    return new Promise(resolve => {
      const dialog = node('dialog', 'mv-dialog');
      dialog.setAttribute('aria-label', 'Ưu đãi cho đơn hàng');
      const host = node('div');
      const savings = node('p', 'mv-savings');
      const total = node('strong', 'mv-total');
      const continueOrder = button('Tiếp tục thanh toán', () => {
        result = editor.payload();
        dialog.close();
      });
      const actions = node('div', 'mv-actions');
      actions.append(button('Quay lại', () => dialog.close(), 'mv-remove'), continueOrder);
      dialog.append(host, savings, total, actions);
      let result = null;
      const editor = panel(host, (quote, pending) => {
        const saved = quote ? quote.base - quote.total : 0;
        savings.hidden = saved <= 0;
        savings.textContent = 'Tiết kiệm ' + money(saved);
        total.textContent = quote ? 'Tổng thanh toán ' + money(quote.total) : '';
        continueOrder.disabled = pending || !quote;
      });
      dialog.addEventListener('close', () => {
        dialog.remove();
        trigger?.focus();
        resolve(result);
      }, {once: true});
      document.body.append(dialog);
      editor.refresh(context, {initial});
      dialog.showModal();
    });
  }

  function fields(form, payload) {
    form.querySelectorAll('[data-voucher-input]').forEach(input => input.remove());
    Object.entries(payload).forEach(([name, value]) => {
      if (value === '') return;
      const input = node('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      input.setAttribute('data-voucher-input', '');
      form.append(input);
    });
  }

  const badgeLabels = {
    package: ['Giảm theo gói', '−'],
    flash: ['Flash Sale', 'ϟ'],
    common: ['Mã giảm giá', '%'],
    study: ['Thưởng online', '+'],
    loyalty: ['Tích lũy', '★'],
    referral: ['Giới thiệu', '↗']
  };

  function badge(kind, label, amount) {
    const style = badgeLabels[kind];
    const element = node('span', 'mv-badge' + (style ? ' mv-badge--' + kind : ''));
    if (style) {
      const mark = node('span', 'mv-badge-mark', style[1]);
      mark.setAttribute('aria-hidden', 'true');
      element.append(mark);
    }
    element.append(label || style?.[0] || 'Ưu đãi');
    if (amount > 0) element.append(node('strong', 'mv-badge-amount', '−' + money(amount)));
    return element;
  }

  function offerBreakdown(container, original, base, discounts, baseLabel = 'Giảm theo gói') {
    function append(label, amount, kind, extra) {
      const term = node('dt');
      term.append(kind ? badge(kind, label) : document.createTextNode(label));
      if (extra && extra !== label) term.append(node('small', '', extra));
      const value = node('dd', kind ? 'mv-offer-minus' : '', (kind ? '−' : '') + money(amount));
      container.append(term, value);
    }
    container.replaceChildren();
    append('Giá gốc', original);
    if (original > base) append(baseLabel, original - base, 'package');
    for (const line of discounts) append(line.label, line.amount, line.kind, line.name);
  }

  function mountOffer(element) {
    const regular = element.parentElement.querySelector('[data-offer-regular]');
    const flash = element.querySelector('[data-offer-flash]');
    const badges = element.querySelector('[data-offer-badges]');
    const clock = element.querySelector('[data-offer-clock]');
    const saving = element.querySelector('[data-offer-saving]');
    const total = element.querySelector('[data-offer-total]');
    const original = element.querySelector('[data-offer-original]');
    const scope = element.querySelector('[data-offer-scope]');
    const unit = element.querySelector('[data-offer-unit-count]');
    const details = element.querySelector('[data-offer-breakdown]');
    const ctaPrice = element.closest('.mcr-buy')?.querySelector('[data-offer-cta-price]');
    const startingPrice = ctaPrice?.textContent;
    const path = '/uu-dai/san-pham/' + element.dataset.productOffer;
    let sequence = 0;
    let timer;
    let currentSku = null;

    function reset() {
      clearTimeout(timer);
      element.hidden = true;
      if (regular) regular.hidden = false;
      if (ctaPrice) ctaPrice.textContent = startingPrice;
    }

    function render(offer) {
      const flashLine = offer.discounts.find(line => line.kind === 'flash');
      const vouchers = offer.discounts.filter(line => line.kind !== 'flash');
      flash.hidden = !flashLine;
      element.toggleAttribute('data-flash-active', !!flashLine);
      badges.replaceChildren(...vouchers.map(line => badge(line.kind, line.badge, line.amount)));
      if (flashLine) badges.prepend(badge('flash', flashLine.badge, flashLine.amount));
      if (!offer.discounts.length && offer.original > offer.base) {
        badges.append(badge('package', currentSku === undefined ? 'Giảm theo gói' : 'Giảm giá sản phẩm', offer.original - offer.base));
      }
      const percent = Math.round(100 * (offer.original - offer.total) / offer.original);
      saving.textContent = 'Tiết kiệm ' + (percent >= 1 ? percent + '%' : money(offer.original - offer.total));
      total.textContent = money(offer.total);
      original.textContent = money(offer.original);
      if (ctaPrice) ctaPrice.textContent = money(offer.total) + (offer.months ? '/' + offer.months + ' tháng' : '');
      scope.textContent = offer.months ? 'Gói ' + offer.months + ' tháng cho một môn'
        : element.hasAttribute('data-offer-sku') ? 'Giá cho một sản phẩm' : 'Gói một môn';
      if (unit) unit.textContent = money(Math.round(offer.total / Number(unit.dataset.offerUnitCount)));
      offerBreakdown(details, offer.original, offer.base, offer.discounts,
        currentSku === undefined ? 'Giảm theo gói' : 'Giảm giá sản phẩm');
      element.hidden = false;
      if (regular) regular.hidden = true;

      const expiries = offer.discounts.map(line => line.expires_at).filter(at => at > offer.server_at);
      if (!expiries.length) return;
      const due = Math.min(...expiries);
      const received = performance.now();
      function tick() {
        const now = offer.server_at + (performance.now() - received) / 1000;
        if (now >= due) {
          reset();
          refresh();
          return;
        }
        if (flashLine) {
          const seconds = Math.max(0, Math.ceil(flashLine.expires_at - now));
          clock.textContent = [Math.floor(seconds / 3600), Math.floor(seconds % 3600 / 60), seconds % 60]
            .map(n => String(n).padStart(2, '0')).join(':');
        }
        timer = setTimeout(tick, Math.min(1000, Math.max(1, (due - now) * 1000)));
      }
      tick();
    }

    async function refresh(skuChange = false) {
      const sku = element.dataset.offerSku;
      if (skuChange && sku === currentSku) return;
      currentSku = sku;
      const run = ++sequence;
      if (skuChange) reset();
      if (sku !== undefined && !Number(sku)) {
        reset();
        return;
      }
      const params = new URLSearchParams();
      if (sku) params.set('sku', sku);
      if (referral) params.set('ref', referral);
      try {
        const result = await fetch(path + '?' + params, {credentials: 'same-origin', cache: 'no-store'});
        if (!result.ok) throw new Error();
        const offer = (await result.json()).data;
        if (run !== sequence) return;
        reset();
        if (offer?.enabled) render(offer);
      } catch (_) {
        if (run === sequence) reset();
      }
    }

    if (element.hasAttribute('data-offer-sku')) {
      new MutationObserver(() => refresh(true)).observe(element, {attributes: true, attributeFilter: ['data-offer-sku']});
    }
    window.addEventListener('meduc:authenticated', () => refresh());
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    refresh();
  }

  function priceView(element) {
    const base = Number(element.dataset.priceBase);
    const original = Math.max(Number(element.dataset.priceOriginal), base);
    const total = element.querySelector('[data-price-total]');
    const list = element.querySelector('[data-price-list]');
    const saving = element.querySelector('[data-price-saving]');
    const discount = element.querySelector('[data-price-discount]');
    const label = element.querySelector('[data-price-label]');
    const promo = element.querySelector('[data-price-promo]');
    const flash = element.querySelector('[data-price-flash]');
    const clock = element.querySelector('[data-price-clock]');
    const badges = element.querySelector('[data-price-badges]');
    const unit = element.querySelector('[data-price-unit]');
    const details = element.querySelector('[data-price-details]');
    const breakdown = element.querySelector('[data-offer-breakdown]');
    const alternative = element.querySelector('[data-price-alternative]');

    function render(offer) {
      const payable = offer?.total ?? base;
      const before = offer?.original ?? original;
      const reduction = Math.max(0, before - payable);
      const percent = before > 0 ? Math.round(100 * reduction / before) : 0;
      const discounts = offer?.discounts || [];
      const flashLine = discounts.find(line => line.kind === 'flash');
      const packageOffer = !!details;
      const packageAmount = before - (offer?.base ?? base);
      const other = discounts.filter(line => line.kind !== 'flash');
      const campaignBadges = packageOffer ? other : other.slice(0, 2);
      const visibleBadges = campaignBadges.map(line => badge(line.kind, line.badge, packageOffer ? line.amount : undefined));
      if (packageOffer && packageAmount > 0) visibleBadges.unshift(badge('package', null, packageAmount));
      total.textContent = digits.format(payable);
      list.hidden = !reduction;
      list.textContent = money(before);
      saving.hidden = !percent;
      saving.textContent = '−' + percent + '%';
      saving.setAttribute('aria-label', 'Giảm ' + percent + '%');
      if (discount) {
        discount.hidden = !reduction;
        discount.textContent = 'Tiết kiệm ' + money(reduction);
      }
      if (label) label.textContent = discounts.length ? 'Giá sau ưu đãi' : 'Giá gói';
      if (unit) unit.textContent = money(Math.round(payable / Number(unit.dataset.priceUnit)));
      promo.hidden = !flashLine && !visibleBadges.length;
      flash.hidden = !flashLine;
      badges.replaceChildren(...visibleBadges);
      element.toggleAttribute('data-flash-active', !!flashLine);
      if (details) {
        details.hidden = !reduction;
        if (reduction) {
          offerBreakdown(breakdown, before, offer?.base ?? base, discounts);
          breakdown.append(node('dt', '', 'Cần thanh toán'), node('dd', '', money(payable)));
        }
      }
      const conditional = offer?.alternative;
      if (alternative) {
        alternative.hidden = !conditional;
        if (conditional) {
          alternative.dataset.offerCourse = conditional.product_id;
          alternative.querySelector('[data-price-alt-course]').textContent = conditional.course;
          alternative.querySelector('[data-price-alt-total]').textContent = money(conditional.total);
          alternative.setAttribute('aria-label', 'Chọn ' + conditional.course + ' để có giá ' + money(conditional.total));
        }
      }
      if (element.hasAttribute('data-course-price')) element.dataset.coursePrice = String(payable);

      const dates = discounts.map(line => line.expires_at);
      if (conditional) dates.push(conditional.expires_at);
      const expiry = Math.min(...dates.filter(at => at > offer.server_at));
      if (!Number.isFinite(expiry)) return null;
      const received = performance.now();
      return () => {
        const elapsed = (performance.now() - received) / 1000;
        const now = offer.server_at + elapsed;
        if (flashLine?.expires_at) {
          const seconds = Math.max(0, Math.ceil(flashLine.expires_at - now));
          clock.textContent = [Math.floor(seconds / 3600), Math.floor(seconds % 3600 / 60), seconds % 60]
            .map(n => String(n).padStart(2, '0')).join(':');
        }
        return now >= expiry;
      };
    }
    return render;
  }

  function watchPrices(prices, refresh) {
    if (!prices.length) return;
    const tick = () => {
      if (prices.some(price => price())) refresh();
      else timer = setTimeout(tick, 1000);
    };
    let timer = setTimeout(tick, 0);
    return () => clearTimeout(timer);
  }

  async function getOffers(path, params) {
    if (referral) params.set('ref', referral);
    const reply = await fetch(path + '?' + params, {credentials: 'same-origin', cache: 'no-store'});
    if (!reply.ok) throw new Error();
    return (await reply.json()).data;
  }

  function packageOffer(element) {
    const render = priceView(element);
    let courseIds = null, selectionKey = null, sequence = 0, stopClock;
    async function refresh() {
      const run = ++sequence;
      stopClock?.();
      if (!courseIds) return;
      const params = new URLSearchParams();
      if (element.closest('[data-save-study]')) params.set('giu_thuong', '1');
      courseIds.forEach(id => params.append('course_ids[]', id));
      try {
        const offer = await getOffers('/uu-dai/goi/' + element.dataset.packageOffer, params);
        if (run !== sequence) return;
        const tick = render(offer && Number.isFinite(offer.total) ? offer : null);
        if (tick) stopClock = watchPrices([tick], () => { render(null); refresh(); });
      } catch (_) {
        if (run === sequence) render(null);
      }
    }
    window.addEventListener('meduc:authenticated', refresh);
    window.addEventListener('meduc:study-price', refresh);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    return selection => {
      const key = selection?.join(',') ?? null;
      if (key === selectionKey) return;
      selectionKey = key;
      courseIds = selection === null ? null : [...selection];
      render(null);
      refresh();
    };
  }

  function catalogOffers(cards) {
    const views = new Map();
    for (const card of cards) {
      const id = card.dataset.catalogOffer;
      if (!views.has(id)) views.set(id, []);
      views.get(id).push(priceView(card));
    }
    if (!views.size) return;
    const ids = [...views.keys()];
    let sequence = 0, stopClock;
    async function refresh() {
      const run = ++sequence;
      stopClock?.();
      const chunks = [];
      for (let i = 0; i < ids.length; i += 48) {
        const products = ids.slice(i, i + 48).join(',');
        chunks.push(getOffers('/uu-dai/danh-sach', new URLSearchParams({products})).catch(() => ({})));
      }
      const offers = Object.assign({}, ...await Promise.all(chunks));
      if (run !== sequence) return;
      const clocks = [];
      for (const [id, renders] of views) {
        for (const render of renders) {
          const tick = render(offers[id] || null);
          if (tick) clocks.push(tick);
        }
      }
      window.dispatchEvent(new Event('meduc:catalog-prices'));
      stopClock = watchPrices(clocks, () => {
        for (const render of [...views.values()].flat()) render(null);
        refresh();
      });
    }
    const refreshWhenVisible = () => { if (!document.hidden) refresh(); };
    window.addEventListener('meduc:authenticated', refresh);
    document.addEventListener('visibilitychange', refreshWhenVisible);
    refresh();
    return () => {
      sequence++;
      stopClock?.();
      window.removeEventListener('meduc:authenticated', refresh);
      document.removeEventListener('visibilitychange', refreshWhenVisible);
    };
  }

  function initProductOffers() {
    document.querySelectorAll('[data-product-offer]').forEach(mountOffer);
    catalogOffers(document.querySelectorAll('[data-catalog-offer]:not([data-course-history-id])'));
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initProductOffers, {once: true});
  else initProductOffers();

  window.MeducVouchers = {panel, review, fields, packageOffer, catalogOffers, badge, referral: () => referral};
})();
