import * as THREE from "three";

/**
 * ============================================================================
 * LEVEL 4 — MULTI-PLATE ARENA HUNT, PARKOUR TERRACES & 8-WAVE ALIEN GAUNTLET
 * ============================================================================
 * Pure Lane A client module (strictly inside Level 4's existing 160×160 bounds:
 * origin = (0, 0, 1000), X ∈ [-80, +80], Z ∈ [920, 1080]).
 *
 * Avoids all existing Level 4 landmarks:
 * - Spawn: (0, 0, 950)
 * - Step 0 Cheese Trigger: (-20, 0.225, 970)
 * - Center Waypoint Portal: (0, 0, 1000)
 * - Exit Portal: (0, 5, 1060)
 * - Corner Bosses: (±70, 0, 930) & (±70, 0, 1070)
 * - East Secret Cave Tunnel (X = +80) & West Slime Tunnel (X = -80)
 * ============================================================================
 */

export const LEVEL4_PLATE_DEFINITIONS = Object.freeze([
  Object.freeze({
    plateIndex: 1,
    skillTier: 1,
    name: "Outpost Alpha",
    subtitle: "Alien Scouts & Mutoid Blobs",
    offsetX: 0,
    offsetZ: -28,
    plateTopY: 0.0,
    colorHex: 0x38bdf8,
    callout: "🛸 Plate 1/4 · Alien Scouts & Mutoid Blobs — Watch for amber melee lunges and basic plasma bolts!",
    waves: Object.freeze([
      Object.freeze({
        waveNumber: 1,
        hp: 1,
        hpOverrides: Object.freeze([1, 1, 1]),
        sizeMultiplier: 1.2,
        speedMultiplier: 1.0,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/Alien.gltf",
          "/textures/3d models/Monster 1/Blob/glTF/Alien.gltf",
          "/textures/3d models/Monster 1/Big/glTF/Frog.gltf"
        ])
      }),
      Object.freeze({
        waveNumber: 2,
        hp: 1,
        hpOverrides: Object.freeze([1, 1, 1]),
        sizeMultiplier: 1.15,
        speedMultiplier: 1.08,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/Ninja.gltf",
          "/textures/3d models/Monster 1/Blob/glTF/GreenSpikyBlob.gltf",
          "/textures/3d models/Monster 1/Big/glTF/Cactoro.gltf"
        ])
      })
    ])
  }),
  Object.freeze({
    plateIndex: 2,
    skillTier: 2,
    name: "East High-Ground Terrace",
    subtitle: "Alien Mind-Casters & Void Flyers",
    offsetX: 46,
    offsetZ: -12,
    plateTopY: 3.6,
    colorHex: 0xfacc15,
    callout: "🧪 Plate 2/4 · Alien Mind-Casters & Void Squidle Flyers — Enemies now juke your crosshair and lead shots!",
    waves: Object.freeze([
      Object.freeze({
        waveNumber: 3,
        hp: 2,
        hpOverrides: Object.freeze([2, 2, 2]),
        sizeMultiplier: 1.15,
        speedMultiplier: 1.16,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/BlueDemon.gltf",
          "/textures/3d models/Monster 1/Blob/glTF/Wizard.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Squidle.gltf"
        ])
      }),
      Object.freeze({
        waveNumber: 4,
        hp: 2,
        hpOverrides: Object.freeze([2, 2, 2]),
        sizeMultiplier: 1.15,
        speedMultiplier: 1.24,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/Dino.gltf",
          "/textures/3d models/Monster 1/Big/glTF/Alien.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Hywirl.gltf"
        ])
      })
    ])
  }),
  Object.freeze({
    plateIndex: 3,
    skillTier: 3,
    name: "West Canyon Bastion",
    subtitle: "Void Pack Ambush",
    offsetX: -48,
    offsetZ: 22,
    plateTopY: 4.8,
    colorHex: 0xc084fc,
    callout: "⚡ Plate 3/4 · Xeno Pack Hunters & Void Wraiths — Coordinated pincer flanks, terrace climbing & heavy knockback!",
    waves: Object.freeze([
      Object.freeze({
        waveNumber: 5,
        hp: 2,
        hpOverrides: Object.freeze([2, 2, 2]),
        sizeMultiplier: 1.2,
        speedMultiplier: 1.32,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/Orc_Skull.gltf",
          "/textures/3d models/Monster 1/Blob/glTF/Alien.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Ghost_Skull.gltf"
        ])
      }),
      Object.freeze({
        waveNumber: 6,
        hp: 2,
        hpOverrides: Object.freeze([3, 2, 2]),
        sizeMultiplier: 1.25,
        speedMultiplier: 1.38,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/Yeti.gltf",
          "/textures/3d models/Monster 1/Blob/glTF/Mushnub_Evolved.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Armabee.gltf"
        ])
      })
    ])
  }),
  Object.freeze({
    plateIndex: 4,
    skillTier: 4,
    name: "North Apex Altar",
    subtitle: "Evolved Alien Command",
    offsetX: 0,
    offsetZ: 41,
    plateTopY: 2.4,
    colorHex: 0xef4444,
    callout: "🔥 Plate 4/4 · APEX ALIEN COMMAND — Maximum AI Reflex, Dive-Bomb Swoops & Multi-Bolt Aerial Barrages!",
    waves: Object.freeze([
      Object.freeze({
        waveNumber: 7,
        hp: 3,
        hpOverrides: Object.freeze([3, 3, 3]),
        sizeMultiplier: 1.35,
        speedMultiplier: 1.48,
        isFinalWave: false,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Big/glTF/Demon.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Goleling_Evolved.gltf",
          "/textures/3d models/Monster 1/Big/glTF/MushroomKing.gltf"
        ])
      }),
      Object.freeze({
        waveNumber: 8,
        hp: 3,
        hpOverrides: Object.freeze([3, 3, 3]),
        sizeMultiplier: 1.65,
        speedMultiplier: 1.62,
        isFinalWave: true,
        monsters: Object.freeze([
          "/textures/3d models/Monster 1/Flying/glTF/Alpaking_Evolved.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Armabee_Evolved.gltf",
          "/textures/3d models/Monster 1/Flying/glTF/Dragon_Evolved.gltf"
        ])
      })
    ])
  })
]);

export const LEVEL4_WAVE_FLATTENED_QUEUE = Object.freeze(
  LEVEL4_PLATE_DEFINITIONS.flatMap((plate) => plate.waves.map((w) => w.monsters))
);

export const LEVEL4_SOLIDS_RELATIVE = Object.freeze([
  // Plate 2 East Parkour Steps -> Terrace (+46, -12, topY=3.6)
  Object.freeze({ id: "p2_step_a", dx: 30, dz: -24, w: 6, h: 1.2, d: 6, isPillar: false, color: 0x57534e }),
  Object.freeze({ id: "p2_step_b", dx: 37, dz: -18, w: 6, h: 2.4, d: 6, isPillar: false, color: 0x78716c }),
  Object.freeze({ id: "p2_terrace", dx: 46, dz: -12, w: 14, h: 3.6, d: 14, isPillar: false, color: 0x44403c }),

  // Plate 3 West Parkour Steps -> Bastion (-48, +22, topY=4.8)
  Object.freeze({ id: "p3_step_a", dx: -28, dz: 6, w: 6, h: 1.2, d: 6, isPillar: false, color: 0x57534e }),
  Object.freeze({ id: "p3_step_b", dx: -35, dz: 11, w: 6, h: 2.4, d: 6, isPillar: false, color: 0x78716c }),
  Object.freeze({ id: "p3_step_c", dx: -41, dz: 16, w: 6, h: 3.6, d: 6, isPillar: false, color: 0x6b7280 }),
  Object.freeze({ id: "p3_bastion", dx: -48, dz: 22, w: 14, h: 4.8, d: 14, isPillar: false, color: 0x3f3f46 }),

  // Plate 4 North Apex Altar Ramp -> Dais (0, +41, topY=2.4)
  Object.freeze({ id: "p4_step", dx: 0, dz: 32, w: 10, h: 1.2, d: 5, isPillar: false, color: 0x78716c }),
  Object.freeze({ id: "p4_altar", dx: 0, dz: 41, w: 16, h: 2.4, d: 12, isPillar: false, color: 0x292524 }),

  // 4 Tactical Cover Pillars (block enemy projectiles!)
  Object.freeze({ id: "pillar_nw", dx: -18, dz: -14, w: 3.6, h: 6.0, d: 3.6, isPillar: true, color: 0x52525b }),
  Object.freeze({ id: "pillar_ne", dx: 18, dz: -14, w: 3.6, h: 6.0, d: 3.6, isPillar: true, color: 0x52525b }),
  Object.freeze({ id: "pillar_sw", dx: -18, dz: 18, w: 3.6, h: 6.0, d: 3.6, isPillar: true, color: 0x52525b }),
  Object.freeze({ id: "pillar_se", dx: 18, dz: 18, w: 3.6, h: 6.0, d: 3.6, isPillar: true, color: 0x52525b }),

  // 2 Mid-Field Jump Pads (flanking center portal (0,0,1000))
  Object.freeze({ id: "jump_pad_w", dx: -12, dz: 2, w: 5, h: 1.4, d: 5, isPillar: false, color: 0x854d0e }),
  Object.freeze({ id: "jump_pad_e", dx: 12, dz: 2, w: 5, h: 1.4, d: 5, isPillar: false, color: 0x854d0e })
]);

export function getPlateDefinition(plateIndex) {
  const idx = Math.max(1, Math.min(4, Math.round(Number(plateIndex) || 1)));
  return LEVEL4_PLATE_DEFINITIONS[idx - 1];
}

export function getPlateForWave(waveNumber) {
  const w = Math.max(1, Math.min(8, Math.round(Number(waveNumber) || 1)));
  const plateIndex = Math.ceil(w / 2);
  return getPlateDefinition(plateIndex);
}

export function getWaveConfig(waveNumber) {
  const w = Math.max(1, Math.min(8, Math.round(Number(waveNumber) || 1)));
  for (const plate of LEVEL4_PLATE_DEFINITIONS) {
    for (const wave of plate.waves) {
      if (wave.waveNumber === w) return { ...wave, plate };
    }
  }
  return { ...LEVEL4_PLATE_DEFINITIONS[0].waves[0], plate: LEVEL4_PLATE_DEFINITIONS[0] };
}

export function computeLevel4ArenaWorldSolids(origin = { x: 0, y: 0, z: 1000 }) {
  const ox = origin.x || 0;
  const oy = origin.y || 0;
  const oz = origin.z || 1000;
  return LEVEL4_SOLIDS_RELATIVE.map((s) => ({
    id: s.id,
    isPillar: s.isPillar,
    minX: ox + s.dx - s.w * 0.5,
    maxX: ox + s.dx + s.w * 0.5,
    minZ: oz + s.dz - s.d * 0.5,
    maxZ: oz + s.dz + s.d * 0.5,
    bottomY: oy,
    topY: oy + s.h,
    centerX: ox + s.dx,
    centerZ: oz + s.dz,
    width: s.w,
    height: s.h,
    depth: s.d,
    color: s.color
  }));
}

export function buildLevel4MultiPlateArena({ group, origin, loadTexture }) {
  const ox = origin?.x ?? 0;
  const oy = origin?.y ?? 0;
  const oz = origin?.z ?? 1000;
  const arenaGroup = new THREE.Group();
  arenaGroup.name = "Level4MultiPlateArena";
  group.add(arenaGroup);

  const worldSolids = computeLevel4ArenaWorldSolids({ x: ox, y: oy, z: oz });
  const platforms = worldSolids.filter((s) => !s.isPillar);
  const pillars = worldSolids.filter((s) => s.isPillar);

  const stoneTex = typeof loadTexture === "function" ? loadTexture("textures/blocks/cheese-stone.png") : null;
  for (const solid of worldSolids) {
    const geo = new THREE.BoxGeometry(solid.width, solid.height, solid.depth);
    const mat = new THREE.MeshStandardMaterial({
      color: solid.color,
      map: stoneTex || null,
      roughness: solid.isPillar ? 0.85 : 0.72,
      metalness: 0.12
    });
    const mesh = new THREE.Mesh(geo, mat);
    mesh.position.set(solid.centerX, oy + solid.height * 0.5, solid.centerZ);
    mesh.receiveShadow = true;
    arenaGroup.add(mesh);

    // Gold trim lip on elevated platforms & steps for unmistakable sightlines
    if (!solid.isPillar) {
      const trimGeo = new THREE.BoxGeometry(solid.width + 0.18, 0.16, solid.depth + 0.18);
      const trimMat = new THREE.MeshStandardMaterial({
        color: 0xfacc15,
        emissive: 0xca8a04,
        emissiveIntensity: 0.35,
        roughness: 0.4
      });
      const trim = new THREE.Mesh(trimGeo, trimMat);
      trim.position.set(solid.centerX, oy + solid.height - 0.08, solid.centerZ);
      arenaGroup.add(trim);
    }
  }

  // 4 Interactive Plates + Sky Beacons
  const plates = [];
  for (const def of LEVEL4_PLATE_DEFINITIONS) {
    const px = ox + def.offsetX;
    const py = oy + def.plateTopY;
    const pz = oz + def.offsetZ;

    const plateMat = new THREE.MeshStandardMaterial({
      color: def.colorHex,
      emissive: def.colorHex,
      emissiveIntensity: 0.45,
      roughness: 0.3,
      metalness: 0.25
    });
    const plateMesh = new THREE.Mesh(new THREE.BoxGeometry(3.6, 0.32, 3.6), plateMat);
    const restY = py + 0.16;
    plateMesh.position.set(px, restY, pz);
    arenaGroup.add(plateMesh);

    const ringMat = new THREE.MeshBasicMaterial({
      color: def.colorHex,
      transparent: true,
      opacity: 0.85,
      side: THREE.DoubleSide
    });
    const ringMesh = new THREE.Mesh(new THREE.RingGeometry(2.0, 2.55, 24), ringMat);
    ringMesh.rotation.x = -Math.PI / 2;
    ringMesh.position.set(px, py + 0.06, pz);
    arenaGroup.add(ringMesh);

    const beaconMat = new THREE.MeshBasicMaterial({
      color: def.colorHex,
      transparent: true,
      opacity: 0.22,
      depthWrite: false
    });
    const beaconMesh = new THREE.Mesh(new THREE.CylinderGeometry(1.15, 2.0, 28, 16, 1, true), beaconMat);
    beaconMesh.position.set(px, py + 14.0, pz);
    beaconMesh.visible = false;
    arenaGroup.add(beaconMesh);

    plates.push({
      ...def,
      worldPos: new THREE.Vector3(px, py, pz),
      restY,
      pressedY: restY - 0.18,
      standTimer: 0,
      activated: false,
      cleared: false,
      plateMesh,
      plateMat,
      ringMesh,
      beaconMesh,
      beaconMat
    });
  }

  return {
    arenaGroup,
    origin: new THREE.Vector3(ox, oy, oz),
    worldSolids,
    platforms,
    pillars,
    plates,
    heartPickups: [],
    activeBeaconPlateIndex: null,
    time: 0
  };
}

export function setLevel4ActiveBeacon(arenaState, plateIndex) {
  if (!arenaState || !Array.isArray(arenaState.plates)) return;
  arenaState.activeBeaconPlateIndex = plateIndex;
  for (const plate of arenaState.plates) {
    const isTarget = plate.plateIndex === plateIndex;
    plate.beaconMesh.visible = isTarget;
    plate.ringMesh.visible = isTarget || !plate.cleared;
    plate.plateMat.emissiveIntensity = isTarget ? 1.15 : (plate.cleared ? 0.15 : 0.4);
    if (isTarget) {
      plate.activated = false;
      plate.standTimer = 0;
    }
  }
}

export function resetLevel4MultiPlateArena(arenaState) {
  if (!arenaState) return;
  arenaState.activeBeaconPlateIndex = null;
  for (const plate of arenaState.plates || []) {
    plate.standTimer = 0;
    plate.activated = false;
    plate.cleared = false;
    plate.plateMesh.position.y = plate.restY;
    plate.plateMat.emissiveIntensity = 0.4;
    plate.beaconMesh.visible = false;
    plate.ringMesh.visible = true;
  }
  for (const pickup of arenaState.heartPickups || []) {
    if (pickup.mesh?.parent) pickup.mesh.parent.remove(pickup.mesh);
  }
  arenaState.heartPickups = [];
}

export function resolveLevel4ArenaCollisions({
  arenaState,
  playerCollider,
  playerVelocity,
  playerRadius = 0.4,
  playerHeight = 1.8
}) {
  if (!arenaState || !Array.isArray(arenaState.worldSolids) || !playerCollider) {
    return { landedOnPlatform: false, supportY: null };
  }

  let landedOnPlatform = false;
  let supportY = null;
  const feetY = playerCollider.start.y - playerRadius;
  const headY = playerCollider.end.y + playerRadius;

  for (const solid of arenaState.worldSolids) {
    const minX = solid.minX - playerRadius;
    const maxX = solid.maxX + playerRadius;
    const minZ = solid.minZ - playerRadius;
    const maxZ = solid.maxZ + playerRadius;

    const withinXZ =
      playerCollider.start.x > minX &&
      playerCollider.start.x < maxX &&
      playerCollider.start.z > minZ &&
      playerCollider.start.z < maxZ;

    if (!withinXZ) continue;

    // 1. Landing on top surface (with generous step-up tolerance for smooth jumping/walking)
    const verticalAboveTop = feetY - solid.topY;
    if (verticalAboveTop >= -0.78 && verticalAboveTop <= 0.14 && playerVelocity.y <= 0.5) {
      const targetStartY = solid.topY + playerRadius;
      playerCollider.start.y = targetStartY;
      playerCollider.end.y = targetStartY + playerHeight;
      playerVelocity.y = Math.max(0, playerVelocity.y);
      landedOnPlatform = true;
      supportY = solid.topY;
      continue;
    }

    // 2. Side wall push-out when intersecting the vertical volume of the terrace/pillar
    if (feetY < solid.topY - 0.12 && headY > solid.bottomY) {
      const penLeft = Math.abs(playerCollider.start.x - minX);
      const penRight = Math.abs(maxX - playerCollider.start.x);
      const penBack = Math.abs(playerCollider.start.z - minZ);
      const penFront = Math.abs(maxZ - playerCollider.start.z);
      const minPen = Math.min(penLeft, penRight, penBack, penFront);
      if (minPen === penLeft) {
        playerCollider.start.x = minX;
        playerCollider.end.x = minX;
        playerVelocity.x = Math.min(0, playerVelocity.x);
      } else if (minPen === penRight) {
        playerCollider.start.x = maxX;
        playerCollider.end.x = maxX;
        playerVelocity.x = Math.max(0, playerVelocity.x);
      } else if (minPen === penBack) {
        playerCollider.start.z = minZ;
        playerCollider.end.z = minZ;
        playerVelocity.z = Math.min(0, playerVelocity.z);
      } else {
        playerCollider.start.z = maxZ;
        playerCollider.end.z = maxZ;
        playerVelocity.z = Math.max(0, playerVelocity.z);
      }
    }
  }

  return { landedOnPlatform, supportY };
}

export function spawnPlateHeartPickup(arenaState, plateIndex, healAmount = 45) {
  if (!arenaState?.arenaGroup) return null;
  const plate = arenaState.plates.find((p) => p.plateIndex === plateIndex);
  if (!plate) return null;

  const pickupGroup = new THREE.Group();
  const mat = new THREE.MeshStandardMaterial({
    color: 0xf43f5e,
    emissive: 0xe11d48,
    emissiveIntensity: 0.9,
    roughness: 0.25,
    metalness: 0.2
  });
  const core = new THREE.Mesh(new THREE.OctahedronGeometry(0.65, 0), mat);
  pickupGroup.add(core);
  const halo = new THREE.Mesh(
    new THREE.TorusGeometry(0.95, 0.08, 8, 24),
    new THREE.MeshBasicMaterial({ color: 0xfef08a, transparent: true, opacity: 0.85 })
  );
  pickupGroup.add(halo);

  const baseY = plate.worldPos.y + 1.5;
  pickupGroup.position.set(plate.worldPos.x, baseY, plate.worldPos.z);
  arenaState.arenaGroup.add(pickupGroup);

  const entry = {
    mesh: pickupGroup,
    baseY,
    healAmount,
    collected: false
  };
  arenaState.heartPickups.push(entry);
  return entry;
}

export function updateLevel4MultiPlateArena({
  arenaState,
  delta,
  playerPosition,
  awaitingPlate = false,
  targetPlateIndex = 1,
  onPlateActivated = null,
  onHeartCollected = null
}) {
  if (!arenaState) return;
  const dt = Math.min(0.05, Math.max(0.001, delta));
  arenaState.time += dt;

  // Animate active sky beacon & handle plate trigger
  for (const plate of arenaState.plates) {
    const isTarget = awaitingPlate && plate.plateIndex === targetPlateIndex;
    if (isTarget) {
      plate.beaconMesh.visible = true;
      plate.beaconMat.opacity = 0.16 + Math.sin(arenaState.time * 4.2) * 0.08;
      plate.ringMesh.scale.setScalar(1.0 + Math.sin(arenaState.time * 3.8) * 0.12);
      plate.plateMat.emissiveIntensity = 0.85 + Math.sin(arenaState.time * 5.0) * 0.35;

      if (playerPosition) {
        const dx = playerPosition.x - plate.worldPos.x;
        const dz = playerPosition.z - plate.worldPos.z;
        const dy = Math.abs(playerPosition.y - (plate.worldPos.y + 0.9));
        const onPlate = Math.hypot(dx, dz) <= 2.6 && dy <= 1.9;
        if (onPlate) {
          plate.standTimer += dt;
          plate.plateMesh.position.y += (plate.pressedY - plate.plateMesh.position.y) * Math.min(1, dt * 10);
          if (plate.standTimer >= 0.65 && !plate.activated) {
            plate.activated = true;
            plate.beaconMesh.visible = false;
            plate.plateMat.emissiveIntensity = 0.3;
            if (typeof onPlateActivated === "function") {
              onPlateActivated(plate);
            }
          }
        } else {
          plate.standTimer = Math.max(0, plate.standTimer - dt * 0.8);
          plate.plateMesh.position.y += (plate.restY - plate.plateMesh.position.y) * Math.min(1, dt * 8);
        }
      }
    } else {
      plate.beaconMesh.visible = false;
      plate.ringMesh.scale.setScalar(1.0);
      plate.plateMesh.position.y += (plate.restY - plate.plateMesh.position.y) * Math.min(1, dt * 8);
    }
  }

  // Update floating heart recovery pickups
  arenaState.heartPickups = arenaState.heartPickups.filter((pickup) => {
    if (!pickup || pickup.collected || !pickup.mesh?.parent) return false;
    pickup.mesh.rotation.y += dt * 2.4;
    pickup.mesh.position.y = pickup.baseY + Math.sin(arenaState.time * 3.5) * 0.25;

    if (playerPosition) {
      const dist = pickup.mesh.position.distanceTo(playerPosition);
      if (dist <= 2.4) {
        pickup.collected = true;
        pickup.mesh.parent.remove(pickup.mesh);
        if (typeof onHeartCollected === "function") {
          onHeartCollected(pickup.healAmount);
        }
        return false;
      }
    }
    return true;
  });
}

export function getPlateFlankSpawnPositions({
  plateIndex = 1,
  origin = { x: 0, y: 0, z: 1000 },
  arenaSize = 160,
  count = 3,
  pillars = [],
  rng = Math.random
}) {
  const plate = getPlateDefinition(plateIndex);
  const ox = origin.x || 0;
  const oy = origin.y || 0;
  const oz = origin.z || 1000;
  const plateX = ox + plate.offsetX;
  const plateZ = oz + plate.offsetZ;

  const halfSafe = arenaSize * 0.5 - 12;
  const minX = ox - halfSafe;
  const maxX = ox + halfSafe;
  const minZ = oz - halfSafe;
  const maxZ = oz + halfSafe;

  // Bias flank arcs toward open arena center so spawns never clip behind corner walls
  const toCenterAngle = Math.atan2(oz - plateZ, ox - plateX);
  const arcSpread = Math.PI * 1.15;
  const positions = [];

  for (let i = 0; i < count; i += 1) {
    const slotFrac = count === 1 ? 0 : (i / (count - 1)) - 0.5;
    const angle = toCenterAngle + slotFrac * arcSpread + (rng() - 0.5) * 0.35;
    const dist = 19 + rng() * 11;
    let sx = Math.max(minX, Math.min(maxX, plateX + Math.cos(angle) * dist));
    let sz = Math.max(minZ, Math.min(maxZ, plateZ + Math.sin(angle) * dist));

    for (const p of pillars) {
      if (sx > p.minX - 1.5 && sx < p.maxX + 1.5 && sz > p.minZ - 1.5 && sz < p.maxZ + 1.5) {
        sx = Math.max(minX, Math.min(maxX, p.maxX + 2.5));
      }
    }
    positions.push({ x: sx, y: oy, z: sz });
  }
  return positions;
}

export function doesPointHitArenaPillar(point, arenaState, padding = 0.25) {
  if (!point || !arenaState?.worldSolids) return false;
  for (const solid of arenaState.worldSolids) {
    if (
      point.x >= solid.minX - padding &&
      point.x <= solid.maxX + padding &&
      point.z >= solid.minZ - padding &&
      point.z <= solid.maxZ + padding &&
      point.y >= solid.bottomY &&
      point.y <= solid.topY + padding
    ) {
      return true;
    }
  }
  return false;
}
