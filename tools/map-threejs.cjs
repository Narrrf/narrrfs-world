#!/usr/bin/env node
/**
 * Narrrfs World 3D Codebase Fast Indexer (DEVS FOR DECADES)
 *
 * Purpose:
 * Gives #19 (3D Development Leader), #20-#27 specialists, and Gemini instant
 * [StartLine..EndLine] coordinates inside public/three.js/main.js (~47.5k lines, 2.1 MB)
 * and sibling 3D modules in <0.1s, avoiding 20k-50k token exploratory file scans.
 *
 * Read-only developer CLI utility. Zero runtime, network, API, or DB access.
 *
 * Usage:
 *   node tools/map-threejs.cjs                 # Module ownership + main.js section slices
 *   node tools/map-threejs.cjs levels          # Level 1-6 builders, riddles, and boss arenas
 *   node tools/map-threejs.cjs symbols <query> # Filter functions/classes across public/three.js/*.js
 *   node tools/map-threejs.cjs imports         # ES module import graph across public/three.js/*.js
 */
'use strict';

const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const THREE_DIR = path.join(ROOT, 'public', 'three.js');

const OWNER_MAP = {
  '3d-riddle-game.html': '#19 Leader (Bootstrap HTML)',
  'config-system.js': '#19 Leader (Config)',
  'main.js': '#19 Single-Commander (Serialized / Extract to levels/* & systems/*)',
  'sky-system.js': '#20 Worlds, Sky & Shaders',
  'grass-system.js': '#20 Worlds, Grass & Shaders',
  'player-controls.js': '#21 Controls, Camera & Input',
  'gui-system.js': '#21 HUD, Menus & Character UI (#23/#26 read-bridge)',
  'mobile-optimizer.js': '#21 Mobile Controls & Touch',
  'vr-input-provider.js': '#21 VR Input',
  'vr-ui-raycaster.js': '#21 VR Raycaster UI',
  'player-model.js': '#24 Player Rig & Animations',
  'weapon-system.js': '#24 Combat & Weapons',
  'phoenix2.js': '#24 Level 6 Phoenix Boss AI',
  'alien-spider.js': '#24 Level 6 Alien Spider Boss & Minions',
  'audio-system.js': '#25 Audio & SFX',
  'trophy-shelf.js': '#25 Trophy Shelf & Cosmetic Loadout',
  'chest-system.js': '#27 Chests, Riddles & Triggers (Lane B for server rewards)',
};

function readLines(filePath) {
  return fs.readFileSync(filePath, 'utf8').split(/\r?\n/);
}

function listJsModules() {
  if (!fs.existsSync(THREE_DIR)) {
    console.error('ERROR: public/three.js directory not found at ' + THREE_DIR);
    process.exit(1);
  }
  return fs
    .readdirSync(THREE_DIR)
    .filter((f) => f.endsWith('.js') || f.endsWith('.html'))
    .sort();
}

function extractMainSections(lines) {
  const sections = [];
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];
    if (/^\s*\/\/\s*={12,}/.test(line)) {
      const titleCandidates = [];
      for (let j = i + 1; j <= Math.min(i + 4, lines.length - 1); j++) {
        const t = lines[j].trim();
        if (/^\/\/\s*={12,}/.test(t)) break;
        if (t.startsWith('//')) {
          const cleaned = t.replace(/^\/\/+\s*/, '').trim();
          if (cleaned) titleCandidates.push(cleaned);
        }
      }
      if (titleCandidates.length > 0) {
        sections.push({ line: i + 1, title: titleCandidates[0] });
        i += 2;
      }
    }
  }
  return sections.map((sec, idx) => ({
    startLine: sec.line,
    endLine: idx + 1 < sections.length ? sections[idx + 1].line - 1 : lines.length,
    title: sec.title,
  }));
}

function printOverview() {
  const files = listJsModules();
  console.log('=== NARRRFS 3D MODULE OWNERSHIP & SIZE MAP (public/three.js/) ===');
  for (const file of files) {
    const full = path.join(THREE_DIR, file);
    const stat = fs.statSync(full);
    if (!stat.isFile()) continue;
    const lineCount = readLines(full).length;
    const kb = (stat.size / 1024).toFixed(1);
    const owner = OWNER_MAP[file] || '#19 Leader';
    console.log(
      `  ${file.padEnd(24)} | ${String(lineCount).padStart(6)} lines | ${String(kb).padStart(7)} KB | ${owner}`
    );
  }

  const mainPath = path.join(THREE_DIR, 'main.js');
  if (fs.existsSync(mainPath)) {
    const mainLines = readLines(mainPath);
    const sections = extractMainSections(mainLines);
    console.log(`\n=== main.js MAJOR SECTION SLICES (${sections.length} sections, ${mainLines.length} lines) ===`);
    for (const s of sections) {
      console.log(`  L${String(s.startLine).padStart(5)}-L${String(s.endLine).padStart(5)} : ${s.title}`);
    }
  }
}

function printLevels() {
  const mainPath = path.join(THREE_DIR, 'main.js');
  const lines = readLines(mainPath);
  console.log('=== main.js LEVEL 1-6 BUILDERS, RIDDLES & BOSS LANDMARKS ===');
  const re = /^\s*(async\s+function|function)\s+([A-Za-z0-9_]*(?:[Ll]evel[1-6]|[Bb]oss|[Pp]hoenix|[Ss]pider|[Rr]iddle|[Cc]hest|[Pp]ortal|[Gg]lyph|[Bb]lock|[Ss]leeve|[Ww]arp)[A-Za-z0-9_]*)\s*\(/;
  for (let i = 0; i < lines.length; i++) {
    const m = lines[i].match(re);
    if (m) {
      console.log(`  main.js:${String(i + 1).padStart(5)} | ${m[1]} ${m[2]}()`);
    }
  }
}

function printSymbols(query) {
  const needle = String(query || '').toLowerCase();
  const files = listJsModules().filter((f) => f.endsWith('.js'));
  const re = /^\s*(?:export\s+)?(?:default\s+)?(async\s+function|function|class)\s+([A-Za-z0-9_]+)/;
  let matches = 0;
  console.log(`=== 3D SYMBOLS${needle ? ` MATCHING "${query}"` : ''} ===`);
  for (const file of files) {
    const lines = readLines(path.join(THREE_DIR, file));
    for (let i = 0; i < lines.length; i++) {
      const m = lines[i].match(re);
      if (!m) continue;
      const sym = m[2];
      if (needle && !sym.toLowerCase().includes(needle) && !file.toLowerCase().includes(needle)) continue;
      console.log(`  ${file}:${i + 1} -> ${m[1]} ${sym}`);
      matches++;
    }
  }
  console.log(`Total matched symbols: ${matches}`);
}

function printImports() {
  const files = listJsModules().filter((f) => f.endsWith('.js'));
  console.log('=== 3D ES MODULE IMPORT GRAPH ===');
  for (const file of files) {
    const lines = readLines(path.join(THREE_DIR, file));
    const imps = [];
    for (let i = 0; i < Math.min(lines.length, 400); i++) {
      const m = lines[i].match(/^\s*import\s+.*from\s+["']([^"']+)["']/);
      if (m) imps.push(m[1].split('?')[0]);
    }
    console.log(`  ${file} -> ${imps.length ? imps.join(', ') : '(no top-level static imports)'}`);
  }
}

const mode = (process.argv[2] || 'overview').toLowerCase();
if (mode === 'levels') {
  printLevels();
} else if (mode === 'symbols' || mode === 'symbol') {
  printSymbols(process.argv.slice(3).join(' '));
} else if (mode === 'imports') {
  printImports();
} else {
  printOverview();
}
