import * as THREE from "three";

/**
 * Level 4 Corner Boss 4 ("Cheese King" at -70, 0, 930) — Mushroom Spell Rainbow Trip.
 * Side Mission: LEVEL4_MUSHROOM_SPELL_TRIP_01 (Lane A — Client Session Prototype).
 * - Requires "Mushroom Spell" equipped (any level) -> Inspect -> 2-Step Confirm -> Cast!
 * - Boss jumps wildly and cycles rainbow emissive colors for 6 seconds with funny trip dialog,
 *   then calms down and unlocks +10,000 dSPOINC Client Preview.
 */

const TRIP_DURATION_SECONDS = 6.0;
const TRIP_REWARD_DSPOINC = 10000;
const BOSS_INTERACT_RADIUS = 15.0;
const BOSS4_OFFSET = { dx: -70, dz: -70 };

const _rainbowColor = new THREE.Color();

let tripState = {
  active: false,
  completed: false,
  pendingConfirm: false,
  elapsed: 0,
  spookShown: false,
  originalMaterials: [],
  basePositionY: null,
  bossModel: null
};

export function resetLevel4MushroomTrip() {
  restoreBoss4Materials(tripState.bossModel);
  tripState.bossModel = null;
  tripState.active = false;
  tripState.completed = false;
  tripState.pendingConfirm = false;
  tripState.elapsed = 0;
  tripState.spookShown = false;
  tripState.originalMaterials = [];
  tripState.basePositionY = null;
}

function isNearBoss4(currentLevel, level4LevelId, playerPos, origin) {
  if (currentLevel !== level4LevelId || !playerPos) return false;
  const ox = origin?.x ?? 0;
  const oz = origin?.z ?? 1000;
  const dx = playerPos.x - (ox + BOSS4_OFFSET.dx);
  const dz = playerPos.z - (oz + BOSS4_OFFSET.dz);
  return dx * dx + dz * dz <= BOSS_INTERACT_RADIUS * BOSS_INTERACT_RADIUS;
}

function isMushroomSpell(entry) {
  const label = `${entry?.traitValue || ""} ${entry?.traitType || ""}`.toLowerCase();
  return label.includes("mushroom spell");
}

function findMushroomSpell(profile) {
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];
  const inventory = Array.isArray(profile?.inventory) ? profile.inventory : [];

  let equippedMatch = null;
  for (const item of equipped) {
    if (isMushroomSpell(item)) {
      equippedMatch = {
        name: item.traitValue || "Mushroom Spell",
        level: Math.max(1, Number(item.currentLevel || 1))
      };
      break;
    }
  }

  let bagMatch = null;
  for (const item of inventory) {
    if (isMushroomSpell(item)) {
      bagMatch = {
        name: item.traitValue || "Mushroom Spell",
        level: Math.max(1, Number(item.currentLevel || 1))
      };
      break;
    }
  }

  return { equippedMatch, bagMatch };
}

function showTripToast(guiSystem, message, id, duration = 7000) {
  const toastFn =
    (guiSystem && typeof guiSystem.showRiddleToast === "function"
      ? guiSystem.showRiddleToast.bind(guiSystem)
      : null) ||
    (typeof window !== "undefined" && typeof window.showRiddleToast === "function"
      ? window.showRiddleToast
      : null);

  if (toastFn) {
    toastFn(message, { id, duration });
  } else if (guiSystem && typeof guiSystem.showToast === "function") {
    guiSystem.showToast(message, duration);
  }
}

function captureBoss4Materials(bossModel) {
  tripState.originalMaterials = [];
  if (!bossModel) return;
  bossModel.traverse((child) => {
    if (!child.isMesh || !child.material) return;
    const mats = Array.isArray(child.material) ? child.material : [child.material];
    for (const mat of mats) {
      if (!mat) continue;
      tripState.originalMaterials.push({
        mat,
        emissive: mat.emissive ? mat.emissive.clone() : null,
        emissiveIntensity: mat.emissiveIntensity ?? 0
      });
    }
  });
}

function restoreBoss4Materials(bossModel) {
  for (const saved of tripState.originalMaterials) {
    if (saved.mat.emissive && saved.emissive) {
      saved.mat.emissive.copy(saved.emissive);
    }
    saved.mat.emissiveIntensity = saved.emissiveIntensity;
  }
  if (bossModel && tripState.basePositionY !== null) {
    bossModel.position.y = tripState.basePositionY;
    bossModel.rotation.y = 0;
  }
  tripState.originalMaterials = [];
  tripState.basePositionY = null;
}

export function getLevel4MushroomTripPrompt({ currentLevel, level4LevelId, playerPos, origin, inSubRoom }) {
  if (inSubRoom || !isNearBoss4(currentLevel, level4LevelId, playerPos, origin)) {
    return null;
  }
  if (tripState.active) {
    return "🌈 Cheese King is tripping on your Mushroom Spell!";
  }
  return tripState.completed
    ? "Press [E] to Speak with Cheese King"
    : "Press [E] to Cast / Inspect Cheese King";
}

export function tryInteractLevel4MushroomTrip({
  currentLevel,
  level4LevelId,
  playerPos,
  origin,
  inSubRoom,
  boss4Model,
  genesisRuntimeSession,
  guiSystem,
  audioSystem
}) {
  if (inSubRoom || !isNearBoss4(currentLevel, level4LevelId, playerPos, origin)) {
    tripState.pendingConfirm = false;
    return false;
  }

  if (tripState.active) {
    showTripToast(
      guiSystem,
      "🍄 Cheese King: \"WHOAAA! DON'T TOUCH ME, EVERYTHING IS MADE OF RAINBOW SWISS CHEESE!!\"",
      "level4_mushroom_trip_busy",
      4000
    );
    return true;
  }

  if (tripState.completed) {
    showTripToast(
      guiSystem,
      "👑 Cheese King: \"My head is still spinning from that Mushroom Spell! You already got my +10,000 dSPOINC Preview!\"",
      "level4_mushroom_trip_done",
      5500
    );
    return true;
  }

  const profile = genesisRuntimeSession?.active ? genesisRuntimeSession.profile : null;
  const { equippedMatch, bagMatch } = findMushroomSpell(profile);

  if (!equippedMatch) {
    tripState.pendingConfirm = false;
    const bagTip = bagMatch
      ? ` (I sense '${bagMatch.name}' Lv ${bagMatch.level} in your [I] Bag — press [I] to equip it!)`
      : "";
    showTripToast(
      guiSystem,
      `🍄 Cheese King: "Want to see what a real Spell Weapon feels like? Equip 'Mushroom Spell' (any level!) in your [I] Bag and press [E] on me!${bagTip}"`,
      "level4_mushroom_trip_hint",
      8000
    );
    return true;
  }

  if (!tripState.pendingConfirm) {
    tripState.pendingConfirm = true;
    showTripToast(
      guiSystem,
      `🍄 Cheese King: "Ooh, you've got '${equippedMatch.name}' (Lv ${equippedMatch.level}) ready! Press [E] again to blast me with it!"`,
      "level4_mushroom_trip_confirm",
      7000
    );
    return true;
  }

  tripState.pendingConfirm = false;
  tripState.active = true;
  tripState.elapsed = 0;
  tripState.spookShown = false;
  tripState.bossModel = boss4Model || null;
  tripState.basePositionY = boss4Model ? boss4Model.position.y : null;
  captureBoss4Materials(boss4Model);

  if (audioSystem && typeof audioSystem.playPortalSound === "function") {
    try {
      audioSystem.playPortalSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }

  showTripToast(
    guiSystem,
    "🌈 Cheese King: \"MUSHROOM SPELL HIT?! W-WHAT ARE THOSE COLORS?! BOING BOING BOING!! 🍄✨\"",
    "level4_mushroom_trip_start",
    4500
  );
  return true;
}

export function updateLevel4MushroomTrip({ delta, currentLevel, level4LevelId, boss4Model, guiSystem, audioSystem }) {
  if (!tripState.active || currentLevel !== level4LevelId) return;

  tripState.elapsed += delta;
  const t = tripState.elapsed;

  if (boss4Model) {
    if (tripState.basePositionY === null) {
      tripState.basePositionY = boss4Model.position.y;
    }
    // Wild jumping & spinning rainbow trip
    boss4Model.position.y = tripState.basePositionY + Math.abs(Math.sin(t * 8.5)) * 7.5;
    boss4Model.rotation.y += delta * 6.5;

    _rainbowColor.setHSL((t * 1.15) % 1.0, 1.0, 0.55);
    for (const saved of tripState.originalMaterials) {
      if (saved.mat.emissive) {
        saved.mat.emissive.copy(_rainbowColor);
      }
      saved.mat.emissiveIntensity = 1.9;
    }
  }

  if (!tripState.spookShown && t >= 2.6) {
    tripState.spookShown = true;
    showTripToast(
      guiSystem,
      "👻🌈 Cheese King: \"BOO!! GIANT NEON MICE ARE CHASING ME!! I'M FLYING THROUGH SPACE CHEESE!!\"",
      "level4_mushroom_trip_spook",
      4000
    );
  }

  if (t >= TRIP_DURATION_SECONDS) {
    tripState.active = false;
    tripState.completed = true;
    restoreBoss4Materials(boss4Model);
    tripState.bossModel = null;

    if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
      try {
        audioSystem.playChestOpenSound();
      } catch (_err) {
        // Ignore audio errors
      }
    }

    showTripToast(
      guiSystem,
      `🌈👑 Cheese King: "Phew... I'm back! See how strong your Mushroom Spell weapon is?! (+${TRIP_REWARD_DSPOINC.toLocaleString()} dSPOINC preview only; no dSPOINC was awarded)"`,
      "level4_mushroom_trip_finish",
      8000
    );
  }
}
