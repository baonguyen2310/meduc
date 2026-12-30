(() => {
  'use strict';

  const widget = document.querySelector('[data-online-widget]');
  if (!widget) return;
  const contact = document.querySelector('.contact-fixed');
  if (contact) {
    contact.append(widget);
    widget.addEventListener('click', event => event.stopPropagation());
  }

  const root = document.documentElement;
  const page = document.querySelector('[data-voucher-center]');
  const dashboard = page?.querySelector('[data-online-dashboard]');
  const notice = page?.querySelector('[data-voucher-notice]');
  const clock = widget.querySelector('[data-online-clock]');
  const formatDate = new Intl.DateTimeFormat('vi-VN', {day: 'numeric', month: 'numeric', timeZone: 'Asia/Ho_Chi_Minh'});
  const formatMoney = new Intl.NumberFormat('vi-VN', {style: 'currency', currency: 'VND'});
  const interval = 30000;
  let signedIn = Number(root.dataset.meducThemeUser) > 0 || !!dashboard;
  let stream, timer, noticeTimer, current = null, milestoneKey = '';
  let pendingPulse = null;

  function duration(seconds, compact = false) {
    const minutes = Math.floor(seconds / 60);
    const hours = Math.floor(minutes / 60);
    if (!minutes) return Math.floor(seconds) + (compact ? 's' : ' giây');
    if (!hours) return minutes + (compact ? 'p' : ' phút');
    const rest = minutes % 60;
    return hours + (compact ? 'g' : ' giờ') + (rest ? ' ' + rest + (compact ? 'p' : ' phút') : '');
  }

  function text(tag, value, className = '') {
    const element = document.createElement(tag);
    element.textContent = value;
    if (className) element.className = className;
    return element;
  }

  function button(label) {
    const element = text('button', label);
    element.type = 'button';
    return element;
  }

  function message(value) {
    if (!notice) return;
    notice.textContent = value;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => { notice.textContent = ''; }, 4500);
  }

  async function request(path, data, keepalive = false) {
    const response = await window.meducCsrf.post(path, data, {keepalive});
    const result = await response.json();
    if (!response.ok || result.code !== 'success') {
      const error = new Error(result.message || 'Vui lòng thử lại.');
      error.status = response.status;
      throw error;
    }
    return result.data;
  }

  function renderMilestones(rewards) {
    const key = JSON.stringify(rewards);
    if (key === milestoneKey) return;
    milestoneKey = key;
    const list = dashboard.querySelector('[data-online-milestones]');
    list.replaceChildren();
    for (const reward of rewards) {
      const tile = document.createElement('li');
      tile.className = 'mvp-milestone';
      tile.dataset.onlineReward = String(reward.id);
      const value = reward.type === 'percent' ? reward.value + '%' : formatMoney.format(reward.value);
      tile.append(text('h3', duration(reward.target_seconds)), text('strong', 'Giảm ' + value, 'mvp-discount'));
      if (reward.code) {
        const code = document.createElement('div');
        code.className = 'mvp-code';
        const copy = button('Sao chép');
        copy.dataset.copyVoucher = reward.code;
        code.append(text('code', reward.code), copy);
        tile.append(code, text('p', 'Dùng đến hết ' + formatDate.format((reward.expires_at - 1) * 1000)));
      } else {
        tile.append(text('p', 'Chưa đạt mốc'));
      }
      list.append(tile);
    }
  }

  const board = document.querySelector('[data-price-page][data-course-type="knowledge"]');
  const shown = new Set();
  function showReward(data, previous) {
    const earned = data.rewards.filter(reward => reward.code && reward.grant_id);
    if (!earned.length) return;
    // The first price request can finish before the foreground pulse issues a code.
    if (board && (!previous || earned.some(r => !previous.rewards.some(old => old.grant_id === r.grant_id)))) {
      window.dispatchEvent(new Event('meduc:study-price'));
    }
    if (!isForeground() || document.querySelector('dialog[open], [data-package-checkout], [data-transfer-panel], .modal.show')) return;
    if (!board && (document.querySelector('[data-mcr-product], [data-price-page], .mbc, .mbd, .mco') || !earned.some(r => r.issued))) return;
    const key = 'meduc-online-shown-' + root.dataset.meducThemeUser;
    try {
      const past = JSON.parse(localStorage.getItem(key));
      if (past?.week === data.week_start) past.ids.forEach(id => shown.add(id));
    } catch (_) {}
    const fresh = earned.filter(r => !shown.has(r.grant_id));
    if (!fresh.length) return;
    const reward = fresh[fresh.length - 1];
    const dialog = document.createElement('dialog');
    dialog.className = 'mob-reward';
    dialog.setAttribute('aria-labelledby', 'mob-reward-title');
    const title = text('h2', 'Bạn được thưởng ' + (reward.type === 'percent' ? reward.value + '%' : formatMoney.format(reward.value)));
    title.id = 'mob-reward-title';
    const actions = document.createElement('div');
    const later = button('Để dành'), use = button('Dùng ngay');
    actions.append(later, use);
    dialog.append(text('span', 'Đã đạt ' + duration(reward.target_seconds) + ' online'), title,
      text('p', 'Áp dụng cho Khoá ôn kiến thức đến hết ' + formatDate.format((reward.expires_at - 1) * 1000) + '.'),
      text('p', board ? 'Chọn “Để dành” để giữ thưởng online cho lần mua sau.' : 'Mã đã được lưu trong Ưu đãi của tôi.'), actions);
    function choose(save) {
      dialog.close();
      if (!board) {
        if (!save) location.assign('/bang-bao-gia');
        return;
      }
      board.toggleAttribute('data-save-study', save);
      window.dispatchEvent(new Event('meduc:study-price'));
    }
    later.addEventListener('click', () => choose(true));
    use.addEventListener('click', () => choose(false));
    dialog.addEventListener('close', () => dialog.remove(), {once: true});
    document.body.append(dialog);
    dialog.showModal();
    fresh.forEach(r => shown.add(r.grant_id));
    try { localStorage.setItem(key, JSON.stringify({week:data.week_start, ids:[...shown]})); } catch (_) {}
  }

  function render(data) {
    if (!data.enabled) {
      widget.hidden = true;
      if (dashboard) dashboard.querySelector('[data-online-next]').textContent = 'Chưa tải được thời gian online.';
      return;
    }
    if (current && (data.week_start < current.week_start ||
      (data.week_start === current.week_start && data.server_at < current.server_at))) return;
    const previous = current;
    current = data;
    const next = data.rewards.find(reward => reward.target_seconds > data.seconds);
    const target = next?.target_seconds || data.goal_seconds;
    const fill = target ? Math.min(100, 100 * data.seconds / target) : 0;
    widget.style.setProperty('--mob-fill', fill + '%');
    widget.setAttribute('aria-label', 'Online tuần này ' + duration(data.seconds) + '. Xem ưu đãi');
    const compactTime = duration(data.seconds, true);
    clock.textContent = compactTime;
    clock.style.setProperty('--mob-clock-length', String(compactTime.length));
    widget.hidden = false;

    showReward(data, previous);
    if (!dashboard) return;
    dashboard.querySelector('[data-online-total]').textContent = duration(data.seconds);
    dashboard.querySelector('[data-online-reset]').textContent =
      'Tính lại lúc 00:00 thứ Hai, ' + formatDate.format(data.resets_at * 1000);
    const meter = dashboard.querySelector('[data-online-meter]');
    meter.max = target || 1;
    meter.value = target ? Math.min(target, data.seconds) : 0;
    meter.hidden = !target;
    dashboard.querySelector('[data-online-next]').textContent = next ? 'Còn ' + duration(Math.ceil((next.target_seconds - data.seconds) / 60) * 60) + ' đến mốc tiếp theo'
        : target ? 'Đã đạt các mốc tuần này' : 'Hiện chưa có mốc thưởng.';
    renderMilestones(data.rewards);
  }

  function isForeground() {
    return document.visibilityState === 'visible' && document.hasFocus();
  }

  function sample(active) {
    return {stream: active.id, visible_seconds: Math.floor((performance.now() - active.started) / 1000)};
  }

  function stop(flush = true) {
    const active = stream;
    stream = null;
    clearTimeout(timer);
    if (active && flush) {
      request('/uu-dai/online', {...sample(active), leaving: '1'}, true).catch(() => {});
    }
  }

  function syncTracking() {
    if (!isForeground()) {
      stop();
      return;
    }
    if (!signedIn || stream) return;
    const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
    stream = {id, started: performance.now()};
    pulse();
  }

  async function pulse() {
    if (!stream || pendingPulse === stream) return;
    if (!isForeground()) {
      stop(false);
      return;
    }
    clearTimeout(timer);
    const active = stream;
    pendingPulse = active;
    try {
      const data = await request('/uu-dai/online', sample(active));
      if (stream === active) render(data);
    } catch (error) {
      if (stream === active && error.status === 401) {
        signedIn = false;
        stream = null;
        current = null;
        widget.hidden = true;
      }
    } finally {
      if (pendingPulse === active) pendingPulse = null;
      if (stream === active) timer = setTimeout(pulse, interval);
    }
  }

  async function copy(control) {
    try {
      await navigator.clipboard.writeText(control.dataset.copyVoucher);
      message('Đã sao chép mã.');
    } catch (_) {
      const selection = window.getSelection();
      const range = document.createRange();
      range.selectNodeContents(control.parentElement.querySelector('code'));
      selection?.removeAllRanges();
      selection?.addRange(range);
      message('Mã đã được chọn để sao chép.');
    }
  }

  page?.addEventListener('click', event => {
    const copyControl = event.target.closest('[data-copy-voucher]');
    if (copyControl) copy(copyControl);
  });

  window.addEventListener('meduc:authenticated', () => {
    signedIn = true;
    syncTracking();
  });
  window.addEventListener('pagehide', () => stop());
  window.addEventListener('pageshow', syncTracking);
  window.addEventListener('blur', () => {
    stop();
    // Focus can move into an embedded player while the MedUC page stays active.
    setTimeout(syncTracking, 0);
  });
  window.addEventListener('focus', syncTracking);
  window.addEventListener('online', () => pulse());
  document.addEventListener('visibilitychange', syncTracking);
  document.addEventListener('freeze', () => stop());
  document.addEventListener('resume', syncTracking);
  syncTracking();
})();
