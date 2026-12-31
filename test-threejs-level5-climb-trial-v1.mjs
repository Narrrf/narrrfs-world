import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const trialPath = path.join(__dirname, "public/three.js/levels/level5-climb-trial.js");
const walkPath = path.join(__dirname, "public/three.js/levels/level5-cheese-walk.js");
const mainPath = path.join(__dirname, "public/three.js/main.js");
const fountainPath = path.join(__dirname, "public/three.js/levels/level1-fountain-sanctuary.js");

const trialSrc = fs.readFileSync(trialPath, "utf8");
const walkSrc = fs.readFileSync(walkPath, "utf8");
const mainSrc = fs.readFileSync(mainPath, "utf8");
const modalSrc = fs.readFileSync(path.join(__dirname, "public/three.js/systems/tutorial-lesson-modal.js"), "utf8");

// Dynamically import the real module logic with a minimal stub for bare "three" (browser import-map dep)
const threeStubUrl =
  "data:text/javascript;base64," +
  Buffer.from(
    `export class Group { constructor() { this.children = []; } add(...a) { this.children.push(...a); } }
     export class Mesh { constructor(g, m) { this.geometry = g; this.material = m; this.position = { set(){} }; this.rotation = {}; } }
     export class BoxGeometry {} export class PlaneGeometry {} export class CylinderGeometry {} export class RingGeometry {} export class OctahedronGeometry {}
     export class MeshStandardMaterial {} export class MeshBasicMaterial {} export class CanvasTexture {} export class PointLight { constructor(){ this.position = { set(){} }; } }
     export class Color {} export const DoubleSide = 2;`
  ).toString("base64");

const modalFileUrl = pathToFileURL(path.join(__dirname, "public/three.js/systems/tutorial-lesson-modal.js")).href;
const patchedTrial = trialSrc
  .replace('from "three"', `from "${threeStubUrl}"`)
  .replace(/\.\.\/systems\/tutorial-lesson-modal\.js[^"']*/g, modalFileUrl);
const mod = await import("data:text/javascript;base64," + Buffer.from(patchedTrial).toString("base64"));

const LEVEL_IDS = {
  LEVEL1: "LEVEL1",
  LEVEL2: "LEVEL2",
  LEVEL3: "LEVEL3",
  LEVEL4: "LEVEL4",
  LEVEL5: "LEVEL5",
  LEVEL6: "LEVEL6"
};

// 1. Before mastery: climbing strictly OFF on Levels 1–4, ON on Level 5/6/WORLD_*
mod.resetWallClimbMasteryForTest();
assert.equal(mod.isWallClimbMastered(), false);
assert.equal(mod.isWallClimbAllowedForLevel(LEVEL_IDS.LEVEL1, LEVEL_IDS), false);
assert.equal(mod.isWallClimbAllowedForLevel(LEVEL_IDS.LEVEL2, LEVEL_IDS), false);
assert.equal(mod.isWallClimbAllowedForLevel(LEVEL_IDS.LEVEL3, LEVEL_IDS), false);
assert.equal(mod.isWallClimbAllowedForLevel(LEVEL_IDS.LEVEL4, LEVEL_IDS), false);
assert.equal(mod.isWallClimbAllowedForLevel(LEVEL_IDS.LEVEL5, LEVEL_IDS), true);
assert.equal(mod.isWallClimbAllowedForLevel(LEVEL_IDS.LEVEL6, LEVEL_IDS), true);
assert.equal(mod.isWallClimbAllowedForLevel("WORLD_01", LEVEL_IDS), true);

// 2. After mastery: climbing unlocked everywhere ("from now on")
mod.markWallClimbMastered();
assert.equal(mod.isWallClimbMastered(), true);
for (const id of [...Object.values(LEVEL_IDS), "WORLD_01"]) {
  assert.equal(mod.isWallClimbAllowedForLevel(id, LEVEL_IDS), true, `Expected climb allowed after mastery on ${id}`);
}
mod.resetWallClimbMasteryForTest();

// 3. Parse ALL 32 tower blocks directly from level5-cheese-walk.js and assert climbable centers & faces
const blockMatches = [...walkSrc.matchAll(/\[\s*(-?\d+)\s*,\s*(-?\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\]/g)];
assert.equal(blockMatches.length, 32, `Expected 32 tower blocks in level5-cheese-walk.js, found ${blockMatches.length}`);

for (const m of blockMatches) {
  const x = Number(m[1]);
  const z = Number(m[2]);
  const w = Number(m[3]);
  const d = Number(m[5]);
  assert.equal(mod.isLevel5ClimbableTowerPoint(x, z), true, `Tower center (${x},${z}) must be climbable`);
  // Inner spawn-facing faces
  const sx = x > 0 ? x - w * 0.5 : x + w * 0.5;
  const sz = z > 0 ? z - d * 0.5 : z + d * 0.5;
  assert.equal(mod.isLevel5ClimbableTowerPoint(sx, z), true, `Tower face (${sx},${z}) must be climbable`);
  assert.equal(mod.isLevel5ClimbableTowerPoint(x, sz), true, `Tower face (${x},${sz}) must be climbable`);
}

// Non-climbable exclusions: outer cheese border walls (±135), spawn & glyph ring (r=18), cross-avenue arches
const nonClimbable = [
  [0, 0],
  [18, 0],
  [-18, 0],
  [0, 18],
  [0, -32],
  [0, 32],
  [-32, 0],
  [32, 0],
  [135, 0],
  [-135, 46],
  [46, 135],
  [46, -135],
  [135, 135]
];
for (const [x, z] of nonClimbable) {
  assert.equal(mod.isLevel5ClimbableTowerPoint(x, z), false, `Point (${x},${z}) must NOT be climbable`);
}

// 4. Wiring checks across main.js and level1-fountain-sanctuary.js
assert.ok(mainSrc.includes("level5-climb-trial.js"), "main.js must import level5-climb-trial.js");
assert.ok(mainSrc.includes("isWallClimbAllowedForLevel(currentLevel, LEVEL_IDS)"), "main.js must gate climbing via isWallClimbAllowedForLevel");
assert.ok(mainSrc.includes("isLevel5ClimbableTowerPoint("), "main.js must gate Level 5 walls via isLevel5ClimbableTowerPoint");
assert.ok(mainSrc.includes("tryMantleClimbLedge("), "main.js must call tryMantleClimbLedge on top-out");
assert.ok(mainSrc.includes("updateLevel5ClimbTrial("), "main.js must update Level 5 climb trial in loop");
assert.ok(mainSrc.includes("tryInteractLevel5ClimbTrial("), "main.js must wire KeyE for Level 5 climb trial");
assert.ok(mainSrc.includes("getLevel5ClimbTrialPrompt("), "main.js must wire prompt for Level 5 climb trial");
assert.ok(mainSrc.includes("!window.narrrfsTutorialModalOpen"), "main.js must guard pointer lock/pause with narrrfsTutorialModalOpen");
assert.ok(modalSrc.includes("window.narrrfsTutorialModalOpen"), "tutorial-lesson-modal.js must set narrrfsTutorialModalOpen");

console.log("PASS: Level 5 Wall-Climb progression gate, 32-tower climb bounds, non-climbable exclusions, ledge-mantle, and tutorial modal wiring verified");
