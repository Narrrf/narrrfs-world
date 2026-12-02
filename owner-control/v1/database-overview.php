<?php
declare(strict_types=1);

// Owner Control Database Overview UI. Presentation only; all facts come from
// the separate fixed read-only endpoint and all snapshot authority stays server-side.
define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__ . '/../../api/config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.database_overview.ui.v1');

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
<title>Owner Control — Database Overview</title>
<style>
  :root {color-scheme:dark;font-family:system-ui,sans-serif}
  body {margin:0;background:#111820;color:#f4f7fb;padding:24px}
  main {max-width:1100px;margin:auto} a {color:#f6cc65}
  .grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:22px 0}
  .card,.panel {background:#1b2530;border:1px solid #33404c;border-radius:12px;padding:18px}
  .label,.note {color:#b8c6d2}.value {font-size:1.6rem;font-weight:750;margin-top:8px}
  button {background:#f6cc65;color:#111820;border:0;border-radius:8px;padding:10px 14px;font-weight:750;cursor:pointer}
  button:disabled {cursor:not-allowed;opacity:.55}.tables {display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0;padding:0;list-style:none}
  .tables li {background:#111820;border:1px solid #33404c;border-radius:999px;padding:5px 9px;font-size:.85rem}
</style>
</head>
<body>
<main>
  <p><a href="/owner-control/v1/index.php">← Owner Control</a></p>
  <h1>Database Overview</h1>
  <p class="note">Owner-only structure metadata. This page never exposes table contents, arbitrary SQL, upload, restore, or database replacement.</p>
  <p id="status" role="status">Loading read-only database metadata…</p>
  <section id="metrics" class="grid" aria-label="Database metrics"></section>
  <section class="panel" aria-labelledby="snapshot-heading">
    <h2 id="snapshot-heading">Verified snapshot download</h2>
    <p class="note">When enabled, this creates a temporary consistent SQLite snapshot, validates it, downloads it to this device, and removes the temporary server file.</p>
    <a id="download-link" href="/api/owner-control/v1/database-download.php" hidden><button type="button">Download verified snapshot</button></a>
    <p id="download-status" class="note">Snapshot downloads are disabled.</p>
  </section>
  <section class="panel" aria-labelledby="tables-heading">
    <h2 id="tables-heading">Schema tables</h2>
    <p class="note">Names only; table rows and schema SQL are intentionally not displayed.</p>
    <ul id="tables" class="tables"></ul>
  </section>
</main>
<script>
'use strict';
const fields = [
  ['size_mebibytes', 'Database size (MiB)', value => Number(value).toLocaleString(undefined, {maximumFractionDigits: 2})],
  ['table_count', 'Schema tables', value => Number(value).toLocaleString()],
  ['page_count', 'SQLite pages', value => Number(value).toLocaleString()],
  ['page_size', 'Page size (bytes)', value => Number(value).toLocaleString()],
  ['schema_version', 'Schema version', value => Number(value).toLocaleString()],
  ['user_version', 'User version', value => Number(value).toLocaleString()]
];

function appendMetric(container, label, value) {
  const card = document.createElement('article'); card.className = 'card';
  const labelNode = document.createElement('div'); labelNode.className = 'label'; labelNode.textContent = label;
  const valueNode = document.createElement('div'); valueNode.className = 'value'; valueNode.textContent = value;
  card.append(labelNode, valueNode); container.append(card);
}

async function loadOverview() {
  const status = document.getElementById('status'); const metrics = document.getElementById('metrics');
  const tableList = document.getElementById('tables'); const link = document.getElementById('download-link');
  const downloadStatus = document.getElementById('download-status');
  try {
    const response = await fetch('/api/owner-control/v1/database-overview.php', {credentials: 'same-origin', cache: 'no-store'});
    const payload = await response.json(); const overview = payload && payload.overview;
    if (!response.ok || payload?.success !== true || payload.capability !== 'owner_control_database_overview' || !overview) throw new Error('unavailable');
    const fragment = document.createDocumentFragment();
    for (const [key, label, formatter] of fields) {
      if (!Number.isSafeInteger(overview[key]) && key !== 'size_mebibytes') throw new Error('invalid metadata');
      appendMetric(fragment, label, formatter(overview[key]));
    }
    if (!Array.isArray(overview.tables) || overview.tables.some(name => typeof name !== 'string')) throw new Error('invalid tables');
    const tableFragment = document.createDocumentFragment();
    overview.tables.forEach(name => { const item = document.createElement('li'); item.textContent = name; tableFragment.append(item); });
    metrics.replaceChildren(fragment); tableList.replaceChildren(tableFragment);
    if (payload.snapshot_download_enabled === true) { link.hidden = false; downloadStatus.textContent = 'Snapshot download is enabled for this owner session.'; }
    status.textContent = 'Read-only database metadata loaded.';
  } catch (_error) {
    metrics.replaceChildren(); tableList.replaceChildren(); status.textContent = 'Database metadata is currently unavailable.';
  }
}
loadOverview();
</script>
</body>
</html>
