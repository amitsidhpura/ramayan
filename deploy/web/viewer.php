<?php
// The installed app's PDF viewer (PDF.js, from assets/pdfjs/): pages load as they are scrolled to, pinch or +/- to zoom,
// and a long-pressed word (double-click on a computer) shows its meaning — first from the Rāmāyaṇa glossary (assets/glossary.json, built from the
// companion sheets and the Phase 1 readings), else from an English dictionary, with a Google search as the last resort. Login required.
require __DIR__ . '/auth.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (!is_logged_in()) { header('Location: ./'); exit; }

$f = (string) ($_GET['f'] ?? '');
if (!preg_match('#^(sources|readings)/[A-Za-z0-9_./-]+\.pdf$#', $f) || strpos($f, '..') !== false || !is_file(__DIR__ . '/' . $f)) {
    http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Not found.');
}
$BOOKS = ['Bālakāṇḍa', 'Ayodhyākāṇḍa', 'Araṇyakāṇḍa', 'Kiṣkindhākāṇḍa', 'Sundarakāṇḍa', 'Yuddhakāṇḍa', 'Uttarakāṇḍa'];
$title = basename($f);
if (preg_match('#^sources/daily-v2/day-(\d+)\.pdf$#', $f, $m))        $title = 'Day ' . (int) $m[1] . ' · translation';
elseif (preg_match('#^sources/daily/day-(\d+)\.pdf$#', $f, $m))       $title = 'Day ' . (int) $m[1] . ' · book pages';
elseif (preg_match('#^readings/pdf/companion-(\d+)\.pdf$#', $f, $m))  $title = 'Day ' . (int) $m[1] . ' · companion sheet';
elseif (preg_match('#^readings/pdf/day-(\d+)\.pdf$#', $f, $m))        $title = 'Day ' . (int) $m[1] . ' · reading';
elseif (preg_match('#^sources/princeton/Vol(\d)_#', $f, $m))          $title = $BOOKS[$m[1] - 1] . ' · translation';
elseif (preg_match('#^sources/critical-edition/Vol(\d)_#', $f, $m))   $title = $BOOKS[$m[1] - 1] . ' · Sanskrit';
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?= htmlspecialchars($title) ?> — Rāmāyaṇa</title>
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#faf6f0" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#1b1714" media="(prefers-color-scheme: dark)">
<link rel="icon" href="icons/icon-192.png" sizes="192x192">
<style>
  :root { --bg:#ece6dc; --bar:#faf6f0; --fg:#2b221c; --muted:#7d7064; --line:#ddd2c2; --accent:#b4541f; --card:#fff; color-scheme:light dark; }
  @media (prefers-color-scheme: dark) { :root { --bg:#120f0d; --bar:#1b1714; --fg:#ede4d8; --muted:#a59a8c; --line:#352e28; --accent:#e08a4f; --card:#231f1b; } }
  * { box-sizing:border-box; }
  html, body { margin:0; height:100%; background:var(--bg); color:var(--fg); font:15px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; overflow:hidden; }
  #bar { position:fixed; inset:0 0 auto 0; height:calc(48px + env(safe-area-inset-top)); padding:env(safe-area-inset-top) 6px 0; display:flex; align-items:center; gap:4px; background:var(--bar); border-bottom:1px solid var(--line); z-index:3; }
  #bar a, #bar button { flex:none; min-width:40px; height:40px; display:flex; align-items:center; justify-content:center; border:0; background:none; color:var(--fg); font:22px/1 system-ui, sans-serif; text-decoration:none; border-radius:8px; cursor:pointer; }
  #bar a:active, #bar button:active { background:var(--line); }
  #bar [hidden] { display:none; }
  #bar { transition:transform .2s ease; }
  body.bar-hidden #bar { transform:translateY(-100%); }
  body.fs #view { top:0; }
  #bar svg { display:block; width:24px; height:24px; }   /* Lucide icons: circle-arrow-left, circle-minus, circle-plus */
  #title { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:600; font-size:.95rem; }
  #pg { flex:none; color:var(--muted); font-size:.85rem; font-variant-numeric:tabular-nums; padding:0 4px; }
  #view { position:fixed; inset:calc(48px + env(safe-area-inset-top)) 0 0 0; overflow:auto; overflow-anchor:none; touch-action:pan-x pan-y; -webkit-overflow-scrolling:touch; }
  #pages { padding:8px 0 40vh; transform-origin:0 0; width:max-content; min-width:100%; }
  .page { position:relative; margin:0 auto 8px; background:#fff; box-shadow:0 1px 3px rgba(0,0,0,.18); --total-scale-factor:1; }
  .page canvas { position:absolute; inset:0; width:100%; height:100%; }
  #msg { position:fixed; inset:45% 20px auto; text-align:center; color:var(--muted); }
  #card { position:fixed; left:0; right:0; bottom:0; max-height:50vh; overflow:auto; z-index:4; background:var(--card); color:var(--fg); border-top:1px solid var(--line); box-shadow:0 -4px 16px rgba(0,0,0,.18); border-radius:14px 14px 0 0; padding:14px 18px calc(14px + env(safe-area-inset-bottom)); }
  #card[hidden] { display:none; }
  #card h2 { margin:0 36px 6px 0; font:600 1.15rem/1.3 "Noto Serif", Georgia, serif; }
  #card .x { position:absolute; top:6px; right:8px; width:40px; height:40px; border:0; background:none; color:var(--muted); font-size:24px; cursor:pointer; }
  #card .e { margin:8px 0; }
  #card .k { display:inline-block; font-size:.72rem; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); margin-right:6px; }
  #card .src { font-size:.78rem; color:var(--muted); margin:10px 0 4px; }
  #card .acts { display:flex; gap:10px; margin-top:12px; flex-wrap:wrap; }
  #card .acts a, #card .acts button { font:inherit; font-size:.9rem; padding:7px 14px; border-radius:8px; border:1px solid var(--line); background:none; color:var(--accent); text-decoration:none; cursor:pointer; }
  /* PDF.js text layer (from pdf.js web/pdf_viewer.css): invisible text over the page image, for selecting words */
  .textLayer { color-scheme:only light; position:absolute; text-align:initial; inset:0; overflow:clip; opacity:1; line-height:1; letter-spacing:normal; word-spacing:normal; -webkit-text-size-adjust:none; text-size-adjust:none; forced-color-adjust:none; transform-origin:0 0; caret-color:CanvasText; z-index:0;
    --min-font-size:1; --text-scale-factor:calc(var(--total-scale-factor) * var(--min-font-size)); --min-font-size-inv:calc(1 / var(--min-font-size)); }
  .textLayer :is(span, br) { color:transparent; position:absolute; white-space:pre; cursor:default; transform-origin:0% 0%; -webkit-user-select:none; user-select:none; }
  .textLayer > :not(.markedContent), .textLayer .markedContent span:not(.markedContent) { z-index:1; --font-height:0; font-size:calc(var(--text-scale-factor) * var(--font-height)); --scale-x:1; --rotate:0deg; transform:rotate(var(--rotate)) scaleX(var(--scale-x)) scale(var(--min-font-size-inv)); }
  .textLayer .markedContent { display:contents; }
  /* no native text selection: Chrome's selection toolbar and its Touch to Search bar would cover the meaning card */
  #view { -webkit-touch-callout:none; -webkit-user-select:none; user-select:none; }
  .mark { position:absolute; z-index:2; background:rgba(180,84,31,.32); border-radius:2px; pointer-events:none; }
  .textLayer .endOfContent { display:block; position:absolute; inset:100% 0 0; z-index:0; cursor:default; user-select:none; }
</style>
</head><body>
<header id="bar">
  <a id="back" href="./" aria-label="Back to the plan"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m12 8-4 4 4 4"/><path d="M16 12H8"/></svg></a>
  <div id="title"><?= htmlspecialchars($title) ?></div>
  <span id="pg"></span>
  <button id="zo" aria-label="Zoom out"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12h8"/></svg></button>
  <button id="zi" aria-label="Zoom in"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/></svg></button>
  <button id="fs" aria-label="Full screen" hidden><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg></button>
</header>
<main id="view"><div id="pages"></div></main>
<div id="msg">Loading…</div>
<div id="card" hidden></div>
<script type="module">
import * as pdfjsLib from "./file.php?f=assets/pdfjs/pdf.min.mjs";

const FILE = <?= json_encode($f) ?>;
const abs = (p) => new URL(p, location.href).href;
const $ = (id) => document.getElementById(id);
const view = $("view"), pagesEl = $("pages"), pg = $("pg"), msg = $("msg"), card = $("card");

// Back: to the plan the reader came from (keeps its scroll position), or to the plan when opened directly.
$("back").addEventListener("click", (e) => {
  if (history.length > 1 && document.referrer.startsWith(location.origin)) { e.preventDefault(); history.back(); }
});

pdfjsLib.GlobalWorkerOptions.workerSrc = abs("file.php?f=assets/pdfjs/pdf.worker.min.mjs");
let pdf;
try {
  pdf = await pdfjsLib.getDocument({
    url: abs("file.php?f=" + FILE), rangeChunkSize: 262144, disableAutoFetch: true, disableStream: true,
    wasmUrl: abs("file.php?f=assets/pdfjs/wasm/"), standardFontDataUrl: abs("file.php?f=assets/pdfjs/standard_fonts/"),
    isEvalSupported: false, enableXfa: false,
  }).promise;
} catch (err) {
  msg.textContent = "This PDF could not be opened (" + (err && err.message || err) + ").";
  throw err;
}
msg.remove();

// Layout: every page is a placeholder sized from page 1 until it is loaded; only pages near the screen are drawn.
const N = pdf.numPages, base = [];          // base[i] = [width, height] at scale 1 (CSS px), known or estimated
const first = (await pdf.getPage(1)).getViewport({ scale: 1 });
const DPR = Math.min(window.devicePixelRatio || 1, 3);
let zoom = 1, fitW = 300, anchor = 0;                   // every page is fitted to the screen width, then zoomed
const ps = (i) => zoom * fitW / base[i][0];   // scale of page i
const pages = [];
for (let i = 1; i <= N; i++) {
  const d = document.createElement("div"); d.className = "page"; d.dataset.n = i;
  base[i] = [first.width, first.height]; pages[i] = d; pagesEl.appendChild(d);
}
const size = (i) => { const [w, h] = base[i], k = ps(i); pages[i].style.width = Math.floor(w * k) + "px"; pages[i].style.height = Math.floor(h * k) + "px"; };
function relayout() {
  fitW = Math.max(100, view.clientWidth - 16);
  for (let i = 1; i <= N; i++) size(i);
}
relayout();

const state = {};                            // state[i] = { scale, task, canvas, text }
function release(i) {
  const s = state[i]; if (!s) return;
  if (s.task) s.task.cancel();
  if (s.canvas) { s.canvas.width = 0; s.canvas.height = 0; }
  pages[i].replaceChildren(); delete state[i];
}
async function draw(i) {
  if (state[i] && state[i].key === zoom + "/" + fitW) return;
  release(i);
  const s = state[i] = { key: zoom + "/" + fitW };
  const page = await pdf.getPage(i);
  if (state[i] !== s) return;
  const vp1 = page.getViewport({ scale: 1 });
  if (vp1.width !== base[i][0] || vp1.height !== base[i][1]) {   // real size differs from the estimate: keep what is on screen still
    const before = pages[i].offsetHeight, above = pages[i].offsetTop < view.scrollTop;
    base[i] = [vp1.width, vp1.height]; size(i);
    if (anchor) view.scrollTop = pages[anchor].offsetTop - 8;
    else if (above) view.scrollTop += pages[i].offsetHeight - before;
  }
  const scale = ps(i), vp = page.getViewport({ scale });
  const canvas = s.canvas = document.createElement("canvas");
  const r = Math.min(DPR, Math.sqrt(16e6 / (vp.width * vp.height)));
  canvas.width = Math.floor(vp.width * r); canvas.height = Math.floor(vp.height * r);
  const text = document.createElement("div"); text.className = "textLayer";
  pages[i].style.setProperty("--total-scale-factor", scale);
  pages[i].replaceChildren(canvas, text);
  s.task = page.render({ canvas, viewport: vp, transform: r !== 1 ? [r, 0, 0, r, 0, 0] : null });
  try { await s.task.promise; } catch (e) { return; }
  if (state[i] !== s) return;
  s.task = null;
  await new pdfjsLib.TextLayer({ textContentSource: page.streamTextContent(), container: text, viewport: vp }).render();
  const end = document.createElement("div"); end.className = "endOfContent"; text.appendChild(end);
}

const near = new Set();
const io = new IntersectionObserver((entries) => {
  for (const e of entries) {
    const i = +e.target.dataset.n;
    if (e.isIntersecting) { near.add(i); draw(i); } else { near.delete(i); release(i); }
  }
}, { root: view, rootMargin: "100% 0px" });
for (let i = 1; i <= N; i++) io.observe(pages[i]);

// Page number: the page at the top of the screen; kept in the address as #page=N.
function current() {
  const mid = view.scrollTop + 24;
  let lo = 1, hi = N;
  while (lo < hi) { const m = (lo + hi + 1) >> 1; if (pages[m].offsetTop <= mid) lo = m; else hi = m - 1; }
  return lo;
}
let ticking = false;
view.addEventListener("scroll", () => {
  if (ticking) return; ticking = true;
  requestAnimationFrame(() => { ticking = false; const n = current(); pg.textContent = n + " / " + N; history.replaceState(null, "", "#page=" + n); });
}, { passive: true });

const start = Math.min(N, Math.max(1, parseInt((location.hash.match(/page=(\d+)/) || [])[1] || "1", 10)));
anchor = start; view.scrollTop = pages[start].offsetTop - 8;
// Until the reader touches the page, pages that load with another size than estimated must not move it off the start page.
for (const ev of ["touchstart", "wheel", "pointerdown", "keydown"]) addEventListener(ev, () => { anchor = 0; }, { once: true, passive: true });
pg.textContent = start + " / " + N;

// Zoom: buttons and two-finger pinch; the point under the fingers (or the screen centre) stays in place.
function setZoom(z, cx, cy) {
  z = Math.min(5, Math.max(1, z));
  if (Math.abs(z - zoom) < 0.01) return;
  clearMark();
  const rect = view.getBoundingClientRect();
  const fx = (cx ?? rect.left + rect.width / 2) - rect.left, fy = (cy ?? rect.top + rect.height / 2) - rect.top;
  const old = zoom, x = view.scrollLeft + fx, y = view.scrollTop + fy;
  zoom = z; relayout();
  view.scrollLeft = x * zoom / old - fx; view.scrollTop = y * zoom / old - fy;
  for (const i of near) draw(i);
}
$("zi").addEventListener("click", () => setZoom(zoom * 1.25));
$("zo").addEventListener("click", () => setZoom(zoom / 1.25));

// Full screen (Lucide maximize / minimize): hides Android's status and navigation bars, and the top bar, while reading;
// a tap on the page shows or hides the top bar. It lasts for this
// page only — the browser ends it on leaving, and the back gesture first leaves full screen.
const fsBtn = $("fs");
const FS_ICON = {
  max: '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
  min: '<path d="M8 3v3a2 2 0 0 1-2 2H3"/><path d="M21 8h-3a2 2 0 0 1-2-2V3"/><path d="M3 16h3a2 2 0 0 1 2 2v3"/><path d="M16 21v-3a2 2 0 0 1 2-2h3"/>',
};
if (document.fullscreenEnabled) {
  fsBtn.hidden = false;
  fsBtn.addEventListener("click", () => {
    if (document.fullscreenElement) document.exitFullscreen();
    else document.documentElement.requestFullscreen({ navigationUI: "hide" }).catch(() => {});
  });
  document.addEventListener("fullscreenchange", () => {
    const on = !!document.fullscreenElement;
    document.body.classList.toggle("fs", on);           // full screen: the page takes the whole height
    document.body.classList.toggle("bar-hidden", on);   // and the top bar hides until the page is tapped
    fsBtn.querySelector("svg").innerHTML = on ? FS_ICON.min : FS_ICON.max;
    fsBtn.setAttribute("aria-label", on ? "Leave full screen" : "Full screen");
  });
}
window.addEventListener("resize", () => { const n = current(); relayout(); view.scrollTop = pages[n].offsetTop - 8; for (const i of near) draw(i); });

let pinch = null;
const dist = (t) => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);
view.addEventListener("touchstart", (e) => {
  if (e.touches.length !== 2) return;
  const r = pagesEl.getBoundingClientRect();
  const cx = (e.touches[0].clientX + e.touches[1].clientX) / 2, cy = (e.touches[0].clientY + e.touches[1].clientY) / 2;
  pinch = { d: dist(e.touches), cx, cy, ratio: 1 };
  pagesEl.style.transformOrigin = (cx - r.left) + "px " + (cy - r.top) + "px";
}, { passive: true });
view.addEventListener("touchmove", (e) => {
  if (!pinch || e.touches.length !== 2) return;
  e.preventDefault();
  pinch.ratio = Math.min(5 / zoom, Math.max(1 / zoom, dist(e.touches) / pinch.d));
  pagesEl.style.transform = "scale(" + pinch.ratio + ")";
}, { passive: false });
view.addEventListener("touchend", () => {
  if (!pinch) return;
  const p = pinch; pinch = null;
  pagesEl.style.transform = "";
  setZoom(zoom * p.ratio, p.cx, p.cy);
});

// Word meanings: long-press a word (double-click on a computer) and its meaning appears at the bottom. The viewer finds
// the word under the finger itself, so the browser never selects text (no selection toolbar, no Touch to Search bar).
let glossary = null;   // the glossary's address changes with each upload (v = file time), so a cached old copy is never used
const loadGlossary = () => glossary || (glossary = fetch("file.php?f=assets/glossary.json&v=<?= (int) @filemtime(__DIR__ . '/assets/glossary.json') ?>").then((r) => r.ok ? r.json() : { e: {} }).catch(() => ({ e: {} })));
const plainKey = (s) => s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[’']/g, "").replace(/[^a-z0-9]+/g, " ").trim();
const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
const KIND = { name: "Name", alias: "Also called", word: "Word" };

function clean(t) {
  return t.normalize("NFKC").replace(/\u00ad/g, "").replace(/\s+/g, " ")
    .replace(/^[\s"“”‘’'(\[«—–\-.,;:!?]+|[\s"“”‘’'()\]»—–\-.,;:!?]+$/g, "").replace(/[’']s$/, "");
}
function candidates(k) {
  const c = [k];
  if (k.endsWith("ies")) c.push(k.slice(0, -3) + "y");
  if (k.endsWith("es")) c.push(k.slice(0, -2));
  if (k.endsWith("s")) c.push(k.slice(0, -1));
  return c;
}

// The word under a point: the text-layer span there, the letter nearest the point, widened to the whole word.
const WCH = /[\p{L}\p{M}\p{N}’'\-]/u;
function wordAt(x, y) {
  const span = document.elementsFromPoint(x, y).find((el) => el.matches && el.matches(".textLayer span") && el.firstChild && el.firstChild.nodeType === 3);
  if (!span) return null;
  const node = span.firstChild, t = node.data, r = document.createRange();
  let best = -1, bd = Infinity;
  for (let i = 0; i < t.length; i++) {
    r.setStart(node, i); r.setEnd(node, i + 1);
    const b = r.getBoundingClientRect(); if (!b.width) continue;
    const d = x < b.left ? b.left - x : x > b.right ? x - b.right : 0;
    if (d < bd) { bd = d; best = i; if (!d) break; }
  }
  if (best < 0 || bd > 12 || !WCH.test(t[best])) return null;
  let s = best, e = best + 1;
  while (s > 0 && WCH.test(t[s - 1])) s--;
  while (e < t.length && WCH.test(t[e])) e++;
  while (s < e && /[’'\-]/.test(t[s])) s++;
  while (e > s && /[’'\-]/.test(t[e - 1])) e--;
  if (s >= e) return null;
  r.setStart(node, s); r.setEnd(node, e);
  return {
    word: t.slice(s, e),
    prev: (t.slice(0, s).match(/([\p{L}\p{M}’'\-]+)\s+$/u) || [])[1] || "",
    next: (t.slice(e).match(/^\s+([\p{L}\p{M}’'\-]+)/u) || [])[1] || "",
    rects: [...r.getClientRects()], page: span.closest(".page"),
  };
}
let marks = [];
function clearMark() { for (const m of marks) m.remove(); marks = []; }
function showMark(f) {
  clearMark();
  const pr = f.page.getBoundingClientRect();
  for (const b of f.rects) {
    const m = document.createElement("div"); m.className = "mark";
    m.style.cssText = `left:${b.left - pr.left - 1}px;top:${b.top - pr.top}px;width:${b.width + 2}px;height:${b.height}px`;
    f.page.appendChild(m); marks.push(m);
  }
}
async function show(f) {
  const g = await loadGlossary();
  for (const p of [f.prev && f.prev + " " + f.word, f.next && f.word + " " + f.next]) {   // two-word names first ("Rāma Jāmadagnya")
    if (p && candidates(plainKey(clean(p))).some((k) => g.e[k])) return lookup(clean(p));
  }
  lookup(clean(f.word));
}

async function lookup(word) {
  const g = await loadGlossary();
  let hits = [];
  for (const k of candidates(plainKey(word))) if (g.e[k]) { hits = g.e[k]; break; }
  let html = '<button class="x" aria-label="Close">×</button><h2>' + esc(word) + "</h2>";
  if (hits.length) {
    html += hits.slice(0, 4).map((h) => '<div class="e"><span class="k">' + KIND[h[2]] + "</span><b>" + h[0] + "</b> — " + h[1] + "</div>").join("");
    html += '<div class="src">From the glossary</div>';
  } else html += '<div class="e" id="dict">Looking it up…</div>';
  html += '<div class="acts">' + (hits.length && /^[A-Za-z]+$/.test(word) ? '<button id="dictbtn">English dictionary</button>' : "") +
    '<a href="https://www.google.com/search?q=' + encodeURIComponent(word + " meaning") + '" target="_blank" rel="noopener">Search Google</a>' +
    '<button id="copy">Copy</button></div>';
  card.innerHTML = html; card.hidden = false; card.scrollTop = 0;
  card.querySelector(".x").onclick = () => { card.hidden = true; clearMark(); };
  const copy = card.querySelector("#copy");
  copy.onclick = () => navigator.clipboard.writeText(word).then(() => { copy.textContent = "Copied"; }, () => { copy.textContent = "Could not copy"; });
  const btn = card.querySelector("#dictbtn");
  if (btn) btn.onclick = () => { btn.remove(); const d = document.createElement("div"); d.className = "e"; d.id = "dict"; card.querySelector(".src").before(d); dictionary(word, d); };
  if (!hits.length) dictionary(word, card.querySelector("#dict"));
}
async function dictionary(word, el) {
  if (!/^[A-Za-z][A-Za-z -]*$/.test(word) || word.split(" ").length > 2) { el.textContent = "Not in the glossary."; return; }
  el.textContent = "Looking it up…";
  try {
    const r = await fetch("https://api.dictionaryapi.dev/api/v2/entries/en/" + encodeURIComponent(word.toLowerCase()));
    if (!r.ok) { el.textContent = "Not in the glossary or the dictionary."; return; }
    const out = [];
    for (const entry of await r.json()) for (const m of entry.meanings || []) for (const d of (m.definitions || []).slice(0, 2)) if (out.length < 4) out.push([m.partOfSpeech, d.definition]);
    el.innerHTML = out.map(([p, d]) => '<div class="e"><span class="k">' + esc(p || "") + "</span>" + esc(d) + "</div>").join("") + '<div class="src">From an English dictionary (dictionaryapi.dev)</div>';
  } catch (e) { el.textContent = "The dictionary could not be reached."; }
}

function fire(x, y) {
  const f = wordAt(x, y); if (!f) return;
  showMark(f); show(f);
  if (navigator.vibrate) navigator.vibrate(8);
}
// Long-press: a finger held still for 450 ms. Moving it (scrolling) or a second finger (pinch) cancels it; a tap closes the card.
let press = null;
const cancelPress = () => { if (press) { clearTimeout(press.t); press = null; } };
// A tap (a short touch or click that does not move) shows or hides the top bar in full screen.
let tap = null, tapTimer = 0;
view.addEventListener("pointerdown", (e) => {
  if (press || tap) { cancelPress(); tap = null; return; }   // a second finger: pinch
  const x = e.clientX, y = e.clientY;
  tap = card.hidden ? { x, y, id: e.pointerId, t0: Date.now() } : null;   // a tap that closes the card does nothing else
  if (!card.hidden) { card.hidden = true; clearMark(); }
  if (e.pointerType === "mouse") return;
  press = { x, y, id: e.pointerId, t: setTimeout(() => { press = null; tap = null; fire(x, y); }, 450) };
});
view.addEventListener("pointermove", (e) => {
  if (press && e.pointerId === press.id && Math.hypot(e.clientX - press.x, e.clientY - press.y) > 10) cancelPress();
  if (tap && e.pointerId === tap.id && Math.hypot(e.clientX - tap.x, e.clientY - tap.y) > 10) tap = null;
});
view.addEventListener("pointerup", (e) => {
  cancelPress();
  const t = tap; tap = null;
  if (!t || e.pointerId !== t.id || Date.now() - t.t0 > 450 || !document.fullscreenElement) return;
  clearTimeout(tapTimer);
  tapTimer = setTimeout(() => document.body.classList.toggle("bar-hidden"), 260);   // waits: a double-click is a word look-up
});
view.addEventListener("pointercancel", () => { cancelPress(); tap = null; });
view.addEventListener("dblclick", (e) => { clearTimeout(tapTimer); fire(e.clientX, e.clientY); });
view.addEventListener("contextmenu", (e) => e.preventDefault());
</script>
</body></html>
