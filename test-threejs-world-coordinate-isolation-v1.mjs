import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import {
  ADVENTURE_WORLD_COUNT,
  CUSTOM_SUBROOM_REGIONS,
  LEGACY_OVERLAP_GROUP,
  MAIN_LEVEL_REGIONS,
  SUBROOM_ISLAND_BAND,
  allocateSubRoomIsland,
  getAdventureWorldRegion,
  getAllAdventureWorldRegions,
  resetDynamicSubRoomIslandsForTest,
  verifyWorldCoordinateIsolation
} from "./public/three.js/systems/world-coordinate-registry.js";

const __dirname = path.dirname(fileURLToPath(import.meta.url));

resetDynamicSubRoomIslandsForTest();

// 1. Static isolation across LEVEL1-LEVEL6, 3 custom sub-rooms, and 47 Adventure Worlds
const staticCheck = verifyWorldCoordinateIsolation({ throwOnOverlap: true });
assert.equal(staticCheck.ok, true);
assert.equal(staticCheck.overlaps.length, 0);
assert.equal(staticCheck.checkedCount, 6 + 3 + ADVENTURE_WORLD_COUNT);
assert.equal(MAIN_LEVEL_REGIONS.LEVEL1.legacyOverlapGroup, LEGACY_OVERLAP_GROUP);
assert.equal(MAIN_LEVEL_REGIONS.LEVEL5.legacyOverlapGroup, LEGACY_OVERLAP_GROUP);
assert.equal(MAIN_LEVEL_REGIONS.LEVEL6.legacyOverlapGroup, LEGACY_OVERLAP_GROUP);
assert.equal(CUSTOM_SUBROOM_REGIONS.LEVEL1_FOUNTAIN_SANCTUARY_01.x, -420);
assert.equal(CUSTOM_SUBROOM_REGIONS.LEVEL4_SECRET_CAVE_TUNNEL_01.x, -420);
assert.equal(CUSTOM_SUBROOM_REGIONS.LEVEL4_SECRET_CAVE_TUNNEL_01.z, 1000);
assert.equal(CUSTOM_SUBROOM_REGIONS.LEVEL4_SLIME_CHAMBER_TUNNEL_01.x, -420);
assert.equal(CUSTOM_SUBROOM_REGIONS.LEVEL4_SLIME_CHAMBER_TUNNEL_01.z, 1260);
assert.equal(getAllAdventureWorldRegions().length, 47);
assert.equal(getAdventureWorldRegion(1).id, "WORLD_01");
assert.equal(getAdventureWorldRegion(1).z, 10500);
assert.equal(getAdventureWorldRegion(47).id, "WORLD_47");
assert.equal(getAdventureWorldRegion(47).z, 33500);

// 2. Allocate 30 Blueprint Sub-Rooms (including Level 3 crypt, Level 5 sub-room, and max 220x220 span)
const allocatedIds = [
  "LEVEL3_ABC_GLYPH_CRYPT_01",
  "LEVEL5_SUBROOM_01",
  ...Array.from({ length: 28 }, (_, i) => `AUTO_SUBROOM_${String(i + 1).padStart(2, "0")}`)
];
const seenSlots = new Set();
const cryptIsland = allocateSubRoomIsland({
  id: allocatedIds[0],
  parentLevelId: "LEVEL3",
  width: 56,
  depth: 56
});
assert.equal(cryptIsland.x, SUBROOM_ISLAND_BAND.baseX);
assert.equal(cryptIsland.z, SUBROOM_ISLAND_BAND.baseZ);
seenSlots.add(cryptIsland.slotIndex);

for (let i = 1; i < allocatedIds.length; i++) {
  const island = allocateSubRoomIsland({
    id: allocatedIds[i],
    parentLevelId: i === 1 ? "LEVEL5" : `WORLD_${String((i % 47) || 1).padStart(2, "0")}`,
    width: i % 5 === 0 ? SUBROOM_ISLAND_BAND.maxRoomSpan : 112,
    depth: i % 5 === 0 ? SUBROOM_ISLAND_BAND.maxRoomSpan : 112
  });
  assert.equal(island.x, SUBROOM_ISLAND_BAND.baseX);
  assert.equal(island.z, SUBROOM_ISLAND_BAND.baseZ + island.slotIndex * SUBROOM_ISLAND_BAND.strideZ);
  assert.equal(seenSlots.has(island.slotIndex), false, `Duplicate slotIndex ${island.slotIndex}`);
  seenSlots.add(island.slotIndex);
}

// Re-allocating an existing id must reuse the exact same slotIndex
const cryptReallocated = allocateSubRoomIsland({
  id: "LEVEL3_ABC_GLYPH_CRYPT_01",
  parentLevelId: "LEVEL3",
  width: 56,
  depth: 56
});
assert.equal(cryptReallocated.slotIndex, cryptIsland.slotIndex);
assert.equal(cryptReallocated.z, cryptIsland.z);

const dynamicCheck = verifyWorldCoordinateIsolation({ throwOnOverlap: true });
assert.equal(dynamicCheck.ok, true);
assert.equal(dynamicCheck.checkedCount, 56 + 30);

// 3. Negative tests: overlaps, spoofed legacyOverlapGroup, and oversized sub-rooms must fail
const forbiddenExtras = [
  { id: "BAD_LEVEL5_OVERLAP", kind: "custom_subroom", x: 0, y: 0, z: 0, width: 48, depth: 48 },
  { id: "BAD_LEVEL4_OVERLAP", kind: "custom_subroom", x: 0, y: 0, z: 1000, width: 48, depth: 48 },
  { id: "BAD_FOUNTAIN_OVERLAP", kind: "custom_subroom", x: -420, y: 0, z: 60, width: 48, depth: 48 },
  { id: "BAD_WORLD_01_OVERLAP", kind: "adventure_world", x: 0, y: 0, z: 10500, width: 100, depth: 100 },
  {
    id: "BAD_SPOOF_SUBROOM",
    kind: "custom_subroom",
    x: 0,
    y: 0,
    z: 0,
    width: 48,
    depth: 48,
    legacyOverlapGroup: LEGACY_OVERLAP_GROUP
  },
  {
    id: "BAD_SPOOF_WORLD",
    kind: "adventure_world",
    x: 60,
    y: 0,
    z: 60,
    width: 120,
    depth: 120,
    legacyOverlapGroup: LEGACY_OVERLAP_GROUP
  }
];
for (const bad of forbiddenExtras) {
  assert.throws(
    () => verifyWorldCoordinateIsolation({ extraRegions: [bad], throwOnOverlap: true }),
    /\[WORLD COORDINATE OVERLAP FORBIDDEN\]/,
    `Expected overlap rejection for ${bad.id}`
  );
}

assert.throws(
  () => allocateSubRoomIsland({ id: "BAD_OVERSIZED", parentLevelId: "LEVEL5", width: 240, depth: 56 }),
  /exceed max island span/
);

// 4. Source wiring verification for shipped sub-rooms & blueprint loader
const sourceFiles = [
  "public/three.js/levels/level1-fountain-sanctuary.js",
  "public/three.js/levels/level4-secret-cave.js",
  "public/three.js/levels/level4-slime-chamber.js",
  "public/three.js/systems/blueprint-world-loader.js"
];
for (const rel of sourceFiles) {
  const full = path.join(__dirname, rel);
  const src = fs.readFileSync(full, "utf8");
  assert.ok(
    src.includes("world-coordinate-registry.js"),
    `${rel} must import world-coordinate-registry.js`
  );
  assert.equal(
    /const\s+(?:CAVE_CENTER|CHAMBER_CENTER|SANCTUARY_CENTER)\s*=\s*\{\s*x:\s*0,\s*y:\s*0,\s*z:\s*1000\s*\}/.test(src),
    false,
    `${rel} must not hardcode legacy { x: 0, y: 0, z: 1000 } sub-room center`
  );
}

const loaderSrc = fs.readFileSync(path.join(__dirname, "public/three.js/systems/blueprint-world-loader.js"), "utf8");
assert.ok(loaderSrc.includes("this.outdoorOrigin"), "blueprint-world-loader.js must track this.outdoorOrigin");
assert.ok(loaderSrc.includes("this.roomOrigin"), "blueprint-world-loader.js must track this.roomOrigin");
assert.ok(loaderSrc.includes("allocateSubRoomIsland("), "blueprint-world-loader.js must call allocateSubRoomIsland()");

resetDynamicSubRoomIslandsForTest();
console.log("PASS: 3D world coordinate isolation verified across 6 Main Levels, Custom Sub-Rooms, Blueprint Sub-Room Islands, and 47 Adventure Worlds");
