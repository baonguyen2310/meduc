(() => {
  'use strict';
  const detail = document.getElementById('document-detail-page');
  const payment = document.querySelector('[data-document-payment]');
  if (!detail && !payment) return;
  const purchaseButton = detail ? document.querySelector('#meduc-action-bar [data-mhb-purchase]') : null;
  let context = null, busy = false, loginIntent = null, requestSerial = 0;
  const numberFormat = new Intl.NumberFormat('vi-VN');
  const money = amount => numberFormat.format(amount) + 'đ';
  const query = (selector) => (payment || detail).querySelector(selector);
  const message = (text, error = false) => {
    (payment || detail).querySelectorAll('[data-download-message]').forEach((node) => { node.textContent = text; node.hidden = !text; node.toggleAttribute('data-error', error); });
  };
  async function api(path, body) {
    const response = await fetch('/document-download/' + path, {
      method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
      headers: {'X-Requested-With':'XMLHttpRequest', ...(body ? {'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token':document.documentElement.getAttribute('csrf-token') || ''} : {})},
      ...(body ? {body:new URLSearchParams(body).toString()} : {})
    });
    let result; try { result = await response.json(); } catch (_) { throw new Error('Chưa kết nối được. Vui lòng thử lại.'); }
    if (!response.ok) { const error = new Error(result.message || 'Vui lòng thử lại.'); error.status = response.status; throw error; }
    return result.data;
  }
  function authenticate(trigger, intent) {
    loginIntent = intent;
    const dialog = detail?.querySelector('[data-document-dialog]');
    if (dialog?.open) dialog.querySelector('[data-document-fullscreen]')?.click();
    if (window.meducAuth?.open) window.meducAuth.open('login', trigger, {message:'Đăng nhập để mua và lưu lượt tải tài liệu vào tài khoản của bạn.'});
    else document.querySelector('[data-ma-open="login"]')?.click();
  }
  function download(url) {
    const link = document.createElement('a'); link.href = url; link.hidden = true;
    document.body.append(link); link.click(); link.remove();
  }
  function selectedIndex() {
    return Number(detail?.querySelector('[data-document-file][aria-current="true"]')?.dataset.documentFile || 0);
  }
  function updateButtons() {
    const selected = selectedIndex();
    if (purchaseButton) {
      const file = context?.files.find((item) => item.index === selected);
      purchaseButton.disabled = busy || !!file?.unavailable;
    }
    detail?.querySelectorAll('[data-download-buy]').forEach((button) => {
      const index = button.dataset.downloadBuy === 'selected' ? selected : Number(button.dataset.downloadBuy);
      const file = context?.files.find((item) => item.index === index);
      const state = file?.purchase?.state;
      const purchased = ['available','active'].includes(state);
      button.disabled = busy || !!file?.unavailable;
      if (button.dataset.downloadBuy === 'selected') {
        button.toggleAttribute('data-purchase-paused', purchased || context?.balance > 0 || state === 'pending');
      }
      if (file?.unavailable) button.textContent = 'Chưa hỗ trợ tải tệp này';
      else if (purchased) button.textContent = 'Tải tệp đã mua ↓';
      else if (context?.balance > 0) button.textContent = `Tải tài liệu · Còn ${context.balance} lượt`;
      else if (state === 'pending') button.textContent = file.purchase.reported ? 'Xem đơn chờ xác nhận' : 'Tiếp tục thanh toán';
      else button.textContent = 'Mua lượt tải';
    });
  }
  async function refreshDetail() {
    const serial = ++requestSerial;
    const next = await api('context?article=' + encodeURIComponent(detail.dataset.readingId));
    if (serial === requestSerial) { context = next; updateButtons(); }
    return next;
  }
  async function buy(index, trigger, packageId = null) {
    if (busy) return;
    busy = true; updateButtons(); message('');
    const intent = {index, trigger, packageId};
    try {
      const current = await refreshDetail();
      if (!current.customer_id) { authenticate(trigger, intent); return; }
      const file = current.files.find((item) => item.index === index);
      if (!file || file.unavailable) throw new Error('Tệp này chưa hỗ trợ mua lượt tải.');
      if (packageId !== null) {
        const voucher = window.MeducVouchers
          ? await window.MeducVouchers.review({source:'package', packageId, courseIds:[]}, trigger)
          : {};
        if (voucher === null) return;
        const result = await api('purchase', {nonce:file.nonce, expected_customer_id:current.customer_id, package_id:packageId, ...voucher});
        location.assign(result.redirect);
      } else if (['available','active'].includes(file.purchase?.state)) {
        const ticket = await api('start/' + file.purchase.code, {}); download(ticket.url);
        message('Đã bắt đầu tải. Bạn có thể thử lại trong 30 phút nếu mạng bị gián đoạn.');
      } else if (current.balance > 0) {
        const ticket=await api('start-credit',{article:detail.dataset.readingId,index});download(ticket.url);
        message('Đang tải. Mỗi lần bấm tải mới dùng 1 lượt. Nếu bị gián đoạn, bạn có thể tiếp tục trong mục Tải xuống của trình duyệt trong 30 phút.');
        [1500,5000,12000].forEach(ms=>setTimeout(()=>refreshDetail().catch(()=>{}),ms));
      } else if (file.purchase?.state === 'pending') {
        location.assign(file.purchase.payment_url);
      } else {
        showPlans(file, current, trigger);
      }
    } catch (error) {
      if (error.status === 401) authenticate(trigger, intent); else message(error.message, true);
    } finally { busy = false; updateButtons(); }
  }
  let priceDialog = null, offerOpener = null;
  function packagePrice(plan) {
    const savings = Number(plan.price) - plan.amount;
    const percent = Number(plan.saving);
    const credits = Number(plan.credit_count);
    const panel = document.createElement('div');
    panel.className = 'mds-plan-price';
    panel.innerHTML = `
      <div class="mds-price-amount">
        <div class="mds-price-top">
          <span>Giá gói</span>
          ${percent > 0 ? `<span class="mv-rate" aria-label="Giảm ${percent}%">−${percent}%</span>` : ''}
        </div>
        <p class="mds-price-total">
          <strong>${numberFormat.format(plan.amount)}<small>đ</small></strong>
          <span class="mds-price-term">/ ${credits} lượt</span>
        </p>
        ${savings > 0 ? `<div class="mds-price-meta"><del>${money(plan.price)}</del><span>Tiết kiệm ${money(savings)}</span></div>` : ''}
        ${Number.isFinite(plan.unit_amount) ? `<p class="mds-unit-price">Bình quân <strong>${money(plan.unit_amount)} / lượt</strong></p>` : ''}
      </div>
      ${savings > 0 ? `<div class="mds-price-items">
        <span class="mv-badge mv-badge--package">
          <span class="mv-badge-mark" aria-hidden="true">−</span>Giảm theo gói
          <strong class="mv-badge-amount">−${money(savings)}</strong>
        </span>
        <details class="mv-offer-details">
          <summary>Chi tiết ưu đãi</summary>
          <dl>
            <dt>Giá gốc</dt><dd>${money(plan.price)}</dd>
            <dt>Giảm theo gói</dt><dd class="mv-offer-minus">−${money(savings)}</dd>
          </dl>
        </details>
      </div>` : ''}`;
    return panel;
  }

  function showPlans(file, current, trigger) {
    offerOpener = trigger;
    detail.querySelector('[data-document-dialog][open] [data-document-fullscreen]')?.click();
    if (!priceDialog) {
      priceDialog = document.createElement('dialog');
      priceDialog.className = 'mds-price-dialog';
      priceDialog.setAttribute('aria-labelledby', 'mds-price-title');
      priceDialog.innerHTML = '<button type="button" class="mds-price-close" aria-label="Đóng bảng giá">×</button><p class="mds-price-kicker">MEDUC / BẢNG GIÁ TÀI LIỆU</p><h2 id="mds-price-title">Chọn gói lượt tải.</h2><p data-offer-file></p><p class="mds-wallet" data-credit-balance></p><div class="mds-credit-plans" data-credit-plans></div><p class="mds-credit-note">Lượt tải được cộng sau khi xác nhận thanh toán. Lượt dùng chung cho mọi tài liệu và không hết hạn.</p>';
      document.body.append(priceDialog);
      const close = () => { priceDialog.close(); offerOpener?.focus({preventScroll:true}); };
      priceDialog.querySelector('.mds-price-close').addEventListener('click', close);
      priceDialog.addEventListener('cancel', (event) => { event.preventDefault(); close(); });
    }
    const plans = priceDialog.querySelector('[data-credit-plans]');
    plans.replaceChildren();
    for (const plan of current.packages || []) {
      const card = document.createElement('article');
      card.className = Number(plan.recommended) === 1 ? 'is-recommended' : '';
      const name = document.createElement('h3');
      name.textContent = plan.credit_count + ' lượt tải';
      const per = document.createElement('p');
      per.textContent = 'Dùng cho mọi tài liệu';
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'mds-buy';
      button.textContent = 'Chọn mua';
      button.addEventListener('click', () => {
        priceDialog.close();
        buy(file.index, trigger, plan.id);
      });
      card.append(name, packagePrice(plan), per, button);
      plans.append(card);
    }
    priceDialog.querySelector('[data-credit-balance]').textContent = current.customer_id ? 'Số dư: ' + (current.balance || 0) + ' lượt tải' : '';
    priceDialog.querySelector('[data-offer-file]').textContent = file.name;
    priceDialog.showModal();
  }

  async function choosePlan(index, trigger, packagesOnly = false) {
    if (busy || priceDialog?.open) return;
    try {
      const current = await refreshDetail();
      if (busy || priceDialog?.open) return;
      const file = current.files.find((item) => item.index === index);
      if (!file || file.unavailable) throw new Error('Tệp này chưa hỗ trợ mua lượt tải.');
      if (!packagesOnly && (current.balance > 0 || ['pending', 'available', 'active'].includes(file.purchase?.state))) {
        buy(index, trigger);
        return;
      }
      showPlans(file, current, trigger);
    } catch (error) { message(error.message, true); }
  }
  let paymentData = null, preparedOrder = null;
  const labels = {pending:'Chờ thanh toán',available:'Đã thanh toán · Sẵn sàng tải',active:'Đã mở lượt tải',used:'Lượt tải đã sử dụng',cancelled:'Đơn đã huỷ',revoked:'Thanh toán không còn hiệu lực'};
  function paintPayment(data) {
    paymentData = data;
    query('[data-download-login]').hidden = true; query('[data-download-private]').hidden = false;
    if (!window.MeducSePay || preparedOrder !== data.order_code) window.MeducCheckout?.fill(payment,data.contact||{});
    payment.querySelectorAll('[data-checkout-contact] input').forEach(input=>{input.readOnly=input.name==='email'||data.reported||data.state!=='pending';});
    query('[data-download-title]').textContent = data.document_title;
    query('[data-download-filename]').textContent = data.file_name;
    query('[data-download-order]').textContent = data.order_code;
    query('[data-download-state]').textContent = data.state === 'pending' && data.reported ? 'Chờ MedUC xác nhận' : labels[data.state];
    if (!window.MeducSePay) query('[data-payment-reference]').textContent = data.order_code;
    query('[data-download-back]').href = data.document_url + '?tiep-tuc=1#document-reader';
    const ready = ['available','active'].includes(data.state);
    const credits=data.mode==='credits';
    const discounts = data.discounts || [];
    const base = Number(data.amount) + discounts.reduce((sum, line) => sum + Number(line.amount), 0);
    window.MeducCheckoutCosts.render(payment, Math.max(base, Number(data.original_amount || 0)), base, Number(data.amount), discounts);
    query('[data-download-package-meta]').textContent=credits?`${data.credit_count} lượt tải · Số dư hiện tại: ${data.balance} lượt`:money(data.amount)+' / lượt tải';
    query('[data-download-file]').hidden = !ready||credits;
    query('.mds-invoice').classList.toggle('is-ready', ready);
    query('[data-download-qr]').hidden = data.state !== 'pending';
    const transfer = query('[data-download-transfer]');
    if (window.MeducSePay && data.state === 'pending' && preparedOrder !== data.order_code) {
      preparedOrder = data.order_code;
      window.MeducSePay.update({source:'order', code:data.order_code, reference:data.order_code, expected:data.amount});
    }
    transfer.disabled = data.reported || busy || (window.MeducSePay && !window.MeducSePay.ready());
    transfer.textContent = data.reported ? 'Đang chờ xác nhận' : 'Hoàn tất thanh toán';
    if (window.MeducSePay && data.state === 'pending') {
      message(data.reported ? 'MedUC đang kiểm tra chuyển khoản của bạn.' : 'Quét mã QR để thanh toán '+money(data.amount)+'. Lượt tải sẽ tự động được cộng khi MedUC nhận đủ tiền.');
      return;
    }
    message(data.state === 'pending' ? data.reported ? 'Đã nhận thông báo chuyển khoản. MedUC sẽ kiểm tra và mở lượt tải sau khi xác nhận.' : 'Chuyển khoản '+money(data.amount)+' với đúng mã đơn, rồi bấm “Hoàn tất thanh toán”.' : ready ? credits?`Đã cộng ${data.credit_count} lượt tải. Số dư của bạn: ${data.balance} lượt.`:'Thanh toán đã được xác nhận. Bạn có thể tải đúng tệp đã mua.' : data.state === 'used' ? 'Lượt tải này đã sử dụng và hết thời gian thử lại. Về tài liệu để mua lượt mới.' : 'Lượt tải này hiện không khả dụng.', ['cancelled','revoked'].includes(data.state));
  }
  async function refreshPayment(quiet = false) {
    try { paintPayment(await api('status/' + payment.dataset.documentPayment)); }
    catch (error) {
      if (error.status === 401) { paymentData = null; query('[data-download-private]').hidden = true; query('[data-download-login]').hidden = false; message('Vui lòng đăng nhập để xem đơn mua lượt tải.'); }
      else if (!quiet || error.status === 404) { query('[data-download-private]').hidden = true; message(error.message, true); }
    }
  }
  if (detail) {
    purchaseButton?.addEventListener('click', () => choosePlan(selectedIndex(), purchaseButton, true));
    detail.addEventListener('click', (event) => {
      const button = event.target.closest('[data-download-buy]');
      if (button) choosePlan(button.dataset.downloadBuy === 'selected' ? selectedIndex() : Number(button.dataset.downloadBuy), button);
    });
    new MutationObserver(updateButtons).observe(detail, {subtree:true,attributes:true,attributeFilter:['aria-current']});
    refreshDetail().catch((error) => message(error.message, true));
  } else {
    function confirmRegistration() {
      window.MeducPaymentConfirmation.show({orderCode:paymentData.order_code,returnUrl:'/tai-lieu-hoc-tap'});
    }
    async function transferPayment(event){
      event.preventDefault();const form=query('[data-download-private]');
      if(busy||paymentData?.reported||!form.reportValidity())return;
      const transfer=query('[data-download-transfer]');busy=true;transfer.disabled=true;
      try{
        const data=await api('transfer/'+payment.dataset.documentPayment,Object.fromEntries(new FormData(form)));
        paintPayment(data);
        if(data.reported)confirmRegistration();
      }
      catch(error){if(error.status===401){form.hidden=true;authenticate(transfer,'payment');}else message(error.message,true);}
      finally{busy=false;transfer.disabled=!!paymentData?.reported;}
    }
    query('[data-download-private]').addEventListener('submit',transferPayment);
    payment.addEventListener('click',async event=>{
      const start=event.target.closest('[data-download-file]');if(!start||busy)return;
      busy=true;start.disabled=true;
      try{const ticket=await api('start/'+payment.dataset.documentPayment,{});download(ticket.url);message('Đã bắt đầu tải. Bạn có thể thử lại trong 30 phút.');}
      catch(error){if(error.status===401){query('[data-download-private]').hidden=true;authenticate(start,'payment');}else message(error.message,true);}
      finally{busy=false;start.disabled=false;}
    });
    payment.addEventListener('meduc:paid', () => refreshPayment(true));
    refreshPayment();
    setInterval(() => { if (!document.hidden && !busy && paymentData?.state === 'pending' && (!window.MeducSePay || paymentData.reported)) refreshPayment(true); }, 5000);
  }
  window.addEventListener('meduc:authenticated', async () => {
    const intent = loginIntent; loginIntent = null;
    // The signed-in page also identifies legacy, single-file invoices which use the static QR.
    if (payment && window.MeducSePay) location.reload();
    else if (!detail) refreshPayment();
    else if (intent) buy(intent.index, intent.trigger, intent.packageId);
    else refreshDetail().catch((error) => message(error.message, true));
  });
  window.addEventListener('meduc:auth-closed', (event) => { if (!event.detail?.authenticated) loginIntent = null; });
  window.addEventListener('focus', () => { if (!busy) { if (detail) refreshDetail().catch(() => {}); else refreshPayment(true); } });
})();
