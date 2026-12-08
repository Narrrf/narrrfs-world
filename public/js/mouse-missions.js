/* Mission Base: the server owns eligibility, timers, encounters and delivery.
 * Browser selections are requests, never authoritative power or reward values. */
(() => {
  'use strict';
  const demo = new URLSearchParams(location.search).get('demo') === '1';
  const API = '/api/user/mouse-missions.php' + (demo ? '?demo=1' : '');
  const state = { data: null, level: null, token: '', busy: false };
  const $ = s => document.querySelector(s);
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const number = n => new Intl.NumberFormat('en-US').format(n);
  const publicRoot = /^(localhost|127\.0\.0\.1)$/.test(location.hostname) ? '/public/' : '/';
  const image = value => { try { const u = new URL(value || publicRoot + 'favicon.png', location.origin); return ['http:', 'https:'].includes(u.protocol) ? u.href : publicRoot + 'favicon.png'; } catch { return publicRoot + 'favicon.png'; } };
  // Owner artwork overrides the bundled default. Defaults are explicitly mapped
  // to verified trait names; loading art never changes stored mission settings.
  const missionArt = (background, custom) => {
    if (custom) return `<img src="${esc(image(publicRoot+custom))}" alt="${esc(background)} scenery" loading="lazy" width="640" height="360">`;
    const slug = window.mouseMissionArtwork?.[background];
    if (!slug) return '✦';
    const base = `${publicRoot}img/mouse-missions-defaults/${slug}`;
    return `<img src="${esc(base)}-640.webp" srcset="${esc(base)}-640.webp 640w, ${esc(base)}-1280.webp 1280w" sizes="(max-width: 480px) 90vw, 185px" alt="${esc(background)} scenery" loading="lazy" width="640" height="360">`;
  };
  document.addEventListener('error', event => {
    const img = event.target;
    if (img instanceof HTMLImageElement && img.parentElement?.classList.contains('location-mark')) {
      img.replaceWith(document.createTextNode('✦'));
    }
  }, true);
  const status = (text, error = false) => { $('#status').textContent = text; $('#status').classList.toggle('error', error); };
  const key = () => crypto.randomUUID();
  const request = async options => { const r = await fetch(API, { credentials: 'same-origin', ...options }); const j = await r.json(); if (!r.ok || !j.success) throw new Error(j.error || `HTTP ${r.status}`); return j; };

  async function load() {
    const j = await request(); state.data = j.data; state.token = j.csrf_token; render(); await loadCommunity();
    status(demo ? 'Practice crew ready. Every cost and reward stays in the local sandbox.' : 'Your sandbox journal is ready. This is a separate copy of your holder account.');
  }
  async function write(payload) {
    if (state.busy) return; state.busy = true; const buttons=[...document.querySelectorAll('button')].map(b=>[b,b.disabled]); buttons.forEach(([b])=>b.disabled=true);
    try { await request({ method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.token }, body: JSON.stringify({ ...payload, idempotency_key: key() }) }); await load(); $('#squadBuilder').classList.add('hidden'); }
    catch (e) { try { await load(); } catch { /* Keep the original operation error visible. */ } status(e.message.replaceAll('_', ' '), true); }
    finally { state.busy = false; buttons.forEach(([b,disabled])=>{if(b.isConnected)b.disabled=disabled;}); }
  }
  function render() {
    const d = state.data;
    $('#stats').innerHTML = [['Your expeditions',d.stats.expeditions],['Your victories',d.stats.victories],['Your defeats',d.stats.defeats],['Crews travelling',d.stats.active],['Rewards claimed',d.stats.claimed],['Your recalls',d.stats.recalled],['dSPOINC earned',d.stats.earned],['Available dSPOINC',d.balance.available]].map(([label,n])=>`<div class="stat"><small>${esc(label)}</small><strong>${number(n)}</strong></div>`).join('');
    const selected = $('#backgroundFilter').value;
    $('#backgroundFilter').innerHTML = '<option value="">All destinations</option>' + d.levels.map(l=>`<option value="${l.level_id}">${esc(l.background)}</option>`).join('');
    $('#backgroundFilter').value = selected;
    destinations(); journal();
  }
  function destinations() {
    const selected = $('#backgroundFilter').value;
    const levels = state.data.levels
      .filter(l=>(!selected || String(l.level_id) === selected) && (l.config.active || selected))
      .sort((a,b)=>(Number(a.config.band||a.config.tier||1)-Number(b.config.band||b.config.tier||1))||(Number(a.config.tier||1)-Number(b.config.tier||1))||a.background.localeCompare(b.background));
    $('#destinations').innerHTML = levels.map(l=>{
      const c=l.config, helpers=state.data.mice.filter(m=>m.background===l.background), gates=[];
      if(c.min_fitness>0)gates.push(`Fit ${c.min_fitness}+`);
      if(c.min_weapons>0)gates.push(`Wep ${c.min_weapons}+`);
      if(c.min_education>0)gates.push(`Edu ${c.min_education}+`);
      return `<article class="destination"><div class="location-mark">${missionArt(l.background, c.image_path)}</div><div class="copy"><p class="eyebrow">${esc(l.background)} · BAND ${c.band||c.tier||1} (${esc(c.band_name||'Expedition')}) · TIER ${c.tier}</p><h3>${esc(c.title)}</h3><div class="badges"><span class="badge">${c.days.join(' / ')} days</span><span class="badge">${c.min_mice}–${c.max_mice} mice</span><span class="badge">Entry ${number(c.min_crew_power||0)} · Rec ${number(c.recommended_power||0)}</span>${gates.length?`<span class="badge">${esc(gates.join(' · '))}${c.qualified_mice_required>1?` (${c.qualified_mice_required} mice)`:''}</span>`:''}${helpers.length?`<span class="badge gold">Home terrain · +${c.background_bonus_pct}% crew power</span>`:''}${!c.active?'<span class="badge danger">Draft destination</span>':''}</div><p>${esc(c.intro)}</p><p><strong>${number(c.entry_cost)} dSPOINC entry</strong> · ${number(c.reward_min)}–${number(c.reward_max)} dSPOINC on victory</p><button class="primary" data-select="${l.level_id}" ${c.active?'':'disabled'}>Assemble crew →</button></div></article>`;
    }).join('') || '<p class="empty">No active destinations yet. Configure and activate a location in the Mission Foundry.</p>';
  }
  async function loadCommunity() {
    try {
      const response=await fetch('/api/user/mouse-mission-stats.php',{credentials:'omit'}),j=await response.json();
      if(!response.ok||!j.success)throw Error('Community statistics unavailable');
      const d=j.data,s=d.stats;
      $('#communityStats').innerHTML=[['Adventures launched',s.expeditions],['Adventuring holders',s.participants],['Crews returned',s.returned],['Victories',s.victories],['Defeats',s.defeats],['Crews travelling',s.active],['dSPOINC claimed',s.earned],['Items delivered',s.items_earned]].map(([label,n])=>`<div class="stat"><small>${esc(label)}</small><strong>${number(n)}</strong></div>`).join('');
      $('#returningHeroes').innerHTML=d.heroes.map(h=>`<article class="owner-subsection"><span class="badge gold">⚔ Victory · ${esc(h.background)}</span><h3>${esc(h.title)}</h3><p class="crew">${h.crew.map(esc).join(' · ')}</p><p class="muted">Returned ${esc(new Date(h.returned_at*1000).toLocaleString())}</p><p class="journal-reward">${h.claimed?number(h.credited_dspoinc)+' dSPOINC credited':'Returned · rewards not claimed yet'}</p></article>`).join('')||'<p class="empty">The next returning crew could be yours.</p>';
      $('#popularDestinations').textContent=d.destinations.length?'Most explored: '+d.destinations.map(l=>l.background+' ('+number(l.returns)+' returns)').join(' · '):'';
    }catch{ $('#returningHeroes').textContent='The community journal is temporarily unavailable.'; }
  }
  function updateReadiness() {
    if (!state.level) return;
    const c = state.level.config;
    const tokens = [...document.querySelectorAll('[name="mouse"]:checked')].map(e=>e.value);
    const gear = [...document.querySelectorAll('[name="gear"]:checked')].map(e=>state.data.equipment[Number(e.value)]).filter(Boolean);
    const crew = state.data.mice.filter(m=>tokens.includes(m.token_id));
    const helpers = crew.filter(m=>m.background===state.level.background);
    const traitPts = crew.reduce((s,m)=>s+Number(m.weighted_trait_power||0)*Number(c.trait_weight||5), 0);
    const abilityPts = crew.reduce((s,m)=>s+Number(m.ability_power||0)*Number(c.ability_weight||3), 0);
    const gearPts = gear.reduce((s,g)=>s+Number(g.level||0)*Number(c.equipment_weight||6), 0);
    const mult = helpers.length ? 1 + (Number(c.background_bonus_pct||0)/100) : 1;
    const crewPower = crew.length ? Math.round((100 * crew.length + traitPts + abilityPts + gearPts) * mult) : 0;
    const minPow = Number(c.min_crew_power||0), recPow = Math.max(minPow, Number(c.recommended_power||100));
    const qualReq = Math.max(1, Number(c.qualified_mice_required||1));
    const qualified = crew.filter(m=>Number(m.highest_trait||0)>=Number(c.min_trait_level||1)&&Number(m.fitness_score||0)>=Number(c.min_fitness||0)&&Number(m.weapons_score||0)>=Number(c.min_weapons||0)&&Number(m.education_score||0)>=Number(c.min_education||0));
    const checks = [
      [crew.length >= c.min_mice && crew.length <= c.max_mice, `Crew ${crew.length}/${c.min_mice}–${c.max_mice}`],
      [crewPower >= minPow, `Power ${number(crewPower)}/${number(minPow)} entry`],
      [qualified.length >= Math.min(qualReq, c.max_mice), `Qualified ${qualified.length}/${qualReq} (Trait ${c.min_trait_level}+, Fit ${c.min_fitness}+, Wep ${c.min_weapons}+, Edu ${c.min_education}+)`],
      [gear.length <= c.equipment_limit, `Gear ${gear.length}/${c.equipment_limit}`]
    ];
    const ready = checks.every(x=>x[0]);
    const pct = Math.min(100, Math.round((crewPower / Math.max(1, recPow)) * 100));
    $('#crewPreview').innerHTML = `<div class="readiness-head"><strong>Crew Readiness · ${number(crewPower)} / ${number(recPow)} Recommended Power (${pct}%)</strong><span class="badge ${ready?'gold':'danger'}">${ready?'READY TO DEPART':'NOT READY · 0 FEE CHARGED'}</span></div><progress class="readiness-bar ${crewPower>=minPow?'':'low'}" value="${Math.min(recPow, crewPower)}" max="${Math.max(1, recPow)}"></progress><div class="readiness-checks">${checks.map(([ok,txt])=>`<span class="check-pill ${ok?'pass':'fail'}">${ok?'✓':'✕'} ${esc(txt)}</span>`).join('')}</div><p class="muted" style="margin:6px 0 0">${helpers.length?`✦ Home terrain boost +${c.background_bonus_pct}% active (${helpers.map(m=>esc(m.custom_name)).join(', ')}).`:'Select a matching-background mouse for +'+c.background_bonus_pct+'% Home Terrain power.'} ${gearPts===0&&gear.length?'Selected non-combat gear adds 0 combat power.':''}</p>`;
  }
  function builder(id) {
    const level=state.data.levels.find(l=>l.level_id===id); if(!level)return;state.level=level;
    const c=level.config;
    $('#squadBuilder').innerHTML=`<p class="eyebrow">ASSEMBLE YOUR EXPEDITION · BAND ${c.band||c.tier||1} (${esc(c.band_name||'Expedition')})</p><h2>${esc(c.title)}</h2><p class="muted">Choose ${c.min_mice}–${c.max_mice} mice. Genesis Specialty Traits (Special 2.2x, Accessories 2.0x, Outfit 1.8x, Background 1.6x) weigh heaviest. No entry fee is charged if eligibility fails.</p><div class="grid">${state.data.mice.map(m=>`<label class="mouse ${m.busy?'busy':''}"><input type="checkbox" name="mouse" value="${esc(m.token_id)}" ${m.busy?'disabled':''}><img src="${esc(image(m.image_url))}" alt=""><span><strong>${esc(m.custom_name)}</strong><small class="mouse-stats">⚡ Power ${number(Math.round(m.mousepower||0))} · Trait Lv ${m.highest_trait} (wt ${number(m.weighted_trait_power||0)})</small><small>Fit ${m.fitness_score||0} · Wep ${m.weapons_score||0} · Edu ${m.education_score||0}${m.busy?' · UNAVAILABLE':''}</small></span></label>`).join('')||'<p class="empty">No eligible named mice in this snapshot. Name a verified Genesis mouse in the Lab, then refresh the preview snapshot.</p>'}</div><h3 style="margin-top:24px">Squad equipment</h3><p class="muted">Up to ${c.equipment_limit} support items. Genetic Gear &amp; Combat Elixirs add combat power; general store items give 0 combat power.</p><div class="grid">${state.data.equipment.map((g,i)=>`<label class="mouse ${g.available?'':'busy'}"><input type="checkbox" name="gear" value="${i}" ${g.available?'':'disabled'}><span>${esc(g.title)}<small>${esc(g.kind)} · ${g.level>0?'Lv '+g.level+' ('+esc(g.role||'support')+')':'0 combat power'} · ${g.available} available</small></span></label>`).join('')||'<p class="muted">No available support items.</p>'}</div><div id="crewPreview" class="readiness-box"></div><div class="controls"><label>Travel duration<select id="days">${c.days.map(n=>`<option value="${n}">${n} day${n===1?'':'s'}</option>`).join('')}</select></label><button id="depart" class="primary">Review departure · ${number(c.entry_cost)} dSPOINC</button><button id="cancelBuilder">Close</button></div><p class="muted">Defeat returns ${c.defeat_reward_pct}% of the rolled dSPOINC and reduced item chances. Recall costs ${number(c.recall_cost)} dSPOINC and awards no loot. A recorded NFT transfer fails the crew.</p>`;
    updateReadiness();
    $('#squadBuilder').classList.remove('hidden'); $('#squadBuilder').scrollIntoView({ behavior:'smooth', block:'start' });
  }
  function journal() {
    $('#journal').innerHTML=state.data.runs.map(r=>{
      const progress=Math.max(0,Math.min(1,(state.data.server_time-r.started_at)/Math.max(1,r.ready_at-r.started_at)));
      const closed=['claimed','recalled','failed_transfer'].includes(r.state);
      const stateLabel=r.state==='travelling'&&r.ready?(r.won?'Returned victorious':'Returned after defeat'):r.state.replaceAll('_',' ');
      return `<article class="run"><header><div><p class="eyebrow">${esc(r.background)}</p><h3>${esc(r.title)}</h3><p class="crew">${r.crew.map(m=>esc(m.name)).join(' · ')}</p></div><span class="badge ${r.state==='failed_transfer'?'danger':'gold'}">${esc(stateLabel)}</span></header>${r.background_helpers.length?`<p class="muted">✦ Home terrain guides: ${r.background_helpers.map(esc).join(', ')}</p>`:''}<progress value="${progress}" max="1" aria-label="Expedition progress"></progress><p class="muted">Return: ${esc(new Date(r.ready_at*1000).toLocaleString())} · Mission #${r.run_id.slice(0,10)}</p>${r.report.map((chapter,i)=>`<details class="report"><summary>Chapter ${i+1} · ${esc(chapter.enemy)} · ${chapter.won?'Victory':'Retreat'}</summary><p>${esc(chapter.intro)}</p><p>${esc(chapter.crew_story||'')}</p><p>${esc(chapter.story)}</p><div class="round-log">${chapter.rounds.map(t=>`Round ${t.round}: ${esc(t.lead_mouse||'Crew')} · ${esc(t.stance)} · crew dealt ${t.crew_damage}, received ${t.enemy_damage} · crew HP ${t.crew_hp}, enemy HP ${t.enemy_hp}`).join('<br>')}</div></details>`).join('')}${r.state==='failed_transfer'?'<p class="preview">Recorded ownership changed. Expedition failed; rewards cancelled and reservations released.</p>':''}${r.reward?`<p class="journal-reward">${number(r.reward.dspoinc||0)} dSPOINC${(r.reward.loot||[]).map(l=>' · '+l.quantity+'× '+esc(l.title)).join('')}</p>`:''}<div class="controls">${!closed?(r.ready?`<button class="primary" data-run="${r.run_id}" data-action="claim">Claim squad rewards</button>`:`<button data-run="${r.run_id}" data-action="preview_complete">Complete now · sandbox test</button><button class="danger-button" data-run="${r.run_id}" data-action="recall">Recall · ${number(r.recall_cost)} dSPOINC</button>`):''}</div></article>`;
    }).join('')||'<p class="empty">Your expedition journal is waiting for its first adventure.</p>';
  }
  document.addEventListener('change',e=>{
    if(e.target.id==='backgroundFilter')destinations();
    if((e.target.name==='mouse'||e.target.name==='gear')&&state.level)updateReadiness();
  });
  document.addEventListener('click',async e=>{
    const b=e.target.closest('button');if(!b)return;
    if(b.dataset.select)builder(Number(b.dataset.select));
    if(b.id==='cancelBuilder')$('#squadBuilder').classList.add('hidden');
    if(b.id==='refresh'){try{await load();}catch(err){status(err.message,true);}}
    if(b.id==='depart'){
      const c=state.level.config,tokens=[...document.querySelectorAll('[name="mouse"]:checked')].map(e=>e.value),equipment=[...document.querySelectorAll('[name="gear"]:checked')].map(e=>state.data.equipment[Number(e.value)]).map(g=>({kind:g.kind,id:g.id}));
      if(tokens.length<c.min_mice||tokens.length>c.max_mice){status(`Select ${c.min_mice}–${c.max_mice} mice.`,true);return;}
      if(equipment.length>c.equipment_limit){status(`Select up to ${c.equipment_limit} equipment items.`,true);return;}
      if(confirm(`Send ${tokens.length} mice for ${$('#days').value} days? Entry: ${number(c.entry_cost)} dSPOINC from the sandbox balance. Mice and equipment stay reserved until recall or claim.`))await write({action:'depart',level_id:state.level.level_id,version:state.level.version,days:Number($('#days').value),tokens,equipment});
    }
    if(b.dataset.run){if(b.dataset.action==='recall'&&!confirm('Pay the displayed recall price and return without rewards?'))return;await write({action:b.dataset.action,run_id:b.dataset.run});}
  });
  load().catch(e=>{status(e.message.replaceAll('_',' '),true);if(e.message==='authentication_required')$('#destinations').innerHTML=`<div class="empty"><p>Sign in with Discord to load your own crew.</p><a href="/api/discord-login.php">Discord login →</a><p>Or explore the isolated <a href="?demo=1">practice crew preview</a>.</p></div>`;void loadCommunity();});
})();
