'use strict';
// Disposable mocks only; never connects to Discord or starts a provider scan.
const assert=require('node:assert/strict');
const child=require('node:child_process');let calls=0;
child.execFile=(bin,args,options,callback)=>{calls++;assert.equal(options.windowsHide,true);const result=args[0].includes('holder-bulk-dryrun.php')?{success:true,report:'fixture.jsonl'}:{success:true,report:'fixture-discord.jsonl',csvReport:'fixture.csv'};setImmediate(()=>callback(null,JSON.stringify(result)));};
const command=require('C:\\xampp-server\\htdocs\\narrrfs-world\\discord\\commands\\sync-holders.js');
const definition=command.data.toJSON();assert.deepEqual(definition.options.map(x=>x.name),['scope','member','collection','dry_run']);
const report={wallets:2,complete:2,unknown:0,genesis:88,vip:3};
assert.match(command.summarize(report,'vip'),/3 VIP/);assert.doesNotMatch(command.summarize(report,'vip'),/Genesis/);
assert.doesNotMatch(command.compareRoles(report,[],'vip'),/Genesis tier/);
assert.match(command.compareRoles({...report,unknown:1,complete:1},[]),/comparison unavailable/);
(async()=>{
  const messages=[];const interaction={deferReply:async o=>assert.equal(o.ephemeral,true),inGuild:()=>true,memberPermissions:{has:()=>false},editReply:async m=>messages.push(typeof m==='string'?m:m.content)};
  await command.execute(interaction);assert.match(messages.pop(),/requires Manage Server/);
  interaction.memberPermissions.has=()=>true;delete process.env.NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED;
  await command.execute(interaction);assert.match(messages.pop(),/disabled/);
  process.env.NARRRFS_HOLDER_SYNC_PREVIEW_ENABLED='1';interaction.options={getString:name=>name==='scope'?'all':'both',getBoolean:()=>false};
  await command.execute(interaction);assert.match(messages.pop(),/Live role changes are not available/);
  interaction.options.getBoolean=()=>true;await command.execute(interaction);await new Promise(resolve=>setTimeout(resolve,30));
  assert.equal(calls,2);assert.match(messages[0],/started/);assert.match(messages[1],/fixture.csv/);assert.match(messages[1],/No roles changed/);
  console.log('PASS local holder command options, filters, permissions, dry-run guard and mocked all-member report.');
})().catch(error=>{console.error(error);process.exitCode=1;});
