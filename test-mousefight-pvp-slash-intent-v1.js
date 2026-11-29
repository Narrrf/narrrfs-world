// Exercise the actual local slash handlers with isolated Discord/API doubles.
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
if (!fs.existsSync('./discord/commands/mousefight.js')) {
  console.log('SKIP slash routing test: local Discord source is not tracked in this checkout');
  process.exit(0);
}
const source = fs.readFileSync('./discord/commands/mousefight.js', 'utf8').replace(/\r\n/g, '\n');
function extract(name) {
  const start = source.indexOf(`async function ${name}(`);
  const end = source.indexOf('\n}\n', start);
  assert(start >= 0 && end > start, `missing handler ${name}`);
  return source.slice(start, end + 2);
}
function extractSync(name) {
  const start=source.indexOf(`function ${name}(`), end=source.indexOf('\n}\n',start);
  assert(start>=0 && end>start, `missing function ${name}`);
  return source.slice(start,end+2);
}
const calls = [];
const fights = new Map();
const context = {
  activeMouseFights: fights, MOUSEFIGHT_STATUS: {WAITING:'waiting', CANCELLED:'cancelled'},
  MOUSEFIGHT_MODE: {PVP:'pvp_challenge'}, MOD_ROLE_ID:'mod', console,
  cleanMouseFightText: value => value,
  isMouseFightAutomaticLeagueManualActionBlocked: () => false,
  buildMouseFightAutomaticLeagueManualActionBlockedText: () => 'blocked',
  safeMouseFightReply: async () => {}, formatMouseFightNumber: String,
  cancelMouseFightPvpEconomy: async request => { calls.push(request); return {refund_total:0}; },
  cancelMouseFightEventEconomy: async () => { throw new Error('unexpected event'); },
  persistMouseFight: async () => { throw new Error('unexpected persistence'); },
  activeMouseFightLobbyActions: new Set(),
  disableMouseFightWaitingLobbyButtons: async () => {},
  restoreMouseFightWaitingLobbyButtons: async () => {},
  updateMouseFightCancelledChallengeMessage: async () => {},
  buildRestoredWaitingMouseFight: row => ({fightId:row.fight_id,mode:row.mode}),
  refreshRestoredMouseFightMessage: async () => ({state:'message_missing',channel:{}}),
  repostMissingRestoredMouseFightMessage: async () => false,
};
vm.createContext(context);
const buttonStart=source.indexOf("    if (\n        action === 'decline' ||\n        action === 'cancel'\n    ) {");
const buttonEnd=source.indexOf("\nif (action === 'start')",buttonStart);
assert(buttonStart>=0 && buttonEnd>buttonStart,'missing button branch');
const button=source.slice(buttonStart,buttonEnd);
vm.runInContext(extract('handleMouseFightDecline') + '\n' + extract('handleMouseFightCancel') +
  '\n'+extractSync('parseRestoredMouseFightPlayer')+'\n'+extract('restoreWaitingMouseFights')+
  '\nasync function buttonBranch(interaction, action, fightId) {\n'+button+'\n}', context);
function interaction(user, moderator=false) {
  const replies=[];
  return { user:{id:user}, member:{roles:{cache:{has:()=>moderator}}},
    options:{getString:()=> 'fixture'}, deferReply:async()=>{}, editReply:async value=>replies.push(value),
    reply:async value=>replies.push(value.content), replies };
}
(async () => {
  for (const [handler, intent] of [['handleMouseFightDecline','decline'],['handleMouseFightCancel','cancel']]) {
    fights.clear(); calls.length=0;
    const request=interaction('creator'); await context[handler](request, async()=>{});
    assert.equal(calls.length,1); assert.equal(calls[0].cancelIntent,intent);
    assert.equal(calls[0].fight.fightId,'fixture');
    fights.set('fixture',{fightId:'fixture',mode:'pvp_challenge',status:'active'});
    calls.length=0; const active=interaction('creator'); await context[handler](active,async()=>{});
    assert.equal(calls.length,0, 'active runtime fight must not use missing-runtime fallback');
  }
  fights.set('fixture',{fightId:'fixture',mode:'pvp_challenge',status:'waiting',createdByUserId:'creator',challengedUserId:'opponent'});
  calls.length=0; const rejected=interaction('opponent');
  await context.handleMouseFightCancel(rejected,async()=>{});
  assert.equal(calls.length,0); assert(rejected.replies[0].includes('cannot cancel'));
  calls.length=0; const owner=interaction('creator');
  await context.handleMouseFightCancel(owner,async()=>{});
  assert.equal(calls.length,1); assert.equal(calls[0].cancelIntent,'cancel');
  assert.equal(fights.has('fixture'),false);
  for (const [action,user,moderator,allowed] of [['decline','opponent',false,true],['decline','creator',false,false],
    ['decline','moderator',true,false],['cancel','creator',false,true],['cancel','opponent',false,false],['cancel','moderator',true,true]]) {
    fights.set('fixture',{fightId:'fixture',mode:'pvp_challenge',status:'waiting',createdByUserId:'creator',challengedUserId:'opponent'});
    calls.length=0; const req=interaction(user,moderator); await context.buttonBranch(req,action,'fixture');
    assert.equal(calls.length,allowed?1:0,`${action} ${user}`);
    if (allowed) { assert.equal(calls[0].cancelIntent,action); assert.equal(fights.has('fixture'),false); }
    else assert.equal(fights.has('fixture'),true);
    assert.equal(context.activeMouseFightLobbyActions.size,0);
  }
  fights.set('fixture',{fightId:'fixture',mode:'pvp_challenge',status:'waiting',createdByUserId:'creator',challengedUserId:'opponent'});
  const cancelAuthority=context.cancelMouseFightPvpEconomy; let restored=0;
  context.cancelMouseFightPvpEconomy=async()=>{throw new Error('backend unavailable')};
  context.restoreMouseFightWaitingLobbyButtons=async()=>{restored++};
  const failed=interaction('creator'); await context.buttonBranch(failed,'cancel','fixture');
  assert.equal(fights.get('fixture').status,'waiting'); assert.equal(restored,1);
  assert.equal(context.activeMouseFightLobbyActions.size,0); assert(failed.replies[0].includes('failed'));
  context.cancelMouseFightPvpEconomy=cancelAuthority;
  for (const snapshot of ['{bad', JSON.stringify({id:'creator',mouseProfile:{tokenId:'other'}}),
                           JSON.stringify({id:'creator',mouseProfile:{tokenId:'token'}})]) {
    fights.clear(); let queries=0;
    const query=async sql=>{
      assert(/^\s*SELECT\b/i.test(sql),'restore attempted a write'); queries++;
      return sql.includes('FROM tbl_mousefights') ? [{fight_id:'fixture',mode:'pvp_challenge'}] :
        [{fight_id:'fixture',user_id:'creator',token_id:'token',snapshot_json:snapshot}];
    };
    const restored=await context.restoreWaitingMouseFights(query,{});
    assert.equal(restored.skipped,1); assert.equal(restored.restored,0);
    assert.equal(fights.size,0); assert.equal(queries,2);
    calls.length=0; await context.handleMouseFightCancel(interaction('creator'),query);
    assert.equal(calls.length,1); assert.equal(calls[0].cancelIntent,'cancel');
  }
  console.log('PASS: slash and button intent, restoration failures and fallback with doubles');
})().catch(error=>{console.error(error);process.exitCode=1;});
