/**
 * ============================================================================
 * NARRRFS WORLD 3D — REUSABLE SMART TACTICAL COMBAT AI ENGINE
 * ============================================================================
 * Lane A (Pure-3D Client Runtime) — Reusable across Level 4, Level 5,
 * Blueprint Sub-Rooms, and the 47 Adventure Worlds.
 *
 * Key Guarantees:
 * - Zero deterministic/calculatable fights: randomized personality biases,
 *   crosshair/shot reactive evasion jukes, squad flank slot assignment,
 *   feints, enrage escalation, and predictive ranged aim leading.
 * - Real Melee & Ranged Pressure: clear amber melee telegraphs & cyan/violet
 *   ranged telegraphs so players can read and dodge attacks fairly.
 * - 3D Arena Awareness: pillar obstacle push-out + stepped terrace climbing.
 * - Safe Per-Instance Material Cloning: emissive telegraphs never leak across
 *   cached GLTF template materials.
 * ============================================================================
 */

export const TACTICAL_AI_SKILL_TIERS = Object.freeze({
  1: Object.freeze({ tier: 1, label: "Scout", skillFactor: 0.28, speedScale: 1.0, fireCooldownScale: 1.15, meleeCooldownScale: 1.15, volleyCount: 1 }),
  2: Object.freeze({ tier: 2, label: "Skirmisher", skillFactor: 0.52, speedScale: 1.14, fireCooldownScale: 0.96, meleeCooldownScale: 0.98, volleyCount: 1 }),
  3: Object.freeze({ tier: 3, label: "Pack Hunter", skillFactor: 0.76, speedScale: 1.28, fireCooldownScale: 0.80, meleeCooldownScale: 0.84, volleyCount: 1 }),
  4: Object.freeze({ tier: 4, label: "Apex Commander", skillFactor: 0.95, speedScale: 1.42, fireCooldownScale: 0.66, meleeCooldownScale: 0.72, volleyCount: 2 })
});

const ALIEN_BIG_DOSSIER = Object.freeze({
  title: "Alien Sentinel",
  family: "Alien Biped",
  role: "hunter_lunger",
  threatNote: "Flanking xeno hunter with amber-telegraphed melee lunges.",
  meleeDamage: 18,
  projectileDamage: 16,
  preferredRange: 10,
  dodgeReflex: 0.58
});

const ALIEN_BLOB_DOSSIER = Object.freeze({
  title: "Alien Mutoid Blob",
  family: "Alien Mutoid",
  role: "flanker_strafer",
  threatNote: "Low-profile plasma skirmisher that jukes crosshair aim and kites rushers.",
  meleeDamage: 12,
  projectileDamage: 15,
  preferredRange: 14,
  dodgeReflex: 0.68
});

export const ENEMY_SPECIES_DOSSIERS = Object.freeze({
  "Big/glTF/Alien.gltf": ALIEN_BIG_DOSSIER,
  "Blob/glTF/Alien.gltf": ALIEN_BLOB_DOSSIER,
  "Alien.gltf": ALIEN_BIG_DOSSIER,
  "Frog.gltf": Object.freeze({
    title: "Swamp Leaper",
    family: "Standard Biped",
    role: "hunter_lunger",
    threatNote: "Fast zig-zagging melee rusher built to pressure new fighters.",
    meleeDamage: 14,
    projectileDamage: 12,
    preferredRange: 8,
    dodgeReflex: 0.45
  }),
  "Ninja.gltf": Object.freeze({
    title: "Shadow Ninja",
    family: "Standard Biped",
    role: "hunter_lunger",
    threatNote: "Agile flanker with high dodge reflex and rapid strike bursts.",
    meleeDamage: 18,
    projectileDamage: 14,
    preferredRange: 9,
    dodgeReflex: 0.78
  }),
  "GreenSpikyBlob.gltf": Object.freeze({
    title: "Spiky Mutoid",
    family: "Alien Mutoid",
    role: "flanker_strafer",
    threatNote: "Strafing acid-bolt skirmisher that punishes standing still.",
    meleeDamage: 14,
    projectileDamage: 15,
    preferredRange: 13,
    dodgeReflex: 0.55
  }),
  "Cactoro.gltf": Object.freeze({
    title: "Spiked Cactoro",
    family: "Standard Biped",
    role: "flanker_strafer",
    threatNote: "Mid-range spike caster that retreats when closed down.",
    meleeDamage: 15,
    projectileDamage: 16,
    preferredRange: 14,
    dodgeReflex: 0.42
  }),
  "BlueDemon.gltf": Object.freeze({
    title: "Cryo Demon",
    family: "Alien Biped",
    role: "hunter_lunger",
    threatNote: "Hard-hitting arena bruiser that climbs terraces to corner you.",
    meleeDamage: 22,
    projectileDamage: 18,
    preferredRange: 9,
    dodgeReflex: 0.48
  }),
  "Wizard.gltf": Object.freeze({
    title: "Blob Wizard",
    family: "Alien Mutoid",
    role: "flanker_strafer",
    threatNote: "Arcane mind-caster firing predictive energy bolts around pillars.",
    meleeDamage: 12,
    projectileDamage: 20,
    preferredRange: 16,
    dodgeReflex: 0.62
  }),
  "Squidle.gltf": Object.freeze({
    title: "Void Squidle",
    family: "Void Flyer",
    role: "flyer_swooper",
    threatNote: "Hovering alien cephalopod that swoops low and fires leading plasma.",
    meleeDamage: 16,
    projectileDamage: 18,
    preferredRange: 18,
    dodgeReflex: 0.65
  }),
  "Dino.gltf": Object.freeze({
    title: "Xeno-Dino",
    family: "Alien Biped",
    role: "hunter_lunger",
    threatNote: "Heavy armored charger with strong melee knockback.",
    meleeDamage: 24,
    projectileDamage: 16,
    preferredRange: 8,
    dodgeReflex: 0.36
  }),
  "Hywirl.gltf": Object.freeze({
    title: "Storm Hywirl",
    family: "Void Flyer",
    role: "flyer_swooper",
    threatNote: "Fast orbital swooper weaving high above cover pillars.",
    meleeDamage: 15,
    projectileDamage: 18,
    preferredRange: 19,
    dodgeReflex: 0.72
  }),
  "Orc_Skull.gltf": Object.freeze({
    title: "Skull Ravager",
    family: "Alien Biped",
    role: "hunter_lunger",
    threatNote: "Relentless pack hunter coordinating pincer angles with allies.",
    meleeDamage: 24,
    projectileDamage: 18,
    preferredRange: 8,
    dodgeReflex: 0.50
  }),
  "Ghost_Skull.gltf": Object.freeze({
    title: "Ghost Wraith",
    family: "Void Flyer",
    role: "flyer_swooper",
    threatNote: "Phantom striker that dives steeply with sharp lead shots.",
    meleeDamage: 18,
    projectileDamage: 20,
    preferredRange: 17,
    dodgeReflex: 0.75
  }),
  "Yeti.gltf": Object.freeze({
    title: "Xeno Behemoth",
    family: "Alien Biped",
    role: "hunter_lunger",
    threatNote: "High-HP juggernaut dealing crushing amber-flash strikes.",
    meleeDamage: 28,
    projectileDamage: 20,
    preferredRange: 7,
    dodgeReflex: 0.28
  }),
  "Mushnub_Evolved.gltf": Object.freeze({
    title: "Evolved Spore",
    family: "Alien Mutoid",
    role: "flanker_strafer",
    threatNote: "Mobile spore caster that jukes shots and pressures flanks.",
    meleeDamage: 16,
    projectileDamage: 20,
    preferredRange: 15,
    dodgeReflex: 0.66
  }),
  "Armabee.gltf": Object.freeze({
    title: "Armabee Raider",
    family: "Void Flyer",
    role: "flyer_swooper",
    threatNote: "Swift aerial lancer combining rapid altitude shifts and bolts.",
    meleeDamage: 16,
    projectileDamage: 19,
    preferredRange: 18,
    dodgeReflex: 0.70
  }),
  "Demon.gltf": Object.freeze({
    title: "Crimson Demon",
    family: "Alien Biped",
    role: "hunter_lunger",
    threatNote: "Elite arena enforcer with punishing burst lunges.",
    meleeDamage: 26,
    projectileDamage: 22,
    preferredRange: 9,
    dodgeReflex: 0.56
  }),
  "Goleling_Evolved.gltf": Object.freeze({
    title: "Goleling Sentinel",
    family: "Evolved Flyer",
    role: "flyer_swooper",
    threatNote: "Armored hovering sentinel firing synchronized fan volleys.",
    meleeDamage: 22,
    projectileDamage: 24,
    preferredRange: 19,
    dodgeReflex: 0.52
  }),
  "MushroomKing.gltf": Object.freeze({
    title: "Spore Warlord",
    family: "Alien Biped",
    role: "flanker_strafer",
    threatNote: "Tactical commander that maintains cover angles and fires plasma.",
    meleeDamage: 22,
    projectileDamage: 22,
    preferredRange: 15,
    dodgeReflex: 0.58
  }),
  "Alpaking_Evolved.gltf": Object.freeze({
    title: "Alpaking Evolved",
    family: "Evolved Flyer",
    role: "flyer_swooper",
    threatNote: "Apex aerial striker with rapid strafe jukes and spread fire.",
    meleeDamage: 24,
    projectileDamage: 24,
    preferredRange: 20,
    dodgeReflex: 0.76
  }),
  "Armabee_Evolved.gltf": Object.freeze({
    title: "Armabee Evolved",
    family: "Evolved Flyer",
    role: "flyer_swooper",
    threatNote: "Hyper-agile evolved flyer built for relentless crossfire.",
    meleeDamage: 24,
    projectileDamage: 24,
    preferredRange: 19,
    dodgeReflex: 0.80
  }),
  "Dragon_Evolved.gltf": Object.freeze({
    title: "Dragon Evolved",
    family: "Evolved Flyer",
    role: "flyer_swooper",
    threatNote: "Apex Arena boss flyer unleashing triple-bolt dive barrages.",
    meleeDamage: 30,
    projectileDamage: 28,
    preferredRange: 22,
    dodgeReflex: 0.68
  })
});

const FALLBACK_DOSSIER = Object.freeze({
  title: "Arena Stalker",
  family: "Standard Monster",
  role: "hunter_lunger",
  threatNote: "Adaptive arena creature capable of flanking and lunging.",
  meleeDamage: 16,
  projectileDamage: 15,
  preferredRange: 11,
  dodgeReflex: 0.5
});

function clamp(v, min, max) {
  return Math.max(min, Math.min(max, v));
}

export function getMonsterSpeciesDossier(monsterPath = "") {
  const normalized = String(monsterPath || "").replace(/\\/g, "/");
  for (const key of Object.keys(ENEMY_SPECIES_DOSSIERS)) {
    if (key.includes("/") && normalized.endsWith(key)) {
      return ENEMY_SPECIES_DOSSIERS[key];
    }
  }
  const fileName = normalized.split("/").pop() || "";
  return ENEMY_SPECIES_DOSSIERS[fileName] || FALLBACK_DOSSIER;
}

export function getSkillTierSpec(skillTier = 1) {
  const clampedTier = clamp(Math.round(Number(skillTier) || 1), 1, 4);
  return TACTICAL_AI_SKILL_TIERS[clampedTier] || TACTICAL_AI_SKILL_TIERS[1];
}

function cloneInstanceMaterialsOnce(mesh) {
  if (!mesh || mesh.userData?._tacticalMaterialsCloned) return;
  if (typeof mesh.traverse !== "function") return;
  mesh.traverse((child) => {
    if (!child?.isMesh || !child.material) return;
    if (Array.isArray(child.material)) {
      child.material = child.material.map((mat) => (mat && typeof mat.clone === "function" ? mat.clone() : mat));
    } else if (typeof child.material.clone === "function") {
      child.material = child.material.clone();
    }
  });
  mesh.userData = mesh.userData || {};
  mesh.userData._tacticalMaterialsCloned = true;
}

function setMeshEmissive(mesh, hex, intensity = 0.0) {
  if (!mesh || typeof mesh.traverse !== "function") return;
  mesh.traverse((child) => {
    if (!child?.isMesh || !child.material) return;
    const mats = Array.isArray(child.material) ? child.material : [child.material];
    for (const mat of mats) {
      if (!mat) continue;
      if (mat.emissive && typeof mat.emissive.setHex === "function") {
        mat.emissive.setHex(hex);
      }
      if ("emissiveIntensity" in mat) {
        mat.emissiveIntensity = intensity;
      }
    }
  });
}

function switchMonsterAnimRole(monster, role) {
  const anims = monster?.animations;
  if (!anims || typeof anims !== "object") return;
  const brain = monster.brain;
  if (brain && brain.currentAnimRole === role) return;

  const candidatesByRole = {
    attack: ["Punch", "Weapon", "Headbutt", "Bite_Front", "Attack", "Attack_1", "FlyAttack"],
    run: ["Run", "run", "Fast_Flying", "Walk", "walk", "Fly"],
    idle: ["Idle", "idle", "Flying_Idle"]
  };
  const candidates = candidatesByRole[role] || candidatesByRole.run;
  let chosenKey = null;
  for (const name of candidates) {
    if (anims[name]) {
      chosenKey = name;
      break;
    }
  }
  if (!chosenKey) return;

  const nextAction = anims[chosenKey];
  const prevAction = brain?._activeAction;
  if (prevAction && prevAction !== nextAction && typeof prevAction.fadeOut === "function") {
    prevAction.fadeOut(0.14);
  }
  if (typeof nextAction.reset === "function") nextAction.reset();
  if (typeof nextAction.fadeIn === "function") nextAction.fadeIn(0.14);
  if (typeof nextAction.play === "function") nextAction.play();
  if (brain) {
    brain.currentAnimRole = role;
    brain._activeAction = nextAction;
  }
}

export function createTacticalBrain(monster, { skillTier = 1, slotIndex = 0, rng = Math.random } = {}) {
  const dossier = getMonsterSpeciesDossier(monster?.path);
  const tierSpec = getSkillTierSpec(skillTier);
  const flankAngles = [-1.28, 0.0, 1.28, Math.PI];

  if (monster?.mesh) {
    cloneInstanceMaterialsOnce(monster.mesh);
  }

  const brain = {
    dossier,
    skillTier: tierSpec.tier,
    slotIndex,
    intent: "flank",
    personality: {
      aggressionBias: 0.72 + rng() * 0.56,
      flankAngleRad: flankAngles[slotIndex % flankAngles.length] + (rng() - 0.5) * 0.48,
      dodgeReflex: clamp(dossier.dodgeReflex * (0.85 + rng() * 0.3), 0.15, 0.94),
      feintChance: 0.22 + rng() * 0.28,
      cadenceJitter: 0.78 + rng() * 0.46,
      preferredOrbit: dossier.preferredRange + (rng() - 0.5) * 3.5
    },
    decisionTimer: 0.45 + rng() * 0.9,
    strafeDir: rng() < 0.5 ? -1 : 1,
    strafeSwitchTimer: 1.2 + rng() * 1.8,
    jukeTimer: 0,
    jukeCooldown: 0.5 + rng() * 0.9,
    jukeDir: rng() < 0.5 ? -1 : 1,
    feintTimer: 0,
    lungeTimer: 0,
    lungeCooldown: 1.2 + rng() * 1.4,
    telegraphTimer: 0,
    telegraphType: null,
    telegraphDuration: 0,
    meleeCooldown: 0.5 + rng() * 0.6,
    rangedCooldown: 0.9 + rng() * 1.6,
    swoopPhase: rng() * Math.PI * 2,
    swoopActiveTimer: 0,
    swoopCooldown: 2.2 + rng() * 2.5,
    enraged: false,
    currentAnimRole: "run",
    _activeAction: null,
    _emissiveSet: false
  };

  if (monster) {
    monster.brain = brain;
    monster.aiRole = dossier.role;
    monster.speciesTitle = dossier.title;
  }
  return brain;
}

/**
 * Predictive aiming that leads moving targets proportionally to AI skillTier
 * while adding non-deterministic angular spread so dodging & jumping matter.
 */
export function computePredictiveAimDirection({
  shooterPos,
  targetPos,
  targetVelocity = null,
  projectileSpeed = 24,
  skillFactor = 0.5,
  spreadRadians = 0.04,
  rng = Math.random
}) {
  const vx = targetVelocity?.x || 0;
  const vy = targetVelocity?.y || 0;
  const vz = targetVelocity?.z || 0;

  const baseDx = targetPos.x - shooterPos.x;
  const baseDy = targetPos.y - shooterPos.y;
  const baseDz = targetPos.z - shooterPos.z;
  const dist = Math.hypot(baseDx, baseDy, baseDz);

  const safeSpeed = Math.max(6, projectileSpeed || 24);
  const travelTime = clamp(dist / safeSpeed, 0, 1.35);
  const leadScale = clamp(skillFactor, 0, 1);

  const predX = targetPos.x + vx * travelTime * leadScale;
  const predY = targetPos.y + clamp(vy * travelTime * leadScale * 0.55, -2.4, 2.4);
  const predZ = targetPos.z + vz * travelTime * leadScale;

  let dx = predX - shooterPos.x;
  let dy = predY - shooterPos.y;
  let dz = predZ - shooterPos.z;
  const predLen = Math.hypot(dx, dy, dz) || 1;
  dx /= predLen;
  dy /= predLen;
  dz /= predLen;

  // Apply subtle randomized spread around yaw/pitch so trajectories are never identical.
  const effectiveSpread = Math.max(0.005, spreadRadians * (1.0 - leadScale * 0.6));
  const yawJitter = (rng() - 0.5) * 2 * effectiveSpread;
  const pitchJitter = (rng() - 0.5) * effectiveSpread * 0.65;
  const cosY = Math.cos(yawJitter);
  const sinY = Math.sin(yawJitter);
  const rx = dx * cosY - dz * sinY;
  const rz = dx * sinY + dz * cosY;
  const ry = clamp(dy + pitchJitter, -0.88, 0.88);
  const outLen = Math.hypot(rx, ry, rz) || 1;

  return {
    x: rx / outLen,
    y: ry / outLen,
    z: rz / outLen
  };
}

function getSupportingSurfaceY(x, z, currentY, platforms = [], floorY = 0, stepUpHeight = 1.65) {
  let bestY = floorY;
  for (const plat of platforms) {
    if (!plat || plat.isPillar) continue;
    // Allow ground enemies to bridge short parkour step gaps cleanly while chasing upward
    const pad = 1.2;
    if (x >= plat.minX - pad && x <= plat.maxX + pad && z >= plat.minZ - pad && z <= plat.maxZ + pad) {
      if (plat.topY <= currentY + stepUpHeight && plat.topY > bestY) {
        bestY = plat.topY;
      }
    }
  }
  return bestY;
}

/**
 * When the player stands on higher ground, ground monsters steer toward the
 * reachable step/terrace closest to the player so they climb like the player.
 */
function getClimbSteerTarget(pos, playerPosition, platforms = [], stepUp = 1.65) {
  if (!playerPosition || playerPosition.y <= pos.y + 1.0) return null;
  let best = null;
  let bestScore = Infinity;
  for (const plat of platforms) {
    if (!plat || plat.isPillar) continue;
    if (plat.topY <= pos.y + 0.1 || plat.topY > pos.y + stepUp) continue;
    const cx = (plat.minX + plat.maxX) * 0.5;
    const cz = (plat.minZ + plat.maxZ) * 0.5;
    const dPlayer = Math.hypot(playerPosition.x - cx, playerPosition.z - cz);
    const dSelf = Math.hypot(pos.x - cx, pos.z - cz);
    const score = dPlayer + dSelf * 0.35;
    if (score < bestScore) {
      bestScore = score;
      best = { x: cx, z: cz };
    }
  }
  return best;
}

function pushOutOfPillars(pos, pillars = [], radius = 0.95) {
  for (const p of pillars) {
    if (!p) continue;
    // Allow stepping over low obstacles if already well above them
    if (pos.y > p.topY - 0.25) continue;
    const minX = p.minX - radius;
    const maxX = p.maxX + radius;
    const minZ = p.minZ - radius;
    const maxZ = p.maxZ + radius;
    if (pos.x > minX && pos.x < maxX && pos.z > minZ && pos.z < maxZ) {
      const penLeft = Math.abs(pos.x - minX);
      const penRight = Math.abs(maxX - pos.x);
      const penBack = Math.abs(pos.z - minZ);
      const penFront = Math.abs(maxZ - pos.z);
      const minPen = Math.min(penLeft, penRight, penBack, penFront);
      if (minPen === penLeft) pos.x = minX;
      else if (minPen === penRight) pos.x = maxX;
      else if (minPen === penBack) pos.z = minZ;
      else pos.z = maxZ;
    }
  }
}

export function stepTacticalSquadAI({
  monsters = [],
  delta = 0.016,
  nowMs = 0,
  playerPosition,
  playerVelocity = null,
  playerAimDir = null,
  playerJustFired = false,
  arenaBounds = { minX: -75, maxX: 75, minZ: 925, maxZ: 1075, floorY: 0 },
  platforms = [],
  pillars = [],
  skillTier = 1,
  projectileSpeed = 24,
  onMeleeHit = null,
  onSpawnProjectile = null,
  rng = Math.random
}) {
  if (!Array.isArray(monsters) || monsters.length === 0 || !playerPosition) return;
  const dt = Math.min(0.05, Math.max(0.001, delta));
  const tierSpec = getSkillTierSpec(skillTier);
  const floorY = arenaBounds.floorY ?? 0;

  const aliveMonsters = monsters.filter((m) => m && !m.defeated && m.mesh);
  const aliveCount = aliveMonsters.length;
  let activeMeleeTelegraphs = 0;

  for (const m of aliveMonsters) {
    if (!m.brain) createTacticalBrain(m, { skillTier, slotIndex: aliveMonsters.indexOf(m), rng });
    if (m.brain.telegraphType === "melee" && m.brain.telegraphTimer > 0) {
      activeMeleeTelegraphs += 1;
    }
  }

  for (let i = 0; i < aliveMonsters.length; i += 1) {
    const monster = aliveMonsters[i];
    const brain = monster.brain;
    const dossier = brain.dossier;
    const pos = monster.mesh.position;

    if (monster.mixer && typeof monster.mixer.update === "function") {
      monster.mixer.update(dt);
    }

    // Dynamic enrage when wounded or last standing at Tier 2+
    const isLastStand = aliveCount === 1 && tierSpec.tier >= 2;
    const isWounded = (monster.maxHealth || 1) > 1 && (monster.health || 1) < monster.maxHealth;
    brain.enraged = isLastStand || isWounded;

    // Timers
    monster.aiTime = (monster.aiTime || 0) + dt;
    brain.decisionTimer -= dt;
    brain.strafeSwitchTimer -= dt;
    brain.jukeTimer = Math.max(0, brain.jukeTimer - dt);
    brain.jukeCooldown = Math.max(0, brain.jukeCooldown - dt);
    brain.feintTimer = Math.max(0, brain.feintTimer - dt);
    brain.lungeTimer = Math.max(0, brain.lungeTimer - dt);
    brain.lungeCooldown = Math.max(0, brain.lungeCooldown - dt);
    brain.meleeCooldown = Math.max(0, brain.meleeCooldown - dt);
    brain.rangedCooldown = Math.max(0, brain.rangedCooldown - dt);
    brain.swoopActiveTimer = Math.max(0, brain.swoopActiveTimer - dt);
    brain.swoopCooldown = Math.max(0, brain.swoopCooldown - dt);

    if (brain.strafeSwitchTimer <= 0) {
      brain.strafeSwitchTimer = (1.1 + rng() * 1.9) * brain.personality.cadenceJitter;
      brain.strafeDir = -brain.strafeDir;
    }

    const toPlayerX = playerPosition.x - pos.x;
    const toPlayerY = playerPosition.y - pos.y;
    const toPlayerZ = playerPosition.z - pos.z;
    const distXZ = Math.hypot(toPlayerX, toPlayerZ);
    const dist3D = Math.hypot(toPlayerX, toPlayerY, toPlayerZ);
    const dirX = distXZ > 0.01 ? toPlayerX / distXZ : 0;
    const dirZ = distXZ > 0.01 ? toPlayerZ / distXZ : 1;
    const perpX = -dirZ;
    const perpZ = dirX;

    // Squad flank slot offset around player
    const flankSlotAngle = (i * ((Math.PI * 2) / Math.max(1, aliveCount))) + brain.personality.flankAngleRad * 0.35;
    const flankTargetX = playerPosition.x + Math.cos(flankSlotAngle) * brain.personality.preferredOrbit;
    const flankTargetZ = playerPosition.z + Math.sin(flankSlotAngle) * brain.personality.preferredOrbit;

    // Crosshair / shot reactive evasion juke (breaks predictable fights)
    if (brain.jukeCooldown <= 0 && brain.telegraphTimer <= 0 && dist3D < 36) {
      let underAim = false;
      if (playerAimDir && dist3D > 2.2) {
        const toEnemyX = (pos.x - playerPosition.x) / dist3D;
        const toEnemyY = (pos.y + 1.0 - playerPosition.y) / dist3D;
        const toEnemyZ = (pos.z - playerPosition.z) / dist3D;
        const aimDot = toEnemyX * playerAimDir.x + toEnemyY * playerAimDir.y + toEnemyZ * playerAimDir.z;
        underAim = aimDot > 0.94;
      }
      if (underAim || playerJustFired) {
        const jukeProb = brain.personality.dodgeReflex * (0.45 + 0.55 * tierSpec.skillFactor);
        if (rng() < jukeProb) {
          brain.jukeTimer = 0.38;
          brain.jukeCooldown = Math.max(1.15, 2.5 - tierSpec.tier * 0.32);
          brain.jukeDir = rng() < 0.5 ? -1 : 1;
          brain.strafeDir = brain.jukeDir;
          brain.intent = "evade_juke";
        } else {
          brain.jukeCooldown = 0.65;
        }
      }
    }

    // Handle active telegraph wind-up (clear visual cue before hit/fire!)
    if (brain.telegraphTimer > 0) {
      brain.telegraphTimer -= dt;
      const pulse = 0.55 + Math.sin(monster.aiTime * 36) * 0.3;
      if (brain.telegraphType === "melee") {
        setMeshEmissive(monster.mesh, 0xffaa00, pulse);
        brain._emissiveSet = true;
        brain.intent = "telegraph_melee";
        switchMonsterAnimRole(monster, "attack");
      } else if (brain.telegraphType === "ranged") {
        setMeshEmissive(monster.mesh, monster.isFlying ? 0xc084fc : 0x38bdf8, pulse * 0.9);
        brain._emissiveSet = true;
        brain.intent = "telegraph_ranged";
        switchMonsterAnimRole(monster, "attack");
      }

      if (brain.telegraphTimer <= 0) {
        const completedType = brain.telegraphType;
        brain.telegraphType = null;
        if (brain._emissiveSet) {
          setMeshEmissive(monster.mesh, 0x000000, 0.0);
          brain._emissiveSet = false;
        }

        if (completedType === "melee") {
          const hitRange = monster.isFlying ? 4.1 : 3.7;
          if (dist3D <= hitRange && typeof onMeleeHit === "function") {
            const kbMag = monster.isFinalWave ? 13.5 : (8.5 + tierSpec.tier * 1.1);
            const meleeDmg = Math.round(dossier.meleeDamage * (brain.enraged ? 1.15 : 1.0) * (0.9 + tierSpec.tier * 0.06));
            onMeleeHit(monster, meleeDmg, { x: dirX * kbMag, y: 4.5, z: dirZ * kbMag });
          }
          brain.meleeCooldown = Math.max(0.75, (1.38 * tierSpec.meleeCooldownScale * brain.personality.cadenceJitter) * (brain.enraged ? 0.8 : 1));
          brain.strafeDir = -brain.strafeDir;
        } else if (completedType === "ranged" && typeof onSpawnProjectile === "function") {
          const isBossVolley = monster.isFinalWave || (monster.isFlying && tierSpec.tier >= 4);
          const count = isBossVolley ? (monster.isFinalWave ? 3 : 2) : 1;
          const baseDir = computePredictiveAimDirection({
            shooterPos: { x: pos.x, y: pos.y + (monster.isFlying ? 0.4 : 1.2), z: pos.z },
            targetPos: playerPosition,
            targetVelocity: playerVelocity,
            projectileSpeed,
            skillFactor: tierSpec.skillFactor,
            spreadRadians: 0.075,
            rng
          });

          const fanSpread = monster.isFinalWave ? 0.14 : 0.10;
          const projDmg = Math.round(dossier.projectileDamage * (brain.enraged ? 1.15 : 1.0));
          for (let b = 0; b < count; b += 1) {
            const fanOffset = count === 1 ? 0 : (b - (count - 1) / 2) * fanSpread;
            const c = Math.cos(fanOffset);
            const s = Math.sin(fanOffset);
            const vx = baseDir.x * c - baseDir.z * s;
            const vz = baseDir.x * s + baseDir.z * c;
            onSpawnProjectile(monster, { x: vx, y: baseDir.y, z: vz }, projDmg, {
              speed: projectileSpeed * (0.92 + tierSpec.tier * 0.08),
              colorHex: monster.isFinalWave ? 0xff2244 : (monster.isFlying ? 0xc084fc : 0x38bdf8)
            });
          }
          brain.rangedCooldown = Math.max(
            monster.isFinalWave ? 1.15 : 1.55,
            (3.1 * tierSpec.fireCooldownScale * brain.personality.cadenceJitter) * (brain.enraged ? 0.78 : 1)
          );
          monster.lastProjectileTime = nowMs;
        }
        switchMonsterAnimRole(monster, "run");
      }
    }

    // Movement selection
    let moveX = 0;
    let moveZ = 0;
    let speedFactor = tierSpec.speedScale * (brain.enraged ? 1.2 : 1.0);

    if (brain.jukeTimer > 0) {
      moveX = perpX * brain.jukeDir * 1.15 + dirX * 0.25;
      moveZ = perpZ * brain.jukeDir * 1.15 + dirZ * 0.25;
      speedFactor *= 1.85;
      brain.intent = "evade_juke";
    } else if (brain.telegraphType === "melee") {
      // Slight committed forward creep during amber melee wind-up
      moveX = dirX * 0.45;
      moveZ = dirZ * 0.45;
      speedFactor *= 0.4;
    } else if (brain.telegraphType === "ranged") {
      // Strafe gently while charging bolt
      moveX = perpX * brain.strafeDir * 0.55;
      moveZ = perpZ * brain.strafeDir * 0.55;
      speedFactor *= 0.45;
    } else if (monster.isFlying || dossier.role === "flyer_swooper") {
      // Aerial swooper: orbits dynamically, dives toward player on swoop cooldown
      if (brain.swoopCooldown <= 0 && distXZ < 28) {
        brain.swoopActiveTimer = 1.6;
        brain.swoopCooldown = Math.max(2.6, 5.2 - tierSpec.tier * 0.55) * brain.personality.cadenceJitter;
      }
      const isSwooping = brain.swoopActiveTimer > 0;
      brain.intent = isSwooping ? "swoop_dive" : "flank";
      const desiredOrbit = isSwooping ? 6.5 : brain.personality.preferredOrbit;
      const radialBias = distXZ > desiredOrbit + 3 ? 0.8 : (distXZ < desiredOrbit - 3 ? -0.55 : 0.15);
      const strafeWeight = (isSwooping ? 0.45 : 0.92) * brain.strafeDir;
      moveX = dirX * radialBias + perpX * strafeWeight;
      moveZ = dirZ * radialBias + perpZ * strafeWeight;
      if (isSwooping) speedFactor *= 1.38;

      brain.swoopPhase += dt * (isSwooping ? 3.2 : 1.7);
      const desiredY = isSwooping
        ? Math.max(floorY + 2.3, playerPosition.y + 1.1)
        : (floorY + 5.6 + Math.sin(brain.swoopPhase + i * 1.1) * 3.1);
      pos.y += (desiredY - pos.y) * Math.min(1, dt * (isSwooping ? 3.6 : 2.2));
    } else if (dossier.role === "flanker_strafer") {
      // Skirmisher / Mind-Caster: kites backward when rushed, strafes around cover
      if (distXZ < 7.8) {
        brain.intent = "kite";
        moveX = -dirX * 0.92 + perpX * brain.strafeDir * 0.65;
        moveZ = -dirZ * 0.92 + perpZ * brain.strafeDir * 0.65;
        speedFactor *= 1.18;
      } else {
        brain.intent = "flank";
        const toSlotX = flankTargetX - pos.x;
        const toSlotZ = flankTargetZ - pos.z;
        const slotDist = Math.hypot(toSlotX, toSlotZ) || 1;
        const slotWeight = slotDist > 4 ? 0.52 : 0.12;
        moveX = (toSlotX / slotDist) * slotWeight + perpX * brain.strafeDir * 0.82;
        moveZ = (toSlotZ / slotDist) * slotWeight + perpZ * brain.strafeDir * 0.82;
      }
    } else {
      // Hunter / Lunger: pincer flank approach -> feint -> burst lunge
      if (brain.decisionTimer <= 0) {
        brain.decisionTimer = (0.9 + rng() * 1.2) * brain.personality.cadenceJitter;
        if (distXZ > 7 && distXZ < 18 && rng() < brain.personality.feintChance) {
          brain.feintTimer = 0.5;
          brain.strafeDir = -brain.strafeDir;
        }
      }

      if (distXZ < 11.0 && brain.lungeCooldown <= 0) {
        brain.lungeTimer = 0.52;
        brain.lungeCooldown = Math.max(1.8, 3.2 - tierSpec.tier * 0.3) * brain.personality.cadenceJitter;
      }

      if (brain.lungeTimer > 0) {
        brain.intent = "rush";
        moveX = dirX;
        moveZ = dirZ;
        speedFactor *= 1.72;
      } else if (brain.feintTimer > 0) {
        brain.intent = "flank";
        moveX = dirX * 0.38 + perpX * brain.strafeDir * 0.95;
        moveZ = dirZ * 0.38 + perpZ * brain.strafeDir * 0.95;
        speedFactor *= 1.25;
      } else {
        brain.intent = "flank";
        const flankBias = distXZ > 10 ? 0.65 : 0.15;
        const weave = Math.sin(monster.aiTime * 3.1 + i * 1.4) * 0.48 * brain.strafeDir;
        const toSlotX = flankTargetX - pos.x;
        const toSlotZ = flankTargetZ - pos.z;
        const slotDist = Math.hypot(toSlotX, toSlotZ) || 1;
        moveX = dirX * 0.72 + (toSlotX / slotDist) * flankBias * 0.45 + perpX * weave;
        moveZ = dirZ * 0.72 + (toSlotZ / slotDist) * flankBias * 0.45 + perpZ * weave;
      }
    }

    // Climb steering: chase the player up stepped terraces (Tier 2+, ground only)
    if (!monster.isFlying && tierSpec.tier >= 2 && brain.telegraphType == null && brain.jukeTimer <= 0) {
      const climbTarget = getClimbSteerTarget(pos, playerPosition, platforms, 1.65);
      if (climbTarget) {
        const cx = climbTarget.x - pos.x;
        const cz = climbTarget.z - pos.z;
        const cLen = Math.hypot(cx, cz) || 1;
        moveX = moveX * 0.25 + (cx / cLen);
        moveZ = moveZ * 0.25 + (cz / cLen);
        brain.intent = "climb";
      }
    }

    // Separation from fellow wave monsters so they never stack into one silhouette
    for (let j = 0; j < aliveMonsters.length; j += 1) {
      if (j === i) continue;
      const other = aliveMonsters[j];
      const sx = pos.x - other.mesh.position.x;
      const sz = pos.z - other.mesh.position.z;
      const sDist = Math.hypot(sx, sz);
      if (sDist > 0.05 && sDist < 4.8) {
        const push = (4.8 - sDist) / 4.8;
        moveX += (sx / sDist) * push * 0.95;
        moveZ += (sz / sDist) * push * 0.95;
      }
    }

    const moveLen = Math.hypot(moveX, moveZ);
    if (moveLen > 0.01) {
      const baseSpd = monster.speed || (monster.isFlying ? 5.2 : 4.6);
      const step = baseSpd * speedFactor * dt;
      pos.x += (moveX / moveLen) * step;
      pos.z += (moveZ / moveLen) * step;
    }

    // Arena walls clamp
    pos.x = clamp(pos.x, arenaBounds.minX, arenaBounds.maxX);
    pos.z = clamp(pos.z, arenaBounds.minZ, arenaBounds.maxZ);

    // Pillar obstacle push-out + 3D terrace step-up for ground monsters
    if (!monster.isFlying) {
      pushOutOfPillars(pos, pillars, 0.95);
      const supportY = getSupportingSurfaceY(pos.x, pos.z, pos.y, platforms, floorY, 1.65);
      if (supportY > pos.y) {
        pos.y += (supportY - pos.y) * Math.min(1, dt * 11.5);
      } else {
        pos.y += (supportY - pos.y) * Math.min(1, dt * 8.5);
      }
      monster.baseY = supportY;
    }

    // Trigger melee or ranged telegraph when ready
    if (brain.telegraphTimer <= 0 && brain.jukeTimer <= 0) {
      const meleeTriggerRange = monster.isFlying ? 3.5 : 3.2;
      const canStartMelee =
        brain.meleeCooldown <= 0 &&
        dist3D <= meleeTriggerRange &&
        (activeMeleeTelegraphs < 2 || aliveCount === 1);

      const canStartRanged =
        brain.rangedCooldown <= 0 &&
        distXZ >= 5.5 &&
        distXZ <= 62 &&
        (monster.isFinalWave || dossier.role === "flanker_strafer" || dossier.role === "flyer_swooper" || tierSpec.tier >= 3);

      if (canStartMelee) {
        brain.telegraphType = "melee";
        brain.telegraphDuration = 0.34;
        brain.telegraphTimer = 0.34;
        activeMeleeTelegraphs += 1;
      } else if (canStartRanged && typeof onSpawnProjectile === "function") {
        brain.telegraphType = "ranged";
        brain.telegraphDuration = 0.40;
        brain.telegraphTimer = 0.40;
      }
    }

    // Face the player cleanly during combat
    if (distXZ > 0.1) {
      monster.mesh.rotation.y = Math.atan2(dirX, dirZ);
    }
    if (typeof monster.mesh.updateMatrixWorld === "function") {
      monster.mesh.updateMatrixWorld(true);
    }
  }
}
