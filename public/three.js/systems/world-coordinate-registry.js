/**
 * ============================================================================
 * NARRRFS WORLD 3D — CENTRAL WORLD COORDINATE REGISTRY & OVERLAP VERIFIER
 * ============================================================================
 * Pure ES module (zero `three` dependency) shared by browser runtime and Node
 * CLI validation fixtures (`test-threejs-world-coordinate-isolation-v1.mjs`).
 *
 * Canonical Disjoint Coordinate Bands:
 * 1. Legacy Main Levels (LEVEL1–LEVEL6):
 *    - LEVEL1 (60, 1, 60), 120×120  [LEGACY_ORIGIN_ZERO]
 *    - LEVEL2 (0, 0, 600), 60×60
 *    - LEVEL3 (0, 0, 800), 160×160
 *    - LEVEL4 (0, 0, 1000), 160×160
 *    - LEVEL5 (0, 0, 0), 160×160    [LEGACY_ORIGIN_ZERO]
 *    - LEVEL6 (0, 0, 0), 160×160    [LEGACY_ORIGIN_ZERO]
 *    NOTE: Only LEVEL1/LEVEL5/LEVEL6 main_level entries share the historical
 *    `LEGACY_ORIGIN_ZERO` exemption (never active simultaneously; isolated by
 *    `cleanupAllLevels()`). No new level, world, or sub-room may ever share
 *    coordinates with any existing region or claim `LEGACY_ORIGIN_ZERO`.
 *
 * 2. Custom Shipped Sub-Rooms Band (X = -420):
 *    - LEVEL1_FOUNTAIN_SANCTUARY_01: (-420, 0, 60), 112×112
 *    - LEVEL4_SECRET_CAVE_TUNNEL_01: (-420, 0, 1000), 48×48
 *    - LEVEL4_SLIME_CHAMBER_TUNNEL_01: (-420, 0, 1260), 48×48
 *
 * 3. Dynamic / Blueprint Sub-Room Islands Band (X = -800, Y = 0, Z = 2000 + slot * 260):
 *    - Deterministic per-blueprint slot allocation, max 220×220 span.
 *
 * 4. 47 NFT Adventure Worlds Band (X = 0, Y = 0, Z = 10000 + worldIndex * 500):
 *    - WORLD_01..WORLD_47, default 360×360 (max 440×440).
 * ============================================================================
 */

export const LEGACY_OVERLAP_GROUP = "LEGACY_ORIGIN_ZERO";

export const MAIN_LEVEL_REGIONS = Object.freeze({
  LEVEL1: Object.freeze({
    id: "LEVEL1",
    kind: "main_level",
    x: 60,
    y: 1,
    z: 60,
    width: 120,
    depth: 120,
    legacyOverlapGroup: LEGACY_OVERLAP_GROUP
  }),
  LEVEL2: Object.freeze({
    id: "LEVEL2",
    kind: "main_level",
    x: 0,
    y: 0,
    z: 600,
    width: 60,
    depth: 60
  }),
  LEVEL3: Object.freeze({
    id: "LEVEL3",
    kind: "main_level",
    x: 0,
    y: 0,
    z: 800,
    width: 160,
    depth: 160
  }),
  LEVEL4: Object.freeze({
    id: "LEVEL4",
    kind: "main_level",
    x: 0,
    y: 0,
    z: 1000,
    width: 160,
    depth: 160
  }),
  LEVEL5: Object.freeze({
    id: "LEVEL5",
    kind: "main_level",
    x: 0,
    y: 0,
    z: 0,
    width: 160,
    depth: 160,
    legacyOverlapGroup: LEGACY_OVERLAP_GROUP
  }),
  LEVEL6: Object.freeze({
    id: "LEVEL6",
    kind: "main_level",
    x: 0,
    y: 0,
    z: 0,
    width: 160,
    depth: 160,
    legacyOverlapGroup: LEGACY_OVERLAP_GROUP
  })
});

export const CUSTOM_SUBROOM_REGIONS = Object.freeze({
  LEVEL1_FOUNTAIN_SANCTUARY_01: Object.freeze({
    id: "LEVEL1_FOUNTAIN_SANCTUARY_01",
    kind: "custom_subroom",
    parentLevelId: "LEVEL1",
    x: -420,
    y: 0,
    z: 60,
    width: 112,
    depth: 112
  }),
  LEVEL4_SECRET_CAVE_TUNNEL_01: Object.freeze({
    id: "LEVEL4_SECRET_CAVE_TUNNEL_01",
    kind: "custom_subroom",
    parentLevelId: "LEVEL4",
    x: -420,
    y: 0,
    z: 1000,
    width: 48,
    depth: 48
  }),
  LEVEL4_SLIME_CHAMBER_TUNNEL_01: Object.freeze({
    id: "LEVEL4_SLIME_CHAMBER_TUNNEL_01",
    kind: "custom_subroom",
    parentLevelId: "LEVEL4",
    x: -420,
    y: 0,
    z: 1260,
    width: 48,
    depth: 48
  })
});

export const SUBROOM_ISLAND_BAND = Object.freeze({
  baseX: -800,
  baseY: 0,
  baseZ: 2000,
  strideZ: 260,
  maxRoomSpan: 220
});

export const ADVENTURE_WORLD_COUNT = 47;
export const ADVENTURE_WORLD_BAND = Object.freeze({
  baseX: 0,
  baseY: 0,
  baseZ: 10000,
  strideZ: 500,
  defaultWidth: 360,
  defaultDepth: 360,
  maxSpan: 440
});

const _slotIndexByBlueprintId = new Map();
const _dynamicSubRoomRegions = new Map();
let _nextSlotIndex = 0;

export function getAdventureWorldId(worldIndex) {
  const idx = Number(worldIndex);
  if (!Number.isInteger(idx) || idx < 1 || idx > ADVENTURE_WORLD_COUNT) {
    throw new Error(`Invalid adventure worldIndex "${worldIndex}" (expected integer 1..${ADVENTURE_WORLD_COUNT})`);
  }
  return `WORLD_${String(idx).padStart(2, "0")}`;
}

export function getAdventureWorldRegion(
  worldIndex,
  { width = ADVENTURE_WORLD_BAND.defaultWidth, depth = ADVENTURE_WORLD_BAND.defaultDepth } = {}
) {
  const id = getAdventureWorldId(worldIndex);
  const w = Number(width);
  const d = Number(depth);
  if (!Number.isFinite(w) || !Number.isFinite(d) || w <= 0 || d <= 0 || w > ADVENTURE_WORLD_BAND.maxSpan || d > ADVENTURE_WORLD_BAND.maxSpan) {
    throw new Error(`Adventure world "${id}" dimensions (${w}x${d}) exceed max span ${ADVENTURE_WORLD_BAND.maxSpan}`);
  }
  return Object.freeze({
    id,
    kind: "adventure_world",
    worldIndex: Number(worldIndex),
    x: ADVENTURE_WORLD_BAND.baseX,
    y: ADVENTURE_WORLD_BAND.baseY,
    z: ADVENTURE_WORLD_BAND.baseZ + Number(worldIndex) * ADVENTURE_WORLD_BAND.strideZ,
    width: w,
    depth: d
  });
}

export function getAllAdventureWorldRegions() {
  const list = [];
  for (let i = 1; i <= ADVENTURE_WORLD_COUNT; i++) {
    list.push(getAdventureWorldRegion(i));
  }
  return list;
}

export function allocateSubRoomIsland({ id, parentLevelId = null, width = 56, depth = 56 } = {}) {
  const key = String(id || "").trim();
  if (!key) {
    throw new Error("Sub-room island allocation requires a non-empty blueprint id");
  }
  const w = Number(width || 56);
  const d = Number(depth || 56);
  if (
    !Number.isFinite(w) ||
    !Number.isFinite(d) ||
    w <= 0 ||
    d <= 0 ||
    w > SUBROOM_ISLAND_BAND.maxRoomSpan ||
    d > SUBROOM_ISLAND_BAND.maxRoomSpan
  ) {
    throw new Error(`Sub-room "${key}" dimensions (${w}x${d}) exceed max island span ${SUBROOM_ISLAND_BAND.maxRoomSpan}`);
  }

  let slotIndex;
  if (_slotIndexByBlueprintId.has(key)) {
    slotIndex = _slotIndexByBlueprintId.get(key);
  } else {
    slotIndex = _nextSlotIndex++;
    _slotIndexByBlueprintId.set(key, slotIndex);
  }

  const prev = _dynamicSubRoomRegions.get(key);
  const region = Object.freeze({
    id: key,
    kind: "blueprint_subroom",
    parentLevelId: parentLevelId ? String(parentLevelId) : null,
    slotIndex,
    x: SUBROOM_ISLAND_BAND.baseX,
    y: SUBROOM_ISLAND_BAND.baseY,
    z: SUBROOM_ISLAND_BAND.baseZ + slotIndex * SUBROOM_ISLAND_BAND.strideZ,
    width: w,
    depth: d
  });

  _dynamicSubRoomRegions.set(key, region);
  try {
    verifyWorldCoordinateIsolation({ throwOnOverlap: true });
  } catch (err) {
    if (prev) {
      _dynamicSubRoomRegions.set(key, prev);
    } else {
      _dynamicSubRoomRegions.delete(key);
    }
    throw err;
  }
  return region;
}

export function getAllocatedSubRoomRegions() {
  return Array.from(_dynamicSubRoomRegions.values());
}

export function resetDynamicSubRoomIslandsForTest() {
  _slotIndexByBlueprintId.clear();
  _dynamicSubRoomRegions.clear();
  _nextSlotIndex = 0;
}

export function verifyWorldCoordinateIsolation({
  extraRegions = [],
  includeAdventureWorlds = true,
  minClearance = 16,
  throwOnOverlap = true
} = {}) {
  const regions = [
    ...Object.values(MAIN_LEVEL_REGIONS),
    ...Object.values(CUSTOM_SUBROOM_REGIONS),
    ...(includeAdventureWorlds ? getAllAdventureWorldRegions() : []),
    ...getAllocatedSubRoomRegions(),
    ...(Array.isArray(extraRegions) ? extraRegions : [])
  ];

  const overlaps = [];
  const seenIds = new Map();

  for (const r of regions) {
    const id = String(r?.id || "").trim();
    if (!id) {
      overlaps.push({ idA: "", idB: "", message: "Encountered world coordinate region without an id" });
      continue;
    }
    if (seenIds.has(id)) {
      overlaps.push({ idA: id, idB: id, message: `Duplicate world coordinate region id "${id}"` });
    } else {
      seenIds.set(id, r);
    }
  }

  for (let i = 0; i < regions.length; i++) {
    const a = regions[i];
    if (!a || !Number.isFinite(a.x) || !Number.isFinite(a.z) || !Number.isFinite(a.width) || !Number.isFinite(a.depth)) {
      overlaps.push({
        idA: String(a?.id || `index_${i}`),
        idB: "",
        message: `Region "${a?.id || i}" has invalid numeric bounds`
      });
      continue;
    }
    const aMinX = a.x - a.width * 0.5;
    const aMaxX = a.x + a.width * 0.5;
    const aMinZ = a.z - a.depth * 0.5;
    const aMaxZ = a.z + a.depth * 0.5;

    for (let j = i + 1; j < regions.length; j++) {
      const b = regions[j];
      if (!b || !Number.isFinite(b.x) || !Number.isFinite(b.z) || !Number.isFinite(b.width) || !Number.isFinite(b.depth)) {
        continue;
      }

      // Only the 3 historical hardcoded main arenas may share LEGACY_ORIGIN_ZERO.
      if (
        a.kind === "main_level" &&
        b.kind === "main_level" &&
        a.legacyOverlapGroup === LEGACY_OVERLAP_GROUP &&
        b.legacyOverlapGroup === LEGACY_OVERLAP_GROUP
      ) {
        continue;
      }

      const bMinX = b.x - b.width * 0.5;
      const bMaxX = b.x + b.width * 0.5;
      const bMinZ = b.z - b.depth * 0.5;
      const bMaxZ = b.z + b.depth * 0.5;

      const penetrationX = Math.min(aMaxX, bMaxX) - Math.max(aMinX, bMinX) + minClearance;
      const penetrationZ = Math.min(aMaxZ, bMaxZ) - Math.max(aMinZ, bMinZ) + minClearance;

      if (penetrationX > 0 && penetrationZ > 0) {
        overlaps.push({
          idA: a.id,
          idB: b.id,
          message: `"${a.id}" (${a.x},${a.z} ${a.width}x${a.depth}) overlaps/violates ${minClearance}u clearance with "${b.id}" (${b.x},${b.z} ${b.width}x${b.depth})`
        });
      }
    }
  }

  if (overlaps.length > 0 && throwOnOverlap) {
    throw new Error(`[WORLD COORDINATE OVERLAP FORBIDDEN] ${overlaps.map((o) => o.message).join("; ")}`);
  }

  return {
    ok: overlaps.length === 0,
    checkedCount: regions.length,
    overlaps
  };
}
