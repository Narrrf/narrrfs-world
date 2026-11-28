<?php
declare(strict_types=1);

define('NARRRFS_SESSION_READ_ONLY', true);

require_once __DIR__ . '/../../api/config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.genetic_catalog_manager.ui.v1');

$writeEnabled = getenv('NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_WRITE_ENABLED') === '1';
$uploadEnabled = getenv('NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_UPLOAD_ENABLED') === '1';
$readOnlyCatalogAvailable =
    getenv('NARRRFS_OWNER_GENETIC_CATALOG_UI_ENABLED') === '1'
    && getenv('NARRRFS_OWNER_GENETIC_CATALOG_READ_ENABLED') === '1';
$playerAdjustmentsAvailable = getenv('NARRRFS_OWNER_PLAYER_ADJUSTMENT_UI_ENABLED') === '1';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') {
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Owner Control — Genetic Catalog Studio</title>
<style>
  :root { color-scheme: dark; font-family: system-ui, sans-serif; }
  body { margin: 0; background: #111820; color: #f4f7fb; padding: 24px; line-height: 1.45; }
  main { max-width: 1220px; margin: auto; }
  a { color: #f6cc65; }
  .lede { color: #b8c6d2; }
  .nav { margin-bottom: 14px; font-size: .95rem; }
  .summary { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); margin: 16px 0; }
  .stat { background: #18232e; border: 1px solid #33404c; border-radius: 10px; padding: 12px 14px; }
  .stat strong { display: block; font-size: 1.35rem; color: #f6cc65; }
  .toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin: 16px 0; }
  .toolbar label, .panel label { display: flex; flex-direction: column; gap: 5px; font-size: .9rem; color: #b8c6d2; }
  input, select, textarea, button { font: inherit; padding: 8px 10px; border-radius: 8px; border: 1px solid #3c4d5d; background: #0e151d; color: #f4f7fb; }
  input:disabled, select:disabled { opacity: .65; }
  button { cursor: pointer; background: #223242; border-color: #496075; }
  button.primary { background: #f6cc65; color: #111820; border-color: #f6cc65; font-weight: 600; }
  button:disabled { opacity: .55; cursor: not-allowed; }
  #status { min-height: 1.4em; padding: 11px 14px; border-left: 3px solid #f6cc65; background: #18232e; border-radius: 6px; }
  .panel { background: #18232e; border: 1px solid #496075; border-radius: 12px; padding: 18px; margin: 18px 0; }
  .form-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
  .form-grid .full { grid-column: 1 / -1; }
  .row { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-top: 10px; }
  .preview-box { width: 112px; height: 112px; background: #0d141c; border: 1px solid #33404c; border-radius: 10px; display: grid; place-items: center; overflow: hidden; color: #8da0b2; font-size: .8rem; text-align: center; }
  .preview-box img { width: 100%; height: 100%; object-fit: contain; }
  .subpanel { margin-top: 14px; padding: 14px; background: #121b24; border: 1px solid #33404c; border-radius: 10px; }
  .cards { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(275px, 1fr)); margin-top: 20px; }
  .card { background: #1b2530; border: 1px solid #33404c; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
  .media { display: block; width: 100%; height: 165px; object-fit: contain; background: #0d141c; }
  .fallback { display: grid; place-items: center; width: 100%; height: 165px; margin: 0; background: #0d141c; color: #8da0b2; font-size: .9rem; }
  .copy { padding: 15px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
  .copy h2 { margin: 0; font-size: 1.06rem; }
  .meta { margin: 0; color: #b8c6d2; font-size: .88rem; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: .76rem; font-weight: 600; margin-right: 4px; }
  .badge.live { background: #194d33; color: #9cf2bf; }
  .badge.draft { background: #4a2328; color: #f8b4bc; }
  .badge.glb { background: #1d3d5f; color: #9fd0ff; }
  .actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: auto; padding-top: 8px; }
  .note { color: #f6cc65; font-size: .88rem; margin: 4px 0 0; }
  iframe.glb-frame { width: 100%; height: 340px; border: 1px solid #3c4d5d; border-radius: 10px; background: #090e14; }
</style>
</head>
<body>
<main>
  <p class="nav">
    <a href="/owner-control/v1/index.php">← Owner Control</a>
    <?php if ($readOnlyCatalogAvailable): ?> · <a href="/owner-control/v1/genetic-catalog.php">Read-Only Genetic Catalog</a><?php endif; ?>
    <?php if ($playerAdjustmentsAvailable): ?> · <a href="/owner-control/v1/player-adjustments.php">Player Adjustments &amp; Gifts</a><?php endif; ?>
  </p>
  <h1>Genetic Catalog Studio</h1>
  <p class="lede">Create new <code>Outfit</code> / <code>Accessories</code> Genetic Items, upload persistent 2D previews and 3D <code>.glb</code> models for Lab, Giveaways &amp; 3D Cheese Temple, and preview <code>.glb</code> assets inside a cookie-isolated viewer.</p>

  <section class="summary" aria-label="Genetic catalog summary">
    <div class="stat"><span>Total Traits</span><strong id="statTotal">—</strong></div>
    <div class="stat"><span>Live in Shop</span><strong id="statLive">—</strong></div>
    <div class="stat"><span>3D .glb Assets</span><strong id="statGlb">—</strong></div>
    <div class="stat"><span>Owner Created</span><strong id="statCustom">—</strong></div>
  </section>

  <div class="toolbar">
    <label>Search
      <input id="searchFilter" type="search" maxlength="120" placeholder="ID, title, trait_value…">
    </label>
    <label>Trait Type
      <select id="typeFilter">
        <option value="all">All</option>
        <option value="Outfit">Outfit</option>
        <option value="Accessories">Accessories</option>
      </select>
    </label>
    <label>Rarity
      <select id="rarityFilter">
        <option value="all">All</option>
        <option value="common">Common</option>
        <option value="uncommon">Uncommon</option>
        <option value="rare">Rare</option>
        <option value="legendary">Legendary</option>
      </select>
    </label>
    <label>Media
      <select id="mediaFilter">
        <option value="all">All</option>
        <option value="glb">3D GLB</option>
        <option value="png">2D PNG</option>
      </select>
    </label>
    <label>Visibility
      <select id="visFilter">
        <option value="all">All</option>
        <option value="live">Live (Active + Visible)</option>
        <option value="hidden">Draft / Hidden</option>
      </select>
    </label>
    <button id="reloadBtn" type="button">Reload</button>
    <?php if ($writeEnabled): ?>
      <button id="newBtn" type="button" class="primary">+ New Genetic Item</button>
    <?php endif; ?>
  </div>

  <p id="status" role="status" aria-live="polite">Loading Genetic catalog…</p>

  <section id="glbPreviewPanel" class="panel" hidden aria-label="Isolated 3D GLB viewer">
    <div class="row" style="justify-content: space-between; margin-top: 0;">
      <h2 id="glbPreviewHeading" style="margin: 0;">3D .glb Preview</h2>
      <button id="closeGlbPreviewBtn" type="button">Close 3D Viewer</button>
    </div>
    <p id="glbPreviewMeta" class="meta">Cookie-isolated Three.js preview…</p>
    <iframe id="glbPreviewFrame" class="glb-frame" sandbox="allow-scripts" title="Isolated 3D Genetic GLB Preview"></iframe>
  </section>

  <?php if ($writeEnabled): ?>
  <section id="editorPanel" class="panel" hidden aria-label="Genetic catalog item editor">
    <h2 id="editorHeading">Create Genetic Item</h2>
    <form id="geneticForm">
      <div class="form-grid">
        <label>Catalog ID
          <input id="editCatalogId" type="text" readonly value="New (Auto)">
        </label>
        <label>Trait Type *
          <select id="editTraitType" required>
            <option value="Accessories">Accessories</option>
            <option value="Outfit">Outfit</option>
          </select>
        </label>
        <label>Trait Value (Canonical Key) *
          <input id="editTraitValue" type="text" maxlength="120" required placeholder="e.g. Golden Crown">
        </label>
        <label>Display Title *
          <input id="editDisplayTitle" type="text" maxlength="160" required placeholder="e.g. Golden Crown">
        </label>
        <label>Rarity Tier *
          <select id="editRarityTier" required>
            <option value="common">common</option>
            <option value="uncommon">uncommon</option>
            <option value="rare">rare</option>
            <option value="legendary">legendary</option>
          </select>
        </label>
        <label>Rarity Supply Count
          <input id="editRarityCount" type="number" min="0" max="100000" step="1" value="0">
        </label>
        <label>Base Price (dSPOINC) *
          <input id="editBasePrice" type="number" min="0" max="1000000000" step="1" value="250000" required>
        </label>
        <label>Media Type *
          <select id="editImageType">
            <option value="glb">glb (3D + 2D preview)</option>
            <option value="png">png (2D card only)</option>
          </select>
        </label>
        <label>Sort Order
          <input id="editSortOrder" type="number" min="-10000" max="100000" step="1" value="0">
        </label>
        <label>Active (`is_active`)
          <select id="editIsActive">
            <option value="0">0 — Inactive</option>
            <option value="1">1 — Active</option>
          </select>
        </label>
        <label>Visible in Shop (`is_visible`)
          <select id="editIsVisible">
            <option value="0">0 — Hidden Draft</option>
            <option value="1">1 — Visible in Shop</option>
          </select>
        </label>
        <label class="full">Description
          <textarea id="editDescription" rows="2" maxlength="2000"></textarea>
        </label>
      </div>
      <p id="identityNotice" class="note"></p>
      <p id="slugHint" class="meta"></p>

      <div class="subpanel">
        <h3 style="margin-top: 0;">Persistent Media &amp; 3D .glb Assets</h3>
        <div class="form-grid">
          <label class="full">3D .glb Model Path (`image_path`)
            <input id="editImagePath" type="text" maxlength="500" placeholder="/public/three.js/public/genetic/accessories/example.glb">
          </label>
          <label class="full">2D Preview Image Path (`preview_path`)
            <input id="editPreviewPath" type="text" maxlength="500" placeholder="/public/three.js/public/genetic/previews/accessories/example.png">
          </label>
        </div>
        <div class="row">
          <div id="previewCardBox" class="preview-box">No preview</div>
          <?php if ($uploadEnabled): ?>
          <div>
            <div class="row" style="margin-top: 0;">
              <input id="glbFileInput" type="file" accept=".glb,model/gltf-binary">
              <button id="uploadGlbBtn" type="button">Upload 3D .glb</button>
            </div>
            <div class="row">
              <input id="previewFileInput" type="file" accept="image/png,image/jpeg,image/webp">
              <button id="uploadPreviewBtn" type="button">Upload 2D Preview</button>
            </div>
          </div>
          <?php endif; ?>
          <button id="preview3dEditorBtn" type="button">Spin 3D .glb Preview</button>
        </div>
      </div>

      <div class="subpanel">
        <label style="flex-direction: row; align-items: center; gap: 8px; color: #f4f7fb;">
          <input id="useThreejsMeta" type="checkbox">
          Configure 3D Cheese Temple Attachment Metadata (<code>effect_metadata_json.threejs</code>)
        </label>
        <div id="threejsFields" class="form-grid" style="margin-top: 10px;">
          <label>Socket
            <select id="threejsSocket">
              <option value="auto">auto</option>
              <option value="head">head</option>
              <option value="face">face</option>
              <option value="neck">neck</option>
              <option value="back">back</option>
              <option value="body">body</option>
              <option value="hand_l">hand_l</option>
              <option value="hand_r">hand_r</option>
              <option value="waist">waist</option>
              <option value="aura">aura</option>
            </select>
          </label>
          <label>Scale (0.05 – 20)
            <input id="threejsScale" type="number" min="0.05" max="20" step="0.05" value="1">
          </label>
          <label>Offset X <input id="threejsOffX" type="number" min="-10" max="10" step="0.01" value="0"></label>
          <label>Offset Y <input id="threejsOffY" type="number" min="-10" max="10" step="0.01" value="0"></label>
          <label>Offset Z <input id="threejsOffZ" type="number" min="-10" max="10" step="0.01" value="0"></label>
          <label>Rotation X° <input id="threejsRotX" type="number" min="-360" max="360" step="1" value="0"></label>
          <label>Rotation Y° <input id="threejsRotY" type="number" min="-360" max="360" step="1" value="0"></label>
          <label>Rotation Z° <input id="threejsRotZ" type="number" min="-360" max="360" step="1" value="0"></label>
        </div>
      </div>

      <div class="row" style="margin-top: 14px;">
        <button id="saveGeneticBtn" type="submit" class="primary">Save Genetic Item</button>
        <button id="cancelEditBtn" type="button">Cancel</button>
      </div>
    </form>
  </section>
  <?php endif; ?>

  <section id="cards" class="cards" aria-label="Genetic catalog items"></section>
</main>
<script>
'use strict';

const writeEnabled = <?= $writeEnabled ? 'true' : 'false' ?>;
const statusEl = document.getElementById('status');
const cardsEl = document.getElementById('cards');
const searchFilter = document.getElementById('searchFilter');
const typeFilter = document.getElementById('typeFilter');
const rarityFilter = document.getElementById('rarityFilter');
const mediaFilter = document.getElementById('mediaFilter');
const visFilter = document.getElementById('visFilter');
const reloadBtn = document.getElementById('reloadBtn');
const newBtn = document.getElementById('newBtn');

const editorPanel = document.getElementById('editorPanel');
const editorHeading = document.getElementById('editorHeading');
const geneticForm = document.getElementById('geneticForm');
const editCatalogId = document.getElementById('editCatalogId');
const editTraitType = document.getElementById('editTraitType');
const editTraitValue = document.getElementById('editTraitValue');
const editDisplayTitle = document.getElementById('editDisplayTitle');
const editRarityTier = document.getElementById('editRarityTier');
const editRarityCount = document.getElementById('editRarityCount');
const editBasePrice = document.getElementById('editBasePrice');
const editImageType = document.getElementById('editImageType');
const editSortOrder = document.getElementById('editSortOrder');
const editIsActive = document.getElementById('editIsActive');
const editIsVisible = document.getElementById('editIsVisible');
const editDescription = document.getElementById('editDescription');
const editImagePath = document.getElementById('editImagePath');
const editPreviewPath = document.getElementById('editPreviewPath');
const identityNotice = document.getElementById('identityNotice');
const slugHint = document.getElementById('slugHint');
const previewCardBox = document.getElementById('previewCardBox');
const glbFileInput = document.getElementById('glbFileInput');
const previewFileInput = document.getElementById('previewFileInput');
const uploadGlbBtn = document.getElementById('uploadGlbBtn');
const uploadPreviewBtn = document.getElementById('uploadPreviewBtn');
const preview3dEditorBtn = document.getElementById('preview3dEditorBtn');
const saveGeneticBtn = document.getElementById('saveGeneticBtn');
const cancelEditBtn = document.getElementById('cancelEditBtn');

const useThreejsMeta = document.getElementById('useThreejsMeta');
const threejsSocket = document.getElementById('threejsSocket');
const threejsScale = document.getElementById('threejsScale');
const threejsOffX = document.getElementById('threejsOffX');
const threejsOffY = document.getElementById('threejsOffY');
const threejsOffZ = document.getElementById('threejsOffZ');
const threejsRotX = document.getElementById('threejsRotX');
const threejsRotY = document.getElementById('threejsRotY');
const threejsRotZ = document.getElementById('threejsRotZ');

const glbPreviewPanel = document.getElementById('glbPreviewPanel');
const glbPreviewHeading = document.getElementById('glbPreviewHeading');
const glbPreviewMeta = document.getElementById('glbPreviewMeta');
const glbPreviewFrame = document.getElementById('glbPreviewFrame');
const closeGlbPreviewBtn = document.getElementById('closeGlbPreviewBtn');

let editingCatalogId = null;
let editingFingerprint = null;
let pendingSave = null;
const pendingToggleKeys = new Map();

function randomKey() {
  const bytes = new Uint8Array(18);
  crypto.getRandomValues(bytes);
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}

function isLocalHost() {
  const h = String(location.hostname || '').toLowerCase();
  return h === 'localhost' || h === '127.0.0.1';
}

function makeSlug(raw) {
  return String(raw || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 48) || 'genetic-asset';
}

function resolveGeneticUrl(raw, kind) {
  const val = String(raw || '').trim();
  if (!val) return '';
  if (isLocalHost()) {
    if (kind === 'glb' && /^\/public\/three\.js\/public\/genetic\//i.test(val)) {
      return val.replace(/^\/public\/three\.js\/public\/genetic\//i, '/public/img/genetic/glb/');
    }
    if (kind === 'preview' && /^\/public\/three\.js\/public\/genetic\/previews\//i.test(val)) {
      return val.replace(/^\/public\/three\.js\/public\/genetic\/previews\//i, '/public/img/genetic/previews/');
    }
  }
  return val;
}

function updateSlugHint() {
  if (!slugHint || !editTraitType || !editTraitValue) return;
  const folder = editTraitType.value === 'Outfit' ? 'outfit' : 'accessories';
  const slug = makeSlug(editTraitValue.value || editDisplayTitle.value);
  slugHint.textContent = `Target upload slug: ${folder}/${slug}-<random>.glb`;
}

function render2dPreview(rawPath) {
  if (!previewCardBox) return;
  previewCardBox.replaceChildren();
  const primary = String(rawPath || '').trim();
  if (!primary) {
    previewCardBox.textContent = 'No preview';
    return;
  }
  const fallbackLocal = resolveGeneticUrl(primary, 'preview');
  const img = document.createElement('img');
  img.alt = '';
  img.src = primary;
  img.addEventListener('error', () => {
    if (fallbackLocal !== primary) {
      img.src = fallbackLocal;
    } else {
      previewCardBox.replaceChildren('No file');
    }
  }, { once: true });
  previewCardBox.append(img);
}

const ISOLATED_VIEWER_SRCDOC = `<!doctype html>
<html><head><meta charset="utf-8"><style>
html,body{margin:0;width:100%;height:100%;overflow:hidden;background:#090e14;color:#d8e3ee;font-family:system-ui,sans-serif}
#msg{position:absolute;top:10px;left:12px;z-index:2;font-size:12px;background:rgba(10,16,24,.78);padding:4px 8px;border-radius:6px}
</style>
<script type="importmap">
{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.181.1/build/three.module.js","three/examples/jsm/":"https://cdn.jsdelivr.net/npm/three@0.181.1/examples/jsm/"}}
<\/script></head><body><div id="msg">Waiting for GLB…</div>
<script type="module">
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';

const msg = document.getElementById('msg');
const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(45, innerWidth / innerHeight, 0.05, 100);
camera.position.set(1.6, 1.3, 2.2);
const renderer = new THREE.WebGLRenderer({ antialias: true });
renderer.setSize(innerWidth, innerHeight);
renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 2));
document.body.appendChild(renderer.domElement);

const controls = new OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;
scene.add(new THREE.HemisphereLight(0xfff4dc, 0x263242, 1.5));
const dir = new THREE.DirectionalLight(0xffffff, 1.4);
dir.position.set(3, 5, 4);
scene.add(dir);
scene.add(new THREE.GridHelper(4, 16, 0x55687a, 0x253240));

let currentModel = null;
const loader = new GLTFLoader();

addEventListener('message', (event) => {
  const data = event.data;
  if (!data || !(data.buffer instanceof ArrayBuffer)) return;
  msg.textContent = 'Parsing binary GLB…';
  loader.parse(data.buffer, '', (gltf) => {
    if (currentModel) scene.remove(currentModel);
    const root = gltf.scene || gltf.scenes[0];
    if (!root) { msg.textContent = 'GLB contained no scene.'; return; }
    const box = new THREE.Box3().setFromObject(root);
    const size = box.getSize(new THREE.Vector3());
    const center = box.getCenter(new THREE.Vector3());
    const maxDim = Math.max(size.x, size.y, size.z, 0.001);
    const fitScale = 1.4 / maxDim;
    root.position.sub(center);
    const holder = new THREE.Group();
    holder.add(root);
    holder.scale.setScalar(fitScale);
    if (data.threejs) {
      holder.scale.multiplyScalar(Number(data.threejs.scale || 1));
      if (Array.isArray(data.threejs.rotation) && data.threejs.rotation.length === 3) {
        const rad = Math.PI / 180;
        holder.rotation.set(
          Number(data.threejs.rotation[0] || 0) * rad,
          Number(data.threejs.rotation[1] || 0) * rad,
          Number(data.threejs.rotation[2] || 0) * rad
        );
      }
    }
    scene.add(holder);
    currentModel = holder;
    controls.target.set(0, 0, 0);
    controls.update();
    msg.textContent = 'Drag to orbit · Scroll to zoom · Preview ready';
  }, () => {
    msg.textContent = 'Failed to parse GLB geometry.';
  });
});

addEventListener('resize', () => {
  camera.aspect = innerWidth / innerHeight;
  camera.updateProjectionMatrix();
  renderer.setSize(innerWidth, innerHeight);
});

(function tick() {
  requestAnimationFrame(tick);
  if (currentModel) currentModel.rotation.y += 0.006;
  controls.update();
  renderer.render(scene, camera);
})();
<\/script></body></html>`;

async function openGlbPreview(rawPath, titleLabel, threejsMeta) {
  const canonical = String(rawPath || '').trim();
  if (!canonical || !canonical.toLowerCase().endsWith('.glb')) {
    statusEl.textContent = 'No .glb model path is configured for this item.';
    return;
  }
  glbPreviewHeading.textContent = `3D .glb Preview — ${titleLabel}`;
  glbPreviewMeta.textContent = `Loading ${canonical} inside cookie-isolated sandbox…`;
  glbPreviewPanel.hidden = false;
  glbPreviewPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

  const candidates = [canonical];
  const localAlt = resolveGeneticUrl(canonical, 'glb');
  if (localAlt !== canonical) candidates.push(localAlt);

  let buffer = null;
  let loadedFrom = '';
  for (const url of candidates) {
    try {
      const r = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
      if (r.ok) {
        buffer = await r.arrayBuffer();
        loadedFrom = url;
        break;
      }
    } catch {
      // Try next fallback candidate
    }
  }
  if (!buffer) {
    glbPreviewMeta.textContent = `3D model file not found at ${candidates.join(' or ')}.`;
    return;
  }

  const sendPayload = () => {
    try {
      glbPreviewFrame.contentWindow.postMessage({ buffer, threejs: threejsMeta || null }, '*', [buffer]);
      glbPreviewMeta.textContent = `Loaded ${(buffer.byteLength / 1024).toFixed(1)} KB from ${loadedFrom}`;
    } catch {
      glbPreviewMeta.textContent = 'Unable to pass GLB buffer to preview frame.';
    }
  };

  if (glbPreviewFrame.dataset.ready === '1') {
    sendPayload();
  } else {
    glbPreviewFrame.addEventListener('load', () => {
      glbPreviewFrame.dataset.ready = '1';
      sendPayload();
    }, { once: true });
    glbPreviewFrame.srcdoc = ISOLATED_VIEWER_SRCDOC;
  }
}

async function fetchCsrf(action) {
  const res = await fetch('/api/owner-control/v1/genetic/csrf.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action }),
  });
  const body = await res.json();
  if (!res.ok || body.success !== true || typeof body.csrf_token !== 'string') {
    throw new Error(body.error || 'csrf_unavailable');
  }
  return body.csrf_token;
}

function readThreejsFromForm() {
  if (!useThreejsMeta || !useThreejsMeta.checked) return null;
  return {
    socket: threejsSocket.value,
    scale: Number(threejsScale.value || 1),
    offset: [Number(threejsOffX.value || 0), Number(threejsOffY.value || 0), Number(threejsOffZ.value || 0)],
    rotation: [Number(threejsRotX.value || 0), Number(threejsRotY.value || 0), Number(threejsRotZ.value || 0)],
  };
}

function openEditor(item) {
  if (!editorPanel) return;
  pendingSave = null;
  if (item === null) {
    editingCatalogId = null;
    editingFingerprint = null;
    editorHeading.textContent = 'Create New Genetic Item (Starts Hidden Draft)';
    editCatalogId.value = 'New (Auto)';
    editTraitType.value = 'Accessories';
    editTraitType.disabled = false;
    editTraitValue.value = '';
    editTraitValue.disabled = false;
    identityNotice.textContent = 'New items start as Inactive + Hidden Draft until you verify 2D/3D previews and activate them.';
    editDisplayTitle.value = '';
    editDescription.value = '';
    editRarityTier.value = 'uncommon';
    editRarityCount.value = '0';
    editBasePrice.value = '250000';
    editImageType.value = 'glb';
    editSortOrder.value = '0';
    editIsActive.value = '0';
    editIsVisible.value = '0';
    editImagePath.value = '';
    editPreviewPath.value = '';
    useThreejsMeta.checked = false;
    threejsSocket.value = 'auto';
    threejsScale.value = '1';
    threejsOffX.value = '0'; threejsOffY.value = '0'; threejsOffZ.value = '0';
    threejsRotX.value = '0'; threejsRotY.value = '0'; threejsRotZ.value = '0';
  } else {
    editingCatalogId = item.catalog_id;
    editingFingerprint = item.edit_fingerprint;
    editorHeading.textContent = `Edit Genetic Item #${item.catalog_id} — ${item.display_title}`;
    editCatalogId.value = String(item.catalog_id);
    editTraitType.value = item.trait_type;
    editTraitType.disabled = true;
    editTraitValue.value = item.trait_value;
    editTraitValue.disabled = true;
    identityNotice.textContent = 'Trait Type and Trait Value are locked on existing items so owned player Genetic Items stay consistent.';
    editDisplayTitle.value = item.display_title;
    editDescription.value = item.description;
    editRarityTier.value = item.rarity_tier;
    editRarityCount.value = String(item.rarity_count);
    editBasePrice.value = String(item.base_price_dspoinc);
    editImageType.value = item.image_type;
    editSortOrder.value = String(item.sort_order);
    editIsActive.value = item.is_active ? '1' : '0';
    editIsVisible.value = item.is_visible ? '1' : '0';
    editImagePath.value = item.image_path;
    editPreviewPath.value = item.preview_path;
    if (item.threejs) {
      useThreejsMeta.checked = true;
      threejsSocket.value = item.threejs.socket || 'auto';
      threejsScale.value = String(item.threejs.scale ?? 1);
      threejsOffX.value = String(item.threejs.offset?.[0] ?? 0);
      threejsOffY.value = String(item.threejs.offset?.[1] ?? 0);
      threejsOffZ.value = String(item.threejs.offset?.[2] ?? 0);
      threejsRotX.value = String(item.threejs.rotation?.[0] ?? 0);
      threejsRotY.value = String(item.threejs.rotation?.[1] ?? 0);
      threejsRotZ.value = String(item.threejs.rotation?.[2] ?? 0);
    } else {
      useThreejsMeta.checked = false;
    }
  }
  updateSlugHint();
  render2dPreview(editPreviewPath.value);
  editorPanel.hidden = false;
  editorPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

async function handleAssetUpload(kind) {
  const inputEl = kind === 'glb' ? glbFileInput : previewFileInput;
  const btnEl = kind === 'glb' ? uploadGlbBtn : uploadPreviewBtn;
  const file = inputEl?.files?.[0];
  if (!file) {
    statusEl.textContent = `Choose a ${kind === 'glb' ? '.glb model' : '2D preview image'} file first.`;
    return;
  }
  btnEl.disabled = true;
  statusEl.textContent = `Uploading ${kind === 'glb' ? '3D .glb' : '2D preview'} asset…`;
  try {
    const token = await fetchCsrf('asset_upload');
    const fd = new FormData();
    fd.append('asset', file);
    fd.append('trait_type', editTraitType.value);
    fd.append('asset_kind', kind);
    fd.append('slug', makeSlug(editTraitValue.value || editDisplayTitle.value || file.name.replace(/\.[^.]+$/, '')));
    const res = await fetch('/api/owner-control/v1/genetic/asset-upload.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': token },
      body: fd,
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || typeof body.public_path !== 'string') {
      throw new Error(body.error || 'asset_upload_failed');
    }
    if (kind === 'glb') {
      editImagePath.value = body.public_path;
      editImageType.value = 'glb';
      const info = body.glb_summary ? ` (${body.glb_summary.mesh_count} meshes, ${(body.glb_summary.byte_length / 1024).toFixed(1)} KB)` : '';
      statusEl.textContent = `Uploaded 3D .glb to ${body.public_path}${info}. Remember to save the catalog item.`;
    } else {
      editPreviewPath.value = body.public_path;
      render2dPreview(body.public_path);
      statusEl.textContent = `Uploaded 2D preview to ${body.public_path}. Remember to save the catalog item.`;
    }
    pendingSave = null;
  } catch (err) {
    statusEl.textContent = `Asset upload rejected: ${err.message}`;
  } finally {
    btnEl.disabled = false;
  }
}

async function handleSaveSubmit(event) {
  event.preventDefault();
  const payload = {
    catalog_id: editingCatalogId,
    display_title: editDisplayTitle.value.trim(),
    description: editDescription.value.trim(),
    rarity_tier: editRarityTier.value,
    rarity_count: Number(editRarityCount.value || 0),
    base_price_dspoinc: Number(editBasePrice.value || 0),
    sort_order: Number(editSortOrder.value || 0),
    image_type: editImageType.value,
    image_path: editImagePath.value.trim(),
    preview_path: editPreviewPath.value.trim(),
    is_active: Number(editIsActive.value),
    is_visible: Number(editIsVisible.value),
    threejs: readThreejsFromForm(),
  };
  if (editingCatalogId === null) {
    payload.trait_type = editTraitType.value;
    payload.trait_value = editTraitValue.value.trim();
  } else {
    payload.expected_fingerprint = editingFingerprint;
  }
  if (!payload.display_title || (editingCatalogId === null && !payload.trait_value)) {
    statusEl.textContent = 'Display Title and Trait Value are required.';
    return;
  }
  if (payload.is_active === 1 && payload.is_visible === 1 && (!payload.preview_path || (payload.image_type === 'glb' && !payload.image_path.toLowerCase().endsWith('.glb')))) {
    statusEl.textContent = 'Live visible items require a 2D preview path (and a .glb path when image_type is glb). Keep as draft while uploading.';
    return;
  }

  const sig = JSON.stringify(payload);
  if (!pendingSave || pendingSave.sig !== sig) {
    pendingSave = { sig, key: randomKey() };
  }
  const verb = editingCatalogId === null ? `create Genetic item "${payload.display_title}"` : `update Genetic item #${editingCatalogId}`;
  if (!confirm(`Confirm: ${verb} (${payload.base_price_dspoinc.toLocaleString('en-US')} dSPOINC, Active=${payload.is_active}, Visible=${payload.is_visible})?`)) {
    pendingSave = null;
    return;
  }

  saveGeneticBtn.disabled = true;
  statusEl.textContent = 'Saving Genetic catalog item…';
  try {
    const token = await fetchCsrf('save');
    const res = await fetch('/api/owner-control/v1/genetic/item-save.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify({ ...payload, idempotency_key: pendingSave.key }),
    });
    const body = await res.json();
    if (!res.ok || body.success !== true) {
      throw new Error(body.error || 'genetic_save_failed');
    }
    pendingSave = null;
    editorPanel.hidden = true;
    await loadCatalog();
    statusEl.textContent = `Saved Genetic catalog item #${body.item.catalog_id} (${body.item.display_title}) · audit #${body.audit_id}.`;
  } catch (err) {
    statusEl.textContent = err.message === 'version_conflict'
      ? 'This item changed since you opened it. Reload the catalog and review the latest values before editing again.'
      : `Not confirmed (${err.message}). Retry unchanged values to safely reuse the request key.`;
  } finally {
    saveGeneticBtn.disabled = false;
  }
}

async function handleToggle(item, btn) {
  const makeLive = !(item.is_active && item.is_visible);
  const nextActive = makeLive ? 1 : 0;
  const nextVisible = makeLive ? 1 : 0;
  const sig = `${item.catalog_id}:${nextActive}:${nextVisible}`;
  if (!confirm(`${makeLive ? 'Publish live' : 'Hide from shop'} Genetic item #${item.catalog_id} (${item.display_title})?`)) {
    pendingToggleKeys.delete(sig);
    return;
  }
  const key = pendingToggleKeys.get(sig) || randomKey();
  pendingToggleKeys.set(sig, key);
  btn.disabled = true;
  statusEl.textContent = 'Updating Genetic catalog visibility…';
  try {
    const token = await fetchCsrf('toggle');
    const res = await fetch('/api/owner-control/v1/genetic/item-toggle.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify({
        catalog_id: item.catalog_id,
        is_active: nextActive,
        is_visible: nextVisible,
        idempotency_key: key,
      }),
    });
    const body = await res.json();
    if (!res.ok || body.success !== true) {
      throw new Error(body.error || 'toggle_failed');
    }
    pendingToggleKeys.delete(sig);
    await loadCatalog();
    statusEl.textContent = `Genetic item #${item.catalog_id} updated.`;
  } catch (err) {
    btn.disabled = false;
    statusEl.textContent = `Visibility change failed (${err.message}).`;
  }
}

function buildCard(item) {
  const card = document.createElement('article');
  card.className = 'card';

  const previewUrl = item.preview_path;
  if (previewUrl) {
    const img = document.createElement('img');
    img.className = 'media';
    img.alt = '';
    img.src = previewUrl;
    const altUrl = resolveGeneticUrl(previewUrl, 'preview');
    img.addEventListener('error', () => {
      if (altUrl !== previewUrl) {
        img.src = altUrl;
      } else {
        const fb = document.createElement('p');
        fb.className = 'fallback';
        fb.textContent = 'Preview unavailable';
        img.replaceWith(fb);
      }
    }, { once: true });
    card.append(img);
  } else {
    const fb = document.createElement('p');
    fb.className = 'fallback';
    fb.textContent = 'No 2D preview';
    card.append(fb);
  }

  const copy = document.createElement('div');
  copy.className = 'copy';

  const h2 = document.createElement('h2');
  h2.textContent = `#${item.catalog_id} · ${item.display_title}`;
  copy.append(h2);

  const badges = document.createElement('div');
  const liveBadge = document.createElement('span');
  const isLive = item.is_active && item.is_visible;
  liveBadge.className = `badge ${isLive ? 'live' : 'draft'}`;
  liveBadge.textContent = isLive ? 'LIVE IN SHOP' : 'DRAFT / HIDDEN';
  badges.append(liveBadge);
  if (item.image_type === 'glb') {
    const glbBadge = document.createElement('span');
    glbBadge.className = 'badge glb';
    glbBadge.textContent = '3D GLB';
    badges.append(glbBadge);
  }
  copy.append(badges);

  const m1 = document.createElement('p');
  m1.className = 'meta';
  m1.textContent = `${item.trait_type} · ${item.trait_value} · ${item.rarity_tier}`;
  copy.append(m1);

  const m2 = document.createElement('p');
  m2.className = 'meta';
  m2.textContent = `Base price: ${Number(item.base_price_dspoinc).toLocaleString('en-US')} dSPOINC · Origin: ${item.source_origin}`;
  copy.append(m2);

  if (item.threejs) {
    const m3 = document.createElement('p');
    m3.className = 'meta';
    m3.textContent = `3D socket: ${item.threejs.socket} · scale ${item.threejs.scale}`;
    copy.append(m3);
  }

  const actions = document.createElement('div');
  actions.className = 'actions';
  if (item.image_type === 'glb' && item.image_path) {
    const spinBtn = document.createElement('button');
    spinBtn.type = 'button';
    spinBtn.textContent = 'Spin 3D .glb';
    spinBtn.addEventListener('click', () => openGlbPreview(item.image_path, item.display_title, item.threejs));
    actions.append(spinBtn);
  }
  if (writeEnabled) {
    const editBtn = document.createElement('button');
    editBtn.type = 'button';
    editBtn.textContent = 'Edit';
    editBtn.addEventListener('click', () => openEditor(item));
    actions.append(editBtn);

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.textContent = isLive ? 'Hide Draft' : 'Publish Live';
    toggleBtn.addEventListener('click', () => handleToggle(item, toggleBtn));
    actions.append(toggleBtn);
  }
  copy.append(actions);
  card.append(copy);
  return card;
}

async function loadCatalog() {
  const params = new URLSearchParams({
    trait_type: typeFilter.value,
    rarity_tier: rarityFilter.value,
    image_type: mediaFilter.value,
    visibility: visFilter.value,
    limit: '200',
  });
  const search = searchFilter.value.trim();
  if (search !== '') params.set('search', search);

  try {
    const res = await fetch('/api/owner-control/v1/genetic/items.php?' + params.toString(), {
      credentials: 'same-origin',
      cache: 'no-store',
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || !Array.isArray(body.items)) {
      throw new Error(body.error || 'catalog_load_failed');
    }
    document.getElementById('statTotal').textContent = String(body.summary.total);
    document.getElementById('statLive').textContent = String(body.summary.live);
    document.getElementById('statGlb').textContent = String(body.summary.glb);
    document.getElementById('statCustom').textContent = String(body.summary.owner_created);

    const frag = document.createDocumentFragment();
    body.items.forEach((item) => frag.append(buildCard(item)));
    cardsEl.replaceChildren(frag);
    statusEl.textContent = `Loaded ${body.items.length} Genetic catalog item(s).`;
  } catch (err) {
    cardsEl.replaceChildren();
    statusEl.textContent = `Genetic catalog unavailable (${err.message}).`;
  }
}

reloadBtn.addEventListener('click', loadCatalog);
[typeFilter, rarityFilter, mediaFilter, visFilter].forEach((el) => el.addEventListener('change', loadCatalog));
searchFilter.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); loadCatalog(); } });
closeGlbPreviewBtn.addEventListener('click', () => { glbPreviewPanel.hidden = true; });
if (newBtn) newBtn.addEventListener('click', () => openEditor(null));
if (cancelEditBtn) cancelEditBtn.addEventListener('click', () => { pendingSave = null; editorPanel.hidden = true; });
if (editTraitType) editTraitType.addEventListener('change', updateSlugHint);
if (editTraitValue) editTraitValue.addEventListener('input', updateSlugHint);
if (editDisplayTitle) editDisplayTitle.addEventListener('input', updateSlugHint);
if (editPreviewPath) editPreviewPath.addEventListener('input', () => render2dPreview(editPreviewPath.value));
if (preview3dEditorBtn) preview3dEditorBtn.addEventListener('click', () => openGlbPreview(editImagePath.value, editDisplayTitle.value || 'Draft GLB', readThreejsFromForm()));
if (uploadGlbBtn) uploadGlbBtn.addEventListener('click', () => handleAssetUpload('glb'));
if (uploadPreviewBtn) uploadPreviewBtn.addEventListener('click', () => handleAssetUpload('preview'));
if (geneticForm) {
  geneticForm.addEventListener('input', () => { pendingSave = null; });
  geneticForm.addEventListener('submit', handleSaveSubmit);
}

loadCatalog();
</script>
</body>
</html>
