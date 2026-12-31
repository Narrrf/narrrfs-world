import * as THREE from "three";
import { createTutorialLessonController } from "../systems/tutorial-lesson-modal.js?v=2026-12-30-lessons-v1";

/**
 * Level 5 — Wall-Climb Progression Gate, Signed Climb Trial Tower & Mastery Tutorial.
 *
 * - Keeps Wall-Climbing strictly OFF before Level 5 until mastered.
 * - Upon arriving in Level 5 ("Cheese Metro Walk"), climbing is unlocked for the
 *   32 big city towers (outer cheese border walls, central LEVEL glyphs, and
 *   cross-avenue arches remain strictly non-climbable).
 * - Places a high-visibility signpost, animated upward chevron plaques, and a
 *   Golden Rooftop Mastery Beacon on the NW inner tower (-46, -46, top Y = 25.3).
 * - Climbing to the top of any Level 5 big tower (or pressing [E] at the rooftop
 *   beacon) permanently unlocks Wall-Climbing for the rest of the session and
 *   opens a 2-step Sanctuary-style Mastery tutorial pop-up.
 */

const TOWER_CENTER = { x: -46, z: -46 };
const TOWER_HALF = 11.0; // 22×22 tower footprint
const ROOF_TOP_Y = 25.3; // 0.5 ground + 24 tower + 0.8 golden cap

const SIGN_POS = { x: -33.2, y: 0.55, z: -33.2 };
const SIGN_INTERACT_RADIUS = 8.0;

const BEACON_POS = { x: TOWER_CENTER.x, y: ROOF_TOP_Y, z: TOWER_CENTER.z };
const BEACON_INTERACT_RADIUS = 7.0;

const CLIMB_TUTORIAL_STEPS = [
  {
    badge: "🧗 LEVEL 5 · NEW ABILITY UNLOCKED",
    title: "Wall Climbing Mastered!",
    body: "You scaled the Cheese Metro tower and unlocked Wall Climbing from now on! Walk straight into any big tower wall and hold [W] (or push forward) to climb up, hold [S] to climb down, or press [Space] to jump off."
  },
  {
    badge: "🏰 HIGH GROUND, SECRETS & FUTURE SPELLS",
    title: "Explore Rooftops & Upcoming Trials",
    body: "Use your new Wall-Climb skill to reach high rooftops, spot hidden switches, and uncover secret sub-rooms across Level 5 and future worlds. Keep exploring — deeper riddles and arcane Spells await!"
  }
];

const climbLessonModal = createTutorialLessonController({
  id: "level5ClimbTutorialOverlay",
  doneLabel: "✅ Got It — Wall-Climb Unlocked!"
});

const state = {
  built: false,
  climbMastered: false,
  autoPopupShown: false,
  rootGroup: null,
  beaconCrystal: null,
  chevronMats: [],
  geometries: [],
  materials: [],
  textures: [],
  time: 0
};

function trackGeo(g) {
  state.geometries.push(g);
  return g;
}

function trackMat(m) {
  state.materials.push(m);
  return m;
}

function trackTex(t) {
  state.textures.push(t);
  return t;
}

function playSound(audioSystem, name) {
  try {
    if (audioSystem && typeof audioSystem.playSound === "function") {
      audioSystem.playSound(name);
    }
  } catch {
    // Non-critical audio fallback
  }
}

function showToast(guiSystem, msg, id, duration = 6000) {
  try {
    if (guiSystem && typeof guiSystem.showRiddleToast === "function") {
      guiSystem.showRiddleToast(msg, { id, duration });
    } else if (typeof window !== "undefined" && typeof window.showRiddleToast === "function") {
      window.showRiddleToast(msg, { id, duration });
    }
  } catch {
    // Non-critical toast fallback
  }
}

export function isWallClimbMastered() {
  return Boolean(state.climbMastered);
}

export function markWallClimbMastered() {
  state.climbMastered = true;
}

export function resetWallClimbMasteryForTest() {
  state.climbMastered = false;
  state.autoPopupShown = false;
}

/**
 * Climbing progression gate:
 * - Once mastered, climbing is enabled everywhere ("from now on").
 * - Before mastery, climbing is strictly OFF on Levels 1–4.
 * - Allowed on Level 5, Level 6, and future WORLD_* maps so the player can climb the Level 5 towers.
 */
export function isWallClimbAllowedForLevel(currentLevel, levelIds = {}) {
  if (state.climbMastered) {
    return true;
  }
  const lvl = String(currentLevel || "");
  if (
    lvl === levelIds.LEVEL1 ||
    lvl === levelIds.LEVEL2 ||
    lvl === levelIds.LEVEL3 ||
    lvl === levelIds.LEVEL4
  ) {
    return false;
  }
  return true;
}

/**
 * Returns true strictly inside the 32 Cheese Metro big-tower quadrants.
 * Excludes central LEVEL glyph ring (r <= 25), cross-avenue arches (|x| < 16 or |z| < 16),
 * and outer cheese border walls (±135).
 */
export function isLevel5ClimbableTowerPoint(x, z) {
  const ax = Math.abs(Number(x));
  const az = Math.abs(Number(z));
  return ax >= 33.5 && ax <= 131.5 && az >= 33.5 && az <= 131.5;
}

function createSignCanvasTexture() {
  if (typeof document === "undefined") return null;
  const canvas = document.createElement("canvas");
  canvas.width = 640;
  canvas.height = 360;
  const ctx = canvas.getContext("2d");
  if (!ctx) return null;

  // Background gradient
  const bg = ctx.createLinearGradient(0, 0, 640, 360);
  bg.addColorStop(0, "#0f172a");
  bg.addColorStop(1, "#1e293b");
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, 640, 360);

  // Outer golden border
  ctx.strokeStyle = "#facc15";
  ctx.lineWidth = 10;
  ctx.strokeRect(10, 10, 620, 340);

  // Top gold pill
  ctx.fillStyle = "#facc15";
  ctx.fillRect(150, 36, 340, 46);
  ctx.fillStyle = "#0f172a";
  ctx.font = "bold 24px system-ui, -apple-system, sans-serif";
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";
  ctx.fillText("🧗 LEVEL 5 · NEW SKILL", 320, 59);

  // Headline
  ctx.fillStyle = "#fef08a";
  ctx.font = "bold 46px system-ui, -apple-system, sans-serif";
  ctx.fillText("WALL-CLIMB TRIAL", 320, 145);

  // Instruction
  ctx.fillStyle = "#f8fafc";
  ctx.font = "600 30px system-ui, -apple-system, sans-serif";
  ctx.fillText("Walk into Tower Wall & Hold [W]", 320, 224);

  // Cyan footer
  ctx.fillStyle = "#38bdf8";
  ctx.font = "bold 26px system-ui, -apple-system, sans-serif";
  ctx.fillText("Climb to the Golden Rooftop Beacon!", 320, 294);

  const tex = new THREE.CanvasTexture(canvas);
  tex.needsUpdate = true;
  return trackTex(tex);
}

function createChevronCanvasTexture() {
  if (typeof document === "undefined") return null;
  const canvas = document.createElement("canvas");
  canvas.width = 160;
  canvas.height = 160;
  const ctx = canvas.getContext("2d");
  if (!ctx) return null;

  ctx.clearRect(0, 0, 160, 160);
  ctx.strokeStyle = "#fef08a";
  ctx.lineWidth = 22;
  ctx.lineCap = "round";
  ctx.lineJoin = "round";

  ctx.beginPath();
  ctx.moveTo(28, 114);
  ctx.lineTo(80, 48);
  ctx.lineTo(132, 114);
  ctx.stroke();

  const tex = new THREE.CanvasTexture(canvas);
  tex.needsUpdate = true;
  return trackTex(tex);
}

function buildClimbTrialProps(level5Group) {
  if (!level5Group || state.built) return;

  const grp = new THREE.Group();
  grp.name = "Level5_ClimbTrialGroup";

  // --- 1. Ground Corner Signpost facing spawn (0, 0, 0) ---
  const signGroup = new THREE.Group();
  signGroup.position.set(SIGN_POS.x, SIGN_POS.y, SIGN_POS.z);
  signGroup.rotation.y = Math.PI / 4; // faces (+X, +Z) directly toward central spawn plaza

  const postMat = trackMat(new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.7, metalness: 0.3 }));
  const frameMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0xfacc15,
      emissive: new THREE.Color(0xca8a04),
      emissiveIntensity: 0.45,
      roughness: 0.35
    })
  );

  const postGeo = trackGeo(new THREE.BoxGeometry(0.32, 4.6, 0.32));
  const leftPost = new THREE.Mesh(postGeo, postMat);
  leftPost.position.set(-2.1, 2.3, 0);
  const rightPost = new THREE.Mesh(postGeo, postMat);
  rightPost.position.set(2.1, 2.3, 0);
  signGroup.add(leftPost, rightPost);

  const frameBox = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(5.9, 3.5, 0.24)), frameMat);
  frameBox.position.set(0, 3.4, 0);
  signGroup.add(frameBox);

  const signTex = createSignCanvasTexture();
  const faceMat = trackMat(
    new THREE.MeshBasicMaterial({
      map: signTex || null,
      color: signTex ? 0xffffff : 0x0f172a
    })
  );
  const faceGeo = trackGeo(new THREE.PlaneGeometry(5.6, 3.2));
  const frontFace = new THREE.Mesh(faceGeo, faceMat);
  frontFace.position.set(0, 3.4, 0.14);
  const backFace = new THREE.Mesh(faceGeo, faceMat);
  backFace.position.set(0, 3.4, -0.14);
  backFace.rotation.y = Math.PI;
  signGroup.add(frontFace, backFace);

  const signLight = new THREE.PointLight(0xfacc15, 2.4, 22);
  signLight.position.set(0, 3.8, 1.5);
  signGroup.add(signLight);

  grp.add(signGroup);

  // --- 2. Animated Upward Wall Chevron Rungs on NW Tower (-46, -46) ---
  state.chevronMats = [];
  const chevTex = createChevronCanvasTexture();
  const chevGeo = trackGeo(new THREE.PlaneGeometry(3.2, 3.2));
  const chevHeights = [4.0, 8.5, 13.0, 17.5, 22.0];

  chevHeights.forEach((cy, idx) => {
    const mat = trackMat(
      new THREE.MeshStandardMaterial({
        color: 0xfacc15,
        emissive: new THREE.Color(0xf59e0b),
        emissiveIntensity: 0.9,
        map: chevTex || null,
        transparent: true,
        opacity: 0.95,
        alphaTest: chevTex ? 0.1 : 0,
        side: THREE.DoubleSide
      })
    );
    state.chevronMats.push({ mat, phase: idx });

    // East face (facing +X toward spawn)
    const eastChev = new THREE.Mesh(chevGeo, mat);
    eastChev.position.set(TOWER_CENTER.x + TOWER_HALF + 0.18, cy, TOWER_CENTER.z);
    eastChev.rotation.y = Math.PI / 2;
    grp.add(eastChev);

    // South face (facing +Z toward spawn)
    const southChev = new THREE.Mesh(chevGeo, mat);
    southChev.position.set(TOWER_CENTER.x, cy, TOWER_CENTER.z + TOWER_HALF + 0.18);
    grp.add(southChev);
  });

  // --- 3. Golden Rooftop Mastery Beacon (-46, 25.3, -46) ---
  const pedestal = new THREE.Mesh(
    trackGeo(new THREE.CylinderGeometry(1.8, 2.3, 1.0, 8)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 }))
  );
  pedestal.position.set(BEACON_POS.x, BEACON_POS.y + 0.5, BEACON_POS.z);
  grp.add(pedestal);

  const halo = new THREE.Mesh(
    trackGeo(new THREE.RingGeometry(2.1, 2.7, 24)),
    trackMat(new THREE.MeshBasicMaterial({ color: 0xfacc15, side: THREE.DoubleSide, transparent: true, opacity: 0.85 }))
  );
  halo.rotation.x = -Math.PI / 2;
  halo.position.set(BEACON_POS.x, BEACON_POS.y + 0.06, BEACON_POS.z);
  grp.add(halo);

  const crystal = new THREE.Mesh(
    trackGeo(new THREE.OctahedronGeometry(1.15, 0)),
    trackMat(
      new THREE.MeshStandardMaterial({
        color: 0xfef08a,
        emissive: new THREE.Color(0xf59e0b),
        emissiveIntensity: 1.6,
        roughness: 0.2,
        metalness: 0.35
      })
    )
  );
  crystal.position.set(BEACON_POS.x, BEACON_POS.y + 2.3, BEACON_POS.z);
  grp.add(crystal);
  state.beaconCrystal = crystal;

  const skyBeam = new THREE.Mesh(
    trackGeo(new THREE.CylinderGeometry(0.35, 0.35, 18, 12, 1, true)),
    trackMat(
      new THREE.MeshBasicMaterial({
        color: 0xfacc15,
        transparent: true,
        opacity: 0.22,
        side: THREE.DoubleSide,
        depthWrite: false
      })
    )
  );
  skyBeam.position.set(BEACON_POS.x, BEACON_POS.y + 9.0, BEACON_POS.z);
  grp.add(skyBeam);

  const beaconLight = new THREE.PointLight(0xfef08a, 3.0, 32);
  beaconLight.position.set(BEACON_POS.x, BEACON_POS.y + 3.2, BEACON_POS.z);
  grp.add(beaconLight);

  level5Group.add(grp);
  state.rootGroup = grp;
  state.built = true;
}

export function openLevel5ClimbTutorialModal(onCloseRestorePointerLock) {
  climbLessonModal.open(CLIMB_TUTORIAL_STEPS, {
    onClose: typeof onCloseRestorePointerLock === "function" ? onCloseRestorePointerLock : null
  });
}

export function updateLevel5ClimbTrial({
  delta = 0.016,
  currentLevel,
  level5LevelId,
  level5Group,
  level5Built,
  playerCollider,
  guiSystem,
  audioSystem,
  isWarping = false,
  onRequestRelock = null
}) {
  if (currentLevel !== level5LevelId || isWarping) {
    if (climbLessonModal.isOpen()) {
      climbLessonModal.close();
    }
    return;
  }

  if (level5Built && level5Group && !state.built) {
    buildClimbTrialProps(level5Group);
  }
  if (!state.built) return;

  state.time += Math.min(Number(delta) || 0.016, 0.1);

  if (state.beaconCrystal) {
    state.beaconCrystal.rotation.y += (Number(delta) || 0.016) * 1.4;
    state.beaconCrystal.position.y = BEACON_POS.y + 2.3 + Math.sin(state.time * 2.5) * 0.22;
  }

  for (const item of state.chevronMats) {
    const wave = 0.5 + 0.5 * Math.sin(state.time * 3.8 - item.phase * 1.05);
    item.mat.emissiveIntensity = 0.4 + wave * 1.2;
  }

  if (!state.autoPopupShown && playerCollider?.start && playerCollider?.end) {
    const feetY = playerCollider.start.y;
    const px = (playerCollider.start.x + playerCollider.end.x) * 0.5;
    const pz = (playerCollider.start.z + playerCollider.end.z) * 0.5;
    if (feetY >= 24.0 && isLevel5ClimbableTowerPoint(px, pz)) {
      state.autoPopupShown = true;
      state.climbMastered = true;
      playSound(audioSystem, "unlock");
      showToast(
        guiSystem,
        "🧗 Wall-Climb Skill Unlocked! You can now climb tower walls from now on!",
        "l5_climb_unlocked",
        6500
      );
      openLevel5ClimbTutorialModal(onRequestRelock);
    }
  }
}

export function getLevel5ClimbTrialPrompt({ currentLevel, level5LevelId, playerPos }) {
  if (currentLevel !== level5LevelId || !state.built || !playerPos || climbLessonModal.isOpen()) {
    return null;
  }
  const signDist = Math.hypot(playerPos.x - SIGN_POS.x, playerPos.z - SIGN_POS.z);
  if (signDist <= SIGN_INTERACT_RADIUS && playerPos.y < 10) {
    return state.climbMastered
      ? "🧗 Press [E] Review Wall-Climb Mastery Guide"
      : "🧗 Press [E] Read Wall-Climb Sign — Hold [W] Against the Tower Wall to Climb Up!";
  }
  const beaconDist = Math.hypot(playerPos.x - BEACON_POS.x, playerPos.z - BEACON_POS.z);
  if (beaconDist <= BEACON_INTERACT_RADIUS && playerPos.y >= 22) {
    return "🏆 Press [E] Open Wall-Climb Mastery Guide";
  }
  return null;
}

export function tryInteractLevel5ClimbTrial({
  currentLevel,
  level5LevelId,
  playerPos,
  guiSystem,
  audioSystem,
  onRequestRelock = null
}) {
  if (currentLevel !== level5LevelId || !state.built || !playerPos) {
    return false;
  }
  const signDist = Math.hypot(playerPos.x - SIGN_POS.x, playerPos.z - SIGN_POS.z);
  if (signDist <= SIGN_INTERACT_RADIUS && playerPos.y < 10) {
    if (!state.climbMastered) {
      playSound(audioSystem, "step");
      showToast(
        guiSystem,
        "🧗 Walk straight into the glowing tower wall right behind this sign and hold [W] to climb all the way to the Golden Rooftop Beacon!",
        "l5_climb_sign_hint",
        6500
      );
      return true;
    }
    openLevel5ClimbTutorialModal(onRequestRelock);
    return true;
  }
  const beaconDist = Math.hypot(playerPos.x - BEACON_POS.x, playerPos.z - BEACON_POS.z);
  if (beaconDist <= BEACON_INTERACT_RADIUS && playerPos.y >= 22) {
    state.climbMastered = true;
    openLevel5ClimbTutorialModal(onRequestRelock);
    return true;
  }
  return false;
}

export function disposeLevel5ClimbTrial() {
  climbLessonModal.dispose();
  if (state.rootGroup && state.rootGroup.parent) {
    state.rootGroup.parent.remove(state.rootGroup);
  }
  for (const g of state.geometries) g?.dispose?.();
  for (const m of state.materials) m?.dispose?.();
  for (const t of state.textures) t?.dispose?.();
  state.geometries = [];
  state.materials = [];
  state.textures = [];
  state.chevronMats = [];
  state.beaconCrystal = null;
  state.rootGroup = null;
  state.built = false;
}
