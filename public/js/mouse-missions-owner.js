/* Mission Foundry edits revisions, never the configuration of departed crews. */
(() => {
  'use strict';
  const API='/api/owner-control/v1/mouse-missions.php';
  const $=s=>document.querySelector(s), esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let data, selected, config, busy=false, dirty=false;
  const labels={
    band:'Progression band (1–6)',
    tier:'Difficulty tier (1–6)',
    entry_cost:'Entry price · dSPOINC',
    recall_cost:'Recall price · dSPOINC',
    min_mice:'Minimum crew',
    max_mice:'Maximum crew',
    min_trait_level:'Required highest Trait',
    min_fitness:'Min Fitness score (per qualified mouse)',
    min_weapons:'Min Weapons score (per qualified mouse)',
    min_education:'Min Education score (per qualified mouse)',
    qualified_mice_required:'Qualified mice required',
    min_crew_power:'Minimum Crew Power (entry gate)',
    recommended_power:'Recommended Crew Power (readiness bar)',
    max_active_per_player:'Active crews per player',
    equipment_limit:'Squad equipment limit',
    background_bonus_pct:'Home terrain boost · %',
    trait_weight:'Trait contribution',
    ability_weight:'Ability contribution',
    equipment_weight:'Equipment contribution',
    reward_min:'Victory dSPOINC · min',
    reward_max:'Victory dSPOINC · max',
    defeat_reward_pct:'Defeat loot factor · %',
    budget_dspoinc:'Total dSPOINC budget',
    max_departures:'Maximum departures'
  };
  const help={
    band:'1 First Expeditions · 2 Trailblazers · 3 Veterans · 4 Elite · 5 Master · 6 Legendary.',
    tier:'Shown on mission cards & used for ordering within a band (usually matches Band 1–6).',
    entry_cost:'Charged ONLY when crew eligibility passes. Never charged on blocked attempts.',
    recall_cost:'Early abort fee if the player cancels a mission before the timer finishes.',
    min_mice:'Smallest allowed squad (keep 1 for Band 1–2 solo holders; 2–3 for late bands).',
    max_mice:'Max Genesis mice per squad (standard 5).',
    min_trait_level:'Each mouse must have at least one Genesis trait at this level (or higher).',
    min_fitness:'Fitness sum above base Lv 1 (each ability starts at Lv 1, so Fit = sum - 3).',
    min_weapons:'Weapons sum above base Lv 1 (gates Band 3–6 combat missions).',
    min_education:'Education sum above base Lv 1 (gates Band 4–6 tactical/arcane missions).',
    qualified_mice_required:'Anti-carry rule: how many crew mice must individually pass the Trait + Fit/Wep/Edu checks.',
    min_crew_power:'Hard entry lock: total Mousepower (with Home Terrain boost) required to depart.',
    recommended_power:'Target shown on player progress bar (~50%+ win rate). Keep above Min Crew Power.',
    max_active_per_player:'Max simultaneous expeditions a player can run on this background.',
    equipment_limit:'Max total Genetic + combat Elixir items the squad can equip.',
    background_bonus_pct:'Squad power bonus (%) if at least 1 mouse matches this location Background (15% default).',
    trait_weight:'Multiplier per weighted Genesis trait (Special 2.2x, Accessories 2.0x, Outfit 1.8x, Background 1.6x, other 1.0x). Default: 5.',
    ability_weight:'Multiplier per trained ability level above Lv 1 (Fitness/Weapons/Education). Default: 2.',
    equipment_weight:'Multiplier on Genetic Item attack/defense & curated combat Elixirs. Default: 6.',
    reward_min:'Minimum dSPOINC payout on victory (scales up slightly with longer 2–5 day duration).',
    reward_max:'Maximum dSPOINC payout on victory (capped by Total dSPOINC budget).',
    defeat_reward_pct:'Share (%) of victory dSPOINC and drop chances awarded on defeat (e.g. 20%).',
    budget_dspoinc:'Total seasonal dSPOINC pool allocated to this destination across all departures.',
    max_departures:'Total departures cap before the mission locks (0 = unlimited until budget runs out).',
    hazard_chance_pct:'Defeat-only % chance (Bands 3–6) to lose 1–5 levels on a trained Ability (halved by Blue/Red Elixir).',
    hazard_gear_chance_pct:'Defeat-only % chance (Bands 3–6) to lose 1–3 levels on an equipped Genetic Item (min Lv 1).',
    hazard_min_loss:'Minimum Ability/Gear level loss when defeat hazard triggers (1–5, floored at Lv 1).',
    hazard_max_loss:'Maximum Ability/Gear level loss when defeat hazard triggers (1–5, floored at Lv 1).'
  };
  const status=(s,error=false)=>{$('#status').textContent=s;$('#status').classList.toggle('error',error);};
  async function request(url,options={}){const r=await fetch(url,{credentials:'same-origin',...options}),j=await r.json();if(!r.ok||!j.success)throw Error(j.error||`HTTP ${r.status}`);return j;}
  async function csrf(action){return(await request(API+'?mode=csrf',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action})})).csrf_token;}
  async function load(id){data=await request(API);selected=data.levels.find(l=>Number(l.level_id)===Number(id))||data.levels[0];config=JSON.parse(selected.config_json);dirty=false;render();}
  const numeric=(key,value)=>`<label class="field-box"><span>${esc(labels[key]||key)}</span><input type="number" min="0" step="1" data-number="${esc(key)}" value="${Number(value)||0}"><small class="field-help">${esc(help[key]||'')}</small></label>`;
  const textarea=(key,value,label)=>`<label>${esc(label)}<textarea data-text="${key}">${esc(value)}</textarea></label>`;
  function presetsHtml(){
    const presets=data.presets||{};
    const opts=Object.entries(presets).map(([k,p])=>`<option value="${k}" ${Number(config.band||config.tier||1)===Number(k)?'selected':''}>Band ${k} · ${esc(p.band_name)} (Entry ${p.min_crew_power} / Rec ${p.recommended_power})</option>`).join('');
    return `<div class="preset-bar"><label>Quick Progression Band Preset<select id="bandPreset">${opts}</select></label><button id="applyPreset" type="button">Apply Band Preset</button></div>`;
  }
  function render(){
    $('#ownerWorkspace').innerHTML=`<div class="panel"><label>Load background / mission level<select id="loadLevel">${data.levels.map(l=>`<option value="${l.level_id}" ${l.level_id===selected.level_id?'selected':''}>${esc(l.background)} · Band ${JSON.parse(l.config_json).band||JSON.parse(l.config_json).tier||1} · ${JSON.parse(l.config_json).active?'ACTIVE':'DRAFT'}</option>`).join('')}</select></label><div class="owner-heading"><h2>${esc(selected.background)}</h2><span class="badge">Revision ${selected.version}</span></div><div class="row"><label>Mission title<input data-text="title" value="${esc(config.title)}"></label><label>Published in sandbox<input type="checkbox" id="active" ${config.active?'checked':''}></label></div>${textarea('intro',config.intro,'Opening story')}<div class="row"><label>Background artwork path<input data-text="image_path" value="${esc(config.image_path)}" placeholder="img/mouse-missions/uploads/…"></label><label>Choose location artwork<input type="file" id="uploadImage" accept="image/png,image/jpeg,image/webp"></label></div><div class="controls"><button id="uploadArtwork" disabled>Upload artwork</button><span id="uploadStatus" role="status">Choose an image, then click Upload artwork. Save the level afterward to apply it.</span></div><p class="muted">The 47 names come from Genesis metadata. Upload original background art; blank artwork uses a temporary location emblem.</p><div class="owner-subsection"><h3>Crew, costs &amp; tactical rules</h3><div class="guide-box"><strong>Employer Config Guide:</strong> Pick a <em>Band Preset</em> below to fill calibrated population numbers automatically, then fine-tune costs, anti-carry gates (<code>Min Fitness / Weapons / Education</code> + <code>Qualified mice required</code>), and run <strong>Simulate Balance</strong> before saving. Genesis Specialty Traits (<code>Special 2.2x</code>, <code>Accessories 2.0x</code>, <code>Outfit 1.8x</code>, <code>Background 1.6x</code>) count heaviest toward Mousepower.</div>${presetsHtml()}<div class="numeric-grid">${Object.entries(labels).map(([k])=>numeric(k,config[k])).join('')}</div><div class="days-guide"><div class="controls">${[1,2,3,4,5].map(d=>`<label><input type="checkbox" name="day" value="${d}" ${config.days.includes(d)?'checked':''}>${d} day${d===1?'':'s'}</label>`).join('')}</div><small class="field-help">Allowed expedition durations (1–5 days). Longer runs give slightly higher victory loot (+6% per extra day) and more recovery tension.</small></div></div><div class="owner-subsection"><h3>⚠️ Band 3–6 Defeat Hazards (Ability &amp; Genetic Gear Risk)</h3><p class="muted">Applies ONLY on defeat in Bands 3–6 (Bands 1–2 stay 0% safe; permanent Genesis NFT Traits are never touched; strict Lv 1 floor; Blue/Red Elixir halves chance).</p><div class="row"><label style="display:inline-flex;align-items:center;gap:8px;font-weight:700"><input type="checkbox" id="hazardEnabled" ${(config.hazard_enabled??(Number(config.band||1)>=3))?'checked':''}> Enable Defeat Battle Hazard (Band 3+)</label><label>Targeted Ability<select id="hazardAbility">${['AUTO','HP','SPEED','AIR','ATK','DEF','SPECIAL','SPELLS','CRAFTING','EXPANSION'].map(a=>`<option value="${a}" ${(config.hazard_ability||'AUTO')===a?'selected':''}>${a==='AUTO'?'AUTO (Match Story & Encounter Tactic)':a}</option>`).join('')}</select></label></div><div class="numeric-grid">${[['hazard_chance_pct','Ability Hazard Chance · %',config.hazard_chance_pct??(Number(config.band||1)>=3?10:0)],['hazard_gear_chance_pct','Genetic Gear Hazard Chance · %',config.hazard_gear_chance_pct??(Number(config.band||1)>=3?5:0)],['hazard_min_loss','Min Level Loss (1–5)',config.hazard_min_loss??1],['hazard_max_loss','Max Level Loss (1–5)',config.hazard_max_loss??2]].map(([k,lbl,val])=>`<label class="field-box"><span>${esc(lbl)}</span><input type="number" min="${k.includes('loss')?1:0}" max="${k.includes('loss')?5:100}" step="1" data-number="${esc(k)}" value="${Number(val)||0}"><small class="field-help">${esc(help[k]||'')}</small></label>`).join('')}</div></div><div class="owner-subsection"><h3>Encounter chapters</h3><p class="muted"><strong>Ambush</strong> deals heavy round-1 strike (tested by Fitness). <strong>Guard</strong> has tough armor (broken by Weapons &amp; Attack). <strong>Tactical</strong> tests Education &amp; strategy. <strong>Enrage</strong> boosts enemy attack below 40% HP. Your crew rallies below 30% HP.</p><div id="enemies"></div><button id="addEnemy">+ Add encounter</button><label>Import chapter stories (.json)<input type="file" id="importStory" accept="application/json,.json"></label><p class="muted">Import an array of encounters containing name, hp, attack, defense, tactic, intro, victory and defeat. Text is displayed as plain text.</p></div><div class="owner-subsection"><h3>Item drops</h3><p class="muted">Independent probability per row. Defeat scales each chance by the defeat loot factor. Store grants are inventory vouchers; non-combat store items give 0 combat power.</p><div id="loot"></div><button id="addLoot">+ Add catalog reward</button></div><div class="controls"><button id="save" class="primary">Save level revision</button><button id="simulateBalance" type="button">Test Crew / Simulate Balance</button><button id="reload">Reload saved revision</button></div><div id="simulationResults" class="simulation-box"></div><p class="muted">Running crews retain their departure configuration and reward rolls. No production publishing is available in this preview.</p></div><section class="panel"><h2>Recent mission audit</h2>${data.audit.map(a=>`<p class="muted">#${a.audit_id} · ${esc(a.action)} · ${esc(a.target)} · ${esc(a.created_at)}</p>`).join('')||'<p class="muted">No mission operations yet.</p>'}</section>`;
    renderEnemies();renderLoot();
  }
  function renderEnemies(){
    $('#enemies').innerHTML=config.encounters.map((e,i)=>`<section class="panel" data-enemy="${i}"><div class="row"><label>Enemy name<input data-e="name" value="${esc(e.name)}"></label><label>Tactic<select data-e="tactic">${['ambush','guard','tactical','enrage'].map(t=>`<option ${t===e.tactic?'selected':''}>${t}</option>`).join('')}</select></label></div><div class="row">${['hp','attack','defense'].map(k=>`<label>${k}<input type="number" min="0" data-e="${k}" value="${Number(e[k])||0}"></label>`).join('')}</div>${['intro','victory','defeat'].map(k=>`<label>${k} story<textarea data-e="${k}">${esc(e[k])}</textarea></label>`).join('')}<button data-remove-enemy="${i}">Remove chapter</button></section>`).join('');
  }
  function autoDropLore(r){
    const list=r.kind==='store'?data.store:data.genetic;
    const item=list.find(g=>Number(g.item_id||g.catalog_id)===Number(r.id));
    const title=item?(item.item_name||item.display_title):'Rare Treasure';
    const bg=selected?.background||'the Cheese Gate';
    return r.kind==='genetic'
      ? `Prises open a secret Genetic Vault inside ${bg} to claim ${title}!`
      : `Spots a glowing supply chest hidden in ${bg} and secures ${title}!`;
  }
  function renderLoot(){
    $('#loot').innerHTML=config.loot.map((r,i)=>{
      const active=r.active!==false;
      const stamp=active?(r.activated_at?`Activated ${r.activated_at} UTC`:'Will stamp UTC on save'):(r.deactivated_at?`Deactivated ${r.deactivated_at} UTC`:'Inactive (will stamp UTC on save)');
      return `<div class="panel" data-loot="${i}">
        <div class="row" style="align-items:center;justify-content:space-between;margin-bottom:8px">
          <label style="display:inline-flex;align-items:center;gap:8px;font-weight:700"><input type="checkbox" data-l="active" ${active?'checked':''}> ${active?'🟢 Drop Active':'⏸️ Drop Deactivated'}</label>
          <small class="muted">${esc(stamp)}</small>
        </div>
        <div class="row">
          <label>Type<select data-l="kind"><option value="store" ${r.kind==='store'?'selected':''}>Store item</option><option value="genetic" ${r.kind==='genetic'?'selected':''}>Genetic item</option></select></label>
          <label>Catalog item<select data-l="id">${(r.kind==='store'?data.store:data.genetic).map(g=>`<option value="${g.item_id||g.catalog_id}" ${Number(r.id)===Number(g.item_id||g.catalog_id)?'selected':''}>#${g.item_id||g.catalog_id} ${esc(g.item_name||g.display_title)}</option>`).join('')}</select></label>
          <label>Quantity<input type="number" min="1" max="10" data-l="quantity" value="${r.quantity}"></label>
          <label>Chance · %<input type="number" min="0" max="100" data-l="chance_pct" value="${r.chance_pct}"></label>
        </div>
        <label>In-Fight Special Event Lore<input type="text" maxlength="240" data-l="event_lore" value="${esc(r.event_lore||autoDropLore(r))}" placeholder="Special discovery story shown in fight report…"></label>
        <div class="controls"><button type="button" data-auto-lore="${i}">✨ Auto Lore</button><button type="button" data-remove-loot="${i}">Remove drop</button></div>
      </div>`;
    }).join('');
  }
  function collect(){
    document.querySelectorAll('[data-number]').forEach(el=>config[el.dataset.number]=Number(el.value));
    document.querySelectorAll('[data-text]').forEach(el=>config[el.dataset.text]=el.value);
    config.active=$('#active').checked;config.days=[...document.querySelectorAll('[name="day"]:checked')].map(e=>Number(e.value));
    if($('#hazardEnabled'))config.hazard_enabled=$('#hazardEnabled').checked;
    if($('#hazardAbility'))config.hazard_ability=$('#hazardAbility').value;
    document.querySelectorAll('[data-enemy]').forEach(el=>el.querySelectorAll('[data-e]').forEach(e=>config.encounters[Number(el.dataset.enemy)][e.dataset.e]=['hp','attack','defense'].includes(e.dataset.e)?Number(e.value):e.value));
    document.querySelectorAll('[data-loot]').forEach(el=>el.querySelectorAll('[data-l]').forEach(e=>{
      const row=config.loot[Number(el.dataset.loot)],key=e.dataset.l;
      if(key==='active')row.active=e.checked;
      else if(key==='kind'||key==='event_lore')row[key]=e.value;
      else row[key]=Number(e.value);
    }));
  }
  document.addEventListener('input',e=>{if(e.target.id!=='loadLevel')dirty=true;});
  document.addEventListener('change',async e=>{
    try{
      if(e.target.id==='loadLevel'){const id=e.target.value;if(dirty&&!confirm('Discard unsaved edits and load another level?')){e.target.value=selected.level_id;return;}await load(id);status('Loaded '+selected.background);}
      if(e.target.dataset.l==='kind'){collect();const r=config.loot[Number(e.target.closest('[data-loot]').dataset.loot)];const first=r.kind==='store'?data.store[0]:data.genetic[0];r.id=first?.item_id||first?.catalog_id||0;r.event_lore=autoDropLore(r);renderLoot();}
      if(e.target.dataset.l==='id'){collect();const r=config.loot[Number(e.target.closest('[data-loot]').dataset.loot)];r.event_lore=autoDropLore(r);renderLoot();}
      if(e.target.dataset.l==='active'){collect();renderLoot();dirty=true;}
      if(e.target.id==='uploadImage'){const file=e.target.files[0];$('#uploadArtwork').disabled=!file;$('#uploadStatus').textContent=file?`Selected ${file.name} (${Math.ceil(file.size/1024)} KB). Click Upload artwork.`:'Choose an image, then click Upload artwork.';}
      if(e.target.id==='importStory'&&e.target.files[0]){if(e.target.files[0].size>64000)throw Error('Story file must be smaller than 64 KB.');const imported=JSON.parse(await e.target.files[0].text());if(!Array.isArray(imported)||!imported.length||imported.length>8)throw Error('Expected 1–8 encounter chapters.');collect();config.encounters=imported;renderEnemies();dirty=true;status('Stories imported. Review each encounter, then save.');}
    }catch(err){status(err.message,true);}
  });
  document.addEventListener('click',async e=>{
    const b=e.target.closest('button');if(!b||busy)return;
    try{
      if(b.id==='applyPreset'){
        collect();
        const preset=(data.presets||{})[$('#bandPreset').value];
        if(!preset)throw Error('Preset not found.');
        Object.assign(config,preset);
        dirty=true;render();
        status(`Applied Band ${preset.band} (${preset.band_name}) preset. Review or Simulate Balance, then Save.`);
      }
      if(b.id==='simulateBalance'){
        busy=true;b.disabled=true;collect();
        const token=await csrf('simulate');
        const res=await request(API+'?mode=simulate',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({action:'simulate',background:selected.background,config})});
        const sims=res.simulations||[];
        $('#simulationResults').innerHTML=`<h4>Live Population Crew Simulation (${esc(selected.background)})</h4><div class="sim-grid">${sims.map(s=>`<div class="sim-card ${s.eligible?'ok':'blocked'}"><strong>${esc(s.label)}</strong><span>Crew Power: <b>${s.crew_power}</b> / Rec ${s.recommended_power} · Outcome: <b>${s.won?'VICTORY':'DEFEAT'} (${s.chapters_won}/${s.chapters_total})</b></span><small>${s.eligible?'ELIGIBLE TO ENTER':'BLOCKED: '+esc((s.failures||[]).join(' | '))}</small></div>`).join('')}</div>`;
        status('Simulation complete across 5 calibrated crew archetypes.');
      }
      if(b.id==='uploadArtwork'){const file=$('#uploadImage').files[0];if(!file)throw Error('Choose an image first.');busy=true;b.disabled=true;$('#uploadStatus').textContent='Uploading artwork…';const token=await csrf('upload'),body=new FormData();body.append('image',file);const result=await request(API+'?mode=upload',{method:'POST',headers:{'X-CSRF-Token':token},body});config.image_path=result.image_path;$('[data-text="image_path"]').value=result.image_path;$('#uploadImage').value='';dirty=true;$('#uploadStatus').textContent='Uploaded successfully. Click Save level revision to apply this artwork.';status('Artwork uploaded. Save the level to use it.');}
      if(b.id==='save'){busy=true;b.disabled=true;collect();const token=await csrf('save');await request(API+'?mode=save',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({action:'save_level',level_id:Number(selected.level_id),version:Number(selected.version),config,idempotency_key:crypto.randomUUID()})});await load(selected.level_id);status('Level saved. New departures use revision '+selected.version+'.');}
      if(b.id==='reload'){if(!dirty||confirm('Reload saved settings and discard unsaved changes?'))await load(selected.level_id);}
      if(b.id==='addEnemy'){collect();config.encounters.push({name:'New cheese guardian',hp:200,attack:25,defense:10,tactic:'guard',intro:'A guardian approaches.',victory:'The crew advances.',defeat:'The crew retreats.'});renderEnemies();dirty=true;}
      if(b.dataset.removeEnemy!==undefined){collect();config.encounters.splice(Number(b.dataset.removeEnemy),1);renderEnemies();dirty=true;}
      if(b.id==='addLoot'){collect();const r={kind:'store',id:data.store[0]?.item_id||0,quantity:1,chance_pct:10,active:true};r.event_lore=autoDropLore(r);config.loot.push(r);renderLoot();dirty=true;}
      if(b.dataset.autoLore!==undefined){collect();const r=config.loot[Number(b.dataset.autoLore)];if(r){r.event_lore=autoDropLore(r);renderLoot();dirty=true;}}
      if(b.dataset.removeLoot!==undefined){collect();config.loot.splice(Number(b.dataset.removeLoot),1);renderLoot();dirty=true;}
    }catch(err){status('Not saved: '+err.message,true);if(b.id==='uploadArtwork')$('#uploadStatus').textContent='Upload failed: '+err.message;}finally{busy=false;b.disabled=b.id==='uploadArtwork'&&!$('#uploadImage')?.files[0];}
  });
  window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});
  load().then(()=>status('47-background catalog ready. Changes stay in your local sandbox.')).catch(e=>status(e.message,true));
})();
