(() => {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const page = document.querySelector('[data-price-page]');
    const catalogNode = page?.querySelector('[data-price-catalog]');
    if (!catalogNode) return;
    const courses = JSON.parse(catalogNode.textContent);
    const byId = new Map(courses.map(c => [String(c.id), c]));
    const cart = window.MeducCourseCart, listId = page.dataset.listId;
    const kind = page.dataset.courseType;
    const url = new URL(location.href);
    // Restore the cart only on an explicit return from choosing more courses.
    const resume = url.searchParams.get('goi');
    let selectedId = '';
    let chosen = [];
    if (kind !== 'document' && byId.has(page.dataset.from)) {
      chosen = [page.dataset.from];
    } else if (kind !== 'document' && resume && String(cart?.packageId(listId)) === resume) {
      chosen = (cart.get(listId) || []).filter(id => byId.has(id));
      selectedId = resume;
      if (kind === 'knowledge' && url.searchParams.get('giu_thuong') === '1') {
        page.setAttribute('data-save-study', '');
      }
    }
    if (page.dataset.from || resume) {
      url.searchParams.delete('mon');
      url.searchParams.delete('goi');
      url.searchParams.delete('giu_thuong');
      history.replaceState(history.state, '', url.pathname + url.search + url.hash);
    }
    const plans = new Map([...page.querySelectorAll('[data-package]')].map(el => {
      const offer = el.querySelector('[data-package-offer]');
      return [el.dataset.package, {
        el, id: el.dataset.package, count: Number(el.dataset.count), name: el.dataset.name,
        setOfferCourses: offer ? window.MeducVouchers?.packageOffer?.(offer) : null
      }];
    }));
    const picker = page.querySelector('[data-course-dialog]');
    const benefitDialog = page.querySelector('#mpr-benefit-dialog');
    const search = picker.querySelector('[data-course-search]');
    const year = picker.querySelector('[data-year-filter]');
    const mobileSelection = page.querySelector('[data-mobile-selection]');
    const firstSelected = chosen.find(id => byId.get(id)?.years?.length);
    const preferredYear = page.dataset.recommendedYear || byId.get(firstSelected)?.years?.[0] || '';
    const money = n => new Intl.NumberFormat('vi-VN').format(n) + 'đ';
    const normalize = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase();
    let plan = null, draft = [];
    let opener = null;
    let previousOverflow = '';
    const allPath = page.dataset.catalogUrl || ({knowledge:'/khoa-hoc',exam_solution:'/khoa-chua-de',quiz:'/trac-nghiem'}[page.dataset.courseType] || '/khoa-hoc');
    const contextUrl = path => {
      const target = new URL(path || '/', location.origin + '/');
      target.searchParams.set('bang_gia', listId);
      target.searchParams.set('goi', plan.id);
      if (page.hasAttribute('data-save-study')) target.searchParams.set('giu_thuong', '1');
      return target.pathname + target.search;
    };
    // A draft stays in this tab. Only hand it off when following a catalogue link.
    function browse(event) {
      if (!plan || !event.target.closest('a[href]')) return;
      cart.set(listId, draft);
      cart.activate(listId, plan.id);
    }
    picker.addEventListener('click', browse);
    picker.addEventListener('auxclick', event => { if (event.button === 1) browse(event); });

    function openDialog(dialog, trigger) {
      opener = trigger || document.activeElement;
      previousOverflow = document.body.style.overflow;
      document.body.style.overflow = 'hidden';
      dialog.showModal();
    }
    function closeDialog(dialog, restore = true) {
      if (!dialog.open) return;
      dialog.close();
      document.body.style.overflow = previousOverflow;
      if (restore && opener?.isConnected) opener.focus({preventScroll:true});
    }
    [picker, benefitDialog].filter(Boolean).forEach(dialog => {
      dialog.addEventListener('cancel', event => { event.preventDefault(); closeDialog(dialog); });
      dialog.addEventListener('click', event => {
        if (event.target.closest('[data-close-dialog]')) { closeDialog(dialog); return; }
        if (event.target === dialog) {
          const r = dialog.getBoundingClientRect();
          if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) closeDialog(dialog);
        }
      });
    });

    if (benefitDialog) {
      const title = benefitDialog.querySelector('#mpr-benefit-title');
      const content = benefitDialog.querySelector('[data-benefit-content]');
      plans.forEach(p => {
        const button = p.el.querySelector('[data-show-benefits]');
        button.addEventListener('click', () => {
          const benefits = p.el.querySelectorAll(':scope > :is(.mpr-duration, .mpr-benefits:has(li), .mv-benefit-strip)');
          title.textContent = `Quyền lợi · ${p.name}`;
          if (benefits.length) {
            content.replaceChildren(...Array.from(benefits, item => item.cloneNode(true)));
          } else {
            content.textContent = 'Quyền lợi của gói đang được cập nhật.';
          }
          openDialog(benefitDialog, button);
          content.scrollTop = 0;
        });
      });
    }

    function updateCards() {
      if (mobileSelection) {
        mobileSelection.hidden = chosen.length === 0;
        mobileSelection.querySelector('span').textContent = chosen.map(id => byId.get(id).name).join(' · ');
      }
      plans.forEach(p => {
        const selected = p.id === selectedId;
        p.el.classList.toggle('is-selected', selected);
        p.el.querySelector('[data-register-plan]').setAttribute('aria-pressed', String(selected));
        p.setOfferCourses?.(chosen.length <= p.count ? chosen : []);
        if(kind==='document')return;
        const overflow=chosen.length>p.count;
        p.el.querySelector('[data-plan-count]').textContent = kind==='quiz'?(chosen.length?'Môn đã chọn':'Chọn 1 môn để luyện đề'):overflow ? `Đã chọn ${chosen.length} môn` : `Đã chọn ${chosen.length}/${p.count} môn`;
        const compactCount = p.el.querySelector('[data-plan-count-compact]');
        if (compactCount) compactCount.textContent = overflow ? `Thừa ${chosen.length-p.count} môn` : `${chosen.length}/${p.count} môn`;
        let hint=p.el.querySelector('[data-plan-warning]');
        if (!hint) {hint=document.createElement('p');hint.className='mpr-choice-warning';hint.dataset.planWarning='';p.el.querySelector('.mpr-choice-head').after(hint);}
        hint.hidden=!overflow;hint.textContent=overflow ? `Gói này gồm ${p.count} môn. Bỏ bớt ${chosen.length-p.count} môn hoặc chọn gói lớn hơn.` : '';
        const edit = p.el.querySelector('[data-edit-plan]');
        edit.textContent = kind==='quiz'?(chosen.length?'Đổi môn':'Chọn môn'):(chosen.length < p.count ? 'Chọn thêm +' : 'Thay đổi');
        edit.setAttribute('aria-label', `${edit.textContent}${kind==='quiz'?'':' môn'} cho ${p.name}`);
        const area = p.el.querySelector('[data-plan-courses]');
        area.replaceChildren();
        chosen.forEach(id => {
          const c = byId.get(id), chip = document.createElement('span');
          chip.className = 'mpr-course-chip';
          const label = document.createElement('span'); label.textContent = c.name;
          const remove = document.createElement('button'); remove.type = 'button'; remove.textContent = '×';
          remove.setAttribute('aria-label', `Bỏ chọn ${c.name} trong ${p.name}`);
          remove.addEventListener('click', () => { chosen = chosen.filter(v => v !== id); updateCards(); });
          chip.append(label, remove); area.append(chip);
        });
        if (!chosen.length) { const hint = document.createElement('p'); hint.textContent = 'Thêm môn bạn muốn học.'; area.append(hint); }
      });
    }
    const apply = picker.querySelector('[data-apply-courses]');
    function updateDraftCount() {
      apply.disabled = draft.length !== plan.count;
      apply.textContent = apply.disabled ? 'Chọn đủ môn' : 'Thanh toán →';
      picker.querySelector('[data-dialog-error]').textContent='';
      picker.querySelector('[data-dialog-count]').textContent = draft.length>plan.count ? `Đã chọn ${draft.length} môn · Gói ${plan.count} môn` : `Đã chọn ${draft.length}/${plan.count} môn`;
      if (draft.length>plan.count) picker.querySelector('[data-dialog-error]').textContent=`Bỏ bớt ${draft.length-plan.count} môn để đăng ký gói này. Các lựa chọn được dùng chung cho các gói.`;
    }
    function renderCourses() {
      const q = normalize(search.value.trim());
      const filtered = courses.filter(c => (!year.value || c.years.includes(year.value)) && (!q || normalize(c.name).includes(q)));
      const selected = draft.map(id => byId.get(id));
      const visible = q ? filtered : [...selected,...filtered.filter(c => !draft.includes(String(c.id)))].slice(0,Math.max(6,selected.length));
      const container = picker.querySelector('[data-dialog-courses]'); container.replaceChildren();
      picker.querySelector('[data-course-list-title]').textContent = q ? `Môn phù hợp (${filtered.length})` : 'Đề xuất cho bạn';
      picker.querySelector('[data-browse-all]').href = contextUrl(allPath);
      picker.querySelector('[data-suggestion-caption]').textContent = year.value ? (year.value === 'graduate' ? 'Các môn dành cho giai đoạn sau tốt nghiệp.' : `Ưu tiên môn dành cho sinh viên năm ${year.value}.`) : 'Chọn môn trong bảng giá này.';
      picker.querySelector('[data-empty]').hidden = visible.length > 0;
      visible.forEach(c => {
        const row = document.createElement('article'); row.className = 'mpr-course';
        const href = contextUrl(c.url);
        const cover = document.createElement('a'); cover.className = 'mpr-mini-cover';cover.href=href;cover.setAttribute('aria-label',`Xem môn ${c.name}`);
        const fallback = document.createElement('span'); fallback.className='mpr-mini-placeholder';fallback.setAttribute('aria-hidden','true');
        const brand = document.createElement('small');brand.textContent='MEDUC';
        const initial = document.createElement('strong');initial.textContent=c.name.replace(/^[\[\s]+/,'').slice(0,2).toLocaleUpperCase('vi');
        fallback.append(brand,initial);cover.append(fallback);
        if (c.image) {
          const img = document.createElement('img');img.alt='';img.loading='lazy';img.decoding='async';
          const image = new URL(c.image,location.origin);let original=false;
          img.src=image.href.replace('/media/','/thumbs/').replace(/(\.[a-z0-9]+)(\?.*)?$/i,'_thumb_250$1$2');
          img.addEventListener('error',()=>{if(!original){original=true;img.src=image.href;}else img.remove();});cover.append(img);
        }
        const copy = document.createElement('div');copy.className='mpr-mini-copy';
        const title = document.createElement('h4'), link = document.createElement('a');link.href=href;link.textContent=c.name;title.append(link);
        const meta = document.createElement('p');meta.className='mpr-mini-meta';
        meta.textContent=[c.chapters ? `${c.chapters} chương` : '',c.lessons ? `${c.lessons} bài học` : ''].filter(Boolean).join(' · ');
        const view = document.createElement('a');view.className='mpr-mini-view';view.href=href;view.textContent='Xem môn →';
        copy.append(title,meta,view);
        const label = document.createElement('label');label.className='mpr-course-toggle';
        const input = document.createElement('input'); input.type = 'checkbox'; input.value = c.id; input.checked = draft.includes(String(c.id));input.setAttribute('aria-label',`Chọn ${c.name}`);
        const check = document.createElement('span'); check.className = 'mpr-course-check'; check.textContent = '✓'; check.setAttribute('aria-hidden', 'true');
        input.addEventListener('change', () => {
          const id = String(c.id), status = picker.querySelector('[data-dialog-error]'); status.textContent = '';
          if (input.checked && draft.length >= plan.count) { input.checked = false; status.textContent = `Gói này gồm ${plan.count} môn. Bỏ chọn một môn nếu bạn muốn đổi.`; return; }
          draft = input.checked ? [...draft, id] : draft.filter(v => v !== id);
          updateDraftCount();
        });
        label.append(input,check);row.append(cover,copy,label);container.append(row);
      });
      updateDraftCount();
    }
    function openPicker(id, trigger) {
      plan = plans.get(String(id)); if (!plan) return;
      const promoted = byId.get(trigger?.dataset.offerCourse);
      draft = [...chosen]; search.value = promoted?.name || ''; year.value = promoted ? '' : preferredYear;
      selectedId = plan.id;
      updateCards();
      picker.querySelector('#mpr-dialog-title').textContent = `Chọn môn · ${plan.name}`;
      picker.querySelector('[data-dialog-error]').textContent = '';
      renderCourses(); openDialog(picker, trigger);
    }
    search.addEventListener('input', renderCourses); year.addEventListener('change', renderCourses);
    apply.addEventListener('click', () => {
      if (draft.length !== plan.count) return;
      chosen = [...draft];
      closeDialog(picker);
      openCheckout(plan.id, apply);
    });

    function openCheckout(id, trigger) {
      const p=plans.get(String(id));if(!p)return;
      selectedId = p.id;
      if(chosen.length!==p.count){openPicker(id,trigger);return;}
      updateCards();
      cart.checkout(p.id, [...chosen]);
    }
    page.querySelectorAll('[data-edit-plan]').forEach(b=>b.addEventListener('click',()=>openPicker(b.dataset.editPlan,b)));
    page.querySelectorAll('[data-register-plan]').forEach(b=>b.addEventListener('click',()=>openCheckout(b.dataset.registerPlan,b)));
    updateCards();
  });
})();
