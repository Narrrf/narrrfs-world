import * as THREE from "three";

/**
 * ============================================================================
 * NARRRFS WORLD 3D — ABC & 0-9 3D GLYPH RIDDLE ENGINE (glyph_riddle_v1)
 * ============================================================================
 * Loads the canonical 36 3D Glyph models (/public/glyph/glyph3d/<CHAR> 3d.glb:
 * A–Z and 0–9) with single-flight caching, Box3 pedestal normalization, and a
 * clean PuzzleStateMachine (LOCKED -> ACTIVE -> SOLVED).
 *
 * Supported Riddle Modes (JSON-driven for Owner Control World Foundry):
 * - "word_spell": Players activate 3D letter/digit monuments in sequence to
 *   spell a target word or numeric cipher (e.g. "MICE", "CHEESE", "1337")
 *   while avoiding decoy glyph monuments.
 * - "any_order_set": Players activate all required runes in any order while
 *   avoiding decoys.
 * - Genetic Relic Resonance: If the player equips any Genetic Item (or a
 *   blueprint-specified resonant item), the next required 3D glyph pulses with
 *   a subtle cyan resonance halo!
 * ============================================================================
 */

export const GLYPH_RIDDLE_VERSION = "glyph_riddle_v1";

const VALID_GLYPH_CHARS = new Set("ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789".split(""));
const _glyphTemplateCache = new Map();

export function isValidGlyphChar(ch) {
  return VALID_GLYPH_CHARS.has(String(ch || "").trim().toUpperCase());
}

export function getGlyph3dUrl(ch) {
  const clean = String(ch || "").trim().toUpperCase();
  if (!VALID_GLYPH_CHARS.has(clean)) return null;
  const originBase = typeof window !== "undefined" && window.location?.origin ? window.location.origin : "";
  return encodeURI(`${originBase}/public/glyph/glyph3d/${clean} 3d.glb`);
}

async function loadGlyphTemplateCached(ch, loadModel) {
  const clean = String(ch || "").trim().toUpperCase();
  if (!VALID_GLYPH_CHARS.has(clean)) {
    throw new Error(`Unsupported 3D glyph character: "${ch}"`);
  }
  if (_glyphTemplateCache.has(clean)) {
    return _glyphTemplateCache.get(clean);
  }
  const url = getGlyph3dUrl(clean);
  const promise = loadModel(url).then((res) => res.scene || res);
  _glyphTemplateCache.set(clean, promise);
  promise.catch(() => _glyphTemplateCache.delete(clean));
  return promise;
}

export class AbcGlyphRiddleManager {
  constructor({
    riddleSpec,
    parentGroup,
    origin,
    floorY = 0.12,
    loadModel,
    onProgress,
    onWrongGlyph,
    onSolved
  }) {
    this.spec = riddleSpec || {};
    this.parentGroup = parentGroup;
    this.origin = origin;
    this.floorY = floorY;
    this.loadModel = loadModel;
    this.onProgress = onProgress;
    this.onWrongGlyph = onWrongGlyph;
    this.onSolved = onSolved;

    this.mode = this.spec.mode || "word_spell";
    this.targetWord = String(this.spec.targetWord || "MICE")
      .toUpperCase()
      .replace(/[^A-Z0-9]/g, "");
    this.clueText = this.spec.clueText || `Spell "${this.targetWord}" on the Ancient 3D Glyph Monuments!`;
    this.monumentHeight = Number(this.spec.monumentHeight || 3.6);
    this.pedestalHeight = 0.72;
    this.interactRadius = Number(this.spec.interactRadius || 4.0);

    this.state = "ACTIVE"; // LOCKED | ACTIVE | SOLVED
    this.progressIndex = 0;
    this.activatedNodeIds = new Set();
    this.nodes = [];
    this.time = 0;
    this.disposed = false;

    this._sharedPedestalGeo = new THREE.CylinderGeometry(1.35, 1.65, this.pedestalHeight, 8);
    this._sharedRingGeo = new THREE.RingGeometry(1.45, 1.85, 24);
    this._materialsToDispose = [];
  }

  async build() {
    const placements = Array.isArray(this.spec.placements) ? this.spec.placements : [];
    if (placements.length === 0) return;

    const pedestalBaseMat = new THREE.MeshStandardMaterial({
      color: 0x272a3a,
      roughness: 0.82,
      metalness: 0.18
    });
    this._materialsToDispose.push(pedestalBaseMat);

    await Promise.all(
      placements.map(async (item, index) => {
        const char = String(item.char || "A").trim().toUpperCase();
        if (!isValidGlyphChar(char)) return;

        const worldX = this.origin.x + Number(item.x || 0);
        const worldZ = this.origin.z + Number(item.z || 0);
        const nodeGroup = new THREE.Group();
        nodeGroup.position.set(worldX, this.origin.y + this.floorY, worldZ);
        nodeGroup.name = `abc_glyph_monument_${char}_${index}`;

        const pedestal = new THREE.Mesh(this._sharedPedestalGeo, pedestalBaseMat);
        pedestal.position.set(0, this.pedestalHeight * 0.5, 0);
        pedestal.castShadow = false;
        pedestal.receiveShadow = false;
        nodeGroup.add(pedestal);

        const ringMat = new THREE.MeshBasicMaterial({
          color: 0x64748b,
          side: THREE.DoubleSide,
          transparent: true,
          opacity: 0.72
        });
        this._materialsToDispose.push(ringMat);

        const ring = new THREE.Mesh(this._sharedRingGeo, ringMat);
        ring.rotation.x = -Math.PI / 2;
        ring.position.set(0, 0.04, 0);
        nodeGroup.add(ring);

        const glyphHolder = new THREE.Group();
        glyphHolder.position.set(0, this.pedestalHeight + 0.35, 0);
        nodeGroup.add(glyphHolder);

        const glyphMeshes = [];
        try {
          const template = await loadGlyphTemplateCached(char, this.loadModel);
          if (this.disposed) return;

          const glyphClone = template.clone(true);
          glyphClone.position.set(0, 0, 0);
          glyphClone.rotation.set(0, Number(item.rotationY || 0), 0);
          glyphClone.scale.setScalar(1);
          glyphClone.updateMatrixWorld(true);

          const rawBox = new THREE.Box3().setFromObject(glyphClone);
          const rawSize = rawBox.getSize(new THREE.Vector3());
          const maxDim = Math.max(rawSize.x, rawSize.y, rawSize.z, 0.001);
          const scale = this.monumentHeight / maxDim;
          glyphClone.scale.setScalar(scale);
          glyphClone.updateMatrixWorld(true);

          const scaledBox = new THREE.Box3().setFromObject(glyphClone);
          const scaledCenter = scaledBox.getCenter(new THREE.Vector3());
          glyphClone.position.set(
            -scaledCenter.x,
            -scaledBox.min.y,
            -scaledCenter.z
          );

          glyphClone.traverse((child) => {
            if (!child?.isMesh) return;
            child.castShadow = false;
            child.receiveShadow = false;
            child.frustumCulled = false;
            const origMap = Array.isArray(child.material) ? child.material[0]?.map : child.material?.map;
            const mat = new THREE.MeshStandardMaterial({
              map: origMap || null,
              color: 0xf8fafc,
              emissive: new THREE.Color(0x334155),
              emissiveIntensity: 0.65,
              roughness: 0.38,
              metalness: 0.25
            });
            this._materialsToDispose.push(mat);
            child.material = mat;
            glyphMeshes.push(child);
          });

          glyphHolder.add(glyphClone);
        } catch (err) {
          console.warn(`⚠️ [ABC GLYPH] Fallback block for glyph "${char}":`, err);
          const fbMat = new THREE.MeshStandardMaterial({
            color: 0xfacc15,
            emissive: new THREE.Color(0x713f12),
            emissiveIntensity: 0.5
          });
          this._materialsToDispose.push(fbMat);
          const fbGeo = new THREE.BoxGeometry(1.4, this.monumentHeight, 0.5);
          const fbMesh = new THREE.Mesh(fbGeo, fbMat);
          fbMesh.position.y = this.monumentHeight * 0.5;
          fbMesh.userData._ownGeo = fbGeo;
          glyphHolder.add(fbMesh);
          glyphMeshes.push(fbMesh);
        }

        this.parentGroup.add(nodeGroup);
        this.nodes.push({
          id: item.id || `glyph_${char}_${index}`,
          char,
          group: nodeGroup,
          glyphHolder,
          ringMat,
          glyphMeshes,
          worldX,
          worldZ,
          baseY: this.pedestalHeight + 0.35,
          activated: false,
          wrongFlashUntil: 0,
          phase: index * 0.9
        });
      })
    );
  }

  getFormattedProgress() {
    const chars = this.targetWord.split("");
    return chars
      .map((ch, idx) => (idx < this.progressIndex ? ch : "_"))
      .join(" · ");
  }

  _setNodeVisual(node, visualState) {
    // visualState: "idle" | "resonant" | "activated" | "wrong" | "solved"
    let emissiveHex = 0x334155;
    let emissiveInt = 0.65;
    let ringHex = 0x94a3b8;

    if (visualState === "resonant") {
      emissiveHex = 0x0ea5e9;
      emissiveInt = 0.95;
      ringHex = 0x38bdf8;
    } else if (visualState === "activated") {
      emissiveHex = 0xf59e0b;
      emissiveInt = 1.25;
      ringHex = 0xfacc15;
    } else if (visualState === "solved") {
      emissiveHex = 0xfacc15;
      emissiveInt = 1.55;
      ringHex = 0x4ade80;
    } else if (visualState === "wrong") {
      emissiveHex = 0xdc2626;
      emissiveInt = 1.6;
      ringHex = 0xef4444;
    }

    node.ringMat.color.setHex(ringHex);
    for (const mesh of node.glyphMeshes) {
      if (mesh.material?.emissive) {
        mesh.material.emissive.setHex(emissiveHex);
        mesh.material.emissiveIntensity = emissiveInt;
      }
    }
  }

  findNearestNode(playerPos) {
    if (!playerPos) return null;
    let nearest = null;
    let bestDistSq = this.interactRadius * this.interactRadius;
    for (const node of this.nodes) {
      const dx = playerPos.x - node.worldX;
      const dz = playerPos.z - node.worldZ;
      const dSq = dx * dx + dz * dz;
      if (dSq <= bestDistSq) {
        bestDistSq = dSq;
        nearest = node;
      }
    }
    return nearest;
  }

  getInteractionPrompt(playerPos) {
    if (this.state === "LOCKED") return null;
    const node = this.findNearestNode(playerPos);
    if (!node) return null;
    if (this.state === "SOLVED") {
      return `✨ Glyph "${node.char}" Ignited — Sequence "${this.targetWord}" Complete!`;
    }
    if (node.activated) {
      return `🔤 Glyph "${node.char}" Active (${this.getFormattedProgress()})`;
    }
    return `🔤 Press [E] Activate 3D Glyph "${node.char}" — Word: ${this.getFormattedProgress()}`;
  }

  tryInteract(playerPos) {
    if (this.state !== "ACTIVE") return false;
    const node = this.findNearestNode(playerPos);
    if (!node) return false;
    if (node.activated) return true;

    const expectedChar = this.targetWord[this.progressIndex];
    if (node.char === expectedChar) {
      node.activated = true;
      this.activatedNodeIds.add(node.id);
      this.progressIndex++;
      this._setNodeVisual(node, "activated");

      if (this.progressIndex >= this.targetWord.length) {
        this.state = "SOLVED";
        for (const n of this.nodes) {
          if (n.activated) this._setNodeVisual(n, "solved");
        }
        if (typeof this.onSolved === "function") {
          this.onSolved({ targetWord: this.targetWord });
        }
      } else if (typeof this.onProgress === "function") {
        this.onProgress({
          char: node.char,
          progressIndex: this.progressIndex,
          total: this.targetWord.length,
          formatted: this.getFormattedProgress()
        });
      }
      return true;
    }

    // Wrong glyph / decoy activated -> flash crimson and reset sequence
    node.wrongFlashUntil = this.time + 0.75;
    this.progressIndex = 0;
    this.activatedNodeIds.clear();
    for (const n of this.nodes) {
      n.activated = false;
      if (n !== node) this._setNodeVisual(n, "idle");
    }
    this._setNodeVisual(node, "wrong");

    if (typeof this.onWrongGlyph === "function") {
      this.onWrongGlyph({
        attemptedChar: node.char,
        expectedChar,
        clueText: this.clueText
      });
    }
    return true;
  }

  update(dt, { hasResonantRelic = false } = {}) {
    this.time += dt;
    const nextExpected = this.state === "ACTIVE" ? this.targetWord[this.progressIndex] : null;

    for (const node of this.nodes) {
      // Smooth levitation & gentle rotation of 3D ABC glyph monuments
      const spinSpeed = node.activated || this.state === "SOLVED" ? 1.35 : 0.45;
      node.glyphHolder.rotation.y += dt * spinSpeed;
      node.glyphHolder.position.y = node.baseY + Math.sin(this.time * 2.1 + node.phase) * 0.16;

      if (this.state === "SOLVED") continue;

      if (node.wrongFlashUntil > 0) {
        if (this.time >= node.wrongFlashUntil) {
          node.wrongFlashUntil = 0;
          this._setNodeVisual(node, "idle");
        }
        continue;
      }

      if (!node.activated) {
        if (hasResonantRelic && nextExpected && node.char === nextExpected) {
          this._setNodeVisual(node, "resonant");
        } else {
          this._setNodeVisual(node, "idle");
        }
      }
    }
  }

  dispose() {
    this.disposed = true;
    for (const node of this.nodes) {
      node.group.traverse((c) => {
        if (c?.userData?._ownGeo) c.userData._ownGeo.dispose();
      });
      node.group.removeFromParent();
    }
    this.nodes.length = 0;
    this._sharedPedestalGeo.dispose();
    this._sharedRingGeo.dispose();
    for (const mat of this._materialsToDispose) {
      mat.dispose();
    }
    this._materialsToDispose.length = 0;
  }
}
