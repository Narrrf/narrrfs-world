'use strict';
// Pure browser-function fixtures: no fetch, wallet, Discord or database access.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const read=file=>fs.readFileSync(path.join(__dirname,'public',file),'utf8');
function extract(source,name){
  const match=source.match(new RegExp('^([ \\t]*)(?:async )?function '+name+'\\([^]*?^\\1\\}','m'));
  assert(match,'Missing function '+name);return match[0];
}
(async()=>{
  const lab=read('lab.html'),profile=read('profile.html');
  const notices=[],warnings=[],navigation=[];
  let accept=false,rejectNotice=false;
  const state={upgradeRows:[{token_id:'claimed-mouse',current_level:4},{token_id:'other-mouse',current_level:30}]};
  const fitness={click:()=>navigation.push('fitness')};
  const matrix={classList:{remove:value=>navigation.push(value)},scrollIntoView:()=>navigation.push('matrix')};
  const ctx={state,Number,String,Array,
    showLabConfirmModal:async options=>{notices.push(options);if(rejectNotice)throw Error('fixture modal failure');return accept;},
    logLab:(text,level)=>warnings.push({text,level}),
    document:{querySelector:()=>fitness,getElementById:()=>matrix}};
  vm.createContext(ctx);
  vm.runInContext(extract(lab,'getTokenHighestTraitLevel')+'\n'+extract(lab,'maybeShowLevel5AbilityUnlockModal'),ctx);
  await ctx.maybeShowLevel5AbilityUnlockModal('claimed-mouse',4);
  assert.equal(notices.length,0,'other mouse levels cannot trigger notice');
  state.upgradeRows[0].current_level=5;
  await ctx.maybeShowLevel5AbilityUnlockModal('claimed-mouse',4);
  assert.equal(notices.length,1);assert.equal(navigation.length,0,'cancel leaves current view');
  state.upgradeRows[0].current_level=6;
  await ctx.maybeShowLevel5AbilityUnlockModal('claimed-mouse',5);
  assert.equal(notices.length,1,'already unlocked mouse does not repeat notice');
  state.upgradeRows[0].current_level=5;accept=true;
  await ctx.maybeShowLevel5AbilityUnlockModal('claimed-mouse',4);
  assert.deepEqual(navigation,['fitness','hidden','matrix']);
  rejectNotice=true;
  await assert.doesNotReject(()=>ctx.maybeShowLevel5AbilityUnlockModal('claimed-mouse',4));
  assert.equal(warnings.at(-1).level,'warn','notice failure stays a warning after saved claim');
  state.upgradeRows[0].current_level=Infinity;
  assert.equal(ctx.getTokenHighestTraitLevel('claimed-mouse'),1,'invalid level cannot unlock a lane');
  const reasonCtx={};vm.createContext(reasonCtx);
  vm.runInContext(extract(profile,'formatRecentAdjustmentReason'),reasonCtx);
  assert.equal(reasonCtx.formatRecentAdjustmentReason({reason:'christmas_advent_2026|policy|fixture'}),'🎄 Christmas Advent 2026 Reward');
  assert(reasonCtx.formatRecentAdjustmentReason({reason:'x'.repeat(100)}).length<=72);
  assert.equal(reasonCtx.formatRecentAdjustmentReason({reason:'Short reason'}),'Short reason');
  assert.match(reasonCtx.formatRecentAdjustmentReason({admin_id:'system-spoinc-bridge',reason:'confirmed: 20 SPOINC'}),/20 SPOINC settled/);
  const actions=[];let titleExists=true;
  const target={classList:{remove:()=>actions.push('visible')},scrollIntoView:()=>actions.push('scroll')};
  const navCtx={console,setTimeout:fn=>fn(),window:{activateProfileHubTab:tab=>actions.push(tab)},
    document:{getElementById:id=>id==='holder-verification'?target:id==='profile-reward-chamber-title-anchor'&&titleExists?target:null,querySelector:()=>null}};
  vm.createContext(navCtx);vm.runInContext(extract(profile,'scrollToHolderVerification')+'\n'+extract(profile,'scrollToChestSection'),navCtx);
  navCtx.scrollToHolderVerification({preventDefault:()=>actions.push('prevent')});
  assert.deepEqual(actions,['prevent','nfts','visible','scroll'],'open tab before scrolling to verification');
  actions.length=0;navCtx.scrollToChestSection();assert.deepEqual(actions,['scroll'],'Reward Chamber title is scroll target');
  titleExists=false;assert.doesNotThrow(()=>navCtx.scrollToChestSection());
  console.log('PASS: Fitness threshold/cancel/navigation/failure isolation, transaction reason formatting and Profile Quick Access navigation; no network or writes.');
})().catch(error=>{console.error(error);process.exitCode=1;});
