/**
 * ============================================================================
 * NARRRFS WORLD 3D — SHARED TUTORIAL LESSON MODAL TEMPLATE
 * ============================================================================
 * Canonical multi-step lesson pop-up used across ALL levels (Level 1 Fountain
 * Sanctuary, Level 3 Item/Spell Lessons, Level 5 Climb Trial, and all future
 * levels & 47 NFT Adventure Worlds).
 *
 * Visual Standard:
 * - Dark-slate gradient card (#0f172a -> #1e293b)
 * - 2px #facc15 gold border, 16px border-radius, z-index 10055
 * - Coordinates `window.narrrfsTutorialModalOpen` and pointer-lock release
 *   so first-person Pause never collides with lesson pop-ups.
 * ============================================================================
 */

const _shownLessonKeys = new Set();

export function hasShownTutorialLesson(key) {
  return _shownLessonKeys.has(String(key || ""));
}

export function markTutorialLessonShown(key) {
  const k = String(key || "").trim();
  if (k) _shownLessonKeys.add(k);
}

export function resetTutorialLessonsForTest() {
  _shownLessonKeys.clear();
}

export function createTutorialLessonController({
  id = "narrrfsTutorialLessonOverlay",
  doneLabel = "✅ Got It!",
  closeLabel = "Close",
  extraAction = null
} = {}) {
  const state = {
    open: false,
    stepIndex: 0,
    steps: [],
    overlay: null,
    onClose: null,
    actionBusy: false
  };

  function close() {
    state.open = false;
    if (typeof window !== "undefined") {
      window.narrrfsTutorialModalOpen = false;
    }
    if (state.overlay) {
      state.overlay.style.display = "none";
      state.overlay.hidden = true;
    }
    const cb = state.onClose;
    state.onClose = null;
    if (typeof cb === "function") {
      cb();
    }
  }

  function ensureOverlay() {
    if (typeof document === "undefined") return null;
    if (state.overlay && document.body.contains(state.overlay)) {
      return state.overlay;
    }

    const wrap = document.createElement("div");
    wrap.id = id;
    wrap.style.cssText = [
      "position:fixed",
      "inset:0",
      "display:flex",
      "align-items:center",
      "justify-content:center",
      "background:rgba(4,8,20,0.74)",
      "z-index:10055",
      "padding:16px"
    ].join(";");

    const card = document.createElement("div");
    card.style.cssText = [
      "width:min(520px, 100%)",
      "background:linear-gradient(160deg,#0f172a,#1e293b)",
      "border:2px solid #facc15",
      "border-radius:16px",
      "padding:22px",
      "color:#f8fafc",
      "font-family:system-ui,-apple-system,sans-serif",
      "box-shadow:0 20px 50px rgba(0,0,0,0.55)"
    ].join(";");

    const badge = document.createElement("div");
    badge.setAttribute("data-lesson-badge", "1");
    badge.style.cssText = "font-size:12px;font-weight:700;letter-spacing:.08em;color:#facc15;margin-bottom:6px;";

    const title = document.createElement("h2");
    title.setAttribute("data-lesson-title", "1");
    title.style.cssText = "margin:0 0 10px;font-size:20px;color:#fef08a;";

    const body = document.createElement("p");
    body.setAttribute("data-lesson-body", "1");
    body.style.cssText = "margin:0 0 14px;font-size:14.5px;line-height:1.55;color:#cbd5e1;";

    const status = document.createElement("p");
    status.setAttribute("data-lesson-status", "1");
    status.style.cssText = "margin:0 0 14px;font-size:13.5px;color:#7dd3fc;min-height:0;";

    const btnRow = document.createElement("div");
    btnRow.style.cssText = "display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;";

    const closeBtn = document.createElement("button");
    closeBtn.type = "button";
    closeBtn.setAttribute("data-lesson-close", "1");
    closeBtn.textContent = closeLabel;
    closeBtn.style.cssText = "padding:9px 14px;border-radius:8px;border:1px solid #475569;background:#1e293b;color:#e2e8f0;cursor:pointer;font-weight:600;";
    closeBtn.addEventListener("click", close);
    wrap.addEventListener("click", (ev) => {
      if (ev.target === wrap) close();
    });

    const nextBtn = document.createElement("button");
    nextBtn.type = "button";
    nextBtn.setAttribute("data-lesson-next", "1");
    nextBtn.style.cssText = "padding:9px 16px;border-radius:8px;border:0;background:#38bdf8;color:#082f49;cursor:pointer;font-weight:700;";
    nextBtn.addEventListener("click", () => {
      if (state.stepIndex < state.steps.length - 1) {
        state.stepIndex += 1;
        render();
      }
    });

    const doneBtn = document.createElement("button");
    doneBtn.type = "button";
    doneBtn.setAttribute("data-lesson-done", "1");
    doneBtn.textContent = doneLabel;
    doneBtn.style.cssText = "padding:9px 16px;border-radius:8px;border:0;background:#facc15;color:#111827;cursor:pointer;font-weight:800;";
    doneBtn.addEventListener("click", close);

    btnRow.append(closeBtn, nextBtn, doneBtn);

    if (extraAction && typeof extraAction.onClick === "function") {
      const actionBtn = document.createElement("button");
      actionBtn.type = "button";
      actionBtn.setAttribute("data-lesson-action", "1");
      actionBtn.textContent = extraAction.label || "✨ Action";
      actionBtn.style.cssText = "padding:9px 16px;border-radius:8px;border:0;background:#facc15;color:#111827;cursor:pointer;font-weight:800;";
      actionBtn.addEventListener("click", () => {
        if (state.actionBusy) return;
        extraAction.onClick({
          setBusy: (b) => {
            state.actionBusy = Boolean(b);
            actionBtn.disabled = state.actionBusy;
          },
          setStatus: (txt) => {
            status.textContent = txt || "";
          },
          hideAction: () => {
            actionBtn.style.display = "none";
          },
          setCloseLabel: (txt) => {
            closeBtn.textContent = txt || closeLabel;
          }
        });
      });
      btnRow.append(actionBtn);
    }

    card.append(badge, title, body, status, btnRow);
    wrap.appendChild(card);
    document.body.appendChild(wrap);
    state.overlay = wrap;
    return wrap;
  }

  function render() {
    const wrap = ensureOverlay();
    if (!wrap || !Array.isArray(state.steps) || state.steps.length === 0) return;

    const step = state.steps[state.stepIndex] || state.steps[0];
    wrap.querySelector("[data-lesson-badge]").textContent = step.badge || "";
    wrap.querySelector("[data-lesson-title]").textContent = step.title || "";
    wrap.querySelector("[data-lesson-body]").textContent = step.body || "";

    const isLast = state.stepIndex >= state.steps.length - 1;
    const nextBtn = wrap.querySelector("[data-lesson-next]");
    const doneBtn = wrap.querySelector("[data-lesson-done]");
    const actionBtn = wrap.querySelector("[data-lesson-action]");

    nextBtn.style.display = isLast ? "none" : "inline-block";
    nextBtn.textContent = `Next (${state.stepIndex + 1}/${state.steps.length}) →`;

    if (actionBtn) {
      const showExtra = isLast && (typeof extraAction?.isVisible !== "function" || extraAction.isVisible());
      actionBtn.style.display = showExtra ? "inline-block" : "none";
      doneBtn.style.display = "none";
    } else {
      doneBtn.style.display = isLast ? "inline-block" : "none";
    }

    wrap.style.display = "flex";
    wrap.hidden = false;
    state.open = true;
  }

  function open(steps, { onClose = null, initialStep = 0 } = {}) {
    state.steps = Array.isArray(steps) ? steps : [];
    state.stepIndex = Math.max(0, Math.min(initialStep, Math.max(0, state.steps.length - 1)));
    state.onClose = typeof onClose === "function" ? onClose : null;

    if (typeof window !== "undefined") {
      window.narrrfsTutorialModalOpen = true;
    }
    if (typeof document !== "undefined") {
      if (document.pointerLockElement && typeof document.exitPointerLock === "function") {
        document.exitPointerLock();
      }
      if (document.body) {
        document.body.style.cursor = "default";
      }
    }
    render();
  }

  function dispose() {
    close();
    if (state.overlay && state.overlay.parentNode) {
      state.overlay.parentNode.removeChild(state.overlay);
    }
    state.overlay = null;
  }

  return {
    open,
    close,
    dispose,
    isOpen: () => state.open,
    getOverlay: () => state.overlay
  };
}
