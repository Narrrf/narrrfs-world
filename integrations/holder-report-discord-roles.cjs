'use strict';
// Local read-only role comparison for an explicit sandbox dry-run log. Never
// modifies Discord roles or writes to the app database. Private report stays
// under the sandbox; legacy wallet associations are not wallet-control proof.
const fs=require('node:fs');
const path=require('node:path');
const {createRequire}=require('node:module');
const botRequire=createRequire('C:\\xampp-server\\htdocs\\narrrfs-world\\discord\\package.json');
const {REST,Routes}=botRequire('discord.js');
const {compareRoles}=botRequire('./commands/sync-holders.js');

/** Compare only complete snapshot observations with fetched Discord roles. */
function renderMember(row,member,filter='both') {
  if(!member)return {...row,discord_state:'not_seen_in_guild',role_comparison:null};
  if(!row.wallets || row.state!=='provider_reported')return {...row,discord_state:'present',role_comparison:row.ambiguous?'Unavailable: wallet linked to multiple snapshot accounts.':'Unavailable: no complete wallet observation.'};
  const report={wallets:row.wallets,complete:row.complete,unknown:row.unknown,genesis:row.counts.genesis??0,vip:row.counts.vip??0};
  return {...row,discord_state:'present',role_comparison:compareRoles(report,member.roles||[],filter),evidence_note:row.legacy_unproved?'Contains legacy unproved wallet associations; review only.':'Sandbox proof and provider-reported holdings; review only.'};
}

/** Quote spreadsheet cells and neutralize formula-like user-controlled text. */
function csvCell(value) {
  let text=String(value??'');if(/^(?:[\t\r\n]|\s*[=+\-@])/.test(text))text="'"+text;
  return '"'+text.replace(/"/g,'""')+'"';
}

async function run(input) {
  const allowed=fs.realpathSync('C:\\Users\\Max\\narrrfs-missions-sandbox-20261205\\holder-reports');
  const real=fs.realpathSync(input);
  if(path.dirname(real).toLowerCase()!==allowed.toLowerCase()||!/^holder-dryrun-\d{8}-\d{6}-[a-f0-9]{8}\.jsonl$/i.test(path.basename(real)))throw Error('invalid report path');
  botRequire('dotenv').config({path:'C:\\xampp-server\\htdocs\\narrrfs-world\\discord\\.env',quiet:true});
  const {DISCORD_BOT_SECRET:token,DISCORD_CLIENT_ID:clientId,DISCORD_GUILD:guild}=process.env;
  if(!token||!clientId||!guild)throw Error('discord not configured');
  const lines=fs.readFileSync(real,'utf8').trim().split(/\r?\n/).map(x=>JSON.parse(x));
  if(lines[0]?.type!=='metadata'||lines.at(-1)?.type!=='summary'||!['both','genesis','vip'].includes(lines[0]?.collection))throw Error('incomplete or invalid source');
  const rest=new REST({version:'10',timeout:30000,retries:2}).setToken(token);const members=new Map();let after='0';
  for(let page=0;page<100;page++){
    const query=new URLSearchParams({limit:'1000',after});const data=await rest.get(Routes.guildMembers(guild),{query});
    if(!Array.isArray(data))throw Error('guild member list unavailable');
    for(const entry of data){if(!entry.user?.id||!Array.isArray(entry.roles)||members.has(entry.user.id))throw Error('invalid guild response');members.set(entry.user.id,entry);}
    if(data.length<1000)break;
    const next=data.at(-1)?.user?.id;if(!next||next===after||page===99)throw Error('incomplete guild pagination');after=next;
  }
  const out=real.replace(/\.jsonl$/i,'-discord.jsonl');const fd=fs.openSync(out,'wx',0o600);let present=0,unseen=0,noSnapshot=0;const accounted=new Set(),reportRows=[];
  try{
    fs.writeSync(fd,JSON.stringify({type:'metadata',source:path.basename(real),discord:'current guild member/role read',warning:'All comparisons are dry-run only. Legacy links and provider-reported holdings are not role-change authority.',created_utc:new Date().toISOString()})+'\n');
    for(const row of lines.filter(x=>x.type==='member')){const member=members.get(row.user_id);if(member){present++;accounted.add(row.user_id);}else unseen++;const result=renderMember(row,member,lines[0].collection);reportRows.push(result);fs.writeSync(fd,JSON.stringify(result)+'\n');}
    for(const [id,member] of members)if(!accounted.has(id)){noSnapshot++;const result={type:'member',user_id:id,discord_state:'present',state:'no_snapshot_record',bot:member.user.bot===true,role_comparison:'Unavailable: no snapshot wallet association.'};reportRows.push(result);fs.writeSync(fd,JSON.stringify(result)+'\n');}
    fs.writeSync(fd,JSON.stringify({type:'summary',guild_members:members.size,snapshot_members_seen:present,snapshot_members_not_seen:unseen,guild_members_without_snapshot:noSnapshot})+'\n');
  }finally{fs.closeSync(fd);}
  const csv=out.replace(/\.jsonl$/i,'.csv');const csvFd=fs.openSync(csv,'wx',0o600);
  try{
    fs.writeSync(csvFd,'\ufeff'+['Discord ID','Snapshot name','In server','Snapshot status','Wallets','Complete','Unknown','Ambiguous wallet links','Genesis reported','VIP reported','Legacy unproved links','Newly proved links','Role comparison','Evidence'].map(csvCell).join(';')+'\r\n');
    for(const row of reportRows){const counts=row.counts||{};const cells=["'"+row.user_id,row.username,row.discord_state,row.state,row.wallets,row.complete,row.unknown,row.ambiguous,counts.genesis,counts.vip,row.legacy_unproved,row.proved_preview,row.role_comparison,row.evidence_note];fs.writeSync(csvFd,cells.map(csvCell).join(';')+'\r\n');}
  }finally{fs.closeSync(csvFd);}
  console.log(JSON.stringify({success:true,report:out,csvReport:csv,guild_members:members.size,snapshot_members_seen:present,snapshot_members_not_seen:unseen,guild_members_without_snapshot:noSnapshot}));
}
if(require.main===module)run(process.argv[2]||'').catch(()=>{console.error('Discord comparison unavailable; no roles changed.');process.exitCode=1;});
module.exports={renderMember,csvCell};
