import {
  createTutorialLessonController,
  hasShownTutorialLesson,
  markTutorialLessonShown
} from "../systems/tutorial-lesson-modal.js?v=2026-12-30-lessons-v1";

/**
 * Level 4 ("The Arena") — Weapon Slots 1–9 Lesson, #70/#69 Ownership Gates,
 * and Standard/Alien Monster Bestiary + 4-Plate Hunt Tutorial.
 */

export const LEVEL4_WEAPON_LESSON_KEY = "level4_weapon_slots_unlocked_v1";
export const LEVEL4_BESTIARY_LESSON_KEY = "level4_standard_alien_bestiary_plates_v1";

export const WEAPON_SLOT_GENETIC_REQUIREMENTS = Object.freeze({
  1: Object.freeze({ catalogId: 70, label: "#70 · Gun Standard", matchText: "gun standard" }),
  2: Object.freeze({ catalogId: 69, label: "#69 · Gun Special", matchText: "gun special" })
});

export const LEVEL4_WEAPON_SLOTS_STEPS = [
  {
    badge: "🔫 LEVEL 4 · WEAPON SLOTS 1–9",
    title: "Weapons Are Separate From Equipped Items",
    body: "Weapons are now enabled in the Arena! Weapon Slots live on number keys [1]–[9] — completely separate from your 2 Equipped Genetic Item slots in the [I] Bag. You can equip 2 Genetic Items AND switch Weapons on [1]–[9] at the same time!"
  },
  {
    badge: "🧬 GUN OWNERSHIP UNLOCKS",
    title: "Slot 1 (#70) & Slot 2 (#69)",
    body: "Weapon Slot [1] opens when you own Genetic Item #70 · Gun Standard. Weapon Slot [2] opens when you own Genetic Item #69 · Gun Special. Aim in First-Person and Left-Click to fire!"
  }
];

export const LEVEL4_BESTIARY_PLATES_STEPS = [
  {
    badge: "👾 LEVEL 4 · STANDARD & ALIEN MONSTER BESTIARY",
    title: "Meet Narrrfs World's Core Arena Enemies",
    body: "Up to Level 4 life was peaceful — now real combat begins! Meet the 3 standard & alien families you will face across Narrrfs World: 🛸 Alien Sentinels & Heavy Bipeds (Alien Sentinel, Cryo Demon, Xeno-Dino, Shadow Ninja, Skull Ravager, Xeno Behemoth) that rush and lunge with an amber melee flash; 🧪 Alien Mutoid Blobs & Mind-Casters (Alien Blob, Blob Wizard, Spiky Mutoid, Evolved Spore) that juke shots and fire plasma bolts; and 🐉 Void & Evolved Flyers (Squidle, Hywirl, Ghost Wraith, Armabee, Alpaking & Dragon Evolved) that dive-bomb from above!"
  },
  {
    badge: "🧭 4-PLATE ARENA HUNT · 2 WAVES PER PLATE",
    title: "Jump, Explore & Trigger All 4 Plates",
    body: "Instead of standing in one spot, explore the 160×160 Arena! Follow the Golden Sky Beacon, jump up the stepped terraces and parkour blocks, and step onto Plates 1 → 4. Each Plate unleashes 2 escalating waves (3 enemies per wave = 8 waves / 24 total monsters) before unlocking the Level 4 Exit Portal."
  },
  {
    badge: "🧠 ADAPTIVE SMART AI & SURVIVAL",
    title: "Rising AI Skill, Cover Pillars & Heart Pickups",
    body: "Every Plate raises enemy AI Skill (Tier 1 Scout → Tier 4 Apex Commander). Enemies dodge when your crosshair locks onto them, climb terraces after you, flank from fresh angles, and lead their shots! Hide behind the 4 Stone Cover Pillars to block incoming bolts while cooling Weapon Heat, and grab the ❤️ +45 HP Recovery Heart spawned after clearing Plates 1, 2, and 3."
  }
];

const weaponLessonModal = createTutorialLessonController({
  id: "level4WeaponSlotsLessonOverlay",
  doneLabel: "✅ Got It — Weapons Ready!"
});

const bestiaryLessonModal = createTutorialLessonController({
  id: "level4BestiaryPlatesLessonOverlay",
  doneLabel: "⚔️ Got It — Hunt Plate 1!"
});

export function hasGeneticItemOwnership(inventoryItems = [], { catalogId, matchText } = {}) {
  if (!Array.isArray(inventoryItems) || inventoryItems.length === 0) return false;
  const targetId = Number(catalogId || 0);
  const needle = String(matchText || "").trim().toLowerCase();
  return inventoryItems.some((item) => {
    const cid = Number(item?.catalogId ?? item?.catalog_id ?? 0);
    if (targetId > 0 && cid === targetId) return true;
    const tv = String(item?.traitValue ?? item?.trait_value ?? "").toLowerCase();
    return Boolean(needle && tv.includes(needle));
  });
}

export function getWeaponSlotAccess(slotNumber, inventoryItems = []) {
  const slot = Number(slotNumber);
  const req = WEAPON_SLOT_GENETIC_REQUIREMENTS[slot];
  if (!req) {
    return { allowed: true, requiredLabel: null };
  }
  return {
    allowed: hasGeneticItemOwnership(inventoryItems, req),
    requiredLabel: req.label
  };
}

export function getFirstUnlockedWeaponSlot(inventoryItems = []) {
  if (getWeaponSlotAccess(1, inventoryItems).allowed) return 1;
  if (getWeaponSlotAccess(2, inventoryItems).allowed) return 2;
  return null;
}

export function triggerLevel4WeaponLesson({ onClose = null, force = false } = {}) {
  if (!force && hasShownTutorialLesson(LEVEL4_WEAPON_LESSON_KEY)) {
    return false;
  }
  markTutorialLessonShown(LEVEL4_WEAPON_LESSON_KEY);
  weaponLessonModal.open(LEVEL4_WEAPON_SLOTS_STEPS, { onClose });
  return true;
}

export function triggerLevel4BestiaryLesson({ onClose = null, force = false } = {}) {
  if (!force && hasShownTutorialLesson(LEVEL4_BESTIARY_LESSON_KEY)) {
    return false;
  }
  markTutorialLessonShown(LEVEL4_BESTIARY_LESSON_KEY);
  bestiaryLessonModal.open(LEVEL4_BESTIARY_PLATES_STEPS, { onClose });
  return true;
}

export function closeLevel4Lessons() {
  if (weaponLessonModal.isOpen()) {
    weaponLessonModal.close();
  }
  if (bestiaryLessonModal.isOpen()) {
    bestiaryLessonModal.close();
  }
}

export function disposeLevel4Lessons() {
  weaponLessonModal.dispose();
  bestiaryLessonModal.dispose();
}
