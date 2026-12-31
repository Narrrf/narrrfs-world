/**
 * Read-only 3D Genesis Stat & Zelda Inventory Adapter (Lane A — Client Session Only).
 * Mirrors 2D Mouse Missions trait weights and above-Lv-1 ability mastery without
 * mutating backend traits, abilities, inventory, or ownership.
 */

function finiteLevel(value) {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? Math.max(1, Math.floor(parsed)) : 1;
}

export const TRAIT_MULTIPLIERS = Object.freeze({
  special: 2.2,
  accessories: 2.0,
  accessory: 2.0,
  outfit: 1.8,
  background: 1.6
});

export function getTraitMultiplier(traitType) {
  const key = String(traitType || "").trim().toLowerCase();
  return TRAIT_MULTIPLIERS[key] ?? 1.0;
}

export function makeGeneticItemKey(item, index = 0) {
  if (!item) return "";
  const type = String(item.traitType ?? item.trait_type ?? "").trim();
  const value = String(item.traitValue ?? item.trait_value ?? "").trim();
  const level = finiteLevel(item.currentLevel ?? item.current_level ?? 1);
  return `${type}::${value}::${level}::${index}`;
}

export function getGeneticItemMeta(item, index = 0) {
  const type = String(item?.traitType ?? item?.trait_type ?? "Genetic").trim();
  const value = String(item?.traitValue ?? item?.trait_value ?? "Relic").trim();
  const level = finiteLevel(item?.currentLevel ?? item?.current_level ?? 1);
  const typeLower = type.toLowerCase();
  const role = typeLower === "outfit" ? "defense" : "attack";

  let icon = "🧬";
  if (typeLower === "outfit") icon = "🛡️";
  else if (typeLower === "accessories" || typeLower === "accessory") icon = "⚔️";
  else if (typeLower === "special") icon = "✨";
  else if (typeLower === "expression") icon = "🎭";
  else if (typeLower === "background") icon = "🗺️";

  return {
    key: makeGeneticItemKey({ traitType: type, traitValue: value, currentLevel: level }, index),
    traitType: type,
    traitValue: value,
    currentLevel: level,
    role,
    icon
  };
}

/**
 * Compute read-only 2D-aligned Mousepower + capped 3D gameplay modifiers
 * from a verified genesisBootstrapState.snapshot and active session equips.
 */
export function computeGenesisLoadoutProfile(snapshot, equippedKeys = [], levelPenalties = {}) {
  const traits = Array.isArray(snapshot?.traits) ? snapshot.traits : [];
  const abilities = Array.isArray(snapshot?.abilities) ? snapshot.abilities : [];
  const rawItems = Array.isArray(snapshot?.geneticInventory?.items)
    ? snapshot.geneticInventory.items
    : [];

  let weightedTraitSum = 0;
  let background = "";
  let traitAttackLevels = 0;
  let traitDefenseLevels = 0;
  const normalizedTraits = [];
  for (const trait of traits) {
    const level = finiteLevel(trait?.currentLevel ?? trait?.current_level ?? 1);
    const type = String(trait?.traitType ?? trait?.trait_type ?? "").trim();
    const value = String(trait?.traitValue ?? trait?.trait_value ?? "").trim();
    const typeLower = type.toLowerCase();
    const mult = getTraitMultiplier(type);
    weightedTraitSum += level * mult;
    if (!background && typeLower === "background") {
      background = value;
    }
    const trainedTrait = Math.max(0, level - 1);
    if (typeLower === "outfit") traitDefenseLevels += trainedTrait;
    else if (typeLower === "accessories" || typeLower === "accessory" || typeLower === "special" || typeLower === "sub-trait") {
      traitAttackLevels += trainedTrait;
    }
    normalizedTraits.push({
      traitType: type,
      traitValue: value,
      currentLevel: level,
      multiplier: mult
    });
  }
  const weightedTraitPower = Math.round(weightedTraitSum);

  const abilityMap = {
    HP: 1,
    SPEED: 1,
    AIR: 1,
    ATK: 1,
    DEF: 1,
    SPECIAL: 1,
    CRAFTING: 1,
    EXPANSION: 1,
    SPELLS: 1
  };
  let fitnessScore = 0;
  let weaponsScore = 0;
  let educationScore = 0;

  for (const ab of abilities) {
    const level = finiteLevel(ab?.currentLevel ?? ab?.current_level ?? 1);
    const cat = String(ab?.category ?? "").trim().toLowerCase();
    const key = String(ab?.abilityKey ?? ab?.ability_key ?? "").trim().toUpperCase();
    if (key && Object.prototype.hasOwnProperty.call(abilityMap, key)) {
      abilityMap[key] = level;
    }
    const pts = Math.max(0, level - 1);
    if (cat === "fitness") fitnessScore += pts;
    else if (cat === "weapons") weaponsScore += pts;
    else if (cat === "education") educationScore += pts;
  }

  const abilityPower = fitnessScore + weaponsScore + educationScore;
  const mousepower = 100 + (weightedTraitPower * 5) + (abilityPower * 3);

  const inventory = rawItems.map((item, idx) => {
    const meta = getGeneticItemMeta(item, idx);
    const penalty = Number(levelPenalties?.[meta.key] || 0);
    if (penalty > 0) {
      return { ...meta, currentLevel: Math.max(1, meta.currentLevel - penalty) };
    }
    return meta;
  });
  const selectedSet = new Set(Array.isArray(equippedKeys) ? equippedKeys : []);
  const equipped = [];
  for (const item of inventory) {
    if (selectedSet.has(item.key) && equipped.length < 2) {
      equipped.push(item);
    }
  }

  let equippedDefenseLevels = 0;
  let equippedAttackLevels = 0;
  for (const item of equipped) {
    if (item.role === "defense") equippedDefenseLevels += item.currentLevel;
    else equippedAttackLevels += item.currentLevel;
  }

  // Balanced Zelda HP scaling:
  // - Base: 5 hearts (100 HP) for Free-to-Play or HP Lv 1
  // - Smooth diminishing returns across HP Lv 2..100+ so every tier matters:
  //     Lv 2..10: +5 HP/lv (+45), Lv 11..30: +3 HP/lv (+60), Lv 31..60: +2 HP/lv (+60), Lv 61..100: +1 HP/lv (+40)
  // - Plus Outfit trait defense (+1.5/lv) & equipped defense relics (+3/lv), capped at 360 HP (18 hearts)
  const hpExtraLevels = Math.max(0, abilityMap.HP - 1);
  const hpAbilityBonus =
    Math.min(9, hpExtraLevels) * 5 +
    Math.min(20, Math.max(0, hpExtraLevels - 9)) * 3 +
    Math.min(30, Math.max(0, hpExtraLevels - 29)) * 2 +
    Math.min(40, Math.max(0, hpExtraLevels - 59)) * 1;
  const hpBonus = Math.min(
    260,
    Math.round(hpAbilityBonus + traitDefenseLevels * 1.5 + equippedDefenseLevels * 3)
  );
  const maxHp = Math.min(360, 100 + hpBonus);
  const heartCount = Math.ceil(maxHp / 20);

  const defenseReduction = Math.min(
    0.45,
    Math.max(0, abilityMap.DEF - 1) * 0.02 + traitDefenseLevels * 0.005 + equippedDefenseLevels * 0.015
  );
  const attackMultiplier = Number(
    Math.min(
      2.0,
      1.0 +
        Math.max(0, abilityMap.ATK - 1) * 0.025 +
        Math.max(0, abilityMap.SPELLS - 1) * 0.015 +
        traitAttackLevels * 0.01 +
        equippedAttackLevels * 0.02
    ).toFixed(2)
  );
  const speedMultiplier = Number(
    Math.min(1.35, 1.0 + Math.max(0, abilityMap.SPEED - 1) * 0.015).toFixed(2)
  );
  const jumpMultiplier = Number(
    Math.min(1.25, 1.0 + Math.max(0, abilityMap.AIR - 1) * 0.015).toFixed(2)
  );

  return {
    tokenId: String(snapshot?.selectedGenesis?.tokenId ?? ""),
    background,
    traits: normalizedTraits,
    weightedTraitPower,
    abilityPower,
    fitnessScore,
    weaponsScore,
    educationScore,
    mousepower,
    abilityMap,
    inventory,
    equipped,
    modifiers: {
      maxHp,
      heartCount,
      hpLevel: abilityMap.HP,
      defenseReduction: Number(defenseReduction.toFixed(2)),
      attackMultiplier,
      speedMultiplier,
      jumpMultiplier
    }
  };
}
