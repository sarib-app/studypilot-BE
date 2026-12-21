import * as pdfjsLib from './vendor/pdf.min.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = './vendor/pdf.worker.min.mjs';

const params = new URLSearchParams(window.location.search);
const src = params.get('src');

const pagesEl = document.getElementById('pages');
const toolbar = document.getElementById('toolbar');
const btnHighlight = document.getElementById('btn-highlight');
const btnExplain = document.getElementById('btn-explain');
const highlightToolbar = document.getElementById('highlight-toolbar');
const btnExplainExisting = document.getElementById('btn-explain-existing');
const btnRemoveHighlight = document.getElementById('btn-remove-highlight');

/** { id: number|null, localId: string, pageNumber: number, pageEl: HTMLElement, marks: HTMLElement[], rects, text } */
const highlights = [];
let pendingSelection = null;
let activeHighlight = null;
const pageElsByNumber = new Map();

function post(message) {
  const payload = JSON.stringify(message);
  if (window.ReactNativeWebView) {
    window.ReactNativeWebView.postMessage(payload);
  } else {
    console.log('[pdf-viewer]', message);
  }
}

function hideToolbars() {
  toolbar.classList.add('hidden');
  highlightToolbar.classList.add('hidden');
  pendingSelection = null;
  activeHighlight = null;
}

function positionToolbarAbove(el, rectClientTop, centerX) {
  // `el` is `position: fixed`, so its coordinates are viewport-relative already —
  // `rectClientTop`/`centerX` (from getBoundingClientRect/getClientRects) are too, and must
  // NOT be offset by window.scrollY (that would be document-relative, not viewport-relative).
  el.classList.remove('hidden');
  const margin = 8;
  const bottomSafeMargin = 24; // keep clear of the iOS home-indicator gesture area
  const width = el.offsetWidth;
  const height = el.offsetHeight;
  const halfWidth = width / 2;
  const minCenterX = margin + halfWidth;
  const maxCenterX = window.innerWidth - margin - halfWidth;
  const clampedCenterX = Math.min(Math.max(centerX, minCenterX), maxCenterX);
  const maxTop = window.innerHeight - bottomSafeMargin - height;
  const desiredTop = rectClientTop - height - 10;
  const top = Math.min(Math.max(margin, desiredTop), maxTop);
  el.style.top = `${top}px`;
  el.style.left = `${clampedCenterX}px`;
}

function fractionRects(clientRects, pageEl) {
  const pageRect = pageEl.getBoundingClientRect();
  const out = [];
  for (const r of clientRects) {
    if (r.width === 0 || r.height === 0) continue;
    out.push({
      x: (r.left - pageRect.left) / pageRect.width,
      y: (r.top - pageRect.top) / pageRect.height,
      width: r.width / pageRect.width,
      height: r.height / pageRect.height,
    });
  }
  return out;
}

function drawHighlightMarks(pageEl, rects) {
  const pageRect = pageEl.getBoundingClientRect();
  const marks = [];
  for (const r of rects) {
    const mark = document.createElement('div');
    mark.className = 'highlight-mark';
    mark.style.left = `${r.x * pageRect.width}px`;
    mark.style.top = `${r.y * pageRect.height}px`;
    mark.style.width = `${r.width * pageRect.width}px`;
    mark.style.height = `${r.height * pageRect.height}px`;
    pageEl.appendChild(mark);
    marks.push(mark);
  }
  return marks;
}

function attachHighlightTapHandlers(entry) {
  for (const mark of entry.marks) {
    mark.addEventListener('click', (e) => {
      e.stopPropagation();
      activeHighlight = entry;
      pendingSelection = null;
      toolbar.classList.add('hidden');
      const rect = mark.getBoundingClientRect();
      positionToolbarAbove(highlightToolbar, rect.top, rect.left + rect.width / 2);
    });
  }
}

function addHighlight({ id, localId, pageNumber, rects, text }) {
  const pageEl = pageElsByNumber.get(pageNumber);
  if (!pageEl) return;
  const marks = drawHighlightMarks(pageEl, rects);
  const entry = { id: id ?? null, localId, pageNumber, pageEl, marks, rects, text };
  highlights.push(entry);
  attachHighlightTapHandlers(entry);
  return entry;
}

function removeHighlightEntry(entry) {
  for (const mark of entry.marks) mark.remove();
  const idx = highlights.indexOf(entry);
  if (idx >= 0) highlights.splice(idx, 1);
}

// --- Selection → "Highlight" / "Explain with Pilot" floating toolbar ---

let selectionDebounce = null;
document.addEventListener('selectionchange', () => {
  clearTimeout(selectionDebounce);
  selectionDebounce = setTimeout(() => {
    const sel = window.getSelection();
    if (!sel || sel.isCollapsed || sel.rangeCount === 0) {
      if (!activeHighlight) toolbar.classList.add('hidden');
      pendingSelection = null;
      return;
    }
    const range = sel.getRangeAt(0);
    const text = sel.toString().trim();
    if (!text) return;
    const pageEl = range.commonAncestorContainer.nodeType === 1
      ? range.commonAncestorContainer.closest?.('.page')
      : range.commonAncestorContainer.parentElement?.closest('.page');
    if (!pageEl) return;
    const pageNumber = Number(pageEl.dataset.page);
    const rects = fractionRects(range.getClientRects(), pageEl);
    if (rects.length === 0) return;
    pendingSelection = { pageNumber, rects, text };
    highlightToolbar.classList.add('hidden');
    const firstRect = range.getClientRects()[0];
    positionToolbarAbove(toolbar, firstRect.top, firstRect.left + firstRect.width / 2);
  }, 80);
});

// On iOS, tapping outside an active text selection makes the OS start collapsing that
// selection as part of its own native gesture handling — and the synthetic `click` event can
// arrive well after our 80ms selectionchange debounce already nulled `pendingSelection` in
// response to that collapse. `touchend` fires immediately on finger-lift, before that race is
// lost, so these buttons act on it directly instead of waiting for `click` (which is kept only
// as a mouse/desktop fallback, guarded so it can't double-fire after a touchend already acted).
function bindTapAction(btn, action) {
  let handledViaTouch = false;
  btn.addEventListener('mousedown', (e) => e.preventDefault());
  btn.addEventListener('touchstart', (e) => e.preventDefault(), { passive: false });
  btn.addEventListener('touchend', (e) => {
    e.preventDefault();
    handledViaTouch = true;
    action();
    setTimeout(() => { handledViaTouch = false; }, 400);
  }, { passive: false });
  btn.addEventListener('click', () => {
    if (handledViaTouch) return;
    action();
  });
}

bindTapAction(btnHighlight, () => {
  if (!pendingSelection) return;
  const localId = `local-${Date.now()}-${Math.random().toString(36).slice(2)}`;
  const { pageNumber, rects, text } = pendingSelection;
  addHighlight({ id: null, localId, pageNumber, rects, text });
  post({ type: 'highlight_created', localId, page_number: pageNumber, rects, text });
  window.getSelection()?.removeAllRanges();
  hideToolbars();
});

bindTapAction(btnExplain, () => {
  if (!pendingSelection) return;
  post({ type: 'explain_requested', text: pendingSelection.text, page_number: pendingSelection.pageNumber });
  window.getSelection()?.removeAllRanges();
  hideToolbars();
});

bindTapAction(btnExplainExisting, () => {
  if (!activeHighlight) return;
  post({ type: 'explain_requested', text: activeHighlight.text, page_number: activeHighlight.pageNumber });
  hideToolbars();
});

bindTapAction(btnRemoveHighlight, () => {
  if (!activeHighlight) return;
  post({ type: 'highlight_deleted', id: activeHighlight.id, localId: activeHighlight.localId });
  removeHighlightEntry(activeHighlight);
  hideToolbars();
});

document.addEventListener('click', (e) => {
  if (e.target.closest('.toolbar') || e.target.closest('.highlight-mark')) return;
  hideToolbars();
});

// --- Messages from the RN host ---

function handleHostMessage(raw) {
  let msg;
  try {
    msg = JSON.parse(raw);
  } catch {
    return;
  }
  if (msg.type === 'load_highlights') {
    for (const h of msg.highlights) {
      // react-native-webview can deliver the same host->page message on more than one event
      // path (see the two listeners below) — skip anything already drawn so a duplicate
      // delivery doesn't double up overlapping marks.
      if (highlights.some((existing) => existing.id === h.id)) continue;
      addHighlight({ id: h.id, localId: `server-${h.id}`, pageNumber: h.page_number, rects: h.rects, text: h.text });
    }
  } else if (msg.type === 'highlight_saved') {
    const entry = highlights.find((h) => h.localId === msg.localId);
    if (entry) entry.id = msg.id;
  }
}

// react-native-webview delivers RN -> page messages on `document` on Android and `window` on iOS.
document.addEventListener('message', (e) => handleHostMessage(e.data));
window.addEventListener('message', (e) => handleHostMessage(e.data));

// --- Load and render ---

async function main() {
  if (!src) {
    pagesEl.innerHTML = '<div class="loading">No document to show.</div>';
    return;
  }
  pagesEl.innerHTML = '<div class="loading">Loading document…</div>';

  const doc = await pdfjsLib.getDocument({ url: src }).promise;
  pagesEl.innerHTML = '';

  const containerWidth = Math.min(document.documentElement.clientWidth - 24, 640);

  for (let pageNumber = 1; pageNumber <= doc.numPages; pageNumber++) {
    const page = await doc.getPage(pageNumber);
    const unscaledViewport = page.getViewport({ scale: 1 });
    const scale = containerWidth / unscaledViewport.width;
    const viewport = page.getViewport({ scale });

    const pageEl = document.createElement('div');
    pageEl.className = 'page';
    pageEl.dataset.page = String(pageNumber);
    pageEl.style.width = `${viewport.width}px`;
    pageEl.style.height = `${viewport.height}px`;
    pagesEl.appendChild(pageEl);
    pageElsByNumber.set(pageNumber, pageEl);

    const canvas = document.createElement('canvas');
    const outputScale = window.devicePixelRatio || 1;
    canvas.width = Math.floor(viewport.width * outputScale);
    canvas.height = Math.floor(viewport.height * outputScale);
    canvas.style.width = `${viewport.width}px`;
    canvas.style.height = `${viewport.height}px`;
    pageEl.appendChild(canvas);

    const ctx = canvas.getContext('2d');
    const transform = outputScale !== 1 ? [outputScale, 0, 0, outputScale, 0, 0] : undefined;
    await page.render({ canvasContext: ctx, viewport, transform }).promise;

    const textLayerDiv = document.createElement('div');
    textLayerDiv.className = 'textLayer';
    pageEl.appendChild(textLayerDiv);

    const textLayer = new pdfjsLib.TextLayer({
      textContentSource: page.streamTextContent(),
      container: textLayerDiv,
      viewport,
    });
    await textLayer.render();
  }

  post({ type: 'ready', page_count: doc.numPages });
}

main().catch((err) => {
  console.error(err);
  pagesEl.innerHTML = `<div class="loading">Couldn't load this document.</div>`;
  post({ type: 'error', message: String(err?.message || err) });
});
