/* Recent courses are kept separately for each public catalogue. */
(() => {
  'use strict';
  const detail=document.querySelector('[data-mcr-product]');
  const catalog=document.getElementById('course-catalog');
  if(!detail&&!catalog)return;
  const courseKind=detail?.dataset.mcrKind||catalog?.dataset.courseKind;
  const kind={knowledge:'course',exam_solution:'solution',quiz:'exam_course'}[courseKind];
  if(!kind)return;
  const historyLimit=kind==='exam_course'?5:3;
  const titles={
    course:'KHOÁ HỌC VỪA XEM.',
    solution:'KHOÁ CHỮA ĐỀ ĐÃ XEM.',
    exam_course:'ĐỀ THI ĐÃ XEM.'
  };
  const listing=catalog?.querySelector('#course-listing');
  const id=Number(detail?.dataset.mcrProduct)||0;
  const key=`meduc-reading:guest:v1:${kind}`;
  let owner=null,generation=0,lastCheck=0,box,grid,stopOffers,layoutObserver;
  const node=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text)n.textContent=text;return n;};
  function local(){
    try{let rows=JSON.parse(localStorage.getItem(key)||'[]');if(kind==='solution'&&Array.isArray(rows)&&!rows.length)rows=JSON.parse(localStorage.getItem('meduc-reading:guest:v1:course')||'[]');return Array.isArray(rows)?rows.filter(r=>Number.isInteger(r.article_id)&&r.article_id>0).filter((r,i,a)=>a.findIndex(x=>x.article_id===r.article_id)===i).slice(0,historyLimit):[];}
    catch(_){return [];}
  }
  if(catalog){
    box=node('section','mch mcl-shell mcl-group');box.hidden=true;box.setAttribute('aria-labelledby','recent-courses-title');box.dataset.courseHistory=kind;
    box.dataset.courseLayout='grid';
    const heading=node('div','mch-heading'),copy=node('div');
    copy.append(node('p','mch-eyebrow','TIẾP TỤC KHÁM PHÁ'));
    const title=node('h2','mch-title',titles[kind]);title.id='recent-courses-title';copy.append(title);
    heading.append(copy,node('p','mch-description','Quay lại nội dung bạn vừa xem.'));
    grid=node('div','mcl-course-list');
    box.append(heading,grid);
    if(listing)listing.before(box);else catalog.append(box);
  }
  function render(recent) {
    if (!box || !recent?.html) return;
    const template = document.createElement('template');
    template.innerHTML = recent.html;
    const card = template.content.querySelector('.mcl-card');
    if (!card) return;
    card.dataset.courseHistoryId = String(recent.article_id);

    const source = listing?.querySelector(`[data-course-id="${Number(recent.article_id)}"]`);
    const group = source?.closest('[data-course-group]') || listing?.querySelector('[data-course-group]');
    box.dataset.courseLayout = group?.dataset.courseLayout || 'grid';
    if (group) {
      layoutObserver = new MutationObserver(() => { box.dataset.courseLayout = group.dataset.courseLayout; });
      layoutObserver.observe(group, {attributes:true, attributeFilter:['data-course-layout']});
    }
    grid.replaceChildren(card);
    box.hidden = false;
    if (card.hasAttribute('data-catalog-offer')) stopOffers = window.MeducVouchers?.catalogOffers?.([card]);
    card.dispatchEvent(new Event('meduc:course-card-mounted', {bubbles:true}));
  }
  async function boot(visit=false){
    const run=++generation,previous=owner;
    if (box) {
      box.hidden = true;
      grid.replaceChildren();
      stopOffers?.();
      layoutObserver?.disconnect();
      stopOffers = layoutObserver = undefined;
    }
    const browser=local();
    const ids=(id?[{article_id:id},...browser]:browser).filter((r,i,a)=>a.findIndex(x=>x.article_id===r.article_id)===i).slice(0,historyLimit).map(r=>r.article_id);
    try{
      const res=await fetch(`/reading-history?kind=${kind}&ids=${ids.join(',')}${box?'&card=1':''}`,{credentials:'same-origin',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest'}});
      if(!res.ok)throw new Error('history');
      const result=await res.json();if(run!==generation)return;
      owner=Number(result.data.customer_id)||0;const items=result.data.items||[];
      if(id&&(visit||(previous!==null&&previous!==owner))){
        if(owner){
          const body=new URLSearchParams({kind,article_id:String(id),expected_customer_id:String(owner),action:'visit'});
          const saved=await fetch('/reading-history/save',{method:'POST',body,credentials:'same-origin',headers:{'X-CSRF-Token':document.documentElement.getAttribute('csrf-token')||'','X-Requested-With':'XMLHttpRequest'}});
          if(!saved.ok)throw new Error('visit');
        }else if(items.some(r=>r.article_id===id)){
          try{localStorage.setItem(key,JSON.stringify([{article_id:id,visited_at:Date.now()},...items.filter(r=>r.article_id!==id).map(r=>({article_id:r.article_id,visited_at:r.visited_at||0}))].slice(0,historyLimit)));}catch(_){}
        }
      }
      if(run!==generation)return;
      lastCheck=Date.now();if(detail)detail.dataset.courseHistoryReady='true';render(result.data.card);
    }catch(_){if(run===generation&&box)box.hidden=true;}
  }
  void boot(true);
  window.addEventListener('meduc:authenticated',()=>void boot(true));
  window.addEventListener('focus',()=>{if(Date.now()-lastCheck>15000)void boot();});
  window.addEventListener('pageshow',event=>{if(event.persisted)void boot();});
  window.addEventListener('storage',event=>{if(event.key===key&&box&&owner===0)void boot();});
})();
