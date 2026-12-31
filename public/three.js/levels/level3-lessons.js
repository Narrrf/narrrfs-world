import * as THREE from "three";
import {
  createTutorialLessonController,
  hasShownTutorialLesson,
  markTutorialLessonShown
} from "../systems/tutorial-lesson-modal.js?v=2026-12-30-lessons-v1";

/**
 * Level 3 — Two Canonical Game-Engine Lessons:
 * 1. Item Equip & [E] Sub-Room Lesson (triggers automatically when the player
 *    first uses an item/key to unseal a Level 3 Sub-Room gate).
 * 2. Arcane Spell & Tactical Pacify Lesson (on the South side of Level 3,
 *    opposite the North Sub-Room Arch, teaching that equipped Spells CAN harm
 *    opponents when used with [E], though fighting is optional because solving
 *    3D Glyph Riddles pacifies guardians).
 */

export const LEVEL3_ITEM_LESSON_KEY = "level3_item_equip_subroom_v1";
export const LEVEL3_SPELL_LESSON_KEY = "level3_spell_combat_pacify_v1";

const SPELL_TOME_OFFSET = { dx: 0, dz: 66 }; // South wall side, opposite North Crypt Arch (dz = -78.2)
const SPELL_TOME_INTERACT_RADIUS = 7.5;

export const LEVEL3_ITEM_EQUIP_STEPS = [
  {
    badge: "🧬 LEVEL 3 · GENETIC ITEMS & [E]",
    title: "Equip Items & Interact with [E]",
    body: "You unsealed your first Secret Sub-Room! Press [I] anytime to open your Genetic Bag and equip Items, Relics, or Spells. Press [E] near Guardians, Ancient Gates, and 3D Glyphs to interact and unlock hidden paths."
  },
  {
    badge: "✨ RELIC RESONANCE INSIDE SUB-ROOMS",
    title: "Equipped Items Guide Your Way",
    body: "With a Genetic Relic equipped in your [I] Bag, the next required 3D Glyph inside a Sub-Room pulses cyan! Walk into the glowing North Wall Arch to enter the Ancient ABC Glyph Crypt."
  }
];

export const LEVEL3_SPELL_COMBAT_STEPS = [
  {
    badge: "🔮 LEVEL 3 · SPELLS & RELICS",
    title: "Equipped Spells Can Harm — Not Must!",
    body: "When Spells or Genetic Relics are equipped in your [I] Bag, pressing [E] near enemies unleashes a Cheese Pulse Strike that harms opponents. You CAN fight enemies with [E] or Jump-Stomps — or choose not to!"
  },
  {
    badge: "🕊️ TACTICAL CHOICE",
    title: "Solve Riddles to Pacify Guardians",
    body: "Fighting is optional: if you prefer stealth and speed, solving a room's 3D Glyph Riddle immediately pacifies all remaining guardians without needing to defeat them."
  }
];

const itemLessonModal = createTutorialLessonController({
  id: "level3ItemEquipLessonOverlay",
  doneLabel: "✅ Got It — Ready to Explore!"
});

const spellLessonModal = createTutorialLessonController({
  id: "level3SpellCombatLessonOverlay",
  doneLabel: "✅ Got It — Spell Rules Learned!"
});

const state = {
  built: false,
  origin: { x: 0, y: 0, z: 800 },
  tomeWorld: { x: 0, y: 0, z: 866 },
  tomeGroup: null,
  crystalMesh: null,
  geometries: [],
  materials: [],
  time: 0
};

function trackGeo(g) {
  state.geometries.push(g);
  return g;
}

function trackMat(m) {
  state.materials.push(m);
  return m;
}

function playSound(audioSystem, name) {
  try {
    if (audioSystem && typeof audioSystem.playSound === "function") {
      audioSystem.playSound(name);
    }
  } catch {
    // Non-critical
  }
}

export function isAnyLevel3LessonOpen() {
  return itemLessonModal.isOpen() || spellLessonModal.isOpen();
}

export function triggerLevel3ItemEquipLesson({ onClose = null, force = false } = {}) {
  if (!force && hasShownTutorialLesson(LEVEL3_ITEM_LESSON_KEY)) {
    return false;
  }
  markTutorialLessonShown(LEVEL3_ITEM_LESSON_KEY);
  itemLessonModal.open(LEVEL3_ITEM_EQUIP_STEPS, { onClose });
  return true;
}

export function openLevel3SpellCombatLesson({ onClose = null, audioSystem = null } = {}) {
  markTutorialLessonShown(LEVEL3_SPELL_LESSON_KEY);
  playSound(audioSystem, "unlock");
  spellLessonModal.open(LEVEL3_SPELL_COMBAT_STEPS, { onClose });
  return true;
}

function buildSouthSpellTome(level3Group, origin) {
  if (!level3Group || state.built) return;
  const ox = Number(origin?.x || 0);
  const oy = Number(origin?.y || 0);
  const oz = Number(origin?.z || 800);
  state.origin = { x: ox, y: oy, z: oz };

  const tx = ox + SPELL_TOME_OFFSET.dx;
  const tz = oz + SPELL_TOME_OFFSET.dz;
  state.tomeWorld = { x: tx, y: oy, z: tz };

  const grp = new THREE.Group();
  grp.name = "Level3_SouthSpellTomeGroup";

  const pedestal = new THREE.Mesh(
    trackGeo(new THREE.CylinderGeometry(1.5, 1.9, 1.2, 8)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.72, metalness: 0.25 }))
  );
  pedestal.position.set(tx, oy + 0.6, tz);
  grp.add(pedestal);

  const ring = new THREE.Mesh(
    trackGeo(new THREE.RingGeometry(1.85, 2.35, 24)),
    trackMat(new THREE.MeshBasicMaterial({ color: 0x38bdf8, side: THREE.DoubleSide, transparent: true, opacity: 0.82 }))
  );
  ring.rotation.x = -Math.PI / 2;
  ring.position.set(tx, oy + 0.06, tz);
  grp.add(ring);

  const crystal = new THREE.Mesh(
    trackGeo(new THREE.OctahedronGeometry(0.95, 0)),
    trackMat(
      new THREE.MeshStandardMaterial({
        color: 0x38bdf8,
        emissive: new THREE.Color(0x6366f1),
        emissiveIntensity: 1.5,
        roughness: 0.2,
        metalness: 0.35
      })
    )
  );
  crystal.position.set(tx, oy + 2.35, tz);
  grp.add(crystal);
  state.crystalMesh = crystal;

  const light = new THREE.PointLight(0x38bdf8, 2.4, 24);
  light.position.set(tx, oy + 3.0, tz);
  grp.add(light);

  level3Group.add(grp);
  state.tomeGroup = grp;
  state.built = true;
}

export function updateLevel3Lessons({
  delta = 0.016,
  currentLevel,
  level3LevelId,
  level3Group,
  level3Built,
  origin,
  inSubRoom = false,
  isWarping = false
}) {
  if (currentLevel !== level3LevelId || isWarping) {
    if (itemLessonModal.isOpen()) itemLessonModal.close();
    if (spellLessonModal.isOpen()) spellLessonModal.close();
    return;
  }
  if (level3Built && level3Group && !state.built) {
    buildSouthSpellTome(level3Group, origin);
  }
  if (!state.built || inSubRoom) return;

  state.time += Math.min(Number(delta) || 0.016, 0.1);
  if (state.crystalMesh) {
    state.crystalMesh.rotation.y += (Number(delta) || 0.016) * 1.6;
    state.crystalMesh.position.y = state.tomeWorld.y + 2.35 + Math.sin(state.time * 2.5) * 0.18;
  }
}

export function getLevel3LessonsPrompt({ currentLevel, level3LevelId, playerPos, inSubRoom = false }) {
  if (currentLevel !== level3LevelId || !state.built || inSubRoom || !playerPos || isAnyLevel3LessonOpen()) {
    return null;
  }
  const dist = Math.hypot(playerPos.x - state.tomeWorld.x, playerPos.z - state.tomeWorld.z);
  if (dist <= SPELL_TOME_INTERACT_RADIUS) {
    return "🔮 Press [E] Inspect Arcane Spell Tome — Spells & Optional Combat Lesson";
  }
  return null;
}

export function tryInteractLevel3Lessons({
  currentLevel,
  level3LevelId,
  playerPos,
  inSubRoom = false,
  audioSystem = null,
  onRequestRelock = null
}) {
  if (currentLevel !== level3LevelId || !state.built || inSubRoom || !playerPos) {
    return false;
  }
  const dist = Math.hypot(playerPos.x - state.tomeWorld.x, playerPos.z - state.tomeWorld.z);
  if (dist <= SPELL_TOME_INTERACT_RADIUS) {
    openLevel3SpellCombatLesson({ onClose: onRequestRelock, audioSystem });
    return true;
  }
  return false;
}

export function disposeLevel3Lessons() {
  itemLessonModal.dispose();
  spellLessonModal.dispose();
  if (state.tomeGroup && state.tomeGroup.parent) {
    state.tomeGroup.parent.remove(state.tomeGroup);
  }
  for (const g of state.geometries) g?.dispose?.();
  for (const m of state.materials) m?.dispose?.();
  state.geometries = [];
  state.materials = [];
  state.crystalMesh = null;
  state.tomeGroup = null;
  state.built = false;
}
