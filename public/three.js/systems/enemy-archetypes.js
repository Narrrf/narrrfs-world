import * as THREE from "three";
import { FBXLoader } from "three/examples/jsm/loaders/FBXLoader.js";
import { TGALoader } from "three/examples/jsm/loaders/TGALoader.js";
import * as SkeletonUtils from "three/examples/jsm/utils/SkeletonUtils.js";

/**
 * ============================================================================
 * NARRRFS WORLD 3D — REUSABLE ENEMY AI & TIER REGISTRY (enemy_catalog_v1)
 * ============================================================================
 * Lane A (Pure-3D Client Runtime) — Built for multi-year Level 1–6 & 47-World
 * development and 1:1 JSON sharing with the Owner Control World/Enemy Foundry.
 *
 * Architectural Guarantees:
 * 1. Explicit Tier Separation:
 *    - ENEMY_TIERS.STANDARD ("standard"): Lightweight single-file .gltf / .glb
 *      enemies (29 Monster 1 Big/Blob/Flying rigs + standard Cheese creatures).
 *      Safe for multi-spawn waves and room patrols (up to 16 concurrent/room).
 *    - ENEMY_TIERS.PREMIUM_BOSS ("premium_boss"): Heavy hero boss rigs
 *      (Phoenix Dragon 61-clip PBR/emissive skins, Alien Spider multi-FBX/TGA,
 *      and Apex Cheese Bosses). Lazy-loaded on demand and hard-capped to 1
 *      concurrent premium boss per room to protect mobile/desktop VRAM & FPS.
 * 2. Single-Flight Asset Cache + SkeletonUtils.clone():
 *    - Every rigged SkinnedMesh is cloned via SkeletonUtils.clone() so multiple
 *      instances of the same monster animate independently with zero re-fetch.
 * 3. Normalized Clip Role Mapping (idle, walk, run, attack, ranged, hit, die, taunt)
 *    with exact game-accurate mixer.update(dt) advancement.
 * 4. Four Plug-and-Play Archetypes:
 *    - patrol_guard | wave_chaser | ranged_flyer | riddle_trial_boss
 * ============================================================================
 */

export const ENEMY_CATALOG_VERSION = "enemy_catalog_v1";

export const ENEMY_TIERS = Object.freeze({
  STANDARD: "standard",
  PREMIUM_BOSS: "premium_boss"
});

export const ENEMY_ARCHETYPES = Object.freeze({
  PATROL_GUARD: "patrol_guard",
  WAVE_CHASER: "wave_chaser",
  RANGED_FLYER: "ranged_flyer",
  RIDDLE_TRIAL_BOSS: "riddle_trial_boss"
});

export const ENEMY_ROOM_CAPS = Object.freeze({
  maxStandardEnemiesPerRoom: 16,
  maxPremiumBossesPerRoom: 1,
  maxProjectilesPerRoom: 24
});

const STANDARD_MONSTER1_CLIPS = Object.freeze({
  idle: ["Idle", "Flying_Idle"],
  walk: ["Walk", "Fast_Flying"],
  run: ["Run", "Fast_Flying"],
  attack: ["Punch", "Weapon", "Headbutt", "Bite_Front"],
  ranged: ["Weapon", "Punch", "Bite_Front"],
  hit: ["HitReact"],
  die: ["Death"],
  taunt: ["Wave", "Yes", "No", "Jump"]
});

function makeMonster1Entry(id, label, category, relFile, defaults = {}) {
  return Object.freeze({
    id,
    label,
    tier: ENEMY_TIERS.STANDARD,
    category,
    format: "gltf",
    path: `textures/3d models/Monster 1/${relFile}`,
    targetHeight: defaults.targetHeight ?? 3.2,
    defaultArchetype: defaults.defaultArchetype ?? ENEMY_ARCHETYPES.PATROL_GUARD,
    baseHp: defaults.baseHp ?? 60,
    moveSpeed: defaults.moveSpeed ?? 7.5,
    chaseSpeed: defaults.chaseSpeed ?? 12.5,
    aggroRadius: defaults.aggroRadius ?? 20,
    leashRadius: defaults.leashRadius ?? 32,
    attackRange: defaults.attackRange ?? 3.4,
    attackDamage: defaults.attackDamage ?? 20,
    attackCooldown: defaults.attackCooldown ?? 1.45,
    hoverHeight: defaults.hoverHeight ?? 0,
    clipRoles: STANDARD_MONSTER1_CLIPS
  });
}

/**
 * Canonical Enemy Model Registry shared between Three.js Runtime and Owner Control.
 */
export const ENEMY_MODEL_CATALOG = Object.freeze({
  // --- STANDARD TIER: Level 4 / Arena Big Bipedal Monsters (16) ---
  l4_alien: makeMonster1Entry("l4_alien", "Alien Sentinel", "arena_biped", "Big/glTF/Alien.gltf", { baseHp: 60, targetHeight: 3.3 }),
  l4_blue_demon: makeMonster1Entry("l4_blue_demon", "Blue Demon", "arena_biped", "Big/glTF/BlueDemon.gltf", { baseHp: 80, targetHeight: 3.5 }),
  l4_demon: makeMonster1Entry("l4_demon", "Crimson Demon", "arena_biped", "Big/glTF/Demon.gltf", { baseHp: 85, targetHeight: 3.5 }),
  l4_mushroom_king: makeMonster1Entry("l4_mushroom_king", "Mushroom King", "arena_biped", "Big/glTF/MushroomKing.gltf", { baseHp: 75, targetHeight: 3.4 }),
  l4_dino: makeMonster1Entry("l4_dino", "Armored Dino", "arena_biped", "Big/glTF/Dino.gltf", { baseHp: 90, targetHeight: 3.6 }),
  l4_orc: makeMonster1Entry("l4_orc", "Cheese Orc", "arena_biped", "Big/glTF/Orc.gltf", { baseHp: 80, targetHeight: 3.4 }),
  l4_orc_skull: makeMonster1Entry("l4_orc_skull", "Skull Orc", "arena_biped", "Big/glTF/Orc_Skull.gltf", { baseHp: 95, targetHeight: 3.5 }),
  l4_yeti: makeMonster1Entry("l4_yeti", "Frost Yeti", "arena_biped", "Big/glTF/Yeti.gltf", { baseHp: 110, targetHeight: 3.8, moveSpeed: 6.2 }),
  l4_ninja: makeMonster1Entry("l4_ninja", "Shadow Ninja", "arena_biped", "Big/glTF/Ninja.gltf", { baseHp: 55, chaseSpeed: 15.5, targetHeight: 3.1 }),
  l4_tribal: makeMonster1Entry("l4_tribal", "Temple Tribal", "arena_biped", "Big/glTF/Tribal.gltf", { baseHp: 65, targetHeight: 3.2 }),
  l4_cactoro: makeMonster1Entry("l4_cactoro", "Spiked Cactoro", "arena_biped", "Big/glTF/Cactoro.gltf", { baseHp: 70, targetHeight: 3.3 }),
  l4_frog: makeMonster1Entry("l4_frog", "Swamp Frog", "arena_biped", "Big/glTF/Frog.gltf", { baseHp: 50, chaseSpeed: 13.5, targetHeight: 2.9 }),
  l4_bunny: makeMonster1Entry("l4_bunny", "Rogue Bunny", "arena_biped", "Big/glTF/Bunny.gltf", { baseHp: 50, chaseSpeed: 14.5, targetHeight: 3.0 }),
  l4_monkroose: makeMonster1Entry("l4_monkroose", "Monkroose", "arena_biped", "Big/glTF/Monkroose.gltf", { baseHp: 70, targetHeight: 3.2 }),
  l4_birb: makeMonster1Entry("l4_birb", "Temple Birb", "arena_biped", "Big/glTF/Birb.gltf", { baseHp: 60, targetHeight: 3.1 }),
  l4_fish: makeMonster1Entry("l4_fish", "Abyssal Fish", "arena_biped", "Big/glTF/Fish.gltf", { baseHp: 65, targetHeight: 3.1 }),

  // --- STANDARD TIER: Blob Monsters (6) ---
  blob_alien: makeMonster1Entry("blob_alien", "Alien Blob", "blob", "Blob/glTF/Alien.gltf", { baseHp: 45, targetHeight: 2.3, defaultArchetype: ENEMY_ARCHETYPES.WAVE_CHASER }),
  blob_wizard: makeMonster1Entry("blob_wizard", "Blob Wizard", "blob", "Blob/glTF/Wizard.gltf", { baseHp: 55, targetHeight: 2.6, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 0.4 }),
  blob_spiky: makeMonster1Entry("blob_spiky", "Green Spiky Blob", "blob", "Blob/glTF/GreenSpikyBlob.gltf", { baseHp: 50, targetHeight: 2.3, defaultArchetype: ENEMY_ARCHETYPES.WAVE_CHASER }),
  blob_green: makeMonster1Entry("blob_green", "Green Slime Blob", "blob", "Blob/glTF/GreenBlob.gltf", { baseHp: 40, targetHeight: 2.1, defaultArchetype: ENEMY_ARCHETYPES.WAVE_CHASER }),
  blob_pink: makeMonster1Entry("blob_pink", "Pink Slime Blob", "blob", "Blob/glTF/PinkBlob.gltf", { baseHp: 40, targetHeight: 2.1, defaultArchetype: ENEMY_ARCHETYPES.WAVE_CHASER }),
  blob_mushnub: makeMonster1Entry("blob_mushnub", "Mushnub Evolved", "blob", "Blob/glTF/Mushnub_Evolved.gltf", { baseHp: 65, targetHeight: 2.6 }),

  // --- STANDARD TIER: Flying Monsters (7) ---
  fly_dragon: makeMonster1Entry("fly_dragon", "Mini Dragon Evolved", "flying", "Flying/glTF/Dragon_Evolved.gltf", { baseHp: 70, targetHeight: 2.9, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.8, attackRange: 18 }),
  fly_ghost_skull: makeMonster1Entry("fly_ghost_skull", "Ghost Skull Wraith", "flying", "Flying/glTF/Ghost_Skull.gltf", { baseHp: 55, targetHeight: 2.6, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.6, attackRange: 17 }),
  fly_alpaking: makeMonster1Entry("fly_alpaking", "Alpaking Flyer", "flying", "Flying/glTF/Alpaking_Evolved.gltf", { baseHp: 65, targetHeight: 2.8, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.5, attackRange: 16 }),
  fly_armabee: makeMonster1Entry("fly_armabee", "Armabee Stinger", "flying", "Flying/glTF/Armabee_Evolved.gltf", { baseHp: 50, targetHeight: 2.4, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.7, attackRange: 16 }),
  fly_goleling: makeMonster1Entry("fly_goleling", "Goleling Sentinel", "flying", "Flying/glTF/Goleling_Evolved.gltf", { baseHp: 80, targetHeight: 2.8, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.2, attackRange: 15 }),
  fly_squidle: makeMonster1Entry("fly_squidle", "Void Squidle", "flying", "Flying/glTF/Squidle.gltf", { baseHp: 55, targetHeight: 2.5, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.6, attackRange: 17 }),
  fly_hywirl: makeMonster1Entry("fly_hywirl", "Storm Hywirl", "flying", "Flying/glTF/Hywirl.gltf", { baseHp: 60, targetHeight: 2.6, defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER, hoverHeight: 2.8, attackRange: 18 }),

  // --- STANDARD TIER: Cheese Creatures (3) ---
  invader_red: Object.freeze({
    id: "invader_red",
    label: "Cheese Invader (Red)",
    tier: ENEMY_TIERS.STANDARD,
    category: "cheese_creature",
    format: "glb",
    path: "textures/3d models/cheese invader/cheese-invader-red.glb",
    targetHeight: 3.0,
    defaultArchetype: ENEMY_ARCHETYPES.PATROL_GUARD,
    baseHp: 65,
    moveSpeed: 7.0,
    chaseSpeed: 11.5,
    aggroRadius: 20,
    leashRadius: 30,
    attackRange: 3.2,
    attackDamage: 20,
    attackCooldown: 1.5,
    hoverHeight: 0.5,
    clipRoles: STANDARD_MONSTER1_CLIPS
  }),
  armed_tree: Object.freeze({
    id: "armed_tree",
    label: "Armed Monster Tree",
    tier: ENEMY_TIERS.STANDARD,
    category: "cheese_creature",
    format: "glb",
    path: "textures/3d models/tree-with-arms/tree-with-arms.glb",
    targetHeight: 4.4,
    defaultArchetype: ENEMY_ARCHETYPES.PATROL_GUARD,
    baseHp: 110,
    moveSpeed: 4.8,
    chaseSpeed: 8.5,
    aggroRadius: 18,
    leashRadius: 26,
    attackRange: 4.0,
    attackDamage: 25,
    attackCooldown: 1.8,
    hoverHeight: 0,
    clipRoles: STANDARD_MONSTER1_CLIPS
  }),

  // --- PREMIUM BOSS TIER: Reserved for Hero / Apex Encounters (Max 1 Concurrent / Room) ---
  phoenix: Object.freeze({
    id: "phoenix",
    label: "Phoenix Dragon — Red Fire (Apex Boss)",
    tier: ENEMY_TIERS.PREMIUM_BOSS,
    category: "apex_boss",
    format: "glb",
    path: "textures/3d models/phoenix2/Dragons1.glb",
    targetHeight: 7.5,
    defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER,
    baseHp: 450,
    moveSpeed: 9.0,
    chaseSpeed: 14.0,
    aggroRadius: 38,
    leashRadius: 55,
    attackRange: 26,
    attackDamage: 35,
    attackCooldown: 2.2,
    hoverHeight: 4.5,
    phoenixSkin: Object.freeze({
      bodyColor: "textures/3d models/phoenix2/Red/Dragon1_BaseColor.png",
      bodyNormal: "textures/3d models/phoenix2/Red/Dragon1_NormalOpenGL.png",
      bodyRough: "textures/3d models/phoenix2/Red/Dragon1_Roughness.png",
      eyeColor: "textures/3d models/phoenix2/Eye/Red/Eye_BaseColor_Red.png",
      eyeEmissive: "textures/3d models/phoenix2/Eye/Red/Eye_Emission_Red.png",
      emissiveHex: 0xff3300
    }),
    clipRoles: Object.freeze({
      idle: ["FlyIdle1", "Idle1"],
      walk: ["Walk", "FlyForward"],
      run: ["FlyForward", "Run"],
      attack: ["FlyAttack", "Attack1"],
      ranged: ["FlyFireball", "FlyAttack"],
      hit: ["Hit1", "FlyIdle1"],
      die: ["Death", "FlyDeath"],
      taunt: ["Roar", "FlyIdle2"]
    })
  }),
  phoenix_gold: Object.freeze({
    id: "phoenix_gold",
    label: "Phoenix Dragon — Gold Royal (Apex Boss)",
    tier: ENEMY_TIERS.PREMIUM_BOSS,
    category: "apex_boss",
    format: "glb",
    path: "textures/3d models/phoenix2/Dragons1.glb",
    targetHeight: 7.5,
    defaultArchetype: ENEMY_ARCHETYPES.RANGED_FLYER,
    baseHp: 520,
    moveSpeed: 9.5,
    chaseSpeed: 14.5,
    aggroRadius: 40,
    leashRadius: 58,
    attackRange: 28,
    attackDamage: 40,
    attackCooldown: 2.0,
    hoverHeight: 4.6,
    phoenixSkin: Object.freeze({
      bodyColor: "textures/3d models/phoenix2/Gold/Dragon1_BaseColor.png",
      bodyNormal: "textures/3d models/phoenix2/Gold/Dragon1_NormalOpenGL.png",
      bodyRough: "textures/3d models/phoenix2/Gold/Dragon1_Roughness.png",
      eyeColor: "textures/3d models/phoenix2/Eye/Yellow/EyeLP_Eye_BaseColor.png",
      eyeEmissive: "textures/3d models/phoenix2/Eye/Yellow/EyeLP_Eye_Emission.png",
      emissiveHex: 0xffb700
    }),
    clipRoles: Object.freeze({
      idle: ["FlyIdle1", "Idle1"],
      walk: ["Walk", "FlyForward"],
      run: ["FlyForward", "Run"],
      attack: ["FlyAttack", "Attack1"],
      ranged: ["FlyFireball", "FlyAttack"],
      hit: ["Hit1", "FlyIdle1"],
      die: ["Death", "FlyDeath"],
      taunt: ["Roar", "FlyIdle2"]
    })
  }),
  alien_spider: Object.freeze({
    id: "alien_spider",
    label: "Alien Spider Queen (Apex Boss)",
    tier: ENEMY_TIERS.PREMIUM_BOSS,
    category: "apex_boss",
    format: "fbx",
    path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03.fbx",
    targetHeight: 5.8,
    defaultArchetype: ENEMY_ARCHETYPES.PATROL_GUARD,
    baseHp: 480,
    moveSpeed: 8.5,
    chaseSpeed: 13.5,
    aggroRadius: 34,
    leashRadius: 50,
    attackRange: 5.2,
    attackDamage: 35,
    attackCooldown: 1.7,
    hoverHeight: 0,
    spiderSkin: Object.freeze({
      bodyColor: "textures/3d models/Alien Spider 1/AFC_03/AFC_03_color.tga",
      bodyNormal: "textures/3d models/Alien Spider 1/AFC_03/AFC_03_normal.tga",
      eyeColor: "textures/3d models/Alien Spider 1/AFC_03/Eye_color.tga"
    }),
    extraFbxClips: Object.freeze([
      { name: "Idle_1", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Idle_1.fbx" },
      { name: "Idle_2", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Idle_2.fbx" },
      { name: "Walk", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Walk.fbx" },
      { name: "Run", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Run.fbx" },
      { name: "Attack_1", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Attack_1.fbx" },
      { name: "Attack_2", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Attack_2.fbx" },
      { name: "Damage_taken", path: "textures/3d models/Alien Spider 1/AFC_03/AFC_03@Damage_taken.fbx" }
    ]),
    clipRoles: Object.freeze({
      idle: ["Idle_1", "Idle_2"],
      walk: ["Walk"],
      run: ["Run"],
      attack: ["Attack_1", "Attack_2"],
      ranged: ["Attack_2"],
      hit: ["Damage_taken"],
      die: ["Damage_taken"],
      taunt: ["Idle_2"]
    })
  }),
  destroyer: Object.freeze({
    id: "destroyer",
    label: "Cheese Destroyer Shrine Boss",
    tier: ENEMY_TIERS.PREMIUM_BOSS,
    category: "shrine_boss",
    format: "glb",
    path: "textures/3d models/Cheese Destroyer/cheese destroyer.glb",
    targetHeight: 6.5,
    defaultArchetype: ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS,
    baseHp: 350,
    moveSpeed: 0,
    chaseSpeed: 0,
    aggroRadius: 16,
    leashRadius: 20,
    attackRange: 4.5,
    attackDamage: 25,
    attackCooldown: 2.0,
    hoverHeight: 0,
    clipRoles: STANDARD_MONSTER1_CLIPS
  }),
  god_cake: Object.freeze({
    id: "god_cake",
    label: "Cheese God Cake Shrine Guardian",
    tier: ENEMY_TIERS.PREMIUM_BOSS,
    category: "shrine_boss",
    format: "glb",
    path: "textures/3d models/cheese god cake/cheese god cake.glb",
    targetHeight: 6.0,
    defaultArchetype: ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS,
    baseHp: 300,
    moveSpeed: 0,
    chaseSpeed: 0,
    aggroRadius: 15,
    leashRadius: 20,
    attackRange: 4.0,
    attackDamage: 20,
    attackCooldown: 2.0,
    hoverHeight: 0,
    clipRoles: STANDARD_MONSTER1_CLIPS
  })
});

export function getEnemyCatalogEntry(modelId) {
  return ENEMY_MODEL_CATALOG[String(modelId || "").trim()] || null;
}

export function listEnemyCatalogByTier(tier = null) {
  const all = Object.values(ENEMY_MODEL_CATALOG);
  return tier ? all.filter((entry) => entry.tier === tier) : all;
}

// Single-flight asset cache so repeated spawns never re-download or re-parse binary assets.
const _enemyAssetPromiseCache = new Map();
let _sharedFbxLoader = null;
let _sharedTgaLoader = null;
let _sharedTexLoader = null;

function getFbxLoader() {
  if (!_sharedFbxLoader) _sharedFbxLoader = new FBXLoader();
  return _sharedFbxLoader;
}
function getTgaLoader() {
  if (!_sharedTgaLoader) _sharedTgaLoader = new TGALoader();
  return _sharedTgaLoader;
}
function getTexLoader() {
  if (!_sharedTexLoader) _sharedTexLoader = new THREE.TextureLoader();
  return _sharedTexLoader;
}

function loadFbxAsync(url) {
  return new Promise((resolve, reject) => {
    getFbxLoader().load(url, resolve, undefined, reject);
  });
}

function loadTextureAsync(url, isTga = false) {
  return new Promise((resolve, reject) => {
    const loader = isTga ? getTgaLoader() : getTexLoader();
    loader.load(url, resolve, undefined, reject);
  });
}

async function loadEnemyTemplateCached(catalogEntry, { loadModel, resolveAssetPath }) {
  const cacheKey = catalogEntry.id;
  if (_enemyAssetPromiseCache.has(cacheKey)) {
    return _enemyAssetPromiseCache.get(cacheKey);
  }

  const promise = (async () => {
    const resolvedMain = encodeURI(resolveAssetPath(catalogEntry.path));
    let templateScene = null;
    let animations = [];

    if (catalogEntry.format === "fbx") {
      const fbxRoot = await loadFbxAsync(resolvedMain);
      templateScene = fbxRoot;
      animations = Array.isArray(fbxRoot.animations) ? [...fbxRoot.animations] : [];

      if (Array.isArray(catalogEntry.extraFbxClips)) {
        const extraResults = await Promise.all(
          catalogEntry.extraFbxClips.map(async (clipDef) => {
            try {
              const clipObj = await loadFbxAsync(encodeURI(resolveAssetPath(clipDef.path)));
              const firstClip = clipObj?.animations?.[0];
              if (firstClip) {
                const clonedClip = firstClip.clone();
                clonedClip.name = clipDef.name;
                return clonedClip;
              }
            } catch (err) {
              console.warn(`⚠️ [ENEMY CATALOG] Optional FBX clip failed (${clipDef.name}):`, err);
            }
            return null;
          })
        );
        for (const c of extraResults) {
          if (c) animations.push(c);
        }
      }

      if (catalogEntry.spiderSkin) {
        try {
          const [bodyColor, bodyNormal, eyeColor] = await Promise.all([
            loadTextureAsync(encodeURI(resolveAssetPath(catalogEntry.spiderSkin.bodyColor)), true),
            loadTextureAsync(encodeURI(resolveAssetPath(catalogEntry.spiderSkin.bodyNormal)), true),
            loadTextureAsync(encodeURI(resolveAssetPath(catalogEntry.spiderSkin.eyeColor)), true)
          ]);
          bodyColor.colorSpace = THREE.SRGBColorSpace;
          eyeColor.colorSpace = THREE.SRGBColorSpace;
          templateScene.traverse((child) => {
            if (!child?.isMesh) return;
            const n = (child.name || "").toLowerCase();
            if (n.includes("eye")) {
              child.material = new THREE.MeshStandardMaterial({
                map: eyeColor,
                roughness: 0.25,
                metalness: 0.1
              });
            } else {
              child.material = new THREE.MeshStandardMaterial({
                map: bodyColor,
                normalMap: bodyNormal,
                roughness: 0.65,
                metalness: 0.12
              });
            }
          });
        } catch (skinErr) {
          console.warn("⚠️ [ENEMY CATALOG] Spider TGA skin fallback:", skinErr);
        }
      }
    } else {
      const gltf = await loadModel(resolvedMain);
      templateScene = gltf.scene || gltf;
      animations = Array.isArray(gltf.animations) ? [...gltf.animations] : [];

      if (catalogEntry.phoenixSkin) {
        try {
          const skin = catalogEntry.phoenixSkin;
          const [bodyColor, bodyNormal, bodyRough, eyeColor, eyeEmissive] = await Promise.all([
            loadTextureAsync(encodeURI(resolveAssetPath(skin.bodyColor)), false),
            loadTextureAsync(encodeURI(resolveAssetPath(skin.bodyNormal)), false),
            loadTextureAsync(encodeURI(resolveAssetPath(skin.bodyRough)), false),
            loadTextureAsync(encodeURI(resolveAssetPath(skin.eyeColor)), false),
            loadTextureAsync(encodeURI(resolveAssetPath(skin.eyeEmissive)), false)
          ]);
          for (const tex of [bodyColor, bodyNormal, bodyRough, eyeColor, eyeEmissive]) {
            if (tex) tex.flipY = false;
          }
          bodyColor.colorSpace = THREE.SRGBColorSpace;
          eyeColor.colorSpace = THREE.SRGBColorSpace;
          eyeEmissive.colorSpace = THREE.SRGBColorSpace;
          templateScene.traverse((child) => {
            if (!child?.isMesh) return;
            const matName = (child.material?.name || child.name || "").toLowerCase();
            if (matName.includes("eye")) {
              child.material = new THREE.MeshStandardMaterial({
                map: eyeColor,
                emissiveMap: eyeEmissive,
                emissive: new THREE.Color(skin.emissiveHex || 0xff3300),
                emissiveIntensity: 1.8,
                roughness: 0.2
              });
            } else {
              child.material = new THREE.MeshStandardMaterial({
                map: bodyColor,
                normalMap: bodyNormal,
                roughnessMap: bodyRough,
                roughness: 0.75,
                metalness: 0.1
              });
            }
          });
        } catch (phxErr) {
          console.warn("⚠️ [ENEMY CATALOG] Phoenix skin fallback:", phxErr);
        }
      }
    }

    return { templateScene, animations };
  })();

  _enemyAssetPromiseCache.set(cacheKey, promise);
  promise.catch(() => _enemyAssetPromiseCache.delete(cacheKey));
  return promise;
}

function resolveClipForRole(animations, roleCandidates) {
  if (!Array.isArray(animations) || animations.length === 0) return null;
  const candidates = Array.isArray(roleCandidates) ? roleCandidates : [roleCandidates];
  for (const want of candidates) {
    if (!want) continue;
    const lowerWant = String(want).toLowerCase();
    const exact = animations.find((c) => (c.name || "").toLowerCase() === lowerWant);
    if (exact) return exact;
    const partial = animations.find((c) => (c.name || "").toLowerCase().includes(lowerWant));
    if (partial) return partial;
  }
  return null;
}

/**
 * Individual Enemy Instance driven by an AI Archetype State Machine.
 */
export class EnemyActor {
  constructor(spec, catalogEntry, rootGroup, modelMesh, animations, origin) {
    this.id = spec.id || `${catalogEntry.id}_${Math.random().toString(36).slice(2, 7)}`;
    this.catalog = catalogEntry;
    this.tier = catalogEntry.tier;
    this.archetype = spec.archetype || catalogEntry.defaultArchetype;
    this.displayName = spec.name || catalogEntry.label;
    this.origin = origin;

    this.maxHp = Math.max(10, Number(spec.hp ?? catalogEntry.baseHp));
    this.hp = this.maxHp;
    this.moveSpeed = Number(spec.moveSpeed ?? catalogEntry.moveSpeed);
    this.chaseSpeed = Number(spec.chaseSpeed ?? catalogEntry.chaseSpeed);
    this.aggroRadius = Number(spec.aggroRadius ?? catalogEntry.aggroRadius);
    this.leashRadius = Number(spec.leashRadius ?? catalogEntry.leashRadius);
    this.attackRange = Number(spec.attackRange ?? catalogEntry.attackRange);
    this.attackDamage = Number(spec.attackDamage ?? catalogEntry.attackDamage);
    this.attackCooldown = Number(spec.attackCooldown ?? catalogEntry.attackCooldown);
    this.hoverHeight = Number(spec.hoverHeight ?? catalogEntry.hoverHeight);
    this.hitRadius = Number(spec.hitRadius ?? (this.tier === ENEMY_TIERS.PREMIUM_BOSS ? 3.2 : 1.75));
    this.bodyHeight = Number(spec.scale ? catalogEntry.targetHeight * spec.scale : catalogEntry.targetHeight);

    this.spawnPos = new THREE.Vector3(
      origin.x + Number(spec.x || 0),
      origin.y + Number(spec.y || 0) + this.hoverHeight,
      origin.z + Number(spec.z || 0)
    );
    this.waypoints = Array.isArray(spec.waypoints) && spec.waypoints.length > 0
      ? spec.waypoints.map((wp) => new THREE.Vector3(
          origin.x + Number(wp.x || 0),
          this.spawnPos.y,
          origin.z + Number(wp.z || 0)
        ))
      : [this.spawnPos.clone()];
    this.waypointIndex = 0;

    this.holder = rootGroup;
    this.model = modelMesh;
    this.holder.position.copy(this.spawnPos);
    if (typeof spec.rotationY === "number") {
      this.holder.rotation.y = spec.rotationY;
    }

    this.animations = animations;
    this.mixer = animations.length > 0 ? new THREE.AnimationMixer(this.model) : null;
    this.currentRole = null;
    this.currentAction = null;

    this.state = "IDLE"; // IDLE | PATROL | CHASE | ATTACK | HIT | DEAD | PACIFIED
    this.stateTimer = 0;
    this.attackCooldownRemaining = 0;
    this.bobPhase = Math.random() * Math.PI * 2;
    this.dead = false;
    this.pacified = false;
    this.removeAfterDeathSec = 2.6;
    this.deathElapsed = 0;
    this.flashMeshes = [];
    this.flashRemaining = 0;

    // Health bar billboard above enemy
    this.hpBarBg = null;
    this.hpBarFill = null;
    this._buildHealthBar();

    this.model.traverse((c) => {
      if (c?.isMesh && c.material) {
        c.material = Array.isArray(c.material)
          ? c.material.map((m) => m.clone())
          : c.material.clone();
        this.flashMeshes.push(c);
      }
    });

    this.playRole(this.waypoints.length > 1 && this.archetype === ENEMY_ARCHETYPES.PATROL_GUARD ? "walk" : "idle");
    if (this.waypoints.length > 1 && this.archetype === ENEMY_ARCHETYPES.PATROL_GUARD) {
      this.state = "PATROL";
    }
  }

  _buildHealthBar() {
    if (this.archetype === ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS) return;
    const width = this.tier === ENEMY_TIERS.PREMIUM_BOSS ? 3.4 : 1.9;
    const bgGeo = new THREE.PlaneGeometry(width, 0.22);
    const bgMat = new THREE.MeshBasicMaterial({ color: 0x111827, side: THREE.DoubleSide });
    const fillGeo = new THREE.PlaneGeometry(width - 0.08, 0.14);
    const fillMat = new THREE.MeshBasicMaterial({ color: 0xef4444, side: THREE.DoubleSide });

    this.hpBarBg = new THREE.Mesh(bgGeo, bgMat);
    this.hpBarBg.position.set(0, this.bodyHeight + 0.65, 0);
    this.hpBarFill = new THREE.Mesh(fillGeo, fillMat);
    this.hpBarFill.position.set(0, 0, 0.01);
    this.hpBarBg.add(this.hpBarFill);
    this.holder.add(this.hpBarBg);
  }

  _updateHealthBar(camera) {
    if (!this.hpBarBg) return;
    this.hpBarBg.visible = !this.dead && !this.pacified;
    if (!this.hpBarBg.visible) return;
    const ratio = Math.max(0.001, this.hp / this.maxHp);
    this.hpBarFill.scale.x = ratio;
    const innerWidth = (this.tier === ENEMY_TIERS.PREMIUM_BOSS ? 3.4 : 1.9) - 0.08;
    this.hpBarFill.position.x = -((1 - ratio) * innerWidth) * 0.5;
    if (camera) {
      this.hpBarBg.quaternion.copy(camera.quaternion);
    }
  }

  playRole(role, { once = false } = {}) {
    if (!this.mixer) return;
    if (this.currentRole === role && !once) return;
    const candidates = this.catalog.clipRoles?.[role] || [role];
    const clip = resolveClipForRole(this.animations, candidates) ||
      (role !== "idle" ? resolveClipForRole(this.animations, this.catalog.clipRoles?.idle || ["Idle"]) : this.animations[0]);
    if (!clip) return;

    const nextAction = this.mixer.clipAction(clip);
    nextAction.reset();
    if (once) {
      nextAction.setLoop(THREE.LoopOnce, 1);
      nextAction.clampWhenFinished = true;
    } else {
      nextAction.setLoop(THREE.LoopRepeat, Infinity);
      nextAction.clampWhenFinished = false;
    }
    nextAction.play();
    if (this.currentAction && this.currentAction !== nextAction) {
      this.currentAction.crossFadeTo(nextAction, 0.18, false);
    }
    this.currentAction = nextAction;
    this.currentRole = role;
  }

  setFlash(hexColor, durationSec = 0.18) {
    this.flashRemaining = durationSec;
    for (const mesh of this.flashMeshes) {
      const mats = Array.isArray(mesh.material) ? mesh.material : [mesh.material];
      for (const m of mats) {
        if (m && m.emissive) {
          if (m.userData._savedEmissiveHex === undefined) {
            m.userData._savedEmissiveHex = m.emissive.getHex();
            m.userData._savedEmissiveIntensity = m.emissiveIntensity ?? 1;
          }
          m.emissive.setHex(hexColor);
          m.emissiveIntensity = 0.9;
        }
      }
    }
  }

  _clearFlash() {
    for (const mesh of this.flashMeshes) {
      const mats = Array.isArray(mesh.material) ? mesh.material : [mesh.material];
      for (const m of mats) {
        if (m && m.emissive && m.userData._savedEmissiveHex !== undefined) {
          m.emissive.setHex(m.userData._savedEmissiveHex);
          m.emissiveIntensity = m.userData._savedEmissiveIntensity;
        }
      }
    }
  }

  takeDamage(amount, onDefeated = null) {
    if (this.dead || this.pacified) return false;
    const dmg = Math.max(1, Math.round(amount));
    this.hp = Math.max(0, this.hp - dmg);
    this.setFlash(0xffffff, 0.16);

    if (this.hp <= 0) {
      this.dead = true;
      this.state = "DEAD";
      this.playRole("die", { once: true });
      if (typeof onDefeated === "function") onDefeated(this);
      return true;
    }

    this.state = "HIT";
    this.stateTimer = 0.35;
    this.playRole("hit", { once: true });
    return false;
  }

  pacify() {
    if (this.dead) return;
    this.pacified = true;
    this.state = "PACIFIED";
    this.playRole("taunt");
    this.setFlash(0x38bdf8, 0.45);
  }

  _faceTowards(targetX, targetZ, dt, turnRate = 8.0) {
    const dx = targetX - this.holder.position.x;
    const dz = targetZ - this.holder.position.z;
    if (dx * dx + dz * dz < 0.0001) return;
    const desiredYaw = Math.atan2(dx, dz);
    let diff = desiredYaw - this.holder.rotation.y;
    while (diff > Math.PI) diff -= Math.PI * 2;
    while (diff < -Math.PI) diff += Math.PI * 2;
    this.holder.rotation.y += diff * Math.min(1, turnRate * dt);
  }

  _moveTowards(targetX, targetZ, speed, dt, roomBounds = null) {
    const dx = targetX - this.holder.position.x;
    const dz = targetZ - this.holder.position.z;
    const dist = Math.hypot(dx, dz);
    if (dist < 0.05) return dist;
    const step = Math.min(dist, speed * dt);
    let nx = this.holder.position.x + (dx / dist) * step;
    let nz = this.holder.position.z + (dz / dist) * step;
    if (roomBounds) {
      nx = Math.max(roomBounds.minX, Math.min(roomBounds.maxX, nx));
      nz = Math.max(roomBounds.minZ, Math.min(roomBounds.maxZ, nz));
    }
    this.holder.position.x = nx;
    this.holder.position.z = nz;
    this._faceTowards(targetX, targetZ, dt);
    return dist - step;
  }

  update(dt, { playerPos, camera, roomBounds, spawnProjectile, onMeleeHitPlayer }) {
    if (this.mixer) {
      this.mixer.update(dt);
    }

    if (this.flashRemaining > 0) {
      this.flashRemaining -= dt;
      if (this.flashRemaining <= 0) this._clearFlash();
    }

    this._updateHealthBar(camera);

    if (this.dead) {
      this.deathElapsed += dt;
      if (this.deathElapsed >= this.removeAfterDeathSec) {
        this.holder.visible = false;
      }
      return;
    }

    if (this.hoverHeight > 0) {
      this.bobPhase += dt * 2.6;
      this.holder.position.y = this.spawnPos.y + Math.sin(this.bobPhase) * 0.28;
    }

    if (this.pacified) {
      if (playerPos) this._faceTowards(playerPos.x, playerPos.z, dt, 3.0);
      return;
    }

    if (this.attackCooldownRemaining > 0) {
      this.attackCooldownRemaining = Math.max(0, this.attackCooldownRemaining - dt);
    }

    if (this.state === "HIT") {
      this.stateTimer -= dt;
      if (this.stateTimer <= 0) {
        this.state = "CHASE";
        this.playRole("run");
      }
      return;
    }

    if (!playerPos) return;

    const distToPlayer = Math.hypot(
      playerPos.x - this.holder.position.x,
      playerPos.z - this.holder.position.z
    );
    const distFromSpawn = Math.hypot(
      this.holder.position.x - this.spawnPos.x,
      this.holder.position.z - this.spawnPos.z
    );

    if (this.archetype === ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS) {
      this.playRole(distToPlayer <= this.aggroRadius ? "taunt" : "idle");
      if (distToPlayer <= this.aggroRadius * 1.4) {
        this._faceTowards(playerPos.x, playerPos.z, dt, 4.0);
      }
      return;
    }

    if (this.archetype === ENEMY_ARCHETYPES.RANGED_FLYER) {
      if (distToPlayer <= this.aggroRadius) {
        this._faceTowards(playerPos.x, playerPos.z, dt, 6.0);
        const preferred = Math.max(7.0, this.attackRange * 0.62);
        if (distToPlayer > preferred + 2.0) {
          this.playRole("run");
          this._moveTowards(playerPos.x, playerPos.z, this.moveSpeed, dt, roomBounds);
        } else {
          // Orbit strafe
          this.playRole("idle");
          const angle = Math.atan2(
            this.holder.position.z - playerPos.z,
            this.holder.position.x - playerPos.x
          ) + dt * 0.85;
          const ox = playerPos.x + Math.cos(angle) * preferred;
          const oz = playerPos.z + Math.sin(angle) * preferred;
          this._moveTowards(ox, oz, this.moveSpeed * 0.65, dt, roomBounds);
          this._faceTowards(playerPos.x, playerPos.z, dt, 9.0);
        }

        if (distToPlayer <= this.attackRange && this.attackCooldownRemaining <= 0 && typeof spawnProjectile === "function") {
          this.attackCooldownRemaining = this.attackCooldown;
          this.playRole("ranged", { once: true });
          this.setFlash(0xa855f7, 0.22);
          const muzzle = this.holder.position.clone();
          muzzle.y += this.bodyHeight * 0.55;
          spawnProjectile({
            from: muzzle,
            to: playerPos.clone(),
            damage: this.attackDamage,
            speed: 17.0,
            color: this.tier === ENEMY_TIERS.PREMIUM_BOSS ? 0xff5500 : 0xc084fc,
            sourceLabel: this.displayName
          });
          setTimeout(() => {
            if (!this.dead && !this.pacified && this.currentRole === "ranged") {
              this.currentRole = null;
              this.playRole("idle");
            }
          }, 550);
        }
      } else {
        this.playRole("idle");
        if (distFromSpawn > 1.0) {
          this._moveTowards(this.spawnPos.x, this.spawnPos.z, this.moveSpeed * 0.7, dt, roomBounds);
        }
      }
      return;
    }

    // PATROL_GUARD and WAVE_CHASER
    const alwaysAggro = this.archetype === ENEMY_ARCHETYPES.WAVE_CHASER;
    if (this.state === "ATTACK") {
      this.stateTimer -= dt;
      this._faceTowards(playerPos.x, playerPos.z, dt, 8.0);
      if (!this._attackDealt && this.stateTimer <= 0.25) {
        this._attackDealt = true;
        if (distToPlayer <= this.attackRange + 0.9 && typeof onMeleeHitPlayer === "function") {
          onMeleeHitPlayer(this.attackDamage, this.displayName);
        }
      }
      if (this.stateTimer <= 0) {
        this.state = "CHASE";
        this.currentRole = null;
        this.playRole("run");
      }
      return;
    }

    const shouldChase = alwaysAggro || (
      distToPlayer <= this.aggroRadius &&
      (distFromSpawn <= this.leashRadius || distToPlayer <= this.attackRange * 1.5)
    );

    if (shouldChase) {
      if (distToPlayer <= this.attackRange && this.attackCooldownRemaining <= 0) {
        this.state = "ATTACK";
        this.stateTimer = 0.58;
        this._attackDealt = false;
        this.attackCooldownRemaining = this.attackCooldown;
        this.setFlash(0xf97316, 0.22);
        this.playRole("attack", { once: true });
      } else {
        this.state = "CHASE";
        this.playRole("run");
        this._moveTowards(playerPos.x, playerPos.z, this.chaseSpeed, dt, roomBounds);
      }
      return;
    }

    // Return to patrol or idle post
    if (this.waypoints.length > 1) {
      this.state = "PATROL";
      this.playRole("walk");
      const wp = this.waypoints[this.waypointIndex];
      const rem = this._moveTowards(wp.x, wp.z, this.moveSpeed, dt, roomBounds);
      if (rem <= 0.35) {
        this.waypointIndex = (this.waypointIndex + 1) % this.waypoints.length;
      }
    } else if (distFromSpawn > 0.6) {
      this.state = "PATROL";
      this.playRole("walk");
      this._moveTowards(this.spawnPos.x, this.spawnPos.z, this.moveSpeed, dt, roomBounds);
    } else {
      this.state = "IDLE";
      this.playRole("idle");
    }
  }

  dispose() {
    if (this.mixer) {
      this.mixer.stopAllAction();
      this.mixer.uncacheRoot(this.model);
    }
    this.holder.traverse((child) => {
      if (!child?.isMesh) return;
      if (this.hpBarBg && (child === this.hpBarBg || child === this.hpBarFill)) {
        child.geometry?.dispose?.();
      }
      const mats = Array.isArray(child.material) ? child.material : [child.material];
      for (const m of mats) {
        m?.dispose?.();
      }
    });
    this.holder.removeFromParent();
  }
}

/**
 * Room-Scoped Enemy & Projectile Manager.
 * Enforces Standard vs. Premium Boss tier caps, handles player Jump-Stomp &
 * Genetic Relic Pulse counter-attacks (so Levels 1–3 work cleanly without guns!),
 * and disposes every material/mixer on room teardown.
 */
export class EnemyArchetypeManager {
  constructor({ parentGroup, origin, roomBounds, loadModel, resolveAssetPath, onEnemyDefeated, onAllEnemiesCleared }) {
    this.parentGroup = parentGroup;
    this.origin = origin;
    this.roomBounds = roomBounds;
    this.loadModel = loadModel;
    this.resolveAssetPath = resolveAssetPath;
    this.onEnemyDefeated = onEnemyDefeated;
    this.onAllEnemiesCleared = onAllEnemiesCleared;

    this.actors = [];
    this.projectiles = [];
    this.projectileGeo = new THREE.SphereGeometry(0.32, 10, 10);
    this.disposed = false;
    this._allClearedFired = false;
    this._lastRelicStrikeAt = 0;
    this.spawnGraceTimer = 2.5;
  }

  async spawnFromSpecs(enemySpecs = []) {
    if (!Array.isArray(enemySpecs) || enemySpecs.length === 0) return;

    let standardCount = 0;
    let premiumCount = 0;
    const acceptedSpecs = [];

    for (const spec of enemySpecs) {
      const entry = getEnemyCatalogEntry(spec?.modelId);
      if (!entry) {
        console.warn(`⚠️ [ENEMY ARCHETYPES] Unknown modelId "${spec?.modelId}" skipped.`);
        continue;
      }
      if (entry.tier === ENEMY_TIERS.PREMIUM_BOSS) {
        if (premiumCount >= ENEMY_ROOM_CAPS.maxPremiumBossesPerRoom) {
          console.warn(
            `🛡️ [ENEMY ARCHETYPES] Cap enforced: skipped extra premium_boss "${entry.id}" (max ${ENEMY_ROOM_CAPS.maxPremiumBossesPerRoom}/room).`
          );
          continue;
        }
        premiumCount++;
      } else {
        if (standardCount >= ENEMY_ROOM_CAPS.maxStandardEnemiesPerRoom) {
          console.warn(
            `🛡️ [ENEMY ARCHETYPES] Cap enforced: skipped extra standard enemy "${entry.id}" (max ${ENEMY_ROOM_CAPS.maxStandardEnemiesPerRoom}/room).`
          );
          continue;
        }
        standardCount++;
      }
      acceptedSpecs.push({ spec, entry });
    }

    await Promise.all(
      acceptedSpecs.map(async ({ spec, entry }) => {
        try {
          const { templateScene, animations } = await loadEnemyTemplateCached(entry, {
            loadModel: this.loadModel,
            resolveAssetPath: this.resolveAssetPath
          });
          if (this.disposed) return;

          const clonedModel = SkeletonUtils.clone(templateScene);
          clonedModel.position.set(0, 0, 0);
          clonedModel.rotation.set(0, 0, 0);
          clonedModel.scale.setScalar(1);
          clonedModel.updateMatrixWorld(true);

          const rawBox = new THREE.Box3().setFromObject(clonedModel);
          const rawSize = rawBox.getSize(new THREE.Vector3());
          const desiredHeight = entry.targetHeight * Number(spec.scale || 1);
          const normScale = desiredHeight / Math.max(0.01, rawSize.y);
          clonedModel.scale.setScalar(normScale);
          clonedModel.updateMatrixWorld(true);

          const scaledBox = new THREE.Box3().setFromObject(clonedModel);
          const scaledCenter = scaledBox.getCenter(new THREE.Vector3());
          clonedModel.position.set(-scaledCenter.x, -scaledBox.min.y, -scaledCenter.z);

          const isBoss = entry.tier === ENEMY_TIERS.PREMIUM_BOSS;
          clonedModel.traverse((child) => {
            if (!child?.isMesh) return;
            child.castShadow = isBoss; // Mobile/FPS rule: only player + premium boss cast shadows
            child.receiveShadow = false;
            child.frustumCulled = false;
          });

          const holder = new THREE.Group();
          holder.name = `enemy_actor_${spec.id || entry.id}`;
          holder.add(clonedModel);
          this.parentGroup.add(holder);

          const actor = new EnemyActor(spec, entry, holder, clonedModel, animations, this.origin);
          this.actors.push(actor);
        } catch (err) {
          console.error(`❌ [ENEMY ARCHETYPES] Failed to spawn "${entry.id}":`, err);
        }
      })
    );
  }

  _spawnProjectile({ from, to, damage, speed, color, sourceLabel }) {
    if (this.projectiles.length >= ENEMY_ROOM_CAPS.maxProjectilesPerRoom) return;
    const mat = new THREE.MeshBasicMaterial({ color: color || 0xc084fc });
    const mesh = new THREE.Mesh(this.projectileGeo, mat);
    mesh.position.copy(from);
    const dir = to.clone().sub(from);
    if (dir.lengthSq() < 0.0001) dir.set(0, 0, 1);
    dir.normalize();
    this.parentGroup.add(mesh);
    this.projectiles.push({
      mesh,
      mat,
      vel: dir.multiplyScalar(speed || 16),
      damage: damage || 15,
      sourceLabel: sourceLabel || "Projectile",
      ttl: 3.5
    });
  }

  _handleActorDefeated(actor) {
    if (typeof this.onEnemyDefeated === "function") {
      this.onEnemyDefeated(actor);
    }
    if (!this._allClearedFired) {
      const remainingCombatants = this.actors.filter(
        (a) => !a.dead && !a.pacified && a.archetype !== ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS
      );
      if (remainingCombatants.length === 0 && typeof this.onAllEnemiesCleared === "function") {
        this._allClearedFired = true;
        this.onAllEnemiesCleared();
      }
    }
  }

  pacifyAll() {
    for (const actor of this.actors) {
      actor.pacify();
    }
  }

  /**
   * Player Relic Pulse Strike (KeyE near hostile enemy) — works in ALL levels (1–6),
   * scaling damage with Genesis Mousepower & equipped attackMultiplier.
   */
  tryPlayerRelicPulse({ playerPos, attackMultiplier = 1, onHitFeedback }) {
    if (!playerPos) return false;
    const now = performance.now();
    if (now - this._lastRelicStrikeAt < 520) return false;

    let best = null;
    let bestDist = 4.6;
    for (const actor of this.actors) {
      if (actor.dead || actor.pacified || actor.archetype === ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS) continue;
      const d = Math.hypot(
        playerPos.x - actor.holder.position.x,
        playerPos.z - actor.holder.position.z
      );
      if (d <= bestDist) {
        bestDist = d;
        best = actor;
      }
    }
    if (!best) return false;

    this._lastRelicStrikeAt = now;
    const dmg = Math.round(30 * Math.max(1, Number(attackMultiplier || 1)));
    const killed = best.takeDamage(dmg, (a) => this._handleActorDefeated(a));
    if (typeof onHitFeedback === "function") {
      onHitFeedback({ actor: best, damage: dmg, killed, mode: "relic_pulse" });
    }
    return true;
  }

  getNearestCombatPrompt(playerPos) {
    if (!playerPos) return null;
    for (const actor of this.actors) {
      if (actor.dead || actor.pacified || actor.archetype === ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS) continue;
      const d = Math.hypot(
        playerPos.x - actor.holder.position.x,
        playerPos.z - actor.holder.position.z
      );
      if (d <= 4.6) {
        return `⚔️ Press [E] Cheese Pulse Strike — ${actor.displayName} (${actor.hp}/${actor.maxHp} HP)`;
      }
    }
    return null;
  }

  update(dt, { playerPos, playerCollider, playerVelocity, camera, attackMultiplier = 1, applyPlayerDamage, onStompFeedback, getGroundY }) {
    if (this.spawnGraceTimer > 0) {
      this.spawnGraceTimer = Math.max(0, this.spawnGraceTimer - dt);
    }
    // 1. Check Mario/Zelda Jump-Stomp from above (universal counter-play across Levels 1–6)
    if (playerCollider && playerVelocity && playerVelocity.y < -1.5) {
      const feetY = Math.min(playerCollider.start.y, playerCollider.end.y) - 0.35;
      for (const actor of this.actors) {
        if (actor.dead || actor.pacified || actor.archetype === ENEMY_ARCHETYPES.RIDDLE_TRIAL_BOSS) continue;
        const dx = playerPos.x - actor.holder.position.x;
        const dz = playerPos.z - actor.holder.position.z;
        const horizDist = Math.hypot(dx, dz);
        const topY = actor.holder.position.y + actor.bodyHeight * 0.65;
        if (horizDist <= actor.hitRadius + 0.65 && feetY >= actor.holder.position.y + 0.5 && feetY <= topY + 1.4) {
          const stompDmg = Math.round(35 * Math.max(1, Number(attackMultiplier || 1)));
          const killed = actor.takeDamage(stompDmg, (a) => this._handleActorDefeated(a));
          playerVelocity.y = 14.5; // Crisp upward stomp bounce
          if (typeof onStompFeedback === "function") {
            onStompFeedback({ actor, damage: stompDmg, killed, mode: "jump_stomp" });
          }
          break;
        }
      }
    }

    // 2. Update all enemy actors + ground-height snapping + push-apart solid body collision (never push player through outer walls!)
    for (const actor of this.actors) {
      const prevX = actor.holder.position.x;
      const prevZ = actor.holder.position.z;
      actor.update(dt, {
        playerPos,
        camera,
        roomBounds: this.roomBounds,
        spawnProjectile: (p) => {
          if (this.spawnGraceTimer <= 0) this._spawnProjectile(p);
        },
        onMeleeHitPlayer: (dmg, src) => {
          if (this.spawnGraceTimer <= 0 && typeof applyPlayerDamage === "function") {
            applyPlayerDamage(dmg, src);
          }
        }
      });

      if (!actor.dead && typeof getGroundY === "function") {
        if (actor._groundY === undefined) {
          actor._groundY = actor.spawnPos.y - actor.hoverHeight;
          actor._targetGroundY = actor._groundY;
          actor._groundTimer = 0;
        }
        actor._groundTimer -= dt;
        if (actor._groundTimer <= 0) {
          actor._groundTimer = 0.08;
          const sampledY = getGroundY(actor.holder.position.x, actor.holder.position.z, actor._groundY);
          if (Number.isFinite(sampledY)) {
            if (sampledY - actor._groundY > 4.5) {
              // Sheer wall or tall tower — prevent ghosting inside
              actor.holder.position.x = prevX;
              actor.holder.position.z = prevZ;
            } else {
              actor._targetGroundY = sampledY;
            }
          }
        }
        if (Number.isFinite(actor._targetGroundY)) {
          actor._groundY += (actor._targetGroundY - actor._groundY) * Math.min(1, dt * 14);
        }
        const bob = actor.hoverHeight > 0 ? Math.sin(actor.bobPhase) * 0.28 : 0;
        actor.holder.position.y = actor._groundY + actor.hoverHeight + bob;
      }

      if (!actor.dead && playerCollider && playerPos) {
        const dx = playerPos.x - actor.holder.position.x;
        const dz = playerPos.z - actor.holder.position.z;
        const dist = Math.hypot(dx, dz);
        const minSep = actor.hitRadius * 0.68;
        const feetY = Math.min(playerCollider.start.y, playerCollider.end.y);
        if (dist > 0.001 && dist < minSep && feetY < actor.holder.position.y + actor.bodyHeight * 0.7) {
          const push = minSep - dist;
          const nx = dx / dist;
          const nz = dz / dist;
          // Push enemy back most of the overlap so player is never shoved through arena walls
          actor.holder.position.x -= nx * push * 0.75;
          actor.holder.position.z -= nz * push * 0.75;
          playerCollider.start.x += nx * push * 0.25;
          playerCollider.end.x += nx * push * 0.25;
          playerCollider.start.z += nz * push * 0.25;
          playerCollider.end.z += nz * push * 0.25;

          if (this.roomBounds) {
            const safeMinX = this.roomBounds.minX + 1.5;
            const safeMaxX = this.roomBounds.maxX - 1.5;
            const safeMinZ = this.roomBounds.minZ + 1.5;
            const safeMaxZ = this.roomBounds.maxZ - 1.5;
            actor.holder.position.x = Math.max(this.roomBounds.minX, Math.min(this.roomBounds.maxX, actor.holder.position.x));
            actor.holder.position.z = Math.max(this.roomBounds.minZ, Math.min(this.roomBounds.maxZ, actor.holder.position.z));
            const clampedX = Math.max(safeMinX, Math.min(safeMaxX, playerCollider.start.x));
            const clampedZ = Math.max(safeMinZ, Math.min(safeMaxZ, playerCollider.start.z));
            playerCollider.start.x = clampedX;
            playerCollider.end.x = clampedX;
            playerCollider.start.z = clampedZ;
            playerCollider.end.z = clampedZ;
          }
        }
      }
    }

    // 3. Update active projectiles
    for (let i = this.projectiles.length - 1; i >= 0; i--) {
      const p = this.projectiles[i];
      p.ttl -= dt;
      p.mesh.position.addScaledVector(p.vel, dt);

      let remove = p.ttl <= 0;
      if (!remove && playerPos) {
        const d = p.mesh.position.distanceTo(playerPos);
        if (d <= 1.25) {
          remove = true;
          if (typeof applyPlayerDamage === "function") {
            applyPlayerDamage(p.damage, p.sourceLabel);
          }
        }
      }

      if (remove) {
        p.mesh.removeFromParent();
        p.mat.dispose();
        this.projectiles.splice(i, 1);
      }
    }
  }

  dispose() {
    this.disposed = true;
    for (const actor of this.actors) {
      actor.dispose();
    }
    this.actors.length = 0;
    for (const p of this.projectiles) {
      p.mesh.removeFromParent();
      p.mat.dispose();
    }
    this.projectiles.length = 0;
    this.projectileGeo.dispose();
  }
}
