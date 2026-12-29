import * as THREE from "three";
import { CUSTOM_SUBROOM_REGIONS } from "../systems/world-coordinate-registry.js?v=2026-12-30-coord-v1";

/**
 * Level 4 West Wall Slime Tunnel & Glowing Green Arcane Slime Chamber.
 * Side Mission: LEVEL4_SLIME_CHAMBER_TUNNEL_01 (Lane A — Client Session Prototype).
 * - West-side Corner Bosses (Cheese Emperor / Cheese King) hint & unlock the West Wall Slime Tunnel
 *   via Inspect -> Equip ("Scroll of Spells") -> 2-Step Confirm -> Execute.
 * - Entering the open West Wall Tunnel loads an enclosed 48x48 Arcane Slime Chamber with
 *   pulsing glowing green slime pools, floating slime orbs, flickering green PointLights,
 *   FogExp2(0x04140a, 0.032), and a Central Slime Altar (+25,000 dSPOINC Client Preview).
 */

const CHAMBER_CENTER = CUSTOM_SUBROOM_REGIONS.LEVEL4_SLIME_CHAMBER_TUNNEL_01;
const CHAMBER_SIZE = 48;
const CHAMBER_HEIGHT = 16;
const CHAMBER_REWARD_DSPOINC = 25000;
const BOSS_INTERACT_RADIUS = 15.0;
const ALTAR_INTERACT_RADIUS = 5.0;

const WEST_CORNER_BOSSES = [
  { key: "boss2", name: "Cheese Emperor", dx: -70, dz: 70 }
];

let slimeState = {
  built: false,
  inChamber: false,
  transitioning: false,
  lastTransitionAt: 0,
  tunnelUnlocked: false,
  pendingUnlockConfirm: false,
  altarClaimed: false,
  pendingAltarConfirm: false,
  doorOpenProgress: 0,
  arenaTunnelGroup: null,
  chamberGroup: null,
  tunnelDoorMesh: null,
  tunnelGlowMat: null,
  altarCrystal: null,
  altarLight: null,
  altarMat: null,
  slimeLights: [],
  slimePoolMats: [],
  slimeOrbs: [],
  savedFog: null,
  chamberTime: 0,
  geometries: [],
  materials: [],
  origin: null,
  arenaSize: 160
};

function trackGeo(geo) {
  slimeState.geometries.push(geo);
  return geo;
}

function trackMat(mat) {
  slimeState.materials.push(mat);
  return mat;
}

function showToastMsg(guiSystem, message, id, duration = 7000) {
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

function isScrollOfSpells(entry) {
  const label = `${entry?.traitValue || ""} ${entry?.traitType || ""}`.toLowerCase();
  return label.includes("scroll of spells") || (label.includes("scroll") && label.includes("spell"));
}

function findScrollOfSpells(profile) {
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];
  const inventory = Array.isArray(profile?.inventory) ? profile.inventory : [];

  let equippedMatch = null;
  for (const item of equipped) {
    if (isScrollOfSpells(item)) {
      equippedMatch = {
        name: item.traitValue || "Scroll of Spells",
        level: Math.max(1, Number(item.currentLevel || 1))
      };
      break;
    }
  }

  let bagMatch = null;
  for (const item of inventory) {
    if (isScrollOfSpells(item)) {
      bagMatch = {
        name: item.traitValue || "Scroll of Spells",
        level: Math.max(1, Number(item.currentLevel || 1))
      };
      break;
    }
  }

  return { equippedMatch, bagMatch };
}

function findNearestWestBoss(playerPos) {
  if (!playerPos) return null;
  const ox = slimeState.origin?.x ?? 0;
  const oz = slimeState.origin?.z ?? 1000;
  let nearest = null;
  let bestDistSq = BOSS_INTERACT_RADIUS * BOSS_INTERACT_RADIUS;
  for (const boss of WEST_CORNER_BOSSES) {
    const dx = playerPos.x - (ox + boss.dx);
    const dz = playerPos.z - (oz + boss.dz);
    const distSq = dx * dx + dz * dz;
    if (distSq <= bestDistSq) {
      bestDistSq = distSq;
      nearest = boss;
    }
  }
  return nearest;
}

export function isInLevel4SlimeChamber() {
  return Boolean(slimeState.built && slimeState.inChamber);
}

export function isLevel4SlimeTunnelUnlocked() {
  return Boolean(slimeState.built && slimeState.tunnelUnlocked);
}

export function buildLevel4SlimeChamber({ scene, level4Group, origin, size = 160, loadTexture }) {
  if (slimeState.built || !scene || !level4Group || !origin) return;

  slimeState.origin = { x: origin.x, y: origin.y, z: origin.z };
  slimeState.arenaSize = size;
  slimeState.inChamber = false;
  slimeState.transitioning = false;
  slimeState.tunnelUnlocked = false;
  slimeState.pendingUnlockConfirm = false;
  slimeState.altarClaimed = false;
  slimeState.pendingAltarConfirm = false;
  slimeState.doorOpenProgress = 0;
  slimeState.chamberTime = 0;

  const half = size / 2;
  const wallThickness = 3;
  const tunnelWidth = 12;
  const tunnelHeight = 10;
  const westX = origin.x - half - wallThickness / 2;

  const arenaTunnelGroup = new THREE.Group();
  arenaTunnelGroup.name = "level4_west_slime_tunnel";

  // Glowing toxic-green tunnel frame
  const frameMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x22c55e,
      emissive: 0x15803d,
      emissiveIntensity: 0.75,
      roughness: 0.35,
      metalness: 0.3
    })
  );
  const pillarGeo = trackGeo(new THREE.BoxGeometry(3.6, tunnelHeight, 1.2));
  const leftPillar = new THREE.Mesh(pillarGeo, frameMat);
  leftPillar.position.set(westX, origin.y + tunnelHeight / 2, origin.z - tunnelWidth / 2);
  const rightPillar = new THREE.Mesh(pillarGeo, frameMat);
  rightPillar.position.set(westX, origin.y + tunnelHeight / 2, origin.z + tunnelWidth / 2);
  const lintel = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(3.6, 1.2, tunnelWidth + 1.2)), frameMat);
  lintel.position.set(westX, origin.y + tunnelHeight, origin.z);
  arenaTunnelGroup.add(leftPillar, rightPillar, lintel);

  // Enclosed 5-face dark green-black tunnel alcove behind West frame (zero air/sky gaps)
  const backingMat = trackMat(new THREE.MeshBasicMaterial({ color: 0x041209 }));
  const alcoveDepth = 6.0;
  const alcoveCenterX = westX - 1.8;
  const alcoveBack = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(0.8, tunnelHeight + 1.2, tunnelWidth + 1.6)), backingMat);
  alcoveBack.position.set(westX - 4.6, origin.y + tunnelHeight / 2, origin.z);
  const alcoveLeft = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, tunnelHeight + 1.2, 0.8)), backingMat);
  alcoveLeft.position.set(alcoveCenterX, origin.y + tunnelHeight / 2, origin.z - tunnelWidth / 2 - 0.1);
  const alcoveRight = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, tunnelHeight + 1.2, 0.8)), backingMat);
  alcoveRight.position.set(alcoveCenterX, origin.y + tunnelHeight / 2, origin.z + tunnelWidth / 2 + 0.1);
  const alcoveCeil = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, 0.8, tunnelWidth + 1.6)), backingMat);
  alcoveCeil.position.set(alcoveCenterX, origin.y + tunnelHeight + 0.1, origin.z);
  const alcoveFloor = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, 0.3, tunnelWidth + 1.6)), backingMat);
  alcoveFloor.position.set(alcoveCenterX, origin.y - 0.1, origin.z);
  arenaTunnelGroup.add(alcoveBack, alcoveLeft, alcoveRight, alcoveCeil, alcoveFloor);

  // Seal door
  const wallTex = typeof loadTexture === "function" ? loadTexture("textures/blocks/cheese-stone.png") : null;
  const doorMat = trackMat(
    new THREE.MeshStandardMaterial({
      map: wallTex,
      color: 0x4ade80,
      emissive: 0x14532d,
      emissiveIntensity: 0.65,
      roughness: 0.5
    })
  );
  const doorMesh = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(2.2, tunnelHeight, tunnelWidth - 0.4)), doorMat);
  doorMesh.position.set(westX, origin.y + tunnelHeight / 2, origin.z);
  arenaTunnelGroup.add(doorMesh);
  slimeState.tunnelDoorMesh = doorMesh;

  // Glowing green threshold pad
  const glowMat = trackMat(
    new THREE.MeshBasicMaterial({
      color: 0x22c55e,
      transparent: true,
      opacity: 0.16
    })
  );
  slimeState.tunnelGlowMat = glowMat;
  const tunnelPad = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(5.5, tunnelWidth - 2)), glowMat);
  tunnelPad.rotation.x = -Math.PI / 2;
  tunnelPad.position.set(westX + 0.5, origin.y + 0.06, origin.z);
  arenaTunnelGroup.add(tunnelPad);

  level4Group.add(arenaTunnelGroup);
  slimeState.arenaTunnelGroup = arenaTunnelGroup;

  // Build 48x48 Glowing Green Arcane Slime Chamber
  const chamberGroup = new THREE.Group();
  chamberGroup.name = "level4_arcane_slime_chamber";
  chamberGroup.visible = false;

  const floorMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x071a12,
      roughness: 0.9,
      metalness: 0.08
    })
  );
  const wallMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x0f291e,
      roughness: 0.94,
      metalness: 0.06
    })
  );
  const cHalf = CHAMBER_SIZE / 2;

  const chamberFloor = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(CHAMBER_SIZE, CHAMBER_SIZE)), floorMat);
  chamberFloor.rotation.x = -Math.PI / 2;
  chamberFloor.position.set(CHAMBER_CENTER.x, CHAMBER_CENTER.y + 0.12, CHAMBER_CENTER.z);
  chamberFloor.receiveShadow = false;
  chamberGroup.add(chamberFloor);

  const chamberCeiling = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(CHAMBER_SIZE, CHAMBER_SIZE)), wallMat);
  chamberCeiling.rotation.x = Math.PI / 2;
  chamberCeiling.position.set(CHAMBER_CENTER.x, CHAMBER_CENTER.y + CHAMBER_HEIGHT, CHAMBER_CENTER.z);
  chamberCeiling.receiveShadow = false;
  chamberGroup.add(chamberCeiling);

  const walls = [
    { w: CHAMBER_SIZE + 4, h: CHAMBER_HEIGHT, d: 2, x: CHAMBER_CENTER.x, z: CHAMBER_CENTER.z - cHalf - 1 },
    { w: CHAMBER_SIZE + 4, h: CHAMBER_HEIGHT, d: 2, x: CHAMBER_CENTER.x, z: CHAMBER_CENTER.z + cHalf + 1 },
    { w: 2, h: CHAMBER_HEIGHT, d: CHAMBER_SIZE, x: CHAMBER_CENTER.x + cHalf + 1, z: CHAMBER_CENTER.z },
    { w: 2, h: CHAMBER_HEIGHT, d: CHAMBER_SIZE, x: CHAMBER_CENTER.x - cHalf - 1, z: CHAMBER_CENTER.z }
  ];
  for (const wSpec of walls) {
    const m = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(wSpec.w, wSpec.h, wSpec.d)), wallMat);
    m.position.set(wSpec.x, CHAMBER_CENTER.y + wSpec.h / 2, wSpec.z);
    m.receiveShadow = false;
    chamberGroup.add(m);
  }

  // Deep emerald ambient + central Altar PointLight
  const ambient = new THREE.AmbientLight(0x052e16, 0.5);
  const altarLight = new THREE.PointLight(0x4ade80, 3.4, 34, 1.5);
  altarLight.position.set(CHAMBER_CENTER.x, CHAMBER_CENTER.y + 4.8, CHAMBER_CENTER.z);
  chamberGroup.add(ambient, altarLight);
  slimeState.slimeLights = [];
  slimeState.slimePoolMats = [];
  slimeState.slimeOrbs = [];
  slimeState.altarLight = altarLight;

  // 4 Glowing Green Slime Pools + Flickering Lights + Pillars
  const poolGeo = trackGeo(new THREE.CircleGeometry(4.6, 20));
  const slimePillarGeo = trackGeo(new THREE.CylinderGeometry(0.9, 1.5, 5.2, 6));
  const orbGeo = trackGeo(new THREE.SphereGeometry(0.32, 10, 10));
  const poolCorners = [
    { dx: -14, dz: -14, color: 0x22c55e },
    { dx: 14, dz: -14, color: 0x4ade80 },
    { dx: -14, dz: 14, color: 0x4ade80 },
    { dx: 14, dz: 14, color: 0x22c55e }
  ];

  for (const cfg of poolCorners) {
    const pMat = trackMat(
      new THREE.MeshStandardMaterial({
        color: 0x4ade80,
        emissive: cfg.color,
        emissiveIntensity: 1.9,
        roughness: 0.12,
        metalness: 0.25,
        transparent: true,
        opacity: 0.9
      })
    );
    const pool = new THREE.Mesh(poolGeo, pMat);
    pool.rotation.x = -Math.PI / 2;
    pool.position.set(CHAMBER_CENTER.x + cfg.dx, CHAMBER_CENTER.y + 0.15, CHAMBER_CENTER.z + cfg.dz);

    const pLight = new THREE.PointLight(cfg.color, 2.5, 24, 1.6);
    pLight.position.set(CHAMBER_CENTER.x + cfg.dx, CHAMBER_CENTER.y + 2.8, CHAMBER_CENTER.z + cfg.dz);

    const pillar = new THREE.Mesh(slimePillarGeo, wallMat);
    pillar.position.set(CHAMBER_CENTER.x + cfg.dx * 1.28, CHAMBER_CENTER.y + 2.6, CHAMBER_CENTER.z + cfg.dz * 1.28);

    chamberGroup.add(pool, pLight, pillar);
    slimeState.slimeLights.push(pLight);
    slimeState.slimePoolMats.push(pMat);

    // 4 floating glowing slime bubbles per pool
    for (let i = 0; i < 4; i++) {
      const orb = new THREE.Mesh(orbGeo, pMat);
      const angle = (i / 4) * Math.PI * 2;
      const rad = 1.4 + (i % 2) * 1.2;
      const baseX = CHAMBER_CENTER.x + cfg.dx + Math.cos(angle) * rad;
      const baseZ = CHAMBER_CENTER.z + cfg.dz + Math.sin(angle) * rad;
      orb.position.set(baseX, CHAMBER_CENTER.y + 0.6 + i * 0.45, baseZ);
      orb.userData = { baseY: CHAMBER_CENTER.y + 0.6, phase: i * 1.4 + cfg.dx, speed: 0.9 + (i % 3) * 0.35 };
      chamberGroup.add(orb);
      slimeState.slimeOrbs.push(orb);
    }
  }

  // Central Arcane Slime Altar + Floating Green Crystal
  const altarMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x86efac,
      emissive: 0x22c55e,
      emissiveIntensity: 2.2,
      roughness: 0.15,
      metalness: 0.7
    })
  );
  slimeState.altarMat = altarMat;
  const pedestal = new THREE.Mesh(trackGeo(new THREE.CylinderGeometry(2.4, 2.8, 1.4, 8)), wallMat);
  pedestal.position.set(CHAMBER_CENTER.x, CHAMBER_CENTER.y + 0.7, CHAMBER_CENTER.z);
  const altarCrystal = new THREE.Mesh(trackGeo(new THREE.OctahedronGeometry(1.5, 0)), altarMat);
  altarCrystal.position.set(CHAMBER_CENTER.x, CHAMBER_CENTER.y + 3.0, CHAMBER_CENTER.z);
  chamberGroup.add(pedestal, altarCrystal);
  slimeState.altarCrystal = altarCrystal;

  // East Return Portal inside the Slime Chamber
  const returnFrame = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(1.2, 8, 10)), frameMat);
  returnFrame.position.set(CHAMBER_CENTER.x + cHalf - 0.2, CHAMBER_CENTER.y + 4, CHAMBER_CENTER.z);
  const returnPadMat = trackMat(new THREE.MeshBasicMaterial({ color: 0x4ade80, transparent: true, opacity: 0.48 }));
  const returnPad = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(4, 8)), returnPadMat);
  returnPad.rotation.x = -Math.PI / 2;
  returnPad.position.set(CHAMBER_CENTER.x + cHalf - 2.2, CHAMBER_CENTER.y + 0.16, CHAMBER_CENTER.z);
  chamberGroup.add(returnFrame, returnPad);

  scene.add(chamberGroup);
  slimeState.chamberGroup = chamberGroup;
  slimeState.built = true;
}

function triggerSlimeChamberTransition({
  enterChamber,
  scene,
  level4Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  const now = performance.now();
  if (slimeState.transitioning || !slimeState.built || (now - slimeState.lastTransitionAt) < 1500) return;
  slimeState.transitioning = true;
  slimeState.lastTransitionAt = now;

  if (guiSystem && typeof guiSystem.showLoadingScreen === "function") {
    guiSystem.showLoadingScreen(
      enterChamber ? "Entering Arcane Slime Chamber..." : "Returning to Level 4..."
    );
    guiSystem.updateLoadingProgress?.(35);
  }

  if (audioSystem && typeof audioSystem.playPortalSound === "function") {
    try {
      audioSystem.playPortalSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }

  setTimeout(() => {
    slimeState.inChamber = enterChamber;
    if (level4Group) level4Group.visible = !enterChamber;
    if (slimeState.chamberGroup) slimeState.chamberGroup.visible = enterChamber;
    if (skySystem && typeof skySystem.setVisible === "function") {
      skySystem.setVisible(!enterChamber);
    }
    if (scene) {
      if (enterChamber) {
        slimeState.savedFog = scene.fog || null;
        scene.fog = new THREE.FogExp2(0x04140a, 0.032);
      } else {
        scene.fog = slimeState.savedFog;
        slimeState.savedFog = null;
      }
    }

    if (playerCollider?.start && playerCollider?.end) {
      if (enterChamber) {
        const destX = CHAMBER_CENTER.x + 10;
        const destZ = CHAMBER_CENTER.z;
        playerCollider.start.set(destX, 1.0, destZ);
        playerCollider.end.set(destX, 2.0, destZ);
      } else {
        const ox = slimeState.origin?.x ?? 0;
        const oz = slimeState.origin?.z ?? 1000;
        const destX = ox - slimeState.arenaSize / 2 + 12;
        playerCollider.start.set(destX, 1.0, oz);
        playerCollider.end.set(destX, 2.0, oz);
      }
    }
    if (playerVelocity) {
      playerVelocity.set(0, 0, 0);
    }

    if (guiSystem && typeof guiSystem.updateLoadingProgress === "function") {
      guiSystem.updateLoadingProgress(100);
    }

    setTimeout(() => {
      if (guiSystem && typeof guiSystem.hideLoadingScreen === "function") {
        guiSystem.hideLoadingScreen();
      }
      showToastMsg(
        guiSystem,
        enterChamber
          ? "🧪 ARCANE SLIME CHAMBER — Inspect the glowing Green Altar ([E]) or return via the East Portal!"
          : "⚔️ Returned to Level 4 Cheese Arena!",
        enterChamber ? "level4_entered_slime_chamber" : "level4_exited_slime_chamber",
        5500
      );
      slimeState.transitioning = false;
      slimeState.lastTransitionAt = performance.now();
    }, 220);
  }, 260);
}

export function getLevel4SlimeChamberPrompt({ currentLevel, level4LevelId, playerPos }) {
  if (!slimeState.built || currentLevel !== level4LevelId || !playerPos) return null;

  if (!slimeState.inChamber) {
    const nearestWest = findNearestWestBoss(playerPos);
    if (nearestWest) {
      return slimeState.tunnelUnlocked
        ? `Press [E] to Speak with ${nearestWest.name}`
        : `Press [E] to Inspect ${nearestWest.name} (Spell Hint)`;
    }
    return null;
  }

  const dx = playerPos.x - CHAMBER_CENTER.x;
  const dz = playerPos.z - CHAMBER_CENTER.z;
  if (dx * dx + dz * dz <= ALTAR_INTERACT_RADIUS * ALTAR_INTERACT_RADIUS) {
    return slimeState.altarClaimed
      ? "Press [E] to Inspect Slime Altar"
      : "Press [E] to Activate Arcane Slime Altar";
  }
  return null;
}

export function tryInteractLevel4SlimeChamber({
  currentLevel,
  level4LevelId,
  playerPos,
  genesisRuntimeSession,
  guiSystem,
  audioSystem
}) {
  if (!slimeState.built || currentLevel !== level4LevelId || !playerPos) return false;

  if (slimeState.inChamber) {
    const dx = playerPos.x - CHAMBER_CENTER.x;
    const dz = playerPos.z - CHAMBER_CENTER.z;
    if (dx * dx + dz * dz > ALTAR_INTERACT_RADIUS * ALTAR_INTERACT_RADIUS) {
      slimeState.pendingAltarConfirm = false;
      return false;
    }
    if (slimeState.altarClaimed) {
      showToastMsg(
        guiSystem,
        "🧪 Arcane Slime Altar: \"You already awakened this Slime Altar (Preview Only) in this session!\"",
        "level4_slime_altar_claimed",
        5000
      );
      return true;
    }

    const profile = genesisRuntimeSession?.active ? genesisRuntimeSession.profile : null;
    const { equippedMatch, bagMatch } = findScrollOfSpells(profile);

    if (!equippedMatch) {
      slimeState.pendingAltarConfirm = false;
      const bagTip = bagMatch
        ? ` (I sense '${bagMatch.name}' Lv ${bagMatch.level} in your [I] Bag — press [I] to equip it!)`
        : "";
      showToastMsg(
        guiSystem,
        `🧪 Arcane Slime Altar: "Equip your 'Scroll of Spells' in your [I] Bag and press [E] here to awaken the Slime Altar! (Client Preview)${bagTip}"`,
        "level4_slime_altar_hint",
        7500
      );
      return true;
    }

    if (!slimeState.pendingAltarConfirm) {
      slimeState.pendingAltarConfirm = true;
      showToastMsg(
        guiSystem,
        `🧪 Arcane Slime Altar: "Your '${equippedMatch.name}' (Lv ${equippedMatch.level}) glows emerald! Press [E] again to activate +${CHAMBER_REWARD_DSPOINC.toLocaleString()} dSPOINC Preview (not credited to ledger yet)!"`,
        "level4_slime_altar_confirm",
        7500
      );
      return true;
    }

    slimeState.altarClaimed = true;
    slimeState.pendingAltarConfirm = false;
    if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
      try {
        audioSystem.playChestOpenSound();
      } catch (_err) {
        // Ignore audio errors
      }
    }
    showToastMsg(
      guiSystem,
      `🧪 Arcane Slime Altar: "'${equippedMatch.name}' awakened the Slime Chamber! (+${CHAMBER_REWARD_DSPOINC.toLocaleString()} dSPOINC preview only; no dSPOINC was awarded)"`,
      "level4_slime_altar_reward",
      7000
    );
    return true;
  }

  const nearestWest = findNearestWestBoss(playerPos);
  if (!nearestWest) {
    slimeState.pendingUnlockConfirm = false;
    return false;
  }

  if (slimeState.tunnelUnlocked) {
    showToastMsg(
      guiSystem,
      `🧪 ${nearestWest.name}: "The West Wall Slime Tunnel is already open! Head to the glowing green West gate (Z=1000)!"`,
      "level4_west_boss_tunnel_open",
      6000
    );
    return true;
  }

  const profile = genesisRuntimeSession?.active ? genesisRuntimeSession.profile : null;
  const { equippedMatch, bagMatch } = findScrollOfSpells(profile);

  if (!equippedMatch) {
    slimeState.pendingUnlockConfirm = false;
    const bagTip = bagMatch
      ? ` (I sense '${bagMatch.name}' Lv ${bagMatch.level} in your [I] Bag — press [I] to equip it!)`
      : "";
    showToastMsg(
      guiSystem,
      `🧪 ${nearestWest.name}: "An Arcane Slime Tunnel hides in the West Wall! Equip 'Scroll of Spells' in your [I] Bag and press [E] here to unseal it!${bagTip}"`,
      "level4_west_boss_riddle_hint",
      8000
    );
    return true;
  }

  if (!slimeState.pendingUnlockConfirm) {
    slimeState.pendingUnlockConfirm = true;
    showToastMsg(
      guiSystem,
      `🧪 ${nearestWest.name}: "Aha! You equipped '${equippedMatch.name}' (Lv ${equippedMatch.level})! Press [E] again to dissolve the West Wall seal!"`,
      "level4_west_boss_confirm_unlock",
      7500
    );
    return true;
  }

  slimeState.tunnelUnlocked = true;
  slimeState.pendingUnlockConfirm = false;
  if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
    try {
      audioSystem.playChestOpenSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }
  showToastMsg(
    guiSystem,
    `🧪 ${nearestWest.name}: "The West Wall Slime Tunnel is OPEN! Walk into the glowing green West passage to enter the Arcane Slime Chamber!"`,
    "level4_west_boss_unlocked",
    7500
  );
  return true;
}

export function updateLevel4SlimeChamber({
  delta,
  scene,
  currentLevel,
  level4LevelId,
  level4Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  if (!slimeState.built || currentLevel !== level4LevelId || !playerCollider?.start || !playerCollider?.end) {
    return;
  }

  // Slide open West Wall Slime seal door
  if (slimeState.tunnelDoorMesh && slimeState.tunnelUnlocked && slimeState.doorOpenProgress < 1) {
    slimeState.doorOpenProgress = Math.min(1, slimeState.doorOpenProgress + delta * 1.4);
    const baseDoorY = (slimeState.origin?.y ?? 0) + 5;
    slimeState.tunnelDoorMesh.position.y = baseDoorY + slimeState.doorOpenProgress * 10.5;
    if (slimeState.doorOpenProgress >= 1) {
      slimeState.tunnelDoorMesh.visible = false;
    }
  }
  if (slimeState.tunnelGlowMat) {
    slimeState.tunnelGlowMat.opacity = slimeState.tunnelUnlocked ? 0.6 : 0.14;
  }

  if (slimeState.inChamber) {
    slimeState.chamberTime += delta;
    const t = slimeState.chamberTime;

    if (slimeState.altarCrystal) {
      slimeState.altarCrystal.rotation.y += delta * 1.6;
      slimeState.altarCrystal.position.y = CHAMBER_CENTER.y + 3.0 + Math.sin(t * 2.5) * 0.18;
    }
    const altarPulse = 3.2 + Math.sin(t * 3.6) * 0.5 + Math.sin(t * 9.2) * 0.22;
    if (slimeState.altarLight) {
      slimeState.altarLight.intensity = altarPulse;
    }
    if (slimeState.altarMat) {
      slimeState.altarMat.emissiveIntensity = 1.6 + altarPulse * 0.28;
    }
    slimeState.slimeLights.forEach((light, idx) => {
      const flicker = 2.2 + Math.sin(t * 4.0 + idx * 1.9) * 0.4 + Math.sin(t * 10.7 + idx) * 0.18;
      light.intensity = Math.max(0.9, flicker);
      const mat = slimeState.slimePoolMats[idx];
      if (mat) {
        mat.emissiveIntensity = 1.4 + flicker * 0.35;
      }
    });
    for (const orb of slimeState.slimeOrbs) {
      const d = orb.userData;
      const cycle = ((t * d.speed + d.phase) % 2.4) / 2.4;
      orb.position.y = d.baseY + cycle * 2.8;
      const s = 1.0 - cycle * 0.45;
      orb.scale.setScalar(s);
    }
  }

  const center = new THREE.Vector3().lerpVectors(playerCollider.start, playerCollider.end, 0.5);
  const halfArena = slimeState.arenaSize / 2;
  const ox = slimeState.origin?.x ?? 0;
  const oz = slimeState.origin?.z ?? 1000;

  if (!slimeState.inChamber) {
    const inWestLane = Math.abs(center.z - oz) <= 4.5;
    if (slimeState.tunnelUnlocked && inWestLane && center.x <= ox - halfArena + 2.2) {
      triggerSlimeChamberTransition({
        enterChamber: true,
        scene,
        level4Group,
        skySystem,
        playerCollider,
        playerVelocity,
        guiSystem,
        audioSystem
      });
    }
  } else {
    const cHalf = CHAMBER_SIZE / 2;
    const minX = CHAMBER_CENTER.x - cHalf + 1.2;
    const maxX = CHAMBER_CENTER.x + cHalf - 1.2;
    const minZ = CHAMBER_CENTER.z - cHalf + 1.2;
    const maxZ = CHAMBER_CENTER.z + cHalf - 1.2;
    const clampedX = Math.max(minX, Math.min(maxX, center.x));
    const clampedZ = Math.max(minZ, Math.min(maxZ, center.z));

    if (clampedX !== center.x || clampedZ !== center.z) {
      const dx = clampedX - center.x;
      const dz = clampedZ - center.z;
      playerCollider.start.x += dx;
      playerCollider.end.x += dx;
      playerCollider.start.z += dz;
      playerCollider.end.z += dz;
    }

    const minFootY = CHAMBER_CENTER.y + 0.05;
    if (playerCollider.start.y < minFootY) {
      const dy = minFootY - playerCollider.start.y;
      playerCollider.start.y += dy;
      playerCollider.end.y += dy;
      if (playerVelocity && playerVelocity.y < 0) playerVelocity.y = 0;
    }

    // East Return Portal check
    if (Math.abs(center.z - CHAMBER_CENTER.z) <= 4.0 && center.x >= CHAMBER_CENTER.x + cHalf - 2.2) {
      triggerSlimeChamberTransition({
        enterChamber: false,
        scene,
        level4Group,
        skySystem,
        playerCollider,
        playerVelocity,
        guiSystem,
        audioSystem
      });
    }
  }
}

export function clampLevel4SlimeChamberCamera(camera) {
  if (!slimeState.built || !slimeState.inChamber || !camera) return;
  const margin = 0.75;
  const cHalf = CHAMBER_SIZE / 2;
  camera.position.x = Math.max(CHAMBER_CENTER.x - cHalf + margin, Math.min(CHAMBER_CENTER.x + cHalf - margin, camera.position.x));
  camera.position.z = Math.max(CHAMBER_CENTER.z - cHalf + margin, Math.min(CHAMBER_CENTER.z + cHalf - margin, camera.position.z));
  camera.position.y = Math.min(CHAMBER_CENTER.y + CHAMBER_HEIGHT - margin, camera.position.y);
}

export function enterLevel4SlimeChamberDirectly({
  scene,
  level4Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  if (!slimeState.built || slimeState.inChamber) return false;
  slimeState.tunnelUnlocked = true;
  slimeState.lastTransitionAt = 0;
  if (slimeState.tunnelGlowMat) {
    slimeState.tunnelGlowMat.opacity = 0.88;
  }
  triggerSlimeChamberTransition({
    enterChamber: true,
    scene,
    level4Group,
    skySystem,
    playerCollider,
    playerVelocity,
    guiSystem,
    audioSystem
  });
  return true;
}

export function disposeLevel4SlimeChamber(scene) {
  if (slimeState.arenaTunnelGroup && slimeState.arenaTunnelGroup.parent) {
    slimeState.arenaTunnelGroup.parent.remove(slimeState.arenaTunnelGroup);
  }
  if (slimeState.chamberGroup && scene) {
    scene.remove(slimeState.chamberGroup);
  }
  if (scene && slimeState.inChamber && slimeState.savedFog !== undefined) {
    scene.fog = slimeState.savedFog;
  }
  for (const geo of slimeState.geometries) {
    try { geo.dispose(); } catch (_err) {}
  }
  for (const mat of slimeState.materials) {
    try { mat.dispose(); } catch (_err) {}
  }
  slimeState.built = false;
  slimeState.inChamber = false;
  slimeState.transitioning = false;
  slimeState.arenaTunnelGroup = null;
  slimeState.chamberGroup = null;
  slimeState.tunnelDoorMesh = null;
  slimeState.tunnelGlowMat = null;
  slimeState.altarCrystal = null;
  slimeState.altarLight = null;
  slimeState.altarMat = null;
  slimeState.slimeLights = [];
  slimeState.slimePoolMats = [];
  slimeState.slimeOrbs = [];
  slimeState.savedFog = null;
  slimeState.geometries = [];
  slimeState.materials = [];
}
