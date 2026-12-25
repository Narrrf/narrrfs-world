const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const html = fs.readFileSync(path.join(__dirname, 'public/stake-lab.html'), 'utf8');
let scripts = 0;
for (const match of html.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/gi)) {
  if (/\bsrc\s*=|application\/(?:ld\+)?json/i.test(match[1])) continue;
  new vm.Script(match[2], {filename: `stake-lab-inline-${++scripts}`});
}
const single = html.slice(html.indexOf('async function claimGenesisMouseFreezerReward('), html.indexOf('function bindGenesisFreezerClaimButtons('));
const all = html.slice(html.indexOf('async function claimAllGenesisMouseFreezerRewards('), html.indexOf('async function unfreezeGenesisMouseFreezerLocal('));
async function exercise(source, results, expression) {
  let refreshed = 0;
  const notices = [];
  const button = {textContent:'Claim', disabled:false};
  const sandbox = {Number, String, console:{error(){}}, API_BASE_URL:'', getUserId:()=> 'fixture', document:{querySelector:()=>button,getElementById:()=>button}, fetch:async()=>({json:async()=>results.shift()}), loadGenesisMouseFreezerPreview:async()=>{refreshed++;}, loadStakingStats:async()=>{}, loadStakes:async()=>{}, showGenesisFreezerToast:(...args)=>notices.push(args), genesisMouseFreezerPreview:{frozen_nfts:[{stake_id:1,claim_preview:{full_days:1}},{stake_id:2,claim_preview:{full_days:1}}]}};
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);
  await vm.runInContext(expression, sandbox);
  return {refreshed,notices,button};
}
(async()=>{
  let result = await exercise(single,[{success:false,code:'freezer_owner_changed',stake_closed:true,error:'Unpaid rewards forfeited.'}],'claimGenesisMouseFreezerReward(1)');
  assert.equal(result.refreshed,1); assert.equal(result.notices[0][1],'Freezer entry closed'); assert.equal(result.button.disabled,false);
  result = await exercise(single,[{success:false,code:'ownership_unknown',error:'Try later; unchanged.'}],'claimGenesisMouseFreezerReward(1)');
  assert.equal(result.notices[0][2],'Try later; unchanged.');
  result = await exercise(all,[{success:false,code:'freezer_owner_changed',stake_closed:true},{success:true,data:{final_reward_amount:250}}],'claimAllGenesisMouseFreezerRewards()');
  assert.equal(result.refreshed,1); assert.match(result.notices[0][2],/250/); assert.match(result.notices[0][2],/forfeited/); assert.doesNotMatch(result.notices[0][2],/can be retried/);
  console.log(`PASS Freezer claim UI behavior and ${scripts} inline-script syntax checks.`);
})().catch(error=>{console.error(error);process.exit(1);});
