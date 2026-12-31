import * as THREE from "three";
import { EnemyArchetypeManager } from "./enemy-archetypes.js?v=2026-12-29-fountain-v2";
import { AbcGlyphRiddleManager } from "./abc-glyph-riddle-system.js?v=2026-12-28-phase1-v2";
import {
  allocateSubRoomIsland,
  verifyWorldCoordinateIsolation
} from "./world-coordinate-registry.js?v=2026-12-30-coord-v1";

verifyWorldCoordinateIsolation({ throwOnOverlap: true });

/**
 * ============================================================================
 * NARRRFS WORLD 3D — DATA-DRIVEN BLUEPRINT WORLD & ZELDA SUB-ROOM ENGINE
 * ============================================================================
 * Schema Version: blueprint_schema_v1
 *
 * Powers modular Zelda-style Sub-Rooms across Levels 1–6 AND standalone future
 * 47 NFT Adventure Worlds from compact (< 20 KB) JSON blueprints editable in
 * Owner Control.
 *
 * Core Engineering Invariants:
 * 1. < 25 Draw Calls for Room Architecture via THREE.InstancedMesh (walls,
 *    interior pillars, crystal torches, hazard pads).
 * 2. Shared Parent Ground Origin + Y = +0.12 Anti-Shadow-Bleed Floor + FogExp2
 *    save/restore + skySystem toggle + 1.5s portal anti-bounce guard.
 * 3. First-Class Integration with:
 *    - EnemyArchetypeManager (Standard vs. Premium Boss tier caps + Jump-Stomp
 *      & [E] Cheese Pulse Strike counter-play + Genesis stat scaling)
 *    - AbcGlyphRiddleManager (36 3D Glyph .glb monuments A–Z & 0–9)
 *    - Inspect -> Equip -> 2-Step Confirm -> Execute Genetic Item / Guardian
 *      Gates & Reward Shrines.
 * ============================================================================
 */

export const BLUEPRINT_SCHEMA_VERSION = "blueprint_schema_v1";
export const FOUNDRY_DRAFTS_STORAGE_KEY = "narrrfs_foundry_blueprint_drafts_v1";
const TRANSITION_COOLDOWN_MS = 1500;

export const STATIC_LEVEL_BLUEPRINTS = Object.freeze({
  LEVEL1: [],
  LEVEL2: [],
  LEVEL3: ["./blueprints/level3-glyph-crypt.json?v=2026-12-28-phase2-v1"],
  LEVEL4: [],
  LEVEL5: [],
  LEVEL6: []
});

const _blueprintJsonCache = new Map();
const _serverPublishedCache = new Map();
const SERVER_PUBLISHED_TTL_MS = 15000;
const _activeRoomsByLevel = new Map();
const _mountedSignatureByLevel = new Map();
const _mountingPromiseByLevel = new Map();

export async function fetchPublishedServerBlueprintsForLevel(levelId) {
  const key = String(levelId || "").toUpperCase();
  if (!key) return [];
  const now = performance.now();
  const cached = _serverPublishedCache.get(key);
  if (cached && now - cached.at < SERVER_PUBLISHED_TTL_MS) {
    return cached.blueprints;
  }
  try {
    const res = await fetch(`/api/threejs/world-blueprints.php?level=${encodeURIComponent(key)}`, {
      credentials: "same-origin",
      cache: "no-store"
    });
    if (!res.ok) {
      _serverPublishedCache.set(key, { at: now, blueprints: [] });
      return [];
    }
    const body = await res.json();
    const list = Array.isArray(body?.blueprints)
      ? body.blueprints.filter((bp) => bp && bp.schemaVersion === BLUEPRINT_SCHEMA_VERSION)
      : [];
    _serverPublishedCache.set(key, { at: now, blueprints: list });
    return list;
  } catch {
    _serverPublishedCache.set(key, { at: now, blueprints: [] });
    return [];
  }
}

export function readFoundryBlueprintDraftsForLevel(levelId) {
  try {
    if (typeof localStorage === "undefined") return [];
    const raw = localStorage.getItem(FOUNDRY_DRAFTS_STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    const list = Array.isArray(parsed) ? parsed : Object.values(parsed || {});
    return list.filter(
      (bp) =>
        bp &&
        bp.schemaVersion === BLUEPRINT_SCHEMA_VERSION &&
        String(bp.parentLevelId || "").toUpperCase() === String(levelId || "").toUpperCase() &&
        bp.enabled !== false
    );
  } catch (err) {
    console.warn("⚠️ [BLUEPRINT FOUNDRY] Ignoring malformed localStorage drafts:", err);
    return [];
  }
}

export async function fetchBlueprintJsonCached(url) {
  if (_blueprintJsonCache.has(url)) {
    return _blueprintJsonCache.get(url);
  }
  const p = fetch(url, { credentials: "same-origin" }).then((r) => {
    if (!r.ok) throw new Error(`HTTP ${r.status} loading blueprint ${url}`);
    return r.json();
  });
  _blueprintJsonCache.set(url, p);
  p.catch(() => _blueprintJsonCache.delete(url));
  return p;
}

function showRiddleToastHelper(guiSystem, message, id, duration = 6800) {
  const fn =
    (guiSystem && typeof guiSystem.showRiddleToast === "function"
      ? guiSystem.showRiddleToast.bind(guiSystem)
      : null) ||
    (typeof window !== "undefined" && typeof window.showRiddleToast === "function"
      ? window.showRiddleToast
      : null);
  if (fn) {
    fn(message, { id, duration });
  } else if (guiSystem && typeof guiSystem.showToast === "function") {
    guiSystem.showToast(message, duration);
  }
}

function matchGeneticRequirement(profile, reqQuery = "") {
  const equipped = Array.isArray(profile?.equipped) ? profile.equipped : [];
  const inventory = Array.isArray(profile?.inventory) ? profile.inventory : [];
  const q = String(reqQuery || "").trim().toLowerCase();

  if (!q || q === "any") {
    return {
      equippedItem: equipped[0] || null,
      bagItem: inventory[0] || null
    };
  }

  const matches = (item) =>
    `${item?.traitValue || ""} ${item?.traitType || ""}`.toLowerCase().includes(q);

  return {
    equippedItem: equipped.find(matches) || null,
    bagItem: inventory.find(matches) || null
  };
}

export class BlueprintSubRoomController {
  constructor({ blueprint, scene, parentLevelId, parentGroup, origin, loadModel, resolveAssetPath }) {
    if (!blueprint || blueprint.schemaVersion !== BLUEPRINT_SCHEMA_VERSION) {
      throw new Error(`Invalid blueprint schemaVersion (expected ${BLUEPRINT_SCHEMA_VERSION})`);
    }
    this.bp = blueprint;
    this.scene = scene;
    this.parentLevelId = parentLevelId;
    this.parentGroup = parentGroup;
    this.outdoorOrigin = {
      x: Number(origin?.x || 0),
      y: Number(origin?.y || 0),
      z: Number(origin?.z || 0)
    };
    this.loadModel = loadModel;
    this.resolveAssetPath = resolveAssetPath;

    this.isOutdoorOverlay = this.bp.room?.mode === "outdoor_overlay";
    const width = Number(this.bp.room?.width || 56);
    const depth = Number(this.bp.room?.depth || 56);
    this.roomWidth = width;
    this.roomDepth = depth;
    this.roomHeight = Number(this.bp.room?.height || 16);

    if (this.isOutdoorOverlay) {
      this.roomOrigin = { ...this.outdoorOrigin };
      this.islandSlotIndex = null;
    } else {
      const island = allocateSubRoomIsland({
        id: this.bp.id,
        parentLevelId: this.parentLevelId,
        width,
        depth
      });
      this.roomOrigin = { x: island.x, y: island.y, z: island.z };
      this.islandSlotIndex = island.slotIndex;
    }
    this.origin = this.roomOrigin;
    this.hasGlyphRiddle = Boolean(
      this.bp.glyphRiddle &&
      this.bp.glyphRiddle.enabled !== false &&
      Array.isArray(this.bp.glyphRiddle.placements) &&
      this.bp.glyphRiddle.placements.length > 0
    );
    this.hasRewardShrine = Boolean(
      this.bp.rewardShrine &&
      this.bp.rewardShrine.enabled !== false &&
      (!this.isOutdoorOverlay || (
        this.bp.rewardShrine.enabled === true &&
        Number(this.bp.rewardShrine.rewardDspoinc || 0) > 0 &&
        this.hasGlyphRiddle
      ))
    );
    this.inRoom = false;
    this.transitioning = false;
    this.lastTransitionAt = 0;
    this.gateUnlocked = this.isOutdoorOverlay || Boolean(this.bp.entryGate?.initiallyUnlocked);
    this.pendingGateConfirm = false;
    this.shrineUnlocked = !this.hasGlyphRiddle && !this.bp.requireAllEnemiesClearedForShrine;
    this.shrineClaimed = false;
    this.pendingShrineConfirm = false;

    this.glyphSolved = !this.hasGlyphRiddle;
    this.enemiesCleared = !this.bp.requireAllEnemiesClearedForShrine;

    this.outdoorGroup = new THREE.Group();
    this.outdoorGroup.name = `bp_outdoor_${this.bp.id}`;
    if (this.parentGroup) {
      this.parentGroup.add(this.outdoorGroup);
    } else {
      this.scene.add(this.outdoorGroup);
    }

    this.roomGroup = new THREE.Group();
    this.roomGroup.name = this.isOutdoorOverlay ? `bp_overlay_${this.bp.id}` : `bp_subroom_${this.bp.id}`;
    this.roomGroup.visible = this.isOutdoorOverlay;
    if (this.isOutdoorOverlay && this.parentGroup) {
      this.parentGroup.add(this.roomGroup);
    } else {
      this.scene.add(this.roomGroup);
    }

    this.geometries = [];
    this.materials = [];
    this.torchLights = [];
    this.pillarColliders = [];
    this.hazardBoxes = [];
    this.savedFog = null;
    this.fadeOverlay = null;
    this.time = 0;

    this.entryArchDoorMesh = null;
    this.entryArchPortalMat = null;
    this.shrineCrystalMesh = null;
    this.shrineCrystalMat = null;

    this.enemyManager = null;
    this.glyphManager = null;
    this.disposed = false;

    this.roomBounds = {
      minX: this.roomOrigin.x - width * 0.5 + 2.2,
      maxX: this.roomOrigin.x + width * 0.5 - 2.2,
      minZ: this.roomOrigin.z - depth * 0.5 + 2.2,
      maxZ: this.roomOrigin.z + depth * 0.5 - 2.2
    };
  }

  _trackGeo(g) {
    this.geometries.push(g);
    return g;
  }

  _trackMat(m) {
    this.materials.push(m);
    return m;
  }

  async init() {
    if (!this.isOutdoorOverlay) {
      this._buildOutdoorEntryArch();
    }
    this._buildInstancedRoomGeometry();

    if (this.hasGlyphRiddle) {
      this.glyphManager = new AbcGlyphRiddleManager({
        riddleSpec: this.bp.glyphRiddle,
        parentGroup: this.roomGroup,
        origin: this.roomOrigin,
        floorY: 0.12,
        loadModel: this.loadModel,
        onProgress: ({ char, formatted }) => {
          this._lastGlyphToast = `🔤 3D Glyph "${char}" Ignited! Word Progress: ${formatted}`;
        },
        onWrongGlyph: ({ attemptedChar, clueText }) => {
          this._lastGlyphToast = `❌ Decoy Glyph "${attemptedChar}"! Sequence reset. Hint: ${clueText}`;
        },
        onSolved: ({ targetWord }) => {
          this.glyphSolved = true;
          if (this.enemyManager) {
            this.enemyManager.pacifyAll();
          }
          this._refreshShrineLock();
          this._lastGlyphToast = `🏆 Ancient Word "${targetWord}" Solved! Guardians pacified & Shrine unsealed!`;
        }
      });
      await this.glyphManager.build();
    }

    if (Array.isArray(this.bp.enemies) && this.bp.enemies.length > 0) {
      this.enemyManager = new EnemyArchetypeManager({
        parentGroup: this.roomGroup,
        origin: this.roomOrigin,
        roomBounds: this.roomBounds,
        loadModel: this.loadModel,
        resolveAssetPath: this.resolveAssetPath,
        onEnemyDefeated: (actor) => {
          this._lastCombatToast = `💥 Defeated ${actor.displayName}!`;
        },
        onAllEnemiesCleared: () => {
          this.enemiesCleared = true;
          this._refreshShrineLock();
          this._lastCombatToast = `⚔️ All Crypt Guardians defeated!`;
        }
      });
      await this.enemyManager.spawnFromSpecs(this.bp.enemies);
    }
  }

  _refreshShrineLock() {
    if (this.glyphSolved && this.enemiesCleared) {
      this.shrineUnlocked = true;
      if (this.shrineCrystalMat) {
        this.shrineCrystalMat.color.setHex(0xfacc15);
        this.shrineCrystalMat.emissive.setHex(0xf59e0b);
        this.shrineCrystalMat.emissiveIntensity = 1.6;
      }
    }
  }

  _buildOutdoorEntryArch() {
    const portal = this.bp.entryPortal || { dx: 0, dz: -78.2, rotationY: 0 };
    const archGroup = new THREE.Group();
    archGroup.position.set(
      this.outdoorOrigin.x + Number(portal.dx || 0),
      this.outdoorOrigin.y,
      this.outdoorOrigin.z + Number(portal.dz || 0)
    );
    archGroup.rotation.y = Number(portal.rotationY || 0);

    const frameMat = this._trackMat(
      new THREE.MeshStandardMaterial({
        color: 0x3b3355,
        roughness: 0.75,
        metalness: 0.22
      })
    );
    const pillarGeo = this._trackGeo(new THREE.BoxGeometry(1.8, 9.5, 2.2));
    const lintelGeo = this._trackGeo(new THREE.BoxGeometry(9.6, 2.0, 2.4));

    const leftP = new THREE.Mesh(pillarGeo, frameMat);
    leftP.position.set(-3.9, 4.75, 0);
    const rightP = new THREE.Mesh(pillarGeo, frameMat);
    rightP.position.set(3.9, 4.75, 0);
    const lintel = new THREE.Mesh(lintelGeo, frameMat);
    lintel.position.set(0, 10.0, 0);
    archGroup.add(leftP, rightP, lintel);

    this.entryArchPortalMat = this._trackMat(
      new THREE.MeshBasicMaterial({
        color: this.gateUnlocked ? 0x38bdf8 : 0x1e1b4b,
        side: THREE.DoubleSide,
        transparent: true,
        opacity: this.gateUnlocked ? 0.85 : 0.45
      })
    );
    const portalPlane = new THREE.Mesh(
      this._trackGeo(new THREE.PlaneGeometry(6.0, 8.8)),
      this.entryArchPortalMat
    );
    portalPlane.position.set(0, 4.4, 0.15);
    archGroup.add(portalPlane);

    const sealMat = this._trackMat(
      new THREE.MeshStandardMaterial({
        color: 0x4c1d95,
        emissive: new THREE.Color(0x6d28d9),
        emissiveIntensity: 0.45,
        roughness: 0.6
      })
    );
    this.entryArchDoorMesh = new THREE.Mesh(
      this._trackGeo(new THREE.BoxGeometry(6.0, 9.0, 0.9)),
      sealMat
    );
    this.entryArchDoorMesh.position.set(0, this.gateUnlocked ? 13.5 : 4.5, 0);
    archGroup.add(this.entryArchDoorMesh);

    this.outdoorGroup.add(archGroup);
  }

  _buildInstancedRoomGeometry() {
    const ox = this.roomOrigin.x;
    const oy = this.roomOrigin.y;
    const oz = this.roomOrigin.z;
    const w = this.roomWidth;
    const d = this.roomDepth;
    const h = this.roomHeight;
    const floorY = oy + 0.12; // Prevents outdoor directional shadow bleed

    const theme = this.bp.room?.theme || {};
    const unitBox = this._trackGeo(new THREE.BoxGeometry(1, 1, 1));
    const dummy = new THREE.Object3D();

    if (!this.isOutdoorOverlay) {
      const floorMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: theme.floorColor ?? 0x15192b,
          roughness: 0.86,
          metalness: 0.12
        })
      );
      const floorMesh = new THREE.Mesh(this._trackGeo(new THREE.PlaneGeometry(w, d)), floorMat);
      floorMesh.rotation.x = -Math.PI / 2;
      floorMesh.position.set(ox, floorY, oz);
      floorMesh.receiveShadow = false;
      this.roomGroup.add(floorMesh);

      const ceilMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: theme.ceilingColor ?? 0x0b0e1a,
          roughness: 0.95
        })
      );
      const ceilMesh = new THREE.Mesh(this._trackGeo(new THREE.PlaneGeometry(w, d)), ceilMat);
      ceilMesh.rotation.x = Math.PI / 2;
      ceilMesh.position.set(ox, floorY + h, oz);
      this.roomGroup.add(ceilMesh);

      // 4 Enclosed Perimeter Walls via single batched specs
      const wallMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: theme.wallColor ?? 0x222842,
          roughness: 0.82,
          metalness: 0.14
        })
      );
      const wallThickness = 2.0;
      const wallSpecs = [
        { sx: w + wallThickness * 2, sy: h, sz: wallThickness, x: ox, y: floorY + h * 0.5, z: oz - d * 0.5 },
        { sx: w + wallThickness * 2, sy: h, sz: wallThickness, x: ox, y: floorY + h * 0.5, z: oz + d * 0.5 },
        { sx: wallThickness, sy: h, sz: d, x: ox - w * 0.5, y: floorY + h * 0.5, z: oz },
        { sx: wallThickness, sy: h, sz: d, x: ox + w * 0.5, y: floorY + h * 0.5, z: oz }
      ];
      const wallInstanced = new THREE.InstancedMesh(unitBox, wallMat, wallSpecs.length);
      wallSpecs.forEach((ws, idx) => {
        dummy.position.set(ws.x, ws.y, ws.z);
        dummy.rotation.set(0, 0, 0);
        dummy.scale.set(ws.sx, ws.sy, ws.sz);
        dummy.updateMatrix();
        wallInstanced.setMatrixAt(idx, dummy.matrix);
      });
      wallInstanced.instanceMatrix.needsUpdate = true;
      this.roomGroup.add(wallInstanced);
    }

    // Interior Pillars via single InstancedMesh + solid AABB/circle colliders
    const pillars = Array.isArray(this.bp.pillars) ? this.bp.pillars : [];
    if (pillars.length > 0) {
      const pillarMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: theme.pillarColor ?? 0x313a5e,
          roughness: 0.72,
          metalness: 0.2
        })
      );
      const cylGeo = this._trackGeo(new THREE.CylinderGeometry(1, 1.15, 1, 8));
      const pillarInst = new THREE.InstancedMesh(cylGeo, pillarMat, pillars.length);
      pillars.forEach((p, idx) => {
        const radius = Number(p.radius || 1.5);
        const ph = Number(p.height || h);
        const px = ox + Number(p.x || 0);
        const pz = oz + Number(p.z || 0);
        dummy.position.set(px, floorY + ph * 0.5, pz);
        dummy.rotation.set(0, 0, 0);
        dummy.scale.set(radius, ph, radius);
        dummy.updateMatrix();
        pillarInst.setMatrixAt(idx, dummy.matrix);
        this.pillarColliders.push({ x: px, z: pz, radius: radius * 1.15 });
      });
      pillarInst.instanceMatrix.needsUpdate = true;
      this.roomGroup.add(pillarInst);
    }

    // Crystal Torches via InstancedMesh + capped PointLights (max 4 lights/room for mobile FPS!)
    const torches = Array.isArray(this.bp.torches) ? this.bp.torches : [];
    if (torches.length > 0) {
      const crystalColor = theme.torchColor ?? 0x38bdf8;
      const crystalMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: crystalColor,
          emissive: new THREE.Color(crystalColor),
          emissiveIntensity: 1.4,
          roughness: 0.25
        })
      );
      const octGeo = this._trackGeo(new THREE.OctahedronGeometry(0.85, 0));
      const torchInst = new THREE.InstancedMesh(octGeo, crystalMat, torches.length);
      torches.forEach((t, idx) => {
        const tx = ox + Number(t.x || 0);
        const ty = floorY + Number(t.y || 4.2);
        const tz = oz + Number(t.z || 0);
        dummy.position.set(tx, ty, tz);
        dummy.rotation.set(0, idx * 0.7, 0);
        dummy.scale.setScalar(1);
        dummy.updateMatrix();
        torchInst.setMatrixAt(idx, dummy.matrix);

        if (this.torchLights.length < 4) {
          const pl = new THREE.PointLight(t.color ?? crystalColor, Number(t.intensity || 2.2), Number(t.distance || 34));
          pl.position.set(tx, ty + 0.5, tz);
          pl.castShadow = false;
          this.roomGroup.add(pl);
          this.torchLights.push({ light: pl, baseIntensity: Number(t.intensity || 2.2), phase: idx * 1.3 });
        }
      });
      torchInst.instanceMatrix.needsUpdate = true;
      this.roomGroup.add(torchInst);
    }

    // Soft ambient fill & Return Portal (enclosed sub-rooms only)
    if (!this.isOutdoorOverlay) {
      const roomAmbient = new THREE.HemisphereLight(0xcbd5e1, 0x1e1b4b, 1.2);
      this.roomGroup.add(roomAmbient);
    }

    // Hazard Pads (Slime / Lava) via InstancedMesh
    const hazards = Array.isArray(this.bp.hazards) ? this.bp.hazards : [];
    if (hazards.length > 0) {
      const hazMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: 0x22c55e,
          emissive: new THREE.Color(0x15803d),
          emissiveIntensity: 0.95,
          roughness: 0.3
        })
      );
      const hazInst = new THREE.InstancedMesh(unitBox, hazMat, hazards.length);
      hazards.forEach((hz, idx) => {
        const hw = Number(hz.width || 6);
        const hd = Number(hz.depth || 6);
        const hx = ox + Number(hz.x || 0);
        const hzPos = oz + Number(hz.z || 0);
        dummy.position.set(hx, floorY + 0.06, hzPos);
        dummy.rotation.set(0, 0, 0);
        dummy.scale.set(hw, 0.12, hd);
        dummy.updateMatrix();
        hazInst.setMatrixAt(idx, dummy.matrix);
        this.hazardBoxes.push({
          minX: hx - hw * 0.5,
          maxX: hx + hw * 0.5,
          minZ: hzPos - hd * 0.5,
          maxZ: hzPos + hd * 0.5,
          damage: Number(hz.damage || 15),
          label: hz.label || "Toxic Rune Pool"
        });
      });
      hazInst.instanceMatrix.needsUpdate = true;
      this.roomGroup.add(hazInst);
    }

    // Return Portal Arch inside Sub-Room (enclosed sub-rooms only)
    if (!this.isOutdoorOverlay) {
      const ret = this.bp.returnPortal || { x: 0, z: d * 0.5 - 3.0 };
      const retGroup = new THREE.Group();
      retGroup.position.set(ox + Number(ret.x || 0), floorY, oz + Number(ret.z || 0));
      const retMat = this._trackMat(
        new THREE.MeshBasicMaterial({ color: 0x38bdf8, side: THREE.DoubleSide, transparent: true, opacity: 0.82 })
      );
      const retPlane = new THREE.Mesh(this._trackGeo(new THREE.PlaneGeometry(4.6, 6.8)), retMat);
      retPlane.position.set(0, 3.4, 0);
      retGroup.add(retPlane);
      this.roomGroup.add(retGroup);
      this.returnPortalWorld = { x: ox + Number(ret.x || 0), z: oz + Number(ret.z || 0), radius: 3.1 };
    } else {
      this.returnPortalWorld = null;
    }

    // Central Reward Shrine Pedestal
    if (this.hasRewardShrine) {
      const sh = this.bp.rewardShrine;
      const sx = ox + Number(sh.x || 0);
      const sz = oz + Number(sh.z || 0);
      const baseMesh = new THREE.Mesh(
        this._trackGeo(new THREE.CylinderGeometry(1.7, 2.2, 1.1, 8)),
        this._trackMat(new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 }))
      );
      baseMesh.position.set(sx, floorY + 0.55, sz);
      this.roomGroup.add(baseMesh);

      this.shrineCrystalMat = this._trackMat(
        new THREE.MeshStandardMaterial({
          color: this.shrineUnlocked ? 0xfacc15 : 0x475569,
          emissive: new THREE.Color(this.shrineUnlocked ? 0xf59e0b : 0x1e293b),
          emissiveIntensity: this.shrineUnlocked ? 1.5 : 0.4,
          roughness: 0.25,
          metalness: 0.35
        })
      );
      this.shrineCrystalMesh = new THREE.Mesh(
        this._trackGeo(new THREE.OctahedronGeometry(1.15, 0)),
        this.shrineCrystalMat
      );
      this.shrineCrystalMesh.position.set(sx, floorY + 2.5, sz);
      this.roomGroup.add(this.shrineCrystalMesh);
      this.shrineWorld = { x: sx, z: sz, radius: Number(sh.interactRadius || 4.8) };
    }
  }

  _ensureFadeOverlay() {
    if (this.fadeOverlay && document.body.contains(this.fadeOverlay)) return this.fadeOverlay;
    const el = document.createElement("div");
    Object.assign(el.style, {
      position: "fixed",
      inset: "0",
      backgroundColor: "#020617",
      opacity: "0",
      pointerEvents: "none",
      zIndex: "9998",
      transition: "opacity 240ms ease-in-out"
    });
    document.body.appendChild(el);
    this.fadeOverlay = el;
    return el;
  }

  _teleportPlayer(playerCollider, playerVelocity, targetX, targetY, targetZ) {
    if (!playerCollider) return;
    const height = Math.max(0.9, playerCollider.end.y - playerCollider.start.y);
    playerCollider.start.set(targetX, targetY + 0.35, targetZ);
    playerCollider.end.set(targetX, targetY + 0.35 + height, targetZ);
    if (playerVelocity) playerVelocity.set(0, 0, 0);
  }

  enterSubRoom({ skySystem, playerCollider, playerVelocity, guiSystem }) {
    if (this.isOutdoorOverlay) return;
    const now = performance.now();
    if (this.inRoom || this.transitioning || now - this.lastTransitionAt < TRANSITION_COOLDOWN_MS) return;
    this.transitioning = true;
    this.lastTransitionAt = now;

    const fade = this._ensureFadeOverlay();
    fade.style.opacity = "1";
    guiSystem?.showLoadingScreen?.(`Entering ${this.bp.title || "Ancient Sub-Room"}…`);
    guiSystem?.updateLoadingProgress?.(100);

    setTimeout(() => {
      if (this.disposed) return;
      this.inRoom = true;
      if (this.parentGroup) this.parentGroup.visible = false;
      this.roomGroup.visible = true;

      this.savedFog = this.scene.fog;
      const fogHex = this.bp.room?.theme?.fogColor ?? 0x070b19;
      const fogDensity = Number(this.bp.room?.theme?.fogDensity ?? 0.022);
      this.scene.fog = new THREE.FogExp2(fogHex, fogDensity);
      if (skySystem?.setVisible) skySystem.setVisible(false);

      const sp = this.bp.playerSpawn || { x: 0, z: this.roomDepth * 0.5 - 9.5 };
      this._teleportPlayer(
        playerCollider,
        playerVelocity,
        this.roomOrigin.x + Number(sp.x || 0),
        this.roomOrigin.y + 0.25,
        this.roomOrigin.z + Number(sp.z || 0)
      );

      guiSystem?.hideLoadingScreen?.();
      fade.style.opacity = "0";
      this.transitioning = false;

      if (this.bp.introToast) {
        showRiddleToastHelper(guiSystem, this.bp.introToast, `${this.bp.id}_intro`, 8000);
      }
    }, 240);
  }

  exitSubRoom({ skySystem, playerCollider, playerVelocity, guiSystem }) {
    const now = performance.now();
    if (!this.inRoom || this.transitioning || now - this.lastTransitionAt < TRANSITION_COOLDOWN_MS) return;
    this.transitioning = true;
    this.lastTransitionAt = now;

    const fade = this._ensureFadeOverlay();
    fade.style.opacity = "1";

    setTimeout(() => {
      if (this.disposed) return;
      this.inRoom = false;
      this.roomGroup.visible = false;
      if (this.parentGroup) this.parentGroup.visible = true;

      this.scene.fog = this.savedFog;
      if (skySystem?.setVisible) skySystem.setVisible(true);

      const retOut = this.bp.outdoorReturnSpawn || { dx: 0, dz: -68.0 };
      this._teleportPlayer(
        playerCollider,
        playerVelocity,
        this.outdoorOrigin.x + Number(retOut.dx || 0),
        this.outdoorOrigin.y + 0.35,
        this.outdoorOrigin.z + Number(retOut.dz || 0)
      );

      fade.style.opacity = "0";
      this.transitioning = false;
      showRiddleToastHelper(guiSystem, `🚪 Returned from ${this.bp.title || "Sub-Room"}.`, `${this.bp.id}_exit`, 4200);
    }, 220);
  }

  clampCamera(camera) {
    if (!this.inRoom || !camera) return;
    const floorY = this.roomOrigin.y + 0.12;
    camera.position.x = Math.max(this.roomBounds.minX, Math.min(this.roomBounds.maxX, camera.position.x));
    camera.position.z = Math.max(this.roomBounds.minZ, Math.min(this.roomBounds.maxZ, camera.position.z));
    camera.position.y = Math.max(floorY + 1.1, Math.min(floorY + this.roomHeight - 1.0, camera.position.y));
  }

  getPrompt({ playerPos, genesisRuntimeSession }) {
    if (!playerPos || this.transitioning) return null;

    if (!this.inRoom && !this.isOutdoorOverlay) {
      const gate = this.bp.entryGate;
      if (gate) {
        const gx = this.outdoorOrigin.x + Number(gate.guardianDx || 0);
        const gz = this.outdoorOrigin.z + Number(gate.guardianDz || 0);
        const dist = Math.hypot(playerPos.x - gx, playerPos.z - gz);
        if (dist <= Number(gate.interactRadius || 15.0)) {
          if (this.gateUnlocked) {
            return `✨ ${gate.guardianName}: "${this.bp.title} Arch is open at the North Wall!"`;
          }
          if (this.pendingGateConfirm) {
            return `🔑 Press [E] again to CONFIRM unsealing ${this.bp.title}!`;
          }
          return `🗿 Press [E] Speak to ${gate.guardianName} — Secret ABC Glyph Crypt`;
        }
      }
      return null;
    }

    // Inside Sub-Room: Priority 1 -> Combat Relic Pulse, Priority 2 -> 3D ABC Glyphs, Priority 3 -> Reward Shrine
    const combatPrompt = this.enemyManager?.getNearestCombatPrompt(playerPos);
    if (combatPrompt) return combatPrompt;

    const glyphPrompt = this.glyphManager?.getInteractionPrompt(playerPos);
    if (glyphPrompt) return glyphPrompt;

    if (this.shrineWorld) {
      const d = Math.hypot(playerPos.x - this.shrineWorld.x, playerPos.z - this.shrineWorld.z);
      if (d <= this.shrineWorld.radius) {
        if (this.shrineClaimed) {
          return `🏆 ${this.bp.rewardShrine.title || "Glyph Vault"} Claimed! Step into the cyan Return Portal to exit.`;
        }
        if (!this.shrineUnlocked) {
          return `🔒 Vault Sealed — ${this.glyphManager ? `Spell "${this.glyphManager.targetWord}" on the 3D Glyphs` : "Defeat the Guardians"}!`;
        }
        if (this.pendingShrineConfirm) {
          return `💎 Press [E] again to CONFIRM claiming +${Number(this.bp.rewardShrine.rewardDspoinc || 30000).toLocaleString()} dSPOINC (Preview)!`;
        }
        return `💎 Press [E] Inspect ${this.bp.rewardShrine.title || "Ancient Glyph Vault"}`;
      }
    }

    return null;
  }

  tryInteract({ playerPos, genesisRuntimeSession, guiSystem, showRiddleRewardNotification, onGateUnlocked }) {
    if (!playerPos || this.transitioning) return false;
    const profile = genesisRuntimeSession?.profile || null;

    // Outdoor Guardian Gate (Inspect -> Equip / Explorer Rune -> 2-Step Confirm -> Execute)
    if (!this.inRoom && !this.isOutdoorOverlay) {
      const gate = this.bp.entryGate;
      if (!gate) return false;
      const gx = this.outdoorOrigin.x + Number(gate.guardianDx || 0);
      const gz = this.outdoorOrigin.z + Number(gate.guardianDz || 0);
      if (Math.hypot(playerPos.x - gx, playerPos.z - gz) > Number(gate.interactRadius || 15.0)) {
        this.pendingGateConfirm = false;
        return false;
      }

      if (this.gateUnlocked) {
        showRiddleToastHelper(
          guiSystem,
          `🚪 ${gate.guardianName}: "Enter the glowing arch in the North Wall to test your wits on the 3D ABC Glyphs!"`,
          `${this.bp.id}_gate_open`,
          5500
        );
        return true;
      }

      const { equippedItem, bagItem } = matchGeneticRequirement(profile, gate.requiredItemQuery);
      if (!equippedItem && !gate.allowExplorerFallback) {
        this.pendingGateConfirm = false;
        const bagHint = bagItem
          ? `You carry "${bagItem.traitValue}" in your [I] Bag — equip it first!`
          : `Requires equipping "${gate.requiredItemLabel || gate.requiredItemQuery}" in your [I] Bag.`;
        showRiddleToastHelper(
          guiSystem,
          `🗿 ${gate.guardianName}: "${gate.hintText || "Only a bearer of a Genetic Relic may unseal this crypt."}" (${bagHint})`,
          `${this.bp.id}_gate_req`,
          7200
        );
        return true;
      }

      if (!this.pendingGateConfirm) {
        this.pendingGateConfirm = true;
        const relicNote = equippedItem
          ? `Resonant Relic "${equippedItem.traitValue}" (Lv ${equippedItem.currentLevel}) detected — next ABC Glyph will pulse cyan!`
          : `Explorer Trial Mode active (equip any Genetic Item in [I] Bag for bonus ABC Glyph Resonance!).`;
        showRiddleToastHelper(
          guiSystem,
          `🗿 ${gate.guardianName}: "${gate.confirmText || "Unseal the North ABC Glyph Crypt?"}" ${relicNote} Press [E] again to confirm!`,
          `${this.bp.id}_gate_confirm`,
          7500
        );
        return true;
      }

      this.pendingGateConfirm = false;
      this.gateUnlocked = true;
      if (this.entryArchPortalMat) {
        this.entryArchPortalMat.color.setHex(0x38bdf8);
        this.entryArchPortalMat.opacity = 0.88;
      }
      showRiddleToastHelper(
        guiSystem,
        `🔓 ${this.bp.title} Unsealed! Walk into the glowing North Wall Arch to enter!`,
        `${this.bp.id}_gate_exec`,
        7000
      );
      if (typeof onGateUnlocked === "function") {
        onGateUnlocked({ controller: this, blueprint: this.bp, parentLevelId: this.parentLevelId });
      }
      return true;
    }

    // Inside Sub-Room: 1. Enemy Cheese Pulse Strike
    const attackMult = profile?.modifiers?.attackMultiplier || 1;
    if (
      this.enemyManager?.tryPlayerRelicPulse({
        playerPos,
        attackMultiplier: attackMult,
        onHitFeedback: ({ actor, damage, killed }) => {
          showRiddleToastHelper(
            guiSystem,
            killed
              ? `💥 Cheese Pulse defeated ${actor.displayName} (-${damage} HP)!`
              : `⚡ Cheese Pulse hit ${actor.displayName} (-${damage} HP → ${actor.hp}/${actor.maxHp})!`,
            `${this.bp.id}_combat`,
            2600
          );
        }
      })
    ) {
      return true;
    }

    // 2. 3D ABC Glyph Monuments
    if (this.glyphManager?.tryInteract(playerPos)) {
      if (this._lastGlyphToast) {
        showRiddleToastHelper(guiSystem, this._lastGlyphToast, `${this.bp.id}_glyph`, 5500);
        this._lastGlyphToast = null;
      }
      return true;
    }

    // 3. Central Reward Shrine (2-Step Confirm -> Execute)
    if (this.shrineWorld) {
      const d = Math.hypot(playerPos.x - this.shrineWorld.x, playerPos.z - this.shrineWorld.z);
      if (d <= this.shrineWorld.radius) {
        if (this.shrineClaimed) {
          showRiddleToastHelper(guiSystem, `🏆 Vault reward already claimed this session!`, `${this.bp.id}_shrine_done`, 4200);
          return true;
        }
        if (!this.shrineUnlocked) {
          showRiddleToastHelper(
            guiSystem,
            `🔒 Shrine Sealed: ${this.bp.glyphRiddle?.clueText || "Complete the room trial first!"}`,
            `${this.bp.id}_shrine_locked`,
            6000
          );
          return true;
        }
        const amount = Number(this.bp.rewardShrine.rewardDspoinc || 30000);
        if (!this.pendingShrineConfirm) {
          this.pendingShrineConfirm = true;
          showRiddleToastHelper(
            guiSystem,
            `💎 ${this.bp.rewardShrine.title}: Press [E] again to claim +${amount.toLocaleString()} dSPOINC (Client Preview)!`,
            `${this.bp.id}_shrine_confirm`,
            6500
          );
          return true;
        }
        this.pendingShrineConfirm = false;
        this.shrineClaimed = true;
        if (typeof showRiddleRewardNotification === "function") {
          showRiddleRewardNotification(amount, `${this.bp.rewardShrine.title} (Preview)`);
        }
        showRiddleToastHelper(
          guiSystem,
          `🎉 +${amount.toLocaleString()} dSPOINC (Preview) unlocked from ${this.bp.rewardShrine.title}!`,
          `${this.bp.id}_shrine_claimed`,
          7500
        );
        return true;
      }
    }

    return false;
  }

  update({
    dt,
    skySystem,
    playerCollider,
    playerVelocity,
    camera,
    genesisRuntimeSession,
    guiSystem,
    applyPlayerDamage,
    getGroundY
  }) {
    this.time += dt;
    if (!playerCollider) return;

    // Animate outdoor door opening when unsealed
    if (this.entryArchDoorMesh && this.gateUnlocked && this.entryArchDoorMesh.position.y < 13.4) {
      this.entryArchDoorMesh.position.y = Math.min(13.5, this.entryArchDoorMesh.position.y + dt * 7.5);
    }

    const playerPos = new THREE.Vector3().lerpVectors(playerCollider.start, playerCollider.end, 0.5);

    if (!this.inRoom && !this.isOutdoorOverlay) {
      if (this.gateUnlocked && !this.transitioning) {
        const portal = this.bp.entryPortal || { dx: 0, dz: -78.2 };
        const px = this.outdoorOrigin.x + Number(portal.dx || 0);
        const pz = this.outdoorOrigin.z + Number(portal.dz || 0);
        if (Math.hypot(playerPos.x - px, playerPos.z - pz) <= Number(portal.triggerRadius || 4.0)) {
          this.enterSubRoom({ skySystem, playerCollider, playerVelocity, guiSystem });
        }
      }
      return;
    }

    // Enclosed Sub-Room: Clamp player inside walls; Open Main Level Overlay: skip wall clamp!
    if (!this.isOutdoorOverlay) {
      for (const endPt of [playerCollider.start, playerCollider.end]) {
        endPt.x = Math.max(this.roomBounds.minX, Math.min(this.roomBounds.maxX, endPt.x));
        endPt.z = Math.max(this.roomBounds.minZ, Math.min(this.roomBounds.maxZ, endPt.z));
      }
    }
    for (const col of this.pillarColliders) {
      const dx = playerPos.x - col.x;
      const dz = playerPos.z - col.z;
      const dist = Math.hypot(dx, dz);
      const minSep = col.radius + 0.55;
      if (dist > 0.001 && dist < minSep) {
        const push = minSep - dist;
        const nx = dx / dist;
        const nz = dz / dist;
        playerCollider.start.x += nx * push;
        playerCollider.end.x += nx * push;
        playerCollider.start.z += nz * push;
        playerCollider.end.z += nz * push;
      }
    }

    // Check Return Portal
    if (
      this.returnPortalWorld &&
      !this.transitioning &&
      Math.hypot(playerPos.x - this.returnPortalWorld.x, playerPos.z - this.returnPortalWorld.z) <= this.returnPortalWorld.radius
    ) {
      this.exitSubRoom({ skySystem, playerCollider, playerVelocity, guiSystem });
      return;
    }

    // Flicker crystal torch lights + rotate shrine crystal
    for (const tl of this.torchLights) {
      tl.light.intensity = tl.baseIntensity + Math.sin(this.time * 4.3 + tl.phase) * 0.32;
    }
    if (this.shrineCrystalMesh) {
      this.shrineCrystalMesh.rotation.y += dt * 1.4;
      this.shrineCrystalMesh.position.y = this.roomOrigin.y + 0.12 + 2.5 + Math.sin(this.time * 2.4) * 0.18;
    }

    // Hazard pad check
    for (const hz of this.hazardBoxes) {
      if (
        playerPos.x >= hz.minX &&
        playerPos.x <= hz.maxX &&
        playerPos.z >= hz.minZ &&
        playerPos.z <= hz.maxZ &&
        typeof applyPlayerDamage === "function"
      ) {
        applyPlayerDamage(hz.damage, hz.label);
      }
    }

    // Update 3D ABC Glyphs (enable cyan Relic Resonance if any Genetic Item is equipped!)
    const equippedCount = genesisRuntimeSession?.profile?.equipped?.length || 0;
    this.glyphManager?.update(dt, { hasResonantRelic: equippedCount > 0 });

    // Update AI Enemies
    const attackMult = genesisRuntimeSession?.profile?.modifiers?.attackMultiplier || 1;
    this.enemyManager?.update(dt, {
      playerPos,
      playerCollider,
      playerVelocity,
      camera,
      attackMultiplier: attackMult,
      applyPlayerDamage,
      getGroundY,
      onStompFeedback: ({ actor, damage, killed }) => {
        showRiddleToastHelper(
          guiSystem,
          killed
            ? `🥾 Jump-Stomp crushed ${actor.displayName} (-${damage} HP)!`
            : `🥾 Jump-Stomp bounced off ${actor.displayName} (-${damage} HP → ${actor.hp}/${actor.maxHp})!`,
          `${this.bp.id}_stomp`,
          2600
        );
      }
    });

    if (this._lastCombatToast) {
      showRiddleToastHelper(guiSystem, this._lastCombatToast, `${this.bp.id}_clear`, 4200);
      this._lastCombatToast = null;
    }
  }

  dispose() {
    this.disposed = true;
    if (this.inRoom) {
      this.scene.fog = this.savedFog;
      if (this.parentGroup) this.parentGroup.visible = true;
      this.inRoom = false;
    }
    this.enemyManager?.dispose();
    this.glyphManager?.dispose();
    this.outdoorGroup.removeFromParent();
    this.roomGroup.removeFromParent();
    for (const g of this.geometries) g.dispose();
    for (const m of this.materials) m.dispose();
    this.geometries.length = 0;
    this.materials.length = 0;
    if (this.fadeOverlay && this.fadeOverlay.parentNode) {
      this.fadeOverlay.parentNode.removeChild(this.fadeOverlay);
    }
  }
}

/**
 * Global Level-Keyed Registry Helpers so main.js hooks stay 1-line clean across
 * all 6 Practice Levels and future 47 NFT Adventure Worlds!
 */
export async function mountBlueprintSubRoomForLevel({
  levelId,
  blueprintUrl,
  scene,
  parentGroup,
  origin,
  loadModel,
  resolveAssetPath
}) {
  disposeBlueprintSubRoomsForLevel(levelId);
  const bp = await fetchBlueprintJsonCached(blueprintUrl);
  const ctrl = new BlueprintSubRoomController({
    blueprint: bp,
    scene,
    parentLevelId: levelId,
    parentGroup,
    origin,
    loadModel,
    resolveAssetPath
  });
  await ctrl.init();
  const list = _activeRoomsByLevel.get(levelId) || [];
  list.push(ctrl);
  _activeRoomsByLevel.set(levelId, list);
  return ctrl;
}

export async function syncBlueprintSubRoomsForLevel({
  levelId,
  scene,
  parentGroup,
  origin,
  loadModel,
  resolveAssetPath,
  allowSandboxDrafts = false
}) {
  if (!levelId || !scene) return [];
  const serverPublished = await fetchPublishedServerBlueprintsForLevel(levelId);
  const drafts = allowSandboxDrafts ? readFoundryBlueprintDraftsForLevel(levelId) : [];
  const staticUrls = STATIC_LEVEL_BLUEPRINTS[levelId] || [];
  const sig = JSON.stringify({ staticUrls, serverPublished, drafts });

  if (_mountedSignatureByLevel.get(levelId) === sig && _activeRoomsByLevel.has(levelId)) {
    return _activeRoomsByLevel.get(levelId);
  }
  if (_mountingPromiseByLevel.has(levelId)) {
    return _mountingPromiseByLevel.get(levelId);
  }

  const job = (async () => {
    const staticBps = await Promise.all(
      staticUrls.map((u) => fetchBlueprintJsonCached(u).catch((err) => {
        console.error(`❌ [BLUEPRINT LOADER] Failed loading ${u}:`, err);
        return null;
      }))
    );

    const byId = new Map();
    for (const bp of staticBps) {
      if (bp && bp.id) byId.set(bp.id, bp);
    }
    for (const liveBp of serverPublished) {
      if (liveBp && liveBp.id) {
        byId.set(liveBp.id, liveBp);
      }
    }
    for (const draft of drafts) {
      if (draft && draft.id) {
        console.info(`🛠️ [BLUEPRINT FOUNDRY] Applying live sandbox draft "${draft.id}" on ${levelId}`);
        byId.set(draft.id, draft);
      }
    }

    disposeBlueprintSubRoomsForLevel(levelId);
    const controllers = [];
    for (const bp of byId.values()) {
      try {
        const ctrl = new BlueprintSubRoomController({
          blueprint: bp,
          scene,
          parentLevelId: levelId,
          parentGroup,
          origin,
          loadModel,
          resolveAssetPath
        });
        await ctrl.init();
        controllers.push(ctrl);
      } catch (err) {
        console.error(`❌ [BLUEPRINT LOADER] Failed mounting "${bp?.id}":`, err);
      }
    }
    _activeRoomsByLevel.set(levelId, controllers);
    _mountedSignatureByLevel.set(levelId, sig);
    return controllers;
  })();

  _mountingPromiseByLevel.set(levelId, job);
  try {
    return await job;
  } finally {
    _mountingPromiseByLevel.delete(levelId);
  }
}

export function getActiveBlueprintSubRoomFloorY(levelId) {
  const list = _activeRoomsByLevel.get(levelId);
  if (!Array.isArray(list)) return 0.12;
  const active = list.find((c) => c.inRoom);
  return active ? active.roomOrigin.y + 0.12 : 0.12;
}

export function listRegisteredBlueprintSubRoomsForLevel(levelId, { allowSandboxDrafts = false } = {}) {
  const key = String(levelId || "").toUpperCase();
  const byId = new Map();

  // 1. Shipped static blueprints known for this level
  if (key === "LEVEL3") {
    byId.set("LEVEL3_ABC_GLYPH_CRYPT_01", {
      id: "LEVEL3_ABC_GLYPH_CRYPT_01",
      title: "🔤 Ancient ABC Glyph Crypt",
      source: "shipped"
    });
  }

  // 2. Cached Server SQLite published blueprints (also kick off background fetch if not cached)
  const cachedServer = _serverPublishedCache.get(key);
  if (cachedServer && Array.isArray(cachedServer.blueprints)) {
    for (const bp of cachedServer.blueprints) {
      if (bp?.id && bp.room?.mode !== "outdoor_overlay") {
        byId.set(bp.id, { id: bp.id, title: `🗄️ ${bp.title || bp.id}`, source: "server_db" });
      }
    }
  } else {
    fetchPublishedServerBlueprintsForLevel(key);
  }

  // 3. Active mounted controllers (covers freshly loaded static/DB rooms)
  const mounted = _activeRoomsByLevel.get(key);
  if (Array.isArray(mounted)) {
    for (const ctrl of mounted) {
      if (ctrl?.bp?.id && !ctrl.isOutdoorOverlay) {
        byId.set(ctrl.bp.id, { id: ctrl.bp.id, title: `🗺️ ${ctrl.bp.title || ctrl.bp.id}`, source: "mounted" });
      }
    }
  }

  // 4. Local Foundry sandbox drafts
  if (allowSandboxDrafts) {
    for (const draft of readFoundryBlueprintDraftsForLevel(key)) {
      if (draft?.id && draft.room?.mode !== "outdoor_overlay") {
        byId.set(draft.id, { id: draft.id, title: `🧪 ${draft.title || draft.id}`, source: "sandbox" });
      }
    }
  }

  return Array.from(byId.values());
}

export function enterBlueprintSubRoomById(levelId, blueprintId, ctx) {
  const list = _activeRoomsByLevel.get(levelId);
  if (!Array.isArray(list)) return false;
  const ctrl = list.find((c) => c?.bp?.id === blueprintId);
  if (!ctrl) return false;
  ctrl.gateUnlocked = true;
  ctrl.lastTransitionAt = 0;
  ctrl.enterSubRoom(ctx);
  return true;
}

export function isInBlueprintSubRoom(levelId) {
  const list = _activeRoomsByLevel.get(levelId);
  return Array.isArray(list) ? list.some((c) => c.inRoom) : false;
}

export function updateBlueprintSubRoomsForLevel(levelId, ctx) {
  const list = _activeRoomsByLevel.get(levelId);
  if (!Array.isArray(list)) return;
  for (const ctrl of list) {
    ctrl.update(ctx);
  }
}

export function getBlueprintSubRoomPromptForLevel(levelId, ctx) {
  const list = _activeRoomsByLevel.get(levelId);
  if (!Array.isArray(list)) return null;
  for (const ctrl of list) {
    const p = ctrl.getPrompt(ctx);
    if (p) return p;
  }
  return null;
}

export function tryInteractBlueprintSubRoomsForLevel(levelId, ctx) {
  const list = _activeRoomsByLevel.get(levelId);
  if (!Array.isArray(list)) return false;
  for (const ctrl of list) {
    if (ctrl.tryInteract(ctx)) return true;
  }
  return false;
}

export function clampBlueprintSubRoomCameraForLevel(levelId, camera) {
  const list = _activeRoomsByLevel.get(levelId);
  if (!Array.isArray(list)) return;
  for (const ctrl of list) {
    ctrl.clampCamera(camera);
  }
}

export function exitAllBlueprintSubRooms({ skySystem = null, playerCollider = null, playerVelocity = null } = {}) {
  for (const list of _activeRoomsByLevel.values()) {
    for (const ctrl of list) {
      if (ctrl.inRoom) {
        ctrl.inRoom = false;
        ctrl.transitioning = false;
        ctrl.roomGroup.visible = false;
        if (ctrl.parentGroup) ctrl.parentGroup.visible = true;
        ctrl.scene.fog = ctrl.savedFog;
        if (skySystem?.setVisible) skySystem.setVisible(true);
        if (playerCollider) {
          const retOut = ctrl.bp.outdoorReturnSpawn || { dx: 0, dz: -68.0 };
          ctrl._teleportPlayer(
            playerCollider,
            playerVelocity,
            ctrl.outdoorOrigin.x + Number(retOut.dx || 0),
            ctrl.outdoorOrigin.y + 0.35,
            ctrl.outdoorOrigin.z + Number(retOut.dz || 0)
          );
        }
      }
    }
  }
}

export function disposeBlueprintSubRoomsForLevel(levelId = null) {
  if (levelId === null) {
    for (const list of _activeRoomsByLevel.values()) {
      for (const ctrl of list) ctrl.dispose();
    }
    _activeRoomsByLevel.clear();
    _mountedSignatureByLevel.clear();
    return;
  }
  const list = _activeRoomsByLevel.get(levelId);
  _mountedSignatureByLevel.delete(levelId);
  if (!Array.isArray(list)) return;
  for (const ctrl of list) ctrl.dispose();
  _activeRoomsByLevel.delete(levelId);
}
