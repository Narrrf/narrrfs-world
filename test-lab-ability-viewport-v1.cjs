'use strict';
// Presentation-only test: a synthetic DOM and mocked responses; no API or database writes.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, 'public/lab.html'), 'utf8').replace(/\r\n/g, '\n');
function extract(start, end) {
  const a=source.indexOf(start), b=source.indexOf(end,a);
  assert(a>=0 && b>a, `missing ${start}`);
  return source.slice(a,b);
}
const helper=extract('function preserveVisibleAbilitySwitcher(render) {','\nfunction selectNftByTokenId(');
const upgrade=extract('async function startGenesisAbilityUpgrade(tokenId, category, abilityKey) {','\nfunction formatAbilityDuration(');
const select=extract('function selectNftByTokenId(tokenId, options = {}) {','\n/**\n * Safely resolve one NFT token id');
const switchMouse=extract('function switchAbilityMatrixMouse(direction) {','\n/**\n * Jump directly to one Genesis mouse');
async function scenario(rejected) {
  let layout=1100, scrollY=900, finishFetch;
  const cards={offsetHeight:180,style:{},isConnected:true,getBoundingClientRect:()=>({top:layout-180-scrollY,bottom:layout-scrollY})};
  const anchor={isConnected:true,getBoundingClientRect:()=>({top:layout-scrollY,bottom:layout+100-scrollY})};
  const window={innerHeight:800,get scrollY(){return scrollY},scrollBy(arg,y){scrollY+=typeof arg==='number'?y:arg.top},scrollTo(x,y){scrollY=y}};
  const context={window,console:{error(){},warn(){}},document:{querySelector:s=>s.includes('switcher-pro')?anchor:cards,getElementById:()=>cards},
    genesisAbilityState:{loading:false,data:{}},state:{selectedNft:{}},logLab(){},
    renderGenesisAbilityMatrix(){layout+=50},renderSelectedNftPanel(){layout+=70},
    showLabMessageModal:async()=>true,startGenesisAbilityPollingIfNeeded(){},
    fetch:()=>new Promise(resolve=>{finishFetch=()=>resolve({ok:!rejected,status:rejected?500:200,text:async()=>JSON.stringify(rejected?{success:false,error:'test rejection'}:{success:true})})})};
  vm.createContext(context);
  vm.runInContext(helper+'\n'+upgrade+'\nthis.start=startGenesisAbilityUpgrade;this.preserve=preserveVisibleAbilitySwitcher;',context);
  context.loadGenesisAbilityMatrix=async()=>context.preserve(()=>context.renderGenesisAbilityMatrix());
  const pending=context.start('synthetic','Fitness','HP');
  window.scrollBy(0,100);const afterUser=anchor.getBoundingClientRect().top;
  finishFetch();const result=await pending;
  assert.equal(result,!rejected);assert.equal(anchor.getBoundingClientRect().top,afterUser,'do not undo user scrolling after refresh');
  assert.equal(context.genesisAbilityState.loading,false);
  const mice=[{token_id:'synthetic'},{token_id:'next'}];
  Object.assign(context, {getSelectedGenesisMouseNavigationState:()=>({verified:mice,total:2,currentIndex:0}),
    getVerifiedGenesisNfts:()=>mice,getSafeTokenId:n=>n?.token_id||'',isValidGenesisNft:()=>true,
    getSafeNftName:n=>n.token_id,saveSelectedTokenId(){},syncAbilityMouseSwitcherSelection(){},
    renderNftGrid(){layout+=20},renderSelectedTraitSummary(){layout+=10},renderTraitGrid(){layout+=10},
    renderLabBoosterPanel(){layout+=10},renderActiveResearchQueue(){layout+=10}});
  window.setTimeout=()=>0;
  vm.runInContext(select+'\n'+switchMouse+'\nthis.switchMouse=switchAbilityMatrixMouse;',context);
  const beforeSwitch=anchor.getBoundingClientRect().top;context.switchMouse('next');
  assert.equal(context.state.selectedNft.token_id,'next');
  assert.equal(anchor.getBoundingClientRect().top,beforeSwitch,'switch after upgrade preserves position');
}
(async()=>{await scenario(false);await scenario(true);console.log('PASS ability viewport after upgrade, rejection, intentional scrolling and next mouse switch');})().catch(e=>{console.error(e);process.exitCode=1});
