import assert from "node:assert/strict";
import fs from "node:fs";
import { register } from "node:module";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// Stub browser-importmapped "three" specifier so Node can import pure geometry/data helpers directly.
const threeStubUrl = `data:text/javascript,${encodeURIComponent(`
  export class Vector3 { constructor(x=0,y=0,z=0){this.x=x;this.y=y;this.z=z;} set(x,y,z){this.x=x;this.y=y;this.z=z;return this;} }
  export class Group { constructor(){this.children=[];} add(c){this.children.push(c);} }
  export class Mesh { constructor(){this.position=new Vector3();this.rotation=new Vector3();this.scale={setScalar(){}};this.visible=true;} }
  export class BoxGeometry {}
  export class RingGeometry {}
  export class CylinderGeometry {}
  export class OctahedronGeometry {}
  export class TorusGeometry {}
  export class MeshStandardMaterial {}
  export class MeshBasicMaterial {}
  export const DoubleSide = 2;
`)}`;
const hookSrc = `export async function resolve(specifier, context, next) { if (specifier === "three") return { url: ${JSON.stringify(threeStubUrl)}, shortCircuit: true }; return next(specifier, context); }`;
register(`data:text/javascript,${encodeURIComponent(hookSrc)}`);

const aiMod = await import("./public/three.js/systems/tactical-combat-ai.js");
const arenaMod = await import("./public/three.js/levels/level4-multi-plate-arena.js");
const lessonsMod = await import("./public/three.js/levels/level4-lessons.js");

const {
  TACTICAL_AI_SKILL_TIERS,
  getMonsterSpeciesDossier,
  createTacticalBrain,
  computePredictiveAimDirection,
  stepTacticalSquadAI
} = aiMod;

const {
  LEVEL4_PLATE_DEFINITIONS,
  LEVEL4_WAVE_FLATTENED_QUEUE,
  computeLevel4ArenaWorldSolids,
  resolveLevel4ArenaCollisions,
  getPlateFlankSpawnPositions,
  doesPointHitArenaPillar
} = arenaMod;

const {
  LEVEL4_BESTIARY_PLATES_STEPS,
  LEVEL4_BESTIARY_LESSON_KEY,
  triggerLevel4BestiaryLesson
} = lessonsMod;

// 1. Validate 4 Plates × 2 Waves = 8 Waves / 24 Monsters + all .gltf assets exist on disk
assert.equal(LEVEL4_PLATE_DEFINITIONS.length, 4, "Expected 4 Level 4 plates");
assert.equal(LEVEL4_WAVE_FLATTENED_QUEUE.length, 8, "Expected 8 flattened waves (2 per plate)");
let monsterCount = 0;
const seenSpecies = new Set();
for (const plate of LEVEL4_PLATE_DEFINITIONS) {
  assert.equal(plate.waves.length, 2, `Plate ${plate.plateIndex} must have 2 waves`);
  for (const wave of plate.waves) {
    assert.equal(wave.monsters.length, 3, `Wave ${wave.waveNumber} must have 3 monsters`);
    for (const relUrl of wave.monsters) {
      monsterCount += 1;
      const diskPath = path.join(__dirname, "public", relUrl.replace(/^\//, ""));
      assert.ok(fs.existsSync(diskPath), `Missing glTF asset: ${diskPath}`);
      seenSpecies.add(relUrl);
    }
  }
}
assert.equal(monsterCount, 24, "Expected 24 total monsters across 4 plates");
assert.ok(seenSpecies.has("/textures/3d models/Monster 1/Big/glTF/Alien.gltf"), "Must include Big Alien Sentinel");
assert.ok(seenSpecies.has("/textures/3d models/Monster 1/Blob/glTF/Alien.gltf"), "Must include Alien Mutoid Blob");

// 2. Coordinate sanity: plates/solids inside Level 4 160x160 bounds, avoiding Spawn/Step0/Center/Exit
const origin = { x: 0, y: 0, z: 1000 };
const solids = computeLevel4ArenaWorldSolids(origin);
const forbiddenPoints = [
  { name: "Spawn", x: 0, z: 950, minClear: 4 },
  { name: "Step0Trigger", x: -20, z: 970, minClear: 3 },
  { name: "CenterPortal", x: 0, z: 1000, minClear: 4 },
  { name: "ExitPortal", x: 0, z: 1060, minClear: 4 }
];
for (const s of solids) {
  assert.ok(s.minX >= -75 && s.maxX <= 75, `Solid ${s.id} outside X bounds`);
  assert.ok(s.minZ >= 925 && s.maxZ <= 1075, `Solid ${s.id} outside Z bounds`);
  for (const fp of forbiddenPoints) {
    const inside =
      fp.x > s.minX - fp.minClear &&
      fp.x < s.maxX + fp.minClear &&
      fp.z > s.minZ - fp.minClear &&
      fp.z < s.maxZ + fp.minClear;
    assert.equal(inside, false, `Solid ${s.id} overlaps forbidden landmark ${fp.name}`);
  }
}

// 3. Bestiary & 4-Plate Tutorial Lesson checks
assert.ok(LEVEL4_BESTIARY_LESSON_KEY.includes("bestiary"), "Bestiary lesson key must be defined");
assert.equal(LEVEL4_BESTIARY_PLATES_STEPS.length, 3, "Bestiary tutorial should have 3 slides");
const combinedText = LEVEL4_BESTIARY_PLATES_STEPS.map((s) => `${s.badge} ${s.title} ${s.body}`).join(" ");
assert.ok(/Alien/i.test(combinedText), "Bestiary lesson must describe Alien monsters");
assert.ok(/4-PLATE|Plates 1/i.test(combinedText), "Bestiary lesson must explain the 4 plates");
assert.ok(/AI Skill/i.test(combinedText), "Bestiary lesson must explain rising AI skill");
assert.equal(typeof triggerLevel4BestiaryLesson, "function", "triggerLevel4BestiaryLesson must be exported");

// 4. Predictive Aiming leads moving targets proportionally to AI skillTier + non-deterministic spread
const shootOrigin = { x: 0, y: 1.5, z: 0 };
const movingTarget = { x: 0, y: 1.5, z: 24 };
const vel = { x: 8, y: 0, z: 0 };
const lowAim = computePredictiveAimDirection({
  shooterPos: shootOrigin, targetPos: movingTarget, targetVelocity: vel,
  projectileSpeed: 24, skillFactor: TACTICAL_AI_SKILL_TIERS[1].skillFactor, spreadRadians: 0.0, rng: () => 0.5
});
const highAim = computePredictiveAimDirection({
  shooterPos: shootOrigin, targetPos: movingTarget, targetVelocity: vel,
  projectileSpeed: 24, skillFactor: TACTICAL_AI_SKILL_TIERS[4].skillFactor, spreadRadians: 0.0, rng: () => 0.5
});
assert.ok(highAim.x > lowAim.x + 0.12, `Tier 4 aim lead (${highAim.x}) must exceed Tier 1 (${lowAim.x})`);

const shotA = computePredictiveAimDirection({
  shooterPos: shootOrigin, targetPos: movingTarget, targetVelocity: vel,
  projectileSpeed: 24, skillFactor: 0.5, spreadRadians: 0.08, rng: () => 0.1
});
const shotB = computePredictiveAimDirection({
  shooterPos: shootOrigin, targetPos: movingTarget, targetVelocity: vel,
  projectileSpeed: 24, skillFactor: 0.5, spreadRadians: 0.08, rng: () => 0.9
});
assert.notEqual(shotA.x.toFixed(4), shotB.x.toFixed(4), "Shots must vary non-deterministically");

// 5. Species differentiation: Big Alien vs Blob Alien
assert.equal(getMonsterSpeciesDossier("/textures/3d models/Monster 1/Big/glTF/Alien.gltf").title, "Alien Sentinel");
assert.equal(getMonsterSpeciesDossier("/textures/3d models/Monster 1/Blob/glTF/Alien.gltf").title, "Alien Mutoid Blob");

// 6. Reactive crosshair juke, terrace step-up, and amber melee telegraph + damage callback
const makeMockMonster = (pathStr, x, y, z, tier = 3) => {
  const m = {
    path: pathStr,
    speed: 5.0,
    isFlying: false,
    isFinalWave: false,
    health: 2,
    maxHealth: 2,
    defeated: false,
    baseY: y,
    animations: {},
    mesh: { position: { x, y, z }, rotation: { y: 0 }, userData: {}, traverse() {}, updateMatrixWorld() {} }
  };
  createTacticalBrain(m, { skillTier: tier, slotIndex: 0, rng: () => 0.05 });
  m.brain.jukeCooldown = 0;
  m.brain.meleeCooldown = 0;
  return m;
};

// 6a. Crosshair aim triggers reactive juke
const juker = makeMockMonster("/textures/3d models/Monster 1/Big/glTF/Ninja.gltf", 0, 0, 14, 4);
stepTacticalSquadAI({
  monsters: [juker],
  delta: 0.016,
  playerPosition: { x: 0, y: 1.0, z: 0 },
  playerAimDir: { x: 0, y: 0, z: 1 },
  playerJustFired: true,
  skillTier: 4,
  arenaBounds: { minX: -75, maxX: 75, minZ: -50, maxZ: 50, floorY: 0 },
  rng: () => 0.01
});
assert.equal(juker.brain.intent, "evade_juke", "Enemy aimed at directly should trigger reactive evade_juke");

// 6b. Melee telegraph fires onMeleeHit callback when player stays close
let meleeDamageReceived = 0;
const brawler = makeMockMonster("/textures/3d models/Monster 1/Big/glTF/Alien.gltf", 0, 0, 2.2, 2);
for (let f = 0; f < 30; f += 1) {
  stepTacticalSquadAI({
    monsters: [brawler],
    delta: 0.02,
    playerPosition: { x: 0, y: 0.9, z: 0 },
    skillTier: 2,
    arenaBounds: { minX: -75, maxX: 75, minZ: -50, maxZ: 50, floorY: 0 },
    onMeleeHit: (_m, dmg) => { meleeDamageReceived += dmg; },
    rng: () => 0.99
  });
}
assert.ok(meleeDamageReceived > 0, "Close melee enemy must deal real HP damage after amber telegraph");

// 6c. Ground monster climbs stepped platform terrace
const climber = makeMockMonster("/textures/3d models/Monster 1/Big/glTF/BlueDemon.gltf", 30, 0.0, 976, 3);
const platforms = solids.filter((s) => !s.isPillar);
const pillars = solids.filter((s) => s.isPillar);
for (let f = 0; f < 120; f += 1) {
  stepTacticalSquadAI({
    monsters: [climber],
    delta: 0.03,
    playerPosition: { x: 46, y: 4.5, z: 988 },
    platforms,
    pillars,
    skillTier: 3,
    arenaBounds: { minX: -75, maxX: 75, minZ: 925, maxZ: 1075, floorY: 0 },
    rng: () => 0.5
  });
}
assert.ok(climber.mesh.position.y >= 3.0, `Ground monster should climb East terrace steps (y=${climber.mesh.position.y.toFixed(2)})`);

const climber3 = makeMockMonster("/textures/3d models/Monster 1/Big/glTF/Dino.gltf", -28, 0.0, 1006, 3);
for (let f = 0; f < 160; f += 1) {
  stepTacticalSquadAI({
    monsters: [climber3],
    delta: 0.03,
    playerPosition: { x: -48, y: 5.7, z: 1022 },
    platforms,
    pillars,
    skillTier: 3,
    arenaBounds: { minX: -75, maxX: 75, minZ: 925, maxZ: 1075, floorY: 0 },
    rng: () => 0.5
  });
}
assert.ok(climber3.mesh.position.y >= 3.0, `Ground monster should climb West bastion steps (y=${climber3.mesh.position.y.toFixed(2)})`);

// 7. Player platform landing on Plates 2 (3.6), 3 (4.8), and 4 (2.4) + pillar projectile cover
const arenaStateMock = { worldSolids: solids };
for (const [label, px, pz, expectedTopY] of [
  ["Plate2EastTerrace", 46, 988, 3.6],
  ["Plate3WestBastion", -48, 1022, 4.8],
  ["Plate4NorthAltar", 0, 1041, 2.4]
]) {
  const collider = { start: { x: px, y: expectedTopY + 0.35, z: pz }, end: { x: px, y: expectedTopY + 2.15, z: pz } };
  const velObj = { x: 0, y: -2.0, z: 0 };
  const res = resolveLevel4ArenaCollisions({ arenaState: arenaStateMock, playerCollider: collider, playerVelocity: velObj, playerRadius: 0.4, playerHeight: 1.8 });
  assert.equal(res.landedOnPlatform, true, `${label} must catch falling player`);
  assert.equal(res.supportY, expectedTopY, `${label} topY mismatch`);
}

assert.equal(doesPointHitArenaPillar({ x: -18, y: 2.0, z: 986 }, arenaStateMock), true, "Cover pillar NW must block projectiles");
assert.equal(doesPointHitArenaPillar({ x: 0, y: 2.0, z: 950 }, arenaStateMock), false, "Open spawn area must not block projectiles");

// 8. Dynamic flank spawns stay inside arena bounds
const spawns = getPlateFlankSpawnPositions({ plateIndex: 2, origin, arenaSize: 160, count: 3, pillars, rng: () => 0.5 });
assert.equal(spawns.length, 3);
for (const sp of spawns) {
  assert.ok(sp.x >= -68 && sp.x <= 68 && sp.z >= 932 && sp.z <= 1068, "Flank spawn must stay inside safe arena bounds");
}

console.log("PASS: Level 4 Multi-Plate Arena (4 Plates × 2 Waves = 24 monsters), Bestiary Lesson, Tactical AI (juke/telegraph/melee/lead/terrace-climb), and Cover Pillar physics verified");
