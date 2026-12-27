/**
 * Level 4 Corner Boss "Trial of Choice" — Magic Staff Riddle (Lane A — Client Session Prototype).
 * Side Mission: LEVEL4_MAGIC_STAFF_TRIAL_01
 * - Corner Boss `boss3` (Cheese God Cake at 70, 0, 930) challenges the player to equip the right item.
 * - Wrong item (or Magic Staff < Lv 10) lowers the equipped item's session power level by 2 (min 1).
 * - Correct item ("Magic Staff" >= Lv 10) awards +250,000 dSPOINC Client Preview.
 */

const REQUIRED_STAFF_LEVEL = 10;
const TRIAL_REWARD_DSPOINC = 250000;
const BOSS_INTERACT_RADIUS = 15.0;
const BOSS3_OFFSET = { dx: 70, dz: -70 };

let trialState = {
  won: false,
  challengedOnce: false
};

export function resetLevel4MagicStaffTrial() {
  trialState.won = false;
  trialState.challengedOnce = false;
}

function isNearBoss3(currentLevel, level4LevelId, playerPos, origin) {
  if (currentLevel !== level4LevelId || !playerPos) return false;
  const ox = origin?.x ?? 0;
  const oz = origin?.z ?? 1000;
  const dx = playerPos.x - (ox + BOSS3_OFFSET.dx);
  const dz = playerPos.z - (oz + BOSS3_OFFSET.dz);
  return dx * dx + dz * dz <= BOSS_INTERACT_RADIUS * BOSS_INTERACT_RADIUS;
}

function isMagicStaff(entry) {
  const label = `${entry?.traitValue || ""} ${entry?.traitType || ""}`.toLowerCase();
  return label.includes("magic staff");
}

function showTrialToast(guiSystem, message, id, duration = 7500) {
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

export function getLevel4MagicStaffTrialPrompt({ currentLevel, level4LevelId, playerPos, origin, inSubRoom }) {
  if (inSubRoom || !isNearBoss3(currentLevel, level4LevelId, playerPos, origin)) {
    return null;
  }
  return trialState.won
    ? "Press [E] to Speak with Cheese God Cake"
    : "Press [E] to Face Cheese God Cake's Trial";
}

export function tryInteractLevel4MagicStaffTrial({
  currentLevel,
  level4LevelId,
  playerPos,
  origin,
  inSubRoom,
  genesisRuntimeSession,
  syncGenesisRuntimeSession,
  guiSystem,
  audioSystem
}) {
  if (inSubRoom || !isNearBoss3(currentLevel, level4LevelId, playerPos, origin)) {
    return false;
  }

  if (trialState.won) {
    showTrialToast(
      guiSystem,
      "🎂 Cheese God Cake: \"You already bested my Magic Staff Trial (Preview Only) in this session!\"",
      "level4_magic_trial_already_won",
      5000
    );
    return true;
  }

  const profile = genesisRuntimeSession?.active ? genesisRuntimeSession.profile : null;
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];

  if (!trialState.challengedOnce || equipped.length === 0) {
    trialState.challengedOnce = true;
    showTrialToast(
      guiSystem,
      "🎂 Cheese God Cake: \"If you want to battle with me, you must choose your item right — or I will punish you! Hint: only an arcane staff of power >= Lv 10 can defeat me. Equip an item in [I] and press [E] to try it!\"",
      "level4_magic_trial_intro",
      8500
    );
    return true;
  }

  const staffMatch = equipped.find((item) => isMagicStaff(item)) || null;

  if (staffMatch && Number(staffMatch.currentLevel || 1) >= REQUIRED_STAFF_LEVEL) {
    trialState.won = true;
    if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
      try {
        audioSystem.playChestOpenSound();
      } catch (_err) {
        // Ignore audio errors
      }
    }
    showTrialToast(
      guiSystem,
      `🏆 Cheese God Cake: "A true ${staffMatch.traitValue} (Lv ${staffMatch.currentLevel})! You chose wisely! (+${TRIAL_REWARD_DSPOINC.toLocaleString()} dSPOINC preview only; no dSPOINC was awarded)"`,
      "level4_magic_trial_victory",
      8000
    );
    return true;
  }

  // Wrong item or under-leveled Magic Staff -> lower equipped item's session power level by 2 (min 1)
  const punishedItem = staffMatch || equipped[0];
  const oldLevel = Math.max(1, Number(punishedItem.currentLevel || 1));
  let newLevel = oldLevel;

  if (oldLevel > 1) {
    const penalties = genesisRuntimeSession.itemLevelPenalties || (genesisRuntimeSession.itemLevelPenalties = {});
    const prevPenalty = Number(penalties[punishedItem.key] || 0);
    const actualDrop = Math.min(2, oldLevel - 1);
    penalties[punishedItem.key] = prevPenalty + actualDrop;
    newLevel = oldLevel - actualDrop;
    if (typeof syncGenesisRuntimeSession === "function") {
      syncGenesisRuntimeSession(false);
    }
  }

  if (audioSystem && typeof audioSystem.playHitSound === "function") {
    try {
      audioSystem.playHitSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }

  const reason = staffMatch
    ? `Your ${staffMatch.traitValue} (Lv ${oldLevel}) is under Lv ${REQUIRED_STAFF_LEVEL}!`
    : `WRONG ITEM! '${punishedItem.traitValue}' is not what I seek!`;
  const penaltyNote = oldLevel <= 1
    ? "It is already at Lv 1, so it stays at Lv 1."
    : `Item power lowered by ${oldLevel - newLevel} for this session (Lv ${oldLevel} → Lv ${newLevel})!`;

  showTrialToast(
    guiSystem,
    `⚡ Cheese God Cake: "${reason} ${penaltyNote} Try again!"`,
    "level4_magic_trial_punish",
    8000
  );
  return true;
}
