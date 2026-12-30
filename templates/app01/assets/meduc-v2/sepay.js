(() => {
  'use strict';
  const panel = document.querySelector('[data-sepay]');
  if (!panel) return;
  const form = panel.closest('form');
  const submit = form.querySelector('.mco-complete');
  const field = form.elements.sepay_code;
  const status = panel.querySelector('[data-sepay-status]');
  const retry = panel.querySelector('[data-sepay-retry]');
  const image = panel.querySelector('[data-sepay-image]');
  const details = panel.querySelector('[data-sepay-details]');
  const bank = panel.querySelector('[data-sepay-bank]');
  const reference = panel.querySelector('[data-transfer-reference]');
  const memo = panel.querySelector('[data-payment-reference]');
  const help = panel.querySelector('[data-transfer-help]');
  const instructions = help.textContent;
  help.hidden = true;
  const page = form.closest('.mco');
  let context, timer, pollTimer, serial = 0, preparing = Promise.resolve();
  let paid = false, reporting = false, reported = false, checking = false;
  const returnUrl = form.dataset.paymentReturn || '/tai-lieu-hoc-tap';

  function message(text, state = '') {
    status.textContent = text;
    status.dataset.state = state;
    retry.hidden = state !== 'error';
  }

  function hideQr() {
    image.hidden = details.hidden = bank.hidden = reference.hidden = true;
    memo.textContent = '';
    field.value = '';
    image.querySelector('img').removeAttribute('src');
    panel.querySelector('[data-sepay-download]').removeAttribute('href');
  }

  // Generate locally so the transfer memo never goes into an image request or access log.
  function drawQr(payload) {
    const qr = window.qrcode(0, 'M');
    qr.addData(payload);
    qr.make();
    const size = qr.getModuleCount();
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = (size + 8) * 10;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = '#000';
    for (let y = 0; y < size; ++y) for (let x = 0; x < size; ++x) {
      if (qr.isDark(y, x)) ctx.fillRect((x + 4) * 10, (y + 4) * 10, 10, 10);
    }
    const url = canvas.toDataURL('image/png');
    image.querySelector('img').src = url;
    panel.querySelector('[data-sepay-download]').href = url;
    image.hidden = false;
  }

  async function request(action, fields) {
    const path = '/checkout/sepay/' + action;
    const response = action === 'status'
      ? await fetch(path + '?code=' + encodeURIComponent(fields.code), {cache:'no-store', credentials:'same-origin'})
      : window.meducCsrf ? await window.meducCsrf.post(path, fields)
        : await fetch(path, {method:'POST', credentials:'same-origin', body:new URLSearchParams(fields),
          headers:{'X-CSRF-Token':document.documentElement.getAttribute('csrf-token') || '', 'X-Requested-With':'XMLHttpRequest'}});
    const result = await response.json().catch(() => null);
    if (!response.ok || result?.code !== 'success') {
      const error = new Error(result?.message || 'Chưa kết nối được với MedUC. Vui lòng thử lại.');
      error.status = response.status;
      throw error;
    }
    return result.data;
  }

  function markReported(code) {
    reported = true;
    hideQr();
    field.value = code || '';
    help.hidden = true;
    submit.disabled = true;
    submit.textContent = 'Đã gửi xác nhận';
    message('Đã ghi nhận thông báo chuyển khoản. Vui lòng không chuyển lại.');
    form.querySelectorAll('[data-package-vouchers],[data-checkout-contact]').forEach(el => el.inert = true);
    page.dispatchEvent(new CustomEvent('meduc:purchase-recorded'));
    scheduleCheck();
  }

  function finish(data) {
    if (paid) return;
    paid = true;
    ++serial;
    clearTimeout(timer);
    clearTimeout(pollTimer);
    hideQr();
    message('Đã nhận đủ tiền', 'waiting');
    help.hidden = true;
    submit.disabled = true;
    submit.textContent = 'Đã thanh toán';
    panel.querySelectorAll('[data-qr-tab]').forEach(tab => tab.disabled = true);
    page.dispatchEvent(new CustomEvent('meduc:purchase-recorded'));
    page.dispatchEvent(new CustomEvent('meduc:paid', {detail:data}));
    window.MeducPaymentConfirmation.show({orderCode:data.order_code, returnUrl, paid:true, kind:data.kind});
  }

  function scheduleCheck() {
    clearTimeout(pollTimer);
    if (!paid && !document.hidden && field.value) pollTimer = setTimeout(check, 3000);
  }
  async function check() {
    const code = field.value;
    if (!code || document.hidden || paid || checking) return;
    checking = true;
    try {
      const data = await request('status', {code});
      if (code === field.value && data.state === 'paid') finish(data);
      if (code === field.value && data.state === 'reported' && !reported) markReported(code);
    } catch (error) {
      if (code === field.value && [401, 422].includes(error.status)) {
        hideQr();
        submit.disabled = true;
        if (reported) message('Đã gửi xác nhận. Đăng nhập lại để xem trạng thái đơn.');
        else message(error.message, 'error');
      }
    } finally {
      checking = false;
      scheduleCheck();
    }
  }

  function update(next, delay = 0) {
    if (paid || reporting || reported) return;
    context = next;
    const run = ++serial;
    clearTimeout(timer);
    clearTimeout(pollTimer);
    hideQr();
    submit.disabled = true;
    help.hidden = true;
    message('Đang cập nhật mã QR…');
    if (!context) return;
    const inputs = [...form.querySelectorAll('[data-checkout-contact] input[required]')];
    if (inputs.some(input => !input.value.trim())) {
      message('Điền đủ thông tin liên hệ để xem mã QR.');
      return;
    }
    const fields = new URLSearchParams();
    for (const key of ['token', 'full_name', 'phone']) {
      if (form.elements[key]) fields.set(key, form.elements[key].value);
    }
    for (const [key, value] of Object.entries(context)) fields.set(key, value);
    // Serialize requests so a slower older quote cannot replace the current QR on the server.
    timer = setTimeout(() => {
      preparing = preparing.then(async () => {
        if (serial !== run) return;
        try {
          const data = await request('prepare', fields);
          if (serial !== run) return;
          if (data.state === 'paid') return finish(data);
          if (data.state === 'reported') {
            markReported(data.code);
            return;
          }
          if (data.amount !== Number(context.expected) || data.order_code !== context.reference || !data.code || !data.qr) {
            throw new Error('Đơn đã thay đổi. Vui lòng kiểm tra lại số tiền.');
          }
          drawQr(data.qr);
          field.value = data.code;
          memo.textContent = data.memo;
          reference.hidden = details.hidden = bank.hidden = help.hidden = false;
          help.textContent = instructions;
          message('Đang chờ chuyển khoản · Tự động xác nhận', 'waiting');
          submit.disabled = false;
          scheduleCheck();
        } catch (error) {
          if (serial !== run) return;
          hideQr();
          message(error.message, 'error');
        }
      });
    }, delay);
  }

  form.addEventListener('submit', async event => {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (!field.value || reporting || reported || paid || !form.reportValidity()) return;
    reporting = true;
    form.querySelectorAll('[data-package-vouchers],[data-checkout-contact]').forEach(el => el.inert = true);
    submit.disabled = true;
    const code = field.value;
    try {
      const data = await request('report', {code});
      if (paid) return;
      if (data.state === 'paid') return finish(data);
      markReported(code);
      window.MeducPaymentConfirmation.show({orderCode:data.order_code, returnUrl});
      check();
    } catch (error) {
      if (!paid) {
        form.querySelectorAll('[data-package-vouchers],[data-checkout-contact]').forEach(el => el.inert = false);
        message(error.message, 'error');
        submit.disabled = false;
      }
    } finally {
      reporting = false;
    }
  }, true);
  form.addEventListener('input', event => {
    if (event.target.closest('[data-checkout-contact]')) update(context, 450);
  });
  retry.addEventListener('click', () => update(context));
  document.addEventListener('visibilitychange', () => document.hidden ? clearTimeout(pollTimer) : check());
  window.addEventListener('pageshow', event => { if (event.persisted) check(); });
  const locked = () => reporting || reported || paid;
  window.MeducSePay = {update, locked, ready: () => Boolean(field.value) && !locked()};
  form.querySelectorAll('[data-manual-transfer-note]').forEach(note => note.hidden = true);
  submit.disabled = true;
  if (form.hasAttribute('data-order-payment-form')) {
    const code = form.elements.code.value;
    update({source:'order', code, reference:code, expected:form.dataset.amount});
  }
})();
