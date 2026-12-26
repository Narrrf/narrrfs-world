import * as THREE from "three";

const DEFAULT_SLOT_1 = {
  catalog_id: "slot_gun_standard",
  trait_type: "Accessories",
  trait_value: "Gun Standard",
  display_title: "Gun Standard",
  image_path: ""
};

const DEFAULT_SLOT_2 = {
  catalog_id: "slot_gun_special",
  trait_type: "Accessories",
  trait_value: "Gun Special",
  display_title: "Gun Special",
  image_path: ""
};

function normalizeKey(value) {
  return String(value || "").trim().toLowerCase();
}

function isGunStandardItem(item) {
  const tv = normalizeKey(item?.trait_value);
  const dt = normalizeKey(item?.display_title);
  return tv === "gun standard" || dt === "gun standard" || tv === "gun" || dt === "gun";
}

function isGunSpecialItem(item) {
  const tv = normalizeKey(item?.trait_value);
  const dt = normalizeKey(item?.display_title);
  return tv === "gun special" || dt === "gun special";
}

function buildOwnedLookup(ownedItems = []) {
  const map = new Map();
  for (const item of Array.isArray(ownedItems) ? ownedItems : []) {
    const val = normalizeKey(item?.traitValue ?? item?.trait_value);
    const lv = Math.max(1, Number(item?.currentLevel ?? item?.current_level ?? 1) || 1);
    if (!val) continue;
    const prev = map.get(val) || 0;
    if (lv > prev) map.set(val, lv);
  }
  return map;
}

function resolveGeneticModelCandidates(rawPath, resolveAssetPath) {
  const trimmed = String(rawPath || "").trim();
  if (!trimmed || !/\.glb(\?|$)/i.test(trimmed)) return [];
  const origin = typeof window !== "undefined" ? window.location.origin : "";
  const candidates = [];
  const pushUnique = (p) => {
    if (!p) return;
    if (p.startsWith("/") && origin) {
      const full = `${origin}${p}`;
      if (!candidates.includes(full)) candidates.push(full);
    }
    if (!candidates.includes(p)) candidates.push(p);
  };
  if (/^\/public\/three\.js\/public\/genetic\//i.test(trimmed)) {
    pushUnique(trimmed.replace(/^\/public\/three\.js\/public\/genetic\//i, "/public/img/genetic/glb/"));
  } else if (/^\/public\/img\/genetic\/glb\//i.test(trimmed)) {
    pushUnique(trimmed.replace(/^\/public\/img\/genetic\/glb\//i, "/public/three.js/public/genetic/"));
  }
  pushUnique(trimmed);
  if (typeof resolveAssetPath === "function") {
    pushUnique(resolveAssetPath(trimmed.replace(/^\/+/, "")));
  }
  return candidates;
}

function createGalleryLabelSprite(slotNumber, title, subtitle, isOwned) {
  const canvas = document.createElement("canvas");
  canvas.width = 320;
  canvas.height = 112;
  const ctx = canvas.getContext("2d");

  ctx.fillStyle = isOwned ? "rgba(6, 40, 28, 0.94)" : "rgba(15, 23, 42, 0.92)";
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  ctx.strokeStyle = isOwned ? "#34d399" : "rgba(255, 224, 102, 0.72)";
  ctx.lineWidth = 4;
  ctx.strokeRect(4, 4, canvas.width - 8, canvas.height - 8);

  ctx.fillStyle = isOwned ? "#6ee7b7" : "#ffe066";
  ctx.font = "bold 20px 'Montserrat', Arial, sans-serif";
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";
  const topLine = `#${slotNumber} · ${String(title || "Genetic Item").slice(0, 22)}`;
  ctx.fillText(topLine, canvas.width / 2, 36);

  ctx.fillStyle = isOwned ? "#fef08a" : "#cbd5e1";
  ctx.font = isOwned ? "bold 17px 'Montserrat', Arial, sans-serif" : "600 15px 'Montserrat', Arial, sans-serif";
  ctx.fillText(String(subtitle || "").slice(0, 28), canvas.width / 2, 74);

  const texture = new THREE.CanvasTexture(canvas);
  texture.minFilter = THREE.LinearFilter;
  texture.magFilter = THREE.LinearFilter;
  return new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, transparent: true }));
}

function normalizeModelOnPedestal(root, x, y, z, faceLeft) {
  root.position.set(0, 0, 0);
  root.rotation.set(0, faceLeft ? Math.PI / 2 : -Math.PI / 2, 0);
  root.updateMatrixWorld(true);
  const box = new THREE.Box3().setFromObject(root);
  const size = box.getSize(new THREE.Vector3());
  const maxDim = Math.max(size.x, size.y, size.z, 0.001);
  const scale = 1.05 / maxDim;
  root.scale.setScalar(scale);
  root.updateMatrixWorld(true);
  const scaledBox = new THREE.Box3().setFromObject(root);
  const center = scaledBox.getCenter(new THREE.Vector3());
  root.position.set(
    x - center.x,
    y - scaledBox.min.y,
    z - center.z
  );
  root.updateMatrixWorld(true);
}

/**
 * Build Level 2's Center Gallery from Owner Control's Genetic Catalog.
 * Slot 1 = Gun Standard, Slot 2 = Gun Special, marked if owned by the player.
 */
export async function buildLevel2GeneticGallery({
  scene,
  origin,
  rowConfig,
  level2State,
  apiBaseUrl = "",
  loadModel,
  resolveAssetPath,
  ownedItems = []
}) {
  if (!scene || !origin || !rowConfig || !level2State) return;
  if (level2State.primaryWeaponPedestals && level2State.primaryWeaponPedestals.length > 0) return;

  level2State.primaryWeaponPedestals = level2State.primaryWeaponPedestals || [];
  level2State.primaryWeaponLabels = level2State.primaryWeaponLabels || [];
  level2State.primaryWeaponModels = level2State.primaryWeaponModels || [];

  let catalogItems = [];
  try {
    const res = await fetch(`${apiBaseUrl}/api/user/get-genetic-3d-catalog.php`, {
      method: "GET",
      credentials: "include",
      headers: { Accept: "application/json" }
    });
    if (res.ok) {
      const json = await res.json();
      if (json?.success && Array.isArray(json.items)) {
        catalogItems = json.items;
      }
    }
  } catch (err) {
    console.warn("⚠️ [LEVEL 2] Failed to fetch genetic 3D catalog, using Gun defaults:", err);
  }

  let slot1 = catalogItems.find(isGunStandardItem) || { ...DEFAULT_SLOT_1 };
  let slot2 = catalogItems.find(isGunSpecialItem) || { ...DEFAULT_SLOT_2 };
  const remaining = catalogItems.filter((item) => item !== slot1 && item !== slot2);
  const orderedSlots = [slot1, slot2, ...remaining];

  const ownedLookup = buildOwnedLookup(ownedItems);
  const centerZ = origin.z + 11;
  const {
    lanesPerSide = 2,
    baseOffsetX = 3.5,
    laneSpacing = 1.25,
    laneOffsets,
    positionsPerLane = 10,
    startOffsetZ = 4,
    forwardSpacing = 3.6,
    pedestalHeight = 0.18,
    labelHeight = 0.9
  } = rowConfig;

  const totalLanes = lanesPerSide * 2;
  const dynamicPositionsPerLane = Math.max(positionsPerLane, Math.ceil(orderedSlots.length / totalLanes));

  const pedestalGeo = new THREE.BoxGeometry(1.2, 0.35, 1.2);
  const standardPedMat = new THREE.MeshStandardMaterial({
    color: 0xf8fafc,
    emissive: 0x1e293b,
    emissiveIntensity: 0.15
  });
  const ownedPedMat = new THREE.MeshStandardMaterial({
    color: 0xd1fae5,
    emissive: 0x10b981,
    emissiveIntensity: 0.35
  });
  const placeholderGeo = new THREE.OctahedronGeometry(0.28, 0);
  const placeholderMat = new THREE.MeshStandardMaterial({
    color: 0xfacc15,
    emissive: 0xa16207,
    emissiveIntensity: 0.4,
    wireframe: true
  });

  const placeGeneticSlot = async (x, z, item, slotNumber, faceLeft) => {
    const title = item.display_title || item.trait_value || `Genetic #${slotNumber}`;
    const ownedLv =
      ownedLookup.get(normalizeKey(item.trait_value)) ||
      ownedLookup.get(normalizeKey(item.display_title)) ||
      0;
    const isOwned = ownedLv > 0;

    const pedestal = new THREE.Mesh(pedestalGeo, isOwned ? ownedPedMat : standardPedMat);
    pedestal.position.set(x, origin.y + pedestalHeight, z);
    pedestal.userData.isLevel2GeneticPedestal = true;
    scene.add(pedestal);
    level2State.primaryWeaponPedestals.push(pedestal);

    const candidates = resolveGeneticModelCandidates(item.image_path, resolveAssetPath);
    let loadedRoot = null;
    if (typeof loadModel === "function" && candidates.length > 0) {
      for (const candidateUrl of candidates) {
        try {
          const result = await loadModel(candidateUrl);
          const rawScene = result?.scene || result;
          if (rawScene) {
            loadedRoot = rawScene.clone ? rawScene.clone(true) : rawScene;
            break;
          }
        } catch {
          // Try next fallback path
        }
      }
    }

    const subtitle = isOwned
      ? `✅ OWNED · Lv ${ownedLv}`
      : (loadedRoot ? `${item.trait_type || "Genetic"}` : `${item.trait_type || "Genetic"} · ⏳ No GLB`);

    const label = createGalleryLabelSprite(slotNumber, title, subtitle, isOwned);
    label.position.set(x, origin.y + pedestalHeight + labelHeight + 0.35, z);
    label.scale.set(1.9, 0.68, 1);
    scene.add(label);
    level2State.primaryWeaponLabels.push(label);

    if (loadedRoot) {
      normalizeModelOnPedestal(loadedRoot, x, origin.y + pedestalHeight + 0.22, z, faceLeft);
      scene.add(loadedRoot);
      level2State.primaryWeaponModels.push(loadedRoot);
    } else {
      const holo = new THREE.Mesh(placeholderGeo, placeholderMat);
      holo.position.set(x, origin.y + pedestalHeight + 0.58, z);
      scene.add(holo);
      level2State.primaryWeaponModels.push(holo);
    }
  };

  let slotIndex = 0;
  // Place Slot 1 (Left) & Slot 2 (Right) at row 0, then fill rows cleanly outward
  for (let pos = 0; pos < dynamicPositionsPerLane && slotIndex < orderedSlots.length; pos++) {
    const z = centerZ + startOffsetZ + pos * forwardSpacing;
    for (let lane = 0; lane < lanesPerSide && slotIndex < orderedSlots.length; lane++) {
      const laneOffset =
        Array.isArray(laneOffsets) && typeof laneOffsets[lane] === "number"
          ? laneOffsets[lane]
          : baseOffsetX + lane * laneSpacing;
      for (const direction of [-1, 1]) {
        if (slotIndex >= orderedSlots.length) break;
        const item = orderedSlots[slotIndex];
        const slotNumber = slotIndex + 1;
        slotIndex += 1;
        placeGeneticSlot(origin.x + direction * laneOffset, z, item, slotNumber, direction < 0);
      }
    }
  }

  console.log("🧬 [LEVEL 2] Genetic 3D Center Gallery initialized:", {
    totalItems: orderedSlots.length,
    slot1: slot1.display_title || slot1.trait_value,
    slot2: slot2.display_title || slot2.trait_value
  });
}

/**
 * Build Level 2's Back Corridor from disabled/hidden Genetic Catalog items.
 */
export async function buildLevel2DisabledGeneticCorridor({
  scene,
  origin,
  rowConfig,
  level2State,
  apiBaseUrl = "",
  loadModel,
  resolveAssetPath,
  ownedItems = []
}) {
  if (!scene || !origin || !rowConfig || !level2State) return;
  if (level2State.accessoryPedestals && level2State.accessoryPedestals.length > 0) return;

  level2State.accessoryPedestals = level2State.accessoryPedestals || [];
  level2State.accessoryLabels = level2State.accessoryLabels || [];
  level2State.accessoryModels = level2State.accessoryModels || [];

  let disabledItems = [];
  try {
    const res = await fetch(`${apiBaseUrl}/api/user/get-genetic-3d-catalog.php`, {
      method: "GET",
      credentials: "include",
      headers: { Accept: "application/json" }
    });
    if (res.ok) {
      const json = await res.json();
      if (json?.success && Array.isArray(json.disabled_items)) {
        disabledItems = json.disabled_items;
      }
    }
  } catch (err) {
    console.warn("⚠️ [LEVEL 2] Failed to fetch disabled genetic items:", err);
  }

  if (disabledItems.length === 0) {
    console.log("🔒 [LEVEL 2] No disabled Genetic items found in catalog.");
    return;
  }

  const ownedLookup = buildOwnedLookup(ownedItems);
  const {
    laneOffsets = [-1.45, 1.45],
    positionsPerLane = 7,
    startOffsetZ = -12,
    forwardSpacing = 3.4,
    pedestalHeight = 0.16,
    labelHeight = 0.7
  } = rowConfig;

  const centerZ = origin.z + 11;
  const rowsNeeded = Math.max(positionsPerLane, Math.ceil(disabledItems.length / Math.max(1, laneOffsets.length)));

  const pedestalGeo = new THREE.BoxGeometry(0.95, 0.28, 0.95);
  const disabledPedMat = new THREE.MeshStandardMaterial({
    color: 0xe2e8f0,
    emissive: 0x6366f1,
    emissiveIntensity: 0.22
  });
  const ownedDisabledPedMat = new THREE.MeshStandardMaterial({
    color: 0xd1fae5,
    emissive: 0x10b981,
    emissiveIntensity: 0.35
  });
  const placeholderGeo = new THREE.OctahedronGeometry(0.24, 0);
  const placeholderMat = new THREE.MeshStandardMaterial({
    color: 0xa78bfa,
    emissive: 0x6d28d9,
    emissiveIntensity: 0.45,
    wireframe: true
  });

  const placeDisabledSlot = async (x, z, item, idx, faceLeft) => {
    const title = item.display_title || item.trait_value || `Disabled #${idx}`;
    const ownedLv =
      ownedLookup.get(normalizeKey(item.trait_value)) ||
      ownedLookup.get(normalizeKey(item.display_title)) ||
      0;
    const isOwned = ownedLv > 0;

    const pedestal = new THREE.Mesh(pedestalGeo, isOwned ? ownedDisabledPedMat : disabledPedMat);
    pedestal.position.set(x, origin.y + pedestalHeight, z);
    pedestal.userData.isLevel2DisabledGeneticPedestal = true;
    scene.add(pedestal);
    level2State.accessoryPedestals.push(pedestal);

    const candidates = resolveGeneticModelCandidates(item.image_path, resolveAssetPath);
    let loadedRoot = null;
    if (typeof loadModel === "function" && candidates.length > 0) {
      for (const candidateUrl of candidates) {
        try {
          const result = await loadModel(candidateUrl);
          const rawScene = result?.scene || result;
          if (rawScene) {
            loadedRoot = rawScene.clone ? rawScene.clone(true) : rawScene;
            break;
          }
        } catch {
          // Try next fallback path
        }
      }
    }

    const subtitle = isOwned
      ? `✅ OWNED · 🔒 DISABLED`
      : (loadedRoot ? `🔒 DISABLED · ${item.trait_type || "Genetic"}` : `🔒 DISABLED · ⏳ No GLB`);

    const label = createGalleryLabelSprite(`D${idx}`, title, subtitle, isOwned);
    label.position.set(x, origin.y + pedestalHeight + labelHeight + 0.3, z);
    label.scale.set(1.75, 0.62, 1);
    scene.add(label);
    level2State.accessoryLabels.push(label);

    if (loadedRoot) {
      normalizeModelOnPedestal(loadedRoot, x, origin.y + pedestalHeight + 0.18, z, faceLeft);
      scene.add(loadedRoot);
      level2State.accessoryModels.push(loadedRoot);
    } else {
      const holo = new THREE.Mesh(placeholderGeo, placeholderMat);
      holo.position.set(x, origin.y + pedestalHeight + 0.5, z);
      scene.add(holo);
      level2State.accessoryModels.push(holo);
    }
  };

  let idx = 0;
  for (let pos = 0; pos < rowsNeeded && idx < disabledItems.length; pos++) {
    const z = centerZ + startOffsetZ - pos * forwardSpacing;
    for (let lane = 0; lane < laneOffsets.length && idx < disabledItems.length; lane++) {
      const x = origin.x + laneOffsets[lane];
      const item = disabledItems[idx];
      idx += 1;
      placeDisabledSlot(x, z, item, idx, laneOffsets[lane] < 0);
    }
  }

  console.log("🔒 [LEVEL 2] Disabled Genetic Corridor initialized:", {
    disabledCount: disabledItems.length
  });
}

export function disposeLevel2GeneticGallery(level2State) {
  if (!level2State) return;
  const disposeObj = (obj) => {
    if (!obj) return;
    obj.traverse?.((child) => {
      if (child.isMesh || child.isSprite) {
        child.geometry?.dispose?.();
        const mats = Array.isArray(child.material) ? child.material : [child.material];
        for (const m of mats) {
          if (!m) continue;
          m.map?.dispose?.();
          m.dispose?.();
        }
      }
    });
    obj.removeFromParent?.();
  };

  for (const p of level2State.primaryWeaponPedestals || []) disposeObj(p);
  for (const l of level2State.primaryWeaponLabels || []) disposeObj(l);
  for (const m of level2State.primaryWeaponModels || []) disposeObj(m);
  level2State.primaryWeaponPedestals = [];
  level2State.primaryWeaponLabels = [];
  level2State.primaryWeaponModels = [];
}
