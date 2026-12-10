'use strict';
// Test the real browser write wrapper with fake requests; no HTTP or game actions.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const script=fs.readFileSync('public/js/mouse-missions.js','utf8');
const start=script.indexOf('  async function write(payload) {'),end=script.indexOf('\n  function renderDailyMystery()',start);
assert.ok(start>=0&&end>start);
async function scenario(replies){
  const calls=[],button={disabled:false,isConnected:true},state={busy:false,token:'old-token'};
  let loads=0,closed=0,keyCount=0;const messages=[];
  const context={state,document:{querySelectorAll:()=>[button]},key:()=>`fixture-id-${++keyCount}`,
    load:async()=>{loads++;},closeModal:()=>{closed++;},status:message=>messages.push(message),
    request:async options=>{calls.push(options);const reply=replies.shift();if(reply instanceof Error)throw reply;return reply;}};
  vm.runInNewContext(script.slice(start,end),context);
  const result=await context.write({action:'depart',tokens:['synthetic-mouse']});
  assert.equal(state.busy,false);assert.equal(button.disabled,false);assert.equal(keyCount,1);
  return {calls,loads,closed,messages,result};
}
(async()=>{
  let row=await scenario([Error('csrf_rejected'),{csrf_token:'fresh-token'},{success:true}]);
  assert.equal(row.calls.length,3);assert.equal(row.calls[1],undefined);
  assert.equal(row.calls[0].headers['X-CSRF-Token'],'old-token');assert.equal(row.calls[2].headers['X-CSRF-Token'],'fresh-token');
  assert.equal(JSON.parse(row.calls[0].body).idempotency_key,JSON.parse(row.calls[2].body).idempotency_key);
  assert.equal(row.loads,1);assert.equal(row.closed,1);assert.equal(row.result.success,true);
  row=await scenario([Error('network_failure')]);assert.equal(row.calls.length,1);assert.equal(row.result,null);assert.equal(row.messages[0],'network failure');
  row=await scenario([Error('csrf_rejected'),{csrf_token:'fresh-token'},Error('csrf_rejected')]);
  assert.equal(row.calls.length,3);assert.equal(row.result,null);assert.equal(row.closed,0);
  console.log('PASS mission CSRF retry: one refresh, same idempotency key, no network-error retry, bounded repeat rejection and control restoration.');
})().catch(error=>{console.error(error);process.exitCode=1;});
