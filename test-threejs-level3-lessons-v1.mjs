import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import {
  createTutorialLessonController,
  hasShownTutorialLesson,
  markTutorialLessonShown,
  resetTutorialLessonsForTest
} from "./public/three.js/systems/tutorial-lesson-modal.js";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const modalFileUrl = pathToFileURL(path.join(__dirname, "public/three.js/systems/tutorial-lesson-modal.js")).href;
const threeStubUrl =
  "data:text/javascript;base64," +
  Buffer.from(
    `export class Group { constructor() { this.children = []; } add(...a) { this.children.push(...a); } }
     export class Mesh { constructor(g, m) { this.geometry = g; this.material = m; this.position = { set(){} }; this.rotation = {}; } }
     export class CylinderGeometry {} export class RingGeometry {} export class OctahedronGeometry {}
     export class MeshStandardMaterial {} export class MeshBasicMaterial {} export class PointLight { constructor(){ this.position = { set(){} }; } }
     export class Color {} export const DoubleSide = 2;`
  ).toString("base64");

// 1. Verify shared tutorial-lesson-modal one-time tracking
resetTutorialLessonsForTest();
assert.equal(hasShownTutorialLesson("lesson_a"), false);
markTutorialLessonShown("lesson_a");
assert.equal(hasShownTutorialLesson("lesson_a"), true);
const ctrl = createTutorialLessonController({ id: "testOverlay" });
assert.equal(typeof ctrl.open, "function");
assert.equal(typeof ctrl.close, "function");
assert.equal(ctrl.isOpen(), false);
resetTutorialLessonsForTest();

// 2. Verify all 3 lesson modules use the shared tutorial-lesson-modal.js template
for (const rel of [
  "public/three.js/levels/level1-fountain-sanctuary.js",
  "public/three.js/levels/level3-lessons.js",
  "public/three.js/levels/level5-climb-trial.js"
]) {
  const src = fs.readFileSync(path.join(__dirname, rel), "utf8");
  assert.ok(src.includes("tutorial-lesson-modal.js"), `${rel} must use shared tutorial-lesson-modal.js`);
  assert.ok(src.includes("createTutorialLessonController("), `${rel} must call createTutorialLessonController()`);
}

// 3. Verify Level 3 lesson content & wiring
const l3Src = fs.readFileSync(path.join(__dirname, "public/three.js/levels/level3-lessons.js"), "utf8");
const l4Src = fs.readFileSync(path.join(__dirname, "public/three.js/levels/level4-lessons.js"), "utf8");
assert.ok(l3Src.includes("LEVEL3_ITEM_EQUIP_STEPS"), "level3-lessons.js must define item equip lesson steps");
assert.ok(l3Src.includes("LEVEL3_SPELL_COMBAT_STEPS"), "level3-lessons.js must define spell combat/pacify lesson steps");
assert.ok(l3Src.includes("Can Harm — Not Must"), "level3-lessons.js must explain spells can harm (not must)");
assert.ok(l4Src.includes("LEVEL4_WEAPON_SLOTS_STEPS"), "level4-lessons.js must define Level 4 weapon slots lesson steps");
assert.ok(l4Src.includes("tutorial-lesson-modal.js"), "level4-lessons.js must use shared tutorial-lesson-modal.js");

const bpSrc = fs.readFileSync(path.join(__dirname, "public/three.js/systems/blueprint-world-loader.js"), "utf8");
assert.ok(bpSrc.includes("onGateUnlocked"), "blueprint-world-loader.js must emit onGateUnlocked");

const mainSrc = fs.readFileSync(path.join(__dirname, "public/three.js/main.js"), "utf8");
assert.ok(mainSrc.includes("level3-lessons.js"), "main.js must import level3-lessons.js");
assert.ok(mainSrc.includes("level4-lessons.js"), "main.js must import level4-lessons.js");
assert.ok(mainSrc.includes("triggerLevel3ItemEquipLesson("), "main.js must trigger Level 3 item lesson on gate unlock");
assert.ok(mainSrc.includes("triggerLevel4WeaponLesson("), "main.js must trigger Level 4 weapon lesson on Arena unlock");
assert.ok(mainSrc.includes("getWeaponSlotAccess("), "main.js must enforce #70/#69 ownership on weapon slots");
assert.ok(mainSrc.includes("updateLevel3Lessons("), "main.js must update Level 3 South Spell Tome");
assert.ok(mainSrc.includes("tryInteractLevel3Lessons("), "main.js must wire KeyE for Level 3 South Spell Tome");
assert.ok(mainSrc.includes("getLevel3LessonsPrompt("), "main.js must wire prompt for Level 3 South Spell Tome");

const wsSrc = fs.readFileSync(path.join(__dirname, "public/three.js/weapon-system.js"), "utf8");
assert.ok(wsSrc.includes("canAccessWeaponSlot"), "weapon-system.js must enforce canAccessWeaponSlot");
assert.equal(wsSrc.includes("getLevel3RiddleState"), false, "weapon-system.js must NOT enable weapons in Level 3");

// 4. Test real getWeaponSlotAccess & getFirstUnlockedWeaponSlot logic from level4-lessons.js
const patchedL4 = l4Src
  .replace(/\.\.\/systems\/tutorial-lesson-modal\.js[^"']*/g, modalFileUrl);
const l4Mod = await import("data:text/javascript;base64," + Buffer.from(patchedL4).toString("base64"));

assert.equal(l4Mod.getWeaponSlotAccess(1, []).allowed, false);
assert.equal(l4Mod.getWeaponSlotAccess(2, []).allowed, false);
assert.equal(l4Mod.getFirstUnlockedWeaponSlot([]), null);

const only70 = [{ catalogId: 70, traitValue: "Gun Standard" }];
assert.equal(l4Mod.getWeaponSlotAccess(1, only70).allowed, true);
assert.equal(l4Mod.getWeaponSlotAccess(2, only70).allowed, false);
assert.equal(l4Mod.getFirstUnlockedWeaponSlot(only70), 1);

const only69 = [{ catalog_id: 69, trait_value: "Gun Special" }];
assert.equal(l4Mod.getWeaponSlotAccess(1, only69).allowed, false);
assert.equal(l4Mod.getWeaponSlotAccess(2, only69).allowed, true);
assert.equal(l4Mod.getFirstUnlockedWeaponSlot(only69), 2);

const bothByName = [{ traitValue: "Gun Standard" }, { traitValue: "Gun Special" }];
assert.equal(l4Mod.getWeaponSlotAccess(1, bothByName).allowed, true);
assert.equal(l4Mod.getWeaponSlotAccess(2, bothByName).allowed, true);
assert.equal(l4Mod.getFirstUnlockedWeaponSlot(bothByName), 1);

console.log("PASS: Shared tutorial-lesson-modal template, Level 3 Item/Spell lessons, Level 4 Weapon lesson, and #70/#69 slot ownership gates verified");
