import * as THREE from "three";

/**
 * Procedural Humanoid Skeleton Animator for Narrrf 3D V2 (UE5), Animation Library (Rigify DEF-*),
 * and Legacy Mouse (Tripo). Projects character-space axes into each bone's parent local space
 * and blends via quaternion slerp so all 3 models share identical idle, run, jump, climb, E-interact,
 * Riddle Plate, and death animations.
 */

const BONE_ALIASES = {
  pelvis: ["pelvis", "DEF-hips", "Hip", "Pelvis"],
  spine_01: ["spine_01", "DEF-spine.001", "Waist", "Spine01"],
  spine_02: ["spine_02", "DEF-spine.002", "Spine02"],
  head: ["head", "DEF-head", "Head"],
  clavicle_l: ["clavicle_l", "DEF-shoulder.L", "L_Clavicle"],
  upperarm_l: ["upperarm_l", "DEF-upper_arm.L", "L_Upperarm"],
  lowerarm_l: ["lowerarm_l", "DEF-forearm.L", "L_Forearm"],
  hand_l: ["hand_l", "DEF-hand.L", "L_Hand"],
  clavicle_r: ["clavicle_r", "DEF-shoulder.R", "R_Clavicle"],
  upperarm_r: ["upperarm_r", "DEF-upper_arm.R", "R_Upperarm"],
  lowerarm_r: ["lowerarm_r", "DEF-forearm.R", "R_Forearm"],
  hand_r: ["hand_r", "DEF-hand.R", "R_Hand"],
  thigh_l: ["thigh_l", "DEF-thigh.L", "L_Thigh"],
  calf_l: ["calf_l", "DEF-shin.L", "L_Calf"],
  foot_l: ["foot_l", "DEF-foot.L", "L_Foot"],
  thigh_r: ["thigh_r", "DEF-thigh.R", "R_Thigh"],
  calf_r: ["calf_r", "DEF-shin.R", "R_Calf"],
  foot_r: ["foot_r", "DEF-foot.R", "R_Foot"]
};

const _invRootQuat = new THREE.Quaternion();
const _parentWorldQuat = new THREE.Quaternion();
const _rootToParent = new THREE.Quaternion();
const _qSwing = new THREE.Quaternion();
const _qRoll = new THREE.Quaternion();
const _qTotal = new THREE.Quaternion();

function makeAxisInParentSpace(rootObj, bone, charAxis) {
  bone.parent.getWorldQuaternion(_parentWorldQuat);
  rootObj.getWorldQuaternion(_invRootQuat).invert();
  // Transform character-space axis -> world -> bone.parent local space
  const worldAxis = charAxis.clone().applyQuaternion(rootObj.getWorldQuaternion(new THREE.Quaternion())).normalize();
  const invParent = _parentWorldQuat.clone().invert();
  return worldAxis.applyQuaternion(invParent).normalize();
}

export function initUe5ProceduralAnimator(model) {
  if (!model) return null;
  if (model.userData?._ue5Animator?.model === model) {
    return model.userData._ue5Animator;
  }

  model.updateMatrixWorld(true);
  const bones = {};
  const boneMap = new Map();
  model.traverse((obj) => {
    if (obj.isBone && obj.name) {
      boneMap.set(obj.name, obj);
      const noDots = obj.name.replace(/\./g, "");
      if (!boneMap.has(noDots)) {
        boneMap.set(noDots, obj);
      }
    }
  });

  const isLegacyMouse = !!(model.userData?.isMouseCharacter && !model.userData?.isNarrrfV2);
  const charRight = isLegacyMouse ? new THREE.Vector3(0, 0, -1) : new THREE.Vector3(1, 0, 0);
  const charUp = new THREE.Vector3(0, 1, 0);
  const charForward = isLegacyMouse ? new THREE.Vector3(1, 0, 0) : new THREE.Vector3(0, 0, 1);

  for (const [key, aliases] of Object.entries(BONE_ALIASES)) {
    let bone = null;
    for (const alias of aliases) {
      const noDotAlias = alias.replace(/\./g, "");
      if (boneMap.has(alias)) {
        bone = boneMap.get(alias);
        break;
      }
      if (boneMap.has(noDotAlias)) {
        bone = boneMap.get(noDotAlias);
        break;
      }
    }
    if (!bone || !bone.parent) continue;
    bones[key] = {
      bone,
      baseQuat: bone.quaternion.clone(),
      basePos: bone.position.clone(),
      axisX: makeAxisInParentSpace(model, bone, charRight),
      axisY: makeAxisInParentSpace(model, bone, charUp),
      axisZ: makeAxisInParentSpace(model, bone, charForward)
    };
  }

  const fingerBones = [];
  boneMap.forEach((bone, name) => {
    if (!bone.parent) return;
    const isUe5Finger = /^(index|middle|ring|pinky)_(01|02|03)_(l|r)$/.test(name);
    const isRigifyFinger = /^DEF-f_(index|middle|ring|pinky)\.(01|02|03)\.(L|R)$/.test(name);
    if (isUe5Finger || isRigifyFinger) {
      fingerBones.push({
        bone,
        baseQuat: bone.quaternion.clone(),
        axisX: makeAxisInParentSpace(model, bone, charRight),
        axisZ: makeAxisInParentSpace(model, bone, charForward),
        isLeft: name.endsWith("_l") || name.endsWith(".L"),
        curlWeight: name.includes("01") ? 0.55 : name.includes("02") ? 0.7 : 0.45
      });
    }
  });

  const state = {
    model,
    bones,
    fingerBones,
    time: 0,
    runBlend: 0,
    deathProgress: 0,
    idleMode: "none",
    lastIdleMode: "stretch",
    idleElapsed: 0,
    idleDuration: 0,
    idleCooldown: 4.5,
    idleActionAmt: 0,
    interactTimer: 0,
    interactDuration: 0.55
  };
  if (!model.userData) model.userData = {};
  model.userData._ue5Animator = state;
  return state;
}

function applyBoneRot(entry, rx = 0, ry = 0, rz = 0, alpha = 1) {
  if (!entry) return;
  _qTotal.copy(entry.baseQuat);
  if (rx !== 0) {
    _qSwing.setFromAxisAngle(entry.axisX, rx);
    _qTotal.premultiply(_qSwing);
  }
  if (ry !== 0) {
    _qRoll.setFromAxisAngle(entry.axisY, ry);
    _qTotal.premultiply(_qRoll);
  }
  if (rz !== 0) {
    _qSwing.setFromAxisAngle(entry.axisZ, rz);
    _qTotal.premultiply(_qSwing);
  }
  if (alpha >= 0.999) {
    entry.bone.quaternion.copy(_qTotal);
  } else {
    entry.bone.quaternion.slerp(_qTotal, alpha);
  }
}

export function resetUe5AnimatorPose(model) {
  const anim = model?.userData?._ue5Animator;
  if (!anim) return;
  anim.deathProgress = 0;
  anim.interactTimer = 0;
  anim.idleMode = "none";
  anim.idleActionAmt = 0;
  anim.runBlend = 0;
  if (anim.bones?.pelvis) {
    anim.bones.pelvis.bone.position.y = anim.bones.pelvis.basePos.y;
  }
}

export function triggerUe5InteractAnimation(model) {
  const anim = model?.userData?._ue5Animator;
  if (!anim) return;
  anim.interactDuration = 0.55;
  anim.interactTimer = 0.55;
  anim.idleMode = "none";
  anim.idleActionAmt = 0;
}

export function updateUe5ProceduralAnimator(model, delta, {
  isMoving = false,
  isSprinting = false,
  isJumping = false,
  isFalling = false,
  isClimbing = false,
  isDead = false,
  isOnPlate = false
} = {}) {
  const anim = initUe5ProceduralAnimator(model);
  if (!anim) return;

  const dt = Math.min(delta || 0.016, 0.05);
  anim.time += dt;
  const t = anim.time;
  const b = anim.bones;
  const smooth = 1 - Math.exp(-16 * dt);
  const airSmooth = 1 - Math.exp(-26 * dt);

  if (isDead) {
    anim.deathProgress = Math.min(1, anim.deathProgress + dt * 1.15);
    const p = anim.deathProgress;
    const ease = p * (2 - p);
    const deathSmooth = 1 - Math.exp(-8 * dt);
    if (b.pelvis) {
      b.pelvis.bone.position.y = b.pelvis.basePos.y - 0.52 * ease;
      applyBoneRot(b.pelvis, -1.45 * ease, 0.15 * ease, 0.12 * ease, deathSmooth);
    }
    applyBoneRot(b.spine_01, -0.25 * ease, 0.1 * ease, 0, deathSmooth);
    applyBoneRot(b.spine_02, -0.15 * ease, 0, 0, deathSmooth);
    applyBoneRot(b.head, 0.35 * ease, 0.45 * ease, 0.25 * ease, deathSmooth);
    applyBoneRot(b.clavicle_l, 0, 0, 0.25 * ease, deathSmooth);
    applyBoneRot(b.clavicle_r, 0, 0, -0.25 * ease, deathSmooth);
    applyBoneRot(b.upperarm_l, -0.35 * ease, 0, 0.55 * ease, deathSmooth);
    applyBoneRot(b.upperarm_r, -0.25 * ease, 0, -0.65 * ease, deathSmooth);
    applyBoneRot(b.lowerarm_l, -0.45 * ease, 0, 0, deathSmooth);
    applyBoneRot(b.lowerarm_r, -0.35 * ease, 0, 0, deathSmooth);
    applyBoneRot(b.thigh_l, -0.35 * ease, 0, -0.15 * ease, deathSmooth);
    applyBoneRot(b.thigh_r, -0.2 * ease, 0, 0.15 * ease, deathSmooth);
    applyBoneRot(b.calf_l, 0.65 * ease, 0, 0, deathSmooth);
    applyBoneRot(b.calf_r, 0.45 * ease, 0, 0, deathSmooth);
    return;
  }
  anim.deathProgress = 0;

  const targetRun = isMoving && !isJumping && !isFalling && !isClimbing ? (isSprinting ? 1.0 : 0.8) : 0;
  anim.runBlend += (targetRun - anim.runBlend) * Math.min(1, dt * 12);
  const r = anim.runBlend;

  // Non-repetitive multi-style idle state machine (watch / lookAround / stretch)
  const idleFactor = 1 - r;
  const plateIdle = isOnPlate && !isMoving && !isJumping && !isFalling && !isClimbing ? idleFactor : 0;
  const isStandingIdle = !isMoving && !isJumping && !isFalling && !isClimbing && !isOnPlate && r < 0.15;
  if (!isStandingIdle) {
    anim.idleMode = "none";
    anim.idleElapsed = 0;
    anim.idleCooldown = 4.0 + Math.random() * 4.0;
    anim.idleActionAmt += (0 - anim.idleActionAmt) * Math.min(1, dt * 14);
  } else if (anim.idleMode === "none") {
    anim.idleCooldown -= dt;
    anim.idleActionAmt += (0 - anim.idleActionAmt) * Math.min(1, dt * 10);
    if (anim.idleCooldown <= 0) {
      const choices = ["watch", "lookAround", "stretch"].filter((m) => m !== anim.lastIdleMode);
      const picked = choices[Math.floor(Math.random() * choices.length)];
      anim.idleMode = picked;
      anim.lastIdleMode = picked;
      anim.idleElapsed = 0;
      anim.idleDuration = picked === "lookAround" ? 3.2 : picked === "watch" ? 2.8 : 2.5;
    }
  } else {
    anim.idleElapsed += dt;
    const u = Math.min(1, anim.idleElapsed / anim.idleDuration);
    const env = Math.sin(u * Math.PI);
    anim.idleActionAmt = env * env * (3 - 2 * env);
    if (anim.idleElapsed >= anim.idleDuration) {
      anim.idleMode = "none";
      anim.idleCooldown = 5.5 + Math.random() * 6.5;
      anim.idleActionAmt = 0;
    }
  }

  // Interaction (E key: levers, chests, glyphs, boss items) smooth envelope
  let interactAmt = 0;
  let interactPull = 0;
  if (anim.interactTimer > 0) {
    anim.interactTimer = Math.max(0, anim.interactTimer - dt);
    const u = 1 - anim.interactTimer / Math.max(0.01, anim.interactDuration); // 0..1
    const env = Math.sin(u * Math.PI);
    interactAmt = env * env * (3 - 2 * env);
    interactPull = Math.sin(Math.min(1, u * 1.4) * Math.PI);
  }

  const watchAmt = anim.idleMode === "watch" && interactAmt < 0.05 && plateIdle < 0.1 ? anim.idleActionAmt * idleFactor : 0;
  const lookAmt = anim.idleMode === "lookAround" && interactAmt < 0.05 && plateIdle < 0.1 ? anim.idleActionAmt * idleFactor : 0;
  const stretchAmt = anim.idleMode === "stretch" && interactAmt < 0.05 && plateIdle < 0.1 ? anim.idleActionAmt * idleFactor : 0;

  // Idle breathing & weight shift
  const idleBreath = Math.sin(t * 2.4) * 0.035;
  const idleSway = Math.sin(t * 1.15) * 0.035 * idleFactor * (1 - plateIdle);

  const platePulse = Math.sin(t * 6.5);
  const plateBounce = Math.abs(Math.sin(t * 6.5));
  const lookScan = Math.sin((anim.idleElapsed / Math.max(0.1, anim.idleDuration)) * Math.PI * 2) * 0.55;
  const headLookY = (Math.sin(t * 0.95) * 0.08 * idleFactor * (1 - anim.idleActionAmt) - 0.36 * watchAmt + lookScan * lookAmt) * (1 - plateIdle) + Math.sin(t * 4.0) * 0.28 * plateIdle;
  const headPitchX = (-0.07 * r + idleBreath * 0.4 + 0.28 * watchAmt - 0.14 * stretchAmt) * (1 - plateIdle) + (-0.08 + platePulse * 0.1) * plateIdle;
  const headTiltZ = (Math.sin(t * 0.75) * 0.04 * idleFactor * (1 - anim.idleActionAmt) + 0.12 * watchAmt - 0.08 * lookScan * lookAmt) * (1 - plateIdle) + Math.sin(t * 4.0) * 0.1 * plateIdle;

  // Gentle natural finger curl around charForward (curls fingers inward toward palm)
  if (anim.fingerBones && anim.fingerBones.length > 0) {
    const curlScale = 0.48 + 0.28 * r;
    for (let i = 0; i < anim.fingerBones.length; i++) {
      const f = anim.fingerBones[i];
      const curl = f.curlWeight * curlScale * (f.isLeft ? -1 : 1);
      _qTotal.copy(f.baseQuat);
      _qSwing.setFromAxisAngle(f.axisZ, curl);
      _qTotal.premultiply(_qSwing);
      f.bone.quaternion.slerp(_qTotal, smooth);
    }
  }

  // Fluid Run / Sprint cycle with overlapping follow-through
  const strideFreq = isSprinting ? 16.0 : 12.0;
  const phase = t * strideFreq;
  const legSwing = Math.sin(phase) * 0.78 * r;
  const armPhase = phase - 0.16;
  const armSwing = Math.sin(armPhase) * 0.85 * r;
  const leftKnee = Math.max(0, Math.sin(phase + 0.65)) * 1.02 * r;
  const rightKnee = Math.max(0, -Math.sin(phase + 0.65)) * 1.02 * r;
  const pelvisBob = (1 - Math.cos(phase * 2)) * 0.042 * r;

  // Closer runner arms (-0.34) with natural relaxed idle (-0.28)
  const armRelax = -0.28 - 0.06 * r;
  const idleArmBreath = Math.sin(t * 2.4) * 0.025 * idleFactor;
  const idleElbowBreath = Math.sin(t * 2.4 - 0.6) * 0.04 * idleFactor;
  const idleKneeSoft = 0.08 * idleFactor;

  if (isClimbing) {
    const climbPhase = t * 16.0;
    const cArm = Math.sin(climbPhase) * 0.65;
    const cLeg = Math.sin(climbPhase) * 0.72;
    const isTPoseRig = !model.userData?.isMouseCharacter && !model.userData?.isNarrrfV2;
    applyBoneRot(b.pelvis, 0.04, Math.sin(climbPhase) * 0.14, Math.sin(climbPhase) * 0.06, airSmooth);
    applyBoneRot(b.spine_01, -0.05, -Math.sin(climbPhase) * 0.1, 0, airSmooth);
    applyBoneRot(b.spine_02, -0.05, -Math.sin(climbPhase) * 0.1, 0, airSmooth);
    applyBoneRot(b.head, -0.45, Math.sin(climbPhase) * 0.1, 0, airSmooth);
    applyBoneRot(b.clavicle_l, -0.15, -0.22 * Math.sin(climbPhase), 0.34 + 0.18 * Math.sin(climbPhase), airSmooth);
    applyBoneRot(b.clavicle_r, -0.15, -0.22 * Math.sin(climbPhase), -0.34 + 0.18 * Math.sin(climbPhase), airSmooth);
    if (isTPoseRig) {
      // baseQuat captured from Idle_Loop (arms down): -rx swings arms high overhead
      applyBoneRot(b.upperarm_l, -2.45 + cArm * 0.75, -0.15, 0.22, airSmooth);
      applyBoneRot(b.upperarm_r, -2.45 - cArm * 0.75, 0.15, -0.22, airSmooth);
      applyBoneRot(b.lowerarm_l, -0.35 - Math.cos(climbPhase) * 0.35, 0, 0, airSmooth);
      applyBoneRot(b.lowerarm_r, -0.35 + Math.cos(climbPhase) * 0.35, 0, 0, airSmooth);
    } else {
      applyBoneRot(b.upperarm_l, -2.85 + cArm, -0.25, -0.18, airSmooth);
      applyBoneRot(b.upperarm_r, -2.85 - cArm, 0.25, 0.18, airSmooth);
      applyBoneRot(b.lowerarm_l, -0.65 - Math.cos(climbPhase) * 0.45, 0, 0, airSmooth);
      applyBoneRot(b.lowerarm_r, -0.65 + Math.cos(climbPhase) * 0.45, 0, 0, airSmooth);
    }
    applyBoneRot(b.hand_l, 0.25, 0, 0, airSmooth);
    applyBoneRot(b.hand_r, 0.25, 0, 0, airSmooth);
    applyBoneRot(b.thigh_l, -1.15 - cLeg, 0, 0, airSmooth);
    applyBoneRot(b.thigh_r, -1.15 + cLeg, 0, 0, airSmooth);
    applyBoneRot(b.calf_l, 1.35 + Math.cos(climbPhase) * 0.55, 0, 0, airSmooth);
    applyBoneRot(b.calf_r, 1.35 - Math.cos(climbPhase) * 0.55, 0, 0, airSmooth);
    applyBoneRot(b.foot_l, -0.35, 0, 0, airSmooth);
    applyBoneRot(b.foot_r, -0.35, 0, 0, airSmooth);
    return;
  }

  if (isJumping) {
    applyBoneRot(b.pelvis, 0.2, 0, 0, airSmooth);
    applyBoneRot(b.spine_01, 0.22, 0, 0, airSmooth);
    applyBoneRot(b.spine_02, 0.1, 0, 0, airSmooth);
    applyBoneRot(b.head, -0.22, 0, 0, airSmooth);
    applyBoneRot(b.clavicle_l, 0, 0, 0.28, airSmooth);
    applyBoneRot(b.clavicle_r, 0, 0, -0.28, airSmooth);
    applyBoneRot(b.upperarm_l, -2.25, 0, 0.2, airSmooth);
    applyBoneRot(b.upperarm_r, -2.25, 0, -0.2, airSmooth);
    applyBoneRot(b.lowerarm_l, -0.85, 0, 0, airSmooth);
    applyBoneRot(b.lowerarm_r, -0.85, 0, 0, airSmooth);
    applyBoneRot(b.hand_l, 0.15, 0, 0, airSmooth);
    applyBoneRot(b.hand_r, 0.15, 0, 0, airSmooth);
    applyBoneRot(b.thigh_l, -1.25, 0, 0, airSmooth);
    applyBoneRot(b.thigh_r, -0.65, 0, 0, airSmooth);
    applyBoneRot(b.calf_l, 1.65, 0, 0, airSmooth);
    applyBoneRot(b.calf_r, 1.15, 0, 0, airSmooth);
    applyBoneRot(b.foot_l, 0.4, 0, 0, airSmooth);
    applyBoneRot(b.foot_r, 0.4, 0, 0, airSmooth);
    return;
  }

  if (isFalling) {
    const airSwing = Math.sin(t * 9.5);
    applyBoneRot(b.pelvis, 0.1, airSwing * 0.06, 0, airSmooth);
    applyBoneRot(b.spine_01, 0.14, -airSwing * 0.05, 0, airSmooth);
    applyBoneRot(b.spine_02, 0.08, 0, 0, airSmooth);
    applyBoneRot(b.head, 0.18, 0, 0, airSmooth);
    applyBoneRot(b.clavicle_l, 0, 0, 0.24 + airSwing * 0.08, airSmooth);
    applyBoneRot(b.clavicle_r, 0, 0, -0.24 + airSwing * 0.08, airSmooth);
    applyBoneRot(b.upperarm_l, -0.55 + airSwing * 0.18, 0, 0.55, airSmooth);
    applyBoneRot(b.upperarm_r, -0.55 - airSwing * 0.18, 0, -0.55, airSmooth);
    applyBoneRot(b.lowerarm_l, -0.65, 0, 0, airSmooth);
    applyBoneRot(b.lowerarm_r, -0.65, 0, 0, airSmooth);
    applyBoneRot(b.hand_l, -0.1, 0, 0, airSmooth);
    applyBoneRot(b.hand_r, -0.1, 0, 0, airSmooth);
    applyBoneRot(b.thigh_l, -0.38 + airSwing * 0.18, 0, 0, airSmooth);
    applyBoneRot(b.thigh_r, -0.22 - airSwing * 0.18, 0, 0, airSmooth);
    applyBoneRot(b.calf_l, 0.68 - airSwing * 0.15, 0, 0, airSmooth);
    applyBoneRot(b.calf_r, 0.52 + airSwing * 0.15, 0, 0, airSmooth);
    applyBoneRot(b.foot_l, 0.25, 0, 0, airSmooth);
    applyBoneRot(b.foot_r, 0.25, 0, 0, airSmooth);
    return;
  }

  // Blend Idle <-> Run/Sprint with smooth slerp
  if (b.pelvis) {
    const targetY = b.pelvis.basePos.y + pelvisBob + plateBounce * 0.055 * plateIdle;
    b.pelvis.bone.position.y += (targetY - b.pelvis.bone.position.y) * smooth;
    applyBoneRot(b.pelvis, 0.08 * r + 0.08 * plateIdle, Math.sin(phase) * 0.08 * r + idleSway + Math.sin(t * 5.0) * 0.12 * plateIdle, Math.sin(phase) * 0.035 * r + platePulse * 0.05 * plateIdle, smooth);
  }
  const interBlend = interactAmt > 0.02 ? airSmooth : smooth;
  applyBoneRot(b.spine_01, 0.16 * r + idleBreath * 0.5 - 0.08 * stretchAmt + 0.22 * interactAmt + (0.14 + plateBounce * 0.06) * plateIdle, -Math.sin(phase) * 0.06 * r - 0.06 * watchAmt + 0.08 * lookScan * lookAmt - 0.18 * interactAmt + Math.sin(t * 5.0) * 0.16 * plateIdle, 0, interBlend);
  applyBoneRot(b.spine_02, idleBreath - 0.06 * stretchAmt + 0.12 * interactAmt + 0.08 * plateIdle, -Math.sin(armPhase) * 0.08 * r - idleSway * 0.5 - 0.06 * watchAmt + 0.1 * lookScan * lookAmt - 0.14 * interactAmt + Math.sin(t * 5.0) * 0.12 * plateIdle, 0, interBlend);
  applyBoneRot(b.head, headPitchX + 0.12 * interactAmt, headLookY * (1 - interactAmt), headTiltZ * (1 - interactAmt), interBlend);

  // Shoulders (clavicles)
  const shoulderBreath = Math.sin(t * 2.4) * 0.045 * idleFactor;
  const shoulderRunYaw = -Math.sin(armPhase) * 0.16 * r;
  applyBoneRot(b.clavicle_l, -0.08 * watchAmt - 0.1 * stretchAmt - 0.08 * plateIdle, shoulderRunYaw - 0.08 * watchAmt + 0.1 * interactAmt, -0.05 + shoulderBreath + 0.16 * watchAmt + 0.18 * stretchAmt + (0.14 + platePulse * 0.14) * plateIdle, interBlend);
  applyBoneRot(b.clavicle_r, 0.04 * watchAmt - 0.1 * stretchAmt - 0.12 * interactAmt - 0.08 * plateIdle, shoulderRunYaw + 0.05 * watchAmt - 0.25 * interactAmt, 0.05 - shoulderBreath - 0.08 * lookAmt - 0.18 * stretchAmt + 0.14 * interactAmt + (-0.14 + platePulse * 0.14) * plateIdle, interBlend);

  // Left arm: relaxed idle -> watch/look/stretch OR lively plate pump OR counter-balance on E interact
  const lArmX = ((-armSwing + (-0.04 + idleSway * 1.1) * idleFactor * (1 - anim.idleActionAmt) - 0.65 * watchAmt + 0.15 * lookAmt - 0.35 * stretchAmt) * (1 - plateIdle) + (-0.65 + platePulse * 0.35) * plateIdle) * (1 - interactAmt) + 0.25 * interactAmt;
  const lArmY = ((-0.15 * idleFactor * (1 - anim.idleActionAmt) - 0.55 * watchAmt + 0.35 * lookAmt) * (1 - plateIdle) - 0.22 * plateIdle) * (1 - interactAmt);
  const lArmZ = (armRelax + idleArmBreath - 0.08 * watchAmt + 0.18 * lookAmt - 0.2 * stretchAmt) * (1 - plateIdle) + (-0.12 + platePulse * 0.12) * plateIdle;
  const lForeX = ((-0.26 * idleFactor * (1 - anim.idleActionAmt) - 1.35 * watchAmt - 0.95 * lookAmt - 0.18 * stretchAmt - 0.78 * r - Math.max(0, armSwing) * 0.32 + idleElbowBreath) * (1 - plateIdle) + (-1.05 - Math.cos(t * 6.5) * 0.35) * plateIdle) * (1 - interactAmt) - 0.45 * interactAmt;
  const lForeY = ((-0.18 * idleFactor * (1 - anim.idleActionAmt) - 0.35 * watchAmt + 0.55 * lookAmt) * (1 - plateIdle) - 0.3 * plateIdle) * (1 - interactAmt);

  // Right arm: relaxed idle -> hip OR stretch OR lively plate pump OR reach & pull on E interact
  const rArmX = ((armSwing + (-0.02 - idleSway * 1.1) * idleFactor * (1 - anim.idleActionAmt) + 0.18 * (watchAmt + lookAmt) - 0.35 * stretchAmt) * (1 - plateIdle) + (-0.65 - platePulse * 0.35) * plateIdle) * (1 - interactAmt) + (-1.28 + 0.35 * interactPull) * interactAmt;
  const rArmY = ((0.15 * idleFactor * (1 - anim.idleActionAmt) - 0.35 * (watchAmt + lookAmt)) * (1 - plateIdle) + 0.22 * plateIdle) * (1 - interactAmt) + 0.22 * interactAmt;
  const rArmZ = ((-armRelax - idleArmBreath - 0.18 * (watchAmt + lookAmt) + 0.2 * stretchAmt) * (1 - plateIdle) + (0.12 + platePulse * 0.12) * plateIdle) * (1 - interactAmt) + 0.12 * interactAmt;
  const rForeX = ((-0.24 * idleFactor * (1 - anim.idleActionAmt) - 0.95 * (watchAmt + lookAmt) - 0.18 * stretchAmt - 0.78 * r - Math.max(0, -armSwing) * 0.32 + idleElbowBreath) * (1 - plateIdle) + (-1.05 + Math.cos(t * 6.5) * 0.35) * plateIdle) * (1 - interactAmt) + (-0.42 - 0.55 * interactPull) * interactAmt;
  const rForeY = ((0.18 * idleFactor * (1 - anim.idleActionAmt) - 0.55 * (watchAmt + lookAmt)) * (1 - plateIdle) + 0.3 * plateIdle) * (1 - interactAmt) + 0.25 * interactAmt;

  applyBoneRot(b.upperarm_l, lArmX, lArmY, lArmZ, interBlend);
  applyBoneRot(b.upperarm_r, rArmX, rArmY, rArmZ, interBlend);
  applyBoneRot(b.lowerarm_l, lForeX, lForeY, 0.04 * idleFactor, interBlend);
  applyBoneRot(b.lowerarm_r, rForeX, rForeY, -0.04 * idleFactor, interBlend);
  applyBoneRot(b.hand_l, -Math.sin(armPhase - 0.3) * 0.14 * r + 0.1 * watchAmt + platePulse * 0.2 * plateIdle, -0.1 * idleFactor * (1 - anim.idleActionAmt), -0.08 * idleFactor, interBlend);
  applyBoneRot(b.hand_r, (Math.sin(armPhase - 0.3) * 0.14 * r) * (1 - interactAmt) + 0.2 * interactAmt - platePulse * 0.2 * plateIdle, 0.1 * idleFactor * (1 - anim.idleActionAmt) * (1 - interactAmt), 0.08 * idleFactor, interBlend);

  applyBoneRot(b.thigh_l, legSwing - idleKneeSoft * 0.9 * (1 - plateIdle) + (-0.18 + platePulse * 0.14) * plateIdle, 0, -0.03 * idleFactor, smooth);
  applyBoneRot(b.thigh_r, -legSwing + idleKneeSoft * 0.3 * (1 - plateIdle) + (-0.18 - platePulse * 0.14) * plateIdle, 0, 0.03 * idleFactor, smooth);
  applyBoneRot(b.calf_l, leftKnee + idleKneeSoft * 1.2 * (1 - plateIdle) + (0.36 - platePulse * 0.18) * plateIdle, 0, 0, smooth);
  applyBoneRot(b.calf_r, rightKnee + idleKneeSoft * 0.8 * (1 - plateIdle) + (0.36 + platePulse * 0.18) * plateIdle, 0, 0, smooth);
  applyBoneRot(b.foot_l, -Math.sin(phase - 0.4) * 0.25 * r, 0, 0, smooth);
  applyBoneRot(b.foot_r, Math.sin(phase - 0.4) * 0.25 * r, 0, 0, smooth);
}
