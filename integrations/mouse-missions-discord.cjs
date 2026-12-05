/* Optional Discord adapter. No side effects on import; caller must explicitly
 * start it. Backend leases own delivery state, never balances or mission loot.
 * Integration with the ignored local bot entrypoint is a separate release step. */
'use strict';

/** Escape player/owner text so it cannot inject mentions, links or embed markup. */
function clean(value, max=200) {
  return String(value??'').replace(/[\x00-\x1f\x7f]/g,' ').replace(/@/g,'＠').replace(/[\\`*_~|<>\[\]]/g,'').slice(0,max);
}

/** Render facts as of lease time; unclaimed loot is never described as paid. */
function buildMessage(job, baseUrl='https://narrrfs.world') {
  const personal=job.target==='personal', returned=job.event==='returned';
  const title=returned?(job.won?'🧀 Your crew returned victorious!':'🐭 Your brave crew has returned'):(job.event==='recalled'?'🐭 Expedition recalled':'🐭 Expedition ended: ownership changed');
  const description=returned?`${clean(job.title)}\n${clean(job.background)}\n\n${job.crew.map(n=>'🐭 '+clean(n,80)).join('\n')}`:clean(job.title)+'\n'+(job.event==='recalled'?'Your crew was recalled. No mission rewards were granted.':'Recorded NFT ownership changed. Mission rewards were cancelled.');
  const fields=[];
  if(returned)fields.push({name:'Outcome',value:job.won?'Victory':'Retreat after defeat',inline:true},{name:'Rewards',value:job.reward_claimed?`${Number(job.reward?.dspoinc||0).toLocaleString('en-US')} dSPOINC credited${(job.reward?.loot||[]).map(r=>' · '+r.quantity+'× '+clean(r.title,60)).join('')}`.slice(0,1024):'Not claimed yet. Open your Mission Base for the report and reward status.',inline:false});
  const payload={embeds:[{title,description:description.slice(0,4096),color:returned&&job.won?0xffcf6a:0x78e1d7,fields,footer:{text:job.footer}}],allowedMentions:{parse:[],users:personal?[job.user_id]:[],roles:[],repliedUser:false}};
  if(!personal)payload.content='⚔️ Returning heroes of the Mouseverse';
  const url=new URL('/mouse-missions.html',baseUrl);if(url.protocol!=='https:'&&!['localhost','127.0.0.1'].includes(url.hostname))throw Error('Invalid mission base URL');
  payload.components=[{type:1,components:[{type:2,style:5,label:personal?'Open your Mission Base':'Explore Mouse Missions',url:url.href}]}];
  return payload;
}

/** Deliver each leased target independently. A retry/reclaim first searches the
 * last 100 messages from this bot for the durable footer. This mitigates the
 * send-succeeded/ack-failed window; it is not cross-system exactly-once delivery.
 */
async function tick(client, transport, options={}) {
  const targets=[];if(options.personalEnabled===true)targets.push('personal');if(options.gloryEnabled===true&&/^\d{17,20}$/.test(options.gloryChannelId||''))targets.push('glory');
  if(!targets.length)return {sent:0,failed:0};
  const {batch}=await transport({action:'lease',targets,limit:10});let sent=0,failed=0;
  for(const job of batch){
    if(!Number.isFinite(job.lease_until)||job.lease_until*1000<=Date.now()){failed++;continue;}
    try{
      let channel;
      if(job.target==='personal'){const user=await client.users.fetch(job.user_id);channel=await user.createDM();}
      else {channel=await client.channels.fetch(options.gloryChannelId);if(!channel?.isTextBased?.())throw Object.assign(Error('Invalid glory channel'),{code:'channel_unavailable'});}
      let message;
      if(job.attempts>1){
        // Fail closed on history errors; sending blindly here could duplicate a
        // previously delivered message whose acknowledgement was interrupted.
        const history=await channel.messages.fetch({limit:100});
        message=history.find(m=>m.author?.id===client.user.id&&m.embeds?.some(e=>e.footer?.text===job.footer));
      }
      if(!message)message=await channel.send(buildMessage(job,options.baseUrl));
      await transport({action:'sent',outbox_id:job.outbox_id,lease_token:job.lease_token,message_id:String(message.id),channel_id:String(channel.id)});sent++;
    }catch(error){
      failed++;const permanent=job.target==='personal'&&String(error.code)==='50007';
      // Codes only, never raw Discord errors/headers/tokens/player data.
      const code=permanent?'direct_messages_closed':'discord_delivery_failed';
      try{await transport({action:permanent?'failed':'retry',outbox_id:job.outbox_id,lease_token:job.lease_token,error_code:code,retry_after:Math.min(3600,30*2**Math.min(job.attempts,6))});}catch{options.onError?.('notification_ack_failed');}
    }
  }
  return {sent,failed};
}

/** Optional startup hook with no overlapping sweeps. Defaults OFF. */
function start(client,transport,options={}) {
  if(options.enabled!==true)return {stop(){},running:false};
  let busy=false,stopped=false;
  const run=async()=>{if(busy||stopped)return;busy=true;try{await tick(client,transport,options);}catch{options.onError?.('notification_sweep_failed');}finally{busy=false;}};
  const timer=setInterval(run,Math.max(10000,options.intervalMs||60000));timer.unref?.();void run();
  return {running:true,stop(){stopped=true;clearInterval(timer);}};
}

/** Construct the narrow bearer-authenticated bridge. Caller supplies secrets;
 * credentials stay in headers and redirects may not forward them elsewhere.
 */
function createTransport({endpoint,secret,fetchImpl=fetch}) {
  const url=new URL(endpoint);
  if(url.pathname!=='/api/discord/mouse-missions-outbox.php'||url.username||url.password||url.search||url.hash||
      !['localhost','127.0.0.1','narrrfs.world'].includes(url.hostname)||
      (url.hostname==='narrrfs.world'&&url.protocol!=='https:')||
      !['http:','https:'].includes(url.protocol)||!/^[a-zA-Z0-9_-]{32,128}$/.test(secret||''))throw Error('Invalid notification bridge settings');
  return async payload=>{
    const response=await fetchImpl(url.href,{method:'POST',redirect:'error',headers:{'Content-Type':'application/json','Authorization':'Bearer '+secret},body:JSON.stringify(payload),signal:AbortSignal.timeout(10000)});
    const data=await response.json();if(!response.ok||!data.success)throw Error('notification_bridge_unavailable');return data.result;
  };
}
module.exports={buildMessage,tick,start,createTransport};
