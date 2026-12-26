import * as THREE from "three";

/**
 * Level 1 Big Blue Cheese E-Key Interaction (Lane A — Client Session Prototype).
 * Checks equipped Genetic Inventory items and Genesis Traits for a "Cheese" entry
 * at Level >= 20, then triggers either the dSPOINC reward popup or an upgrade hint.
 */

const REQUIRED_CHEESE_LEVEL = 20;
const PROTOTYPE_DSPOINC_REWARD = 100000;
const INTERACT_MARGIN = 8.0;
const FALLBACK_INTERACT_RADIUS = 28.0;

let blueCheeseClaimedInSession = false;

export function resetLevel1BlueCheeseInteraction() {
  blueCheeseClaimedInSession = false;
}

function getBlueCheeseInteractBox(blueCheese) {
  if (!blueCheese) return null;
  if (!blueCheese.userData) blueCheese.userData = {};
  if (!blueCheese.userData._interactBox) {
    const box = new THREE.Box3().setFromObject(blueCheese);
    if (!box.isEmpty()) {
      box.min.x -= INTERACT_MARGIN;
      box.max.x += INTERACT_MARGIN;
      box.min.z -= INTERACT_MARGIN;
      box.max.z += INTERACT_MARGIN;
      blueCheese.userData._interactBox = box;
    }
  }
  return blueCheese.userData._interactBox || null;
}

export function isNearLevel1BlueCheese({
  currentLevel,
  level1LevelId,
  blueCheese,
  blueCheesePosition,
  playerPos
}) {
  if (currentLevel !== level1LevelId) return false;
  if (!blueCheese || !blueCheese.visible || !playerPos) return false;

  const box = getBlueCheeseInteractBox(blueCheese);
  if (box) {
    return (
      playerPos.x >= box.min.x &&
      playerPos.x <= box.max.x &&
      playerPos.z >= box.min.z &&
      playerPos.z <= box.max.z
    );
  }

  if (!blueCheesePosition) return false;
  const dx = playerPos.x - blueCheesePosition.x;
  const dz = playerPos.z - blueCheesePosition.z;
  return dx * dx + dz * dz <= FALLBACK_INTERACT_RADIUS * FALLBACK_INTERACT_RADIUS;
}

function isCheeseEntry(entry) {
  const label = `${entry?.traitValue || ""} ${entry?.traitType || ""}`.toLowerCase();
  return label.includes("cheese");
}

function findBestCheeseMatch(profile) {
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];
  const traits = Array.isArray(profile?.traits) ? profile.traits : [];
  const inventory = Array.isArray(profile?.inventory) ? profile.inventory : [];

  let bestEquippedOrTrait = null;
  for (const item of equipped) {
    if (!isCheeseEntry(item)) continue;
    const level = Number(item.currentLevel || 1);
    if (!bestEquippedOrTrait || level > bestEquippedOrTrait.level) {
      bestEquippedOrTrait = {
        source: "Equipped Item",
        name: item.traitValue || "Cheese",
        level
      };
    }
  }

  for (const trait of traits) {
    if (!isCheeseEntry(trait)) continue;
    const level = Number(trait.currentLevel || 1);
    if (!bestEquippedOrTrait || level > bestEquippedOrTrait.level) {
      bestEquippedOrTrait = {
        source: "Genesis Trait",
        name: trait.traitValue || "Cheese",
        level
      };
    }
  }

  let bestBagCheese = null;
  for (const item of inventory) {
    if (!isCheeseEntry(item)) continue;
    const level = Number(item.currentLevel || 1);
    if (!bestBagCheese || level > bestBagCheese.level) {
      bestBagCheese = {
        source: "Bag Inventory",
        name: item.traitValue || "Cheese",
        level
      };
    }
  }

  return { bestEquippedOrTrait, bestBagCheese };
}

function showBlueCheeseToast(guiSystem, message, id, duration = 6500) {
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

export function tryInteractLevel1BlueCheese({
  currentLevel,
  level1LevelId,
  blueCheese,
  blueCheesePosition,
  playerPos,
  genesisRuntimeSession,
  guiSystem,
  audioSystem
}) {
  if (
    !isNearLevel1BlueCheese({
      currentLevel,
      level1LevelId,
      blueCheese,
      blueCheesePosition,
      playerPos
    })
  ) {
    return false;
  }

  if (blueCheeseClaimedInSession) {
    showBlueCheeseToast(
      guiSystem,
      "🧀 Big Blue Cheese: \"You already viewed my Level 20 Cheese preview this session; no dSPOINC was credited!\"",
      "level1_blue_cheese_already_claimed",
      5000
    );
    return true;
  }

  const isGenesisActive = Boolean(genesisRuntimeSession?.active && genesisRuntimeSession?.profile);
  if (!isGenesisActive) {
    showBlueCheeseToast(
      guiSystem,
      "🧀 Big Blue Cheese: \"Ohhh! You need a named Genesis Mouse with a Level 20 Cheese equipped or in Genesis Traits. Visit the Lab and come back!\"",
      "level1_blue_cheese_no_genesis",
      6500
    );
    return true;
  }

  const { bestEquippedOrTrait, bestBagCheese } = findBestCheeseMatch(genesisRuntimeSession.profile);

  if (bestEquippedOrTrait && bestEquippedOrTrait.level >= REQUIRED_CHEESE_LEVEL) {
    blueCheeseClaimedInSession = true;
    if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
      try {
        audioSystem.playChestOpenSound();
      } catch (_err) {
        // Ignore audio errors
      }
    }


    showBlueCheeseToast(
      guiSystem,
      `🧀 Big Blue Cheese: "Magnificent ${bestEquippedOrTrait.name} (Lv ${bestEquippedOrTrait.level} ${bestEquippedOrTrait.source})! +${PROTOTYPE_DSPOINC_REWARD} dSPOINC preview only; no dSPOINC credited."`,
      "level1_blue_cheese_reward_unlocked",
      7000
    );
    return true;
  }

  if (bestBagCheese && bestBagCheese.level >= REQUIRED_CHEESE_LEVEL) {
    showBlueCheeseToast(
      guiSystem,
      `🧀 Big Blue Cheese: "Ooh! You have ${bestBagCheese.name} (Lv ${bestBagCheese.level}) in your Bag — press [I] to equip it first, then press [E] again!"`,
      "level1_blue_cheese_equip_hint",
      7000
    );
    return true;
  }

  const foundLevelText = bestEquippedOrTrait
    ? `current best: ${bestEquippedOrTrait.name} Lv ${bestEquippedOrTrait.level}`
    : bestBagCheese
      ? `current best in Bag: ${bestBagCheese.name} Lv ${bestBagCheese.level}`
      : "no Cheese equipped or in Genesis Traits";

  showBlueCheeseToast(
    guiSystem,
    `🧀 Big Blue Cheese: "Ohhh! You do not have a Cheese at Level ${REQUIRED_CHEESE_LEVEL} (${foundLevelText}). Go upgrade your inventory in the Lab and ask me later!"`,
    "level1_blue_cheese_upgrade_hint",
    7000
  );
  return true;
}
