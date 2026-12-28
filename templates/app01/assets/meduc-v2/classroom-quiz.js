/* Quiz flow in the course classroom's "Bài tập" tab (block/product_detail/view_classroom.tpl).
   It replaces the Bootstrap modal built by assets/js/custom.js, whose close button reloaded the page:
   - lesson practice shows one question at a time and locks the first choice before revealing feedback;
   - mock exams show all questions and reveal answers only after submission;
   - both modes keep the question map, timer and saved history;
   - a signed-in student's result is saved to /quizs-answer/add with the same fields as before.
   A lesson may have several quizzes: separate History and Start actions. History contains attempts and a per-quiz wrong-answer notebook.
   A quiz's questions load from /khoa-hoc/bai-tap/{course}/{quiz} when it starts
   (QuizsAnswerController::player, which also checks the visitor may take it).
   An attempt stays in memory while the visitor moves between lessons, tabs and quizzes; nothing reloads the page. */
(() => {
  "use strict";
  const root = document.querySelector("[data-mcr]");
  const host = root && root.querySelector("[data-mcr-quiz-player]");
  if (!root || !host || host.dataset.mcqReady) return;
  host.dataset.mcqReady = "1";

  const quizzes = {}; // quiz id -> {id, name, minutes, questions}, loaded on first start
  const productId = Number(root.dataset.mcrProduct) || 0;

  let memberId = Number(root.dataset.mcrMember) || 0;
  const policy = root.querySelector("[data-mcr-policy]");
  const optionLabel = (position, value) => position < 26 ? String.fromCharCode(65 + position) : String(value);
  const pad = (number) => String(number).padStart(2, "0");
  const clock = (seconds) => `${pad(Math.floor(seconds / 60))}:${pad(seconds % 60)}`;
  const percentText = (value) => `${value.toLocaleString("vi-VN", { maximumFractionDigits: 1 })}%`;
  const reducedMotion = matchMedia("(prefers-reduced-motion: reduce)").matches;
  const inlineMobileQuery = matchMedia("(max-width: 767.98px)");
  const lessonScroll = root.querySelector('[data-mcr-study-modal] .mcr-main');
  // Question texts usually start with their own "Câu 3." — the player already shows the number.
  const dropNumber = (html) => html.replace(/^(\s*<p>)?\s*Câu\s*\d+\s*[.:)]\s*/i, "$1");

  const attempts = new Map(); // quiz id -> attempt
  let active = null;
  let lessonNumber = 0;
  let view = "list"; // list -> history of one quiz -> player/review
  let selected = null;
  let historyRequest = 0;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }
  function button(className, text) {
    const node = el("button", className, text);
    node.type = "button";
    return node;
  }

  const isPractice = attempt => attempt.quiz.mode === "practice";
  const isReference = attempt => attempt.quiz.mode === "reference";

  function displayQuiz(quiz) {
    if (!quiz.attempt_layout) return quiz;
    const questions = quiz.attempt_layout.questions.map(({ index, options: order }) => {
      const question = quiz.questions[index];
      const byValue = new Map(question.options.map(option => [option[0], option]));
      const options = order.map(value => byValue.get(value));
      const parts = question.explanation_parts;
      let explanation = parts;
      if (parts) {
        const byOption = new Map(parts.options.map(part => [part.value, part]));
        explanation = { ...parts, options: order.map((value, position) => ({ ...byOption.get(value), key: optionLabel(position, value) })) };
      }
      return { ...question, originalIndex: index, options, explanation_parts: explanation };
    });
    return { ...quiz, questions };
  }

  // Attempts
  function newAttempt(quiz, lesson) {
    return {
      quiz: displayQuiz(quiz),
      lesson,
      answers: new Map(), // question index -> chosen value
      index: 0,
      state: "doing", // doing | done | review
      started: Date.now(),
      deadline: quiz.minutes > 0 ? Date.now() + quiz.minutes * 60000 : 0,
      spent: 0,
      timeUp: false,
      confirming: false,
      saved: "",
    };
  }
  function correctCount(attempt) {
    if (attempt.record) return attempt.record.correct;
    return attempt.quiz.questions.filter((question, index) => attempt.answers.get(index) === question.answer).length;
  }

  // Timer: one interval for whichever attempt is running, even while it is out of sight.
  setInterval(() => {
    attempts.forEach((attempt) => {
      if (attempt.state !== "doing") return;
      if (attempt.deadline && Date.now() >= attempt.deadline) {
        attempt.timeUp = true;
        submit(attempt);
      } else if (attempt === active && !host.hidden) {
        renderTimer();
      }
    });
    updateStartButtons();
  }, 1000);

  // Use the selected school's set for both the exam number and the total.
  const lessonCards = (number) => [...root.querySelectorAll(`[data-mcr-quiz="${number}"] .mcr-quiz-card:not([data-quiz-excluded])`)];

  // Layout of the player
  const bar = el("div", "mcq-bar");
  const back = button("mcq-back", "← Danh sách đề");
  back.addEventListener("click", showList);
  const barTitle = el("div", "mcq-bar-title");
  const kicker = el("span", "mcq-kicker");
  const name = el("strong", "mcq-name");
  barTitle.append(kicker, name);
  const barMeta = el("div", "mcq-bar-meta");
  const progress = el("span", "mcq-progress");
  const timer = el("span", "mcq-timer");
  timer.setAttribute("role", "timer");
  const submitButton = button("mcr-btn mcr-btn--primary mcq-submit", "Nộp bài");
  const resultButton = button("mcr-btn mcr-btn--ghost mcq-to-result", "Xem kết quả");
  const submitActions = el("div", "mcq-submit-actions");
  submitActions.append(submitButton, resultButton);
  barMeta.append(progress, timer, submitActions);
  bar.append(back, barTitle, barMeta);
  const confirmBox = el("div", "mcq-confirm");
  confirmBox.setAttribute("role", "alert");
  const workspace = el("div", "mcq-workspace");
  const stage = el("div", "mcq-stage");
  stage.setAttribute("aria-label", "Nội dung bài tập");
  const mapPanel = el("aside", "mcq-map-panel");
  mapPanel.setAttribute("aria-label", "Điều hướng câu hỏi");
  const mapHead = el("div", "mcq-map-head");
  mapHead.append(el("strong", "", "Danh sách câu"));
  const expandButton = button("mcq-expand");
  expandButton.setAttribute("aria-label", "Phóng to vùng làm bài");
  expandButton.title = "Phóng to vùng làm bài";
  expandButton.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3H4a1 1 0 0 0-1 1v5m12-6h5a1 1 0 0 1 1 1v5M3 15v5a1 1 0 0 0 1 1h5m12-6v5a1 1 0 0 1-1 1h-5"/></svg>';
  submitActions.append(expandButton);
  const map = el("div", "mcq-map");
  map.setAttribute("aria-label", "Chọn câu hỏi");
  mapPanel.append(mapHead, map);
  workspace.append(stage, mapPanel);
  host.append(bar, confirmBox, workspace);

  function setExpanded(expanded) {
    host.classList.toggle("is-expanded", expanded);
    document.body.classList.toggle("mcr-quiz-expanded", expanded);
    if (expanded) {
      host.setAttribute("role", "dialog");
      host.setAttribute("aria-modal", "true");
      host.setAttribute("aria-label", "Làm bài tập");
    } else {
      host.removeAttribute("role");
      host.removeAttribute("aria-modal");
      host.removeAttribute("aria-label");
    }
    expandButton.setAttribute("aria-label", expanded ? "Thu nhỏ vùng làm bài" : "Phóng to vùng làm bài");
    expandButton.title = expanded ? "Thu nhỏ vùng làm bài" : "Phóng to vùng làm bài";
    expandButton.setAttribute("aria-pressed", String(expanded));
    requestAnimationFrame(revealCurrentMapCell);
    expandButton.innerHTML = expanded
      ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9h5a1 1 0 0 0 1-1V3m12 6h-5a1 1 0 0 1-1-1V3M3 15h5a1 1 0 0 1 1 1v5m12-6h-5a1 1 0 0 0-1 1v5"/></svg>'
      : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3H4a1 1 0 0 0-1 1v5m12-6h5a1 1 0 0 1 1 1v5M3 15v5a1 1 0 0 0 1 1h5m12-6v5a1 1 0 0 1-1 1h-5"/></svg>';
  }
  expandButton.addEventListener("click", () => setExpanded(!host.classList.contains("is-expanded")));
  document.addEventListener("keydown", (event) => {
    if (document.body.classList.contains("mcr-contribution-open")) return;
    if (event.key === "Escape" && host.classList.contains("is-expanded")) {
      event.preventDefault();
      setExpanded(false);
    }
    if (event.key === "Tab" && host.classList.contains("is-expanded")) {
      const controls = [...host.querySelectorAll('button:not([disabled]):not([hidden]), a[href]:not([hidden])')]
        .filter((control) => control.getClientRects().length);
      if (!controls.length) return;
      const first = controls[0], last = controls[controls.length - 1];
      if (event.shiftKey && (document.activeElement === first || !host.contains(document.activeElement))) {
        event.preventDefault(); last.focus();
      } else if (!event.shiftKey && (document.activeElement === last || !host.contains(document.activeElement))) {
        event.preventDefault(); first.focus();
      }
    }
  });

  function renderTimer() {
    const attempt = active;
    if (!attempt) return;
    if (attempt.state !== "doing") {
      timer.textContent = `Thời gian làm: ${clock(attempt.spent)}`;
      timer.classList.remove("is-low");
      return;
    }
    if (attempt.deadline) {
      const left = Math.max(0, Math.ceil((attempt.deadline - Date.now()) / 1000));
      timer.textContent = `${inlineMobileQuery.matches ? "" : "Còn "}${clock(left)}`;
      timer.classList.toggle("is-low", left <= 60);
    } else {
      timer.textContent = clock(Math.floor((Date.now() - attempt.started) / 1000));
    }
  }

  function renderConfirm(attempt) {
    confirmBox.replaceChildren();
    confirmBox.hidden = !attempt.confirming;
    if (attempt.confirming) {
      const left = attempt.quiz.questions.length - attempt.answers.size;
      const sendAnyway = button("mcr-btn mcr-btn--primary", "Nộp luôn");
      const keepGoing = button("mcr-btn mcr-btn--ghost", "Làm tiếp");
      sendAnyway.addEventListener("click", () => submit(attempt));
      keepGoing.addEventListener("click", () => { attempt.confirming = false; renderConfirm(attempt); });
      confirmBox.append(el("p", "", `Còn ${left} câu chưa làm. Câu bỏ trống được tính là sai.`), sendAnyway, keepGoing);
    }
  }

  function render() {
    const attempt = active;
    if (!attempt || view !== "player") return;
    const total = attempt.quiz.questions.length;
    const cards = lessonCards(attempt.lesson.number);
    const count = cards.length;
    const place = cards.findIndex(card => card.querySelector(`[data-mcr-quiz-start="${attempt.quiz.id}"]`));
    const label = isReference(attempt) ? "Đề thực hành · Xem đáp án" : isPractice(attempt) ? "Phần" : "Đề thi thử";
    kicker.textContent = count > 1 && place >= 0 ? `${label} ${place + 1}/${count} · Buổi ${attempt.lesson.number}` : `${label} · Buổi ${attempt.lesson.number}`;
    submitButton.textContent = "Nộp bài";
    back.hidden = false;
    back.textContent = "← Danh sách đề";
    barMeta.hidden = false;
    progress.hidden = isReference(attempt);
    timer.hidden = isReference(attempt);
    name.textContent = attempt.quiz.name;
    progress.textContent = attempt.state === "doing" ? `Đã làm ${attempt.answers.size}/${total}` : `${correctCount(attempt)}/${total} câu đúng`;
    submitButton.hidden = attempt.state !== "doing";
    resultButton.hidden = attempt.state !== "review" || isReference(attempt);
    renderTimer();
    renderConfirm(attempt);

    if (attempt.state === "done") renderResult(attempt); else renderQuestions(attempt);
    renderMap(attempt);
    stage.scrollTop = 0;
    if (attempt.state === "doing" && attempt.index > 0) jumpToQuestion(attempt, attempt.index, false);
  }

  function buildQuestion(attempt, index, inline = false) {
    const questions = attempt.quiz.questions;
    const question = questions[index];
    const chosen = attempt.answers.get(index);
    const instant = isPractice(attempt) && attempt.state === "doing" && chosen !== undefined;
    const reviewing = attempt.state !== "doing" || instant;
    const wrap = el("div", `mcq-question${inline && reviewing ? " mcq-review-question" : ""}`);
    wrap.dataset.mcqQuestion = String(index);
    const heading = el("div", "mcq-question-heading");
    heading.append(el("p", "mcq-count", `Câu ${index + 1} / ${questions.length}`));
    const metadata = el("div", "mcq-question-metadata");
    [["difficulty_level", "Mức độ"], ["question_category", "Loại câu hỏi"]].forEach(([field, title]) => {
      const label = question.metadata_labels?.[field];
      if (!label) return;
      const badge = el("span", `mcq-question-badge mcq-question-badge--${field}`, label);
      badge.title = `${title}: ${label}`;
      badge.setAttribute("aria-label", badge.title);
      metadata.append(badge);
    });
    if (metadata.childElementCount) heading.append(metadata);
    wrap.append(heading);
    const text = el("div", "mcq-text");
    text.innerHTML = dropNumber(question.question);
    wrap.append(text);
    if (question.note) {
      const extra = el("div", "mcq-note");
      extra.innerHTML = question.note;
      wrap.append(extra);
    }

    const options = el("div", "mcq-options");
    options.setAttribute("role", "radiogroup");
    options.setAttribute("aria-label", "Chọn đáp án");
    question.options.forEach(([value, html], position) => {
      const option = button("mcq-option");
      option.setAttribute("role", "radio");
      option.setAttribute("aria-checked", String(chosen === value));
      option.classList.toggle("is-selected", chosen === value);
      if (reviewing) {
        option.disabled = true;
        if (question.answer > 0 && value === question.answer) option.classList.add("is-correct");
        else if (question.answer > 0 && chosen === value) option.classList.add("is-wrong");
      }
      const letter = el("span", "mcq-letter", optionLabel(position, value));
      const body = el("span", "mcq-option-text");
      body.innerHTML = html;
      option.append(letter, body);
      if (!reviewing) option.addEventListener("click", () => choose(attempt, index, value));
      options.append(option);
    });
    wrap.append(options);

    if (instant) {
      const known = question.answer > 0;
      const correct = known && chosen === question.answer;
      const position = question.options.findIndex(([value]) => value === question.answer);
      const message = !known ? "Câu này chưa có đáp án để đối chiếu." : correct ? "Chính xác!" : `Chưa đúng. Đáp án đúng: ${position < 0 ? question.answer : optionLabel(position, question.answer)}.`;
      const feedback = el("p", `mcq-practice-feedback ${!known ? "is-unknown" : correct ? "is-correct" : "is-wrong"}`, message);
      feedback.setAttribute("role", "status");
      feedback.setAttribute("tabindex", "-1");
      wrap.append(feedback);
    }

    if (reviewing) {
      if (chosen === undefined && !question.read_only) wrap.append(el("p", "mcq-skipped", attempt.incompleteHistory ? "Bài nộp cũ không lưu được lựa chọn của câu này; bạn vẫn có thể xem đáp án và lời giải." : "Bạn chưa trả lời câu này."));
      const parts = question.explanation_parts;
      if ((parts && parts.options && parts.options.length) || question.explain || question.answer_text) {
        const explain = el("div", "mcq-explain");
        explain.append(el("p", "mcq-explain-title", question.read_only ? "Đáp án và giải thích" : "Lời giải"));
        const body = el("div", "mcq-explain-body");
        if (parts && parts.options && parts.options.length) {
          if (parts.concept) {
            body.append(el("h3", "mcq-explain-heading", "Khái niệm"));
            const concept = el("div", "mcq-explain-concept mcq-markdown");
            if (parts.concept_html) concept.innerHTML = parts.concept_html; else concept.textContent = parts.concept;
            body.append(concept);
          }
          body.append(el("h3", "mcq-explain-heading", "Giải thích từng lựa chọn"));
          const list = el("div", "mcq-explain-options");
          parts.options.forEach((part) => {
            const row = el("div", `mcq-explain-option ${part.correct ? "is-correct" : "is-wrong"}`);
            row.append(el("span", "mcq-explain-option-key", `${part.key}.`));
            const detail = el("div", "mcq-explain-option-detail mcq-markdown");
            if (part.reason_html) detail.innerHTML = part.reason_html; else detail.textContent = part.reason;
            const verdict = el("strong", "mcq-explain-verdict", part.correct ? "Đúng vì " : "Sai vì ");
            const first = detail.firstElementChild;
            if (first && first.tagName === "P") first.prepend(verdict); else detail.prepend(verdict);
            row.append(detail);
            list.append(row);
          });
          body.append(list);
        } else {
          const legacy = el("div", "mcq-explain-legacy mcq-markdown");
          legacy.innerHTML = question.explain || question.answer_text;
          body.append(legacy);
        }
        explain.append(body);
        wrap.append(explain);
      }
    }

    const originalIndex = question.originalIndex ?? index;
    if (attempt.state !== "doing" && !isReference(attempt) && window.MeducQuizConfidence) {
      wrap.append(window.MeducQuizConfidence.create({ attempt, productId, index: originalIndex, displayIndex: index, question }));
    }

    const nav = el("div", "mcq-nav");
    if (reviewing) {
      const contribute = button("mcq-contribute-question", "Góp ý câu này ↗");
      contribute.addEventListener("click", () => {
        const detail = { quizId: attempt.quiz.id, questionNumber: index + 1, type: "answer" };
        if (attempt.quiz.attempt_layout) {
          detail.shuffledQuestion = {
            originalNumber: originalIndex + 1,
            key: question.key,
            options: question.options.map(([value], position) => [optionLabel(position, value), optionLabel(value - 1, value)]),
          };
        }
        root.dispatchEvent(new CustomEvent("mcr:contribute", { detail }));
      });
      nav.append(contribute);
    }
    if (nav.childElementCount) wrap.append(nav);
    return wrap;
  }

  function renderQuestions(attempt) {
    const list = el("div", "mcq-question-list");
    if (isPractice(attempt) && attempt.state === "doing") {
      list.append(el("p", "mcq-practice-hint", "Luyện từng câu · Chọn đáp án để xem lời giải ngay."));
      list.append(buildQuestion(attempt, attempt.index));
      const navigation = el("div", "mcq-practice-nav");
      const previous = button("mcr-btn mcr-btn--ghost", "← Câu trước");
      previous.disabled = attempt.index === 0;
      previous.addEventListener("click", () => jumpToQuestion(attempt, attempt.index - 1));
      const last = attempt.index === attempt.quiz.questions.length - 1;
      const next = button("mcr-btn mcr-btn--primary", last ? "Nộp bài" : "Câu tiếp theo →");
      next.disabled = !attempt.answers.has(attempt.index);
      next.addEventListener("click", () => last ? askSubmit(attempt) : jumpToQuestion(attempt, attempt.index + 1));
      navigation.append(previous, next);
      list.append(navigation);
    } else {
      attempt.quiz.questions.forEach((question, index) => list.append(buildQuestion(attempt, index, true)));
    }
    stage.replaceChildren(list);
    mapPanel.hidden = false;
  }

  function renderMap(attempt) {
    map.replaceChildren();
    mapPanel.hidden = false;
    attempt.quiz.questions.forEach((question, index) => {
      const cell = button("mcq-cell", String(index + 1));
      const chosen = attempt.answers.get(index);
      if (!isReference(attempt) && (attempt.state !== "doing" || (isPractice(attempt) && chosen !== undefined))) {
        cell.classList.add(chosen === undefined ? (attempt.incompleteHistory ? "is-unknown" : "is-skipped") : question.answer <= 0 ? "is-unknown" : chosen === question.answer ? "is-correct" : "is-wrong");
      } else if (chosen !== undefined) {
        cell.classList.add("is-answered");
      }
      if (index === attempt.index) {
        cell.classList.add("is-current");
        cell.setAttribute("aria-current", "true");
      }
      cell.setAttribute("aria-label", `Câu ${index + 1}`);
      cell.addEventListener("click", () => jumpToQuestion(attempt, index));
      map.append(cell);
    });
    requestAnimationFrame(revealCurrentMapCell);
  }

  function renderResult(attempt) {
    const total = attempt.quiz.questions.length;
    const correct = correctCount(attempt);
    const skipped = total - attempt.answers.size;
    const ratio = total ? (correct / total) * 100 : 0;
    const box = el("div", "mcq-result");
    box.append(el("p", "mcq-result-kicker", attempt.timeUp ? "Hết giờ · Bài đã được nộp" : "Kết quả bài làm"));
    const score = el("p", "mcq-score");
    score.append(el("strong", "", String(correct)), el("span", "", ` / ${total} câu đúng`));
    box.append(score);
    const meter = el("div", "mcq-meter");
    meter.setAttribute("aria-hidden", "true");
    const fill = el("span");
    fill.style.width = `${ratio}%`;
    meter.append(fill);
    box.append(meter);
    const stats = el("dl", "mcq-stats");
    [["Tỉ lệ đúng", percentText(ratio)], ["Câu sai", String(total - correct - skipped)], ["Bỏ trống", String(skipped)], ["Thời gian", clock(attempt.spent)]].forEach(([term, value]) => {
      const row = el("div");
      row.append(el("dt", "", term), el("dd", "", value));
      stats.append(row);
    });
    box.append(stats);

    const saved = el("p", "mcq-saved");
    if (memberId) {
      saved.textContent = attempt.saved || "Đang lưu kết quả…";
    } else {
      saved.append("Kết quả chưa được lưu. ");
      const login = el("a", "", "Đăng nhập");
      login.href = "javascript:;";
      login.setAttribute("data-bs-toggle", "modal");
      login.setAttribute("data-bs-target", "#login-modal");
      saved.append(login, " để lưu vào lịch sử làm bài.");
    }
    box.append(saved);

    if (root.dataset.mcrLicensed !== "1") {
      const priceSource = root.querySelector(".mcr-intro-side .mcr-price");
      if (priceSource) {
        const offer = el("div", "mcq-result-offer");
        offer.append(el("p", "mcq-result-offer-label", "Học trọn khóa học"), priceSource.cloneNode(true));
        box.append(offer);
      }
    }

    const postActions = el("div", "mcq-post-actions");
    const quizCourse = root.dataset.mcrKind === "quiz";
    const trialComplete = total === 30 && attempt.answers.size === 30;
    if (root.dataset.mcrLicensed === "1") {
      const course = button("mcr-btn mcr-btn--primary", "Về khóa học");
      course.addEventListener("click", () => { setExpanded(false); root.dispatchEvent(new CustomEvent("mcr:overview")); });
      postActions.append(course);
    } else if (!quizCourse || trialComplete) {
      const buySource = quizCourse ? root.querySelector("[data-mcr-quiz-purchase]")?.content.firstElementChild : root.querySelector(".mcr-intro-side .mcr-btn--primary");
      if (buySource) {
        const buy = buySource.cloneNode(true);
        buy.classList.remove("mcr-btn--block");
        if (!quizCourse) buy.textContent = "Đăng ký khóa học";
        buy.addEventListener("click", () => setExpanded(false));
        postActions.append(buy);
      }
    }
    const contribute = button("mcr-btn mcr-btn--ghost", "Góp ý bài này");
    contribute.addEventListener("click", () => root.dispatchEvent(new CustomEvent("mcr:contribute", {
      detail: { quizId: attempt.quiz.id, type: "general" }
    })));
    postActions.append(contribute);
    box.append(postActions);

    const review = el("section", "mcq-result-review");
    review.append(el("h3", "mcq-result-review-title", `Xem lại ${total} câu hỏi và lời giải`));
    attempt.quiz.questions.forEach((question, index) => review.append(buildQuestion(attempt, index, true)));
    box.append(review);

    const actions = el("div", "mcq-actions");
    const retry = button("mcr-btn mcr-btn--ghost", "Làm lại");
    retry.addEventListener("click", () => {setExpanded(false);beginSelected(retry,false,selected,true);});
    actions.append(retry);
    const history = button("mcr-btn mcr-btn--ghost", "Lịch sử bài tập");
    history.addEventListener("click", () => selected && openHistory(selected));
    const list = button("mcr-btn mcr-btn--ghost", "Danh sách đề");
    list.addEventListener("click", showList);
    actions.append(history, list);
    box.append(actions);
    stage.replaceChildren(box);
  }
  function showList() {
    historyRequest++;
    view = "list";
    active = null;
    selected = null;
    sync();
    updateStartButtons();
  }

  function historyRows() {
    const rows = [...(selected.history || [])];
    const local = attempts.get(selected.id);
    if (local && local.state !== "doing" && !rows.some((row) => row.id === local.savedRecordId)) {
      rows.unshift({
        id: 0, localAttempt: local, created: Math.floor(Date.now() / 1000),
        total: local.quiz.questions.length, correct: correctCount(local), seconds: local.spent,
      });
    }
    return rows;
  }

  // Both the notebook and a saved review resolve answers within this quiz only. Legacy duplicate codes
  // without a question index remain unknown rather than being assigned to a different question.
  function attemptFromRecord(record, quiz, lesson) {
    if (record.localAttempt) return { ...record.localAttempt, answers: new Map(record.localAttempt.answers), state: "review" };
    const attempt = newAttempt(quiz, lesson);
    attempt.record = record;
    attempt.spent = record.seconds;
    attempt.saved = "Đây là bài làm đã lưu trong lịch sử của bạn.";
    attempt.state = "review";
    const byIndex = new Map();
    const byCode = new Map();
    attempt.quiz.questions.forEach((question, index) => {
      byIndex.set(question.originalIndex ?? index, index);
      const matches = byCode.get(question.code) || [];
      matches.push(index);
      byCode.set(question.code, matches);
    });
    (record.answers || []).forEach((answer) => {
      const matches = byCode.get(answer.code) || [];
      const indexed = answer.index !== undefined ? byIndex.get(Number(answer.index)) : undefined;
      const position = indexed ?? (!quiz.attempt_layout && matches.length === 1 ? matches[0] : undefined);
      const value = Number(answer.answer);
      if (position !== undefined && attempt.quiz.questions[position].options.some(([option]) => option === value)) attempt.answers.set(position, value);
      else attempt.incompleteHistory = true;
    });
    return attempt;
  }

  async function loadNotebook(context, record) {
    const request = historyRequest;
    const notebook = context.notebook = { loading: true, error: "", attempt: null, indices: [] };
    try {
      const quiz = record.localAttempt?.quiz || await loadReviewQuiz(context.id, record);
      if (request !== historyRequest || selected !== context || view !== "history") return;
      notebook.attempt = attemptFromRecord(record, quiz, context.lesson);
      notebook.attempt.quiz.questions.forEach((question, index) => {
        const chosen = notebook.attempt.answers.get(index);
        if (question.answer > 0 && chosen !== undefined && chosen !== question.answer
            && question.options.some(([value]) => value === chosen)) notebook.indices.push(index);
      });
    } catch (error) {
      notebook.error = error.message || "Chưa tải được sổ tay câu sai.";
    }
    notebook.loading = false;
    if (request === historyRequest && selected === context && view === "history" && context.historyTab === "mistakes") renderHistory();
  }

  function renderNotebook(panel, rows) {
    panel.append(el("p", "mcq-notebook-intro", "Các câu bạn chọn sai ở lần làm gần nhất của bài tập này. Câu bỏ trống không được tính là câu chọn sai."));
    if (selected.loading || selected.error || !rows.length) {
      panel.append(el("p", selected.error ? "mcq-history-error" : "mcq-history-empty", selected.loading ? "Đang tải lịch sử…"
        : selected.error || (memberId ? "Bạn chưa có bài làm để lập sổ tay câu sai." : "Đăng nhập để xem sổ tay câu sai của bạn.")));
      return;
    }
    const record = rows[0];
    if (!selected.notebook) void loadNotebook(selected, record);
    const notebook = selected.notebook;
    if (notebook.loading) {
      panel.append(el("p", "mcq-history-empty", "Đang tải sổ tay câu sai…"));
      return;
    }
    if (notebook.error) {
      const error = el("p", "mcq-history-error", notebook.error);
      error.setAttribute("role", "alert");
      panel.append(error);
      const retry = button("mcr-btn mcr-btn--ghost", "Thử lại");
      retry.addEventListener("click", () => { selected.notebook = null; renderHistory(); });
      panel.append(retry);
      return;
    }
    panel.append(el("h3", "mcq-history-heading", `${notebook.indices.length} câu cần ôn lại`));
    if (!notebook.indices.length) {
      panel.append(el("p", "mcq-history-empty", "Không có câu chọn sai trong lần làm gần nhất của bài tập này."));
      return;
    }
    const list = el("div", "mcq-notebook-list");
    notebook.indices.forEach((index) => {
      const question = notebook.attempt.quiz.questions[index];
      const item = el("details", "mcq-notebook-item");
      const summary = el("summary");
      const plain = el("div");
      plain.innerHTML = dropNumber(question.question);
      const text = plain.textContent.replace(/\s+/g, " ").trim() || "Câu hỏi có hình ảnh";
      summary.append(el("span", "mcq-notebook-number", `Câu ${index + 1}`), el("span", "mcq-notebook-question", text.length > 160 ? `${text.slice(0, 160)}…` : text));
      item.append(summary, buildQuestion(notebook.attempt, index, true));
      list.append(item);
    });
    panel.append(list);
  }

  function renderHistory() {
    if (view !== "history" || !selected) return;
    const context = selected;
    back.hidden = false;
    back.textContent = "← Danh sách đề";
    kicker.textContent = `Lịch sử bài tập · Buổi ${context.lesson.number}`;
    name.textContent = context.title;
    barMeta.hidden = true;
    confirmBox.hidden = true;
    mapPanel.hidden = true;
    const panel = el("div", "mcq-history");
    const tabs = el("div", "mcq-history-tabs");
    tabs.setAttribute("role", "tablist");
    tabs.setAttribute("aria-label", "Lịch sử và sổ tay bài tập");
    const definitions = [["history", "Lịch sử"], ["mistakes", "Sổ tay câu sai"]];
    const tabName = context.historyTab || "history";
    const panels = {};
    definitions.forEach(([key, label], index) => {
      const tab = button("mcq-history-tab", label);
      tab.id = `mcq-history-tab-${key}`;
      tab.setAttribute("role", "tab");
      tab.setAttribute("aria-controls", `mcq-history-panel-${key}`);
      tab.setAttribute("aria-selected", String(tabName === key));
      tab.tabIndex = tabName === key ? 0 : -1;
      const activate = (name) => {
        if (selected !== context) return;
        context.historyTab = name;
        renderHistory();
        stage.querySelector(`#mcq-history-tab-${name}`)?.focus({ preventScroll: true });
      };
      tab.addEventListener("click", () => activate(key));
      tab.addEventListener("keydown", (event) => {
        if (!["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === "Home" ? 0 : event.key === "End" ? definitions.length - 1 : (index + 1) % definitions.length;
        activate(definitions[next][0]);
      });
      tabs.append(tab);
      const body = el("div", "mcq-history-panel");
      body.id = `mcq-history-panel-${key}`;
      body.setAttribute("role", "tabpanel");
      body.setAttribute("aria-labelledby", tab.id);
      body.hidden = key !== tabName;
      panels[key] = body;
    });
    panel.append(tabs, panels.history, panels.mistakes);
    const rows = historyRows();
    if (tabName === "mistakes") {
      renderNotebook(panels.mistakes, rows);
    } else {
      const body = panels.history;
      body.append(el("h3", "mcq-history-heading", `Lịch sử làm bài${context.loading ? "" : ` · ${rows.length} lần`}`));
      if (context.loading || context.error || !rows.length) {
        const message = el("p", context.error ? "mcq-history-error" : "mcq-history-empty", context.loading ? "Đang tải lịch sử…" : context.error
          || (memberId ? "Bạn chưa làm bài tập này. Hãy bắt đầu lần đầu tiên." : "Đăng nhập để lưu và xem lịch sử làm bài của bạn."));
        if (context.error) message.setAttribute("role", "alert");
        body.append(message);
      } else {
        const list = el("div", "mcq-history-list");
        rows.forEach((record, index) => {
          const item = el("div", "mcq-history-item");
          const copy = el("div", "mcq-history-copy");
          copy.append(el("strong", "", `Lần ${rows.length - index}`));
          copy.append(el("span", "", record.localAttempt && !record.localAttempt.savedRecordId ? (record.localAttempt.saved || "Bài vừa làm · đang chờ lưu") : new Date(record.created * 1000).toLocaleString("vi-VN")));
          const score = el("div", "mcq-history-score");
          score.append(el("strong", "", `${record.correct}/${record.total}`));
          score.append(el("span", "", `${record.total ? Math.round(record.correct / record.total * 100) : 0}% đúng · ${clock(record.seconds)}`));
          const review = button("mcr-btn mcr-btn--ghost", "Xem lại");
          review.addEventListener("click", () => reviewHistory(record, review));
          item.append(copy, score, review);
          list.append(item);
        });
        body.append(list);
      }
    }
    stage.replaceChildren(panel);
    stage.scrollTop = 0;
  }

  async function openHistory(context) {
    const request = ++historyRequest;
    selected = context;
    context.historyTab = context.historyTab || "history";
    context.notebook = null;
    selected.loading = true;
    selected.error = "";
    view = "history";
    active = null;
    sync();
    renderHistory();
    reveal();
    try {
      const response = await fetch(`/khoa-hoc/bai-tap/${productId}/${context.id}/lich-su`, { credentials: "same-origin", headers: { Accept: "application/json" } });
      const body = await response.json().catch(() => null);
      if (!response.ok || !body || body.code !== "success" || !Array.isArray(body.data)) {
        throw new Error(withSupportCode((body && body.message) || "Chưa tải được lịch sử làm bài.", response.headers.get("X-Request-ID")));
      }
      if (request !== historyRequest || view !== "history" || selected !== context) return;
      context.history = body.data;
    } catch (error) {
      if (request !== historyRequest || view !== "history" || selected !== context) return;
      context.error = error.message || "Chưa tải được lịch sử làm bài.";
    }
    context.loading = false;
    renderHistory();
  }

  async function beginSelected(control, authorized = false, context = selected, fresh = false) {
    if (!context || selected!==context) return;
    const fromView=view;
    context.error = "";
    control.closest(".mcr-quiz-card")?.querySelector(".mcr-quiz-error")?.remove();
    const showError = (message) => {
      context.error = message;
      if (view === "history") renderHistory();
      else {
        const error = el("p", "mcr-quiz-error", message);
        error.setAttribute("role", "alert");
        control.closest(".mcr-quiz-card")?.append(error);
      }
    };
    const valid=()=>selected===context && view===fromView && lessonNumber===context.lesson.number && !root.querySelector('[data-mcr-panel="quiz"]').hidden;
    if (!authorized) {
      if (!root.mcrStudyAccess) {showError('Chưa kiểm tra được tài khoản. Vui lòng thử lại.');return;}
      return root.mcrStudyAccess.request({kind:'quiz',trigger:control,free:context.free!==false,valid,
        resume:()=>beginSelected(view==='history' ? stage.querySelector('[data-mcq-begin]') || control : control,true,context,fresh)});
    }
    control.disabled = true;
    control.textContent = "Đang tải đề…";
    try {
      const current = attempts.get(context.id);
      const resume = !fresh && current?.state === "doing";
      const quiz = resume ? current.quiz : root.dataset.mcrKind === "quiz"
        ? await fetchQuiz(context.id, { start: true }) : await loadReviewQuiz(context.id);
      if (valid()) start(quiz, context.lesson, !resume);
    } catch (error) {
      if (valid() && error.authenticationRequired) return beginSelected(control,false,context,fresh);
      if (valid()) {
        showError(error.message || "Chưa tải được đề. Bạn thử lại sau ít phút nhé.");
      }
    } finally {
      control.disabled = false;
      updateStartButtons();
    }
  }

  async function reviewHistory(record, control) {
    if (!selected) return;
    const context = selected;
    control.disabled = true;
    control.textContent = "Đang tải…";
    try {
      const quiz = record.localAttempt?.quiz || await loadReviewQuiz(context.id, record);
      if (view !== "history" || selected !== context) return;
      const attempt = attemptFromRecord(record, quiz, context.lesson);
      attempt.state = "review";
      attempt.index = 0;
      active = attempt;
      view = "player";
      sync();
      render();
      setExpanded(true);
      reveal();
      back.focus({ preventScroll: true });
    } catch (error) {
      if (view === "history" && selected === context) {
        context.error = error.message || "Chưa mở được bài làm này.";
        renderHistory();
      }
    } finally {
      control.disabled = false;
    }
  }

  // Keep the active number visible in the horizontal mobile question strip.
  // Scroll only the strip, so tracking a question never moves the page or answer column.
  function revealCurrentMapCell() {
    const cell = map.querySelector(".is-current");
    if (!cell || !map.clientWidth || map.scrollWidth <= map.clientWidth + 1) return;
    const strip = map.getBoundingClientRect();
    const item = cell.getBoundingClientRect();
    if (item.left >= strip.left + 8 && item.right <= strip.right - 8) return;
    const left = map.scrollLeft + item.left - strip.left - (map.clientWidth - item.width) / 2;
    map.scrollTo({
      left: Math.max(0, Math.min(left, map.scrollWidth - map.clientWidth)),
      behavior: reducedMotion ? "auto" : "smooth"
    });
  }
  window.addEventListener("resize", () => requestAnimationFrame(revealCurrentMapCell));

  // Actions
  function setCurrentQuestion(attempt, index) {
    attempt.index = index;
    [...map.children].forEach((cell, position) => {
      cell.classList.toggle("is-current", position === index);
      if (position === index) cell.setAttribute("aria-current", "true");
      else cell.removeAttribute("aria-current");
    });
    revealCurrentMapCell();
  }
  function choose(attempt, index, value) {
    if (attempt.state !== "doing" || (isPractice(attempt) && attempt.answers.has(index))) return;
    attempt.answers.set(index, value);
    attempt.confirming = false;
    renderConfirm(attempt);
    progress.textContent = `Đã làm ${attempt.answers.size}/${attempt.quiz.questions.length}`;
    if (isPractice(attempt)) {
      setCurrentQuestion(attempt, index);
      renderQuestions(attempt);
      renderMap(attempt);
      stage.querySelector(".mcq-practice-feedback")?.focus({preventScroll:true});
      return;
    }
    const card = stage.querySelector(`[data-mcq-question="${index}"]`);
    card?.querySelectorAll(".mcq-option").forEach((option, position) => {
      const selected = attempt.quiz.questions[index].options[position][0] === value;
      option.classList.toggle("is-selected", selected);
      option.setAttribute("aria-checked", String(selected));
    });
    map.children[index]?.classList.add("is-answered");
    setCurrentQuestion(attempt, index);
  }
  function jumpToQuestion(attempt, index, animate = true) {
    if (index < 0 || index >= attempt.quiz.questions.length) return;
    if (isPractice(attempt) && attempt.state === "doing") {
      setCurrentQuestion(attempt, index);
      renderQuestions(attempt);
      stage.scrollTop = 0;
      stage.querySelector(".mcq-practice-feedback, .mcq-option:not([disabled])")?.focus({preventScroll:true});
      return;
    }
    const card = stage.querySelector(`[data-mcq-question="${index}"]`);
    if (!card) return;
    setCurrentQuestion(attempt, index);
    const mobileInline = !host.classList.contains("is-expanded") && inlineMobileQuery.matches;
    if (mobileInline) {
      card.scrollIntoView({ block: "start", behavior: animate && !reducedMotion ? "smooth" : "auto" });
      return;
    }
    const top = card.getBoundingClientRect().top - stage.getBoundingClientRect().top + stage.scrollTop - 16;
    stage.scrollTo({ top, behavior: animate && !reducedMotion ? "smooth" : "auto" });
  }
  function trackVisibleQuestion() {
    if (view !== "player" || !active) return;
    const mobileInline = !host.classList.contains("is-expanded") && inlineMobileQuery.matches;
    const top = mobileInline
      ? (lessonScroll ? lessonScroll.getBoundingClientRect().top + Math.min(180, lessonScroll.clientHeight * 0.3) : Math.min(180, window.innerHeight * 0.3))
      : stage.getBoundingClientRect().top + Math.min(160, stage.clientHeight * 0.3);
    const cards = stage.querySelectorAll("[data-mcq-question]");
    for (const card of cards) {
      if (card.getBoundingClientRect().bottom > top) {
        const index = Number(card.dataset.mcqQuestion);
        if (index !== active.index) setCurrentQuestion(active, index);
        break;
      }
    }
  }
  let questionScrollFrame = 0;
  function scheduleQuestionTracking() {
    if (questionScrollFrame) return;
    questionScrollFrame = requestAnimationFrame(() => {
      questionScrollFrame = 0;
      trackVisibleQuestion();
    });
  }
  stage.addEventListener("scroll", scheduleQuestionTracking, { passive: true });
  window.addEventListener("scroll", () => {
    if (!host.classList.contains("is-expanded") && inlineMobileQuery.matches) scheduleQuestionTracking();
  }, { passive: true });
  lessonScroll?.addEventListener("scroll", () => {
    if (!host.classList.contains("is-expanded") && inlineMobileQuery.matches) scheduleQuestionTracking();
  }, { passive: true });
  function askSubmit(attempt) {
    if (attempt.answers.size < attempt.quiz.questions.length) {
      attempt.confirming = true;
      renderConfirm(attempt);
      confirmBox.querySelector("button")?.focus();
      return;
    }
    submit(attempt);
  }
  function submit(attempt) {
    if (attempt.state !== "doing") return;
    attempt.state = "done";
    attempt.index = 0;
    attempt.confirming = false;
    attempt.spent = Math.max(0, Math.round((Math.min(Date.now(), attempt.deadline || Date.now()) - attempt.started) / 1000));
    save(attempt);
    if (attempt === active) { render(); reveal(); }
    updateStartButtons();
  }
  function save(attempt) {
    if (!memberId) return;
    const total = attempt.quiz.questions.length;
    const correct = correctCount(attempt);
    // index: the question's place in the quiz, which the server uses to mark the answers (codes repeat in old quizzes).
    const answers = attempt.quiz.questions
      .map((question, index) => ({ index: question.originalIndex ?? index, code: question.code, answer: attempt.answers.get(index) }))
      .filter((item) => item.answer !== undefined)
      .map((item) => ({ index: item.index, code: item.code, answer: String(item.answer) }));
    const data = {
      class_room_id: Number(root.dataset.mcrClassRoom) || 0,
      member_code: root.dataset.mcrMemberCode || "",
      quiz_id: attempt.quiz.id,
      product_id: Number(root.dataset.mcrProduct) || 0,
      customer_id: memberId,
      lesson_name: attempt.lesson.title,
      lesson_code: attempt.lesson.code,
      answers: JSON.stringify(answers),
      answer_total: total,
      answer_correct: correct,
      answer_wrong: total - correct,
      answer_correct_percent: (total ? (correct / total) * 100 : 0).toFixed(2),
      total_time: attempt.spent,
    };
    if (attempt.quiz.attempt_layout) data.attempt_layout = JSON.stringify(attempt.quiz.attempt_layout);
    const done = (message, savedId = 0) => {
      attempt.saved = message;
      if (savedId) attempt.savedRecordId = savedId;
      window.MeducQuizConfidence?.recordSaved(attempt, savedId);
      if (attempt === active && attempt.state === "done" && view === "player") {
        const saved = stage.querySelector(".mcq-saved");
        if (saved) saved.textContent = message;
      }
      if (view === "history" && selected && selected.id === attempt.quiz.id) openHistory(selected);
    };
    if (window.nhMain && typeof window.nhMain.callAjax === "function") {
      window.nhMain.callAjax({ async: true, url: "/quizs-answer/add", data })
        .done((response, status, xhr) => {
          let result = response;
          if (typeof result === "string") { try { result = JSON.parse(result); } catch (error) { result = null; } }
          if (result && result.code === "success") done("Đã lưu vào lịch sử làm bài của bạn.", Number(result.data && result.data.id) || 0);
          else done(withSupportCode(
            `Chưa lưu được kết quả${result && result.message ? `: ${result.message}` : "."} Bạn vẫn xem được lời giải bên dưới.`,
            result?.request_id || xhr?.getResponseHeader("X-Request-ID"),
          ));
        })
        .fail((xhr) => done(withSupportCode("Chưa lưu được kết quả. Bạn vẫn xem được lời giải bên dưới.", xhr?.getResponseHeader("X-Request-ID"))));
    } else {
      done("Chưa lưu được kết quả. Bạn vẫn xem được lời giải bên dưới.");
    }
  }

  function start(quiz, lesson, fresh) {
    let attempt = attempts.get(quiz.id);
    if (quiz.mode === "reference") {
      attempt = newAttempt(quiz, lesson);
      attempt.state = "reference";
      attempt.deadline = 0;
    }
    else if (!attempt || fresh) {
      attempt = newAttempt(quiz, lesson);
      attempts.set(quiz.id, attempt);
    }
    active = attempt;
    selected = selected && selected.id === quiz.id ? selected : { id: quiz.id, title: quiz.name, lesson };
    view = "player";
    sync();
    render();
    setExpanded(true);
    reveal();
    stage.querySelector(".mcq-option, button")?.focus({ preventScroll: true });
  }
  // Keep the top of the player in view (the page header is sticky).
  function reveal() {
    if (host.hidden) return;
    const top = host.getBoundingClientRect().top;
    if (top < 70 || top > window.innerHeight * 0.6) host.scrollIntoView({ block: "start", behavior: reducedMotion ? "auto" : "smooth" });
  }

  // The selected quiz's history or player replaces the lesson's quiz list.
  function sync() {
    const showing = view !== "list" && selected && selected.lesson.number === lessonNumber;
    if (view !== "player" || !showing) setExpanded(false);
    host.hidden = !showing;
    if (policy) policy.hidden = !!showing;
    root.querySelectorAll("[data-mcr-quiz]").forEach((card) => {
      card.classList.toggle("is-covered", showing && Number(card.dataset.mcrQuiz) === lessonNumber);
    });
  }
  function updateStartButtons() {
    root.querySelectorAll("[data-mcr-quiz-start]").forEach((startButton) => {
      if (startButton.disabled) return;
      const attempt = attempts.get(Number(startButton.dataset.mcrQuizStart));
      startButton.textContent = startButton.closest(".mcr-quiz-card")?.dataset.quizReference === "1" ? "Xem đáp án" : attempt && attempt.state === "doing" ? "Làm tiếp" : "Làm bài";
    });
  }

  function withSupportCode(message, requestId) {
    return /^[a-f0-9]{16}$/.test(requestId || "") ? `${message} Mã hỗ trợ ${requestId}.` : message;
  }

  async function fetchQuiz(id, { start = false, savedId = 0 } = {}) {
    const query = savedId ? `?luot=${savedId}` : "";
    const headers = { Accept: "application/json" };
    if (start) {
      headers["X-CSRF-Token"] = document.documentElement.getAttribute("csrf-token") || "";
      headers["X-Requested-With"] = "XMLHttpRequest";
    }
    const response = await fetch(`/khoa-hoc/bai-tap/${productId}/${id}${query}`, {
      method: start ? "POST" : "GET", credentials: "same-origin", headers,
    });
    const body = await response.json().catch(() => null);
    if (!response.ok || !body || body.code !== "success" || !body.data) {
      const error=new Error(withSupportCode((body && body.message) || "Chưa tải được bài tập.", response.headers.get("X-Request-ID")));
      error.authenticationRequired=response.status===401;throw error;
    }
    const card = root.querySelector(`[data-mcr-quiz-start="${id}"]`)?.closest(".mcr-quiz-card");
    if (card?.dataset.quizPart) body.data.name = card.querySelector("h3").textContent.trim();
    return body.data;
  }

  async function loadReviewQuiz(id, record = null) {
    if (record?.has_layout) return fetchQuiz(id, { savedId: record.id });
    if (!quizzes[id]) quizzes[id] = await fetchQuiz(id);
    return quizzes[id];
  }
  function quizContext(control) {
    const card = control.closest(".mcr-quiz-card");
    return {
      id: Number(control.dataset.mcrQuizStart || control.dataset.mcrQuizHistory),
      free: control.dataset.mcrQuizFree === "1",
      title: card?.querySelector("h3")?.textContent?.trim() || "Bài tập",
      lesson: { number: Number(control.dataset.lesson), title: control.dataset.lessonTitle || "", code: control.dataset.lessonCode || "" },
    };
  }
  root.querySelectorAll("[data-mcr-quiz-history]").forEach((control) => control.addEventListener("click", () => {
    if (control.disabled || control.hidden) return;
    const context = quizContext(control);
    lessonNumber = context.lesson.number;
    openHistory(context);
  }));
  root.querySelectorAll("[data-mcr-quiz-start]").forEach((control) => control.addEventListener("click", () => {
    if (control.disabled || control.hidden) return;
    historyRequest++;
    selected = quizContext(control);
    lessonNumber = selected.lesson.number;
    beginSelected(control);
  }));
  submitButton.addEventListener("click", () => active && askSubmit(active));
  resultButton.addEventListener("click", () => { if (active) { active.state = "done"; render(); reveal(); } });
  root.addEventListener("mcr:lesson", (event) => {
    lessonNumber = event.detail.number;
    showList();
  });
  // Closing the lesson dialog cancels pending loads; saved in-memory attempts remain resumable.
  root.addEventListener("mcr:modal-close", showList);

  root.addEventListener('mcr:access',event => {
    const next=Number(event.detail.member_id)||0;
    if(next===memberId)return;
    memberId=next;
    attempts.clear();Object.keys(quizzes).forEach(id=>delete quizzes[id]);
    if(view==='history' && selected) openHistory(selected);
    else if(view==='player') showList();
  });

  // Keyboard: 1–5 or A–E pick an answer, ← → move between questions.
  document.addEventListener("keydown", (event) => {
    if (document.body.classList.contains("mcr-contribution-open") || !active || host.hidden || active.state === "done" || event.altKey || event.ctrlKey || event.metaKey) return;
    const target = event.target;
    if (target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName))) return;
    if (!host.contains(target) && target !== document.body) return;
    const key = event.key.toLowerCase();
    const position = "12345".indexOf(key) >= 0 ? "12345".indexOf(key) : "abcde".indexOf(key);
    if (position >= 0 && active.state === "doing") {
      const option = active.quiz.questions[active.index].options[position];
      if (option) { event.preventDefault(); choose(active, active.index, option[0]); }
    } else if (event.key === "ArrowRight") {
      event.preventDefault();
      jumpToQuestion(active, active.index + 1);
    } else if (event.key === "ArrowLeft") {
      event.preventDefault();
      jumpToQuestion(active, active.index - 1);
    }
  });

  // Leaving the page in the middle of a quiz loses it, so the browser asks first.
  window.addEventListener("beforeunload", (event) => {
    if ([...attempts.values()].some((attempt) => attempt.state === "doing")) {
      event.preventDefault();
      event.returnValue = "";
    }
  });
})();
