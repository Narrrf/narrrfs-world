<?php
declare(strict_types=1);

define('NARRRFS_SESSION_READ_ONLY', true);

require_once __DIR__ . '/../../api/config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.store_management.ui.v1');

$writeEnabled = getenv('NARRRFS_OWNER_STORE_MANAGEMENT_WRITE_ENABLED') === '1';
$uploadEnabled = getenv('NARRRFS_OWNER_STORE_MANAGEMENT_UPLOAD_ENABLED') === '1';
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
<title>Owner Control — Store Management</title>
<style>
  :root { color-scheme: dark; font-family: system-ui, sans-serif; }
  body { margin: 0; background: #111820; color: #f4f7fb; padding: 24px; line-height: 1.45; }
  main { max-width: 1180px; margin: auto; }
  a { color: #f6cc65; }
  .lede { color: #b8c6d2; }
  .nav { margin-bottom: 14px; font-size: .95rem; }
  .summary { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); margin: 16px 0; }
  .stat { background: #18232e; border: 1px solid #33404c; border-radius: 10px; padding: 12px 14px; }
  .stat strong { display: block; font-size: 1.35rem; color: #f6cc65; }
  .toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin: 16px 0; }
  .toolbar label { display: flex; flex-direction: column; gap: 4px; font-size: .9rem; color: #b8c6d2; }
  input, select, textarea, button { font: inherit; padding: 8px 10px; border-radius: 8px; border: 1px solid #3c4d5d; background: #0e151d; color: #f4f7fb; }
  button { cursor: pointer; background: #223242; border-color: #496075; }
  button.primary { background: #f6cc65; color: #111820; border-color: #f6cc65; font-weight: 600; }
  button:disabled { opacity: .55; cursor: not-allowed; }
  #status { min-height: 1.4em; padding: 11px 14px; border-left: 3px solid #f6cc65; background: #18232e; border-radius: 6px; }
  .panel { background: #18232e; border: 1px solid #496075; border-radius: 12px; padding: 18px; margin: 18px 0; }
  .form-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
  .form-grid .full { grid-column: 1 / -1; }
  .panel label { display: flex; flex-direction: column; gap: 5px; font-size: .9rem; color: #b8c6d2; }
  .upload-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 8px; }
  .preview-box { width: 120px; height: 120px; background: #0d141c; border: 1px solid #33404c; border-radius: 10px; display: grid; place-items: center; overflow: hidden; color: #8da0b2; font-size: .8rem; text-align: center; }
  .preview-box img { width: 100%; height: 100%; object-fit: contain; }
  .cards { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(265px, 1fr)); margin-top: 20px; }
  .card { background: #1b2530; border: 1px solid #33404c; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
  .media { display: block; width: 100%; height: 165px; object-fit: contain; background: #0d141c; }
  .fallback { display: grid; place-items: center; width: 100%; height: 165px; margin: 0; background: #0d141c; color: #8da0b2; font-size: .9rem; }
  .copy { padding: 15px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
  .copy h2 { margin: 0; font-size: 1.08rem; }
  .meta { margin: 0; color: #b8c6d2; font-size: .9rem; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: .78rem; font-weight: 600; width: fit-content; }
  .badge.active { background: #194d33; color: #9cf2bf; }
  .badge.inactive { background: #4a2328; color: #f8b4bc; }
  .actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: auto; padding-top: 8px; }
</style>
</head>
<body>
<main>
  <p class="nav">
    <a href="/owner-control/v1/index.php">← Owner Control</a>
    <?php if ($playerAdjustmentsAvailable): ?> · <a href="/owner-control/v1/player-adjustments.php">Player Adjustments &amp; Gifts</a><?php endif; ?>
  </p>
  <h1>Store Management</h1>
  <p class="lede">Owner-only Store catalog workspace for <code>tbl_store_items</code>. Create new Store items, edit prices in dSPOINC, upload Store art, and toggle availability without hard-deleting history.</p>

  <section class="summary" aria-label="Store catalog summary">
    <div class="stat"><span>Total Items</span><strong id="statTotal">—</strong></div>
    <div class="stat"><span>Active</span><strong id="statActive">—</strong></div>
    <div class="stat"><span>Inactive</span><strong id="statInactive">—</strong></div>
    <div class="stat"><span>Active Low Stock (≤ 5)</span><strong id="statLowStock">—</strong></div>
  </section>

  <div class="toolbar">
    <label>Search
      <input id="searchInput" type="search" maxlength="120" placeholder="ID, name, description…">
    </label>
    <label>Status
      <select id="statusFilter">
        <option value="all">All items</option>
        <option value="active">Active only</option>
        <option value="inactive">Inactive only</option>
      </select>
    </label>
    <button id="reloadBtn" type="button">Reload</button>
    <?php if ($writeEnabled): ?>
      <button id="newItemBtn" type="button" class="primary">+ New Store Item</button>
    <?php endif; ?>
  </div>

  <p id="status" role="status" aria-live="polite">Loading Store catalog…</p>

  <?php if ($writeEnabled): ?>
  <section id="editorPanel" class="panel" hidden aria-label="Store item editor">
    <h2 id="editorHeading">Create Store Item</h2>
    <form id="itemForm">
      <div class="form-grid">
        <label>Item ID
          <input id="editItemId" type="text" readonly value="New (Auto)">
        </label>
        <label>Item Name *
          <input id="editItemName" type="text" maxlength="160" required>
        </label>
        <label>Price (dSPOINC) *
          <input id="editPrice" type="number" min="1" max="1000000000" step="1" required>
        </label>
        <label>Stock Quantity *
          <input id="editQuantity" type="number" min="0" max="1000000000" step="1" value="0" required>
        </label>
        <label>Status
          <select id="editIsActive">
            <option value="0">Inactive (Draft / Hidden)</option>
            <option value="1">Active (Live in Store)</option>
          </select>
        </label>
        <label class="full">Description *
          <textarea id="editDescription" rows="3" maxlength="2000" required></textarea>
        </label>
        <label class="full">Image Path / URL
          <input id="editImageUrl" type="text" maxlength="500" placeholder="/public/store-items/...">
        </label>
      </div>
      <div class="upload-row">
        <div id="editImagePreview" class="preview-box">No image</div>
        <?php if ($uploadEnabled): ?>
          <div>
            <input id="imageFileInput" type="file" accept="image/png,image/jpeg,image/webp">
            <button id="uploadImageBtn" type="button">Upload Image</button>
            <p class="meta">PNG, JPEG, or WEBP · max 2 MB · stored persistently under <code>/public/store-items/</code>.</p>
          </div>
        <?php endif; ?>
      </div>
      <div class="upload-row" style="margin-top: 14px;">
        <button id="saveItemBtn" type="submit" class="primary">Save Store Item</button>
        <button id="cancelEditBtn" type="button">Cancel</button>
      </div>
    </form>
  </section>
  <?php endif; ?>

  <section id="cards" class="cards" aria-label="Store catalog items"></section>
</main>
<script>
'use strict';

const writeEnabled = <?= $writeEnabled ? 'true' : 'false' ?>;
const uploadEnabled = <?= $uploadEnabled ? 'true' : 'false' ?>;
const statusEl = document.getElementById('status');
const cardsEl = document.getElementById('cards');
const searchInput = document.getElementById('searchInput');
const statusFilter = document.getElementById('statusFilter');
const reloadBtn = document.getElementById('reloadBtn');
const newItemBtn = document.getElementById('newItemBtn');
const editorPanel = document.getElementById('editorPanel');
const editorHeading = document.getElementById('editorHeading');
const itemForm = document.getElementById('itemForm');
const editItemId = document.getElementById('editItemId');
const editItemName = document.getElementById('editItemName');
const editPrice = document.getElementById('editPrice');
const editQuantity = document.getElementById('editQuantity');
const editIsActive = document.getElementById('editIsActive');
const editDescription = document.getElementById('editDescription');
const editImageUrl = document.getElementById('editImageUrl');
const editImagePreview = document.getElementById('editImagePreview');
const imageFileInput = document.getElementById('imageFileInput');
const uploadImageBtn = document.getElementById('uploadImageBtn');
const saveItemBtn = document.getElementById('saveItemBtn');
const cancelEditBtn = document.getElementById('cancelEditBtn');

let editingItemId = null;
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

function resolveImageUrl(raw) {
  const val = String(raw || '').trim();
  if (!val) return '';
  if (/^https?:\/\//i.test(val) || val.startsWith('/')) return val;
  if (/^img\//i.test(val)) {
    return isLocalHost() ? '/public/' + val : '/' + val;
  }
  return '';
}

function renderPreviewBox(rawUrl) {
  if (!editImagePreview) return;
  editImagePreview.replaceChildren();
  const src = resolveImageUrl(rawUrl);
  if (!src) {
    editImagePreview.textContent = 'No image';
    return;
  }
  const img = document.createElement('img');
  img.alt = '';
  img.src = src;
  img.addEventListener('error', () => {
    editImagePreview.replaceChildren('Unavailable');
  }, { once: true });
  editImagePreview.append(img);
}

async function fetchCsrf(action) {
  const res = await fetch('/api/owner-control/v1/store/csrf.php', {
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

function openEditor(item) {
  if (!editorPanel) return;
  pendingSave = null;
  if (item === null) {
    editingItemId = null;
    editingFingerprint = null;
    editorHeading.textContent = 'Create Store Item (Starts Inactive Draft)';
    editItemId.value = 'New (Auto)';
    editItemName.value = '';
    editDescription.value = '';
    editPrice.value = '100000';
    editQuantity.value = '0';
    editIsActive.value = '0';
    editImageUrl.value = '';
  } else {
    editingItemId = item.item_id;
    editingFingerprint = item.edit_fingerprint;
    editorHeading.textContent = `Edit Store Item #${item.item_id}`;
    editItemId.value = String(item.item_id);
    editItemName.value = item.item_name;
    editDescription.value = item.description;
    editPrice.value = String(item.price);
    editQuantity.value = String(item.quantity);
    editIsActive.value = item.is_active ? '1' : '0';
    editImageUrl.value = item.image_url;
  }
  renderPreviewBox(editImageUrl.value);
  editorPanel.hidden = false;
  editorPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeEditor() {
  if (!editorPanel) return;
  pendingSave = null;
  editorPanel.hidden = true;
}

async function handleImageUpload() {
  const file = imageFileInput?.files?.[0];
  if (!file) {
    statusEl.textContent = 'Choose a PNG, JPEG, or WEBP file before uploading.';
    return;
  }
  uploadImageBtn.disabled = true;
  statusEl.textContent = 'Uploading Store item image…';
  try {
    const token = await fetchCsrf('media_upload');
    const fd = new FormData();
    fd.append('image', file);
    const res = await fetch('/api/owner-control/v1/store/media-upload.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': token },
      body: fd,
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || typeof body.image_url !== 'string') {
      throw new Error(body.error || 'upload_failed');
    }
    editImageUrl.value = body.image_url;
    renderPreviewBox(body.image_url);
    pendingSave = null;
    statusEl.textContent = `Uploaded Store art: ${body.image_url}. Click Save Store Item to bind it.`;
  } catch (err) {
    statusEl.textContent = `Image upload failed: ${err.message}`;
  } finally {
    uploadImageBtn.disabled = false;
  }
}

async function handleSaveSubmit(event) {
  event.preventDefault();
  const payload = {
    item_id: editingItemId,
    item_name: editItemName.value.trim(),
    description: editDescription.value.trim(),
    price: Number(editPrice.value),
    quantity: Number(editQuantity.value),
    image_url: editImageUrl.value.trim(),
    is_active: Number(editIsActive.value),
  };
  if (editingItemId !== null) payload.expected_fingerprint = editingFingerprint;
  if (!payload.item_name || !payload.description || !Number.isSafeInteger(payload.price) || payload.price < 1 || !Number.isSafeInteger(payload.quantity) || payload.quantity < 0) {
    statusEl.textContent = 'Enter a valid item name, description, positive price, and non-negative quantity.';
    return;
  }
  const sig = JSON.stringify(payload);
  if (!pendingSave || pendingSave.sig !== sig) {
    pendingSave = { sig, key: randomKey() };
  }
  const actionLabel = editingItemId === null ? 'create new Store item' : `update Store item #${editingItemId}`;
  if (!confirm(`Confirm: ${actionLabel} "${payload.item_name}" (${payload.price.toLocaleString('en-US')} dSPOINC, ${payload.is_active === 1 ? 'Active' : 'Inactive'})?`)) {
    pendingSave = null;
    return;
  }

  saveItemBtn.disabled = true;
  statusEl.textContent = 'Saving Store item…';
  try {
    const token = await fetchCsrf('save');
    const res = await fetch('/api/owner-control/v1/store/item-save.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify({ ...payload, idempotency_key: pendingSave.key }),
    });
    const body = await res.json();
    if (!res.ok || body.success !== true) {
      throw new Error(body.error || 'store_save_failed');
    }
    pendingSave = null;
    closeEditor();
    await loadItems();
    statusEl.textContent = `Saved Store item #${body.item.item_id} (${body.item.item_name}) · audit #${body.audit_id}.`;
  } catch (err) {
    statusEl.textContent = err.message === 'version_conflict'
      ? 'This item changed since you opened it. Reload the catalog and review the latest values before editing again.'
      : `Not confirmed (${err.message}). Retry unchanged values to safely reuse the request key.`;
  } finally {
    saveItemBtn.disabled = false;
  }
}

async function handleToggle(item, btn) {
  const nextActive = item.is_active ? 0 : 1;
  const targetSig = `${item.item_id}:${nextActive}`;
  if (!confirm(`${nextActive === 1 ? 'Activate' : 'Deactivate'} Store item #${item.item_id} (${item.item_name})?`)) {
    pendingToggleKeys.delete(targetSig);
    return;
  }
  const key = pendingToggleKeys.get(targetSig) || randomKey();
  pendingToggleKeys.set(targetSig, key);
  btn.disabled = true;
  statusEl.textContent = 'Updating Store item status…';
  try {
    const token = await fetchCsrf('toggle');
    const res = await fetch('/api/owner-control/v1/store/item-toggle.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify({ item_id: item.item_id, is_active: nextActive, idempotency_key: key }),
    });
    const body = await res.json();
    if (!res.ok || body.success !== true) {
      throw new Error(body.error || 'toggle_failed');
    }
    pendingToggleKeys.delete(targetSig);
    await loadItems();
    statusEl.textContent = `Store item #${item.item_id} is now ${body.item.is_active ? 'Active' : 'Inactive'}.`;
  } catch (err) {
    btn.disabled = false;
    statusEl.textContent = `Status change failed (${err.message}). Retry uses the same request key.`;
  }
}

function buildCard(item) {
  const card = document.createElement('article');
  card.className = 'card';

  const imgSrc = resolveImageUrl(item.image_url);
  if (imgSrc) {
    const img = document.createElement('img');
    img.className = 'media';
    img.alt = '';
    img.src = imgSrc;
    img.addEventListener('error', () => {
      const fb = document.createElement('p');
      fb.className = 'fallback';
      fb.textContent = 'No image file';
      img.replaceWith(fb);
    }, { once: true });
    card.append(img);
  } else {
    const fb = document.createElement('p');
    fb.className = 'fallback';
    fb.textContent = 'No image';
    card.append(fb);
  }

  const copy = document.createElement('div');
  copy.className = 'copy';

  const title = document.createElement('h2');
  title.textContent = `#${item.item_id} · ${item.item_name}`;
  copy.append(title);

  const badge = document.createElement('span');
  badge.className = `badge ${item.is_active ? 'active' : 'inactive'}`;
  badge.textContent = item.is_active ? 'ACTIVE' : 'INACTIVE';
  copy.append(badge);

  const metaPrice = document.createElement('p');
  metaPrice.className = 'meta';
  metaPrice.textContent = `Price: ${Number(item.price).toLocaleString('en-US')} dSPOINC · Stock: ${Number(item.quantity).toLocaleString('en-US')}`;
  copy.append(metaPrice);

  const desc = document.createElement('p');
  desc.className = 'meta';
  desc.textContent = item.description || '(No description)';
  copy.append(desc);

  if (writeEnabled) {
    const actions = document.createElement('div');
    actions.className = 'actions';

    const editBtn = document.createElement('button');
    editBtn.type = 'button';
    editBtn.textContent = 'Edit';
    editBtn.addEventListener('click', () => openEditor(item));
    actions.append(editBtn);

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.textContent = item.is_active ? 'Deactivate' : 'Activate';
    toggleBtn.addEventListener('click', () => handleToggle(item, toggleBtn));
    actions.append(toggleBtn);

    copy.append(actions);
  }

  card.append(copy);
  return card;
}

async function loadItems() {
  const params = new URLSearchParams({
    status: statusFilter.value,
    limit: '200',
  });
  const search = searchInput.value.trim();
  if (search !== '') params.set('search', search);

  try {
    const res = await fetch('/api/owner-control/v1/store/items.php?' + params.toString(), {
      credentials: 'same-origin',
      cache: 'no-store',
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || !Array.isArray(body.items)) {
      throw new Error(body.error || 'store_load_failed');
    }
    document.getElementById('statTotal').textContent = String(body.summary.total);
    document.getElementById('statActive').textContent = String(body.summary.active);
    document.getElementById('statInactive').textContent = String(body.summary.inactive);
    document.getElementById('statLowStock').textContent = String(body.summary.low_stock);

    const frag = document.createDocumentFragment();
    body.items.forEach((item) => frag.append(buildCard(item)));
    cardsEl.replaceChildren(frag);
    statusEl.textContent = `Loaded ${body.items.length} Store item(s).`;
  } catch (err) {
    cardsEl.replaceChildren();
    statusEl.textContent = `Store catalog unavailable (${err.message}).`;
  }
}

reloadBtn.addEventListener('click', loadItems);
statusFilter.addEventListener('change', loadItems);
searchInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); loadItems(); } });
if (newItemBtn) newItemBtn.addEventListener('click', () => openEditor(null));
if (cancelEditBtn) cancelEditBtn.addEventListener('click', closeEditor);
if (itemForm) {
  itemForm.addEventListener('input', () => { pendingSave = null; });
  itemForm.addEventListener('submit', handleSaveSubmit);
}
if (editImageUrl) editImageUrl.addEventListener('input', () => renderPreviewBox(editImageUrl.value));
if (uploadImageBtn) uploadImageBtn.addEventListener('click', handleImageUpload);

loadItems();
</script>
</body>
</html>
