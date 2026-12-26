import * as THREE from "three";
import { mergeGeometries } from "three/examples/jsm/utils/BufferGeometryUtils.js";

/**
 * Modular Level 5 ("The Walk") — Cheese Metro Walk.
 * Merges city blocks into 5 static draw-call batches for high FPS + watertight MeshBVH collision.
 */
export function buildCheeseMetroWalkMap() {
  const mapGroup = new THREE.Group();
  mapGroup.name = "Level5_CheeseMetroWalk";

  const groundMat = new THREE.MeshStandardMaterial({
    color: 0x1e293b,
    roughness: 0.85,
    metalness: 0.1
  });
  const roadMat = new THREE.MeshStandardMaterial({
    color: 0x0f172a,
    roughness: 0.9,
    metalness: 0.05
  });
  const cheeseTrimMat = new THREE.MeshStandardMaterial({
    color: 0xfacc15,
    emissive: 0xca8a04,
    emissiveIntensity: 0.35,
    roughness: 0.4
  });

  const towerMats = [
    new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7, metalness: 0.2 }),
    new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.65, metalness: 0.25 }),
    new THREE.MeshStandardMaterial({ color: 0x78350f, roughness: 0.75, metalness: 0.15 }),
    new THREE.MeshStandardMaterial({ color: 0x312e81, roughness: 0.7, metalness: 0.2 })
  ];

  // 1. Main walkable ground slab (top surface strictly at Y = 0.5 — well above any Y=0 backdrop plane)
  const ground = new THREE.Mesh(new THREE.BoxGeometry(280, 2, 280), groundMat);
  ground.position.set(0, -0.5, 0);
  ground.name = "CheeseMetro_Ground";
  mapGroup.add(ground);

  // 2. Cross-city avenues + central spawn plaza (non-overlapping heights above Y=0.5)
  const nsRoad = new THREE.Mesh(new THREE.BoxGeometry(22, 0.06, 270), roadMat);
  nsRoad.position.set(0, 0.56, 0);
  nsRoad.name = "CheeseMetro_Road_NS";
  mapGroup.add(nsRoad);

  const ewRoad = new THREE.Mesh(new THREE.BoxGeometry(270, 0.06, 22), roadMat);
  ewRoad.position.set(0, 0.63, 0);
  ewRoad.name = "CheeseMetro_Road_EW";
  mapGroup.add(ewRoad);

  const plaza = new THREE.Mesh(new THREE.BoxGeometry(46, 0.06, 46), cheeseTrimMat);
  plaza.position.set(0, 0.70, 0);
  plaza.name = "CheeseMetro_SpawnPlaza";
  mapGroup.add(plaza);

  // 3. Batch towers by material + golden trim/arches into merged BufferGeometries (9 draw calls total)
  const towerGeos = [[], [], [], []];
  const trimGeos = [];

  const blocks = [
    [-46, -46, 22, 24, 22], [-82, -46, 26, 34, 20], [-116, -48, 20, 20, 26],
    [-46, -84, 20, 30, 24], [-84, -86, 28, 42, 26], [-118, -90, 22, 26, 22],
    [-50, -118, 26, 22, 20], [-92, -120, 24, 32, 20],
    [46, -46, 22, 28, 22], [82, -46, 26, 22, 24], [116, -48, 20, 36, 22],
    [46, -84, 20, 38, 24], [84, -86, 26, 28, 26], [118, -90, 22, 24, 22],
    [50, -118, 26, 30, 20], [92, -120, 24, 20, 20],
    [-46, 46, 22, 26, 22], [-82, 46, 26, 38, 22], [-116, 48, 20, 24, 24],
    [-46, 84, 20, 22, 24], [-84, 86, 28, 34, 26], [-118, 90, 22, 30, 22],
    [-50, 118, 26, 24, 20], [-92, 120, 24, 28, 20],
    [46, 46, 22, 32, 22], [82, 46, 26, 24, 22], [116, 48, 20, 28, 24],
    [46, 84, 20, 36, 24], [84, 86, 26, 44, 26], [118, 90, 22, 22, 22],
    [50, 118, 26, 26, 20], [92, 120, 24, 34, 20]
  ];

  blocks.forEach(([x, z, w, h, d], idx) => {
    const tGeo = new THREE.BoxGeometry(w, h, d);
    tGeo.translate(x, 0.5 + h / 2, z);
    towerGeos[idx % towerMats.length].push(tGeo);

    const capGeo = new THREE.BoxGeometry(w + 0.6, 0.8, d + 0.6);
    capGeo.translate(x, 0.5 + h + 0.4, z);
    trimGeos.push(capGeo);
  });

  const archPositions = [
    [0, -32, 0],
    [0, 32, 0],
    [-32, 0, Math.PI / 2],
    [32, 0, Math.PI / 2]
  ];
  archPositions.forEach(([ax, az, rotY]) => {
    const rotMat = new THREE.Matrix4().makeRotationY(rotY);
    const transMat = new THREE.Matrix4().makeTranslation(ax, 0.5, az);
    const worldMat = transMat.multiply(rotMat);

    const addPart = (w, h, d, lx, ly, lz) => {
      const g = new THREE.BoxGeometry(w, h, d);
      g.translate(lx, ly, lz);
      g.applyMatrix4(worldMat);
      trimGeos.push(g);
    };
    addPart(3, 14, 3, -12, 7, 0);
    addPart(3, 14, 3, 12, 7, 0);
    addPart(28, 3, 4, 0, 15.5, 0);
  });

  towerGeos.forEach((geos, idx) => {
    if (geos.length === 0) return;
    const merged = mergeGeometries(geos);
    geos.forEach((g) => g.dispose());
    if (merged) {
      const mesh = new THREE.Mesh(merged, towerMats[idx]);
      mesh.name = `CheeseMetro_TowersBatch_${idx + 1}`;
      mapGroup.add(mesh);
    }
  });

  if (trimGeos.length > 0) {
    const mergedTrim = mergeGeometries(trimGeos);
    trimGeos.forEach((g) => g.dispose());
    if (mergedTrim) {
      const trimMesh = new THREE.Mesh(mergedTrim, cheeseTrimMat);
      trimMesh.name = "CheeseMetro_TrimAndArchesBatch";
      mapGroup.add(trimMesh);
    }
  }

  return { scene: mapGroup, animations: [] };
}
