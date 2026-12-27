---
description: Three.js 3D Game Dev Mode (Practice Levels 1-6 and 47 NFT Background Adventure Worlds)
globs:
  - public/three.js/**
  - public/3d-riddle.html
alwaysApply: false
---

# 3D Game Dev Mode (`#19` Single-Commander + `#20–#27`)

When editing `public/three.js/**` or `public/3d-riddle.html`, follow `threejs-riddle-foundry/SKILL.md` and these token-efficient engineering guardrails:

1. **Zero-Scan Monolith Rule (`main.js`):**
   - Never run exploratory scans over `public/three.js/main.js` (`~50k` lines). Run `node tools/map-threejs.cjs` first to get exact `[StartLine..EndLine]` slices.
   - **No New Monolith Features:** Never build new levels, 47-world geometry, riddle state machines, or NFT item behaviors inline inside `main.js`. Put new code in `public/three.js/systems/*`, `public/three.js/levels/*`, or `public/three.js/worlds/*` and import only the lifecycle hook into `main.js`.
2. **Engine Separation (`#7` HYTOPIA Excluded):**
   - This is pure **Three.js + ES Modules**. Never import or reference Hytopia SDK types (`EntityManager`, `RigidBody`, `BlockEntity`, `SceneUI`).
3. **Practice 1–6 vs. 47 NFT Worlds:**
   - Levels 1–6 (`Cheese Temple`) remain the Practice/Training arc.
   - Future 47 NFT Background Adventure Worlds consume read-only `genesisBootstrapState` (`traits`, `abilities`, `genetic_inventory`) in **Lane A**; any permanent drops, dSPOINC, or trait/ability mutations require **Lane B** (`#16` + `#4/#5/#15` + owner approval).
4. **GPU Disposal, Raycast & Input Hygiene:**
   - Every level/world module must implement `load()`, `update(dt)`, and `destroy()`/`dispose()` (freeing geometries, materials, textures, and listeners).
   - Ground raycasts must explicitly exclude grass, player, chests, and boss meshes.
   - Pause/overlay transitions must release pointer lock and clear movement keys; resume clicks must restore pointer lock cleanly.
5. **Mandatory Syntax Gate:**
   - Validate every modified `.js` module with `Get-Content -Raw <file> | node --input-type=module --check` and sync tested files to XAMPP before handoff.
6. **Gitignore (`three.js/`) & Asset Root Paths:**
   - `.gitignore` ignores `three.js/`. Any newly created module under `public/three.js/systems/*`, `levels/*`, or `worlds/*` **must** be staged with `git add -f` and flagged explicitly in `#17` handoffs.
   - `resolveAssetPath()` prepends `/public/three.js/` to root-relative paths outside `/public/three.js/public/`. Pass `${window.location.origin}/public/...` for shared assets under `/public/img/genetic/glb/` or `/public/glyph/glyph3d/`.
   - Bump `?v=` in `public/three.js/3d-riddle-game.html` **and** on any updated `./systems/*` or `./levels/*` import in `main.js` so browsers never serve stale ES modules.
7. **Canonical Riddle & Side-Mission Registry:**
   - Every new **Main Progression Riddle** or **Hidden Side Mission** across Levels 1–6 or the 47 NFT Worlds **must** be registered with a unique `Riddle ID` in `threejs-riddle-foundry/references/riddle-and-side-mission-map.md`.
   - Use `Box3` surface margin (`playerCollider` center, never `camera.position`) and the **Inspect → Equip → 2-Step Confirm → Execute** flow for one-time or level-scaled artefact offerings.
8. **6-Level & 47-World Loading & Asset Budget:**
   - Never add new multi-MB JSON block maps for Levels 1–6 or the 47 NFT Worlds; build modular ES + `InstancedMesh` scenes (like `levels/level5-cheese-walk.js`).
   - Always use single-flight cached loaders (`loadModel()`, `fetchLevelJsonCached()`) so shared GLBs/JSONs download and parse once per session, and never add artificial `setTimeout` delays in warp pipelines.
   - Keep new GLB assets `<= 3 MB` (Draco/Meshopt + `<= 1024px` WebP textures) and per-world initial load `< 2s` across desktop and mobile.
9. **Rigged Character & Procedural Animation Gate:**
   - Never alter legacy `character.glb` (`mouse`) orientation or mixer paths when adding new rigged characters; isolate `+Z`-forward overrides (`userData.isNarrrfV2`) and procedural animators in `public/three.js/systems/*`.
   - For zero-clip UE5 rigs (`ue5-procedural-animator.js`), project character-space axes (`makeAxisInParentSpace`), blend via `slerp`, animate `clavicle_l/r` + curled fingers (`axisZ`), use randomized non-repetitive idle modes, and wire `KeyE` + Riddle Plate (`!step0Complete`) hooks cleanly (see `threejs-riddle-foundry/references/ue5-character-and-procedural-animation.md`).
