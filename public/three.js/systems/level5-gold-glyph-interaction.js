import * as THREE from "three";

/**
 * Level 5 Ancient Glyph Gold-Offering Interaction (Lane A — Client Session Prototype).
 * One-time offering per session: rewards 1,000 dSPOINC per equipped "Gold" item level
 * after a 2-step warning so players don't accidentally cash in a low-level Gold.
 */

const REWARD_PER_GOLD_LEVEL = 1000;
const INTERACT_MARGIN = 4.5;
const FALLBACK_INTERACT_RADIUS = 8.5;

let goldOfferedInSession = false;
let offeredRewardAmount = 0;
let pendingConfirmLevel = null;

export function resetLevel5GoldGlyphInteraction() {
  goldOfferedInSession = false;
  offeredRewardAmount = 0;
  pendingConfirmLevel = null;
}

export function getLevel5GoldTargetGlyph(level5State) {
  const glyphs = Array.isArray(level5State?.glyphs) ? level5State.glyphs : [];
  if (glyphs.length === 0) return { glyph: null, position: null };

  const taggedIndex = glyphs.findIndex((g) => g?.userData?.glyphIndex === 0);
  if (taggedIndex < 0) return { glyph: null, position: null };
  const idx = taggedIndex;
  const glyph = glyphs[idx] || null;
  const position =
    (Array.isArray(level5State?.glyphPositions) && level5State.glyphPositions[idx]) ||
    glyph?.position ||
    null;

  return { glyph, position };
}

function getGlyphInteractBox(glyph) {
  if (!glyph) return null;
  if (!glyph.userData) glyph.userData = {};
  if (!glyph.userData._interactBox) {
    glyph.updateMatrixWorld(true);
    const box = new THREE.Box3().setFromObject(glyph);
    if (!box.isEmpty()) {
      box.min.x -= INTERACT_MARGIN;
      box.max.x += INTERACT_MARGIN;
      box.min.z -= INTERACT_MARGIN;
      box.max.z += INTERACT_MARGIN;
      glyph.userData._interactBox = box;
    }
  }
  return glyph.userData._interactBox || null;
}

export function isNearLevel5GoldGlyph({
  currentLevel,
  level5LevelId,
  level5State,
  playerPos
}) {
  if (currentLevel !== level5LevelId || !playerPos) return false;
  const { glyph, position } = getLevel5GoldTargetGlyph(level5State);
  if (!glyph || !glyph.visible) return false;

  const box = getGlyphInteractBox(glyph);
  if (box) {
    return (
      playerPos.x >= box.min.x &&
      playerPos.x <= box.max.x &&
      playerPos.z >= box.min.z &&
      playerPos.z <= box.max.z
    );
  }

  if (!position) return false;
  const dx = playerPos.x - position.x;
  const dz = playerPos.z - position.z;
  return dx * dx + dz * dz <= FALLBACK_INTERACT_RADIUS * FALLBACK_INTERACT_RADIUS;
}

function isGoldEntry(entry) {
  const label = `${entry?.traitValue || ""} ${entry?.traitType || ""}`.toLowerCase();
  return label.includes("gold");
}

function findGoldItems(profile) {
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];
  const inventory = Array.isArray(profile?.inventory) ? profile.inventory : [];

  let bestEquippedGold = null;
  for (const item of equipped) {
    if (!isGoldEntry(item)) continue;
    const level = Math.max(1, Number(item.currentLevel || 1));
    if (!bestEquippedGold || level > bestEquippedGold.level) {
      bestEquippedGold = { name: item.traitValue || "Gold", level };
    }
  }

  let bestBagGold = null;
  for (const item of inventory) {
    if (!isGoldEntry(item)) continue;
    const level = Math.max(1, Number(item.currentLevel || 1));
    if (!bestBagGold || level > bestBagGold.level) {
      bestBagGold = { name: item.traitValue || "Gold", level };
    }
  }

  return { bestEquippedGold, bestBagGold };
}

function showGlyphToast(guiSystem, message, id, duration = 7500) {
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

export function tryInteractLevel5GoldGlyph({
  currentLevel,
  level5LevelId,
  level5State,
  playerPos,
  genesisRuntimeSession,
  guiSystem,
  audioSystem
}) {
  if (
    !isNearLevel5GoldGlyph({
      currentLevel,
      level5LevelId,
      level5State,
      playerPos
    })
  ) {
    pendingConfirmLevel = null;
    return false;
  }

  if (goldOfferedInSession) {
    showGlyphToast(
      guiSystem,
      `🗿 Ancient Glyph: "Burp! I already devoured your one-time Gold offering (+${offeredRewardAmount.toLocaleString()} dSPOINC preview; no dSPOINC credited). No double-dipping, mouse!"`,
      "level5_gold_glyph_already_claimed",
      5500
    );
    return true;
  }

  const isGenesisActive = Boolean(genesisRuntimeSession?.active && genesisRuntimeSession?.profile);
  if (!isGenesisActive) {
    pendingConfirmLevel = null;
    showGlyphToast(
      guiSystem,
      "🗿 Ancient Glyph: \"Bring me some Gold! Switch to a named Genesis Mouse with Gold equipped in your [I] Bag and the preview is 1,000 dSPOINC per Gold Level (no dSPOINC is credited) — ONE TIME only!\"",
      "level5_gold_glyph_no_genesis",
      7500
    );
    return true;
  }

  const { bestEquippedGold, bestBagGold } = findGoldItems(genesisRuntimeSession.profile);

  if (!bestEquippedGold) {
    pendingConfirmLevel = null;
    const bagHint = bestBagGold
      ? ` (I sense ${bestBagGold.name} Lv ${bestBagGold.level} in your [I] Bag — equip it if you dare!)`
      : "";
    showGlyphToast(
      guiSystem,
      `🗿 Ancient Glyph: "Bring me some Gold and the preview is 1,000 dSPOINC per Gold Level (no dSPOINC is credited)! Careful, mortal mouse — I only accept Gold ONE TIME, so think wisely about what level you give me!${bagHint}"`,
      "level5_gold_glyph_riddle_hint",
      8000
    );
    return true;
  }

  const level = bestEquippedGold.level;
  const reward = level * REWARD_PER_GOLD_LEVEL;

  if (pendingConfirmLevel !== level) {
    pendingConfirmLevel = level;
    showGlyphToast(
      guiSystem,
      `🗿 Ancient Glyph: "Ooh, ${bestEquippedGold.name} (Lv ${level}) = ${reward.toLocaleString()} dSPOINC preview (no dSPOINC credited)! WARNING: I only accept Gold ONE TIME! Press [E] again to offer it, or upgrade Gold in the Lab first!"`,
      "level5_gold_glyph_confirm_warning",
      8000
    );
    return true;
  }

  goldOfferedInSession = true;
  offeredRewardAmount = reward;
  pendingConfirmLevel = null;

  if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
    try {
      audioSystem.playChestOpenSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }


  showGlyphToast(
    guiSystem,
    `🗿 Ancient Glyph: "NOM NOM! ${bestEquippedGold.name} (Lv ${level}) accepted! +${reward.toLocaleString()} dSPOINC preview only; no dSPOINC credited."`,
    "level5_gold_glyph_reward_unlocked",
    7500
  );
  return true;
}
