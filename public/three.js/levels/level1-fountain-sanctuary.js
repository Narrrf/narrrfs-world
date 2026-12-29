import * as THREE from "three";
import { CUSTOM_SUBROOM_REGIONS } from "../systems/world-coordinate-registry.js?v=2026-12-30-coord-v1";

/**
 * Level 1 Extra Push-Block Door & Double-Size Welcome Fountain Sanctuary.
 * Side Mission: LEVEL1_FOUNTAIN_SANCTUARY_01
 *
 * - Adds a standalone extra push-block + glowing target pad + sealed stone temple door
 *   in Level 1's open West courtyard (does not affect existing Level 1 Riddles #1–#3).
 * - Pushing the stone block onto the target pad slides the temple door open and activates
 *   the glowing cyan Entry Portal into the double-size (112x112) Welcome Fountain Sanctuary.
 * - Inside the sanctuary: a shining central fountain surrounded by stone blocks. Pressing [E]
 *   opens a clickable "Welcome to Narrrfs World" tutorial and triggers the Option A live
 *   reward endpoint (/api/user/claim-level1-fountain-reward.php):
 *     • < 2 owned #62 · Gold -> grants #62 · Gold Genetic Item
 *     • >= 2 owned #62 · Gold -> grants +50,000 dSPOINC compensation
 */

const SANCTUARY_CENTER = CUSTOM_SUBROOM_REGIONS.LEVEL1_FOUNTAIN_SANCTUARY_01;
const SANCTUARY_SIZE = 112; // Double-size (2x 56x56)
const SANCTUARY_HEIGHT = 22;

// Level 1 outdoor coordinates (Level 1 origin is 60, 1, 60; spawn is 60, 2.5, 15)
const OUTDOOR_BLOCK_START = { x: 35.0, y: 2.0, z: 45.0 };
const OUTDOOR_PAD_POS = { x: 27.5, y: 1.08, z: 45.0 };
const OUTDOOR_DOOR_POS = { x: 22.5, y: 1.0, z: 45.0 };
const OUTDOOR_RETURN_POS = { x: 26.5, y: 2.5, z: 45.0 };

const FOUNTAIN_INTERACT_RADIUS = 6.2;
const PAD_SNAP_RADIUS = 1.85;
const PUSH_TRIGGER_RADIUS = 1.95;

const TUTORIAL_STEPS = [
  {
    badge: "STEP 1 OF 3 · WELCOME",
    title: "⛲ Welcome to Narrrfs World — First Riddle Room!",
    body: "You unlocked the secret Golden Cheese Fountain by solving a temple block-push puzzle. Every main level hides secret doors, guardians, and bonus rooms like this one!"
  },
  {
    badge: "STEP 2 OF 3 · CONTROLS & COMBAT",
    title: "🐭 Move, Jump-Stomp & [E] Cheese Pulse",
    body: "Use WASD to move and Space to jump (stomp enemies from above!). Press [E] near levers, guardians, shrines, and fountains to interact — or unleash a Cheese Pulse attack in combat."
  },
  {
    badge: "STEP 3 OF 3 · GENETIC BAG & SECRET DOORS",
    title: "🧬 [I] Genetic Bag & Secret Temple Doors",
    body: "Press [I] anytime to open your Genetic Bag! Equipping Genetic Items (like #62 · Gold) unlocks secret doors, hidden chambers, and shrine bonuses across all 6 levels. Walk into the cyan Return Portal behind you to go back to Level 1!"
  }
];

let state = {
  built: false,
  inRoom: false,
  transitioning: false,
  lastTransitionAt: 0,
  doorUnlocked: false,
  doorOpenProgress: 0,
  tutorialOpen: false,
  tutorialStep: 0,
  claiming: false,
  claimed: false,
  outdoorGroup: null,
  roomGroup: null,
  pushBlockMesh: null,
  pushBlockVel: new THREE.Vector3(),
  padRingMat: null,
  doorSlabMesh: null,
  portalGlowMat: null,
  fountainWaterMat: null,
  fountainLight: null,
  particles: [],
  roomTime: 0,
  savedFog: null,
  fadeOverlay: null,
  tutorialOverlay: null,
  geometries: [],
  materials: []
};

function trackGeo(g) {
  state.geometries.push(g);
  return g;
}

function trackMat(m) {
  state.materials.push(m);
  return m;
}

function showToast(guiSystem, msg, id, duration = 6500) {
  const fn =
    (guiSystem && typeof guiSystem.showRiddleToast === "function"
      ? guiSystem.showRiddleToast.bind(guiSystem)
      : null) ||
    (typeof window !== "undefined" && typeof window.showRiddleToast === "function"
      ? window.showRiddleToast
      : null);
  if (fn) {
    fn(msg, { id, duration });
  }
}

function playSound(audioSystem, type) {
  if (!audioSystem) return;
  if (type === "unlock" && typeof audioSystem.playRiddleCompleteSound === "function") {
    audioSystem.playRiddleCompleteSound();
  } else if (type === "step" && typeof audioSystem.playRiddleStepSound === "function") {
    audioSystem.playRiddleStepSound();
  }
}

function ensureFadeOverlay() {
  if (state.fadeOverlay || typeof document === "undefined") return state.fadeOverlay;
  const el = document.createElement("div");
  el.id = "level1FountainFadeOverlay";
  el.style.cssText = [
    "position:fixed",
    "inset:0",
    "background:#050814",
    "opacity:0",
    "pointer-events:none",
    "transition:opacity 0.28s ease",
    "z-index:9998"
  ].join(";");
  document.body.appendChild(el);
  state.fadeOverlay = el;
  return el;
}

function teleportPlayer(playerCollider, playerVelocity, x, y, z) {
  if (playerVelocity) {
    playerVelocity.set(0, 0, 0);
  }
  if (playerCollider && playerCollider.start && playerCollider.end) {
    const height = playerCollider.end.y - playerCollider.start.y;
    playerCollider.start.set(x, y, z);
    playerCollider.end.set(x, y + height, z);
  }
}

function triggerRoomTransition({
  enterRoom,
  scene,
  level1Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  if (state.transitioning) return;
  const now = performance.now();
  if (now - state.lastTransitionAt < 900) return;

  state.transitioning = true;
  state.lastTransitionAt = now;
  const overlay = ensureFadeOverlay();
  if (overlay) overlay.style.opacity = "1";

  setTimeout(() => {
    state.inRoom = Boolean(enterRoom);
    if (level1Group) {
      level1Group.visible = !state.inRoom;
    }
    if (state.outdoorGroup) {
      state.outdoorGroup.visible = !state.inRoom;
    }
    if (state.roomGroup) {
      state.roomGroup.visible = state.inRoom;
    }

    if (state.inRoom) {
      if (scene) {
        state.savedFog = scene.fog || null;
        scene.fog = new THREE.FogExp2(0x0b1022, 0.011);
      }
      if (skySystem && typeof skySystem.setVisible === "function") {
        skySystem.setVisible(false);
      }
      teleportPlayer(
        playerCollider,
        playerVelocity,
        SANCTUARY_CENTER.x,
        2.5,
        SANCTUARY_CENTER.z + 36
      );
      playSound(audioSystem, "step");
      showToast(
        guiSystem,
        "⛲ Entered the Golden Cheese Fountain Sanctuary! Approach the shining fountain and press [E].",
        "l1_fountain_enter",
        6500
      );
    } else {
      closeTutorialOverlay();
      if (scene) {
        scene.fog = state.savedFog;
      }
      if (skySystem && typeof skySystem.setVisible === "function") {
        skySystem.setVisible(true);
      }
      teleportPlayer(
        playerCollider,
        playerVelocity,
        OUTDOOR_RETURN_POS.x,
        OUTDOOR_RETURN_POS.y,
        OUTDOOR_RETURN_POS.z
      );
      playSound(audioSystem, "step");
      showToast(
        guiSystem,
        "🏛️ Returned to Level 1 — Cheese Temple.",
        "l1_fountain_exit",
        4000
      );
    }

    if (overlay) overlay.style.opacity = "0";
    setTimeout(() => {
      state.transitioning = false;
    }, 280);
  }, 260);
}

function buildOutdoorPuzzle(level1Group) {
  const grp = new THREE.Group();
  grp.name = "level1_fountain_outdoor_puzzle";

  // 1. Target Pad on the floor
  const padBase = new THREE.Mesh(
    trackGeo(new THREE.CylinderGeometry(1.7, 1.9, 0.16, 24)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 }))
  );
  padBase.position.set(OUTDOOR_PAD_POS.x, OUTDOOR_PAD_POS.y, OUTDOOR_PAD_POS.z);
  grp.add(padBase);

  state.padRingMat = trackMat(
    new THREE.MeshBasicMaterial({ color: 0xfacc15, side: THREE.DoubleSide, transparent: true, opacity: 0.85 })
  );
  const padRing = new THREE.Mesh(trackGeo(new THREE.RingGeometry(1.25, 1.65, 28)), state.padRingMat);
  padRing.rotation.x = -Math.PI / 2;
  padRing.position.set(OUTDOOR_PAD_POS.x, OUTDOOR_PAD_POS.y + 0.1, OUTDOOR_PAD_POS.z);
  grp.add(padRing);

  // 2. Movable Temple Stone Block
  state.pushBlockMesh = new THREE.Mesh(
    trackGeo(new THREE.BoxGeometry(1.7, 1.7, 1.7)),
    trackMat(
      new THREE.MeshStandardMaterial({
        color: 0xd97706,
        emissive: new THREE.Color(0x92400e),
        emissiveIntensity: 0.35,
        roughness: 0.55
      })
    )
  );
  state.pushBlockMesh.position.set(OUTDOOR_BLOCK_START.x, OUTDOOR_BLOCK_START.y, OUTDOOR_BLOCK_START.z);
  state.pushBlockMesh.castShadow = true;
  state.pushBlockMesh.receiveShadow = true;
  grp.add(state.pushBlockMesh);

  // 3. Stone Archway + Sliding Secret Door + Cyan Entry Portal
  const archMat = trackMat(new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.8 }));
  const leftPillar = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(1.2, 6.2, 1.4)), archMat);
  leftPillar.position.set(OUTDOOR_DOOR_POS.x, OUTDOOR_DOOR_POS.y + 3.1, OUTDOOR_DOOR_POS.z - 2.2);
  grp.add(leftPillar);

  const rightPillar = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(1.2, 6.2, 1.4)), archMat);
  rightPillar.position.set(OUTDOOR_DOOR_POS.x, OUTDOOR_DOOR_POS.y + 3.1, OUTDOOR_DOOR_POS.z + 2.2);
  grp.add(rightPillar);

  const lintel = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(1.5, 1.1, 5.8)), archMat);
  lintel.position.set(OUTDOOR_DOOR_POS.x, OUTDOOR_DOOR_POS.y + 6.4, OUTDOOR_DOOR_POS.z);
  grp.add(lintel);

  state.doorSlabMesh = new THREE.Mesh(
    trackGeo(new THREE.BoxGeometry(0.9, 5.8, 3.2)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.75 }))
  );
  state.doorSlabMesh.position.set(OUTDOOR_DOOR_POS.x, OUTDOOR_DOOR_POS.y + 2.9, OUTDOOR_DOOR_POS.z);
  grp.add(state.doorSlabMesh);

  state.portalGlowMat = trackMat(
    new THREE.MeshBasicMaterial({
      color: 0x38bdf8,
      transparent: true,
      opacity: 0.0,
      side: THREE.DoubleSide
    })
  );
  const portalPlane = new THREE.Mesh(trackGeo(new THREE.PlaneGeometry(3.1, 5.6)), state.portalGlowMat);
  portalPlane.rotation.y = Math.PI / 2;
  portalPlane.position.set(OUTDOOR_DOOR_POS.x + 0.52, OUTDOOR_DOOR_POS.y + 2.8, OUTDOOR_DOOR_POS.z);
  grp.add(portalPlane);

  if (level1Group) {
    level1Group.add(grp);
  }
  state.outdoorGroup = grp;
}

function buildSanctuaryRoom(scene) {
  const grp = new THREE.Group();
  grp.name = "level1_fountain_sanctuary_room";
  grp.visible = false;

  const ox = SANCTUARY_CENTER.x;
  const oz = SANCTUARY_CENTER.z;
  const half = SANCTUARY_SIZE * 0.5;

  // Floor
  const floor = new THREE.Mesh(
    trackGeo(new THREE.PlaneGeometry(SANCTUARY_SIZE, SANCTUARY_SIZE)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.85, metalness: 0.1 }))
  );
  floor.rotation.x = -Math.PI / 2;
  floor.position.set(ox, 0, oz);
  floor.receiveShadow = true;
  grp.add(floor);

  // Ceiling
  const ceiling = new THREE.Mesh(
    trackGeo(new THREE.PlaneGeometry(SANCTUARY_SIZE, SANCTUARY_SIZE)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.95, side: THREE.DoubleSide }))
  );
  ceiling.rotation.x = Math.PI / 2;
  ceiling.position.set(ox, SANCTUARY_HEIGHT, oz);
  grp.add(ceiling);

  // 4 Temple Walls
  const wallMat = trackMat(new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.82 }));
  const wallSpecs = [
    [ox, SANCTUARY_HEIGHT * 0.5, oz - half, SANCTUARY_SIZE, SANCTUARY_HEIGHT, 2],
    [ox, SANCTUARY_HEIGHT * 0.5, oz + half, SANCTUARY_SIZE, SANCTUARY_HEIGHT, 2],
    [ox - half, SANCTUARY_HEIGHT * 0.5, oz, 2, SANCTUARY_HEIGHT, SANCTUARY_SIZE],
    [ox + half, SANCTUARY_HEIGHT * 0.5, oz, 2, SANCTUARY_HEIGHT, SANCTUARY_SIZE]
  ];
  for (const [wx, wy, wz, w, h, d] of wallSpecs) {
    const wall = new THREE.Mesh(trackGeo(new THREE.BoxGeometry(w, h, d)), wallMat);
    wall.position.set(wx, wy, wz);
    grp.add(wall);
  }

  // Instanced Temple Pillars (8 around the double-size hall)
  const pillarGeo = trackGeo(new THREE.CylinderGeometry(1.5, 1.8, SANCTUARY_HEIGHT, 10));
  const pillarMat = trackMat(new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.7 }));
  const pillarOffsets = [
    [-34, -34], [34, -34], [-34, 34], [34, 34],
    [-34, 0], [34, 0], [0, -34], [0, 34]
  ];
  const pillarInst = new THREE.InstancedMesh(pillarGeo, pillarMat, pillarOffsets.length);
  const dummy = new THREE.Object3D();
  pillarOffsets.forEach(([dx, dz], idx) => {
    dummy.position.set(ox + dx, SANCTUARY_HEIGHT * 0.5, oz + dz);
    dummy.updateMatrix();
    pillarInst.setMatrixAt(idx, dummy.matrix);
  });
  grp.add(pillarInst);

  // Ambient + 4 Corner Warm Torches
  grp.add(new THREE.AmbientLight(0xcbd5e1, 0.75));
  for (const [lx, lz] of [[-38, -38], [38, -38], [-38, 38], [38, 38]]) {
    const pl = new THREE.PointLight(0xfacc15, 2.2, 58);
    pl.position.set(ox + lx, 7.5, oz + lz);
    grp.add(pl);
  }

  // Centerpiece Shining Fountain + Stone Blocks Around
  const outerBasin = new THREE.Mesh(
    trackGeo(new THREE.CylinderGeometry(6.2, 6.8, 1.4, 24)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.65 }))
  );
  outerBasin.position.set(ox, 0.7, oz);
  grp.add(outerBasin);

  state.fountainWaterMat = trackMat(
    new THREE.MeshStandardMaterial({
      color: 0x38bdf8,
      emissive: new THREE.Color(0xfacc15),
      emissiveIntensity: 0.85,
      roughness: 0.15,
      metalness: 0.35
    })
  );
  const waterDisc = new THREE.Mesh(trackGeo(new THREE.CylinderGeometry(5.5, 5.5, 0.2, 24)), state.fountainWaterMat);
  waterDisc.position.set(ox, 1.38, oz);
  grp.add(waterDisc);

  const spire = new THREE.Mesh(
    trackGeo(new THREE.CylinderGeometry(0.6, 1.4, 4.4, 12)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.5 }))
  );
  spire.position.set(ox, 2.8, oz);
  grp.add(spire);

  const crownOrb = new THREE.Mesh(
    trackGeo(new THREE.OctahedronGeometry(1.1, 0)),
    trackMat(
      new THREE.MeshStandardMaterial({
        color: 0xfef08a,
        emissive: new THREE.Color(0xf59e0b),
        emissiveIntensity: 1.6,
        roughness: 0.2
      })
    )
  );
  crownOrb.position.set(ox, 5.9, oz);
  grp.add(crownOrb);

  state.fountainLight = new THREE.PointLight(0xfef08a, 3.5, 42);
  state.fountainLight.position.set(ox, 6.2, oz);
  grp.add(state.fountainLight);

  // 8 Stone Blocks arranged around the Fountain
  const stoneGeo = trackGeo(new THREE.BoxGeometry(2.1, 1.3, 2.1));
  const stoneMat = trackMat(new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.85 }));
  const stoneInst = new THREE.InstancedMesh(stoneGeo, stoneMat, 8);
  for (let i = 0; i < 8; i++) {
    const ang = (i / 8) * Math.PI * 2;
    dummy.position.set(ox + Math.cos(ang) * 8.4, 0.65, oz + Math.sin(ang) * 8.4);
    dummy.rotation.y = ang;
    dummy.updateMatrix();
    stoneInst.setMatrixAt(i, dummy.matrix);
  }
  dummy.rotation.set(0, 0, 0);
  grp.add(stoneInst);

  // Rising Shimmer Particles
  state.particles = [];
  const pGeo = trackGeo(new THREE.SphereGeometry(0.16, 6, 6));
  const pMat = trackMat(new THREE.MeshBasicMaterial({ color: 0xfef08a }));
  for (let i = 0; i < 16; i++) {
    const pm = new THREE.Mesh(pGeo, pMat);
    const ang = (i / 16) * Math.PI * 2;
    const rad = 1.2 + (i % 4) * 1.05;
    pm.position.set(ox + Math.cos(ang) * rad, 1.6 + (i % 5) * 0.9, oz + Math.sin(ang) * rad);
    pm.userData = { baseX: pm.position.x, baseZ: pm.position.z, phase: i * 0.45 };
    grp.add(pm);
    state.particles.push(pm);
  }

  // Cyan Return Portal on South Wall
  const retFrame = new THREE.Mesh(
    trackGeo(new THREE.BoxGeometry(5.6, 5.8, 0.8)),
    trackMat(new THREE.MeshStandardMaterial({ color: 0x1e293b, roughness: 0.7 }))
  );
  retFrame.position.set(ox, 2.9, oz + half - 1.5);
  grp.add(retFrame);

  const retPortal = new THREE.Mesh(
    trackGeo(new THREE.PlaneGeometry(4.2, 4.8)),
    trackMat(new THREE.MeshBasicMaterial({ color: 0x22d3ee, transparent: true, opacity: 0.82, side: THREE.DoubleSide }))
  );
  retPortal.position.set(ox, 2.8, oz + half - 2.0);
  grp.add(retPortal);

  if (scene) {
    scene.add(grp);
  }
  state.roomGroup = grp;
}

function closeTutorialOverlay() {
  state.tutorialOpen = false;
  if (state.tutorialOverlay) {
    state.tutorialOverlay.style.display = "none";
    state.tutorialOverlay.hidden = true;
  }
}

async function claimFountainReward(guiSystem, audioSystem, showRiddleRewardNotification) {
  if (state.claiming) return;
  state.claiming = true;
  const btn = state.tutorialOverlay?.querySelector("[data-fountain-claim]");
  const statusEl = state.tutorialOverlay?.querySelector("[data-fountain-status]");
  if (btn) btn.disabled = true;
  if (statusEl) statusEl.textContent = "⏳ Contacting Narrrfs World vault…";

  try {
    const res = await fetch("/api/user/claim-level1-fountain-reward.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({})
    });
    const data = await res.json();
    if (!res.ok || data.success !== true) {
      throw new Error(data.error || `HTTP ${res.status}`);
    }

    state.claimed = true;
    playSound(audioSystem, "unlock");

    if (data.already_claimed) {
      if (statusEl) statusEl.textContent = "✅ " + (data.message || "Already claimed!");
      showToast(guiSystem, "⛲ " + (data.message || "You already claimed the Welcome Fountain blessing!"), "l1_fountain_claimed", 6500);
    } else if (data.reward_type === "genetic_item") {
      if (statusEl) statusEl.textContent = "🧬 " + data.message;
      if (typeof showRiddleRewardNotification === "function") {
        showRiddleRewardNotification(0, 1.0, false, "🧬 Genetic Item Drop: #62 · Gold!");
      }
      showToast(guiSystem, data.message, "l1_fountain_gold_drop", 8000);
    } else {
      const amt = Number(data.dspoinc_awarded || 50000);
      if (statusEl) statusEl.textContent = "💰 " + data.message;
      if (typeof showRiddleRewardNotification === "function") {
        showRiddleRewardNotification(amt, 1.0, false, "💰 2× #62 Gold Owned → +50,000 dSPOINC Compensation!");
      }
      showToast(guiSystem, data.message, "l1_fountain_50k", 8000);
    }
    if (btn) btn.style.display = "none";
    const closeEl = state.tutorialOverlay?.querySelector("[data-fountain-close]");
    if (closeEl) closeEl.textContent = "✅ Done — Back to Sanctuary";
  } catch (err) {
    if (statusEl) statusEl.textContent = "⚠️ " + (err.message || "Please sign in with Discord to claim.");
    if (btn) btn.disabled = false;
  } finally {
    state.claiming = false;
  }
}

function renderTutorialOverlay(guiSystem, audioSystem, showRiddleRewardNotification) {
  if (typeof document === "undefined") return;
  if (!state.tutorialOverlay) {
    const wrap = document.createElement("div");
    wrap.id = "level1FountainTutorialOverlay";
    wrap.style.cssText = [
      "position:fixed",
      "inset:0",
      "display:flex",
      "align-items:center",
      "justify-content:center",
      "background:rgba(4,8,20,0.72)",
      "z-index:10050",
      "padding:16px"
    ].join(";");
    const card = document.createElement("div");
    card.style.cssText = [
      "width:min(520px, 100%)",
      "background:linear-gradient(160deg,#0f172a,#1e293b)",
      "border:2px solid #facc15",
      "border-radius:16px",
      "padding:22px",
      "color:#f8fafc",
      "font-family:system-ui,-apple-system,sans-serif",
      "box-shadow:0 20px 50px rgba(0,0,0,0.55)"
    ].join(";");

    const badge = document.createElement("div");
    badge.setAttribute("data-fountain-badge", "1");
    badge.style.cssText = "font-size:12px;font-weight:700;letter-spacing:.08em;color:#facc15;margin-bottom:6px;";

    const title = document.createElement("h2");
    title.setAttribute("data-fountain-title", "1");
    title.style.cssText = "margin:0 0 10px;font-size:20px;color:#fef08a;";

    const body = document.createElement("p");
    body.setAttribute("data-fountain-body", "1");
    body.style.cssText = "margin:0 0 14px;font-size:14.5px;line-height:1.55;color:#cbd5e1;";

    const status = document.createElement("p");
    status.setAttribute("data-fountain-status", "1");
    status.style.cssText = "margin:0 0 14px;font-size:13.5px;color:#7dd3fc;min-height:20px;";

    const btnRow = document.createElement("div");
    btnRow.style.cssText = "display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;";

    const closeBtn = document.createElement("button");
    closeBtn.type = "button";
    closeBtn.setAttribute("data-fountain-close", "1");
    closeBtn.textContent = "Close";
    closeBtn.style.cssText = "padding:9px 14px;border-radius:8px;border:1px solid #475569;background:#1e293b;color:#e2e8f0;cursor:pointer;font-weight:600;";
    closeBtn.addEventListener("click", closeTutorialOverlay);
    wrap.addEventListener("click", (ev) => {
      if (ev.target === wrap) closeTutorialOverlay();
    });

    const nextBtn = document.createElement("button");
    nextBtn.type = "button";
    nextBtn.setAttribute("data-fountain-next", "1");
    nextBtn.style.cssText = "padding:9px 16px;border-radius:8px;border:0;background:#38bdf8;color:#082f49;cursor:pointer;font-weight:700;";
    nextBtn.addEventListener("click", () => {
      if (state.tutorialStep < TUTORIAL_STEPS.length - 1) {
        state.tutorialStep += 1;
        renderTutorialOverlay(guiSystem, audioSystem, showRiddleRewardNotification);
      }
    });

    const claimBtn = document.createElement("button");
    claimBtn.type = "button";
    claimBtn.setAttribute("data-fountain-claim", "1");
    claimBtn.textContent = "✨ Claim #62 · Gold (or 50k dSPOINC)";
    claimBtn.style.cssText = "padding:9px 16px;border-radius:8px;border:0;background:#facc15;color:#111827;cursor:pointer;font-weight:800;";
    claimBtn.addEventListener("click", () => claimFountainReward(guiSystem, audioSystem, showRiddleRewardNotification));

    btnRow.append(closeBtn, nextBtn, claimBtn);
    card.append(badge, title, body, status, btnRow);
    wrap.appendChild(card);
    document.body.appendChild(wrap);
    state.tutorialOverlay = wrap;
  }

  const step = TUTORIAL_STEPS[state.tutorialStep] || TUTORIAL_STEPS[0];
  state.tutorialOverlay.querySelector("[data-fountain-badge]").textContent = step.badge;
  state.tutorialOverlay.querySelector("[data-fountain-title]").textContent = step.title;
  state.tutorialOverlay.querySelector("[data-fountain-body]").textContent = step.body;
  const nextBtn = state.tutorialOverlay.querySelector("[data-fountain-next]");
  const claimBtn = state.tutorialOverlay.querySelector("[data-fountain-claim]");
  const isLast = state.tutorialStep >= TUTORIAL_STEPS.length - 1;
  nextBtn.style.display = isLast ? "none" : "inline-block";
  nextBtn.textContent = `Next (${state.tutorialStep + 1}/${TUTORIAL_STEPS.length}) →`;
  claimBtn.style.display = (isLast && !state.claimed) ? "inline-block" : "none";
  state.tutorialOverlay.style.display = "flex";
  state.tutorialOverlay.hidden = false;
  state.tutorialOpen = true;
}

export function isInLevel1FountainSanctuary() {
  return Boolean(state.inRoom);
}

export function clampLevel1FountainSanctuaryBounds(playerCollider, camera) {
  if (!state.inRoom) return;
  const margin = 1.6;
  const half = SANCTUARY_SIZE * 0.5 - margin;
  const minX = SANCTUARY_CENTER.x - half;
  const maxX = SANCTUARY_CENTER.x + half;
  const minZ = SANCTUARY_CENTER.z - half;
  const maxZ = SANCTUARY_CENTER.z + half;
  if (playerCollider && playerCollider.start && playerCollider.end) {
    const cx = Math.max(minX, Math.min(maxX, playerCollider.start.x));
    const cz = Math.max(minZ, Math.min(maxZ, playerCollider.start.z));
    playerCollider.start.x = cx;
    playerCollider.end.x = cx;
    playerCollider.start.z = cz;
    playerCollider.end.z = cz;
    if (playerCollider.start.y < 0.1) {
      const h = playerCollider.end.y - playerCollider.start.y;
      playerCollider.start.y = 0.1;
      playerCollider.end.y = 0.1 + h;
    }
  }
  if (camera) {
    camera.position.x = Math.max(minX, Math.min(maxX, camera.position.x));
    camera.position.z = Math.max(minZ, Math.min(maxZ, camera.position.z));
    camera.position.y = Math.min(SANCTUARY_HEIGHT - 1.0, camera.position.y);
  }
}

export function updateLevel1FountainSanctuary({
  delta,
  scene,
  currentLevel,
  level1LevelId,
  level1Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem,
  isWarping = false
}) {
  if (currentLevel !== level1LevelId || isWarping) {
    if (state.outdoorGroup) state.outdoorGroup.visible = false;
    if (state.roomGroup) state.roomGroup.visible = false;
    return;
  }
  if (!state.built && (level1Group || scene)) {
    buildOutdoorPuzzle(level1Group || scene);
    buildSanctuaryRoom(scene);
    state.built = true;
  }
  if (!state.built) return;
  if (state.outdoorGroup && !state.inRoom) {
    state.outdoorGroup.visible = true;
  }

  const pPos = (playerCollider && playerCollider.start && playerCollider.end)
    ? new THREE.Vector3().lerpVectors(playerCollider.start, playerCollider.end, 0.5)
    : null;

  if (!state.inRoom) {
    // 1. Outdoor Block Push Physics
    if (state.pushBlockMesh && pPos && !state.doorUnlocked) {
      const bx = state.pushBlockMesh.position.x;
      const bz = state.pushBlockMesh.position.z;
      const dx = bx - pPos.x;
      const dz = bz - pPos.z;
      const dist = Math.hypot(dx, dz);
      if (dist > 0.05 && dist < PUSH_TRIGGER_RADIUS && Math.abs(pPos.y - OUTDOOR_BLOCK_START.y) < 2.2) {
        const pushSpeed = 4.2 * Math.min(delta, 0.05);
        const nx = Math.max(24.5, Math.min(54, bx + (dx / dist) * pushSpeed));
        const nz = Math.max(30, Math.min(60, bz + (dz / dist) * pushSpeed));
        state.pushBlockMesh.position.x = nx;
        state.pushBlockMesh.position.z = nz;
      }

      const padDist = Math.hypot(
        state.pushBlockMesh.position.x - OUTDOOR_PAD_POS.x,
        state.pushBlockMesh.position.z - OUTDOOR_PAD_POS.z
      );
      if (padDist <= PAD_SNAP_RADIUS) {
        state.doorUnlocked = true;
        state.pushBlockMesh.position.x = OUTDOOR_PAD_POS.x;
        state.pushBlockMesh.position.z = OUTDOOR_PAD_POS.z;
        if (state.padRingMat) state.padRingMat.color.setHex(0x4ade80);
        if (state.portalGlowMat) state.portalGlowMat.opacity = 0.85;
        playSound(audioSystem, "unlock");
        showToast(
          guiSystem,
          "🚪 Stone Door Unlocked! Walk into the glowing cyan portal to enter the Welcome Fountain Sanctuary!",
          "l1_fountain_door_open",
          7000
        );
      }
    }

    // 2. Sliding Stone Door Animation
    if (state.doorUnlocked && state.doorSlabMesh && state.doorOpenProgress < 1) {
      state.doorOpenProgress = Math.min(1, state.doorOpenProgress + delta * 1.4);
      state.doorSlabMesh.position.y = OUTDOOR_DOOR_POS.y + 2.9 + state.doorOpenProgress * 4.8;
    }

    // 3. Entry Portal Trigger
    if (state.doorUnlocked && pPos) {
      const portalDist = Math.hypot(pPos.x - OUTDOOR_DOOR_POS.x, pPos.z - OUTDOOR_DOOR_POS.z);
      if (portalDist < 2.2) {
        triggerRoomTransition({
          enterRoom: true,
          scene,
          level1Group,
          skySystem,
          playerCollider,
          playerVelocity,
          guiSystem,
          audioSystem
        });
      }
    }
    return;
  }

  // Inside Sanctuary: Animate Fountain + Check Return Portal
  state.roomTime += delta;
  if (state.fountainWaterMat) {
    state.fountainWaterMat.emissiveIntensity = 0.7 + Math.sin(state.roomTime * 2.5) * 0.25;
  }
  for (const pm of state.particles) {
    const t = state.roomTime * 1.6 + pm.userData.phase;
    pm.position.y = 1.6 + ((t % 3.2) / 3.2) * 3.8;
  }

  if (pPos) {
    const retZ = SANCTUARY_CENTER.z + SANCTUARY_SIZE * 0.5 - 2.4;
    const retDist = Math.hypot(pPos.x - SANCTUARY_CENTER.x, pPos.z - retZ);
    if (retDist < 2.6) {
      triggerRoomTransition({
        enterRoom: false,
        scene,
        level1Group,
        skySystem,
        playerCollider,
        playerVelocity,
        guiSystem,
        audioSystem
      });
    }
  }
}

export function getLevel1FountainSanctuaryPrompt({ currentLevel, level1LevelId, playerPos }) {
  if (currentLevel !== level1LevelId || !state.built || !playerPos) return null;
  if (state.inRoom) {
    const d = Math.hypot(playerPos.x - SANCTUARY_CENTER.x, playerPos.z - SANCTUARY_CENTER.z);
    if (d <= FOUNTAIN_INTERACT_RADIUS) {
      return state.claimed
        ? "⛲ Press [E] Re-open Narrrfs World Tutorial Fountain"
        : "⛲ Press [E] Drink & Open Welcome Tutorial (#62 · Gold Drop!)";
    }
    return null;
  }
  const padDist = Math.hypot(playerPos.x - OUTDOOR_PAD_POS.x, playerPos.z - OUTDOOR_PAD_POS.z);
  const blockDist = state.pushBlockMesh
    ? Math.hypot(playerPos.x - state.pushBlockMesh.position.x, playerPos.z - state.pushBlockMesh.position.z)
    : 999;
  if (!state.doorUnlocked && (padDist <= 10.0 || blockDist <= 5.5)) {
    return "🪨 Push Golden Block onto the glowing pad · Press [E] to Reset Block if stuck";
  }
  return null;
}

export function tryInteractLevel1FountainSanctuary({
  currentLevel,
  level1LevelId,
  playerPos,
  guiSystem,
  audioSystem,
  showRiddleRewardNotification
}) {
  if (currentLevel !== level1LevelId || !state.built || !playerPos) return false;

  if (!state.inRoom) {
    if (!state.doorUnlocked && state.pushBlockMesh) {
      const padDist = Math.hypot(playerPos.x - OUTDOOR_PAD_POS.x, playerPos.z - OUTDOOR_PAD_POS.z);
      const blockDist = Math.hypot(playerPos.x - state.pushBlockMesh.position.x, playerPos.z - state.pushBlockMesh.position.z);
      if (padDist <= 6.5 || blockDist <= 6.5) {
        state.pushBlockMesh.position.set(OUTDOOR_BLOCK_START.x, OUTDOOR_BLOCK_START.y, OUTDOOR_BLOCK_START.z);
        playSound(audioSystem, "step");
        showToast(guiSystem, "🪨 Golden Stone Block reset to its starting spot!", "l1_fountain_block_reset", 4000);
        return true;
      }
    }
    return false;
  }

  const d = Math.hypot(playerPos.x - SANCTUARY_CENTER.x, playerPos.z - SANCTUARY_CENTER.z);
  if (d > FOUNTAIN_INTERACT_RADIUS) return false;

  if (typeof document !== "undefined" && document.pointerLockElement && document.exitPointerLock) {
    document.exitPointerLock();
  }
  state.tutorialStep = 0;
  renderTutorialOverlay(guiSystem, audioSystem, showRiddleRewardNotification);
  return true;
}

export function enterLevel1FountainSanctuaryDirectly({
  scene,
  level1Group,
  skySystem,
  playerCollider,
  playerVelocity,
  guiSystem,
  audioSystem
}) {
  if (!state.built && (level1Group || scene)) {
    buildOutdoorPuzzle(level1Group || scene);
    buildSanctuaryRoom(scene);
    state.built = true;
  }
  if (!state.built || state.inRoom) return false;
  state.doorUnlocked = true;
  if (state.portalGlowMat) state.portalGlowMat.opacity = 0.85;
  triggerRoomTransition({
    enterRoom: true,
    scene,
    level1Group,
    skySystem,
    playerCollider,
    playerVelocity,
    guiSystem,
    audioSystem
  });
  return true;
}

export function disposeLevel1FountainSanctuary(scene) {
  closeTutorialOverlay();
  if (state.tutorialOverlay && state.tutorialOverlay.parentNode) {
    state.tutorialOverlay.parentNode.removeChild(state.tutorialOverlay);
  }
  state.tutorialOverlay = null;
  if (state.outdoorGroup && state.outdoorGroup.parent) {
    state.outdoorGroup.parent.remove(state.outdoorGroup);
  }
  if (state.roomGroup && scene) {
    scene.remove(state.roomGroup);
  }
  for (const g of state.geometries) g?.dispose?.();
  for (const m of state.materials) m?.dispose?.();
  state.geometries = [];
  state.materials = [];
  state.particles = [];
  state.outdoorGroup = null;
  state.roomGroup = null;
  state.built = false;
  state.inRoom = false;
  state.doorUnlocked = false;
  state.doorOpenProgress = 0;
}
