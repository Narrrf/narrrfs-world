<?php
declare(strict_types=1);

define('NARRRFS_SESSION_READ_ONLY', true);

require_once __DIR__ . '/../../api/config/admin-authorization.php';

narrrfs_require_admin_request('owner_control.genetic_catalog_manager.ui.v1');

$writeEnabled = getenv('NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_WRITE_ENABLED') === '1';
$uploadEnabled = getenv('NARRRFS_OWNER_GENETIC_CATALOG_MANAGER_UPLOAD_ENABLED') === '1';
$worldFoundryReadEnabled = getenv('NARRRFS_OWNER_WORLD_FOUNDRY_READ_ENABLED') === '1';
$worldFoundryWriteEnabled = getenv('NARRRFS_OWNER_WORLD_FOUNDRY_WRITE_ENABLED') === '1';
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
  .foundry-grid { display: grid; grid-template-columns: minmax(320px, 580px) minmax(320px, 1fr); gap: 16px; align-items: start; margin-top: 12px; }
  .foundry-canvas-wrap { background: #0b1118; border: 1px solid #2f4052; border-radius: 10px; padding: 10px; display: flex; flex-direction: column; gap: 8px; }
  canvas#foundryMapCanvas { width: 100%; max-width: 560px; aspect-ratio: 1 / 1; background: #070b12; border: 1px solid #35495e; border-radius: 8px; cursor: crosshair; display: block; margin: 0 auto; }
  .foundry-tools { display: flex; flex-wrap: wrap; gap: 6px; }
  .foundry-tools button.active { background: #f6cc65; color: #11161c; border-color: #f6cc65; font-weight: 700; }
  .foundry-badges { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0; }
  .foundry-badge { font-size: .78rem; padding: 4px 9px; border-radius: 999px; background: #131f2b; border: 1px solid #2f4356; color: #cbe0f5; }
  .foundry-badge.warn { border-color: #f59e0b; color: #fde68a; }
  .foundry-box { background: #101821; border: 1px solid #283848; border-radius: 10px; padding: 12px; margin-bottom: 12px; }
  .foundry-box h3 { margin: 0 0 8px; font-size: .96rem; color: #f6cc65; }
  .foundry-guide { background: #0e1722; border: 1px solid #2f455c; border-radius: 10px; padding: 10px 14px; margin: 10px 0 12px; }
  .foundry-guide summary { cursor: pointer; font-weight: 700; color: #f6cc65; font-size: .92rem; }
  .foundry-guide-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 10px; margin-top: 10px; }
  .foundry-guide-step { background: #131f2d; border: 1px solid #26384b; border-radius: 8px; padding: 10px; font-size: .81rem; line-height: 1.45; color: #d3e1ef; }
  .foundry-guide-step strong { color: #7dd3fc; display: block; margin-bottom: 4px; font-size: .85rem; }
  .foundry-form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; }
  .foundry-form-grid label { display: flex; flex-direction: column; gap: 3px; font-size: .78rem; color: #9fb2c4; }
  @media (max-width: 980px) {
    .foundry-grid { grid-template-columns: 1fr; }
  }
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
    <button id="openWorldFoundryBtn" type="button">🗺️ 3D World, Enemy &amp; Glyph Foundry</button>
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

  <section id="worldFoundryPanel" class="panel" hidden aria-label="3D World, Enemy AI and ABC Glyph Foundry">
    <div class="row" style="justify-content: space-between; margin-top: 0;">
      <div>
        <h2 style="margin: 0;">🗺️ 3D World, Enemy AI &amp; ABC Glyph Foundry (blueprint_schema_v1)</h2>
        <p class="meta" style="margin: 4px 0 0;">Design modular Zelda Sub-Rooms &amp; Arena Trials with Standard Enemies, capped Premium Bosses (Phoenix / Alien Spider), 36 3D ABC/0–9 Glyph Monuments, and Genetic Catalog gates.</p>
      </div>
      <div class="row" style="margin-top: 0; gap: 8px;">
        <button id="closeWorldFoundryBtn" type="button">Close Foundry</button>
      </div>
    </div>

    <details class="foundry-guide" open>
      <summary>📖 Team &amp; Employee Quick-Start Guide — How to Build a Room, Enemies &amp; 3D ABC Glyph Riddle in 5 Easy Steps</summary>
      <div class="foundry-guide-grid">
        <div class="foundry-guide-step">
          <strong>1️⃣ Choose Room &amp; Level</strong>
          Pick a template or <em>New Blank Sub-Room</em> above, then set <strong>Blueprint ID</strong>, <strong>Parent Level (LEVEL 1–6)</strong>, <strong>Room Size</strong>, and an <strong>Atmosphere Theme</strong> (Crypt, Gold Vault, Slime, Volcanic, Frost). Keep Player Spawn (🟢 S) at least 8 units away from the Return Portal (🔵 EXIT).
        </div>
        <div class="foundry-guide-step">
          <strong>2️⃣ Place Standard Enemies vs. Bosses</strong>
          Use <strong>👾 + Standard Enemy</strong> for normal monsters (up to <strong>16 per room</strong>):
          <br>• <em>Patrol Guard:</em> walks waypoints (click <strong>🛤️ + Enemy Waypoint</strong> to draw a patrol line) and chases nearby players.
          <br>• <em>Wave Chaser:</em> rushes the player immediately.
          <br>• <em>Ranged Flyer:</em> hovers and shoots glowing orbs.
          <br>Use <strong>👑 + Premium Boss</strong> (Phoenix / Alien Spider) only for hero boss rooms (capped at <strong>1 per room</strong> to keep mobile FPS smooth). Players defeat enemies via <strong>Jump-Stomp</strong> or <strong>[E] Cheese Pulse</strong>!
        </div>
        <div class="foundry-guide-step">
          <strong>3️⃣ Create a 3D ABC / 0–9 Glyph Riddle</strong>
          Type any word or number code (e.g. <code>MICE</code>, <code>CHEESE</code>, <code>1337</code>) into <strong>Target Word / Code</strong> and click <strong>⚡ Auto-Place Target Word + 2 Decoy 3D Glyphs</strong> (or place extra letters manually). Gold tokens are valid word letters; red-ringed tokens are decoys that reset the player's sequence if pressed!
        </div>
        <div class="foundry-guide-step">
          <strong>4️⃣ Connect Genetic Item Entry Gate</strong>
          Set the <strong>Outdoor Guardian</strong> &amp; <strong>Portal Arch (dx, dz)</strong> in the parent level and select a <strong>Required Genetic Item</strong> from the live Genetic Catalog. Keep <em>Allow Guest / Explorer Fallback</em> checked during testing so testers without that NFT item can still enter; players who equip a Genetic Item in their <code>[I]</code> Bag get a cyan hint glow on the next 3D Glyph!
        </div>
        <div class="foundry-guide-step">
          <strong>5️⃣ Preview, Playtest &amp; Publish LIVE (Zero Restart!)</strong>
          • Click <strong>👁️ 3D Room Preview</strong> to inspect the room in 3D right on this page.
          <br>• Click <strong>🎮 Push Local Sandbox</strong> to test locally in your own browser first.
          <br>• Click <strong>💾 Save Draft to DB</strong> to store on the server without showing players yet, or click <strong>🚀 Publish LIVE to Server DB</strong> to make your room, enemies &amp; 3D ABC Glyphs immediately live for all players with <strong>zero Render restart</strong>!
        </div>
      </div>
    </details>

    <div class="motion-studio-bar" aria-label="World Foundry lifecycle toolbar">
      <label>Load Live DB Room, Shipped Blueprint, or Draft
        <select id="foundryTemplateSelect">
          <option value="shipped:level3_crypt">📜 Shipped: Level 3 — Ancient ABC Glyph Crypt</option>
          <option value="new:blank_crypt">✨ New Blank 56×56 Sub-Room Blueprint</option>
        </select>
      </label>
      <div class="row" style="margin-top: 0; gap: 6px; flex-wrap: wrap;">
        <button id="foundrySaveDbDraftBtn" type="button">💾 Save Draft to DB</button>
        <button id="foundryPublishDbLiveBtn" type="button" class="primary">🚀 Publish LIVE to Server DB</button>
        <button id="foundryUnpublishDbBtn" type="button" hidden>⏸️ Unpublish DB Room</button>
        <button id="foundryPreview3dRoomBtn" type="button">👁️ 3D Room Preview</button>
        <button id="foundryPushLiveDraftBtn" type="button">🎮 Push Local Sandbox</button>
        <input id="foundryImportJsonInput" type="file" accept=".json,application/json" hidden>
        <button id="foundryImportJsonBtn" type="button">📂 Import .json</button>
        <button id="foundryDownloadJsonBtn" type="button">💾 Export .json</button>
        <button id="foundryCopyJsonBtn" type="button">📋 Copy JSON</button>
        <button id="foundryClearDraftsBtn" type="button">🗑️ Clear Local Sandbox</button>
      </div>
    </div>

    <div class="foundry-badges" aria-label="Room budget and tier caps">
      <span id="foundryBadgeStandard" class="foundry-badge">👾 Standard Enemies: 0 / 16</span>
      <span id="foundryBadgePremium" class="foundry-badge">👑 Premium Bosses: 0 / 1 (Cap Enforced)</span>
      <span id="foundryBadgeLights" class="foundry-badge">💡 Crystal Lights: 0 / 4</span>
      <span id="foundryBadgeGlyphs" class="foundry-badge">🔤 3D ABC Glyphs: 0</span>
    </div>
    <p id="foundryStatusMsg" class="note" style="margin-bottom: 8px;">Ready — click entities on the 2D grid to inspect/drag, or choose a placement tool below.</p>

    <div class="foundry-grid">
      <div class="foundry-canvas-wrap">
        <div class="foundry-tools" id="foundryViewTabs" role="tablist" aria-label="Canvas View Mode" style="margin-bottom: 4px;">
          <button type="button" id="foundryViewInteriorBtn" class="active" role="tab" aria-selected="true">🏠 Sub-Room Interior</button>
          <button type="button" id="foundryViewMainGateBtn" role="tab" aria-selected="false">🚪 Place Gate on Main Level</button>
        </div>
        <div class="foundry-tools" role="toolbar" aria-label="Map placement tools">
          <button type="button" data-foundry-tool="select" class="active">🖱️ Select / Drag</button>
          <button type="button" data-foundry-tool="enemy_standard">👾 + Standard Enemy</button>
          <button type="button" data-foundry-tool="enemy_premium">👑 + Premium Boss</button>
          <button type="button" data-foundry-tool="waypoint">🛤️ + Enemy Waypoint</button>
          <button type="button" data-foundry-tool="glyph">🔤 + 3D ABC Glyph</button>
          <button type="button" data-foundry-tool="pillar">🏛️ + Pillar</button>
          <button type="button" data-foundry-tool="torch">💎 + Torch</button>
          <button type="button" data-foundry-tool="hazard">🧪 + Hazard</button>
        </div>
        <div class="motion-studio-bar" style="margin: 4px 0; padding: 8px;">
          <label>New Standard Enemy Model
            <select id="foundryQuickStandardModel"></select>
          </label>
          <label>New Premium Boss (Max 1)
            <select id="foundryQuickPremiumModel"></select>
          </label>
          <label>New 3D Glyph (A–Z / 0–9)
            <select id="foundryQuickGlyphChar"></select>
          </label>
        </div>
        <canvas id="foundryMapCanvas" width="560" height="560"></canvas>
        <p class="meta" style="margin: 0; font-size: .76rem;">North (−Z) is Up · Drag any token to move (0.5-unit snap) · 🟢 S = Spawn · 🔵 EXIT = Return Portal · 🟡 ★ = Reward Shrine · Gold = Word Glyphs · Red Ring = Decoy Glyphs</p>
      </div>

      <div>
        <div class="foundry-box">
          <h3>🎯 Selected Map Entity Inspector</h3>
          <p id="foundrySelectedEmpty" class="meta" style="margin: 0;">Click any Enemy, 3D ABC Glyph, Pillar, Torch, Hazard, Spawn, Return Portal, or Shrine on the map to configure it.</p>
          <div id="foundrySelectedFields" hidden>
            <div class="foundry-form-grid" id="foundryEntityDynamicGrid"></div>
            <div class="row" style="margin-top: 10px; gap: 8px;">
              <button id="foundryPreviewEntity3dBtn" type="button" hidden>🎬 Inspect in 3D Motion Studio</button>
              <button id="foundryClearWaypointsBtn" type="button" hidden>🛤️ Reset Patrol Waypoints</button>
              <button id="foundryDeleteEntityBtn" type="button" hidden>🗑️ Delete Selected</button>
            </div>
          </div>
        </div>

        <div class="foundry-box">
          <h3>🔤 3D ABC &amp; 0–9 Glyph Word / Cipher Riddle</h3>
          <div class="foundry-form-grid">
            <label style="grid-column: 1 / -1; flex-direction: row; align-items: center; gap: 8px;">
              <input id="foundryGlyphEnabled" type="checkbox" checked>
              <span>Enable 3D ABC Glyph Word Riddle on this level (uncheck for normal Main Levels without a word riddle)</span>
            </label>
            <label>Target Word / Code (A–Z, 0–9)
              <input id="foundryGlyphWord" type="text" maxlength="12" value="MICE" placeholder="e.g. MICE, CHEESE, 1337">
            </label>
            <label>Monument Height (Units)
              <input id="foundryGlyphHeight" type="number" step="0.2" min="1.5" max="10" value="3.5">
            </label>
            <label style="grid-column: 1 / -1;">Riddle Clue Toast
              <input id="foundryGlyphClue" type="text" maxlength="200" value="Spell the 4-letter rulers of the Cheese Temple: M · I · C · E!">
            </label>
          </div>
          <div class="row" style="margin-top: 8px; gap: 8px;">
            <button id="foundryAutoLayoutGlyphsBtn" type="button">⚡ Auto-Place Target Word + 2 Decoy 3D Glyphs</button>
            <button id="foundryPreviewGlyph3dBtn" type="button">🔍 Spin Selected 3D Glyph .glb</button>
          </div>
        </div>

        <div class="foundry-box">
          <h3>🏰 Room Dimensions, Theme &amp; Genetic Entry Gate</h3>
          <div class="foundry-form-grid">
            <label>Blueprint ID
              <input id="foundryBpId" type="text" maxlength="80" value="LEVEL3_ABC_GLYPH_CRYPT_01">
            </label>
            <label>Parent Level
              <select id="foundryParentLevel">
                <option value="LEVEL1">LEVEL 1 (Cheese Temple)</option>
                <option value="LEVEL2">LEVEL 2 (The Spawn / Gallery)</option>
                <option value="LEVEL3" selected>LEVEL 3 (The Hunt Arena)</option>
                <option value="LEVEL4">LEVEL 4 (First Shot Arena)</option>
                <option value="LEVEL5">LEVEL 5 (Cheese Metro Walk)</option>
                <option value="LEVEL6">LEVEL 6 (Phoenix &amp; Spider Raid)</option>
              </select>
            </label>
            <label>Sub-Room Title
              <input id="foundryBpTitle" type="text" maxlength="100" value="Ancient ABC Glyph Crypt">
            </label>
            <label>Atmosphere Theme
              <select id="foundryThemePreset">
                <option value="crypt">🌌 Abyssal Glyph Crypt</option>
                <option value="gold_vault">🧀 Golden Cheese Vault</option>
                <option value="slime_cave">🧪 Toxic Slime Cavern</option>
                <option value="volcanic">🔥 Volcanic Ember Sanctum</option>
                <option value="frost">❄️ Frost Crystal Shrine</option>
              </select>
            </label>
            <label>Map Mode
              <select id="foundryRoomMode">
                <option value="subroom">🚪 Enclosed Zelda Sub-Room (Walls + Portal)</option>
                <option value="outdoor_overlay">🏞️ Open Big Main Level Overlay (Direct on Arena)</option>
              </select>
            </label>
            <label>Room Width (X)
              <input id="foundryRoomW" type="number" min="24" max="180" step="2" value="56">
            </label>
            <label>Room Depth (Z)
              <input id="foundryRoomD" type="number" min="24" max="180" step="2" value="56">
            </label>
            <label>Outdoor Guardian Name
              <input id="foundryGuardianName" type="text" maxlength="80" value="Cheese God Cake">
            </label>
            <label>Guardian Offset (dx, dz)
              <div style="display:flex; gap:4px;">
                <input id="foundryGuardianDx" type="number" step="1" value="70" style="width:50%;">
                <input id="foundryGuardianDz" type="number" step="1" value="-70" style="width:50%;">
              </div>
            </label>
            <label>Outdoor Portal Arch (dx, dz)
              <div style="display:flex; gap:4px;">
                <input id="foundryPortalDx" type="number" step="0.5" value="0" style="width:50%;">
                <input id="foundryPortalDz" type="number" step="0.5" value="-78.2" style="width:50%;">
              </div>
            </label>
            <label>Required Genetic Item ([I] Bag)
              <select id="foundryRequiredItem">
                <option value="any">Any Equipped Genetic Relic</option>
              </select>
            </label>
            <label>Vault Reward (dSPOINC Preview)
              <input id="foundryRewardDspoinc" type="number" min="0" max="1000000" step="1000" value="30000">
            </label>
            <label style="justify-content: end;">
              <span><input id="foundryShrineEnabled" type="checkbox" checked> Spawn Reward Diamond Shrine (💎)</span>
              <span><input id="foundryExplorerFallback" type="checkbox" checked> Allow Guest / Explorer Fallback</span>
            </label>
          </div>
          <p id="foundryLevelInfo" class="meta" style="margin: 8px 0 0; font-size: .8rem; color: #93c5fd;"></p>
        </div>
      </div>
    </div>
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

  if (data.type === 'previewBlueprintRoom' && data.blueprint) {
    const bp = data.blueprint;
    if (currentHolder) scene.remove(currentHolder);
    if (skeletonHelper) { scene.remove(skeletonHelper); skeletonHelper = null; }
    if (propHolder && propHolder.parent) { propHolder.parent.remove(propHolder); propHolder = null; }
    mixer = null;
    activeAction = null;
    allClips = [];
    rebuildClipHud();

    const roomRoot = new THREE.Group();
    const w = Math.max(20, Number(bp.room?.width || 56));
    const d = Math.max(20, Number(bp.room?.depth || 56));
    const h = Math.max(8, Number(bp.room?.height || 16));
    const sc = 3.2 / Math.max(w, d);
    const theme = bp.room?.theme || {};

    const floor = new THREE.Mesh(
      new THREE.PlaneGeometry(w, d),
      new THREE.MeshStandardMaterial({ color: theme.floorColor ?? 0x15192b, roughness: 0.85 })
    );
    floor.rotation.x = -Math.PI / 2;
    roomRoot.add(floor);

    const wallMat = new THREE.MeshStandardMaterial({
      color: theme.wallColor ?? 0x222842,
      transparent: true,
      opacity: 0.34,
      roughness: 0.8
    });
    const wallSpecs = [
      [w, h, 1.2, 0, h * 0.5, -d * 0.5],
      [w, h, 1.2, 0, h * 0.5, d * 0.5],
      [1.2, h, d, -w * 0.5, h * 0.5, 0],
      [1.2, h, d, w * 0.5, h * 0.5, 0],
    ];
    for (const ws of wallSpecs) {
      const wm = new THREE.Mesh(new THREE.BoxGeometry(ws[0], ws[1], ws[2]), wallMat);
      wm.position.set(ws[3], ws[4], ws[5]);
      roomRoot.add(wm);
    }

    const pillarMat = new THREE.MeshStandardMaterial({ color: theme.pillarColor ?? 0x313a5e, roughness: 0.7 });
    for (const p of (bp.pillars || [])) {
      const pr = Number(p.radius || 1.35);
      const ph = Number(p.height || h);
      const pm = new THREE.Mesh(new THREE.CylinderGeometry(pr, pr * 1.12, ph, 10), pillarMat);
      pm.position.set(Number(p.x || 0), ph * 0.5, Number(p.z || 0));
      roomRoot.add(pm);
    }

    for (const t of (bp.torches || [])) {
      const tc = t.color ?? theme.torchColor ?? 0x38bdf8;
      const tm = new THREE.Mesh(
        new THREE.OctahedronGeometry(0.95, 0),
        new THREE.MeshStandardMaterial({ color: tc, emissive: new THREE.Color(tc), emissiveIntensity: 1.4 })
      );
      tm.position.set(Number(t.x || 0), Number(t.y || 5), Number(t.z || 0));
      roomRoot.add(tm);
    }

    for (const hz of (bp.hazards || [])) {
      const hm = new THREE.Mesh(
        new THREE.BoxGeometry(Number(hz.width || 5.5), 0.25, Number(hz.depth || 5.5)),
        new THREE.MeshStandardMaterial({ color: 0x22c55e, emissive: new THREE.Color(0x15803d), emissiveIntensity: 0.9 })
      );
      hm.position.set(Number(hz.x || 0), 0.14, Number(hz.z || 0));
      roomRoot.add(hm);
    }

    const wordSet = new Set(String(bp.glyphRiddle?.targetWord || '').toUpperCase().split(''));
    for (const g of (bp.glyphRiddle?.placements || [])) {
      const isWord = wordSet.has(String(g.char || '').toUpperCase());
      const ped = new THREE.Mesh(
        new THREE.CylinderGeometry(1.3, 1.6, 0.8, 8),
        new THREE.MeshStandardMaterial({ color: 0x272a3a })
      );
      ped.position.set(Number(g.x || 0), 0.4, Number(g.z || 0));
      const mon = new THREE.Mesh(
        new THREE.BoxGeometry(1.7, Number(bp.glyphRiddle?.monumentHeight || 3.5), 0.65),
        new THREE.MeshStandardMaterial({
          color: isWord ? 0xfacc15 : 0xef4444,
          emissive: new THREE.Color(isWord ? 0xb45309 : 0x991b1b),
          emissiveIntensity: 0.85
        })
      );
      mon.position.set(0, 0.4 + Number(bp.glyphRiddle?.monumentHeight || 3.5) * 0.5 + 0.25, 0);
      ped.add(mon);
      roomRoot.add(ped);
    }

    for (const en of (bp.enemies || [])) {
      const isPrem = /^(phoenix|phoenix_gold|alien_spider|destroyer|god_cake)$/.test(en.modelId || '');
      const em = new THREE.Mesh(
        new THREE.ConeGeometry(isPrem ? 2.1 : 1.3, isPrem ? 5.6 : 3.3, 8),
        new THREE.MeshStandardMaterial({
          color: isPrem ? 0xc084fc : 0xf97316,
          emissive: new THREE.Color(isPrem ? 0x7e22ce : 0x9a3412),
          emissiveIntensity: 0.75
        })
      );
      const ey = Number(en.hoverHeight || 0) + (isPrem ? 2.8 : 1.65);
      em.position.set(Number(en.x || 0), ey, Number(en.z || 0));
      roomRoot.add(em);
    }

    if (bp.rewardShrine) {
      const sm = new THREE.Mesh(
        new THREE.OctahedronGeometry(1.5, 0),
        new THREE.MeshStandardMaterial({ color: 0xfacc15, emissive: new THREE.Color(0xf59e0b), emissiveIntensity: 1.4 })
      );
      sm.position.set(Number(bp.rewardShrine.x || 0), 2.5, Number(bp.rewardShrine.z || 0));
      roomRoot.add(sm);
    }

    if (bp.playerSpawn) {
      const sp = new THREE.Mesh(
        new THREE.CylinderGeometry(1.0, 1.0, 0.35, 16),
        new THREE.MeshBasicMaterial({ color: 0x22c55e })
      );
      sp.position.set(Number(bp.playerSpawn.x || 0), 0.2, Number(bp.playerSpawn.z || 0));
      roomRoot.add(sp);
    }

    if (bp.returnPortal) {
      const rp = new THREE.Mesh(
        new THREE.PlaneGeometry(4.6, 6.8),
        new THREE.MeshBasicMaterial({ color: 0x38bdf8, side: THREE.DoubleSide, transparent: true, opacity: 0.85 })
      );
      rp.position.set(Number(bp.returnPortal.x || 0), 3.4, Number(bp.returnPortal.z || 0));
      roomRoot.add(rp);
    }

    const holder = new THREE.Group();
    holder.add(roomRoot);
    holder.scale.setScalar(sc);
    scene.add(holder);
    currentHolder = holder;
    currentRoot = roomRoot;
    controls.target.set(0, (h * sc) * 0.25, 0);
    camera.position.set(0, 2.7, 3.6);
    controls.update();
    statsBadge.textContent = 'Room ' + w + '×' + d + '×' + h + ' · ' + (bp.enemies || []).length + ' enemies · ' + (bp.glyphRiddle?.placements || []).length + ' 3D glyphs';
    msg.textContent = '3D Blueprint Walkthrough — Gold = Word Glyphs (' + (bp.glyphRiddle?.targetWord || '') + ') · Red = Decoys · Orange/Purple Cones = AI Enemies';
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
    if (typeof syncFoundryGeneticDropdown === 'function') {
      syncFoundryGeneticDropdown(catalogGlbItems);
    }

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

// ============================================================================
// 🗺️ PHASE 2: 3D WORLD, ENEMY AI & ABC GLYPH FOUNDRY (blueprint_schema_v1)
// ============================================================================
const worldFoundryReadEnabled = <?= json_encode($worldFoundryReadEnabled) ?>;
const worldFoundryWriteEnabled = <?= json_encode($worldFoundryWriteEnabled) ?>;
const FOUNDRY_STORAGE_KEY = 'narrrfs_foundry_blueprint_drafts_v1';
const FOUNDRY_THEMES = {
  crypt: { floorColor: 0x15192b, ceilingColor: 0x0b0e1a, wallColor: 0x222842, pillarColor: 0x313a5e, torchColor: 0x38bdf8, fogColor: 0x070b19, fogDensity: 0.021 },
  gold_vault: { floorColor: 0x261c0b, ceilingColor: 0x140e05, wallColor: 0x3d2c10, pillarColor: 0x6b4e19, torchColor: 0xfacc15, fogColor: 0x171005, fogDensity: 0.018 },
  slime_cave: { floorColor: 0x0c1f14, ceilingColor: 0x06120b, wallColor: 0x143321, pillarColor: 0x1f4d32, torchColor: 0x4ade80, fogColor: 0x05140b, fogDensity: 0.024 },
  volcanic: { floorColor: 0x240f0c, ceilingColor: 0x140705, wallColor: 0x3b1812, pillarColor: 0x592319, torchColor: 0xf97316, fogColor: 0x1a0806, fogDensity: 0.022 },
  frost: { floorColor: 0x0e2030, ceilingColor: 0x07121c, wallColor: 0x18344d, pillarColor: 0x254f73, torchColor: 0x7dd3fc, fogColor: 0x081624, fogDensity: 0.019 },
};

const FOUNDRY_LEVEL_PRESETS = {
  LEVEL1: { label: 'Level 1 — Cheese Temple', width: 120, depth: 120, info: '120×120 block map · origin (60, 1, 60) · spawn (60, 2, 15) — keep Guardian/Arch inside ±55 of center.', gx: -45, gz: -40, px: 0, pz: -52, guardian: 'Temple Guardian' },
  LEVEL2: { label: 'Level 2 — Spawn Gallery (white room)', width: 60, depth: 60, info: '60×60 white room · origin (0, 0, 600) — compact: Guardian/Arch within ±27.', gx: 20, gz: -20, px: 0, pz: -27, guardian: 'Gallery Curator' },
  LEVEL3: { label: 'Level 3 — Hunt Arena', width: 160, depth: 160, info: '160×160 arena · origin (0, 0, 800) — NE corner boss = Cheese God Cake (70, -70); North Arch (0, -78.2) is used by the shipped Glyph Crypt.', gx: 70, gz: -70, px: 0, pz: -78.2, guardian: 'Cheese God Cake' },
  LEVEL4: { label: 'Level 4 — First Shot Arena', width: 160, depth: 160, info: '160×160 arena · origin (0, 0, 1000) — all 4 corner bosses + East/West tunnels are taken; use the North wall or Open Overlay.', gx: 0, gz: -60, px: 0, pz: -78.2, guardian: 'Arena Warden' },
  LEVEL5: { label: 'Level 5 — Cheese Metro Walk', width: 160, depth: 160, info: 'City map · origin = spawn (0, 0, 0) · central plaza ≈ 46×46 with the "LEVEL" glyph ring (radius 18).', gx: -32, gz: 0, px: 0, pz: -45, guardian: 'Metro Sentinel' },
  LEVEL6: { label: 'Level 6 — Phoenix & Spider Raid', width: 160, depth: 160, info: 'Open raid field · origin = spawn (0, 0, 0) — keep the arch away from the boss arena; verify placement in-game.', gx: -30, gz: -20, px: 0, pz: -48, guardian: 'Raid Warden' },
};

let foundryCanvasView = 'interior'; // 'interior' | 'main_gate'

const FOUNDRY_MAIN_LANDMARKS = {
  LEVEL1: {
    spawn: { x: 0, z: -45, label: 'Spawn' },
    portal: { x: 0, z: 52, label: 'L1 Exit' },
    boxes: [
      { x: 0, z: 0, w: 34, d: 34, label: 'Temple Core', color: 'rgba(250, 204, 21, 0.12)', border: 'rgba(250, 204, 21, 0.45)' },
      { x: 0, z: -26, w: 18, d: 8, label: 'North Gate' },
      { x: -34, z: 0, w: 12, d: 28, label: 'West Wing' },
      { x: 34, z: 0, w: 12, d: 28, label: 'East Wing' },
    ],
    circles: [
      { x: -48, z: -48, r: 4, label: 'NW Tower' },
      { x: 48, z: -48, r: 4, label: 'NE Tower' },
      { x: -48, z: 48, r: 4, label: 'SW Tower' },
      { x: 48, z: 48, r: 4, label: 'SE Tower' },
    ],
    existingGates: [
      { x: -26.5, z: -38, label: 'West Fountain Door (112×112)' },
    ],
  },
  LEVEL2: {
    spawn: { x: 0, z: -25, label: 'Spawn' },
    portal: { x: 0, z: 28, label: 'L2 Exit' },
    boxes: [
      { x: 0, z: 0, w: 18, d: 18, label: 'White Gallery Plinth', color: 'rgba(226, 232, 240, 0.12)', border: 'rgba(226, 232, 240, 0.45)' },
    ],
    circles: [],
    existingGates: [],
  },
  LEVEL3: {
    spawn: { x: 0, z: -50, label: 'Spawn' },
    portal: { x: 0, z: 60, label: 'L3 Exit' },
    boxes: [
      { x: 0, z: 0, w: 18, d: 18, label: 'Hunt Center', color: 'rgba(56, 189, 248, 0.10)', border: 'rgba(56, 189, 248, 0.35)' },
      { x: -24, z: -18, w: 22, d: 6, label: 'Tetris Wall W' },
      { x: 24, z: 18, w: 22, d: 6, label: 'Tetris Wall E' },
    ],
    circles: [
      { x: 70, z: 70, r: 6, label: 'Cheese Destroyer', boss: true },
      { x: -70, z: 70, r: 6, label: 'Cheese Emperor', boss: true },
      { x: 70, z: -70, r: 6, label: 'Cheese God Cake', boss: true },
      { x: -70, z: -70, r: 6, label: 'Cheese King', boss: true },
    ],
    existingGates: [
      { x: 0, z: -78.2, label: 'North Arch (Glyph Crypt)' },
    ],
  },
  LEVEL4: {
    spawn: { x: 0, z: -50, label: 'Spawn' },
    portal: { x: 0, z: 60, label: 'L4 Exit' },
    boxes: [
      { x: 0, z: 0, w: 24, d: 24, label: 'Arena Core', color: 'rgba(168, 85, 247, 0.11)', border: 'rgba(168, 85, 247, 0.40)' },
    ],
    circles: [
      { x: 70, z: 70, r: 6, label: 'Cheese Destroyer', boss: true },
      { x: -70, z: 70, r: 6, label: 'Cheese Emperor', boss: true },
      { x: 70, z: -70, r: 6, label: 'Cheese God Cake', boss: true },
      { x: -70, z: -70, r: 6, label: 'Cheese King', boss: true },
    ],
    existingGates: [
      { x: 78.2, z: 0, label: 'East Secret Cave' },
      { x: -78.2, z: 0, label: 'West Slime Tunnel' },
    ],
  },
  LEVEL5: {
    spawn: { x: 0, z: 0, label: 'Spawn' },
    portal: { x: 0, z: 58, label: 'L5 Exit' },
    boxes: [
      { x: 0, z: 0, w: 46, d: 46, label: 'Metro Plaza 46×46', color: 'rgba(56, 189, 248, 0.12)', border: 'rgba(56, 189, 248, 0.45)' },
      { x: -55, z: -40, w: 24, d: 34, label: 'Metro Block' },
      { x: 55, z: -40, w: 24, d: 34, label: 'Metro Block' },
      { x: -55, z: 40, w: 24, d: 34, label: 'Metro Block' },
      { x: 55, z: 40, w: 24, d: 34, label: 'Metro Block' },
    ],
    circles: ['L', 'E', 'V', 'E', 'L'].map((ch, idx) => {
      const a = (idx / 5) * Math.PI * 2 - Math.PI * 0.5;
      return { x: Math.round(Math.cos(a) * 18), z: Math.round(Math.sin(a) * 18), r: 3.5, label: ch };
    }),
    existingGates: [],
  },
  LEVEL6: {
    spawn: { x: 0, z: 0, label: 'Spawn' },
    portal: { x: 0, z: 62, label: 'L6 Exit' },
    boxes: [
      { x: 0, z: -20, w: 52, d: 44, label: 'Boss Raid Arena', color: 'rgba(239, 68, 68, 0.10)', border: 'rgba(239, 68, 68, 0.40)' },
    ],
    circles: [
      { x: 0, z: -26, r: 6, label: 'Phoenix Perch', boss: true },
      { x: 0, z: -12, r: 5, label: 'Spider Nest', boss: true },
    ],
    existingGates: [],
  },
};

function isShowingMainLevelGrid() {
  return foundryCanvasView === 'main_gate' || foundryBp.room?.mode === 'outdoor_overlay';
}

function getActiveCanvasDimensions() {
  if (isShowingMainLevelGrid()) {
    const p = FOUNDRY_LEVEL_PRESETS[foundryBp.parentLevelId || 'LEVEL3'] || FOUNDRY_LEVEL_PRESETS.LEVEL3;
    return { width: p.width, depth: p.depth };
  }
  return {
    width: Math.max(24, Number(foundryBp.room?.width || 56)),
    depth: Math.max(24, Number(foundryBp.room?.depth || 56)),
  };
}

function setFoundryCanvasView(mode) {
  const isOverlay = foundryBp.room?.mode === 'outdoor_overlay';
  const next = isOverlay ? 'interior' : (mode === 'main_gate' ? 'main_gate' : 'interior');
  foundryCanvasView = next;
  const intBtn = document.getElementById('foundryViewInteriorBtn');
  const gateBtn = document.getElementById('foundryViewMainGateBtn');
  if (intBtn) {
    intBtn.classList.toggle('active', next === 'interior');
    intBtn.setAttribute('aria-selected', next === 'interior' ? 'true' : 'false');
    intBtn.textContent = isOverlay ? '🏞️ Main Level Arena' : '🏠 Sub-Room Interior';
  }
  if (gateBtn) {
    gateBtn.hidden = isOverlay;
    gateBtn.classList.toggle('active', next === 'main_gate');
    gateBtn.setAttribute('aria-selected', next === 'main_gate' ? 'true' : 'false');
  }
  if (foundrySelectedRef && ((next === 'main_gate') !== String(foundrySelectedRef.kind || '').startsWith('gate_'))) {
    foundrySelectedRef = null;
  }
  setFoundryTool('select');
  renderSelectedInspector();
  renderFoundryCanvas();
}

const FOUNDRY_STANDARD_ENEMIES = [
  ['l4_alien', 'Alien Sentinel (Standard · Biped)', 'patrol_guard', 60],
  ['l4_blue_demon', 'Blue Demon (Standard · Biped)', 'patrol_guard', 80],
  ['l4_demon', 'Crimson Demon (Standard · Biped)', 'wave_chaser', 85],
  ['l4_mushroom_king', 'Mushroom King (Standard · Biped)', 'patrol_guard', 75],
  ['l4_dino', 'Armored Dino (Standard · Biped)', 'patrol_guard', 90],
  ['l4_orc', 'Cheese Orc (Standard · Biped)', 'patrol_guard', 80],
  ['l4_orc_skull', 'Skull Orc (Standard · Biped)', 'wave_chaser', 95],
  ['l4_yeti', 'Frost Yeti (Standard · Biped)', 'patrol_guard', 110],
  ['l4_ninja', 'Shadow Ninja (Standard · Fast)', 'wave_chaser', 55],
  ['l4_tribal', 'Temple Tribal (Standard · Biped)', 'patrol_guard', 65],
  ['l4_cactoro', 'Spiked Cactoro (Standard · Biped)', 'patrol_guard', 70],
  ['l4_frog', 'Swamp Frog (Standard · Jumper)', 'wave_chaser', 50],
  ['l4_bunny', 'Rogue Bunny (Standard · Fast)', 'wave_chaser', 50],
  ['l4_monkroose', 'Monkroose (Standard · Biped)', 'patrol_guard', 70],
  ['l4_birb', 'Temple Birb (Standard · Biped)', 'patrol_guard', 60],
  ['l4_fish', 'Abyssal Fish (Standard · Biped)', 'patrol_guard', 65],
  ['blob_alien', 'Alien Blob (Standard · Blob)', 'wave_chaser', 45],
  ['blob_wizard', 'Blob Wizard (Standard · Caster)', 'ranged_flyer', 55],
  ['blob_spiky', 'Green Spiky Blob (Standard · Blob)', 'wave_chaser', 50],
  ['blob_green', 'Green Slime Blob (Standard · Blob)', 'wave_chaser', 40],
  ['blob_pink', 'Pink Slime Blob (Standard · Blob)', 'wave_chaser', 40],
  ['blob_mushnub', 'Mushnub Evolved (Standard · Blob)', 'patrol_guard', 65],
  ['fly_dragon', 'Mini Dragon Evolved (Standard · Flyer)', 'ranged_flyer', 70],
  ['fly_ghost_skull', 'Ghost Skull Wraith (Standard · Flyer)', 'ranged_flyer', 55],
  ['fly_alpaking', 'Alpaking Flyer (Standard · Flyer)', 'ranged_flyer', 65],
  ['fly_armabee', 'Armabee Stinger (Standard · Flyer)', 'ranged_flyer', 50],
  ['fly_goleling', 'Goleling Sentinel (Standard · Flyer)', 'ranged_flyer', 80],
  ['fly_squidle', 'Void Squidle (Standard · Flyer)', 'ranged_flyer', 55],
  ['fly_hywirl', 'Storm Hywirl (Standard · Flyer)', 'ranged_flyer', 60],
  ['invader_red', 'Cheese Invader Red (Standard · GLB)', 'patrol_guard', 65],
  ['armed_tree', 'Armed Monster Tree (Standard · GLB)', 'patrol_guard', 110],
];

const FOUNDRY_PREMIUM_BOSSES = [
  ['phoenix', '👑 Phoenix Dragon — Red Fire (Apex Boss)', 'ranged_flyer', 450],
  ['phoenix_gold', '👑 Phoenix Dragon — Gold Royal (Apex Boss)', 'ranged_flyer', 520],
  ['alien_spider', '👑 Alien Spider Queen (Apex FBX Boss)', 'patrol_guard', 480],
  ['destroyer', '👑 Cheese Destroyer Shrine Boss', 'riddle_trial_boss', 350],
  ['god_cake', '👑 Cheese God Cake Shrine Guardian', 'riddle_trial_boss', 300],
];

const PREMIUM_MODEL_IDS = new Set(FOUNDRY_PREMIUM_BOSSES.map((b) => b[0]));
const GLYPH_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'.split('');

const worldFoundryPanel = document.getElementById('worldFoundryPanel');
const openWorldFoundryBtn = document.getElementById('openWorldFoundryBtn');
const closeWorldFoundryBtn = document.getElementById('closeWorldFoundryBtn');
const foundryTemplateSelect = document.getElementById('foundryTemplateSelect');
const foundryImportJsonInput = document.getElementById('foundryImportJsonInput');
const foundryImportJsonBtn = document.getElementById('foundryImportJsonBtn');
const foundryPreview3dRoomBtn = document.getElementById('foundryPreview3dRoomBtn');
const foundryPushLiveDraftBtn = document.getElementById('foundryPushLiveDraftBtn');
const foundryDownloadJsonBtn = document.getElementById('foundryDownloadJsonBtn');
const foundryCopyJsonBtn = document.getElementById('foundryCopyJsonBtn');
const foundryClearDraftsBtn = document.getElementById('foundryClearDraftsBtn');
const foundrySaveDbDraftBtn = document.getElementById('foundrySaveDbDraftBtn');
const foundryPublishDbLiveBtn = document.getElementById('foundryPublishDbLiveBtn');
const foundryUnpublishDbBtn = document.getElementById('foundryUnpublishDbBtn');
const foundryStatusMsg = document.getElementById('foundryStatusMsg');
const foundryMapCanvas = document.getElementById('foundryMapCanvas');
const foundryQuickStandardModel = document.getElementById('foundryQuickStandardModel');
const foundryQuickPremiumModel = document.getElementById('foundryQuickPremiumModel');
const foundryQuickGlyphChar = document.getElementById('foundryQuickGlyphChar');

const foundrySelectedEmpty = document.getElementById('foundrySelectedEmpty');
const foundrySelectedFields = document.getElementById('foundrySelectedFields');
const foundryEntityDynamicGrid = document.getElementById('foundryEntityDynamicGrid');
const foundryPreviewEntity3dBtn = document.getElementById('foundryPreviewEntity3dBtn');
const foundryClearWaypointsBtn = document.getElementById('foundryClearWaypointsBtn');
const foundryDeleteEntityBtn = document.getElementById('foundryDeleteEntityBtn');

const foundryGlyphEnabled = document.getElementById('foundryGlyphEnabled');
const foundryGlyphWord = document.getElementById('foundryGlyphWord');
const foundryGlyphHeight = document.getElementById('foundryGlyphHeight');
const foundryGlyphClue = document.getElementById('foundryGlyphClue');
const foundryAutoLayoutGlyphsBtn = document.getElementById('foundryAutoLayoutGlyphsBtn');
const foundryPreviewGlyph3dBtn = document.getElementById('foundryPreviewGlyph3dBtn');

const foundryBpId = document.getElementById('foundryBpId');
const foundryParentLevel = document.getElementById('foundryParentLevel');
const foundryBpTitle = document.getElementById('foundryBpTitle');
const foundryThemePreset = document.getElementById('foundryThemePreset');
const foundryRoomMode = document.getElementById('foundryRoomMode');
const foundryRoomW = document.getElementById('foundryRoomW');
const foundryRoomD = document.getElementById('foundryRoomD');
const foundryGuardianName = document.getElementById('foundryGuardianName');
const foundryGuardianDx = document.getElementById('foundryGuardianDx');
const foundryGuardianDz = document.getElementById('foundryGuardianDz');
const foundryPortalDx = document.getElementById('foundryPortalDx');
const foundryPortalDz = document.getElementById('foundryPortalDz');
const foundryRequiredItem = document.getElementById('foundryRequiredItem');
const foundryRewardDspoinc = document.getElementById('foundryRewardDspoinc');
const foundryShrineEnabled = document.getElementById('foundryShrineEnabled');
const foundryExplorerFallback = document.getElementById('foundryExplorerFallback');

let foundryActiveTool = 'select';
let foundrySelectedRef = null; // { kind: 'enemy'|'glyph'|'pillar'|'torch'|'hazard'|'spawn'|'return'|'shrine', index: number }
let foundryDragging = false;
let foundryDbItemsByRowId = new Map();
let foundryEditingRowId = null;
let foundryEditingFingerprint = null;
let foundryEditingPublished = 0;
let foundryBp = makeBlankBlueprint('LEVEL3');
let foundryLastLevelDefaults = 'LEVEL3';

function applyFoundryLevelDefaultsToForm(levelId) {
  const p = FOUNDRY_LEVEL_PRESETS[levelId];
  if (!p) return;
  foundryGuardianName.value = p.guardian;
  foundryGuardianDx.value = String(p.gx);
  foundryGuardianDz.value = String(p.gz);
  foundryPortalDx.value = String(p.px);
  foundryPortalDz.value = String(p.pz);
  foundryLastLevelDefaults = levelId;
}

function foundryFormMatchesLevelDefaults(levelId) {
  const p = FOUNDRY_LEVEL_PRESETS[levelId];
  if (!p) return false;
  return Number(foundryGuardianDx.value) === p.gx && Number(foundryGuardianDz.value) === p.gz
    && Number(foundryPortalDx.value) === p.px && Number(foundryPortalDz.value) === p.pz;
}

function updateFoundryLevelInfo() {
  const el = document.getElementById('foundryLevelInfo');
  const p = FOUNDRY_LEVEL_PRESETS[foundryParentLevel.value];
  if (el) el.textContent = p ? `📍 ${p.label}: ${p.info}` : '';
}

function makeFoundryIdempotencyKey() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return 'wf_' + crypto.randomUUID().replace(/-/g, '');
  }
  const bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  return 'wf_' + Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}

async function fetchWorldFoundryCsrf(action) {
  const res = await fetch('/api/owner-control/v1/worlds/csrf.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action }),
  });
  const body = await res.json();
  if (!res.ok || body.success !== true || typeof body.csrf_token !== 'string') {
    throw new Error(body.error || 'world_foundry_csrf_unavailable');
  }
  return body.csrf_token;
}

function updateFoundryDbUiState() {
  if (foundrySaveDbDraftBtn) foundrySaveDbDraftBtn.disabled = !worldFoundryWriteEnabled;
  if (foundryPublishDbLiveBtn) foundryPublishDbLiveBtn.disabled = !worldFoundryWriteEnabled;
  if (foundryUnpublishDbBtn) {
    foundryUnpublishDbBtn.hidden = !(foundryEditingRowId && foundryEditingPublished === 1);
    foundryUnpublishDbBtn.disabled = !worldFoundryWriteEnabled;
  }
  if (foundryBpId) {
    foundryBpId.readOnly = foundryEditingRowId !== null;
  }
}

async function loadServerWorldBlueprints() {
  if (!worldFoundryReadEnabled) {
    updateFoundryDbUiState();
    return;
  }
  try {
    const res = await fetch('/api/owner-control/v1/worlds/items.php?limit=100', {
      credentials: 'same-origin',
      cache: 'no-store',
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || !Array.isArray(body.items)) {
      return;
    }
    foundryDbItemsByRowId = new Map();
    for (const item of body.items) {
      foundryDbItemsByRowId.set(Number(item.row_id), item);
    }
    refreshFoundryTemplateDropdown();
    updateFoundryDbUiState();
  } catch {
    // Keep shipped + local sandbox templates available if DB migration is pending
  }
}

function makeBlankMainLevelOverlay(levelId) {
  const p = FOUNDRY_LEVEL_PRESETS[levelId] || FOUNDRY_LEVEL_PRESETS.LEVEL3;
  const bp = makeBlankBlueprintBase();
  bp.id = `${levelId}_MAIN_OVERLAY_01`;
  bp.parentLevelId = levelId;
  bp.title = `${p.label.split(' — ')[1] || levelId} Open Arena Config`;
  bp.introToast = '';
  bp.room.mode = 'outdoor_overlay';
  bp.room.width = p.width;
  bp.room.depth = p.depth;
  bp.pillars = [];
  bp.torches = [];
  bp.hazards = [];
  bp.glyphRiddle = null;
  bp.enemies = [];
  bp.rewardShrine = { enabled: false, x: 0, z: -18, interactRadius: 4.8, title: `${p.label.split(' — ')[1] || levelId} Relic Shrine`, rewardDspoinc: 0 };
  return bp;
}

function makeShippedSubRoomTemplate(key) {
  const bp = makeBlankBlueprintBase();
  if (key === 'l1_fountain_sanctuary') {
    bp.id = 'LEVEL1_FOUNTAIN_SANCTUARY_01';
    bp.parentLevelId = 'LEVEL1';
    bp.title = 'Welcome Fountain Sanctuary (112×112)';
    bp.introToast = '';
    bp.room = { mode: 'subroom', width: 112, depth: 112, height: 22, theme: Object.assign({}, FOUNDRY_THEMES.gold_vault) };
    bp.entryGate.guardianName = 'Push-Block Temple Seal';
    bp.entryGate.guardianDx = -14;
    bp.entryGate.guardianDz = -38;
    bp.entryGate.requiredItemQuery = 'any';
    bp.entryGate.requiredItemLabel = 'Push Stone Block onto Pad';
    bp.entryPortal = { dx: -26.5, dz: -38, rotationY: Math.PI / 2, triggerRadius: 4.2 };
    bp.outdoorReturnSpawn = { dx: -22.5, dz: -38 };
    bp.playerSpawn = { x: 0, z: 36 };
    bp.returnPortal = { x: 0, z: 51 };
    bp.pillars = [
      { x: -34, z: -34, radius: 1.5, height: 22 },
      { x: 34, z: -34, radius: 1.5, height: 22 },
      { x: -34, z: 34, radius: 1.5, height: 22 },
      { x: 34, z: 34, radius: 1.5, height: 22 },
      { x: -34, z: 0, radius: 1.5, height: 22 },
      { x: 34, z: 0, radius: 1.5, height: 22 },
      { x: 0, z: -34, radius: 1.5, height: 22 },
      { x: 0, z: 34, radius: 1.5, height: 22 },
    ];
    bp.glyphRiddle = null;
    bp.rewardShrine = { enabled: false, x: 0, z: 0, interactRadius: 6.2, title: 'Welcome Fountain (#62 Gold / 50k)', rewardDspoinc: 50000 };
    return bp;
  }
  if (key === 'l4_secret_cave') {
    bp.id = 'LEVEL4_SECRET_CAVE_EXPANSION_01';
    bp.parentLevelId = 'LEVEL4';
    bp.title = 'Secret Cheese Cave (Level 4 Sub-Room)';
    bp.room = { mode: 'subroom', width: 48, depth: 48, height: 16, theme: Object.assign({}, FOUNDRY_THEMES.gold_vault) };
    bp.entryGate.guardianName = 'Cheese Destroyer (boss1)';
    bp.entryGate.guardianDx = 70;
    bp.entryGate.guardianDz = 70;
    bp.entryGate.requiredItemQuery = 'cheese-spiked secret';
    bp.entryGate.requiredItemLabel = 'Cheese-Spiked Secret';
    bp.entryPortal = { dx: 78.2, dz: 0, rotationY: Math.PI / 2, triggerRadius: 4.2 };
    bp.outdoorReturnSpawn = { dx: 68, dz: 0 };
    bp.playerSpawn = { x: -14, z: 0 };
    bp.returnPortal = { x: -21, z: 0 };
    bp.rewardShrine = { x: 0, z: 0, interactRadius: 5.0, title: 'Secret Cheese Diamond Shrine', rewardDspoinc: 25000 };
    return bp;
  }
  if (key === 'l4_slime_chamber') {
    bp.id = 'LEVEL4_SLIME_CHAMBER_EXPANSION_01';
    bp.parentLevelId = 'LEVEL4';
    bp.title = 'Glowing Slime Chamber (Level 4 Sub-Room)';
    bp.room = { mode: 'subroom', width: 48, depth: 48, height: 16, theme: Object.assign({}, FOUNDRY_THEMES.slime_cave) };
    bp.entryGate.guardianName = 'Cheese Emperor (boss2)';
    bp.entryGate.guardianDx = -70;
    bp.entryGate.guardianDz = 70;
    bp.entryGate.requiredItemQuery = 'scroll of spells';
    bp.entryGate.requiredItemLabel = 'Scroll of Spells';
    bp.entryPortal = { dx: -78.2, dz: 0, rotationY: -Math.PI / 2, triggerRadius: 4.2 };
    bp.outdoorReturnSpawn = { dx: -68, dz: 0 };
    bp.playerSpawn = { x: 14, z: 0 };
    bp.returnPortal = { x: 21, z: 0 };
    bp.hazards = [
      { x: -10, z: -10, width: 6, depth: 6, damage: 15, label: 'Glowing Slime Pool' },
      { x: 10, z: 10, width: 6, depth: 6, damage: 15, label: 'Glowing Slime Pool' },
    ];
    bp.rewardShrine = { x: 0, z: 0, interactRadius: 5.0, title: 'Glowing Slime Altar', rewardDspoinc: 25000 };
    return bp;
  }
  return bp;
}

function makeBlankBlueprint(levelId = 'LEVEL3') {
  const bp = makeBlankBlueprintBase();
  const p = FOUNDRY_LEVEL_PRESETS[levelId];
  if (p) {
    bp.parentLevelId = levelId;
    bp.id = `${levelId}_CUSTOM_ROOM_01`;
    bp.title = `${p.label.split(' — ')[1] || levelId} Hidden Glyph Room`;
    bp.entryGate.guardianName = p.guardian;
    bp.entryGate.guardianDx = p.gx;
    bp.entryGate.guardianDz = p.gz;
    bp.entryPortal.dx = p.px;
    bp.entryPortal.dz = p.pz;
    bp.outdoorReturnSpawn = { dx: p.px, dz: p.pz + (p.pz < 0 ? 10 : -10) };
  }
  return bp;
}

function makeBlankBlueprintBase() {
  return {
    schemaVersion: 'blueprint_schema_v1',
    id: 'CUSTOM_SUBROOM_01',
    parentLevelId: 'LEVEL3',
    title: 'New Custom Glyph Sanctum',
    introToast: '🔤 Solve the 3D ABC Glyph Word while evading the Sanctum Guardians!',
    entryGate: {
      initiallyUnlocked: false,
      guardianName: 'Cheese God Cake',
      guardianDx: 70,
      guardianDz: -70,
      interactRadius: 15.5,
      requiredItemQuery: 'any',
      requiredItemLabel: 'Any Genetic Relic',
      allowExplorerFallback: true,
      hintText: 'Beyond the Wall lies a hidden Glyph Sanctum.',
      confirmText: 'Unseal the Arch to the hidden Glyph Sanctum?',
    },
    entryPortal: { dx: 0, dz: -78.2, rotationY: 0, triggerRadius: 4.2 },
    outdoorReturnSpawn: { dx: 0, dz: -68.0 },
    room: {
      width: 56,
      depth: 56,
      height: 16,
      theme: Object.assign({}, FOUNDRY_THEMES.crypt),
    },
    playerSpawn: { x: 0, z: 16.5 },
    returnPortal: { x: 0, z: 24.8 },
    pillars: [
      { x: -8, z: -8, radius: 1.35, height: 16 },
      { x: 8, z: -8, radius: 1.35, height: 16 },
      { x: -8, z: 8, radius: 1.35, height: 16 },
      { x: 8, z: 8, radius: 1.35, height: 16 },
    ],
    torches: [
      { x: -22, y: 5.0, z: -22, color: 0x38bdf8, intensity: 2.4, distance: 36 },
      { x: 22, y: 5.0, z: -22, color: 0x38bdf8, intensity: 2.4, distance: 36 },
    ],
    hazards: [],
    glyphRiddle: {
      mode: 'word_spell',
      targetWord: 'MICE',
      clueText: 'Spell M · I · C · E upon the 3D Glyph Monuments!',
      monumentHeight: 3.5,
      interactRadius: 4.2,
      placements: [
        { id: 'g_m', char: 'M', x: -13, z: -14 },
        { id: 'g_i', char: 'I', x: 13, z: -14 },
        { id: 'g_c', char: 'C', x: -13, z: 3 },
        { id: 'g_e', char: 'E', x: 13, z: 3 },
      ],
    },
    enemies: [],
    requireAllEnemiesClearedForShrine: false,
    rewardShrine: { x: 0, z: -4, interactRadius: 4.8, title: 'Sanctum Glyph Vault', rewardDspoinc: 25000 },
  };
}

function initFoundryDropdowns() {
  if (foundryQuickStandardModel) {
    const frag = document.createDocumentFragment();
    for (const [id, label] of FOUNDRY_STANDARD_ENEMIES) {
      const opt = document.createElement('option');
      opt.value = id;
      opt.textContent = label;
      frag.append(opt);
    }
    foundryQuickStandardModel.replaceChildren(frag);
  }
  if (foundryQuickPremiumModel) {
    const frag = document.createDocumentFragment();
    for (const [id, label] of FOUNDRY_PREMIUM_BOSSES) {
      const opt = document.createElement('option');
      opt.value = id;
      opt.textContent = label;
      frag.append(opt);
    }
    foundryQuickPremiumModel.replaceChildren(frag);
  }
  if (foundryQuickGlyphChar) {
    const frag = document.createDocumentFragment();
    for (const ch of GLYPH_CHARS) {
      const opt = document.createElement('option');
      opt.value = ch;
      opt.textContent = `3D Glyph "${ch}" (${ch} 3d.glb)`;
      frag.append(opt);
    }
    foundryQuickGlyphChar.replaceChildren(frag);
  }
  refreshFoundryTemplateDropdown();
}

function syncFoundryGeneticDropdown(items) {
  if (!foundryRequiredItem) return;
  const currentVal = foundryRequiredItem.value || 'any';
  const frag = document.createDocumentFragment();
  const anyOpt = document.createElement('option');
  anyOpt.value = 'any';
  anyOpt.textContent = 'Any Equipped Genetic Relic';
  frag.append(anyOpt);

  const seen = new Set();
  for (const item of (items || [])) {
    const tv = String(item.trait_value || '').trim();
    if (!tv || seen.has(tv.toLowerCase())) continue;
    seen.add(tv.toLowerCase());
    const opt = document.createElement('option');
    opt.value = tv.toLowerCase();
    opt.textContent = `#${item.catalog_id} · ${item.display_title || tv} (${item.trait_type})`;
    frag.append(opt);
  }
  foundryRequiredItem.replaceChildren(frag);
  if ([...foundryRequiredItem.options].some((o) => o.value === currentVal)) {
    foundryRequiredItem.value = currentVal;
  }
}

function readLocalFoundryDraftMap() {
  try {
    const raw = localStorage.getItem(FOUNDRY_STORAGE_KEY);
    if (!raw) return {};
    const parsed = JSON.parse(raw);
    if (Array.isArray(parsed)) {
      const map = {};
      for (const bp of parsed) { if (bp && bp.id) map[bp.id] = bp; }
      return map;
    }
    return (parsed && typeof parsed === 'object') ? parsed : {};
  } catch {
    return {};
  }
}

function refreshFoundryTemplateDropdown() {
  if (!foundryTemplateSelect) return;
  const prev = foundryTemplateSelect.value;
  const frag = document.createDocumentFragment();

  const s1 = document.createElement('option');
  s1.value = 'shipped:level3_crypt';
  s1.textContent = '📜 Shipped Sub-Room: Level 3 — Ancient ABC Glyph Crypt';
  frag.append(s1);

  const s1a = document.createElement('option');
  s1a.value = 'subpreset:l1_fountain_sanctuary';
  s1a.textContent = '⛲ Sub-Room Template: Level 1 — Welcome Fountain Sanctuary (112×112)';
  frag.append(s1a);

  const s1b = document.createElement('option');
  s1b.value = 'subpreset:l4_secret_cave';
  s1b.textContent = '🧀 Sub-Room Template: Level 4 — Secret Cheese Cave (48×48)';
  frag.append(s1b);

  const s1c = document.createElement('option');
  s1c.value = 'subpreset:l4_slime_chamber';
  s1c.textContent = '🧪 Sub-Room Template: Level 4 — Glowing Slime Chamber (48×48)';
  frag.append(s1c);

  const mainGroup = document.createElement('optgroup');
  mainGroup.label = '🏞️ Configure Big Main Levels (Open Arena Overlay — Enemies, Glyphs & Props)';
  for (const [lvlId, p] of Object.entries(FOUNDRY_LEVEL_PRESETS)) {
    const om = document.createElement('option');
    om.value = 'mainoverlay:' + lvlId;
    om.textContent = `🏞️ Big Level Overlay — ${p.label} (${p.width}×${p.depth})`;
    mainGroup.append(om);
  }
  frag.append(mainGroup);

  const s2 = document.createElement('option');
  s2.value = 'new:blank_crypt';
  s2.textContent = '✨ New Blank 56×56 Sub-Room Blueprint (Level 3 defaults)';
  frag.append(s2);

  const lvlGroup = document.createElement('optgroup');
  lvlGroup.label = '🗺️ New Room Template for Every Level (correct arch & guardian spots)';
  for (const [lvlId, p] of Object.entries(FOUNDRY_LEVEL_PRESETS)) {
    const o = document.createElement('option');
    o.value = 'newlevel:' + lvlId;
    o.textContent = `✨ New Room — ${p.label}`;
    lvlGroup.append(o);
  }
  frag.append(lvlGroup);

  if (foundryDbItemsByRowId.size > 0) {
    const dbGroup = document.createElement('optgroup');
    dbGroup.label = '🗄️ Server SQLite World Blueprints (Live & Drafts)';
    for (const [rowId, item] of foundryDbItemsByRowId.entries()) {
      const opt = document.createElement('option');
      opt.value = 'db:' + rowId;
      const badge = item.is_published === 1 ? '🟢 LIVE DB' : '📝 DRAFT DB';
      opt.textContent = `${badge} · [${item.parent_level_id}] ${item.display_title} (${item.blueprint_id})`;
      dbGroup.append(opt);
    }
    frag.append(dbGroup);
  }

  const drafts = readLocalFoundryDraftMap();
  const draftEntries = Object.entries(drafts);
  if (draftEntries.length > 0) {
    const locGroup = document.createElement('optgroup');
    locGroup.label = '🧪 Local Browser Sandbox Drafts';
    for (const [id, bp] of draftEntries) {
      const opt = document.createElement('option');
      opt.value = 'draft:' + id;
      opt.textContent = `🧪 Local Sandbox: [${bp.parentLevelId || 'LEVEL3'}] ${bp.title || id}`;
      locGroup.append(opt);
    }
    frag.append(locGroup);
  }
  foundryTemplateSelect.replaceChildren(frag);
  if ([...foundryTemplateSelect.options].some((o) => o.value === prev)) {
    foundryTemplateSelect.value = prev;
  }
}

function syncFormFromBlueprint() {
  foundryBpId.value = foundryBp.id || 'CUSTOM_SUBROOM_01';
  foundryParentLevel.value = foundryBp.parentLevelId || 'LEVEL3';
  foundryBpTitle.value = foundryBp.title || 'Custom Sub-Room';
  if (foundryRoomMode) foundryRoomMode.value = foundryBp.room?.mode === 'outdoor_overlay' ? 'outdoor_overlay' : 'subroom';
  foundryRoomW.value = String(foundryBp.room?.width || 56);
  foundryRoomD.value = String(foundryBp.room?.depth || 56);
  foundryGuardianName.value = foundryBp.entryGate?.guardianName || 'Cheese God Cake';
  foundryGuardianDx.value = String(foundryBp.entryGate?.guardianDx ?? 70);
  foundryGuardianDz.value = String(foundryBp.entryGate?.guardianDz ?? -70);
  foundryPortalDx.value = String(foundryBp.entryPortal?.dx ?? 0);
  foundryPortalDz.value = String(foundryBp.entryPortal?.dz ?? -78.2);
  const req = String(foundryBp.entryGate?.requiredItemQuery || 'any').toLowerCase();
  if ([...foundryRequiredItem.options].some((o) => o.value === req)) {
    foundryRequiredItem.value = req;
  } else {
    foundryRequiredItem.value = 'any';
  }
  foundryExplorerFallback.checked = foundryBp.entryGate?.allowExplorerFallback !== false;
  const glyphOn = Boolean(foundryBp.glyphRiddle && foundryBp.glyphRiddle.enabled !== false);
  if (foundryGlyphEnabled) foundryGlyphEnabled.checked = glyphOn;
  const shrineOn = Boolean(foundryBp.rewardShrine && foundryBp.rewardShrine.enabled !== false && !(foundryBp.room?.mode === 'outdoor_overlay' && !glyphOn && foundryBp.rewardShrine.enabled !== true));
  if (foundryShrineEnabled) foundryShrineEnabled.checked = shrineOn;
  foundryRewardDspoinc.value = String(foundryBp.rewardShrine?.rewardDspoinc ?? (shrineOn ? 25000 : 0));
  foundryGlyphWord.value = foundryBp.glyphRiddle?.targetWord || 'MICE';
  foundryGlyphHeight.value = String(foundryBp.glyphRiddle?.monumentHeight ?? 3.5);
  foundryGlyphClue.value = foundryBp.glyphRiddle?.clueText || '';
  if (foundryGlyphWord) foundryGlyphWord.disabled = !glyphOn;
  if (foundryGlyphHeight) foundryGlyphHeight.disabled = !glyphOn;
  if (foundryGlyphClue) foundryGlyphClue.disabled = !glyphOn;
  if (foundryAutoLayoutGlyphsBtn) foundryAutoLayoutGlyphsBtn.disabled = !glyphOn;
  if (foundryRewardDspoinc) foundryRewardDspoinc.disabled = !shrineOn;
  updateFoundryLevelInfo();
  setFoundryCanvasView(foundryBp.room?.mode === 'outdoor_overlay' ? 'interior' : foundryCanvasView);
}

function syncBlueprintFromForm() {
  foundryBp.schemaVersion = 'blueprint_schema_v1';
  foundryBp.id = (foundryBpId.value || 'CUSTOM_SUBROOM_01').trim().replace(/[^A-Za-z0-9_-]/g, '_');
  foundryBp.parentLevelId = foundryParentLevel.value || 'LEVEL3';
  foundryBp.title = (foundryBpTitle.value || 'Custom Sub-Room').trim();
  if (!foundryBp.room) foundryBp.room = { mode: 'subroom', width: 56, depth: 56, height: 16, theme: Object.assign({}, FOUNDRY_THEMES.crypt) };
  if (foundryRoomMode) foundryBp.room.mode = foundryRoomMode.value === 'outdoor_overlay' ? 'outdoor_overlay' : 'subroom';
  foundryBp.room.width = Math.max(24, Math.min(180, Number(foundryRoomW.value || 56)));
  foundryBp.room.depth = Math.max(24, Math.min(180, Number(foundryRoomD.value || 56)));

  if (!foundryBp.entryGate) foundryBp.entryGate = {};
  foundryBp.entryGate.guardianName = (foundryGuardianName.value || 'Guardian').trim();
  foundryBp.entryGate.guardianDx = Number(foundryGuardianDx.value || 0);
  foundryBp.entryGate.guardianDz = Number(foundryGuardianDz.value || 0);
  foundryBp.entryGate.requiredItemQuery = foundryRequiredItem.value || 'any';
  const selOpt = foundryRequiredItem.options[foundryRequiredItem.selectedIndex];
  foundryBp.entryGate.requiredItemLabel = selOpt ? selOpt.textContent : 'Any Genetic Relic';
  foundryBp.entryGate.allowExplorerFallback = foundryExplorerFallback.checked;

  if (!foundryBp.entryPortal) foundryBp.entryPortal = { dx: 0, dz: -78.2, rotationY: 0, triggerRadius: 4.2 };
  foundryBp.entryPortal.dx = Number(foundryPortalDx.value || 0);
  foundryBp.entryPortal.dz = Number(foundryPortalDz.value || 0);
  foundryBp.outdoorReturnSpawn = {
    dx: foundryBp.entryPortal.dx,
    dz: foundryBp.entryPortal.dz + (foundryBp.entryPortal.dz < 0 ? 10 : -10),
  };

  const glyphOn = foundryGlyphEnabled ? foundryGlyphEnabled.checked : true;
  if (foundryGlyphWord) foundryGlyphWord.disabled = !glyphOn;
  if (foundryGlyphHeight) foundryGlyphHeight.disabled = !glyphOn;
  if (foundryGlyphClue) foundryGlyphClue.disabled = !glyphOn;
  if (foundryAutoLayoutGlyphsBtn) foundryAutoLayoutGlyphsBtn.disabled = !glyphOn;
  if (!glyphOn) {
    foundryBp.glyphRiddle = null;
    foundryBp.introToast = foundryBp.room?.mode === 'outdoor_overlay' ? '' : `🏰 ${foundryBp.title}`;
  } else {
    if (!foundryBp.glyphRiddle) foundryBp.glyphRiddle = { mode: 'word_spell', placements: [] };
    const cleanWord = (foundryGlyphWord.value || 'MICE').toUpperCase().replace(/[^A-Z0-9]/g, '') || 'MICE';
    foundryGlyphWord.value = cleanWord;
    foundryBp.glyphRiddle.targetWord = cleanWord;
    foundryBp.glyphRiddle.monumentHeight = Math.max(1.5, Math.min(10, Number(foundryGlyphHeight.value || 3.5)));
    foundryBp.glyphRiddle.clueText = (foundryGlyphClue.value || `Spell ${cleanWord}!`).trim();
    foundryBp.introToast = `🔤 ${foundryBp.title}: ${foundryBp.glyphRiddle.clueText}`;
  }

  const shrineOn = foundryShrineEnabled ? foundryShrineEnabled.checked : true;
  if (foundryRewardDspoinc) foundryRewardDspoinc.disabled = !shrineOn;
  if (!foundryBp.rewardShrine) foundryBp.rewardShrine = { x: 0, z: -4, interactRadius: 4.8 };
  foundryBp.rewardShrine.enabled = shrineOn;
  foundryBp.rewardShrine.title = `${foundryBp.title} Vault`;
  foundryBp.rewardShrine.rewardDspoinc = shrineOn ? Math.max(0, Number(foundryRewardDspoinc.value || 0)) : 0;

  updateFoundryBadges();
  renderFoundryCanvas();
}

function updateFoundryBadges() {
  const enemies = foundryBp.enemies || [];
  let stdCount = 0;
  let premCount = 0;
  for (const e of enemies) {
    if (PREMIUM_MODEL_IDS.has(e.modelId)) premCount++;
    else stdCount++;
  }
  const bStd = document.getElementById('foundryBadgeStandard');
  const bPrem = document.getElementById('foundryBadgePremium');
  const bLights = document.getElementById('foundryBadgeLights');
  const bGlyphs = document.getElementById('foundryBadgeGlyphs');

  if (bStd) {
    bStd.textContent = `👾 Standard Enemies: ${stdCount} / 16`;
    bStd.classList.toggle('warn', stdCount >= 16);
  }
  if (bPrem) {
    bPrem.textContent = `👑 Premium Bosses: ${premCount} / 1 (Cap Enforced)`;
    bPrem.classList.toggle('warn', premCount >= 1);
  }
  const tCount = (foundryBp.torches || []).length;
  if (bLights) {
    bLights.textContent = `💡 Crystal Torches: ${tCount} (Active PointLights: ${Math.min(4, tCount)} / 4)`;
    bLights.classList.toggle('warn', tCount > 4);
  }
  const gCount = (foundryBp.glyphRiddle?.placements || []).length;
  if (bGlyphs) {
    bGlyphs.textContent = `🔤 3D ABC Glyphs: ${gCount} (Word: "${foundryBp.glyphRiddle?.targetWord || 'MICE'}")`;
  }
}

function worldToCanvas(wx, wz) {
  const cw = foundryMapCanvas.width;
  const ch = foundryMapCanvas.height;
  const pad = 34;
  const dims = getActiveCanvasDimensions();
  const span = Math.max(dims.width, dims.depth);
  const scale = (cw - pad * 2) / span;
  return {
    cx: cw * 0.5 + wx * scale,
    cy: ch * 0.5 + wz * scale,
    scale,
  };
}

function canvasToWorld(px, py) {
  const cw = foundryMapCanvas.width;
  const ch = foundryMapCanvas.height;
  const pad = 34;
  const dims = getActiveCanvasDimensions();
  const span = Math.max(dims.width, dims.depth);
  const scale = (cw - pad * 2) / span;
  const snap = (v) => Math.round(v * 2) / 2;
  const margin = foundryCanvasView === 'main_gate' ? 1.0 : 2.0;
  const halfW = dims.width * 0.5 - margin;
  const halfD = dims.depth * 0.5 - margin;
  return {
    x: Math.max(-halfW, Math.min(halfW, snap((px - cw * 0.5) / scale))),
    z: Math.max(-halfD, Math.min(halfD, snap((py - ch * 0.5) / scale))),
  };
}

function renderFoundryCanvas() {
  if (!foundryMapCanvas) return;
  const ctx = foundryMapCanvas.getContext('2d');
  const cw = foundryMapCanvas.width;
  const ch = foundryMapCanvas.height;
  ctx.clearRect(0, 0, cw, ch);

  const dims = getActiveCanvasDimensions();
  const rw = dims.width;
  const rd = dims.depth;
  const tl = worldToCanvas(-rw * 0.5, -rd * 0.5);
  const br = worldToCanvas(rw * 0.5, rd * 0.5);

  // Room floor background
  ctx.fillStyle = '#0d1522';
  ctx.fillRect(tl.cx, tl.cy, br.cx - tl.cx, br.cy - tl.cy);

  // Grid lines (4 units for sub-rooms, 10 units for big main levels)
  const gridStep = isShowingMainLevelGrid() ? 10 : 4;
  ctx.strokeStyle = 'rgba(148, 163, 184, 0.11)';
  ctx.lineWidth = 1;
  for (let gx = -Math.floor(rw / 2); gx <= Math.floor(rw / 2); gx += gridStep) {
    const p = worldToCanvas(gx, 0);
    ctx.beginPath(); ctx.moveTo(p.cx, tl.cy); ctx.lineTo(p.cx, br.cy); ctx.stroke();
  }
  for (let gz = -Math.floor(rd / 2); gz <= Math.floor(rd / 2); gz += gridStep) {
    const p = worldToCanvas(0, gz);
    ctx.beginPath(); ctx.moveTo(tl.cx, p.cy); ctx.lineTo(br.cx, p.cy); ctx.stroke();
  }

  // Room border walls
  ctx.strokeStyle = isShowingMainLevelGrid() ? '#38bdf8' : '#64748b';
  ctx.lineWidth = 3;
  ctx.strokeRect(tl.cx, tl.cy, br.cx - tl.cx, br.cy - tl.cy);

  const parentLvl = foundryBp.parentLevelId || 'LEVEL3';
  const isSel = (kind, idx = 0) => foundrySelectedRef && foundrySelectedRef.kind === kind && foundrySelectedRef.index === idx;

  if (isShowingMainLevelGrid()) {
    const lm = FOUNDRY_MAIN_LANDMARKS[parentLvl] || FOUNDRY_MAIN_LANDMARKS.LEVEL3;
    const scale = tl.scale;

    // Architectural boxes (towers, Tetris walls, Metro blocks, raid arena)
    for (const b of lm.boxes || []) {
      const bc = worldToCanvas(b.x, b.z);
      const bw = b.w * scale;
      const bd = b.d * scale;
      ctx.fillStyle = b.color || 'rgba(100, 116, 139, 0.22)';
      ctx.fillRect(bc.cx - bw * 0.5, bc.cy - bd * 0.5, bw, bd);
      ctx.strokeStyle = b.border || 'rgba(148, 163, 184, 0.45)';
      ctx.lineWidth = 1.2;
      ctx.strokeRect(bc.cx - bw * 0.5, bc.cy - bd * 0.5, bw, bd);
      if (b.label) {
        ctx.fillStyle = 'rgba(203, 213, 225, 0.72)';
        ctx.font = '10px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(b.label, bc.cx, bc.cy + 3);
      }
    }

    // Landmarks / Corner Bosses / L-E-V-E-L glyph ring
    for (const c of lm.circles || []) {
      const cc = worldToCanvas(c.x, c.z);
      const cr = Math.max(7, (c.r || 4) * scale);
      ctx.beginPath();
      ctx.arc(cc.cx, cc.cy, cr, 0, Math.PI * 2);
      ctx.fillStyle = c.boss ? 'rgba(250, 204, 21, 0.16)' : 'rgba(56, 189, 248, 0.15)';
      ctx.fill();
      ctx.strokeStyle = c.boss ? 'rgba(250, 204, 21, 0.65)' : 'rgba(56, 189, 248, 0.55)';
      ctx.lineWidth = 1.5;
      ctx.stroke();
      if (c.label) {
        ctx.fillStyle = c.boss ? '#fde68a' : '#bae6fd';
        ctx.font = '10px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(c.label, cc.cx, cc.cy - cr - 4);
      }
    }

    // Main level Spawn & Portal reference markers
    if (lm.spawn) {
      const sp = worldToCanvas(lm.spawn.x, lm.spawn.z);
      ctx.beginPath(); ctx.arc(sp.cx, sp.cy, 7, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(34, 197, 94, 0.25)'; ctx.fill();
      ctx.strokeStyle = 'rgba(74, 222, 128, 0.75)'; ctx.lineWidth = 1.5; ctx.stroke();
      ctx.fillStyle = '#86efac'; ctx.font = '9px system-ui, sans-serif'; ctx.textAlign = 'center';
      ctx.fillText(lm.spawn.label || 'L Spawn', sp.cx, sp.cy + 16);
    }
    if (lm.portal) {
      const ep = worldToCanvas(lm.portal.x, lm.portal.z);
      ctx.fillStyle = 'rgba(59, 130, 246, 0.25)';
      ctx.fillRect(ep.cx - 13, ep.cy - 6, 26, 12);
      ctx.strokeStyle = 'rgba(96, 165, 250, 0.8)'; ctx.lineWidth = 1.5;
      ctx.strokeRect(ep.cx - 13, ep.cy - 6, 26, 12);
      ctx.fillStyle = '#93c5fd'; ctx.font = '9px system-ui, sans-serif'; ctx.textAlign = 'center';
      ctx.fillText(lm.portal.label || 'L Exit', ep.cx, ep.cy + 17);
    }

    // Shipped + other DB sub-room gates on this Main Level
    const otherGates = [...(lm.existingGates || [])];
    for (const item of foundryDbItemsByRowId.values()) {
      const ibp = item.blueprint;
      if (!ibp || item.parent_level_id !== parentLvl || ibp.room?.mode === 'outdoor_overlay') continue;
      if (ibp.id === foundryBp.id) continue;
      if (ibp.entryPortal) {
        otherGates.push({ x: Number(ibp.entryPortal.dx || 0), z: Number(ibp.entryPortal.dz || 0), label: ibp.title || ibp.id });
      }
    }
    for (const og of otherGates) {
      const oc = worldToCanvas(og.x, og.z);
      ctx.save();
      ctx.setLineDash([3, 3]);
      ctx.strokeStyle = 'rgba(45, 212, 191, 0.75)';
      ctx.lineWidth = 1.5;
      ctx.strokeRect(oc.cx - 12, oc.cy - 8, 24, 16);
      ctx.restore();
      ctx.fillStyle = '#5eead4';
      ctx.font = '9px system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText(`🚪 ${og.label}`, oc.cx, oc.cy - 11);
    }
  }

  // Compass label
  ctx.fillStyle = '#94a3b8';
  ctx.font = 'bold 11px system-ui, sans-serif';
  ctx.textAlign = 'center';
  const viewSuffix = foundryCanvasView === 'main_gate'
    ? `${parentLvl} Main Map (${rw}×${rd}) — Drag 🗿 Guardian & 🚪 Entry Arch`
    : (foundryBp.room?.mode === 'outdoor_overlay'
      ? `${parentLvl} Main Level Overlay (${rw}×${rd})`
      : `NORTH (−Z) · ${rw}×${rd} Sub-Room`);
  ctx.fillText(viewSuffix, cw * 0.5, 18);

  if (foundryCanvasView === 'main_gate') {
    const gx = Number(foundryBp.entryGate?.guardianDx ?? 0);
    const gz = Number(foundryBp.entryGate?.guardianDz ?? 0);
    const px = Number(foundryBp.entryPortal?.dx ?? 0);
    const pz = Number(foundryBp.entryPortal?.dz ?? -Math.round(rd * 0.48));
    const gc = worldToCanvas(gx, gz);
    const pc = worldToCanvas(px, pz);

    // Link line between Guardian and Entry Arch
    ctx.save();
    ctx.setLineDash([5, 5]);
    ctx.strokeStyle = 'rgba(56, 189, 248, 0.7)';
    ctx.lineWidth = 1.8;
    ctx.beginPath(); ctx.moveTo(gc.cx, gc.cy); ctx.lineTo(pc.cx, pc.cy); ctx.stroke();
    ctx.restore();

    // Entry Arch token (🚪)
    ctx.fillStyle = '#0ea5e9';
    ctx.fillRect(pc.cx - 18, pc.cy - 10, 36, 20);
    ctx.strokeStyle = isSel('gate_portal') ? '#ffffff' : '#bae6fd';
    ctx.lineWidth = isSel('gate_portal') ? 3 : 1.8;
    ctx.strokeRect(pc.cx - 18, pc.cy - 10, 36, 20);
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 11px system-ui, sans-serif';
    ctx.fillText('🚪 ARCH', pc.cx, pc.cy + 4);

    // Guardian token (🗿)
    ctx.beginPath(); ctx.arc(gc.cx, gc.cy, 15, 0, Math.PI * 2);
    ctx.fillStyle = '#eab308'; ctx.fill();
    ctx.strokeStyle = isSel('gate_guardian') ? '#ffffff' : '#fef08a';
    ctx.lineWidth = isSel('gate_guardian') ? 3 : 2;
    ctx.stroke();
    ctx.fillStyle = '#111827';
    ctx.font = 'bold 12px system-ui, sans-serif';
    ctx.fillText('🗿', gc.cx, gc.cy + 4);
    ctx.fillStyle = '#fde68a';
    ctx.font = '10px system-ui, sans-serif';
    ctx.fillText(foundryBp.entryGate?.guardianName || 'Guardian', gc.cx, gc.cy + 25);
    return;
  }

  // Hazards
  (foundryBp.hazards || []).forEach((hz, idx) => {
    const c = worldToCanvas(hz.x, hz.z);
    const wPx = Number(hz.width || 5.5) * c.scale;
    const dPx = Number(hz.depth || 5.5) * c.scale;
    ctx.fillStyle = 'rgba(34, 197, 94, 0.28)';
    ctx.fillRect(c.cx - wPx * 0.5, c.cy - dPx * 0.5, wPx, dPx);
    ctx.strokeStyle = isSel('hazard', idx) ? '#ffffff' : '#22c55e';
    ctx.lineWidth = isSel('hazard', idx) ? 2.5 : 1.5;
    ctx.strokeRect(c.cx - wPx * 0.5, c.cy - dPx * 0.5, wPx, dPx);
  });

  // Pillars
  (foundryBp.pillars || []).forEach((pl, idx) => {
    const c = worldToCanvas(pl.x, pl.z);
    const rPx = Math.max(7, Number(pl.radius || 1.35) * c.scale);
    ctx.beginPath();
    ctx.arc(c.cx, c.cy, rPx, 0, Math.PI * 2);
    ctx.fillStyle = '#475569';
    ctx.fill();
    ctx.strokeStyle = isSel('pillar', idx) ? '#ffffff' : '#94a3b8';
    ctx.lineWidth = isSel('pillar', idx) ? 2.5 : 1.5;
    ctx.stroke();
  });

  // Torches
  (foundryBp.torches || []).forEach((t, idx) => {
    const c = worldToCanvas(t.x, t.z);
    ctx.beginPath();
    ctx.arc(c.cx, c.cy, 7, 0, Math.PI * 2);
    ctx.fillStyle = '#38bdf8';
    ctx.fill();
    if (isSel('torch', idx)) {
      ctx.strokeStyle = '#ffffff'; ctx.lineWidth = 2.5; ctx.stroke();
    }
  });

  // Reward Shrine
  if (foundryBp.rewardShrine && foundryBp.rewardShrine.enabled !== false) {
    const c = worldToCanvas(foundryBp.rewardShrine.x || 0, foundryBp.rewardShrine.z || 0);
    ctx.beginPath();
    ctx.arc(c.cx, c.cy, 13, 0, Math.PI * 2);
    ctx.fillStyle = '#eab308';
    ctx.fill();
    ctx.strokeStyle = isSel('shrine', 0) ? '#ffffff' : '#fef08a';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = '#111827';
    ctx.font = 'bold 13px system-ui';
    ctx.fillText('★', c.cx, c.cy + 4.5);
  }

  // Player Spawn & Return Portal
  if (foundryBp.playerSpawn) {
    const c = worldToCanvas(foundryBp.playerSpawn.x || 0, foundryBp.playerSpawn.z || 0);
    ctx.beginPath(); ctx.arc(c.cx, c.cy, 11, 0, Math.PI * 2);
    ctx.fillStyle = '#22c55e'; ctx.fill();
    ctx.strokeStyle = isSel('spawn', 0) ? '#ffffff' : '#bbf7d0'; ctx.lineWidth = 2; ctx.stroke();
    ctx.fillStyle = '#052e16'; ctx.font = 'bold 11px system-ui'; ctx.fillText('S', c.cx, c.cy + 4);
  }
  if (foundryBp.returnPortal) {
    const c = worldToCanvas(foundryBp.returnPortal.x || 0, foundryBp.returnPortal.z || 0);
    ctx.fillStyle = '#0284c7';
    ctx.fillRect(c.cx - 20, c.cy - 8, 40, 16);
    ctx.strokeStyle = isSel('return', 0) ? '#ffffff' : '#7dd3fc';
    ctx.lineWidth = 2;
    ctx.strokeRect(c.cx - 20, c.cy - 8, 40, 16);
    ctx.fillStyle = '#f0f9ff'; ctx.font = 'bold 10px system-ui'; ctx.fillText('EXIT', c.cx, c.cy + 3.5);
  }

  // 3D ABC / 0-9 Glyph Monuments
  const targetChars = new Set(String(foundryBp.glyphRiddle?.targetWord || '').toUpperCase().split(''));
  (foundryBp.glyphRiddle?.placements || []).forEach((g, idx) => {
    const c = worldToCanvas(g.x, g.z);
    const chStr = String(g.char || 'A').toUpperCase();
    const inWord = targetChars.has(chStr);
    ctx.beginPath();
    ctx.arc(c.cx, c.cy, 13, 0, Math.PI * 2);
    ctx.fillStyle = inWord ? '#f59e0b' : '#334155';
    ctx.fill();
    ctx.strokeStyle = isSel('glyph', idx) ? '#ffffff' : (inWord ? '#fef08a' : '#ef4444');
    ctx.lineWidth = isSel('glyph', idx) ? 3 : 2.2;
    ctx.stroke();
    ctx.fillStyle = inWord ? '#111827' : '#fca5a5';
    ctx.font = 'bold 13px system-ui';
    ctx.fillText(chStr, c.cx, c.cy + 4.5);
  });

  // Enemies & Patrol Waypoints
  (foundryBp.enemies || []).forEach((en, idx) => {
    const isPrem = PREMIUM_MODEL_IDS.has(en.modelId);
    const c = worldToCanvas(en.x, en.z);

    if (Array.isArray(en.waypoints) && en.waypoints.length > 1) {
      ctx.save();
      ctx.setLineDash([4, 4]);
      ctx.strokeStyle = 'rgba(249, 115, 22, 0.65)';
      ctx.lineWidth = 1.6;
      ctx.beginPath();
      en.waypoints.forEach((wp, wIdx) => {
        const wc = worldToCanvas(wp.x, wp.z);
        if (wIdx === 0) ctx.moveTo(wc.cx, wc.cy);
        else ctx.lineTo(wc.cx, wc.cy);
      });
      ctx.stroke();
      ctx.restore();
      en.waypoints.forEach((wp) => {
        const wc = worldToCanvas(wp.x, wp.z);
        ctx.beginPath(); ctx.arc(wc.cx, wc.cy, 3.5, 0, Math.PI * 2);
        ctx.fillStyle = '#fdba74'; ctx.fill();
      });
    }

    const r = isPrem ? 16 : 12;
    ctx.beginPath();
    ctx.arc(c.cx, c.cy, r, 0, Math.PI * 2);
    ctx.fillStyle = isPrem ? '#9333ea' : '#ea580c';
    ctx.fill();
    ctx.strokeStyle = isSel('enemy', idx) ? '#ffffff' : (isPrem ? '#facc15' : '#fed7aa');
    ctx.lineWidth = isSel('enemy', idx) ? 3 : 2;
    ctx.stroke();
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 10px system-ui';
    ctx.fillText(isPrem ? '👑' : 'AI', c.cx, c.cy + 3.5);
  });
}

function hitTestFoundryCanvas(px, py) {
  const candidates = [];
  if (foundryCanvasView === 'main_gate') {
    if (foundryBp.entryGate) candidates.push({ kind: 'gate_guardian', index: 0, x: Number(foundryBp.entryGate.guardianDx ?? 0), z: Number(foundryBp.entryGate.guardianDz ?? 0), r: 17 });
    if (foundryBp.entryPortal) candidates.push({ kind: 'gate_portal', index: 0, x: Number(foundryBp.entryPortal.dx ?? 0), z: Number(foundryBp.entryPortal.dz ?? 0), r: 20 });
  } else {
    (foundryBp.enemies || []).forEach((en, idx) => candidates.push({ kind: 'enemy', index: idx, x: en.x, z: en.z, r: 16 }));
    (foundryBp.glyphRiddle?.placements || []).forEach((g, idx) => candidates.push({ kind: 'glyph', index: idx, x: g.x, z: g.z, r: 14 }));
    if (foundryBp.rewardShrine && foundryBp.rewardShrine.enabled !== false) candidates.push({ kind: 'shrine', index: 0, x: foundryBp.rewardShrine.x, z: foundryBp.rewardShrine.z, r: 14 });
    if (foundryBp.playerSpawn) candidates.push({ kind: 'spawn', index: 0, x: foundryBp.playerSpawn.x, z: foundryBp.playerSpawn.z, r: 12 });
    if (foundryBp.returnPortal) candidates.push({ kind: 'return', index: 0, x: foundryBp.returnPortal.x, z: foundryBp.returnPortal.z, r: 16 });
    (foundryBp.pillars || []).forEach((p, idx) => candidates.push({ kind: 'pillar', index: idx, x: p.x, z: p.z, r: 12 }));
    (foundryBp.torches || []).forEach((t, idx) => candidates.push({ kind: 'torch', index: idx, x: t.x, z: t.z, r: 10 }));
    (foundryBp.hazards || []).forEach((h, idx) => candidates.push({ kind: 'hazard', index: idx, x: h.x, z: h.z, r: 16 }));
  }

  for (const cand of candidates) {
    const c = worldToCanvas(cand.x, cand.z);
    if (Math.hypot(px - c.cx, py - c.cy) <= cand.r) {
      return { kind: cand.kind, index: cand.index };
    }
  }
  return null;
}

function getEntityObject(ref) {
  if (!ref) return null;
  if (ref.kind === 'gate_guardian') return foundryBp.entryGate || null;
  if (ref.kind === 'gate_portal') return foundryBp.entryPortal || null;
  if (ref.kind === 'enemy') return foundryBp.enemies?.[ref.index] || null;
  if (ref.kind === 'glyph') return foundryBp.glyphRiddle?.placements?.[ref.index] || null;
  if (ref.kind === 'pillar') return foundryBp.pillars?.[ref.index] || null;
  if (ref.kind === 'torch') return foundryBp.torches?.[ref.index] || null;
  if (ref.kind === 'hazard') return foundryBp.hazards?.[ref.index] || null;
  if (ref.kind === 'spawn') return foundryBp.playerSpawn || null;
  if (ref.kind === 'return') return foundryBp.returnPortal || null;
  if (ref.kind === 'shrine') return foundryBp.rewardShrine || null;
  return null;
}

function makeLabeledInput(labelText, inputEl) {
  const lbl = document.createElement('label');
  lbl.textContent = labelText;
  lbl.append(inputEl);
  return lbl;
}

function renderSelectedInspector() {
  const obj = getEntityObject(foundrySelectedRef);
  if (!obj || !foundrySelectedRef) {
    foundrySelectedEmpty.hidden = false;
    foundrySelectedFields.hidden = true;
    foundryEntityDynamicGrid.replaceChildren();
    return;
  }
  foundrySelectedEmpty.hidden = true;
  foundrySelectedFields.hidden = false;

  const frag = document.createDocumentFragment();
  const kind = foundrySelectedRef.kind;

  const addNumField = (label, key, step = 0.5, min = -60, max = 5000) => {
    const inp = document.createElement('input');
    inp.type = 'number';
    inp.step = String(step);
    inp.min = String(min);
    inp.max = String(max);
    inp.value = String(obj[key] ?? 0);
    inp.addEventListener('input', () => {
      obj[key] = Number(inp.value || 0);
      if (kind === 'enemy' && (key === 'x' || key === 'z') && Array.isArray(obj.waypoints) && obj.waypoints.length === 1) {
        obj.waypoints[0].x = obj.x;
        obj.waypoints[0].z = obj.z;
      } else if (kind === 'gate_guardian') {
        if (key === 'guardianDx' && foundryGuardianDx) foundryGuardianDx.value = String(obj.guardianDx);
        if (key === 'guardianDz' && foundryGuardianDz) foundryGuardianDz.value = String(obj.guardianDz);
      } else if (kind === 'gate_portal') {
        if (key === 'dx' && foundryPortalDx) foundryPortalDx.value = String(obj.dx);
        if (key === 'dz' && foundryPortalDz) foundryPortalDz.value = String(obj.dz);
        foundryBp.outdoorReturnSpawn = {
          dx: Number(obj.dx || 0),
          dz: Number(obj.dz || 0) + (Number(obj.dz || 0) < 0 ? 5.2 : -5.2),
        };
      }
      renderFoundryCanvas();
    });
    frag.append(makeLabeledInput(label, inp));
  };

  if (kind === 'enemy') {
    const nameInp = document.createElement('input');
    nameInp.type = 'text';
    nameInp.value = obj.name || 'Guardian';
    nameInp.addEventListener('input', () => { obj.name = nameInp.value; });
    frag.append(makeLabeledInput('Display Name', nameInp));

    const modelSel = document.createElement('select');
    const gStd = document.createElement('optgroup');
    gStd.label = 'Standard Enemies (Up to 16/Room)';
    for (const [id, lbl] of FOUNDRY_STANDARD_ENEMIES) {
      const o = document.createElement('option'); o.value = id; o.textContent = lbl; gStd.append(o);
    }
    const gPrem = document.createElement('optgroup');
    gPrem.label = '👑 Premium Bosses (Max 1/Room)';
    for (const [id, lbl] of FOUNDRY_PREMIUM_BOSSES) {
      const o = document.createElement('option'); o.value = id; o.textContent = lbl; gPrem.append(o);
    }
    modelSel.append(gStd, gPrem);
    modelSel.value = obj.modelId || 'l4_alien';
    modelSel.addEventListener('change', () => {
      const nextId = modelSel.value;
      if (PREMIUM_MODEL_IDS.has(nextId)) {
        const otherPrem = (foundryBp.enemies || []).some((e, i) => i !== foundrySelectedRef.index && PREMIUM_MODEL_IDS.has(e.modelId));
        if (otherPrem) {
          foundryStatusMsg.textContent = '👑 Tier Cap Enforced: Only 1 Premium Boss (Phoenix / Alien Spider) is allowed per room!';
          modelSel.value = obj.modelId;
          return;
        }
      }
      obj.modelId = nextId;
      updateFoundryBadges();
      renderFoundryCanvas();
    });
    frag.append(makeLabeledInput('Monster / Boss Rig', modelSel));

    const archSel = document.createElement('select');
    for (const [val, lbl] of [
      ['patrol_guard', 'Patrol Guard (Waypoints + Chase + Melee)'],
      ['wave_chaser', 'Wave Chaser (Aggressive Pursuit)'],
      ['ranged_flyer', 'Ranged Flyer (Hover Orbit + Projectiles)'],
      ['riddle_trial_boss', 'Riddle Trial Boss (Stationary Guardian)'],
    ]) {
      const o = document.createElement('option'); o.value = val; o.textContent = lbl; archSel.append(o);
    }
    archSel.value = obj.archetype || 'patrol_guard';
    archSel.addEventListener('change', () => { obj.archetype = archSel.value; });
    frag.append(makeLabeledInput('AI Archetype', archSel));

    addNumField('X Position', 'x', 0.5, -90, 90);
    addNumField('Z Position', 'z', 0.5, -90, 90);
    addNumField('HP', 'hp', 5, 10, 5000);
    addNumField('Move Speed', 'moveSpeed', 0.5, 0, 25);
    addNumField('Chase Speed', 'chaseSpeed', 0.5, 0, 30);
    addNumField('Aggro Radius', 'aggroRadius', 0.5, 2, 60);
    addNumField('Attack Range', 'attackRange', 0.5, 1.5, 40);
    addNumField('Attack Damage', 'attackDamage', 1, 5, 200);
    addNumField('Hover Height', 'hoverHeight', 0.2, 0, 10);
  } else if (kind === 'glyph') {
    const chSel = document.createElement('select');
    for (const ch of GLYPH_CHARS) {
      const o = document.createElement('option'); o.value = ch; o.textContent = `3D Glyph "${ch}"`; chSel.append(o);
    }
    chSel.value = String(obj.char || 'A').toUpperCase();
    chSel.addEventListener('change', () => { obj.char = chSel.value; renderFoundryCanvas(); });
    frag.append(makeLabeledInput('3D Glyph Model (A–Z / 0–9)', chSel));
    addNumField('X Position', 'x', 0.5, -90, 90);
    addNumField('Z Position', 'z', 0.5, -90, 90);
  } else if (kind === 'pillar') {
    addNumField('X Position', 'x', 0.5, -90, 90);
    addNumField('Z Position', 'z', 0.5, -90, 90);
    addNumField('Pillar Radius', 'radius', 0.1, 0.5, 6);
  } else if (kind === 'torch') {
    addNumField('X Position', 'x', 0.5, -90, 90);
    addNumField('Z Position', 'z', 0.5, -90, 90);
    addNumField('Height (Y)', 'y', 0.5, 1, 14);
    addNumField('Light Intensity', 'intensity', 0.2, 0.5, 6);
  } else if (kind === 'hazard') {
    addNumField('X Position', 'x', 0.5, -90, 90);
    addNumField('Z Position', 'z', 0.5, -90, 90);
    addNumField('Pool Width', 'width', 0.5, 2, 30);
    addNumField('Pool Depth', 'depth', 0.5, 2, 30);
    addNumField('Hit Damage', 'damage', 1, 5, 100);
  } else if (kind === 'gate_guardian') {
    const nameInp = document.createElement('input');
    nameInp.type = 'text';
    nameInp.value = obj.guardianName || 'Guardian';
    nameInp.addEventListener('input', () => {
      obj.guardianName = nameInp.value;
      if (foundryGuardianName) foundryGuardianName.value = nameInp.value;
      renderFoundryCanvas();
    });
    frag.append(makeLabeledInput('🗿 Outdoor Guardian Name', nameInp));
    addNumField('Guardian Offset (dx)', 'guardianDx', 0.5, -90, 90);
    addNumField('Guardian Offset (dz)', 'guardianDz', 0.5, -90, 90);
  } else if (kind === 'gate_portal') {
    addNumField('🚪 Entry Arch Offset (dx)', 'dx', 0.5, -90, 90);
    addNumField('🚪 Entry Arch Offset (dz)', 'dz', 0.5, -90, 90);
    addNumField('Trigger Radius', 'triggerRadius', 0.2, 2, 12);
  } else {
    addNumField('X Position', 'x', 0.5, -90, 90);
    addNumField('Z Position', 'z', 0.5, -90, 90);
  }

  foundryEntityDynamicGrid.replaceChildren(frag);
  foundryPreviewEntity3dBtn.hidden = !(kind === 'enemy' || kind === 'glyph');
  foundryClearWaypointsBtn.hidden = kind !== 'enemy';
  foundryDeleteEntityBtn.hidden = ['spawn', 'return', 'shrine', 'gate_guardian', 'gate_portal'].includes(kind);
}

function setFoundryTool(toolName) {
  foundryActiveTool = toolName;
  document.querySelectorAll('[data-foundry-tool]').forEach((btn) => {
    btn.classList.toggle('active', btn.getAttribute('data-foundry-tool') === toolName);
  });
}

if (foundryMapCanvas) {
  const getCanvasCoords = (ev) => {
    const rect = foundryMapCanvas.getBoundingClientRect();
    return {
      px: ((ev.clientX - rect.left) / rect.width) * foundryMapCanvas.width,
      py: ((ev.clientY - rect.top) / rect.height) * foundryMapCanvas.height,
    };
  };

  foundryMapCanvas.addEventListener('mousedown', (ev) => {
    const { px, py } = getCanvasCoords(ev);
    const w = canvasToWorld(px, py);

    if (foundryCanvasView === 'main_gate' || foundryActiveTool === 'select') {
      const hit = hitTestFoundryCanvas(px, py);
      foundrySelectedRef = hit;
      foundryDragging = Boolean(hit);
      if (foundryCanvasView === 'main_gate' && foundryActiveTool !== 'select') {
        setFoundryTool('select');
      }
      renderSelectedInspector();
      renderFoundryCanvas();
      return;
    }

    if (foundryActiveTool === 'waypoint') {
      if (!foundrySelectedRef || foundrySelectedRef.kind !== 'enemy') {
        foundryStatusMsg.textContent = 'Select a Standard or Boss Enemy first, then click the map to add Patrol Waypoints!';
        return;
      }
      const en = foundryBp.enemies[foundrySelectedRef.index];
      if (!Array.isArray(en.waypoints)) en.waypoints = [{ x: en.x, z: en.z }];
      en.waypoints.push({ x: w.x, z: w.z });
      en.archetype = 'patrol_guard';
      foundryStatusMsg.textContent = `Added patrol waypoint #${en.waypoints.length} at (${w.x}, ${w.z}) for ${en.name}.`;
      renderSelectedInspector();
      renderFoundryCanvas();
      return;
    }

    if (foundryActiveTool === 'enemy_standard') {
      foundryBp.enemies = foundryBp.enemies || [];
      const stdCount = foundryBp.enemies.filter((e) => !PREMIUM_MODEL_IDS.has(e.modelId)).length;
      if (stdCount >= 16) {
        foundryStatusMsg.textContent = '🛡️ Standard Enemy Cap Reached (16/16 per room).';
        return;
      }
      const modelId = foundryQuickStandardModel.value || 'l4_alien';
      const meta = FOUNDRY_STANDARD_ENEMIES.find((m) => m[0] === modelId) || FOUNDRY_STANDARD_ENEMIES[0];
      const isFlyer = meta[2] === 'ranged_flyer';
      foundryBp.enemies.push({
        id: `${modelId}_${Date.now().toString(36)}`,
        modelId,
        name: meta[1].split(' (')[0],
        archetype: meta[2],
        x: w.x,
        z: w.z,
        hp: meta[3],
        moveSpeed: 7.0,
        chaseSpeed: 11.5,
        aggroRadius: 14.5,
        leashRadius: 24.0,
        attackRange: isFlyer ? 16.0 : 3.2,
        attackDamage: 18,
        hoverHeight: isFlyer ? 2.4 : 0,
        waypoints: [{ x: w.x, z: w.z }],
      });
      foundrySelectedRef = { kind: 'enemy', index: foundryBp.enemies.length - 1 };
    } else if (foundryActiveTool === 'enemy_premium') {
      foundryBp.enemies = foundryBp.enemies || [];
      const hasPrem = foundryBp.enemies.some((e) => PREMIUM_MODEL_IDS.has(e.modelId));
      if (hasPrem) {
        foundryStatusMsg.textContent = '👑 Premium Boss Cap Enforced: Max 1 Phoenix / Alien Spider / Shrine Boss per room!';
        return;
      }
      const modelId = foundryQuickPremiumModel.value || 'phoenix';
      const meta = FOUNDRY_PREMIUM_BOSSES.find((m) => m[0] === modelId) || FOUNDRY_PREMIUM_BOSSES[0];
      const isPhx = modelId.startsWith('phoenix');
      foundryBp.enemies.push({
        id: `boss_${modelId}`,
        modelId,
        name: meta[1].replace(/^👑\s*/, '').split(' (')[0],
        archetype: meta[2],
        x: w.x,
        z: w.z,
        hp: meta[3],
        moveSpeed: 8.5,
        chaseSpeed: 13.5,
        aggroRadius: 30.0,
        leashRadius: 45.0,
        attackRange: isPhx ? 24.0 : 5.0,
        attackDamage: 32,
        hoverHeight: isPhx ? 4.2 : 0,
        waypoints: [{ x: w.x, z: w.z }],
      });
      foundrySelectedRef = { kind: 'enemy', index: foundryBp.enemies.length - 1 };
    } else if (foundryActiveTool === 'glyph') {
      if (!foundryBp.glyphRiddle) foundryBp.glyphRiddle = { mode: 'word_spell', targetWord: 'MICE', placements: [] };
      const ch = foundryQuickGlyphChar.value || 'A';
      foundryBp.glyphRiddle.placements.push({ id: `glyph_${ch}_${Date.now().toString(36)}`, char: ch, x: w.x, z: w.z });
      foundrySelectedRef = { kind: 'glyph', index: foundryBp.glyphRiddle.placements.length - 1 };
    } else if (foundryActiveTool === 'pillar') {
      foundryBp.pillars = foundryBp.pillars || [];
      foundryBp.pillars.push({ x: w.x, z: w.z, radius: 1.35, height: 16 });
      foundrySelectedRef = { kind: 'pillar', index: foundryBp.pillars.length - 1 };
    } else if (foundryActiveTool === 'torch') {
      foundryBp.torches = foundryBp.torches || [];
      foundryBp.torches.push({ x: w.x, y: 5.0, z: w.z, color: foundryBp.room?.theme?.torchColor ?? 0x38bdf8, intensity: 2.3, distance: 34 });
      foundrySelectedRef = { kind: 'torch', index: foundryBp.torches.length - 1 };
    } else if (foundryActiveTool === 'hazard') {
      foundryBp.hazards = foundryBp.hazards || [];
      foundryBp.hazards.push({ x: w.x, z: w.z, width: 5.5, depth: 5.5, damage: 15, label: 'Acid Glyph Pool' });
      foundrySelectedRef = { kind: 'hazard', index: foundryBp.hazards.length - 1 };
    }

    setFoundryTool('select');
    updateFoundryBadges();
    renderSelectedInspector();
    renderFoundryCanvas();
  });

  foundryMapCanvas.addEventListener('mousemove', (ev) => {
    if (!foundryDragging || !foundrySelectedRef) return;
    const obj = getEntityObject(foundrySelectedRef);
    if (!obj) return;
    const { px, py } = getCanvasCoords(ev);
    const w = canvasToWorld(px, py);
    if (foundrySelectedRef.kind === 'gate_guardian') {
      obj.guardianDx = w.x;
      obj.guardianDz = w.z;
      if (foundryGuardianDx) foundryGuardianDx.value = String(w.x);
      if (foundryGuardianDz) foundryGuardianDz.value = String(w.z);
    } else if (foundrySelectedRef.kind === 'gate_portal') {
      obj.dx = w.x;
      obj.dz = w.z;
      if (foundryPortalDx) foundryPortalDx.value = String(w.x);
      if (foundryPortalDz) foundryPortalDz.value = String(w.z);
      foundryBp.outdoorReturnSpawn = { dx: w.x, dz: w.z + (w.z < 0 ? 5.2 : -5.2) };
    } else {
      const dx = w.x - (obj.x || 0);
      const dz = w.z - (obj.z || 0);
      obj.x = w.x;
      obj.z = w.z;
      if (foundrySelectedRef.kind === 'enemy' && Array.isArray(obj.waypoints) && obj.waypoints.length === 1) {
        obj.waypoints[0].x = w.x;
        obj.waypoints[0].z = w.z;
      } else if (foundrySelectedRef.kind === 'enemy' && Array.isArray(obj.waypoints) && obj.waypoints.length > 1) {
        obj.waypoints[0].x += dx;
        obj.waypoints[0].z += dz;
      }
    }
    renderSelectedInspector();
    renderFoundryCanvas();
  });

  addEventListener('mouseup', () => { foundryDragging = false; });
}

document.querySelectorAll('[data-foundry-tool]').forEach((btn) => {
  btn.addEventListener('click', () => setFoundryTool(btn.getAttribute('data-foundry-tool')));
});

async function loadShippedLevel3CryptBlueprint() {
  try {
    const res = await fetch('/public/three.js/blueprints/level3-glyph-crypt.json', { credentials: 'same-origin', cache: 'no-store' });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    foundryBp = await res.json();
    foundrySelectedRef = null;
    syncFormFromBlueprint();
    updateFoundryBadges();
    renderSelectedInspector();
    renderFoundryCanvas();
    foundryStatusMsg.textContent = `Loaded shipped blueprint "${foundryBp.id}" (${(foundryBp.enemies || []).length} AI enemies, ${(foundryBp.glyphRiddle?.placements || []).length} 3D ABC glyphs).`;
  } catch {
    foundryBp = makeBlankBlueprint();
    syncFormFromBlueprint();
    updateFoundryBadges();
    renderFoundryCanvas();
  }
}

if (openWorldFoundryBtn && worldFoundryPanel) {
  openWorldFoundryBtn.addEventListener('click', () => {
    worldFoundryPanel.hidden = false;
    worldFoundryPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    renderFoundryCanvas();
  });
}
if (closeWorldFoundryBtn) {
  closeWorldFoundryBtn.addEventListener('click', () => { worldFoundryPanel.hidden = true; });
}
if (foundryTemplateSelect) {
  foundryTemplateSelect.addEventListener('change', () => {
    const v = foundryTemplateSelect.value;
    if (v === 'shipped:level3_crypt') {
      foundryEditingRowId = null;
      foundryEditingFingerprint = null;
      foundryEditingPublished = 0;
      updateFoundryDbUiState();
      loadShippedLevel3CryptBlueprint();
    } else if (v === 'new:blank_crypt') {
      foundryEditingRowId = null;
      foundryEditingFingerprint = null;
      foundryEditingPublished = 0;
      updateFoundryDbUiState();
      foundryBp = makeBlankBlueprint();
      foundrySelectedRef = null;
      syncFormFromBlueprint();
      updateFoundryBadges();
      renderSelectedInspector();
      renderFoundryCanvas();
      foundryStatusMsg.textContent = 'Created blank 56×56 Sub-Room Blueprint.';
    } else if (v.startsWith('subpreset:')) {
      const sk = v.slice(10);
      foundryEditingRowId = null;
      foundryEditingFingerprint = null;
      foundryEditingPublished = 0;
      updateFoundryDbUiState();
      foundryBp = makeShippedSubRoomTemplate(sk);
      foundrySelectedRef = null;
      syncFormFromBlueprint();
      updateFoundryBadges();
      renderSelectedInspector();
      renderFoundryCanvas();
      foundryStatusMsg.textContent = `Loaded Sub-Room Template "${foundryBp.title}" — customize enemies, 3D glyphs & publish live!`;
    } else if (v.startsWith('mainoverlay:')) {
      const lvl = v.slice(12);
      // Prefer loading an existing saved DB or Local Sandbox Main Level Overlay so saved monsters stay visible!
      let existingDbItem = null;
      for (const item of foundryDbItemsByRowId.values()) {
        if (item.parent_level_id === lvl && item.blueprint?.room?.mode === 'outdoor_overlay') {
          existingDbItem = item;
          break;
        }
      }
      const drafts = readLocalFoundryDraftMap();
      const existingDraft = drafts[`${lvl}_MAIN_OVERLAY_01`] || Object.values(drafts).find((d) => d && d.parentLevelId === lvl && d.room?.mode === 'outdoor_overlay');

      if (existingDbItem && existingDbItem.blueprint) {
        foundryEditingRowId = existingDbItem.row_id;
        foundryEditingFingerprint = existingDbItem.edit_fingerprint;
        foundryEditingPublished = existingDbItem.is_published;
        foundryBp = JSON.parse(JSON.stringify(existingDbItem.blueprint));
        foundryStatusMsg.textContent = `Loaded your saved Server DB Main Level Overlay for ${FOUNDRY_LEVEL_PRESETS[lvl]?.label || lvl} (${(foundryBp.enemies || []).length} enemies).`;
      } else if (existingDraft) {
        foundryEditingRowId = null;
        foundryEditingFingerprint = null;
        foundryEditingPublished = 0;
        foundryBp = JSON.parse(JSON.stringify(existingDraft));
        foundryStatusMsg.textContent = `Loaded your saved Local Sandbox Main Level Overlay for ${FOUNDRY_LEVEL_PRESETS[lvl]?.label || lvl} (${(foundryBp.enemies || []).length} enemies).`;
      } else {
        foundryEditingRowId = null;
        foundryEditingFingerprint = null;
        foundryEditingPublished = 0;
        foundryBp = makeBlankMainLevelOverlay(lvl);
        foundryStatusMsg.textContent = `Loaded Big Main Level Overlay (${foundryBp.room.width}×${foundryBp.room.depth}) for ${FOUNDRY_LEVEL_PRESETS[lvl]?.label || lvl} — place enemies, patrols, 3D glyphs & Publish LIVE!`;
      }
      updateFoundryDbUiState();
      foundrySelectedRef = null;
      foundryLastLevelDefaults = lvl;
      syncFormFromBlueprint();
      updateFoundryBadges();
      renderSelectedInspector();
      renderFoundryCanvas();
    } else if (v.startsWith('newlevel:')) {
      const lvl = v.slice(9);
      foundryEditingRowId = null;
      foundryEditingFingerprint = null;
      foundryEditingPublished = 0;
      updateFoundryDbUiState();
      foundryBp = makeBlankBlueprint(lvl);
      foundrySelectedRef = null;
      foundryLastLevelDefaults = lvl;
      syncFormFromBlueprint();
      updateFoundryBadges();
      renderSelectedInspector();
      renderFoundryCanvas();
      foundryStatusMsg.textContent = `Created new room template for ${FOUNDRY_LEVEL_PRESETS[lvl]?.label || lvl}. Remember to register its Blueprint ID in the riddle list before publishing.`;
    } else if (v.startsWith('db:')) {
      const rowId = Number(v.slice(3));
      const item = foundryDbItemsByRowId.get(rowId);
      if (item && item.blueprint) {
        foundryEditingRowId = item.row_id;
        foundryEditingFingerprint = item.edit_fingerprint;
        foundryEditingPublished = item.is_published;
        foundryBp = JSON.parse(JSON.stringify(item.blueprint));
        foundrySelectedRef = null;
        syncFormFromBlueprint();
        updateFoundryBadges();
        renderSelectedInspector();
        renderFoundryCanvas();
        updateFoundryDbUiState();
        foundryStatusMsg.textContent = `Loaded Server DB Blueprint #${item.row_id} "${item.blueprint_id}" (${item.is_published === 1 ? 'LIVE' : 'DRAFT'}).`;
      }
    } else if (v.startsWith('draft:')) {
      const id = v.slice(6);
      const map = readLocalFoundryDraftMap();
      if (map[id]) {
        foundryEditingRowId = null;
        foundryEditingFingerprint = null;
        foundryEditingPublished = 0;
        updateFoundryDbUiState();
        foundryBp = JSON.parse(JSON.stringify(map[id]));
        foundrySelectedRef = null;
        syncFormFromBlueprint();
        updateFoundryBadges();
        renderSelectedInspector();
        renderFoundryCanvas();
        foundryStatusMsg.textContent = `Loaded saved local sandbox draft "${id}".`;
      }
    }
  });
}

[
  foundryBpId, foundryParentLevel, foundryBpTitle, foundryRoomMode, foundryRoomW, foundryRoomD,
  foundryGuardianName, foundryGuardianDx, foundryGuardianDz, foundryPortalDx, foundryPortalDz,
  foundryRequiredItem, foundryRewardDspoinc, foundryShrineEnabled, foundryExplorerFallback,
  foundryGlyphEnabled, foundryGlyphWord, foundryGlyphHeight, foundryGlyphClue,
].forEach((el) => {
  if (el) el.addEventListener('input', syncBlueprintFromForm);
  if (el) el.addEventListener('change', syncBlueprintFromForm);
});

const foundryViewInteriorBtn = document.getElementById('foundryViewInteriorBtn');
const foundryViewMainGateBtn = document.getElementById('foundryViewMainGateBtn');
if (foundryViewInteriorBtn) {
  foundryViewInteriorBtn.addEventListener('click', () => setFoundryCanvasView('interior'));
}
if (foundryViewMainGateBtn) {
  foundryViewMainGateBtn.addEventListener('click', () => setFoundryCanvasView('main_gate'));
}
if (foundryRoomMode) {
  foundryRoomMode.addEventListener('change', () => {
    syncBlueprintFromForm();
    setFoundryCanvasView(foundryBp.room?.mode === 'outdoor_overlay' ? 'interior' : foundryCanvasView);
  });
}

if (foundryParentLevel) {
  foundryParentLevel.addEventListener('change', () => {
    const next = foundryParentLevel.value;
    // Auto-apply the new level's guardian/arch defaults only if the user has not customised them.
    if (foundryFormMatchesLevelDefaults(foundryLastLevelDefaults) && FOUNDRY_LEVEL_PRESETS[next]) {
      applyFoundryLevelDefaultsToForm(next);
      foundryStatusMsg.textContent = `Switched to ${FOUNDRY_LEVEL_PRESETS[next].label} — guardian & arch moved to that level's recommended spots.`;
    }
    syncBlueprintFromForm();
    updateFoundryLevelInfo();
  });
}

if (foundryThemePreset) {
  foundryThemePreset.addEventListener('change', () => {
    const th = FOUNDRY_THEMES[foundryThemePreset.value] || FOUNDRY_THEMES.crypt;
    if (!foundryBp.room) foundryBp.room = { width: 56, depth: 56, height: 16 };
    foundryBp.room.theme = Object.assign({}, th);
    (foundryBp.torches || []).forEach((t) => { t.color = th.torchColor; });
    foundryStatusMsg.textContent = `Applied "${foundryThemePreset.options[foundryThemePreset.selectedIndex].textContent}" lighting & fog theme.`;
  });
}

if (foundryAutoLayoutGlyphsBtn) {
  foundryAutoLayoutGlyphsBtn.addEventListener('click', () => {
    syncBlueprintFromForm();
    const word = foundryBp.glyphRiddle.targetWord || 'MICE';
    const chars = word.split('');
    const pool = 'XZQKVJWB'.split('').filter((c) => !chars.includes(c));
    const all = [...chars, pool[0] || 'X', pool[1] || 'Z'];
    const radius = Math.min(Number(foundryBp.room?.width || 56), Number(foundryBp.room?.depth || 56)) * 0.32;
    foundryBp.glyphRiddle.placements = all.map((ch, idx) => {
      const ang = (idx / all.length) * Math.PI * 2 - Math.PI * 0.5;
      return {
        id: `glyph_${ch}_${idx}`,
        char: ch,
        x: Math.round(Math.cos(ang) * radius * 2) / 2,
        z: Math.round((Math.sin(ang) * radius - 3) * 2) / 2,
      };
    });
    foundrySelectedRef = null;
    updateFoundryBadges();
    renderSelectedInspector();
    renderFoundryCanvas();
    foundryStatusMsg.textContent = `Auto-placed ${chars.length} 3D Glyph Monuments for "${word}" + 2 Decoy Glyphs!`;
  });
}

if (foundryPreviewGlyph3dBtn) {
  foundryPreviewGlyph3dBtn.addEventListener('click', () => {
    const ch = (foundrySelectedRef?.kind === 'glyph' ? getEntityObject(foundrySelectedRef)?.char : null) || foundryQuickGlyphChar?.value || 'M';
    openGlbPreview(`/public/glyph/glyph3d/${ch} 3d.glb`, `3D ABC Glyph Monument "${ch}"`, null);
  });
}

if (foundryPreviewEntity3dBtn) {
  foundryPreviewEntity3dBtn.addEventListener('click', () => {
    if (!foundrySelectedRef) return;
    const obj = getEntityObject(foundrySelectedRef);
    if (!obj) return;
    if (foundrySelectedRef.kind === 'enemy' && MOTION_PRESETS[obj.modelId]) {
      openMotionPreset(obj.modelId);
    } else if (foundrySelectedRef.kind === 'glyph') {
      openGlbPreview(`/public/glyph/glyph3d/${obj.char} 3d.glb`, `3D ABC Glyph Monument "${obj.char}"`, null);
    }
  });
}

if (foundryClearWaypointsBtn) {
  foundryClearWaypointsBtn.addEventListener('click', () => {
    if (foundrySelectedRef?.kind === 'enemy') {
      const en = foundryBp.enemies[foundrySelectedRef.index];
      en.waypoints = [{ x: en.x, z: en.z }];
      renderFoundryCanvas();
      foundryStatusMsg.textContent = `Reset patrol waypoints for ${en.name}.`;
    }
  });
}

if (foundryDeleteEntityBtn) {
  foundryDeleteEntityBtn.addEventListener('click', () => {
    if (!foundrySelectedRef) return;
    const { kind, index } = foundrySelectedRef;
    if (kind === 'enemy') foundryBp.enemies.splice(index, 1);
    else if (kind === 'glyph') foundryBp.glyphRiddle.placements.splice(index, 1);
    else if (kind === 'pillar') foundryBp.pillars.splice(index, 1);
    else if (kind === 'torch') foundryBp.torches.splice(index, 1);
    else if (kind === 'hazard') foundryBp.hazards.splice(index, 1);
    foundrySelectedRef = null;
    updateFoundryBadges();
    renderSelectedInspector();
    renderFoundryCanvas();
  });
}

if (foundryPreview3dRoomBtn) {
  foundryPreview3dRoomBtn.addEventListener('click', () => {
    syncBlueprintFromForm();
    glbPreviewHeading.textContent = `3D Blueprint Walkthrough — ${foundryBp.title} (${foundryBp.room.width}×${foundryBp.room.depth})`;
    glbPreviewMeta.textContent = 'Cookie-isolated Three.js architectural preview of your room, 3D ABC glyphs, torches & AI spawn points…';
    glbPreviewPanel.hidden = false;
    glbPreviewPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    ensureViewerFrameReady(() => {
      glbPreviewFrame.contentWindow.postMessage({ type: 'previewBlueprintRoom', blueprint: foundryBp }, '*');
    });
  });
}

if (foundryPushLiveDraftBtn) {
  foundryPushLiveDraftBtn.addEventListener('click', () => {
    syncBlueprintFromForm();
    const map = readLocalFoundryDraftMap();
    map[foundryBp.id] = JSON.parse(JSON.stringify(foundryBp));
    localStorage.setItem(FOUNDRY_STORAGE_KEY, JSON.stringify(map));
    refreshFoundryTemplateDropdown();
    foundryTemplateSelect.value = 'draft:' + foundryBp.id;
    foundryStatusMsg.textContent = `🎮 Live Draft "${foundryBp.id}" pushed to localStorage for ${foundryBp.parentLevelId}! Open/refresh 3d-riddle-game.html (God Mode / localhost) and warp to ${foundryBp.parentLevelId} to play it immediately!`;
  });
}

if (foundryClearDraftsBtn) {
  foundryClearDraftsBtn.addEventListener('click', () => {
    localStorage.removeItem(FOUNDRY_STORAGE_KEY);
    refreshFoundryTemplateDropdown();
    foundryStatusMsg.textContent = 'Cleared all local Foundry sandbox drafts (game reverts to shipped .json blueprints).';
  });
}

if (foundryDownloadJsonBtn) {
  foundryDownloadJsonBtn.addEventListener('click', () => {
    syncBlueprintFromForm();
    const json = JSON.stringify(foundryBp, null, 2);
    const blob = new Blob([json], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${foundryBp.id.toLowerCase().replace(/_/g, '-')}.json`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1500);
    foundryStatusMsg.textContent = `Exported ${a.download} (${json.length} bytes) — save under public/three.js/blueprints/ for Git release.`;
  });
}

if (foundryCopyJsonBtn) {
  foundryCopyJsonBtn.addEventListener('click', async () => {
    syncBlueprintFromForm();
    const json = JSON.stringify(foundryBp, null, 2);
    try {
      await navigator.clipboard.writeText(json);
      foundryStatusMsg.textContent = `Copied ${foundryBp.id} JSON (${json.length} bytes) to clipboard!`;
    } catch {
      foundryStatusMsg.textContent = 'Clipboard unavailable in this browser context — use Export .json instead.';
    }
  });
}

if (foundryImportJsonBtn && foundryImportJsonInput) {
  foundryImportJsonBtn.addEventListener('click', () => foundryImportJsonInput.click());
  foundryImportJsonInput.addEventListener('change', async () => {
    const f = foundryImportJsonInput.files?.[0];
    if (!f) return;
    try {
      const parsed = JSON.parse(await f.text());
      if (parsed.schemaVersion !== 'blueprint_schema_v1') {
        throw new Error('Expected schemaVersion "blueprint_schema_v1"');
      }
      foundryBp = parsed;
      foundrySelectedRef = null;
      syncFormFromBlueprint();
      updateFoundryBadges();
      renderSelectedInspector();
      renderFoundryCanvas();
      foundryStatusMsg.textContent = `Imported blueprint "${foundryBp.id}" from ${f.name}.`;
    } catch (err) {
      foundryStatusMsg.textContent = `Failed to import JSON: ${err.message}`;
    }
    foundryImportJsonInput.value = '';
  });
}

async function saveFoundryBlueprintToServerDb(publishLive) {
  if (!worldFoundryWriteEnabled) {
    foundryStatusMsg.textContent = 'Server DB write policy is currently disabled (enable NARRRFS_OWNER_WORLD_FOUNDRY_WRITE_ENABLED=1). Local Sandbox & Export .json remain active.';
    return;
  }
  syncBlueprintFromForm();
  // If an existing DB row already matches this blueprint_id, auto-bind row_id/fingerprint for seamless updates!
  if (foundryEditingRowId === null) {
    for (const item of foundryDbItemsByRowId.values()) {
      if (item.blueprint_id === foundryBp.id) {
        foundryEditingRowId = item.row_id;
        foundryEditingFingerprint = item.edit_fingerprint;
        foundryEditingPublished = item.is_published;
        break;
      }
    }
  }
  try {
    foundryStatusMsg.textContent = publishLive
      ? `Publishing "${foundryBp.id}" LIVE to Server SQLite DB…`
      : `Saving Draft "${foundryBp.id}" to Server SQLite DB…`;
    const csrf = await fetchWorldFoundryCsrf('save');
    const payload = {
      blueprint: foundryBp,
      is_published: publishLive ? 1 : 0,
      sort_order: 0,
      idempotency_key: makeFoundryIdempotencyKey(),
    };
    if (foundryEditingRowId !== null) {
      payload.row_id = foundryEditingRowId;
      payload.expected_fingerprint = foundryEditingFingerprint;
    }
    const res = await fetch('/api/owner-control/v1/worlds/save.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
      },
      body: JSON.stringify(payload),
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || !body.item) {
      throw new Error(body.error || 'world_blueprint_save_failed');
    }
    const saved = body.item;
    foundryDbItemsByRowId.set(saved.row_id, saved);
    foundryEditingRowId = saved.row_id;
    foundryEditingFingerprint = saved.edit_fingerprint;
    foundryEditingPublished = saved.is_published;
    foundryBp = JSON.parse(JSON.stringify(saved.blueprint));
    refreshFoundryTemplateDropdown();
    foundryTemplateSelect.value = 'db:' + saved.row_id;
    updateFoundryDbUiState();
    foundryStatusMsg.textContent = publishLive
      ? `🚀 LIVE ON SERVER DB! "${saved.blueprint_id}" (#${saved.row_id}) is now active on ${saved.parent_level_id} for all players — zero server restart needed!`
      : `💾 Saved Draft "${saved.blueprint_id}" (#${saved.row_id}) to Server SQLite DB (hidden from live players until published).`;
  } catch (err) {
    foundryStatusMsg.textContent = `Server DB save rejected: ${err.message}`;
  }
}

async function unpublishFoundryBlueprintOnServerDb() {
  if (!worldFoundryWriteEnabled || foundryEditingRowId === null) return;
  try {
    const csrf = await fetchWorldFoundryCsrf('toggle');
    const res = await fetch('/api/owner-control/v1/worlds/toggle.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
      },
      body: JSON.stringify({
        row_id: foundryEditingRowId,
        expected_fingerprint: foundryEditingFingerprint,
        is_published: 0,
        idempotency_key: makeFoundryIdempotencyKey(),
      }),
    });
    const body = await res.json();
    if (!res.ok || body.success !== true || !body.item) {
      throw new Error(body.error || 'world_blueprint_toggle_failed');
    }
    const saved = body.item;
    foundryDbItemsByRowId.set(saved.row_id, saved);
    foundryEditingFingerprint = saved.edit_fingerprint;
    foundryEditingPublished = saved.is_published;
    refreshFoundryTemplateDropdown();
    foundryTemplateSelect.value = 'db:' + saved.row_id;
    updateFoundryDbUiState();
    foundryStatusMsg.textContent = `⏸️ Unpublished "${saved.blueprint_id}" (#${saved.row_id}) — reverted to Server Draft.`;
  } catch (err) {
    foundryStatusMsg.textContent = `Unpublish failed: ${err.message}`;
  }
}

if (foundrySaveDbDraftBtn) {
  foundrySaveDbDraftBtn.addEventListener('click', () => saveFoundryBlueprintToServerDb(false));
}
if (foundryPublishDbLiveBtn) {
  foundryPublishDbLiveBtn.addEventListener('click', () => saveFoundryBlueprintToServerDb(true));
}
if (foundryUnpublishDbBtn) {
  foundryUnpublishDbBtn.addEventListener('click', unpublishFoundryBlueprintOnServerDb);
}

initFoundryDropdowns();
updateFoundryDbUiState();
loadShippedLevel3CryptBlueprint();
loadServerWorldBlueprints();

loadCatalog();
</script>
</body>
</html>
