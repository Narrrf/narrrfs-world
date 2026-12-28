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
  iframe.glb-frame { width: 100%; height: 560px; border: 1px solid #3c4d5d; border-radius: 10px; background: #090e14; transition: height .2s ease; }
  iframe.glb-frame.enlarged { height: 740px; }
  .motion-studio-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin: 10px 0 12px; padding: 12px; background: #111a24; border: 1px solid #2e3e4e; border-radius: 10px; }
  .motion-studio-bar label { display: flex; flex-direction: column; gap: 4px; font-size: .82rem; color: #9fb2c4; }
  .motion-studio-bar select { min-width: 210px; }
  @media (max-width: 640px) {
    body { padding: 12px; }
    iframe.glb-frame { height: 480px; }
    .motion-studio-bar select { min-width: 100%; }
  }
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
    <button id="openMotionStudioBtn" type="button">🎬 Motion &amp; Animation Studio</button>
    <?php if ($writeEnabled): ?>
      <button id="newBtn" type="button" class="primary">+ New Genetic Item</button>
    <?php endif; ?>
  </div>

  <p id="status" role="status" aria-live="polite">Loading Genetic catalog…</p>

  <section id="glbPreviewPanel" class="panel" hidden aria-label="Isolated 3D GLB and Motion Studio viewer">
    <div class="row" style="justify-content: space-between; margin-top: 0;">
      <h2 id="glbPreviewHeading" style="margin: 0;">3D Motion &amp; .glb Studio</h2>
      <div class="row" style="margin-top: 0; gap: 8px;">
        <button id="enlargeGlbPreviewBtn" type="button">Enlarge</button>
        <button id="closeGlbPreviewBtn" type="button">Close 3D Viewer</button>
      </div>
    </div>
    <div class="motion-studio-bar" aria-label="Motion Studio controls">
      <label>Player / Monster / Boss Preset
        <select id="motionPresetSelect">
          <option value="">— Custom / Selected Catalog .glb —</option>
          <optgroup label="Players (3D Cheese Temple)">
            <option value="narrrf_v2">🐭 Narrrf 3D V2 (UE5 Procedural Rig)</option>
            <option value="mouse_legacy">🐭 Mouse Character (6 GLB Clips + Procedural)</option>
            <option value="anim_lib">🎭 Animation Library [Standard] (46 Clips + Climb)</option>
          </optgroup>
          <optgroup label="Level 6 Raid Bosses (Phoenix &amp; Alien Spider)">
            <option value="phoenix">🔥 Phoenix Dragon — Red Fire (61 Clips · Level 6)</option>
            <option value="phoenix_gold">✨ Phoenix Dragon — Gold Royal (61 Clips)</option>
            <option value="phoenix_blue">❄️ Phoenix Dragon — Blue Ice (61 Clips)</option>
            <option value="phoenix_black">🌑 Phoenix Dragon — Black Shadow (61 Clips)</option>
            <option value="alien_spider">🕷️ Alien Spider Boss (7 FBX Clips + TGA)</option>
          </optgroup>
          <optgroup label="Level 4 &amp; 5 Alien &amp; Arena Monsters (14 Clips Each)">
            <option value="l4_alien">👽 Alien (Level 4 Arena Monster)</option>
            <option value="l4_blue_demon">😈 Blue Demon (Level 4)</option>
            <option value="l4_demon">👹 Red Demon (Level 4 Boss/Wave)</option>
            <option value="l4_mushroom_king">🍄 Mushroom King (Level 4)</option>
            <option value="l4_dino">🦖 Dino (Level 4)</option>
            <option value="l4_orc">🧌 Orc (Level 4)</option>
            <option value="l4_orc_skull">💀 Orc Skull (Level 4)</option>
            <option value="l4_yeti">❄️ Yeti (Level 4)</option>
            <option value="l4_ninja">🥷 Ninja (Level 4)</option>
            <option value="l4_tribal">🎭 Tribal (Level 4)</option>
            <option value="l4_cactoro">🌵 Cactoro (Level 4)</option>
            <option value="l4_frog">🐸 Giant Frog (Level 4)</option>
            <option value="l4_bunny">🐰 Monster Bunny (Level 4)</option>
            <option value="l4_monkroose">🦌 Monkroose (Level 4)</option>
            <option value="l4_birb">🐦 Monster Birb (Level 4)</option>
            <option value="l4_fish">🐟 Monster Fish (Level 4)</option>
          </optgroup>
          <optgroup label="Blob &amp; Flying Alien Monsters (Animated glTF)">
            <option value="blob_alien">👽 Alien Blob</option>
            <option value="blob_wizard">🧙 Monster Wizard</option>
            <option value="blob_spiky">🟢 Green Spiky Blob</option>
            <option value="blob_green">🟢 Green Blob</option>
            <option value="blob_pink">🩷 Pink Blob</option>
            <option value="blob_mushnub">🍄 Mushnub Evolved</option>
            <option value="fly_dragon">🐲 Mini Dragon Evolved (Flying)</option>
            <option value="fly_ghost_skull">👻 Ghost Skull (Flying)</option>
            <option value="fly_alpaking">🦙 Alpaking Evolved (Flying)</option>
            <option value="fly_armabee">🐝 Armabee Evolved (Flying)</option>
            <option value="fly_goleling">🪨 Goleling Evolved (Flying)</option>
            <option value="fly_squidle">🦑 Squidle (Flying)</option>
            <option value="fly_hywirl">🌀 Hywirl (Flying)</option>
          </optgroup>
          <optgroup label="Cheese Bosses &amp; Creatures (.glb)">
            <option value="destroyer">👾 Cheese Destroyer Boss</option>
            <option value="emperor">👑 Cheese Emperor Boss</option>
            <option value="king">🧀 Cheese King</option>
            <option value="alien">👽 Cheese Alien Statue</option>
            <option value="invader_red">🛸 Cheese Invader (Red)</option>
            <option value="baboon">🦍 Golden Baboon</option>
            <option value="butterfly">🦋 Butterfly</option>
            <option value="armed_tree">🌳 Armed Monster Tree</option>
            <option value="god_cake">🎂 Cheese God Cake</option>
          </optgroup>
          <optgroup label="Chests, Portals &amp; Relics">
            <option value="chest1">📦 Treasure Chest 1</option>
            <option value="chest_open">📦 Treasure Chest 3 (Opened)</option>
            <option value="portal">🌀 Cheese Portal</option>
            <option value="volcanic_egg">🥚 Egg Volcanic Core</option>
          </optgroup>
        </select>
      </label>
      <label>Companion Prop / Weapon (.glb Catalog)
        <select id="motionPropSelect">
          <option value="">None (No Prop)</option>
        </select>
      </label>
      <label>Prop Placement
        <select id="motionPropSocket">
          <option value="hand_r">Right Hand Grip</option>
          <option value="hand_l">Left Hand Grip</option>
          <option value="head">Head / Crown</option>
          <option value="back">Back / Wings</option>
          <option value="stage">Side-by-Side Stage</option>
        </select>
      </label>
      <div class="row" style="margin-top: 0; gap: 8px;">
        <input id="motionLocalGlbInput" type="file" accept=".glb,.gltf,.fbx" hidden>
        <button id="motionLocalGlbBtn" type="button">Load Local .glb/.gltf/.fbx</button>
      </div>
    </div>
    <p id="glbPreviewMeta" class="meta">Cookie-isolated Three.js Motion Studio…</p>
    <iframe id="glbPreviewFrame" class="glb-frame" sandbox="allow-scripts" title="Isolated 3D Genetic GLB and Motion Studio"></iframe>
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
const enlargeGlbPreviewBtn = document.getElementById('enlargeGlbPreviewBtn');
const openMotionStudioBtn = document.getElementById('openMotionStudioBtn');
const motionPresetSelect = document.getElementById('motionPresetSelect');
const motionPropSelect = document.getElementById('motionPropSelect');
const motionPropSocket = document.getElementById('motionPropSocket');
const motionLocalGlbInput = document.getElementById('motionLocalGlbInput');
const motionLocalGlbBtn = document.getElementById('motionLocalGlbBtn');

let catalogGlbItems = [];

const MOTION_PRESETS = {
  narrrf_v2: {
    label: 'Narrrf 3D V2 (UE5 Procedural Rig)',
    path: '/public/three.js/public/textures/3d models/Mouse/narrrf_meshy_v001.glb',
    rigHint: 'ue5',
  },
  mouse_legacy: {
    label: 'Mouse Character (Legacy + Procedural)',
    path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/character/character.glb',
    rigHint: 'legacy_mouse',
    extraAnims: [
      { name: 'Idle (GLB)', path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/animation/idle.glb' },
      { name: 'Run (GLB)', path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/animation/run.glb' },
      { name: 'Jump (GLB)', path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/animation/jump.glb' },
      { name: 'Climb (GLB)', path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/animation/climb.glb' },
      { name: 'Somersault (GLB)', path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/animation/somersoult.glb' },
      { name: 'Death (GLB)', path: '/public/three.js/public/textures/3d models/Mouse/glb/glb/animation/death.glb' },
    ],
  },
  anim_lib: {
    label: 'Animation Library [Standard] (46 Clips)',
    path: '/public/three.js/public/textures/3d models/Animation Libary/Animation Library[Standard]/Godot/AnimationLibrary_Godot_Standard.glb',
    rigHint: 'rigify',
  },
  phoenix: {
    label: 'Phoenix Dragon — Red Fire (Level 6)',
    path: '/public/three.js/public/textures/3d models/phoenix2/Dragons1.glb',
    defaultClip: 'FlyIdle1',
    phoenixSkin: {
      bodyColor: '/public/three.js/public/textures/3d models/phoenix2/Red/Dragon1_BaseColor.png',
      bodyNormal: '/public/three.js/public/textures/3d models/phoenix2/Red/Dragon1_NormalOpenGL.png',
      bodyRough: '/public/three.js/public/textures/3d models/phoenix2/Red/Dragon1_Roughness.png',
      eyeColor: '/public/three.js/public/textures/3d models/phoenix2/Eye/Red/Eye_BaseColor_Red.png',
      eyeEmissive: '/public/three.js/public/textures/3d models/phoenix2/Eye/Red/Eye_Emission_Red.png',
      emissiveHex: 0xff3300,
    },
  },
  phoenix_gold: {
    label: 'Phoenix Dragon — Gold Royal',
    path: '/public/three.js/public/textures/3d models/phoenix2/Dragons1.glb',
    defaultClip: 'FlyIdle1',
    phoenixSkin: {
      bodyColor: '/public/three.js/public/textures/3d models/phoenix2/Gold/Dragon1_BaseColor.png',
      bodyNormal: '/public/three.js/public/textures/3d models/phoenix2/Gold/Dragon1_NormalOpenGL.png',
      bodyRough: '/public/three.js/public/textures/3d models/phoenix2/Gold/Dragon1_Roughness.png',
      eyeColor: '/public/three.js/public/textures/3d models/phoenix2/Eye/Yellow/EyeLP_Eye_BaseColor.png',
      eyeEmissive: '/public/three.js/public/textures/3d models/phoenix2/Eye/Yellow/EyeLP_Eye_Emission.png',
      emissiveHex: 0xffd700,
    },
  },
  phoenix_blue: {
    label: 'Phoenix Dragon — Blue Ice',
    path: '/public/three.js/public/textures/3d models/phoenix2/Dragons1.glb',
    defaultClip: 'FlyIdle1',
    phoenixSkin: {
      bodyColor: '/public/three.js/public/textures/3d models/phoenix2/Blue/Dragon1_BaseColor.png',
      bodyNormal: '/public/three.js/public/textures/3d models/phoenix2/Blue/Dragon1_NormalOpenGL.png',
      bodyRough: '/public/three.js/public/textures/3d models/phoenix2/Blue/Dragon1_Roughness.png',
      eyeColor: '/public/three.js/public/textures/3d models/phoenix2/Eye/Blue/Eye_BaseColor_Blue.png',
      eyeEmissive: '/public/three.js/public/textures/3d models/phoenix2/Eye/Blue/Eye_Emission_Blue.png',
      emissiveHex: 0x0066ff,
    },
  },
  phoenix_black: {
    label: 'Phoenix Dragon — Black Shadow',
    path: '/public/three.js/public/textures/3d models/phoenix2/Dragons1.glb',
    defaultClip: 'FlyIdle1',
    phoenixSkin: {
      bodyColor: '/public/three.js/public/textures/3d models/phoenix2/Black/Dragon1_BaseColor.png',
      bodyNormal: '/public/three.js/public/textures/3d models/phoenix2/Black/Dragon1_NormalOpenGL.png',
      bodyRough: '/public/three.js/public/textures/3d models/phoenix2/Black/Dragon1_Roughness.png',
      eyeColor: '/public/three.js/public/textures/3d models/phoenix2/Eye/Red/Eye_BaseColor_Red.png',
      eyeEmissive: '/public/three.js/public/textures/3d models/phoenix2/Eye/Red/Eye_Emission_Red.png',
      emissiveHex: 0x333333,
    },
  },
  alien_spider: {
    label: 'Alien Spider Boss (Level 6 · 7 FBX Clips)',
    path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03.fbx',
    format: 'fbx',
    defaultClip: 'Idle_1',
    spiderSkin: {
      bodyColor: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03_color.tga',
      bodyNormal: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03_normal.tga',
      eyeColor: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/Eye_color.tga',
    },
    extraAnims: [
      { name: 'Idle_1', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Idle_1.fbx' },
      { name: 'Idle_2', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Idle_2.fbx' },
      { name: 'Walk', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Walk.fbx' },
      { name: 'Run', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Run.fbx' },
      { name: 'Attack_1', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Attack_1.fbx' },
      { name: 'Attack_2', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Attack_2.fbx' },
      { name: 'Damage_taken', format: 'fbx', path: '/public/three.js/public/textures/3d models/Alien Spider 1/AFC_03/AFC_03@Damage_taken.fbx' },
    ],
  },
  l4_alien: { label: 'Alien (Level 4 Arena Monster)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Alien.gltf' },
  l4_blue_demon: { label: 'Blue Demon (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/BlueDemon.gltf' },
  l4_demon: { label: 'Red Demon (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Demon.gltf' },
  l4_mushroom_king: { label: 'Mushroom King (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/MushroomKing.gltf' },
  l4_dino: { label: 'Dino (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Dino.gltf' },
  l4_orc: { label: 'Orc (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Orc.gltf' },
  l4_orc_skull: { label: 'Orc Skull (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Orc_Skull.gltf' },
  l4_yeti: { label: 'Yeti (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Yeti.gltf' },
  l4_ninja: { label: 'Ninja (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Ninja.gltf' },
  l4_tribal: { label: 'Tribal (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Tribal.gltf' },
  l4_cactoro: { label: 'Cactoro (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Cactoro.gltf' },
  l4_frog: { label: 'Giant Frog (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Frog.gltf' },
  l4_bunny: { label: 'Monster Bunny (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Bunny.gltf' },
  l4_monkroose: { label: 'Monkroose (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Monkroose.gltf' },
  l4_birb: { label: 'Monster Birb (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Birb.gltf' },
  l4_fish: { label: 'Monster Fish (Level 4)', path: '/public/three.js/public/textures/3d models/Monster 1/Big/glTF/Fish.gltf' },
  blob_alien: { label: 'Alien Blob', path: '/public/three.js/public/textures/3d models/Monster 1/Blob/glTF/Alien.gltf' },
  blob_wizard: { label: 'Monster Wizard', path: '/public/three.js/public/textures/3d models/Monster 1/Blob/glTF/Wizard.gltf' },
  blob_spiky: { label: 'Green Spiky Blob', path: '/public/three.js/public/textures/3d models/Monster 1/Blob/glTF/GreenSpikyBlob.gltf' },
  blob_green: { label: 'Green Blob', path: '/public/three.js/public/textures/3d models/Monster 1/Blob/glTF/GreenBlob.gltf' },
  blob_pink: { label: 'Pink Blob', path: '/public/three.js/public/textures/3d models/Monster 1/Blob/glTF/PinkBlob.gltf' },
  blob_mushnub: { label: 'Mushnub Evolved', path: '/public/three.js/public/textures/3d models/Monster 1/Blob/glTF/Mushnub_Evolved.gltf' },
  fly_dragon: { label: 'Mini Dragon Evolved (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Dragon_Evolved.gltf' },
  fly_ghost_skull: { label: 'Ghost Skull (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Ghost_Skull.gltf' },
  fly_alpaking: { label: 'Alpaking Evolved (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Alpaking_Evolved.gltf' },
  fly_armabee: { label: 'Armabee Evolved (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Armabee_Evolved.gltf' },
  fly_goleling: { label: 'Goleling Evolved (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Goleling_Evolved.gltf' },
  fly_squidle: { label: 'Squidle (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Squidle.gltf' },
  fly_hywirl: { label: 'Hywirl (Flying)', path: '/public/three.js/public/textures/3d models/Monster 1/Flying/glTF/Hywirl.gltf' },
  destroyer: {
    label: 'Cheese Destroyer Boss',
    path: '/public/three.js/public/textures/3d models/Cheese Destroyer/cheese destroyer.glb',
  },
  emperor: {
    label: 'Cheese Emperor Boss',
    path: '/public/three.js/public/textures/3d models/cheese emporer/cheese emporer.glb',
  },
  king: {
    label: 'Cheese King',
    path: '/public/three.js/public/textures/3d models/Cheese king/cheese-king.glb',
  },
  alien: {
    label: 'Cheese Alien',
    path: '/public/three.js/public/textures/3d models/Cheese Alien/cheese-alien.glb',
  },
  invader_red: {
    label: 'Cheese Invader (Red)',
    path: '/public/three.js/public/textures/3d models/cheese invader/cheese-invader-red.glb',
  },
  baboon: {
    label: 'Golden Baboon',
    path: '/public/three.js/public/textures/3d models/Golden Baboons/golden-mexican.glb',
  },
  butterfly: {
    label: 'Butterfly',
    path: '/public/three.js/public/textures/3d models/Butterfly1/butterfly.glb',
  },
  armed_tree: {
    label: 'Armed Monster Tree',
    path: '/public/three.js/public/textures/3d models/tree-with-arms/tree-with-arms.glb',
  },
  god_cake: {
    label: 'Cheese God Cake',
    path: '/public/three.js/public/textures/3d models/cheese god cake/cheese god cake.glb',
  },
  chest1: {
    label: 'Treasure Chest 1',
    path: '/public/three.js/public/textures/3d models/chest1/chest1.glb',
  },
  chest_open: {
    label: 'Treasure Chest 3 (Opened)',
    path: '/public/three.js/public/textures/3d models/chest3/chest-opened.glb',
  },
  portal: {
    label: 'Cheese Portal',
    path: '/public/three.js/public/textures/3d models/cheese portal/cheese-portal.glb',
  },
  volcanic_egg: {
    label: 'Egg Volcanic Core',
    path: '/public/three.js/public/textures/3d models/Egg Volcanic Core/EggVolcanic.glb',
  },
};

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
*{box-sizing:border-box}
html,body{margin:0;width:100%;height:100%;overflow:hidden;background:radial-gradient(circle at 50% 38%,#18293d 0%,#0b131e 58%,#060a10 100%);color:#e3ecf5;font-family:system-ui,-apple-system,sans-serif;user-select:none}
canvas{display:block;width:100%;height:100%}
.hud-top-left{position:absolute;top:10px;left:12px;z-index:3;display:flex;flex-wrap:wrap;gap:6px;max-width:44%}
.hud-top-right{position:absolute;top:10px;right:12px;z-index:3;display:flex;flex-wrap:wrap;justify-content:flex-end;align-items:center;gap:5px;max-width:56%;max-height:132px;overflow-y:auto;padding:2px}
.clip-select{background:#0b131e;color:#f6cc65;border:1px solid #496075;border-radius:6px;padding:4px 7px;font:600 11.5px/1.2 system-ui,sans-serif;max-width:230px}
.pill-group{display:inline-flex;background:rgba(9,15,24,.82);border:1px solid #2b3d50;border-radius:8px;padding:3px;gap:3px;backdrop-filter:blur(6px)}
.btn{appearance:none;border:1px solid transparent;background:transparent;color:#b8cadc;font:600 11.5px/1.2 system-ui,sans-serif;padding:5px 9px;border-radius:6px;cursor:pointer;white-space:nowrap}
.btn:hover{color:#fff;background:rgba(255,255,255,.07)}
.btn.active{background:#214b78;color:#fff;border-color:#4b89c8}
.btn.gold.active{background:#f6cc65;color:#101720;border-color:#f6cc65}
#msg{position:absolute;bottom:58px;left:12px;z-index:3;font-size:11.5px;color:#a9bdd0;background:rgba(8,13,20,.78);border:1px solid #243342;padding:4px 9px;border-radius:6px}
#statsBadge{position:absolute;bottom:58px;right:12px;z-index:3;font-size:11.5px;color:#f6cc65;background:rgba(8,13,20,.82);border:1px solid #2c3d4f;padding:4px 9px;border-radius:6px}
.transport{position:absolute;left:0;right:0;bottom:0;z-index:4;height:48px;background:rgba(7,12,19,.92);border-top:1px solid #263646;display:flex;align-items:center;gap:8px;padding:0 12px;backdrop-filter:blur(8px)}
#scrubber{flex:1;accent-color:#f6cc65;cursor:pointer;min-width:90px}
.time-readout{font:600 11.5px/1 monospace;color:#d6e3f0;min-width:155px;text-align:right}
</style>
<script type="importmap">
{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.181.1/build/three.module.js","three/examples/jsm/":"https://cdn.jsdelivr.net/npm/three@0.181.1/examples/jsm/"}}
<\/script></head><body>
<div class="hud-top-left" id="camHud"></div>
<div class="hud-top-right" id="clipHud"></div>
<div id="msg">Waiting for 3D model…</div>
<div id="statsBadge">No model</div>
<div class="transport">
  <div class="pill-group">
    <button class="btn" id="stepBackBtn" type="button" title="Previous frame (Left Arrow)">|&lt;</button>
    <button class="btn gold active" id="playPauseBtn" type="button" title="Play / Pause (Space)">Pause</button>
    <button class="btn" id="stepFwdBtn" type="button" title="Next frame (Right Arrow)">&gt;|</button>
  </div>
  <input id="scrubber" type="range" min="0" max="3" step="0.005" value="0">
  <span class="time-readout" id="timeReadout">F 000 / 180 · 0.00 / 3.00s</span>
  <div class="pill-group" id="speedGroup"></div>
  <button class="btn active" id="loopBtn" type="button">Loop</button>
</div>
<script type="module">
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/examples/jsm/loaders/DRACOLoader.js';
import { FBXLoader } from 'three/examples/jsm/loaders/FBXLoader.js';
import { TGALoader } from 'three/examples/jsm/loaders/TGALoader.js';

const msg = document.getElementById('msg');
const statsBadge = document.getElementById('statsBadge');
const camHud = document.getElementById('camHud');
const clipHud = document.getElementById('clipHud');
const playPauseBtn = document.getElementById('playPauseBtn');
const stepBackBtn = document.getElementById('stepBackBtn');
const stepFwdBtn = document.getElementById('stepFwdBtn');
const scrubber = document.getElementById('scrubber');
const timeReadout = document.getElementById('timeReadout');
const speedGroup = document.getElementById('speedGroup');
const loopBtn = document.getElementById('loopBtn');

const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(42, innerWidth / innerHeight, 0.02, 120);
camera.position.set(1.7, 1.25, 2.45);
const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
renderer.setSize(innerWidth, innerHeight);
renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 2));
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.12;
document.body.appendChild(renderer.domElement);

const controls = new OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;
controls.dampingFactor = 0.07;

scene.add(new THREE.HemisphereLight(0xfff5e4, 0x1d2b3a, 1.45));
const keyLight = new THREE.DirectionalLight(0xfffaf0, 1.65);
keyLight.position.set(3.2, 5.2, 4.0);
scene.add(keyLight);
const rimLight = new THREE.DirectionalLight(0x6bb6ff, 0.85);
rimLight.position.set(-3.5, 2.8, -3.5);
scene.add(rimLight);

const floorDisc = new THREE.Mesh(
  new THREE.CircleGeometry(1.7, 48),
  new THREE.MeshStandardMaterial({ color: 0x0e1824, roughness: 0.85, metalness: 0.1 })
);
floorDisc.rotation.x = -Math.PI / 2;
floorDisc.position.y = -0.002;
scene.add(floorDisc);

const gridHelper = new THREE.GridHelper(3.4, 16, 0x45607a, 0x1c2a38);
scene.add(gridHelper);

const draco = new DRACOLoader();
draco.setDecoderPath('https://cdn.jsdelivr.net/npm/three@0.181.1/examples/jsm/libs/draco/gltf/');
const loader = new GLTFLoader();
loader.setDRACOLoader(draco);
const fbxLoader = new FBXLoader();
const tgaLoader = new TGALoader();

const BONE_ALIASES = {
  pelvis: ['pelvis', 'DEF-hips', 'Hip', 'Pelvis'],
  spine_01: ['spine_01', 'DEF-spine.001', 'Waist', 'Spine01'],
  spine_02: ['spine_02', 'DEF-spine.002', 'Spine02'],
  head: ['head', 'DEF-head', 'Head'],
  clavicle_l: ['clavicle_l', 'DEF-shoulder.L', 'L_Clavicle'],
  upperarm_l: ['upperarm_l', 'DEF-upper_arm.L', 'L_Upperarm'],
  lowerarm_l: ['lowerarm_l', 'DEF-forearm.L', 'L_Forearm'],
  hand_l: ['hand_l', 'DEF-hand.L', 'L_Hand'],
  clavicle_r: ['clavicle_r', 'DEF-shoulder.R', 'R_Clavicle'],
  upperarm_r: ['upperarm_r', 'DEF-upper_arm.R', 'R_Upperarm'],
  lowerarm_r: ['lowerarm_r', 'DEF-forearm.R', 'R_Forearm'],
  hand_r: ['hand_r', 'DEF-hand.R', 'R_Hand'],
  thigh_l: ['thigh_l', 'DEF-thigh.L', 'L_Thigh'],
  calf_l: ['calf_l', 'DEF-shin.L', 'L_Calf'],
  foot_l: ['foot_l', 'DEF-foot.L', 'L_Foot'],
  thigh_r: ['thigh_r', 'DEF-thigh.R', 'R_Thigh'],
  calf_r: ['calf_r', 'DEF-shin.R', 'R_Calf'],
  foot_r: ['foot_r', 'DEF-foot.R', 'R_Foot'],
};

const PROC_MODES = [
  { id: 'proc:idle', label: 'Idle' },
  { id: 'proc:watch', label: 'Idle: Watch' },
  { id: 'proc:look', label: 'Idle: Look' },
  { id: 'proc:stretch', label: 'Idle: Stretch' },
  { id: 'proc:walk', label: 'Walk' },
  { id: 'proc:run', label: 'Run' },
  { id: 'proc:jump', label: 'Jump' },
  { id: 'proc:fall', label: 'Air Fall' },
  { id: 'proc:climb', label: 'Wall Climb' },
  { id: 'proc:interact', label: 'E-Interact' },
  { id: 'proc:plate', label: 'Riddle Plate' },
  { id: 'proc:death', label: 'Death' },
];

const FX_MODES = [
  { id: 'fx:breathe', label: 'FX: Breathe' },
  { id: 'fx:hop', label: 'FX: Aggro Hop' },
  { id: 'fx:lunge', label: 'FX: Lunge' },
  { id: 'fx:trip', label: 'FX: Rainbow Trip' },
  { id: 'fx:static', label: 'Static' },
];

let currentHolder = null;
let currentRoot = null;
let skeletonHelper = null;
let mixer = null;
let activeAction = null;
let allClips = [];
let rigState = null;
let rigHint = '';
let activeMode = 'fx:breathe';
let isPlaying = true;
let loopClip = true;
let playbackSpeed = 1.0;
let timelineTime = 0;
let timelineDuration = 3.0;
let autoSpin = false;
let wireframeOn = false;
let modelHeight = 1.4;
let propHolder = null;
let lastPropPayload = null;

function makeBtn(label, cls, onClick) {
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'btn' + (cls ? ' ' + cls : '');
  b.textContent = label;
  b.addEventListener('click', onClick);
  return b;
}

// Camera & Overlay HUD
const camGroup = document.createElement('div');
camGroup.className = 'pill-group';
const camViews = [
  ['Angle', [1.65, 1.15, 2.25], [0, 0.72, 0]],
  ['Front', [0, 0.95, 2.55], [0, 0.75, 0]],
  ['Side', [2.55, 0.95, 0], [0, 0.75, 0]],
  ['Rear', [0, 0.95, -2.55], [0, 0.75, 0]],
  ['Head', [0, 1.32, 1.15], [0, 1.18, 0]],
  ['Grip', [0.75, 0.92, 1.05], [0.22, 0.78, 0.1]],
];
const camBtns = [];
camViews.forEach(([lbl, pos, tgt], idx) => {
  const b = makeBtn(lbl, idx === 0 ? 'active' : '', () => {
    camBtns.forEach((x) => x.classList.remove('active'));
    b.classList.add('active');
    const s = Math.max(0.6, modelHeight / 1.4);
    camera.position.set(pos[0] * s, pos[1] * s, pos[2] * s);
    controls.target.set(tgt[0] * s, tgt[1] * s, tgt[2] * s);
    controls.update();
  });
  camBtns.push(b);
  camGroup.append(b);
});
camHud.append(camGroup);

const toggleGroup = document.createElement('div');
toggleGroup.className = 'pill-group';
const bonesBtn = makeBtn('Bones', '', () => {
  if (!skeletonHelper) return;
  skeletonHelper.visible = !skeletonHelper.visible;
  bonesBtn.classList.toggle('active', skeletonHelper.visible);
});
const wireBtn = makeBtn('Wire', '', () => {
  wireframeOn = !wireframeOn;
  wireBtn.classList.toggle('active', wireframeOn);
  if (currentHolder) {
    currentHolder.traverse((o) => {
      if (o.isMesh && o.material) {
        const mats = Array.isArray(o.material) ? o.material : [o.material];
        mats.forEach((m) => { m.wireframe = wireframeOn; });
      }
    });
  }
});
const gridBtn = makeBtn('Grid', 'active', () => {
  gridHelper.visible = !gridHelper.visible;
  floorDisc.visible = gridHelper.visible;
  gridBtn.classList.toggle('active', gridHelper.visible);
});
const spinBtn = makeBtn('Spin', '', () => {
  autoSpin = !autoSpin;
  spinBtn.classList.toggle('active', autoSpin);
});
toggleGroup.append(bonesBtn, wireBtn, gridBtn, spinBtn);
camHud.append(toggleGroup);

// Speed controls
[0.25, 0.5, 1, 1.5, 2].forEach((spd) => {
  const lbl = spd === 0.25 ? '¼×' : spd === 0.5 ? '½×' : spd + '×';
  const b = makeBtn(lbl, spd === 1 ? 'active' : '', () => {
    playbackSpeed = spd;
    Array.from(speedGroup.children).forEach((c) => c.classList.remove('active'));
    b.classList.add('active');
  });
  speedGroup.append(b);
});

loopBtn.addEventListener('click', () => {
  loopClip = !loopClip;
  loopBtn.textContent = loopClip ? 'Loop' : '1-Shot';
  loopBtn.classList.toggle('active', loopClip);
  if (activeAction) {
    activeAction.setLoop(loopClip ? THREE.LoopRepeat : THREE.LoopOnce, loopClip ? Infinity : 1);
    activeAction.clampWhenFinished = !loopClip;
  }
});

function setPlaying(next) {
  isPlaying = next;
  playPauseBtn.textContent = isPlaying ? 'Pause' : 'Play';
  playPauseBtn.classList.toggle('active', isPlaying);
}
playPauseBtn.addEventListener('click', () => {
  if (!isPlaying && !loopClip && timelineTime >= timelineDuration - 0.001) {
    seekTo(0);
  }
  setPlaying(!isPlaying);
});
stepBackBtn.addEventListener('click', () => { setPlaying(false); seekTo(timelineTime - 1 / 60); });
stepFwdBtn.addEventListener('click', () => { setPlaying(false); seekTo(timelineTime + 1 / 60); });
scrubber.addEventListener('input', () => { setPlaying(false); seekTo(Number(scrubber.value || 0)); });

function makeAxisInParentSpace(rootObj, bone, charAxis) {
  const pQuat = new THREE.Quaternion();
  const rQuat = new THREE.Quaternion();
  bone.parent.getWorldQuaternion(pQuat);
  rootObj.getWorldQuaternion(rQuat);
  return charAxis.clone().applyQuaternion(rQuat).normalize().applyQuaternion(pQuat.invert()).normalize();
}

function buildRigState(rootObj, hint) {
  rootObj.updateMatrixWorld(true);
  const boneMap = new Map();
  let boneCount = 0;
  rootObj.traverse((o) => {
    if (o.isBone && o.name) {
      boneCount++;
      boneMap.set(o.name, o);
      const nd = o.name.replace(/\\./g, '');
      if (!boneMap.has(nd)) boneMap.set(nd, o);
    }
  });
  const isLegacy = hint === 'legacy_mouse';
  const isTPose = hint === 'rigify';
  const charRight = isLegacy ? new THREE.Vector3(0, 0, -1) : new THREE.Vector3(1, 0, 0);
  const charUp = new THREE.Vector3(0, 1, 0);
  const charForward = isLegacy ? new THREE.Vector3(1, 0, 0) : new THREE.Vector3(0, 0, 1);

  const bones = {};
  for (const [key, aliases] of Object.entries(BONE_ALIASES)) {
    let found = null;
    for (const a of aliases) {
      const nd = a.replace(/\\./g, '');
      if (boneMap.has(a)) { found = boneMap.get(a); break; }
      if (boneMap.has(nd)) { found = boneMap.get(nd); break; }
    }
    if (found && found.parent) {
      bones[key] = {
        bone: found,
        baseQuat: found.quaternion.clone(),
        basePos: found.position.clone(),
        axisX: makeAxisInParentSpace(rootObj, found, charRight),
        axisY: makeAxisInParentSpace(rootObj, found, charUp),
        axisZ: makeAxisInParentSpace(rootObj, found, charForward),
      };
    }
  }
  const fingers = [];
  boneMap.forEach((bone, name) => {
    if (!bone.parent) return;
    if (/^(index|middle|ring|pinky)_(01|02|03)_(l|r)$/.test(name) || /^DEF-f_(index|middle|ring|pinky)\\.?(01|02|03)\\.?(L|R)$/.test(name)) {
      if (fingers.some((f) => f.bone === bone)) return;
      fingers.push({
        bone,
        baseQuat: bone.quaternion.clone(),
        axisZ: makeAxisInParentSpace(rootObj, bone, charForward),
        isLeft: name.endsWith('_l') || name.endsWith('L'),
        w: name.includes('01') ? 0.55 : name.includes('02') ? 0.7 : 0.45,
      });
    }
  });
  return { boneCount, bones, fingers, isTPose, matchedCount: Object.keys(bones).length };
}

function resetRigToBase() {
  if (!rigState) return;
  Object.values(rigState.bones).forEach((e) => {
    e.bone.quaternion.copy(e.baseQuat);
    e.bone.position.copy(e.basePos);
  });
  rigState.fingers.forEach((f) => f.bone.quaternion.copy(f.baseQuat));
  if (currentHolder) {
    currentHolder.position.y = 0;
    currentHolder.rotation.x = 0;
    currentHolder.rotation.z = 0;
  }
}

const _q1 = new THREE.Quaternion();
const _qT = new THREE.Quaternion();
function setBoneRot(entry, rx, ry, rz) {
  if (!entry) return;
  _qT.copy(entry.baseQuat);
  if (rx) { _q1.setFromAxisAngle(entry.axisX, rx); _qT.premultiply(_q1); }
  if (ry) { _q1.setFromAxisAngle(entry.axisY, ry); _qT.premultiply(_q1); }
  if (rz) { _q1.setFromAxisAngle(entry.axisZ, rz); _qT.premultiply(_q1); }
  entry.bone.quaternion.copy(_qT);
}

function evaluateProcedural(modeId, t) {
  if (!rigState || rigState.matchedCount < 4) return;
  const b = rigState.bones;
  const baseArmRelax = rigState.isTPose ? -1.22 : -0.28;
  const u = Math.min(1, Math.max(0, t / Math.max(0.01, timelineDuration)));

  // Gentle finger curl
  rigState.fingers.forEach((f) => {
    _qT.copy(f.baseQuat);
    _q1.setFromAxisAngle(f.axisZ, f.w * 0.52 * (f.isLeft ? -1 : 1));
    _qT.premultiply(_q1);
    f.bone.quaternion.copy(_qT);
  });

  if (modeId === 'proc:death') {
    const p = Math.min(1, t * 1.2);
    const e = p * (2 - p);
    if (b.pelvis) {
      b.pelvis.bone.position.y = b.pelvis.basePos.y - 0.52 * e;
      setBoneRot(b.pelvis, -1.45 * e, 0.15 * e, 0.12 * e);
    }
    setBoneRot(b.spine_01, -0.25 * e, 0.1 * e, 0);
    setBoneRot(b.head, 0.35 * e, 0.45 * e, 0.25 * e);
    setBoneRot(b.upperarm_l, -0.35 * e, 0, baseArmRelax + 0.65 * e);
    setBoneRot(b.upperarm_r, -0.25 * e, 0, -baseArmRelax - 0.75 * e);
    setBoneRot(b.lowerarm_l, -0.45 * e, 0, 0);
    setBoneRot(b.lowerarm_r, -0.35 * e, 0, 0);
    setBoneRot(b.thigh_l, -0.35 * e, 0, -0.15 * e);
    setBoneRot(b.thigh_r, -0.2 * e, 0, 0.15 * e);
    setBoneRot(b.calf_l, 0.65 * e, 0, 0);
    setBoneRot(b.calf_r, 0.45 * e, 0, 0);
    return;
  }
  if (b.pelvis) b.pelvis.bone.position.y = b.pelvis.basePos.y;

  if (modeId === 'proc:climb') {
    const ph = t * 12.0;
    const cArm = Math.sin(ph) * 0.62;
    const cLeg = Math.sin(ph) * 0.7;
    setBoneRot(b.pelvis, 0.04, Math.sin(ph) * 0.14, Math.sin(ph) * 0.06);
    setBoneRot(b.spine_01, -0.05, -Math.sin(ph) * 0.1, 0);
    setBoneRot(b.head, -0.42, Math.sin(ph) * 0.1, 0);
    setBoneRot(b.clavicle_l, -0.15, -0.2 * Math.sin(ph), 0.32 + 0.16 * Math.sin(ph));
    setBoneRot(b.clavicle_r, -0.15, -0.2 * Math.sin(ph), -0.32 + 0.16 * Math.sin(ph));
    if (rigState.isTPose) {
      setBoneRot(b.upperarm_l, -0.55 + cArm * 0.8, 0, 1.32 + cArm * 0.18);
      setBoneRot(b.upperarm_r, -0.55 - cArm * 0.8, 0, -1.32 + cArm * 0.18);
    } else {
      setBoneRot(b.upperarm_l, -2.75 + cArm, -0.22, -0.18);
      setBoneRot(b.upperarm_r, -2.75 - cArm, 0.22, 0.18);
    }
    setBoneRot(b.lowerarm_l, -0.65 - Math.cos(ph) * 0.42, 0, 0);
    setBoneRot(b.lowerarm_r, -0.65 + Math.cos(ph) * 0.42, 0, 0);
    setBoneRot(b.thigh_l, -1.15 - cLeg, 0, 0);
    setBoneRot(b.thigh_r, -1.15 + cLeg, 0, 0);
    setBoneRot(b.calf_l, 1.35 + Math.cos(ph) * 0.5, 0, 0);
    setBoneRot(b.calf_r, 1.35 - Math.cos(ph) * 0.5, 0, 0);
    return;
  }

  if (modeId === 'proc:jump' || modeId === 'proc:fall') {
    const isJ = modeId === 'proc:jump';
    const sw = Math.sin(t * 9.5);
    setBoneRot(b.pelvis, isJ ? 0.2 : 0.1, isJ ? 0 : sw * 0.06, 0);
    setBoneRot(b.spine_01, isJ ? 0.22 : 0.14, 0, 0);
    setBoneRot(b.head, isJ ? -0.22 : 0.16, 0, 0);
    setBoneRot(b.clavicle_l, 0, 0, 0.26);
    setBoneRot(b.clavicle_r, 0, 0, -0.26);
    setBoneRot(b.upperarm_l, isJ ? -2.15 : -0.55 + sw * 0.18, 0, baseArmRelax + 0.55);
    setBoneRot(b.upperarm_r, isJ ? -2.15 : -0.55 - sw * 0.18, 0, -baseArmRelax - 0.55);
    setBoneRot(b.lowerarm_l, -0.75, 0, 0);
    setBoneRot(b.lowerarm_r, -0.75, 0, 0);
    setBoneRot(b.thigh_l, isJ ? -1.25 : -0.38 + sw * 0.18, 0, 0);
    setBoneRot(b.thigh_r, isJ ? -0.65 : -0.22 - sw * 0.18, 0, 0);
    setBoneRot(b.calf_l, isJ ? 1.65 : 0.68 - sw * 0.15, 0, 0);
    setBoneRot(b.calf_r, isJ ? 1.15 : 0.52 + sw * 0.15, 0, 0);
    return;
  }

  const isWalk = modeId === 'proc:walk';
  const isRun = modeId === 'proc:run';
  const r = isRun ? 1.0 : isWalk ? 0.68 : 0.0;
  const freq = isRun ? 14.5 : 9.5;
  const ph = t * freq;
  const legSw = Math.sin(ph) * 0.78 * r;
  const armPh = ph - 0.16;
  const armSw = Math.sin(armPh) * 0.85 * r;
  const lKnee = Math.max(0, Math.sin(ph + 0.65)) * 1.02 * r;
  const rKnee = Math.max(0, -Math.sin(ph + 0.65)) * 1.02 * r;
  const bob = (1 - Math.cos(ph * 2)) * 0.04 * r;

  const env = Math.sin(u * Math.PI);
  const smoothEnv = env * env * (3 - 2 * env);
  const watchAmt = modeId === 'proc:watch' ? smoothEnv : 0;
  const lookAmt = modeId === 'proc:look' ? smoothEnv : 0;
  const stretchAmt = modeId === 'proc:stretch' ? smoothEnv : 0;
  const interAmt = modeId === 'proc:interact' ? Math.sin(Math.min(1, (t % 1.0) / 0.7) * Math.PI) : 0;
  const plateAmt = modeId === 'proc:plate' ? 1.0 : 0;
  const platePulse = Math.sin(t * 6.5);
  const plateBounce = Math.abs(platePulse);

  const breath = Math.sin(t * 2.4) * 0.035;
  const sway = Math.sin(t * 1.2) * 0.035 * (1 - r);
  const lookScan = Math.sin(u * Math.PI * 2) * 0.55;

  if (b.pelvis) {
    b.pelvis.bone.position.y = b.pelvis.basePos.y + bob + plateBounce * 0.05 * plateAmt;
    setBoneRot(b.pelvis, 0.08 * r + 0.08 * plateAmt, Math.sin(ph) * 0.08 * r + sway + Math.sin(t * 5) * 0.12 * plateAmt, Math.sin(ph) * 0.035 * r);
  }
  setBoneRot(b.spine_01, 0.16 * r + breath * 0.5 - 0.08 * stretchAmt + 0.22 * interAmt + 0.14 * plateAmt, -Math.sin(ph) * 0.06 * r + 0.08 * lookScan * lookAmt - 0.18 * interAmt + Math.sin(t * 5) * 0.15 * plateAmt, 0);
  setBoneRot(b.spine_02, breath - 0.06 * stretchAmt + 0.1 * interAmt, -Math.sin(armPh) * 0.08 * r + 0.1 * lookScan * lookAmt, 0);
  setBoneRot(
    b.head,
    -0.07 * r + breath * 0.4 + 0.28 * watchAmt - 0.14 * stretchAmt + 0.12 * interAmt + platePulse * 0.1 * plateAmt,
    Math.sin(t * 0.95) * 0.08 * (1 - r) * (1 - plateAmt) - 0.36 * watchAmt + lookScan * lookAmt + Math.sin(t * 4) * 0.26 * plateAmt,
    0.12 * watchAmt
  );

  const shYaw = -Math.sin(armPh) * 0.15 * r;
  setBoneRot(b.clavicle_l, -0.08 * watchAmt, shYaw, -0.05 + breath * (1 - r) + 0.16 * watchAmt + 0.18 * stretchAmt + (0.14 + platePulse * 0.14) * plateAmt);
  setBoneRot(b.clavicle_r, -0.1 * interAmt, shYaw - 0.22 * interAmt, 0.05 - breath * (1 - r) - 0.18 * stretchAmt + (-0.14 + platePulse * 0.14) * plateAmt);

  const armRelax = baseArmRelax - 0.06 * r;
  const actSum = Math.min(1, watchAmt + lookAmt + stretchAmt);
  const lX = ((-armSw - 0.04 * (1 - r) * (1 - actSum) - 0.65 * watchAmt + 0.15 * lookAmt - 0.35 * stretchAmt) * (1 - plateAmt) + (-0.65 + platePulse * 0.35) * plateAmt) * (1 - interAmt) + 0.25 * interAmt;
  const lY = (-0.15 * (1 - r) * (1 - actSum) - 0.55 * watchAmt + 0.35 * lookAmt) * (1 - plateAmt) - 0.22 * plateAmt;
  const lZ = armRelax - 0.08 * watchAmt + 0.18 * lookAmt - 0.18 * stretchAmt;
  const lFX = ((-0.26 * (1 - r) * (1 - actSum) - 1.35 * watchAmt - 0.95 * lookAmt - 0.78 * r - Math.max(0, armSw) * 0.32) * (1 - plateAmt) + (-1.05 - Math.cos(t * 6.5) * 0.35) * plateAmt) * (1 - interAmt) - 0.45 * interAmt;

  const rX = ((armSw - 0.02 * (1 - r) * (1 - actSum) + 0.18 * (watchAmt + lookAmt) - 0.35 * stretchAmt) * (1 - plateAmt) + (-0.65 - platePulse * 0.35) * plateAmt) * (1 - interAmt) - 1.05 * interAmt;
  const rY = (0.15 * (1 - r) * (1 - actSum) - 0.35 * (watchAmt + lookAmt)) * (1 - plateAmt) + 0.22 * plateAmt + 0.2 * interAmt;
  const rZ = -armRelax - 0.18 * (watchAmt + lookAmt) + 0.18 * stretchAmt;
  const rFX = ((-0.24 * (1 - r) * (1 - actSum) - 0.95 * (watchAmt + lookAmt) - 0.78 * r - Math.max(0, -armSw) * 0.32) * (1 - plateAmt) + (-1.05 + Math.cos(t * 6.5) * 0.35) * plateAmt) * (1 - interAmt) - 0.75 * interAmt;

  setBoneRot(b.upperarm_l, lX, lY, lZ);
  setBoneRot(b.upperarm_r, rX, rY, rZ);
  setBoneRot(b.lowerarm_l, lFX, -0.18 * (1 - r) - 0.35 * watchAmt + 0.55 * lookAmt, 0);
  setBoneRot(b.lowerarm_r, rFX, 0.18 * (1 - r) - 0.55 * (watchAmt + lookAmt), 0);
  setBoneRot(b.thigh_l, legSw - 0.07 * (1 - r) * (1 - plateAmt) + (-0.18 + platePulse * 0.14) * plateAmt, 0, 0);
  setBoneRot(b.thigh_r, -legSw + 0.02 * (1 - r) * (1 - plateAmt) + (-0.18 - platePulse * 0.14) * plateAmt, 0, 0);
  setBoneRot(b.calf_l, lKnee + 0.09 * (1 - r) * (1 - plateAmt) + (0.36 - platePulse * 0.18) * plateAmt, 0, 0);
  setBoneRot(b.calf_r, rKnee + 0.06 * (1 - r) * (1 - plateAmt) + (0.36 + platePulse * 0.18) * plateAmt, 0, 0);
}

function evaluateMonsterFx(modeId, t) {
  if (!currentHolder) return;
  const baseScale = currentHolder.userData.fitScale || 1;
  currentHolder.scale.setScalar(baseScale);
  currentHolder.position.set(0, 0, 0);
  if (!autoSpin) { currentHolder.rotation.x = 0; currentHolder.rotation.z = 0; }

  if (modeId === 'fx:breathe') {
    const s = 1 + Math.sin(t * 2.8) * 0.03;
    currentHolder.scale.set(baseScale * (2 - s), baseScale * s, baseScale * (2 - s));
    currentHolder.position.y = Math.max(0, Math.sin(t * 2.8)) * 0.03;
  } else if (modeId === 'fx:hop') {
    const ph = (t * 2.4) % 1;
    const arc = Math.sin(ph * Math.PI);
    currentHolder.position.y = arc * 0.36;
    currentHolder.rotation.x = (ph < 0.5 ? -0.14 : 0.14) * arc;
  } else if (modeId === 'fx:lunge') {
    const ph = (t * 1.6) % 1;
    const l = ph < 0.35 ? -Math.sin((ph / 0.35) * Math.PI) * 0.18 : Math.sin(((ph - 0.35) / 0.65) * Math.PI) * 0.55;
    currentHolder.position.z = l;
    currentHolder.rotation.x = l * 0.45;
  } else if (modeId === 'fx:trip') {
    currentHolder.position.y = Math.abs(Math.sin(t * 5.2)) * 0.28;
    currentHolder.rotation.z = Math.sin(t * 4.0) * 0.18;
    currentHolder.rotation.y = Math.sin(t * 3.0) * 0.55;
    const hue = (t * 0.6) % 1;
    keyLight.color.setHSL(hue, 0.85, 0.65);
  }
  if (modeId !== 'fx:trip') {
    keyLight.color.setHex(0xfffaf0);
  }
}

let modeButtons = [];
let clipDropdown = null;

function selectMode(modeId) {
  activeMode = modeId;
  keyLight.color.setHex(0xfffaf0);
  modeButtons.forEach((b) => b.classList.toggle('active', b.dataset.mode === modeId));
  if (clipDropdown && modeId.startsWith('clip:')) {
    clipDropdown.value = modeId;
  }
  if (mixer) {
    mixer.stopAllAction();
    activeAction = null;
  }
  resetRigToBase();

  if (modeId.startsWith('clip:')) {
    const idx = Number(modeId.slice(5));
    const clip = allClips[idx];
    if (clip && currentRoot) {
      // Fresh mixer ensures mixer.time === 0 and action._startTime === 0 (exact game behavior!)
      mixer = new THREE.AnimationMixer(currentRoot);
      timelineDuration = Math.max(0.05, clip.duration || 1.0);
      activeAction = mixer.clipAction(clip);
      activeAction.reset();
      activeAction.setLoop(loopClip ? THREE.LoopRepeat : THREE.LoopOnce, loopClip ? Infinity : 1);
      activeAction.clampWhenFinished = !loopClip;
      activeAction.enabled = true;
      activeAction.setEffectiveWeight(1.0);
      activeAction.play();
      mixer.update(0);
      if (currentHolder) {
        currentHolder.position.y = /^Fly/i.test(clip.name || '') ? 0.24 : 0;
      }
    }
  } else {
    timelineDuration = modeId === 'proc:interact' ? 1.0 : modeId === 'proc:death' ? 1.5 : 3.0;
  }
  scrubber.max = String(timelineDuration.toFixed(3));
  timelineTime = 0;
  if (!modeId.startsWith('clip:')) {
    seekTo(0);
  } else {
    updateTimeUi();
  }
  setPlaying(true);
}

const FEATURED_CLIP_REGEX = /^(FlyIdle1|FlyForwardFireAttack1|GroundIdle1|GroundFireballAttack|GroundMeleeAttack1|RunningAttack|GroundSleep|GroundDeath|Idle|Walk|Run|Jump|Punch|Bite_Front|HitReact|Death|Idle_1|Attack_1|Attack_2|Damage_taken|Idle_Loop|Walk_Loop|Sprint_Loop|Jump_Start|PickUp_Table|Death01)$/i;

function rebuildClipHud() {
  clipHud.replaceChildren();
  modeButtons = [];
  clipDropdown = null;

  if (allClips.length > 8) {
    const navGroup = document.createElement('div');
    navGroup.className = 'pill-group';
    const prevBtn = makeBtn('◀', '', () => {
      const cur = activeMode.startsWith('clip:') ? Number(activeMode.slice(5)) : 0;
      const next = (cur - 1 + allClips.length) % allClips.length;
      selectMode('clip:' + next);
    });
    const sel = document.createElement('select');
    sel.className = 'clip-select';
    sel.title = 'Browse all embedded animation clips';
    allClips.forEach((clip, idx) => {
      const opt = document.createElement('option');
      opt.value = 'clip:' + idx;
      const dur = (clip.duration || 0).toFixed(2);
      opt.textContent = (idx + 1) + '/' + allClips.length + ' · ' + (clip.name || ('Clip ' + (idx + 1))) + ' (' + dur + 's)';
      sel.append(opt);
    });
    sel.addEventListener('change', () => selectMode(sel.value));
    clipDropdown = sel;
    const nextBtn = makeBtn('▶', '', () => {
      const cur = activeMode.startsWith('clip:') ? Number(activeMode.slice(5)) : 0;
      const next = (cur + 1) % allClips.length;
      selectMode('clip:' + next);
    });
    navGroup.append(prevBtn, sel, nextBtn);
    clipHud.append(navGroup);

    const featured = allClips
      .map((clip, idx) => ({ clip, idx }))
      .filter(({ clip }) => FEATURED_CLIP_REGEX.test(clip.name || ''))
      .slice(0, 10);
    const quickList = featured.length > 0 ? featured : allClips.slice(0, 8).map((clip, idx) => ({ clip, idx }));
    const qg = document.createElement('div');
    qg.className = 'pill-group';
    quickList.forEach(({ clip, idx }) => {
      const id = 'clip:' + idx;
      const b = makeBtn(clip.name || ('Clip ' + (idx + 1)), 'gold', () => selectMode(id));
      b.dataset.mode = id;
      modeButtons.push(b);
      qg.append(b);
    });
    clipHud.append(qg);
  } else if (allClips.length > 0) {
    const g = document.createElement('div');
    g.className = 'pill-group';
    allClips.forEach((clip, idx) => {
      const id = 'clip:' + idx;
      const b = makeBtn(clip.name || ('Clip ' + (idx + 1)), 'gold', () => selectMode(id));
      b.dataset.mode = id;
      modeButtons.push(b);
      g.append(b);
    });
    clipHud.append(g);
  }

  if (rigState && rigState.matchedCount >= 6) {
    const g = document.createElement('div');
    g.className = 'pill-group';
    PROC_MODES.forEach((m) => {
      const b = makeBtn(m.label, '', () => selectMode(m.id));
      b.dataset.mode = m.id;
      modeButtons.push(b);
      g.append(b);
    });
    clipHud.append(g);
  }

  const fg = document.createElement('div');
  fg.className = 'pill-group';
  FX_MODES.forEach((m) => {
    const b = makeBtn(m.label, '', () => selectMode(m.id));
    b.dataset.mode = m.id;
    modeButtons.push(b);
    fg.append(b);
  });
  clipHud.append(fg);
}

function updateTimeUi() {
  const totalFrames = Math.max(1, Math.round(timelineDuration * 60));
  const curFrame = Math.min(totalFrames, Math.round(timelineTime * 60));
  scrubber.value = String(timelineTime);
  timeReadout.textContent =
    'F ' + String(curFrame).padStart(3, '0') + ' / ' + String(totalFrames).padStart(3, '0') +
    ' · ' + timelineTime.toFixed(2) + ' / ' + timelineDuration.toFixed(2) + 's';
}

function seekTo(nextTime) {
  if (loopClip) {
    timelineTime = ((nextTime % timelineDuration) + timelineDuration) % timelineDuration;
  } else {
    timelineTime = Math.max(0, Math.min(timelineDuration, nextTime));
  }
  if (activeMode.startsWith('clip:') && mixer && activeAction) {
    activeAction.paused = false;
    activeAction.time = timelineTime;
    mixer.update(0);
  } else if (activeMode.startsWith('proc:')) {
    evaluateProcedural(activeMode, timelineTime);
  } else {
    evaluateMonsterFx(activeMode, timelineTime);
  }
  updateTimeUi();
}

function attachPropFromPayload(propData) {
  if (propHolder && propHolder.parent) {
    propHolder.parent.remove(propHolder);
  }
  propHolder = null;
  if (!propData || !(propData.buffer instanceof ArrayBuffer) || !currentHolder) return;

  loader.parse(propData.buffer.slice(0), '', (gltf) => {
    const root = gltf.scene || gltf.scenes[0];
    if (!root || !currentHolder) return;
    const box = new THREE.Box3().setFromObject(root);
    const size = box.getSize(new THREE.Vector3());
    const center = box.getCenter(new THREE.Vector3());
    const maxDim = Math.max(size.x, size.y, size.z, 0.001);
    root.position.sub(center);

    const wrap = new THREE.Group();
    wrap.add(root);
    const socket = propData.socket || 'stage';
    const b = rigState ? rigState.bones : {};
    const targetEntry =
      socket === 'hand_r' ? b.hand_r :
      socket === 'hand_l' ? b.hand_l :
      socket === 'head' ? b.head :
      socket === 'back' ? (b.spine_02 || b.spine_01) : null;

    if (targetEntry && targetEntry.bone) {
      const parentFit = currentHolder.userData.fitScale || 1;
      wrap.scale.setScalar((0.48 / maxDim) / parentFit);
      targetEntry.bone.add(wrap);
    } else {
      wrap.scale.setScalar(0.75 / maxDim);
      wrap.position.set(0.95, (size.y * (0.75 / maxDim)) * 0.5, 0.15);
      scene.add(wrap);
    }
    propHolder = wrap;
  });
}

function parseBufferAsync(buf) {
  return new Promise((resolve, reject) => loader.parse(buf, '', resolve, reject));
}

async function decodePngTexture(buf, isColor) {
  if (!(buf instanceof ArrayBuffer)) return null;
  const bmp = await createImageBitmap(new Blob([buf], { type: 'image/png' }));
  const tex = new THREE.Texture(bmp);
  tex.flipY = false;
  if (isColor) tex.colorSpace = THREE.SRGBColorSpace;
  tex.needsUpdate = true;
  return tex;
}

function decodeTgaTexture(buf, isColor) {
  if (!(buf instanceof ArrayBuffer)) return null;
  const tex = tgaLoader.parse(buf);
  if (tex) {
    if (isColor) tex.colorSpace = THREE.SRGBColorSpace;
    tex.needsUpdate = true;
  }
  return tex;
}

async function applyPhoenixTextures(root, skin) {
  if (!skin) return;
  const [bodyMap, bodyNorm, bodyRough, eyeMap, eyeEmissive] = await Promise.all([
    decodePngTexture(skin.bodyColor, true),
    decodePngTexture(skin.bodyNormal, false),
    decodePngTexture(skin.bodyRough, false),
    decodePngTexture(skin.eyeColor, true),
    decodePngTexture(skin.eyeEmissive, true),
  ]);
  const emColor = new THREE.Color(skin.emissiveHex || 0xff3300);
  root.traverse((child) => {
    if (!child.isMesh || !child.material) return;
    const mats = Array.isArray(child.material) ? child.material : [child.material];
    mats.forEach((mat) => {
      if (!mat) return;
      const isEye = (child.name || '').toLowerCase().includes('eye') || (mat.name || '').toLowerCase().includes('eye');
      if (isEye) {
        if (eyeMap) mat.map = eyeMap;
        if (eyeEmissive) {
          mat.emissiveMap = eyeEmissive;
          mat.emissive = new THREE.Color(0xffffff);
          mat.emissiveIntensity = 0.65;
        }
      } else {
        if (bodyMap) mat.map = bodyMap;
        if (bodyNorm) mat.normalMap = bodyNorm;
        if (bodyRough) mat.roughnessMap = bodyRough;
        mat.emissive = emColor;
        mat.emissiveIntensity = 0.14;
      }
      mat.needsUpdate = true;
    });
  });
}

function applySpiderTextures(root, skin) {
  if (!skin) return;
  const bodyMap = decodeTgaTexture(skin.bodyColor, true);
  const bodyNorm = decodeTgaTexture(skin.bodyNormal, false);
  const eyeMap = decodeTgaTexture(skin.eyeColor, true);
  root.traverse((child) => {
    if (!child.isMesh) return;
    const isEye = (child.name || '').toLowerCase().includes('eye');
    const newMat = new THREE.MeshStandardMaterial({
      map: isEye ? (eyeMap || bodyMap) : bodyMap,
      normalMap: isEye ? null : bodyNorm,
      roughness: 0.65,
      metalness: 0.15,
    });
    child.material = newMat;
  });
}

addEventListener('message', async (event) => {
  const data = event.data;
  if (!data) return;

  if (data.type === 'setProp') {
    lastPropPayload = data.buffer ? { buffer: data.buffer, socket: data.socket } : null;
    attachPropFromPayload(lastPropPayload);
    return;
  }

  if (!(data.buffer instanceof ArrayBuffer)) return;
  msg.textContent = 'Parsing 3D model & animations…';
  try {
    let root = null;
    let baseAnims = [];
    if (data.format === 'fbx') {
      root = fbxLoader.parse(data.buffer, '');
      baseAnims = Array.isArray(root.animations) ? root.animations.slice() : [];
    } else {
      const gltf = await parseBufferAsync(data.buffer);
      root = gltf.scene || gltf.scenes[0];
      baseAnims = Array.isArray(gltf.animations) ? gltf.animations.slice() : [];
    }

    if (currentHolder) scene.remove(currentHolder);
    if (skeletonHelper) { scene.remove(skeletonHelper); skeletonHelper = null; }
    if (propHolder && propHolder.parent) { propHolder.parent.remove(propHolder); propHolder = null; }
    if (!root) { msg.textContent = '3D file contained no scene.'; return; }

    if (data.phoenixSkin) {
      await applyPhoenixTextures(root, data.phoenixSkin);
    }
    if (data.spiderSkin) {
      applySpiderTextures(root, data.spiderSkin);
    }

    let meshCount = 0;
    let vertCount = 0;
    root.traverse((o) => {
      if (o.isMesh) {
        meshCount++;
        o.frustumCulled = false;
        if (o.geometry?.attributes?.position) vertCount += o.geometry.attributes.position.count;
        if (o.material) {
          const mats = Array.isArray(o.material) ? o.material : [o.material];
          mats.forEach((m) => { m.wireframe = wireframeOn; });
        }
      }
    });

    root.updateMatrixWorld(true);
    const box = new THREE.Box3().setFromObject(root);
    const size = box.getSize(new THREE.Vector3());
    const center = box.getCenter(new THREE.Vector3());
    const maxDim = Math.max(size.x, size.y, size.z, 0.001);
    const fitScale = 1.52 / maxDim;

    // Rest feet on studio floor (y = 0)
    root.position.set(-center.x, -box.min.y, -center.z);
    if (data.rigHint === 'legacy_mouse') {
      root.rotation.y = -Math.PI / 2;
    }

    const holder = new THREE.Group();
    holder.add(root);
    holder.scale.setScalar(fitScale);
    holder.userData.fitScale = fitScale;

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
    currentHolder = holder;
    currentRoot = root;
    rigHint = data.rigHint || '';
    modelHeight = Math.max(0.6, size.y * fitScale);

    allClips = baseAnims;
    if (Array.isArray(data.extraAnims)) {
      for (const extra of data.extraAnims) {
        if (extra && extra.buffer instanceof ArrayBuffer) {
          try {
            let clip = null;
            if (extra.format === 'fbx') {
              const fbxAnim = fbxLoader.parse(extra.buffer, '');
              if (fbxAnim.animations && fbxAnim.animations.length > 0) {
                clip = fbxAnim.animations[0].clone();
              }
            } else {
              const animGltf = await parseBufferAsync(extra.buffer);
              if (animGltf.animations && animGltf.animations.length > 0) {
                clip = animGltf.animations[0].clone();
              }
            }
            if (clip) {
              clip.name = extra.name || clip.name;
              allClips.push(clip);
            }
          } catch {}
        }
      }
    }

    mixer = new THREE.AnimationMixer(root);
    if (allClips.length > 0 && rigHint === 'rigify') {
      const idleClip = allClips.find((c) => c.name === 'Idle_Loop') || allClips[0];
      const act = mixer.clipAction(idleClip);
      act.play();
      mixer.update(0);
    }

    rigState = buildRigState(root, rigHint);
    if (rigState.boneCount > 0) {
      skeletonHelper = new THREE.SkeletonHelper(root);
      skeletonHelper.visible = bonesBtn.classList.contains('active');
      scene.add(skeletonHelper);
    }

    controls.target.set(0, Math.min(1.1, modelHeight * 0.52), 0);
    controls.update();

    statsBadge.textContent =
      meshCount + ' meshes · ' + vertCount.toLocaleString() + ' verts · ' +
      rigState.boneCount + ' bones · ' + allClips.length + ' clips';
    msg.textContent = 'Drag to orbit · Scroll to zoom · Space play/pause · ←/→ step frames · 1–9 clips';

    rebuildClipHud();
    if (allClips.length > 0) {
      let startIdx = -1;
      if (data.defaultClip) {
        startIdx = allClips.findIndex((c) => (c.name || '').toLowerCase() === String(data.defaultClip).toLowerCase());
      }
      if (startIdx < 0) {
        startIdx = allClips.findIndex((c) => /^(FlyIdle1|Idle_1|Idle_Loop|Idle)$/i.test(c.name || ''));
      }
      if (startIdx < 0) {
        startIdx = allClips.findIndex((c) => /idle/i.test(c.name || ''));
      }
      selectMode('clip:' + (startIdx >= 0 ? startIdx : 0));
    } else if (rigState.matchedCount >= 6) {
      selectMode('proc:idle');
    } else {
      selectMode(data.threejs ? 'fx:static' : 'fx:breathe');
      if (data.threejs && !autoSpin) {
        autoSpin = true;
        spinBtn.classList.add('active');
      }
    }

    if (lastPropPayload) {
      attachPropFromPayload(lastPropPayload);
    }
  } catch (err) {
    msg.textContent = 'Failed to parse 3D geometry: ' + (err?.message || 'parse_error');
  }
});

addEventListener('keydown', (e) => {
  if (e.code === 'Space') { e.preventDefault(); playPauseBtn.click(); }
  else if (e.code === 'ArrowLeft') { e.preventDefault(); stepBackBtn.click(); }
  else if (e.code === 'ArrowRight') { e.preventDefault(); stepFwdBtn.click(); }
  else if (e.key >= '1' && e.key <= '9') {
    const idx = Number(e.key) - 1;
    if (modeButtons[idx]) modeButtons[idx].click();
  }
});

addEventListener('resize', () => {
  camera.aspect = innerWidth / innerHeight;
  camera.updateProjectionMatrix();
  renderer.setSize(innerWidth, innerHeight);
});

let prevNow = performance.now();
(function tick(now) {
  requestAnimationFrame(tick);
  const dt = Math.min(0.05, Math.max(0, (now - prevNow) / 1000));
  prevNow = now;

  if (currentHolder && autoSpin) {
    currentHolder.rotation.y += dt * 0.65;
  }
  if (isPlaying && currentHolder) {
    if (activeMode.startsWith('clip:') && mixer && activeAction) {
      // Exact game playback path: advance mixer directly by delta
      mixer.update(dt * playbackSpeed);
      timelineTime = Math.min(timelineDuration, Math.max(0, activeAction.time || 0));
      updateTimeUi();
      if (!loopClip && activeAction.paused) {
        setPlaying(false);
      }
    } else {
      const next = timelineTime + dt * playbackSpeed;
      if (!loopClip && next >= timelineDuration) {
        seekTo(timelineDuration);
        setPlaying(false);
      } else {
        seekTo(next);
      }
    }
  }
  controls.update();
  renderer.render(scene, camera);
})(prevNow);
<\/script></body></html>`;

async function fetchGlbBufferWithFallback(rawPath) {
  const canonical = String(rawPath || '').trim();
  if (!canonical) return null;
  const candidates = [canonical];
  const localAlt = resolveGeneticUrl(canonical, 'glb');
  if (localAlt !== canonical) candidates.push(localAlt);
  const strippedPublic = canonical.replace(/^\/public\//, '/');
  if (strippedPublic !== canonical && !candidates.includes(strippedPublic)) {
    candidates.push(strippedPublic);
  }
  for (const url of candidates) {
    try {
      const r = await fetch(encodeURI(url), { credentials: 'same-origin', cache: 'no-store' });
      if (r.ok) {
        return { buffer: await r.arrayBuffer(), loadedFrom: url };
      }
    } catch {
      // Try next fallback candidate
    }
  }
  return null;
}

function ensureViewerFrameReady(onReady) {
  if (glbPreviewFrame.dataset.ready === '1' && glbPreviewFrame.contentWindow) {
    onReady();
  } else {
    glbPreviewFrame.addEventListener('load', () => {
      glbPreviewFrame.dataset.ready = '1';
      onReady();
    }, { once: true });
    glbPreviewFrame.srcdoc = ISOLATED_VIEWER_SRCDOC;
  }
}

async function openGlbPreview(rawPath, titleLabel, threejsMeta, options = {}) {
  const canonical = String(rawPath || '').trim();
  const lower = canonical.toLowerCase();
  if (!canonical || (!lower.endsWith('.glb') && !lower.endsWith('.gltf') && !lower.endsWith('.fbx'))) {
    statusEl.textContent = 'No .glb/.gltf/.fbx model path is configured for this item.';
    return;
  }
  if (!options.keepPreset && motionPresetSelect) {
    motionPresetSelect.value = '';
  }
  const format = options.format || (lower.endsWith('.fbx') ? 'fbx' : 'gltf');
  glbPreviewHeading.textContent = `3D Motion & .glb Studio — ${titleLabel}`;
  glbPreviewMeta.textContent = `Loading ${canonical} inside cookie-isolated sandbox…`;
  glbPreviewPanel.hidden = false;
  glbPreviewPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

  const mainRes = await fetchGlbBufferWithFallback(canonical);
  if (!mainRes) {
    glbPreviewMeta.textContent = `3D model file not found at ${canonical}.`;
    return;
  }

  const extraAnims = [];
  const transferList = [mainRes.buffer];
  if (Array.isArray(options.extraAnims)) {
    for (const animDef of options.extraAnims) {
      const res = await fetchGlbBufferWithFallback(animDef.path);
      if (res) {
        extraAnims.push({ name: animDef.name, format: animDef.format || 'gltf', buffer: res.buffer });
        transferList.push(res.buffer);
      }
    }
  }

  let phoenixSkin = null;
  if (options.phoenixSkin) {
    phoenixSkin = { emissiveHex: options.phoenixSkin.emissiveHex };
    for (const k of ['bodyColor', 'bodyNormal', 'bodyRough', 'eyeColor', 'eyeEmissive']) {
      if (options.phoenixSkin[k]) {
        const texRes = await fetchGlbBufferWithFallback(options.phoenixSkin[k]);
        if (texRes) {
          phoenixSkin[k] = texRes.buffer;
          transferList.push(texRes.buffer);
        }
      }
    }
  }

  let spiderSkin = null;
  if (options.spiderSkin) {
    spiderSkin = {};
    for (const k of ['bodyColor', 'bodyNormal', 'eyeColor']) {
      if (options.spiderSkin[k]) {
        const texRes = await fetchGlbBufferWithFallback(options.spiderSkin[k]);
        if (texRes) {
          spiderSkin[k] = texRes.buffer;
          transferList.push(texRes.buffer);
        }
      }
    }
  }

  ensureViewerFrameReady(() => {
    try {
      glbPreviewFrame.contentWindow.postMessage({
        buffer: mainRes.buffer,
        format,
        threejs: threejsMeta || null,
        rigHint: options.rigHint || '',
        defaultClip: options.defaultClip || '',
        extraAnims,
        phoenixSkin,
        spiderSkin,
      }, '*', transferList);
      const clipNote = extraAnims.length ? ` + ${extraAnims.length} animation files` : '';
      glbPreviewMeta.textContent = `Loaded ${(mainRes.buffer.byteLength / 1024).toFixed(1)} KB from ${mainRes.loadedFrom}${clipNote}`;
    } catch {
      glbPreviewMeta.textContent = 'Unable to pass 3D buffer to preview frame.';
    }
  });
}

async function openMotionPreset(presetKey) {
  const preset = MOTION_PRESETS[presetKey];
  if (!preset) return;
  if (motionPresetSelect) motionPresetSelect.value = presetKey;
  await openGlbPreview(preset.path, preset.label, null, {
    keepPreset: true,
    format: preset.format || '',
    rigHint: preset.rigHint || '',
    defaultClip: preset.defaultClip || '',
    extraAnims: preset.extraAnims || [],
    phoenixSkin: preset.phoenixSkin || null,
    spiderSkin: preset.spiderSkin || null,
  });
}

async function syncCompanionProp() {
  if (!motionPropSelect || !glbPreviewFrame.contentWindow || glbPreviewFrame.dataset.ready !== '1') return;
  const rawPath = motionPropSelect.value;
  if (!rawPath) {
    glbPreviewFrame.contentWindow.postMessage({ type: 'setProp', buffer: null }, '*');
    return;
  }
  const res = await fetchGlbBufferWithFallback(rawPath);
  if (!res) {
    glbPreviewMeta.textContent = `Companion prop .glb not found at ${rawPath}.`;
    return;
  }
  const socket = motionPropSocket ? motionPropSocket.value : 'hand_r';
  glbPreviewFrame.contentWindow.postMessage({ type: 'setProp', buffer: res.buffer, socket }, '*', [res.buffer]);
}

function populatePropDropdown(items) {
  if (!motionPropSelect) return;
  const prev = motionPropSelect.value;
  const noneOpt = document.createElement('option');
  noneOpt.value = '';
  noneOpt.textContent = 'None (No Prop)';
  const frag = document.createDocumentFragment();
  frag.append(noneOpt);
  items.filter((it) => it.image_type === 'glb' && it.image_path).forEach((it) => {
    const opt = document.createElement('option');
    opt.value = it.image_path;
    opt.textContent = `#${it.catalog_id} · ${it.display_title} (${it.trait_type})`;
    frag.append(opt);
  });
  motionPropSelect.replaceChildren(frag);
  if (prev && Array.from(motionPropSelect.options).some((o) => o.value === prev)) {
    motionPropSelect.value = prev;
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

    catalogGlbItems = body.items;
    populatePropDropdown(catalogGlbItems);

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
if (enlargeGlbPreviewBtn) {
  enlargeGlbPreviewBtn.addEventListener('click', () => {
    const big = glbPreviewFrame.classList.toggle('enlarged');
    enlargeGlbPreviewBtn.textContent = big ? 'Compact' : 'Enlarge';
  });
}
if (openMotionStudioBtn) {
  openMotionStudioBtn.addEventListener('click', () => {
    const key = (motionPresetSelect && motionPresetSelect.value) ? motionPresetSelect.value : 'narrrf_v2';
    openMotionPreset(key);
  });
}
if (motionPresetSelect) {
  motionPresetSelect.addEventListener('change', () => {
    if (motionPresetSelect.value) openMotionPreset(motionPresetSelect.value);
  });
}
if (motionPropSelect) motionPropSelect.addEventListener('change', syncCompanionProp);
if (motionPropSocket) motionPropSocket.addEventListener('change', syncCompanionProp);
if (motionLocalGlbBtn && motionLocalGlbInput) {
  motionLocalGlbBtn.addEventListener('click', () => motionLocalGlbInput.click());
  motionLocalGlbInput.addEventListener('change', async () => {
    const file = motionLocalGlbInput.files?.[0];
    if (!file) return;
    if (motionPresetSelect) motionPresetSelect.value = '';
    glbPreviewHeading.textContent = `3D Motion & .glb Studio — Local: ${file.name}`;
    glbPreviewMeta.textContent = `Reading local ${file.name} in memory (zero server upload)…`;
    glbPreviewPanel.hidden = false;
    glbPreviewPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    const buf = await file.arrayBuffer();
    ensureViewerFrameReady(() => {
      const localFmt = file.name.toLowerCase().endsWith('.fbx') ? 'fbx' : 'gltf';
      glbPreviewFrame.contentWindow.postMessage({ buffer: buf, format: localFmt, threejs: null, rigHint: '' }, '*', [buf]);
      glbPreviewMeta.textContent = `Loaded local ${file.name} (${(file.size / 1024).toFixed(1)} KB, client-only sandbox)`;
    });
    motionLocalGlbInput.value = '';
  });
}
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
