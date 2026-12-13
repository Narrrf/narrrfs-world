/* Public draft details and recorded returns only. This file never calls a game action.
 * DEVS FOR DECADES: render all database text with textContent, never innerHTML.
 */
(()=>{
  'use strict';
  const status=document.getElementById('catalogueDataStatus');
  const activity=document.getElementById('missionActivityList');
  const activityStatus=document.getElementById('missionActivityStatus');
  if(!status||!activity||!activityStatus)return;
  const formatter=new Intl.NumberFormat('en-GB');
  const bands=['','First Expeditions','Trailblazers','Veterans','Elite Expeditions','Master Expeditions','Legendary Expeditions'];
  const number=value=>Number.isSafeInteger(value)&&value>=0?formatter.format(value):'Not set';
  const element=(tag,text,className)=>{const el=document.createElement(tag);if(text!==undefined)el.textContent=text;if(className)el.className=className;return el;};
  const range=(min,max)=>min===max?number(min):`${number(min)}–${number(max)}`;

  /** Show the saved draft as information, never as eligibility or a reward promise. */
  function detailCard(card,level){
    const panel=element('div',undefined,'mission-card-details');
    const difficulty=bands[level.band]?`Chapter ${level.band} · ${bands[level.band]}`:'Difficulty being prepared';
    panel.append(element('p',difficulty,'mission-band'));
    const metrics=element('dl',undefined,'mission-preview-metrics');
    const days=Array.isArray(level.days)?level.days.filter(n=>Number.isInteger(n)&&n>=1&&n<=5):[];
    const entries=[['Crew',`${range(level.min_mice,level.max_mice)} mice`],['Duration',days.length?`${days.join(' / ')} days`:'Not set'],
      ['Entry',`${number(level.entry_cost)} dSPOINC`],['Victory reward · base',`${range(level.reward_min,level.reward_max)} dSPOINC`],
      ['Entry crew power',level.min_crew_power>0?number(level.min_crew_power):'Not set'],['Recommended power',number(level.recommended_power)]];
    for(const [label,value] of entries){const pair=element('div');pair.append(element('dt',label),element('dd',value));metrics.append(pair);}
    panel.append(metrics);
    const more=element('details',undefined,'mission-requirements');more.append(element('summary','Requirements & possible finds'));
    const requirements=element('ul');
    const qualified=level.qualified_mice_required;
    if(qualified>0)requirements.append(element('li',`${qualified} crew member${qualified===1?'':'s'} must meet the training requirements below.`));
    else requirements.append(element('li','Training requirements are still being prepared.'));
    requirements.append(element('li',`Highest Genesis trait: Lv ${number(level.min_trait_level)}+`));
    for(const [key,label] of [['min_fitness','Fitness training'],['min_weapons','Weapons training'],['min_education','Education training']]){
      if(level[key]>0)requirements.append(element('li',`${label}: ${number(level[key])}+ points`));
    }
    if(level.background_bonus_pct>0)requirements.append(element('li',`Matching background: +${number(level.background_bonus_pct)}% crew power`));
    more.append(requirements,element('p','Training points describe ability development, not a single ability level.','mission-detail-note'));
    const loot=Array.isArray(level.loot)?level.loot:[];
    if(loot.length){const finds=element('ul');for(const item of loot)finds.append(element('li',`${number(item.quantity)}× ${String(item.title)} · ${number(item.chance_pct)}% chance`));more.append(finds);}
    else more.append(element('p','Store & Genetic item drops are still being prepared.','mission-detail-note'));
    more.append(element('p','Draft values may change before launch. Base victory rewards exclude any duration modifiers; item drops are not guaranteed.','mission-detail-note'));
    panel.append(more);card.querySelector('.copy button').before(panel);
  }

  /** A returned crew is not a paid reward: only claimed receipts display awards. */
  function renderActivity(data){
    activity.replaceChildren();
    if(data.activity_mode==='not_open'){
      activityStatus.textContent='The first crews depart in 2027.';
      activity.append(element('li','No live returns yet. Victories, retreats and claimed treasures will appear here when missions open.','mission-activity-empty'));return;
    }
    activityStatus.textContent='Local sandbox returns · test rewards only';
    const rows=Array.isArray(data.activity)?data.activity.slice(0,8):[];
    if(!rows.length){activity.append(element('li','No recorded sandbox returns yet. Complete a local test expedition to see its crew here.','mission-activity-empty'));return;}
    for(const row of rows){
      const item=element('li',undefined,'mission-return');
      const names=Array.isArray(row.crew)?row.crew.slice(0,5).map(String).join(' · '):'Genesis crew';
      item.append(element('strong',names),element('p',`${row.won?'Returned victorious':'Retreated'} · ${String(row.background)}`));
      const reward=row.claimed?`${number(row.credited_dspoinc)} dSPOINC claimed`:'Rewards not claimed';
      item.append(element('span',reward,row.claimed?'mission-return-reward':'mission-detail-note'));
      if(row.claimed&&Array.isArray(row.loot))for(const loot of row.loot)item.append(element('p',`${number(loot.quantity)}× ${String(loot.title)} claimed`,'mission-return-reward'));
      const date=new Date(Number(row.returned_at)*1000);
      if(!Number.isNaN(date.getTime())){const time=element('time',date.toLocaleString());time.dateTime=date.toISOString();item.append(time);}
      activity.append(item);
    }
  }
  /** Read one minimized same-origin endpoint; failures leave exploration available. */
  async function load(){
    const response=await fetch('/api/user/mouse-missions-catalogue.php',{credentials:'omit',cache:'no-store',headers:{Accept:'application/json'},signal:AbortSignal.timeout(10000)});
    const result=await response.json();
    if(!response.ok||result.success!==true||!Array.isArray(result.data?.levels))throw Error('preview_unavailable');
    const data=result.data;
    const levels=new Map(data.levels.map(level=>[level.background,level]));
    for(const card of document.querySelectorAll('#destinations .destination')){const level=levels.get(card.dataset.background);if(level){card.dataset.band=String(level.band||'');detailCard(card,level);}}
    document.dispatchEvent(new CustomEvent('catalogue:bands-ready'));
    status.textContent=data.source==='local_foundry'?'Local Foundry drafts · live configuration preview · departures remain closed.':`Foundry preview · snapshot ${String(data.preview_date)} · draft values, subject to change.`;
    renderActivity(data);
  }
  load().catch(()=>{
    status.textContent='Mission details are temporarily unavailable. You can still explore every destination.';
    activityStatus.textContent='Activity temporarily unavailable.';
    activity.replaceChildren(element('li','No activity could be loaded. This does not mean there have been no returns.','mission-activity-empty'));
  });
})();
