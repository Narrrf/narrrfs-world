const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const html = fs.readFileSync(path.join(__dirname, 'public/stake-lab.html'), 'utf8');
const helpers = html.slice(html.indexOf('function showGenesisFreezerTierLimitModal('), html.indexOf('function getSelectedGenesisFreezerAvailableMice('));
const production = html.slice(html.indexOf('async function freezeSelectedGenesisMiceWithWalletMemo('), html.indexOf('async function unfreezeGenesisMouseFreezerWithWalletMemo('));
const local = html.slice(html.indexOf('async function freezeSelectedGenesisMiceLocal('), html.indexOf('function bindGenesisFreezerViewControls('));
let notices = [], walletCalls = 0, renders = 0;
const sandbox = {
  Number, String, Set, Array, console,
  genesisMouseFreezerPreview: {tier:{label:'Genesis Collector'},slots:{total:4,used:4,available:0},available_nfts:[{token_id:'first',first_1k_eligible:true},{token_id:'post',first_1k_eligible:false}]},
  selectedGenesisFreezerTokenKeys:new Set(), genesisFreezerAvailableSearch:'',
  getGenesisFreezerNftKey:nft=>nft.token_id,
  showGenesisFreezerConfirmModal:(...args)=>{notices.push(args);return Promise.resolve(true);},
  showRoadTo2kFreezerBlockedModal:()=>notices.push(['cohort']),
  rerenderGenesisMouseFreezerPreviewSafely:()=>renders++,
  getSelectedGenesisFreezerAvailableMice:()=>[{token_id:'first'}],
  document:{getElementById:()=>null},
  connectGenesisFreezerWallet:()=>{walletCalls++;throw new Error('must not connect');}
};
vm.createContext(sandbox);
vm.runInContext(helpers + production + local,sandbox);
function run(expression) { return vm.runInContext(expression,sandbox); }
(async()=>{
  run("toggleGenesisFreezerAvailableMouse('first')");
  assert.equal(sandbox.selectedGenesisFreezerTokenKeys.size,0);
  assert.match(notices.at(-1)[1],/Genesis Collector/); assert.match(notices.at(-1)[1],/4 Freezer slot/); assert.equal(notices.at(-1)[3].hideCancel,true);
  run('selectAllVisibleGenesisFreezerAvailableMice()'); assert.equal(sandbox.selectedGenesisFreezerTokenKeys.size,0);
  await run('freezeSelectedGenesisMiceWithWalletMemo()'); await run('freezeSelectedGenesisMiceLocal()'); assert.equal(walletCalls,0);
  sandbox.selectedGenesisFreezerTokenKeys.add('first'); run("toggleGenesisFreezerAvailableMouse('first')"); assert.equal(sandbox.selectedGenesisFreezerTokenKeys.size,0); assert.equal(renders,1);
  sandbox.genesisMouseFreezerPreview.slots={total:0,used:0,available:0};run('showGenesisFreezerTierLimitModal()');assert.match(notices.at(-1)[1],/Verify your Genesis NFTs first/);
  sandbox.genesisMouseFreezerPreview.slots={total:4,used:3,available:1}; run("toggleGenesisFreezerAvailableMouse('first')"); assert.equal(sandbox.selectedGenesisFreezerTokenKeys.size,1);
  run("toggleGenesisFreezerAvailableMouse('post')");assert.equal(notices.at(-1)[0],'cohort');
  assert.equal(run("showGenesisFreezerCapacityError({message:'All Genesis Mouse Freezer slots are already used.',freezerSlots:{total:3,used:3}})"),true);assert.match(notices.at(-1)[1],/3 Freezer slot/);
  assert.equal(run("showGenesisFreezerCapacityError({message:'Wallet rejected request'})"),false);
  const control=html.slice(html.indexOf('id="genesis-freezer-freeze-selected-btn"',html.indexOf('function renderGenesisMouseFreezerPreview')),html.indexOf('</button>',html.indexOf('id="genesis-freezer-freeze-selected-btn"',html.indexOf('function renderGenesisMouseFreezerPreview'))));
  assert.match(control,/availableSlots <= 0 \|\|/);assert.match(control,/View Freezer limit/);
  console.log('PASS Freezer tier popup: full/zero slots, selection, deselection, local/production guards, cohort separation and server capacity errors.');
})().catch(error=>{console.error(error);process.exit(1);});
