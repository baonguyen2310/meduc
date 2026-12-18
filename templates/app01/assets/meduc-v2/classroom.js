/* Course page as a classroom (block/product_detail/view_classroom.tpl).
   - The course overview stays above the classroom. Lesson action buttons select content; ?bai=N keeps the address
     in step so a lesson can be shared and the Back button works.
   - Lesson actions open the existing players in a large dialog. Video uses the YouTube IFrame API.
     Students continue to the next video after
     a short countdown; visitors trying a free lesson see the sign-up card and may choose another free video.
   - The overview has independent tabs and an expandable description. Existing ratings and related courses move into their places (data-mcr-slot).
   - Progress (lessons watched, last lesson) is kept in this browser only. */
(() => {
  "use strict";
  const root = document.querySelector("[data-mcr]");
  if (!root || root.dataset.mcrReady) return;
  root.dataset.mcrReady = "1";

  let licensed = root.dataset.mcrLicensed === "1";
  const accessExpires=Number(root.dataset.accessExpires||0);
  if(licensed&&accessExpires>0){
    const checkExpiry=()=>{if(Date.now()>=accessExpires*1000)location.reload();else setTimeout(checkExpiry,Math.min(86400000,accessExpires*1000-Date.now()+100));};
    checkExpiry();document.addEventListener('visibilitychange',()=>{if(!document.hidden&&Date.now()>=accessExpires*1000)location.reload();});
  }
  const $ = (selector) => root.querySelector(selector);
  const $$ = (selector) => [...root.querySelectorAll(selector)];
  const pad = (number) => String(number).padStart(2, "0");
  const reducedMotion = matchMedia("(prefers-reduced-motion: reduce)").matches;
  const narrow = () => matchMedia("(max-width: 991.98px)").matches;

  // Chapter numbering is a display choice; stored chapter and lesson identities stay intact.
  function toRoman(number) {
    let remaining = Number(number);
    if (!Number.isInteger(remaining) || remaining < 1 || remaining > 3999) return String(number);
    let roman = "";
    for (const [value, glyph] of [[1000,"M"],[900,"CM"],[500,"D"],[400,"CD"],[100,"C"],[90,"XC"],[50,"L"],[40,"XL"],[10,"X"],[9,"IX"],[5,"V"],[4,"IV"],[1,"I"]]) {
      while (remaining >= value) { roman += glyph; remaining -= value; }
    }
    return roman;
  }
  $$(".mcr-chapter").forEach((chapter) => {
    const number = chapter.querySelector(".mcr-chapter-number");
    const title = chapter.querySelector(".mcr-chapter-title");
    if (number) number.textContent = toRoman(number.textContent.trim());
    if (title) title.textContent = title.textContent.replace(/^(\s*(?:chương|chapter|module)\s*)(\d+)(?=\s|[.:)\-–—]|$)/iu, (_, prefix, value) => prefix + toRoman(value));
  });

  const lessons = $$("[data-mcr-lesson]").map((link) => ({
    number: Number(link.dataset.mcrLesson),
    link,
    title: link.dataset.title || "",
    chapter: link.dataset.chapter || "",
    video: link.dataset.video || "",
    access: link.dataset.access,
    trial: link.dataset.trial === "1",
    freeQuiz: link.dataset.freeQuiz === "1",
    quiz: link.dataset.quiz === "1",
    quizzes: Number(link.dataset.quizzes) || 0,
  }));
  const byNumber = new Map(lessons.map((lesson) => [lesson.number, lesson]));
  const total = lessons.length;
  const examPrep = root.dataset.mcrExamPrep === "1";
  const isMockLesson = (lesson) => ["midterm", "final", "practical"].includes(lesson?.link.dataset.lessonType);
  const canWatch = (lesson) => Boolean(lesson && lesson.video) && (licensed || lesson.trial);

  const overview = $("[data-mcr-overview]");
  const lessonView = $('[data-mcr-view="lesson"]');
  const outline = $("#mcr-outline");
  const outlinePending = $("[data-mcr-outline-pending]");
  const mockPanel = $("[data-mcr-mock-panel]");
  const schoolChooser = $("[data-mcr-school-chooser]");
  const mockPeriods = $("[data-mcr-mock-periods]");
  const mockSchoolTitle = $("[data-mcr-mock-school-title]");
  const schoolSaveStatus = $("[data-mcr-school-save-status]");
  const mockSchools = new Map($$("[data-mcr-school]").map(button => [button.dataset.mcrSchool, button]));
  const schoolName = (code) => mockSchools.get(code)?.querySelector("[data-mcr-school-name]").textContent || "";
  const quizLists = new Map();
  let activeMockSchool = "";

  const schoolPreferenceUrl = "/thi-thu/truong";
  const guestSchoolKey = "meduc-mock-exam-school";
  const memberId = () => Number(root.dataset.mcrMember) || 0;
  let preferenceOwner = 0;
  let preferenceRevision = 0;
  let preferredSchool = "";
  let guestChoice = "";
  let schoolSave = Promise.resolve();

  function showSchoolBadge(code) {
    preferredSchool = mockSchools.has(code) ? code : "";
    mockSchools.forEach((button, schoolCode) => {
      const selected = schoolCode === preferredSchool;
      button.classList.toggle("is-saved", selected);
      button.querySelector("[data-mcr-school-badge]").hidden = !selected;
    });
  }

  function rememberMockSchool(code) {
    const owner = memberId();
    const revision = ++preferenceRevision;
    preferenceOwner = owner;
    showSchoolBadge(code);
    schoolSaveStatus.hidden = true;

    if (!owner) {
      guestChoice = code;
      try { localStorage.setItem(guestSchoolKey, code); } catch (_) { /* Storage may be unavailable. */ }
      return;
    }

    schoolSave = schoolSave.then(async () => {
      if (owner !== memberId()) return;
      const response = await fetch(schoolPreferenceUrl, {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        headers: { "X-CSRF-Token": document.documentElement.getAttribute("csrf-token") || "" },
        body: new URLSearchParams({ school: code, expected_customer_id: String(owner) }),
      });
      if (!response.ok) throw new Error("School preference unavailable");
    }).catch(() => {
      if (revision !== preferenceRevision || owner !== memberId()) return;
      schoolSaveStatus.textContent = "Chưa lưu được trường vào tài khoản. Bạn vẫn có thể chọn đề.";
      schoolSaveStatus.hidden = false;
    });
  }

  async function syncMockSchool() {
    if (!mockPanel) return;
    const owner = memberId();
    const revision = ++preferenceRevision;
    if (owner !== preferenceOwner) {
      preferenceOwner = owner;
      showSchoolBadge("");
      schoolSaveStatus.hidden = true;
    }
    if (!owner) {
      try { showSchoolBadge(localStorage.getItem(guestSchoolKey) || guestChoice); } catch (_) { showSchoolBadge(guestChoice); }
      return;
    }
    try {
      await schoolSave;
      const response = await fetch(schoolPreferenceUrl, { credentials: "same-origin", cache: "no-store" });
      if (!response.ok) return;
      const saved = await response.json();
      if (revision !== preferenceRevision || owner !== memberId() || owner !== Number(saved.customer_id)) return;
      const choice = guestChoice;
      guestChoice = "";
      if (!saved.school && choice) rememberMockSchool(choice);
      else showSchoolBadge(saved.school);
    } catch (_) { /* The school chooser remains usable while the preference is unavailable. */ }
  }

  root.addEventListener("mcr:access", () => {
    if (mockPanel && !mockPanel.hidden && memberId() !== preferenceOwner) syncMockSchool();
  });
  const stages = Object.fromEntries($$("[data-mcr-stage]").map((stage) => [stage.dataset.mcrStage, stage]));
  const poster = $("[data-mcr-poster]");
  const playerHolder = $("[data-mcr-player]");
  const studyModal = $("[data-mcr-study-modal]");
  const studyClose = $("[data-mcr-study-close]");
  let studyOpener = null;
  function openStudyModal(trigger) {
    if (!studyModal || !studyModal.hidden) return;
    studyOpener = trigger || document.activeElement;
    studyModal.hidden = false;
    document.body.classList.add("mcr-study-open");
    requestAnimationFrame(() => {
      if (!studyModal.hidden && !document.body.classList.contains("ma-auth-open") && !$(".mcq.is-expanded")) studyClose.focus({preventScroll:true});
    });
  }
  function closeStudyModal({updateUrl=true,focus=true} = {}) {
    if (!studyModal || studyModal.hidden) return;
    stopPlayer();
    root.dispatchEvent(new CustomEvent("mcr:modal-close"));
    studyModal.hidden = true;
    lessonView.hidden = true;
    document.body.classList.remove("mcr-study-open");
    if (updateUrl) history.replaceState({mcrLesson:0}, "", addressFor(0));
    if (focus && studyOpener?.isConnected) studyOpener.focus({preventScroll:true});
  }
  studyClose?.addEventListener("click", () => closeStudyModal());
  studyModal?.addEventListener("click", event => {if (event.target === studyModal) closeStudyModal();});
  document.addEventListener("keydown", event => {
    if (!studyModal || studyModal.hidden || $(".mcq.is-expanded") || document.body.classList.contains("mcr-contribution-open") || document.body.classList.contains("ma-auth-open") || $("#previewFile.show")) return;
    if (event.key === "Escape") {event.preventDefault();closeStudyModal();return;}
    if (event.key !== "Tab") return;
    const controls = [...studyModal.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), iframe')].filter(control => control.getClientRects().length);
    const first=controls[0], last=controls[controls.length-1];
    if (!first) return;
    if (event.shiftKey && (document.activeElement===first || !studyModal.contains(document.activeElement))) {event.preventDefault();last.focus();}
    else if (!event.shiftKey && (document.activeElement===last || !studyModal.contains(document.activeElement))) {event.preventDefault();first.focus();}
  });
  root.addEventListener("click", event => {
    if (studyModal?.contains(event.target) && event.target.closest('[nh-btn-action="add-cart"], a[href="/order/info"]')) closeStudyModal({focus:false});
  });

  // Progress in this browser: which lessons were played, and the last one opened.
  const storeKey = `meduc-classroom:${location.pathname}`;
  const readStore = () => {
    try { return JSON.parse(localStorage.getItem(storeKey)) || {}; } catch (error) { return {}; }
  };
  const writeStore = (patch) => {
    try { localStorage.setItem(storeKey, JSON.stringify({ ...readStore(), ...patch })); } catch (error) { /* private mode */ }
  };
  const watched = () => new Set(readStore().watched || []);
  function markWatched(number) {
    const set = watched();
    set.add(number);
    writeStore({ watched: [...set] });
    renderProgress();
  }

  function renderProgress() {
    const set = watched();
    const progress = $("[data-mcr-progress]");
    if (progress) progress.textContent = `Đã học ${[...set].filter((n) => byNumber.has(n)).length}/${total} bài`;
    // The start button picks up where the visitor left off.
    const last = byNumber.get(readStore().last);
    $$("[data-mcr-start]").forEach((button) => {
      const label = button.querySelector("[data-mcr-start-label]");
      if (!label || !last || !canWatch(last) || !set.size) return;
      button.dataset.mcrStart = String(last.number);
      button.setAttribute("href", `?bai=${last.number}`);
      label.textContent = licensed ? `Học tiếp: Bài ${last.number}` : `Tiếp tục học thử: Bài ${last.number}`;
    });
  }

  // A shared mock-exam link carries its school alongside the existing lesson number.
  function addressFor(number) {
    const url = new URL(location.href);
    if (number) {
      url.searchParams.set("bai", number);
      url.searchParams.set("tab", studyModal.dataset.mcrContent || (examPrep ? "quiz" : "video"));
    } else {
      url.searchParams.delete("bai");
      url.searchParams.delete("tab");
    }
    if (examPrep) {
      if (activeMockSchool && isMockLesson(byNumber.get(number))) url.searchParams.set("truong", activeMockSchool);
      else url.searchParams.delete("truong");
    }
    url.hash = "";
    return url.pathname + url.search;
  }

  // YouTube player
  let player = null;
  let apiPromise = null;
  let endTimer = null;
  function loadApi() {
    if (window.YT && window.YT.Player) return Promise.resolve(true);
    if (!apiPromise) {
      apiPromise = new Promise((resolve) => {
        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
          if (typeof previous === "function") previous();
          resolve(true);
        };
        const script = document.createElement("script");
        script.src = "https://www.youtube.com/iframe_api";
        script.onerror = () => resolve(false);
        document.head.append(script);
        setTimeout(() => resolve(Boolean(window.YT && window.YT.Player)), 8000);
      });
    }
    return apiPromise;
  }
  function showStage(name) {
    Object.entries(stages).forEach(([key, stage]) => { stage.hidden = key !== name; });
  }
  function stopPlayer() {
    clearInterval(endTimer);
    endTimer = null;
    if (player && typeof player.stopVideo === "function") {
      try { player.stopVideo(); } catch (error) { /* player not ready yet */ }
    }
    if (!player) playerHolder?.replaceChildren();
  }
  async function play(lesson, authorized = false) {
    if (!canWatch(lesson)) return;
    if (!authorized) return root.mcrStudyAccess.request({
      kind:'video',trigger:$("[data-mcr-play-lesson]"),free:lesson.trial,
      valid:()=>current===lesson && !lessonView.hidden && !$("[data-mcr-panel='video']").hidden,
      resume:()=>play(lesson,true),
    });
    showStage("player");
    markWatched(lesson.number);
    const ready = await loadApi();
    if (current !== lesson || lessonView.hidden || $("[data-mcr-panel='video']").hidden) return;
    if (ready) {
      if (player && typeof player.loadVideoById === "function") {
        player.loadVideoById(lesson.video);
        return;
      }
      const target = document.createElement("div");
      playerHolder.replaceChildren(target);
      player = new window.YT.Player(target, {
        videoId: lesson.video,
        host: "https://www.youtube-nocookie.com",
        playerVars: { autoplay: 1, rel: 0, modestbranding: 1, playsinline: 1 },
        events: {
          onStateChange: (event) => { if (event.data === window.YT.PlayerState.ENDED) onEnded(); },
          // A private, deleted or non-embeddable video: say so in MedUC's words instead of YouTube's error screen.
          onError: () => showVideoError(),
        },
      });
      return;
    }
    // The API did not load (blocked network): a plain embed still plays, without the automatic next lesson.
    const frame = document.createElement("iframe");
    frame.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(lesson.video)}?autoplay=1&rel=0`;
    frame.title = lesson.title;
    frame.allow = "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";
    frame.allowFullscreen = true;
    playerHolder.replaceChildren(frame);
  }

  function showPaywall(title, text, offerQuiz, nextTrial = null) {
    const heading = $("[data-mcr-paywall-title]");
    const body = $("[data-mcr-paywall-text]");
    if (heading) heading.textContent = title;
    if (body) body.textContent = text;
    const quizLink = $("[data-mcr-goto-quiz]");
    if (quizLink) quizLink.hidden = !offerQuiz;
    const trialLink = $("[data-mcr-paywall-next]");
    if (trialLink) {
      trialLink.hidden = !nextTrial;
      trialLink.dataset.mcrPaywallNext = nextTrial ? String(nextTrial.number) : "";
    }
    showStage("paywall");
  }
  function showVideoError() {
    if (!current) return;
    const quizButton = $("[data-mcr-goto-quiz-error]");
    if (quizButton) quizButton.hidden = !current.quiz;
    $("[data-mcr-error-next]").hidden = current.number >= total;
    showStage("error");
  }
  function nextWatchable(from) {
    return lessons.find((lesson) => lesson.number > from && canWatch(lesson));
  }
  function onEnded() {
    const lesson = current;
    if (!lesson) return;
    const next = nextWatchable(lesson.number);
    if (!licensed) {
      const following = byNumber.get(lesson.number + 1);
      showPaywall(
        "Bạn đã xem xong video học thử",
        !next && following ? `Đăng ký để học tiếp từ “${following.title}” và trọn ${total} bài của khoá học.` : `Đăng ký để học trọn ${total} bài của khoá học.`,
        false,
        next,
      );
      return;
    }
    if (!next) {
      return;
    }
    $("[data-mcr-end-title]").textContent = next.title;
    const count = $("[data-mcr-end-count]");
    let seconds = 6;
    count.textContent = `Tự chuyển sau ${seconds} giây`;
    showStage("end");
    clearInterval(endTimer);
    endTimer = setInterval(() => {
      seconds -= 1;
      count.textContent = `Tự chuyển sau ${seconds} giây`;
      if (seconds <= 0) selectLesson(next.number, { autoplay: true });
    }, 1000);
  }
  $("[data-mcr-end-next]")?.addEventListener("click", () => {
    const next = current && nextWatchable(current.number);
    if (next) selectLesson(next.number, { autoplay: true });
  });
  $("[data-mcr-end-stay]")?.addEventListener("click", () => {
    clearInterval(endTimer);
    if (current) setLessonStage(current);
  });
  $("[data-mcr-paywall-next]")?.addEventListener("click", (event) => {
    const next = byNumber.get(Number(event.currentTarget.dataset.mcrPaywallNext));
    if (next && canWatch(next)) selectLesson(next.number, { autoplay: true });
  });

  // Refresh identity after popup login/OTP; queue only the action the visitor actually requested.
  let pendingStudy = null;
  let studyRequest = 0;
  let accessRequest = null;
  let accessGeneration = 0;
  let currentAccess = null;
  const accessError = document.createElement('p');
  accessError.className = 'mcr-empty'; accessError.hidden = true; accessError.setAttribute('role','alert');
  lessonView.prepend(accessError);
  async function refreshAccess(fresh = false) {
    if (fresh) {
      accessGeneration++;
      accessRequest = null;
      currentAccess = null;
    }
    if (accessRequest) return accessRequest;
    const generation = accessGeneration;
    const request = (async () => {
      const response = await fetch(`/khoa-hoc/trang-thai/${root.dataset.mcrProduct}`, {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
      const body = await response.json().catch(() => null);
      // A request sent with the pre-login cookie must not restore the old guest state.
      if (generation !== accessGeneration) return accessRequest || currentAccess || refreshAccess();
      if (!response.ok || body?.code !== 'success') throw new Error('Chưa kiểm tra được tài khoản. Vui lòng thử lại.');
      const access = body.data;
      currentAccess = access;
      licensed = access.licensed === true;
      root.dataset.mcrLicensed = licensed ? '1' : '0';
      root.dataset.mcrMember = String(Number(access.member_id) || 0);
      root.dataset.mcrMemberCode = access.member_code || '';
      root.dataset.mcrClassRoom = String(Number(access.class_room_id) || 0);
      lessons.forEach(lesson => {lesson.access=licensed?'open':lesson.trial?'trial':'locked';lesson.quiz=licensed?lesson.quizzes>0:lesson.freeQuiz;});
      $$('[data-mcr-quiz-start], [data-mcr-quiz-history]').forEach(button => {
        const open=button.dataset.mcrQuizReady!=='0' && (licensed || button.dataset.mcrQuizFree==='1');
        button.hidden=!open;
        const card=button.closest('.mcr-quiz-card');
        card.classList.toggle('is-locked',!open);
        const enroll=card.querySelector('[data-mcr-quiz-enroll]');if(enroll)enroll.hidden=open || button.dataset.mcrQuizReady==='0';
      });
      root.dispatchEvent(new CustomEvent('mcr:access',{detail:access}));
      return access;
    })();
    accessRequest = request;
    try { return await request; }
    finally { if (accessRequest === request) accessRequest = null; }
  }
  function resumeStudy() {
    const pending=pendingStudy;
    const modal=document.getElementById('login-modal');
    if (!pending?.ready || (modal && modal.style.display!=='none')) return;
    pendingStudy=null;
    if (Number(root.dataset.mcrMember)>0 && pending.valid()) pending.resume();
  }
  root.mcrStudyAccess = {
    async request({kind,trigger,resume,valid,free=true}) {
      const ticket=++studyRequest;
      accessError.hidden=true;
      try {
        const access=await refreshAccess();
        if (ticket!==studyRequest || !valid()) return;
        if (access.member_id) {pendingStudy=null;return resume();}
        const message=free ? (kind==='video'
          ? 'Đăng nhập hoặc đăng ký tài khoản để xem video miễn phí. Bạn không cần mua khóa học để học thử.'
          : 'Đăng nhập hoặc đăng ký tài khoản để làm bài tập miễn phí. Bạn không cần mua khóa học để làm thử.')
          : 'Đăng nhập để tiếp tục bài học. Bạn sẽ trở lại đúng nội dung vừa chọn.';
        if (!window.meducAuth) throw new Error('Chưa mở được cửa sổ đăng nhập. Vui lòng thử lại.');
        pendingStudy={resume,valid,ready:false};
        window.meducAuth.open('login',trigger,{message});
      } catch(error) {accessError.textContent=error.message;accessError.hidden=false;}
    }
  };
  window.addEventListener('meduc:authenticated',async () => {
    const pending=pendingStudy;
    try {
      await refreshAccess(true);
      if (pending && pendingStudy===pending) {pending.ready=true;resumeStudy();}
    } catch(error) {pendingStudy=null;accessError.textContent=error.message;accessError.hidden=false;}
  });
  window.addEventListener('meduc:auth-closed',event => {
    if (!event.detail?.authenticated) {pendingStudy=null;studyRequest++;}
    else resumeStudy();
  });
  root.addEventListener('mcr:modal-close', () => {pendingStudy=null;studyRequest++;});

  // Lesson content
  const panels = $$("[data-mcr-panel]");
  function selectTab(name, focus = false) {
    if (!["video", "quiz"].includes(name) || !panels.some(panel => panel.dataset.mcrPanel === name)) return;
    studyModal.dataset.mcrContent = name;
    panels.forEach((panel) => { panel.hidden = panel.dataset.mcrPanel !== name; });
    if (focus) studyClose.focus({preventScroll:true});
    if (name !== "video") {
      clearInterval(endTimer);
      if (player && typeof player.pauseVideo === "function") {
        try { player.pauseVideo(); } catch (error) { /* not ready */ }
      }
    }
  }
  $("[data-mcr-goto-quiz]")?.addEventListener("click", () => selectTab("quiz", true));
  $("[data-mcr-goto-quiz-error]")?.addEventListener("click", () => selectTab("quiz", true));
  $("[data-mcr-goto-quiz-novideo]")?.addEventListener("click", () => selectTab("quiz", true));
  $("[data-mcr-goto-quiz-soon]")?.addEventListener("click", () => selectTab("quiz", true));
  $("[data-mcr-error-next]")?.addEventListener("click", () => current && selectLesson(current.number + 1));

  // Views
  let current = null;
  function setLessonStage(lesson) {
    if (root.dataset.mcrKind === "quiz") return;
    if (examPrep && !lesson.video) {
      // Exam-prep courses have no videos yet: a placeholder, with a way to the lesson's exams.
      const quizButton = $("[data-mcr-goto-quiz-soon]");
      if (quizButton) quizButton.hidden = !lesson.quizzes;
      showStage("soon");
    } else if (canWatch(lesson)) {
      poster.src = `https://i.ytimg.com/vi/${lesson.video}/hqdefault.jpg`;
      showStage("poster");
    } else if (licensed) {
      const quizButton = $("[data-mcr-goto-quiz-novideo]");
      if (quizButton) quizButton.hidden = !lesson.quiz;
      showStage("novideo");
    } else {
      // lesson.quiz: the lesson has a quiz the visitor may take (free to try), even when its video is locked.
      showPaywall(
        lesson.access === "trial" ? "Video buổi này dành cho học viên đã đăng ký" : "Buổi này dành cho học viên đã đăng ký",
        lesson.quiz ? "Bài tập của buổi này vẫn làm thử miễn phí." : `Đăng ký để học trọn ${total} bài của khoá học.`,
        lesson.quiz,
      );
    }
  }
  function markCurrent(link) {
    lessons.forEach((lesson) => {
      lesson.link.classList.toggle("is-current", lesson.link === link);
      if (lesson.link === link) lesson.link.setAttribute("aria-current", "page"); else lesson.link.removeAttribute("aria-current");
    });
  }
  // Keep the current lesson visible inside the sticky outline (only the outline scrolls, not the page).
  function revealInOutline(link) {
    const outline = $(".mcr-sidebar");
    if (!outline || narrow() || outline.scrollHeight <= outline.clientHeight) return;
    const box = outline.getBoundingClientRect();
    const item = link.getBoundingClientRect();
    if (item.top < box.top + 60 || item.bottom > box.bottom - 20) outline.scrollTop += item.top - box.top - box.height / 3;
  }
  function selectLesson(number, { autoplay = false, push = true, scroll = true, open = true, trigger = null } = {}) {
    const lesson = byNumber.get(number);
    if (!lesson) { showIntro({ push }); return; }
    const mock = examPrep && isMockLesson(lesson);
    if (open && mock && !activeMockSchool) {
      closeStudyModal({updateUrl:false, focus:false});
      openSchoolChooser(true);
      return;
    }
    stopPlayer();
    current = lesson;
    if (open && examPrep) selectOutlineMode(mock ? "mock" : "regular", { expand: true });
    if (open && mock) quizLists.get(number)?.(activeMockSchool);
    if (open) openStudyModal(trigger);
    markCurrent(lesson.link);
    if (!mock) {
      for (let group = lesson.link.closest("details"); group; group = group.parentElement.closest("details")) group.open = true;
      revealInOutline(lesson.link);
    }
    lessonView.hidden = false;

    // Keep the active lesson available to screen readers without repeating its heading visually.
    $("[data-mcr-heading]").textContent = lesson.title;
    const modalTitle = $("[data-mcr-study-title]"); if (modalTitle) modalTitle.textContent = lesson.title;
    const position = $("[data-mcr-position]"); if (position) position.textContent = `${pad(lesson.number)} / ${pad(total)}`;
    const previous = $("[data-mcr-prev]"); if (previous) previous.disabled = lesson.number <= 1;
    const next = $("[data-mcr-next]"); if (next) next.disabled = lesson.number >= total;
    $$("[data-mcr-files]").forEach((block) => { block.hidden = Number(block.dataset.mcrFiles) !== lesson.number; });
    $$("[data-mcr-quiz]").forEach((block) => { block.hidden = Number(block.dataset.mcrQuiz) !== lesson.number; });

    setLessonStage(lesson);
    // classroom-quiz.js listens to switch the "Bài tập" tab to this lesson's quiz.
    root.dispatchEvent(new CustomEvent("mcr:lesson", { detail: { number: lesson.number } }));
    if (autoplay && canWatch(lesson)) {
      selectTab("video");
      play(lesson);
    }
    writeStore({ last: lesson.number });
    if (push) history.pushState({ mcrLesson: lesson.number }, "", addressFor(lesson.number));
    if (scroll && open) $(".mcr-main").scrollTop = 0;
  }
  function showIntro({ push = true } = {}) {
    closeStudyModal({updateUrl:false,focus:false});
    stopPlayer();
    selectOverview("about");
    if (push) history.pushState({ mcrLesson: 0 }, "", addressFor(0));
    (overview || $("#mcr-learning"))?.scrollIntoView({ block: "start", behavior: reducedMotion ? "auto" : "smooth" });
  }
  // Result screens can return to the course information without a sidebar introduction button.
  root.addEventListener("mcr:overview", () => showIntro());
  $("[data-mcr-outline-jump]")?.addEventListener("click", (event) => {
    event.preventDefault();
    const target = narrow() ? $(".mcr-sidebar") : $("#mcr-learning");
    target?.scrollIntoView({ block: "start", behavior: reducedMotion ? "auto" : "smooth" });
  });

  function selectOutlineMode(mode, { expand = false } = {}) {
    if (!examPrep) return;
    const mock = Boolean(mockPanel) && mode === "mock";
    const choosingSchool = mock && !activeMockSchool;
    root.dataset.mcrOutlineMode = mock ? "mock" : "regular";
    $("[data-mcr-lesson-exams]")?.setAttribute("aria-pressed", String(!mock));
    $("[data-mcr-mock-exam]")?.setAttribute("aria-pressed", String(mock));
    outline.hidden = choosingSchool;
    if (mockPanel) mockPanel.hidden = !mock;
    if (outlinePending) outlinePending.hidden = mock || lessons.some(lesson => !isMockLesson(lesson));
    if (mock) {
      schoolChooser.hidden = !choosingSchool;
      mockPeriods.hidden = choosingSchool;
      mockSchoolTitle.textContent = schoolName(activeMockSchool);
    }
    if (choosingSchool) return;

    lessons.forEach(lesson => {
      const show = mock ? isMockLesson(lesson) && lesson.quizzes > 0 : !isMockLesson(lesson);
      lesson.link.closest(".mcr-lesson-row").hidden = !show;
    });
    outline.querySelectorAll(".mcr-chapter").forEach(chapter => {
      chapter.hidden = !chapter.querySelector(".mcr-lesson-row:not([hidden])");
      if (expand && !chapter.hidden) chapter.open = true;
    });
    outline.querySelectorAll(".mcr-unit").forEach(unit => {
      unit.hidden = !unit.querySelector(".mcr-chapter:not([hidden])");
      if (expand && !unit.hidden) unit.open = true;
    });
  }

  function openSchoolChooser(focus = false) {
    if (!mockPanel) return;
    const last = activeMockSchool || preferredSchool;
    activeMockSchool = "";
    selectOutlineMode("mock");
    syncMockSchool();
    if (focus) {
      mockPanel.scrollIntoView({ block: "start" });
      (mockSchools.get(last) || mockSchools.values().next().value)?.focus({preventScroll:true});
    }
  }

  mockSchools.forEach((button, code) => button.addEventListener("click", () => {
    activeMockSchool = code;
    rememberMockSchool(code);
    selectOutlineMode("mock", { expand: true });
    mockPanel.scrollIntoView({ block: "start" });
    mockSchoolTitle.focus({preventScroll:true});
  }));
  $("[data-mcr-change-school]")?.addEventListener("click", () => openSchoolChooser(true));
  $("[data-mcr-lesson-exams]")?.addEventListener("click", () => selectOutlineMode("regular", { expand: true }));
  $("[data-mcr-mock-exam]")?.addEventListener("click", () => openSchoolChooser());

  $$("[data-mcr-open-lesson]").forEach(button => button.addEventListener("click", () => {
    const panel = button.dataset.mcrOpenTab;
    if (!["video", "quiz"].includes(panel)) return;
    selectTab(panel);
    selectLesson(Number(button.dataset.mcrOpenLesson), {trigger:button,autoplay:panel === "video"});
  }));
  $$("[data-mcr-start]").forEach((button) => button.addEventListener("click", (event) => {
    event.preventDefault();
    selectLesson(Number(button.dataset.mcrStart), { autoplay: !examPrep });
    if (examPrep) selectTab("quiz");
  }));
  $("[data-mcr-play-lesson]")?.addEventListener("click", () => { if (current) play(current); });
  $("[data-mcr-prev]")?.addEventListener("click", () => current && selectLesson(current.number - 1));
  $("[data-mcr-next]")?.addEventListener("click", () => current && selectLesson(current.number + 1));
  window.addEventListener("popstate", () => {
    const params = new URLSearchParams(location.search);
    const number = Number(params.get("bai"));
    selectTab(examPrep || params.get("tab") === "quiz" ? "quiz" : "video");
    if (byNumber.has(number)) {
      if (examPrep && isMockLesson(byNumber.get(number))) readMockSchoolFromAddress(params);
      selectLesson(number, { push: false });
    } else closeStudyModal({updateUrl:false});
  });

  function readMockSchoolFromAddress(params) {
    const code = params.get("truong");
    activeMockSchool = mockSchools.has(code) ? code : "";
  }

  // Intro video and student feedback videos play in place.
  $$("[data-mcr-embed]").forEach((button) => button.addEventListener("click", () => {
    const frame = document.createElement("iframe");
    frame.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(button.dataset.mcrEmbed)}?autoplay=1&rel=0`;
    frame.title = button.getAttribute("aria-label") || "Video MedUC";
    frame.allow = "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";
    frame.allowFullscreen = true;
    button.replaceWith(frame);
  }));

  // Exam library: apply the chosen school before paginating the period's cards.
  $$("[data-mcr-quiz-filter]").forEach((filter) => {
    const holder = filter.closest("[data-mcr-quiz]");
    const cards = [...holder.querySelectorAll(".mcr-quiz-card")];
    const count = filter.querySelector("[data-mcr-quiz-filter-count]");
    const school = filter.querySelector("[data-mcr-quiz-school]");
    const picker = filter.querySelector("[data-mcr-school-picker]");
    const examSchool = filter.querySelector("[data-mcr-exam-school]");
    const noSchoolExams = holder.querySelector("[data-mcr-no-school-exams]");
    const pagination = holder.querySelector("[data-mcr-quiz-pagination]");
    const schools = [...new Set(cards.map(card => card.dataset.quizSchool).filter(Boolean))];
    if (school) {
      schools.forEach(name => {
        const option = document.createElement("option");
        option.value = name;
        option.textContent = name;
        school.append(option);
      });
    }
    if (picker) picker.hidden = schools.length === 0;
    const schoolFinal = holder.dataset.mcrExamType === "final" && schools.length > 0;
    let chosen = "";
    let page = 1;
    const pageSize = 10;
    function renderExams() {
      const filtered = cards.filter(card => schoolFinal
        ? Boolean(chosen) && card.dataset.quizSchoolCode === chosen
        : !school?.value || card.dataset.quizSchool === school.value);
      const eligible = new Set(filtered);
      const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
      page = Math.max(1, Math.min(page, pages));
      cards.forEach(card => {
        card.hidden = true;
        card.toggleAttribute("data-quiz-excluded", !eligible.has(card));
      });
      if (holder.dataset.mcrExamType) filtered.forEach((card, index) => {
        const number = card.querySelector("[data-mcr-quiz-number]");
        if (number) number.textContent = filtered.length > 1 ? ` ${index + 1}/${filtered.length}` : "";
      });
      filtered.slice((page - 1) * pageSize, page * pageSize).forEach(card => { card.hidden = false; });
      if (examSchool) examSchool.textContent = schoolName(chosen);
      if (noSchoolExams) noSchoolExams.hidden = filtered.length > 0;
      if (count) count.textContent = pages > 1
        ? `${(page - 1) * pageSize + 1}–${Math.min(page * pageSize, filtered.length)} / ${filtered.length} đề`
        : `${filtered.length} đề`;
      if (!pagination) return;
      pagination.replaceChildren();
      pagination.hidden = pages <= 1;
      const addPage = (label, number, disabled = false) => {
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = label;
        button.disabled = disabled;
        button.setAttribute("aria-label", number < page ? `Trang trước: ${number}` : `Trang tiếp: ${number}`);
        button.addEventListener("click", () => {
          page = number;
          renderExams();
          filter.scrollIntoView({block:"start", behavior: reducedMotion ? "auto" : "smooth"});
          pagination.querySelector(number === pages ? "button:first-child" : "button:last-child")?.focus({preventScroll:true});
        });
        pagination.append(button);
      };
      addPage("← Trước", page - 1, page === 1);
      const status = document.createElement("span");
      status.textContent = `Trang ${page} / ${pages}`;
      pagination.append(status);
      addPage("Sau →", page + 1, page === pages);
    }
    if (holder.dataset.mcrExamType) quizLists.set(Number(holder.dataset.mcrQuiz), code => {
      chosen = code;
      page = 1;
      renderExams();
    });
    school?.addEventListener("change", () => { page = 1; renderExams(); });
    renderExams();
  });

  // The old FAQ, questions and written reviews no longer belong on the course detail page.
  ["6a5tyhf", "zdi3rma", "5y31vx8"].forEach((id) => document.querySelector(`[nh-block="${id}"]`)?.remove());

  // Keep the page's related courses in their designated section.
  $$("[data-mcr-slot]").forEach((slot) => {
    const block = document.querySelector(`[nh-block="${slot.dataset.mcrSlot}"]`);
    if (block && !root.contains(block)) slot.append(block);
  });
  // Their headings are often typed in capitals ("ĐẶT CÂU HỎI"); they read as sentences here.
  $$(".mcr-slot .title-section-2 span, .mcr-slot .mfq-title").forEach((heading) => {
    const words = heading.textContent.trim();
    if (words && words === words.toLocaleUpperCase("vi") && words !== words.toLocaleLowerCase("vi")) {
      const lower = words.toLocaleLowerCase("vi");
      heading.textContent = lower.charAt(0).toLocaleUpperCase("vi") + lower.slice(1);
    }
  });
  // Course overview tabs are independent of the lesson tabs below.
  const overviewTabs = $$("[data-mcr-overview-tab]");
  function selectOverview(name, focus = false) {
    overviewTabs.forEach((tab) => {
      const active = tab.dataset.mcrOverviewTab === name;
      tab.setAttribute("aria-selected", String(active));
      tab.tabIndex = active ? 0 : -1;
      if (active && focus) tab.focus();
    });
    $$("[data-mcr-overview-panel]").forEach((panel) => { panel.hidden = panel.dataset.mcrOverviewPanel !== name; });
  }
  overviewTabs.forEach((tab, index) => {
    tab.addEventListener("click", () => selectOverview(tab.dataset.mcrOverviewTab));
    tab.addEventListener("keydown", (event) => {
      let next = index;
      if (event.key === "ArrowRight") next = (index + 1) % overviewTabs.length;
      else if (event.key === "ArrowLeft") next = (index - 1 + overviewTabs.length) % overviewTabs.length;
      else if (event.key === "Home") next = 0;
      else if (event.key === "End") next = overviewTabs.length - 1;
      else return;
      event.preventDefault();
      selectOverview(overviewTabs[next].dataset.mcrOverviewTab, true);
    });
  });
  const description = $("[data-mcr-description-full]");
  const preview = $("[data-mcr-description-preview]");
  const more = $("[data-mcr-description-toggle]");
  if (description && preview && more) {
    const clean = (text) => text.replace(/\s+/g, " ").trim();
    const paragraph = [...description.querySelectorAll("p")].find((p) => clean(p.textContent).length > 80);
    const excerpt = document.createElement("div");
    if (paragraph) excerpt.append(paragraph.cloneNode(true));
    else excerpt.append(...[...description.childNodes].map((node) => node.cloneNode(true)));
    // Keep the saved text formatting without duplicating media or element identities.
    excerpt.querySelectorAll("script,style,iframe,img,video,audio,object,embed").forEach((node) => node.remove());
    excerpt.querySelectorAll("[id]").forEach((node) => node.removeAttribute("id"));
    const walker = document.createTreeWalker(excerpt, NodeFilter.SHOW_TEXT);
    let length = 0;
    let node;
    while ((node = walker.nextNode())) {
      if (length + node.textContent.length > 480) {
        const rest = document.createRange();
        rest.setStart(node, 480 - length);
        rest.setEnd(excerpt, excerpt.childNodes.length);
        rest.deleteContents();
        node.textContent = `${node.textContent.replace(/\s+\S*$/, "").trimEnd()}…`;
        break;
      }
      length += node.textContent.length;
    }
    preview.replaceChildren(...excerpt.childNodes);
    more.hidden = clean(description.textContent) === clean(preview.textContent) && !description.querySelector("img,table,ul,ol");
    more.addEventListener("click", () => {
      const expanded = more.getAttribute("aria-expanded") !== "true";
      more.setAttribute("aria-expanded", String(expanded));
      description.hidden = !expanded;
      preview.hidden = expanded;
      more.textContent = expanded ? "Thu gọn ↑" : "Xem thêm ↓";
      if (!expanded) $(".mcr-overview-tabs").scrollIntoView({ block: "start", behavior: reducedMotion ? "auto" : "smooth" });
    });
  }

  renderProgress();
  selectOutlineMode("regular");
  const params = new URLSearchParams(location.search);
  selectTab(examPrep || params.get("tab") === "quiz" ? "quiz" : "video");
  const initial = Number(params.get("bai"));
  if (examPrep && isMockLesson(byNumber.get(initial))) readMockSchoolFromAddress(params);
  const defaultLesson = byNumber.get(readStore().last) || lessons.find((lesson) => canWatch(lesson) || lesson.quiz) || lessons[0];
  const selected = byNumber.has(initial) ? initial : defaultLesson?.number;
  if (selected) {
    selectLesson(selected, { push: false, scroll: false, open:byNumber.has(initial) });
    if (!byNumber.has(initial)) lessonView.hidden = true;
  }
})();
