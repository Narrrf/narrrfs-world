import * as THREE from "three";
import { CUSTOM_SUBROOM_REGIONS } from "../systems/world-coordinate-registry.js?v=2026-12-30-coord-v1";

/**
 * Level 4 Perimeter Walls, East Cheese Tunnel & Zelda-Style Secret Cave Room.
 * Side Mission: LEVEL4_SECRET_CAVE_TUNNEL_01 (Lane A — Client Session Prototype).
 * - Adds 4 stone perimeter walls around Level 4 (160x160) with a sealed Cheese Tunnel in the East wall.
 * - Corner Boss `boss1` (Cheese Destroyer) gives the riddle hint & unlocks the tunnel via
 *   Inspect -> Equip ("Cheese-Spiked Secret") -> 2-Step Confirm -> Execute.
 * - Stepping into the open Cheese Tunnel triggers a Zelda-style fade transition into a 48x48
 *   squared Caved Room with glowing cheese crystals, a Secret Shrine (+25,000 dSPOINC preview),
 *   and a Return Tunnel back to Level 4.
 */

const CAVE_CENTER = CUSTOM_SUBROOM_REGIONS.LEVEL4_SECRET_CAVE_TUNNEL_01;
const CAVE_SIZE = 48;
const CAVE_HEIGHT = 16;
const CAVE_SHOWER_REWARD_DSPOINC = 25000;
const BOSS_INTERACT_RADIUS = 15.0;
const SHRINE_INTERACT_RADIUS = 5.0;

const CORNER_BOSS_INFOS = [
  { key: "boss1", name: "Cheese Destroyer", dx: 70, dz: 70 }
];

function findNearestLevel4CornerBoss(playerPos) {
  if (!playerPos) return null;
  const ox = caveState.origin?.x ?? 0;
  const oz = caveState.origin?.z ?? 1000;
  let nearest = null;
  let bestDistSq = BOSS_INTERACT_RADIUS * BOSS_INTERACT_RADIUS;
  for (const boss of CORNER_BOSS_INFOS) {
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

let caveState = {
  built: false,
  inCave: false,
  transitioning: false,
  lastTransitionAt: 0,
  tunnelUnlocked: false,
  pendingUnlockConfirm: false,
  shrineClaimed: false,
  pendingShrineConfirm: false,
  doorOpenProgress: 0,
  arenaGroup: null,
  caveGroup: null,
  tunnelDoorMesh: null,
  tunnelGlowMat: null,
  shrineCrystal: null,
  shrineLight: null,
  shrineCrystalMat: null,
  cornerCrystalLights: [],
  cornerCrystalMats: [],
  savedFog: null,
  caveTime: 0,
  fadeOverlay: null,
  textures: [],
  geometries: [],
  materials: [],
  origin: null,
  arenaSize: 160
};

function trackGeo(geo) {
  caveState.geometries.push(geo);
  return geo;
}

function trackMat(mat) {
  caveState.materials.push(mat);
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

function ensureFadeOverlay() {
  if (caveState.fadeOverlay && document.body.contains(caveState.fadeOverlay)) {
    return caveState.fadeOverlay;
  }
  const el = document.createElement("div");
  Object.assign(el.style, {
    position: "fixed",
    inset: "0",
    backgroundColor: "#000000",
    opacity: "0",
    pointerEvents: "none",
    zIndex: "9998",
    transition: "opacity 280ms ease-in-out"
  });
  document.body.appendChild(el);
  caveState.fadeOverlay = el;
  return el;
}

function isCheeseSpikedSecret(entry) {
  const label = `${entry?.traitValue || ""} ${entry?.traitType || ""}`.toLowerCase();
  return label.includes("cheese-spiked secret") || (label.includes("spiked") && label.includes("secret"));
}

function findCheeseSpikedSecret(profile) {
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];
  const inventory = Array.isArray(profile?.inventory) ? profile.inventory : [];

  let equippedMatch = null;
  for (const item of equipped) {
    if (isCheeseSpikedSecret(item)) {
      equippedMatch = {
        name: item.traitValue || "Cheese-Spiked Secret",
        level: Math.max(1, Number(item.currentLevel || 1))
      };
      break;
    }
  }

  let bagMatch = null;
  for (const item of inventory) {
    if (isCheeseSpikedSecret(item)) {
      bagMatch = {
        name: item.traitValue || "Cheese-Spiked Secret",
        level: Math.max(1, Number(item.currentLevel || 1))
      };
      break;
    }
  }

  return { equippedMatch, bagMatch };
}

export function isInLevel4SecretCave() {
  return Boolean(caveState.built && caveState.inCave);
}

export function buildLevel4WallsAndSecretCave({ scene, level4Group, origin, size = 160, loadTexture }) {
  if (caveState.built || !scene || !level4Group || !origin) return;

  caveState.origin = { x: origin.x, y: origin.y, z: origin.z };
  caveState.arenaSize = size;
  caveState.inCave = false;
  caveState.transitioning = false;
  caveState.tunnelUnlocked = false;
  caveState.pendingUnlockConfirm = false;
  caveState.shrineClaimed = false;
  caveState.doorOpenProgress = 0;

  const half = size / 2;
  const wallHeight = 22;
  const wallThickness = 3;
  const tunnelWidth = 12;
  const tunnelHeight = 10;

  const wallTex = typeof loadTexture === "function" ? loadTexture("textures/blocks/cheese-stone.png") : null;
  if (wallTex) {
    wallTex.wrapS = THREE.RepeatWrapping;
    wallTex.wrapT = THREE.RepeatWrapping;
    wallTex.repeat.set(14, 2);
  }

  const outerWallMat = trackMat(
    new THREE.MeshStandardMaterial({
      map: wallTex,
      color: 0xd6c79c,
      roughness: 0.85,
      metalness: 0.05
    })
  );

  const arenaGroup = new THREE.Group();
  arenaGroup.name = "level4_outer_walls_and_tunnel";

  // North & South solid walls
  const solidWalls = [
    { w: size + wallThickness * 2, h: wallHeight, d: wallThickness, x: origin.x, y: origin.y + wallHeight / 2 - 0.5, z: origin.z - half - wallThickness / 2 },
    { w: size + wallThickness * 2, h: wallHeight, d: wallThickness, x: origin.x, y: origin.y + wallHeight / 2 - 0.5, z: origin.z + half + wallThickness / 2 }
  ];

  // East & West walls both split around Z = origin.z (width = 12, height = 10) for East Cave + West Slime Chamber
  const segDepth = (size - tunnelWidth) / 2;
  const eastX = origin.x + half + wallThickness / 2;
  const westX = origin.x - half - wallThickness / 2;
  for (const wallX of [eastX, westX]) {
    solidWalls.push(
      { w: wallThickness, h: wallHeight, d: segDepth, x: wallX, y: origin.y + wallHeight / 2 - 0.5, z: origin.z - tunnelWidth / 2 - segDepth / 2 },
      { w: wallThickness, h: wallHeight, d: segDepth, x: wallX, y: origin.y + wallHeight / 2 - 0.5, z: origin.z + tunnelWidth / 2 + segDepth / 2 },
      { w: wallThickness, h: wallHeight - tunnelHeight, d: tunnelWidth, x: wallX, y: origin.y + tunnelHeight + (wallHeight - tunnelHeight) / 2 - 0.5, z: origin.z }
    );
  }

  for (const spec of solidWalls) {
    const mesh = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(spec.w, spec.h, spec.d)), outerWallMat);
    mesh.position.set(spec.x, spec.y, spec.z);
    mesh.receiveShadow = true;
    arenaGroup.add(mesh);
  }

  // East Wall Cheese Tunnel frame + dark tunnel alcove + sliding seal door
  const frameMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0xf59e0b,
      emissive: 0x78350f,
      emissiveIntensity: 0.45,
      roughness: 0.45,
      metalness: 0.25
    })
  );
  const pillarGeo = trackGeo(new THREE.BoxGeometry(3.6, tunnelHeight, 1.2));
  const leftPillar = new THREE.Mesh(pillarGeo, frameMat);
  leftPillar.position.set(eastX, origin.y + tunnelHeight / 2, origin.z - tunnelWidth / 2);
  const rightPillar = new THREE.Mesh(pillarGeo, frameMat);
  rightPillar.position.set(eastX, origin.y + tunnelHeight / 2, origin.z + tunnelWidth / 2);
  const lintel = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(3.6, 1.2, tunnelWidth + 1.2)), frameMat);
  lintel.position.set(eastX, origin.y + tunnelHeight, origin.z);
  arenaGroup.add(leftPillar, rightPillar, lintel);

  // Enclosed 5-face dark tunnel alcove behind the orange frame (no air/sky gaps from any angle)
  const backingMat = trackMat(new THREE.MeshBasicMaterial({ color: 0x09080f }));
  const alcoveDepth = 6.0;
  const alcoveCenterX = eastX + 1.8;
  const alcoveBack = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(0.8, tunnelHeight + 1.2, tunnelWidth + 1.6)), backingMat);
  alcoveBack.position.set(eastX + 4.6, origin.y + tunnelHeight / 2, origin.z);
  const alcoveLeft = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, tunnelHeight + 1.2, 0.8)), backingMat);
  alcoveLeft.position.set(alcoveCenterX, origin.y + tunnelHeight / 2, origin.z - tunnelWidth / 2 - 0.1);
  const alcoveRight = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, tunnelHeight + 1.2, 0.8)), backingMat);
  alcoveRight.position.set(alcoveCenterX, origin.y + tunnelHeight / 2, origin.z + tunnelWidth / 2 + 0.1);
  const alcoveCeil = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, 0.8, tunnelWidth + 1.6)), backingMat);
  alcoveCeil.position.set(alcoveCenterX, origin.y + tunnelHeight + 0.1, origin.z);
  const alcoveFloor = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(alcoveDepth, 0.3, tunnelWidth + 1.6)), backingMat);
  alcoveFloor.position.set(alcoveCenterX, origin.y - 0.1, origin.z);
  arenaGroup.add(alcoveBack, alcoveLeft, alcoveRight, alcoveCeil, alcoveFloor);

  // Seal door (slides up when unlocked)
  const doorMat = trackMat(
    new THREE.MeshStandardMaterial({
      map: wallTex,
      color: 0xfbbf24,
      emissive: 0x451a03,
      emissiveIntensity: 0.5,
      roughness: 0.6
    })
  );
  const doorMesh = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(2.2, tunnelHeight, tunnelWidth - 0.4)), doorMat);
  doorMesh.position.set(eastX, origin.y + tunnelHeight / 2, origin.z);
  arenaGroup.add(doorMesh);
  caveState.tunnelDoorMesh = doorMesh;

  // Glowing floor pad inside tunnel threshold
  const glowMat = trackMat(
    new THREE.MeshBasicMaterial({
      color: 0xf59e0b,
      transparent: true,
      opacity: 0.15
    })
  );
  caveState.tunnelGlowMat = glowMat;
  const tunnelPad = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(5.5, tunnelWidth - 2)), glowMat);
  tunnelPad.rotation.x = -Math.PI / 2;
  tunnelPad.position.set(eastX - 0.5, origin.y + 0.06, origin.z);
  arenaGroup.add(tunnelPad);

  level4Group.add(arenaGroup);
  caveState.arenaGroup = arenaGroup;

  // Build Squared Caved Room (hidden until Zelda transition)
  const caveGroup = new THREE.Group();
  caveGroup.name = "level4_secret_cave_room";
  caveGroup.visible = false;

  const caveFloorMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x0f172a,
      roughness: 0.96,
      metalness: 0.05
    })
  );
  const caveWallMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x1e293b,
      roughness: 0.95,
      metalness: 0.05
    })
  );
  const caveHalf = CAVE_SIZE / 2;

  // Raised slightly to Y = 0.12 with receiveShadow = false so outer Level 4 ground/shadows never bleed through
  const caveFloor = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(CAVE_SIZE, CAVE_SIZE)), caveFloorMat);
  caveFloor.rotation.x = -Math.PI / 2;
  caveFloor.position.set(CAVE_CENTER.x, CAVE_CENTER.y + 0.12, CAVE_CENTER.z);
  caveFloor.receiveShadow = false;
  caveGroup.add(caveFloor);

  const caveCeiling = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(CAVE_SIZE, CAVE_SIZE)), caveWallMat);
  caveCeiling.rotation.x = Math.PI / 2;
  caveCeiling.position.set(CAVE_CENTER.x, CAVE_CENTER.y + CAVE_HEIGHT, CAVE_CENTER.z);
  caveCeiling.receiveShadow = false;
  caveGroup.add(caveCeiling);

  const caveWalls = [
    { w: CAVE_SIZE + 4, h: CAVE_HEIGHT, d: 2, x: CAVE_CENTER.x, z: CAVE_CENTER.z - caveHalf - 1 },
    { w: CAVE_SIZE + 4, h: CAVE_HEIGHT, d: 2, x: CAVE_CENTER.x, z: CAVE_CENTER.z + caveHalf + 1 },
    { w: 2, h: CAVE_HEIGHT, d: CAVE_SIZE, x: CAVE_CENTER.x + caveHalf + 1, z: CAVE_CENTER.z },
    { w: 2, h: CAVE_HEIGHT, d: CAVE_SIZE, x: CAVE_CENTER.x - caveHalf - 1, z: CAVE_CENTER.z }
  ];
  for (const wSpec of caveWalls) {
    const m = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(wSpec.w, wSpec.h, wSpec.d)), caveWallMat);
    m.position.set(wSpec.x, CAVE_CENTER.y + wSpec.h / 2, wSpec.z);
    m.receiveShadow = false;
    caveGroup.add(m);
  }

  // Cave atmosphere: deep low ambient + flickering amber/cyan crystal PointLights + stalagmite pillars
  const caveAmbient = new THREE.AmbientLight(0x0b1120, 0.45);
  const shrineLight = new THREE.PointLight(0xfbbf24, 3.2, 34, 1.5);
  shrineLight.position.set(CAVE_CENTER.x, CAVE_CENTER.y + 4.8, CAVE_CENTER.z);
  caveGroup.add(caveAmbient, shrineLight);
  caveState.shrineLight = shrineLight;

  caveState.cornerCrystalLights = [];
  caveState.cornerCrystalMats = [];
  const cornerConfigs = [
    { dx: -16, dz: -16, color: 0xf59e0b, emissive: 0xd97706 },
    { dx: 16, dz: -16, color: 0x38bdf8, emissive: 0x0284c7 },
    { dx: -16, dz: 16, color: 0x38bdf8, emissive: 0x0284c7 },
    { dx: 16, dz: 16, color: 0xf59e0b, emissive: 0xd97706 }
  ];
  const crystalGeo = trackGeo(new THREE.OctahedronGeometry(1.5, 0));
  const stalagmiteGeo = trackGeo(new THREE.CylinderGeometry(0.9, 1.6, 5.0, 6));
  for (const cfg of cornerConfigs) {
    const cMat = trackMat(
      new THREE.MeshStandardMaterial({
        color: cfg.color,
        emissive: cfg.emissive,
        emissiveIntensity: 1.8,
        roughness: 0.2,
        metalness: 0.7
      })
    );
    const crystal = new THREE.Mesh(crystalGeo, cMat);
    crystal.position.set(CAVE_CENTER.x + cfg.dx, CAVE_CENTER.y + 2.4, CAVE_CENTER.z + cfg.dz);
    const cLight = new THREE.PointLight(cfg.color, 2.4, 24, 1.6);
    cLight.position.set(CAVE_CENTER.x + cfg.dx, CAVE_CENTER.y + 3.2, CAVE_CENTER.z + cfg.dz);
    const pillar = new THREE.Mesh(stalagmiteGeo, caveWallMat);
    pillar.position.set(CAVE_CENTER.x + cfg.dx * 1.18, CAVE_CENTER.y + 2.5, CAVE_CENTER.z + cfg.dz * 1.18);
    caveGroup.add(crystal, cLight, pillar);
    caveState.cornerCrystalLights.push(cLight);
    caveState.cornerCrystalMats.push(cMat);
  }

  // Central Secret Cheese Diamond Shrine
  const shrineMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0xfde047,
      emissive: 0xf59e0b,
      emissiveIntensity: 2.0,
      roughness: 0.18,
      metalness: 0.75
    })
  );
  caveState.shrineCrystalMat = shrineMat;
  const pedestal = new THREE.Mesh(trackGeo(new THREE.CylinderGeometry(2.4, 2.8, 1.4, 8)), caveWallMat);
  pedestal.position.set(CAVE_CENTER.x, CAVE_CENTER.y + 0.7, CAVE_CENTER.z);
  const shrineCrystal = new THREE.Mesh(trackGeo(new THREE.OctahedronGeometry(1.5, 0)), shrineMat);
  shrineCrystal.position.set(CAVE_CENTER.x, CAVE_CENTER.y + 3.0, CAVE_CENTER.z);
  caveGroup.add(pedestal, shrineCrystal);
  caveState.shrineCrystal = shrineCrystal;

  // West Return Portal frame in Cave
  const returnFrame = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(1.2, 8, 10)), frameMat);
  returnFrame.position.set(CAVE_CENTER.x - caveHalf + 0.2, CAVE_CENTER.y + 4, CAVE_CENTER.z);
  const returnPadMat = trackMat(new THREE.MeshBasicMaterial({ color: 0x38bdf8, transparent: true, opacity: 0.45 }));
  const returnPad = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(4, 8)), returnPadMat);
  returnPad.rotation.x = -Math.PI / 2;
  returnPad.position.set(CAVE_CENTER.x - caveHalf + 2.2, CAVE_CENTER.y + 0.08, CAVE_CENTER.z);
  caveGroup.add(returnFrame, returnPad);

  scene.add(caveGroup);
  caveState.caveGroup = caveGroup;
  caveState.built = true;
}

function triggerZeldaRoomTransition({
  enterCave,
  scene,
  level4Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  const now = performance.now();
  if (caveState.transitioning || !caveState.built || (now - caveState.lastTransitionAt) < 1500) return;
  caveState.transitioning = true;
  caveState.lastTransitionAt = now;

  if (guiSystem && typeof guiSystem.showLoadingScreen === "function") {
    guiSystem.showLoadingScreen(
      enterCave ? "Entering Secret Cheese Cave..." : "Returning to Level 4..."
    );
    guiSystem.updateLoadingProgress?.(35);
  } else {
    ensureFadeOverlay().style.opacity = "1";
  }

  if (audioSystem && typeof audioSystem.playPortalSound === "function") {
    try {
      audioSystem.playPortalSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }

  setTimeout(() => {
    caveState.inCave = enterCave;
    if (level4Group) level4Group.visible = !enterCave;
    if (caveState.caveGroup) caveState.caveGroup.visible = enterCave;
    if (skySystem && typeof skySystem.setVisible === "function") {
      skySystem.setVisible(!enterCave);
    }
    if (scene) {
      if (enterCave) {
        caveState.savedFog = scene.fog || null;
        scene.fog = new THREE.FogExp2(0x060814, 0.032);
      } else {
        scene.fog = caveState.savedFog;
        caveState.savedFog = null;
      }
    }

    if (playerCollider?.start && playerCollider?.end) {
      if (enterCave) {
        const destX = CAVE_CENTER.x - 10;
        const destZ = CAVE_CENTER.z;
        playerCollider.start.set(destX, 1.0, destZ);
        playerCollider.end.set(destX, 2.0, destZ);
      } else {
        const ox = caveState.origin?.x ?? 0;
        const oz = caveState.origin?.z ?? 1000;
        const destX = ox + caveState.arenaSize / 2 - 12;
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
      } else if (caveState.fadeOverlay) {
        caveState.fadeOverlay.style.opacity = "0";
      }

      showToastMsg(
        guiSystem,
        enterCave
          ? "🕳️ SECRET CHEESE CAVE — Inspect the glowing Shrine ([E]) or return via the West Portal!"
          : "⚔️ Returned to Level 4 Cheese Arena!",
        enterCave ? "level4_entered_secret_cave" : "level4_exited_secret_cave",
        5500
      );

      caveState.transitioning = false;
      caveState.lastTransitionAt = performance.now();
    }, 220);
  }, 260);
}

export function getLevel4SecretCavePrompt({ currentLevel, level4LevelId, playerPos }) {
  if (!caveState.built || currentLevel !== level4LevelId || !playerPos) return null;

  if (!caveState.inCave) {
    const nearestBoss = findNearestLevel4CornerBoss(playerPos);
    if (nearestBoss) {
      return caveState.tunnelUnlocked
        ? `Press [E] to Speak with ${nearestBoss.name}`
        : `Press [E] to Inspect ${nearestBoss.name} (Secret Hint)`;
    }
    return null;
  }

  const dx = playerPos.x - CAVE_CENTER.x;
  const dz = playerPos.z - CAVE_CENTER.z;
  if (dx * dx + dz * dz <= SHRINE_INTERACT_RADIUS * SHRINE_INTERACT_RADIUS) {
    return caveState.shrineClaimed
      ? "Press [E] to Inspect Secret Cave Shrine"
      : "Press [E] to Explore Secret Cave Shrine (Preview)";
  }
  return null;
}

export function tryInteractLevel4SecretCave({
  currentLevel,
  level4LevelId,
  playerPos,
  genesisRuntimeSession,
  guiSystem,
  audioSystem,
  showRiddleRewardNotification
}) {
  if (!caveState.built || currentLevel !== level4LevelId || !playerPos) return false;

  if (caveState.inCave) {
    const dx = playerPos.x - CAVE_CENTER.x;
    const dz = playerPos.z - CAVE_CENTER.z;
    if (dx * dx + dz * dz > SHRINE_INTERACT_RADIUS * SHRINE_INTERACT_RADIUS) {
      caveState.pendingShrineConfirm = false;
      return false;
    }
    if (caveState.shrineClaimed) {
      showToastMsg(
        guiSystem,
        "💎 Secret Cave Diamond: \"You already awakened this Diamond Shrine (Preview Only) in this session!\"",
        "level4_cave_shrine_claimed",
        5000
      );
      return true;
    }

    const profile = genesisRuntimeSession?.active ? genesisRuntimeSession.profile : null;
    const { equippedMatch, bagMatch } = findCheeseSpikedSecret(profile);

    if (!equippedMatch) {
      caveState.pendingShrineConfirm = false;
      const bagTip = bagMatch
        ? ` (I sense '${bagMatch.name}' Lv ${bagMatch.level} in your [I] Bag — press [I] to equip it!)`
        : "";
      showToastMsg(
        guiSystem,
        `💎 Secret Cave Diamond: "Equip your 'Cheese-Spiked Secret' in your [I] Bag and press [E] here to awaken the Diamond Shrine! (Client Preview)${bagTip}"`,
        "level4_cave_shrine_hint",
        7500
      );
      return true;
    }

    if (!caveState.pendingShrineConfirm) {
      caveState.pendingShrineConfirm = true;
      showToastMsg(
        guiSystem,
        `💎 Secret Cave Diamond: "Your '${equippedMatch.name}' (Lv ${equippedMatch.level}) resonates! Press [E] again to see the ${CAVE_SHOWER_REWARD_DSPOINC.toLocaleString()} dSPOINC preview. No dSPOINC is awarded."`,
        "level4_cave_shrine_confirm",
        7500
      );
      return true;
    }

    caveState.shrineClaimed = true;
    caveState.pendingShrineConfirm = false;
    if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
      try {
        audioSystem.playChestOpenSound();
      } catch (_err) {
        // Ignore audio errors
      }
    }
    showToastMsg(
      guiSystem,
      `💎 Secret Cave Diamond: "'${equippedMatch.name}' awakened the Shrine! ${CAVE_SHOWER_REWARD_DSPOINC.toLocaleString()} dSPOINC preview only; no dSPOINC was awarded."`,
      "level4_cave_shrine_reward",
      7000
    );
    return true;
  }

  const nearestBoss = findNearestLevel4CornerBoss(playerPos);
  if (!nearestBoss) {
    caveState.pendingUnlockConfirm = false;
    return false;
  }

  if (caveState.tunnelUnlocked) {
    showToastMsg(
      guiSystem,
      `🌀 ${nearestBoss.name}: "The East Wall Cheese Tunnel is already open! Head to the glowing East gate (Z=1000)!"`,
      "level4_boss1_tunnel_open",
      6000
    );
    return true;
  }

  const profile = genesisRuntimeSession?.active ? genesisRuntimeSession.profile : null;
  const { equippedMatch, bagMatch } = findCheeseSpikedSecret(profile);

  if (!equippedMatch) {
    caveState.pendingUnlockConfirm = false;
    const bagTip = bagMatch
      ? ` (I sense '${bagMatch.name}' Lv ${bagMatch.level} in your [I] Bag — press [I] to equip it!)`
      : "";
    showToastMsg(
      guiSystem,
      `🧀 ${nearestBoss.name}: "A secret Cheese Tunnel hides in the East Wall! Bring and equip 'Cheese-Spiked Secret' in your [I] Bag, then press [E] here to open it!${bagTip}"`,
      "level4_boss1_riddle_hint",
      8000
    );
    return true;
  }

  if (!caveState.pendingUnlockConfirm) {
    caveState.pendingUnlockConfirm = true;
    showToastMsg(
      guiSystem,
      `🧀 ${nearestBoss.name}: "Aha! You equipped '${equippedMatch.name}' (Lv ${equippedMatch.level})! Press [E] again to shatter the East Wall seal and open the Secret Cheese Tunnel!"`,
      "level4_boss1_confirm_unlock",
      7500
    );
    return true;
  }

  caveState.tunnelUnlocked = true;
  caveState.pendingUnlockConfirm = false;
  if (audioSystem && typeof audioSystem.playChestOpenSound === "function") {
    try {
      audioSystem.playChestOpenSound();
    } catch (_err) {
      // Ignore audio errors
    }
  }
  showToastMsg(
    guiSystem,
    `🌀 ${nearestBoss.name}: "The East Wall Cheese Tunnel is OPEN! Walk into the glowing East passage to enter the Secret Cave!"`,
    "level4_boss1_unlocked",
    7500
  );
  return true;
}

export function updateLevel4SecretCave({
  delta,
  scene,
  currentLevel,
  level4LevelId,
  level4Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem,
  inSlimeChamber = false,
  westTunnelUnlocked = false
}) {
  if (!caveState.built || inSlimeChamber || currentLevel !== level4LevelId || !playerCollider?.start || !playerCollider?.end) {
    return;
  }

  // Animate sliding East Wall Cheese Tunnel door
  if (caveState.tunnelDoorMesh && caveState.tunnelUnlocked && caveState.doorOpenProgress < 1) {
    caveState.doorOpenProgress = Math.min(1, caveState.doorOpenProgress + delta * 1.4);
    const baseDoorY = (caveState.origin?.y ?? 0) + 5;
    caveState.tunnelDoorMesh.position.y = baseDoorY + caveState.doorOpenProgress * 10.5;
    if (caveState.doorOpenProgress >= 1) {
      caveState.tunnelDoorMesh.visible = false;
    }
  }
  if (caveState.tunnelGlowMat) {
    caveState.tunnelGlowMat.opacity = caveState.tunnelUnlocked ? 0.55 : 0.12;
  }
  if (caveState.shrineCrystal && caveState.inCave) {
    caveState.caveTime += delta;
    const t = caveState.caveTime;
    caveState.shrineCrystal.rotation.y += delta * 1.5;
    caveState.shrineCrystal.position.y = CAVE_CENTER.y + 3.0 + Math.sin(t * 2.4) * 0.16;

    // Flickering cave crystal PointLights & synchronized emissive glow
    const shrinePulse = 3.0 + Math.sin(t * 3.8) * 0.45 + Math.sin(t * 9.5) * 0.2;
    if (caveState.shrineLight) {
      caveState.shrineLight.intensity = shrinePulse;
      caveState.shrineLight.position.y = caveState.shrineCrystal.position.y + 1.2;
    }
    if (caveState.shrineCrystalMat) {
      caveState.shrineCrystalMat.emissiveIntensity = 1.4 + shrinePulse * 0.25;
    }
    caveState.cornerCrystalLights.forEach((light, idx) => {
      const flicker = 2.1 + Math.sin(t * 4.2 + idx * 1.7) * 0.35 + Math.sin(t * 11.3 + idx) * 0.18;
      light.intensity = Math.max(0.8, flicker);
      const mat = caveState.cornerCrystalMats[idx];
      if (mat) {
        mat.emissiveIntensity = 1.1 + flicker * 0.35;
      }
    });
  }

  const center = new THREE.Vector3().lerpVectors(playerCollider.start, playerCollider.end, 0.5);
  const halfArena = caveState.arenaSize / 2;
  const ox = caveState.origin?.x ?? 0;
  const oz = caveState.origin?.z ?? 1000;

  if (!caveState.inCave) {
    const inTunnelLane = Math.abs(center.z - oz) <= 4.5;
    const minAllowedX = westTunnelUnlocked && inTunnelLane ? ox - halfArena - 2.5 : ox - halfArena + 1.2;
    const maxAllowedX = caveState.tunnelUnlocked && inTunnelLane ? ox + halfArena + 2.5 : ox + halfArena - 1.2;
    const clampedX = Math.max(minAllowedX, Math.min(maxAllowedX, center.x));
    const clampedZ = Math.max(oz - halfArena + 1.2, Math.min(oz + halfArena - 1.2, center.z));

    if (clampedX !== center.x || clampedZ !== center.z) {
      const dx = clampedX - center.x;
      const dz = clampedZ - center.z;
      playerCollider.start.x += dx;
      playerCollider.end.x += dx;
      playerCollider.start.z += dz;
      playerCollider.end.z += dz;
    }

    if (caveState.tunnelUnlocked && inTunnelLane && center.x >= ox + halfArena - 0.5) {
      triggerZeldaRoomTransition({
        enterCave: true,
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
    // Keep player inside 48x48 Secret Cave floor & walls
    const caveHalf = CAVE_SIZE / 2;
    const minX = CAVE_CENTER.x - caveHalf + 1.2;
    const maxX = CAVE_CENTER.x + caveHalf - 1.2;
    const minZ = CAVE_CENTER.z - caveHalf + 1.2;
    const maxZ = CAVE_CENTER.z + caveHalf - 1.2;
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

    // Solid cave floor safety clamp at Y = 0
    const minFootY = CAVE_CENTER.y + 0.05;
    if (playerCollider.start.y < minFootY) {
      const dy = minFootY - playerCollider.start.y;
      playerCollider.start.y += dy;
      playerCollider.end.y += dy;
      if (playerVelocity && playerVelocity.y < 0) playerVelocity.y = 0;
    }

    // West Return Portal check
    if (Math.abs(center.z - CAVE_CENTER.z) <= 4.0 && center.x <= CAVE_CENTER.x - caveHalf + 2.0) {
      triggerZeldaRoomTransition({
        enterCave: false,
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

export function clampLevel4ThirdPersonCamera(camera) {
  if (!caveState.built || !camera) return;
  const margin = 0.75;
  if (caveState.inCave) {
    const caveHalf = CAVE_SIZE / 2;
    camera.position.x = Math.max(CAVE_CENTER.x - caveHalf + margin, Math.min(CAVE_CENTER.x + caveHalf - margin, camera.position.x));
    camera.position.z = Math.max(CAVE_CENTER.z - caveHalf + margin, Math.min(CAVE_CENTER.z + caveHalf - margin, camera.position.z));
    camera.position.y = Math.min(CAVE_CENTER.y + CAVE_HEIGHT - margin, camera.position.y);
  } else if (caveState.origin) {
    const half = caveState.arenaSize / 2;
    camera.position.x = Math.max(caveState.origin.x - half + margin, Math.min(caveState.origin.x + half - margin, camera.position.x));
    camera.position.z = Math.max(caveState.origin.z - half + margin, Math.min(caveState.origin.z + half - margin, camera.position.z));
  }
}

export function enterLevel4SecretCaveDirectly({
  scene,
  level4Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  if (!caveState.built || caveState.inCave) return false;
  caveState.tunnelUnlocked = true;
  caveState.lastTransitionAt = 0;
  if (caveState.tunnelGlowMat) {
    caveState.tunnelGlowMat.opacity = 0.88;
  }
  triggerZeldaRoomTransition({
    enterCave: true,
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

export function disposeLevel4SecretCave(scene) {
  if (caveState.arenaGroup && caveState.arenaGroup.parent) {
    caveState.arenaGroup.parent.remove(caveState.arenaGroup);
  }
  if (caveState.caveGroup && scene) {
    scene.remove(caveState.caveGroup);
  }
  for (const geo of caveState.geometries) {
    try { geo.dispose(); } catch (_err) {}
  }
  for (const mat of caveState.materials) {
    try { mat.dispose(); } catch (_err) {}
  }
  if (caveState.fadeOverlay && caveState.fadeOverlay.parentNode) {
    caveState.fadeOverlay.parentNode.removeChild(caveState.fadeOverlay);
  }
  caveState.built = false;
  caveState.inCave = false;
  caveState.transitioning = false;
  caveState.arenaGroup = null;
  caveState.caveGroup = null;
  caveState.tunnelDoorMesh = null;
  caveState.tunnelGlowMat = null;
  caveState.shrineCrystal = null;
  caveState.fadeOverlay = null;
  caveState.geometries = [];
  caveState.materials = [];
}
