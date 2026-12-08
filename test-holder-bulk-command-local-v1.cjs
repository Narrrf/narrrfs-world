'use strict';
// Disposable mocks only; never connects to Discord or starts a provider scan.
const assert=require('node:assert/strict');
const child=require('node:child_process');let calls=0;
child.execFile=(bin,args,options,callback)=>{calls++;assert.equal(options.windowsHide,true);const result=args[0].includes('holder-bulk-dryrun.php')?{success:true,report:'fixture.jsonl'}:{success:true,report:'fixture-discord.jsonl',csvReport:'fixture.csv'};setImmediate(()=>callback(null,JSON.stringify(result)));};
const command=require('C:\\xampp-server\\htdocs\\narrrfs-world\\discord\\commands\\sync-holders.js');
const definition=command.data.toJSON();assert.deepEqual(definition.options.map(x=>x.name),['scope','member','collection','dry_run']);
const report={wallets:2,complete:2,unknown:0,genesis:88,vip:3};
assert.match(command.summarize(report,'vip'),/3 VIP/);assert.doesNotMatch(command.summarize(report,'vip'),/Genesis/);
assert.match(command.summarize({...report,unknown:1,complete:1}),/Holdings unavailable/);
assert.match(command.summarize({...report,legacy_unproved:1,proved_preview:1}),/1 legacy, 1 newly proved/);
assert.match(command.compareRoles(report,[]),/would qualify if holdings are verified/);
assert.match(command.compareRoles(report,[]),/Provisional Genesis tier/);
assert.doesNotMatch(command.compareRoles(report,[],'vip'),/Genesis tier/);
assert.match(command.compareRoles({...report,unknown:1,complete:1},[]),/comparison unavailable/);
(async()=>{
  const messages=[];const interaction={deferReply:async o=>assert.equal(o.ephemeral,true),inGuild:()=>true,memberPermissions:{has:()=>false},editReply:async m=>messages.push(typeof m==='string'?m:m.content)};
  await command.execute(interaction);assert.match(messages.pop(),/requires Manage Server/);
  interaction.memberPermissions.has=()=>true;delete process.env.NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED;
  await command.execute(interaction);assert.match(messages.pop(),/disabled/);
  process.env.NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED='1';interaction.options={getString:name=>name==='scope'?'all':'both',getBoolean:()=>false};
  await command.execute(interaction);assert.match(messages.pop(),/Live role changes are not available/);
  assert.equal(calls,0);
  console.log('PASS local holder command options, filters, permissions and dry-run guard.');
})().catch(error=>{console.error(error);process.exitCode=1;});
