/* Mission Base: the server owns eligibility, timers, encounters and delivery.
 * Browser selections are requests, never authoritative power or reward values. */
(() => {
  'use strict';
  const demo = new URLSearchParams(location.search).get('demo') === '1';
  const preselectMouse = new URLSearchParams(location.search).get('mouse') || '';
  const API = '/api/user/mouse-missions.php' + (demo ? '?demo=1' : '');
  const state = { data: null, level: null, token: '', busy: false };
  const $ = s => document.querySelector(s);
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const number = n => new Intl.NumberFormat('en-US').format(n);
  const publicRoot = /^(localhost|127\.0\.0\.1)$/.test(location.hostname) ? '/public/' : '/';
  const image = value => {
    let raw = String(value || '').trim();
    if (raw.startsWith('ipfs://')) raw = 'https://gensuki.4everland.link/ipfs/' + raw.slice(7);
    const w3s = raw.match(/^https?:\/\/([^.]+)\.ipfs\.w3s\.link\/(.+)$/i);
    if (w3s) raw = `https://gensuki.4everland.link/ipfs/${w3s[1]}/${w3s[2]}`;
    try { const u = new URL(raw || publicRoot + 'favicon.png', location.origin); return ['http:', 'https:'].includes(u.protocol) ? u.href : publicRoot + 'favicon.png'; } catch { return publicRoot + 'favicon.png'; }
  };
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
    if (!(img instanceof HTMLImageElement)) return;
    if (img.parentElement?.classList.contains('location-mark')) {
      img.replaceWith(document.createTextNode('✦'));
      return;
    }
    if (img.classList.contains('card-portrait')) {
      if (!img.dataset.ipfsFallback && img.src.includes('gensuki.4everland.link/ipfs/')) {
        img.dataset.ipfsFallback = '1';
        img.src = img.src.replace('https://gensuki.4everland.link/ipfs/', 'https://ipfs.io/ipfs/');
        return;
      }
      if (!img.src.endsWith('/favicon.png')) img.src = publicRoot + 'favicon.png';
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
    if (state.busy) return null; state.busy = true; const buttons=[...document.querySelectorAll('button')].map(b=>[b,b.disabled]); buttons.forEach(([b])=>b.disabled=true);
    const idemp = key();
    const postWithToken = () => request({ method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.token }, body: JSON.stringify({ ...payload, idempotency_key: idemp }) });
    try {
      let res;
      try { res = await postWithToken(); }
      catch (err) {
        if (err && err.message === 'csrf_rejected') {
          const fresh = await request();
          state.token = fresh.csrf_token;
          res = await postWithToken();
        } else { throw err; }
      }
      await load(); closeModal(); return res;
    }
    catch (e) { try { await load(); } catch { /* Keep the original operation error visible. */ } status(e.message.replaceAll('_', ' '), true); return null; }
    finally { state.busy = false; buttons.forEach(([b,disabled])=>{if(b.isConnected)b.disabled=disabled;}); }
  }
  function renderDailyMystery() {
    const box = $('#dailyMysterySpotlight');
    const dm = state.data?.daily_mystery;
    if (!box || !dm) return;
    const c = dm.config;
    const secLeft = Math.max(0, Number(dm.next_reset_at || 0) - Number(state.data.server_time || 0));
    const hrs = Math.floor(secLeft / 3600), mins = Math.floor((secLeft % 3600) / 60);
    box.classList.toggle('done', !!dm.used_today);
    box.classList.remove('hidden');
    box.innerHTML = `<div>
      <p class="eyebrow">✨ DAILY MYSTERY QUEST · FREE 1-HOUR WARM-UP (${esc(dm.day_key)} UTC)</p>
      <h2>${esc(c.title)} <span class="badge gold">${esc(dm.background)}</span></h2>
      <p class="muted" style="margin:4px 0 8px">${esc(c.intro)}</p>
      <div class="badges">
        <span class="badge gold">0 dSPOINC Entry</span>
        <span class="badge">1 Hour Duration</span>
        <span class="badge">${c.min_mice}–${c.max_mice} Mice</span>
        <span class="badge">${number(c.reward_min)}–${number(c.reward_max)} dSPOINC</span>
        <span class="badge">Bonus Drops: Green (8%) · Blue (4%) · Red (2%) Elixir</span>
      </div>
    </div>
    <div class="daily-actions">
      <span class="badge ${dm.used_today ? '' : 'active-glow'}">${dm.used_today ? `Completed Today · Next in ${hrs}h ${mins}m` : 'Available Today'}</span>
      <button id="launchDaily" class="primary" ${dm.used_today ? 'disabled' : ''}>${dm.used_today ? 'Come Back Tomorrow' : 'Launch Daily Warm-Up →'}</button>
    </div>`;
  }
  function render() {
    const d = state.data;
    renderDailyMystery();
    $('#stats').innerHTML = [['Your expeditions',d.stats.expeditions],['Your victories',d.stats.victories],['Your defeats',d.stats.defeats],['Crews travelling',d.stats.active],['Rewards claimed',d.stats.claimed],['Your recalls',d.stats.recalled],['dSPOINC earned',d.stats.earned],['Available dSPOINC',d.balance.available]].map(([label,n])=>`<div class="stat"><small>${esc(label)}</small><strong>${number(n)}</strong></div>`).join('');
    const selected = $('#backgroundFilter').value;
    $('#backgroundFilter').innerHTML = '<option value="">All destinations</option>' + d.levels.map(l=>`<option value="${l.level_id}">${esc(l.background)}</option>`).join('');
    $('#backgroundFilter').value = selected;
    destinations(); journal();
  }
  function destinations() {
    const selected = $('#backgroundFilter').value;
    const bandSel = $('#bandFilter') ? $('#bandFilter').value : '';
    const statusSel = $('#statusFilter') ? $('#statusFilter').value : '';
    const progressMap = state.data.level_progress || {};
    const totalActive = (state.data.levels || []).filter(l => l.config?.active).length || (state.data.levels || []).length;
    const clearedCount = Number(state.data.cleared_levels_count || Object.keys(progressMap).length || 0);
    if ($('#conquestCounter')) {
      $('#conquestCounter').textContent = `🏆 Worlds Conquered: ${clearedCount} / ${totalActive}`;
    }
    const levels = state.data.levels
      .filter(l=>{
        const prog = progressMap[String(l.level_id)];
        const isDefeated = Boolean(prog && prog.victories > 0);
        if (statusSel === 'defeated' && !isDefeated) return false;
        if (statusSel === 'unconquered' && isDefeated) return false;
        return (!selected || String(l.level_id) === selected) && (!bandSel || String(l.config.band || l.config.tier || 1) === bandSel) && (l.config.active || selected);
      })
      .sort((a,b)=>(Number(a.config.band||a.config.tier||1)-Number(b.config.band||b.config.tier||1))||(Number(a.config.recommended_power||0)-Number(b.config.recommended_power||0))||a.background.localeCompare(b.background));
    $('#destinations').innerHTML = levels.map(l=>{
      const c=l.config, helpers=state.data.mice.filter(m=>m.background===l.background);
      const prog=progressMap[String(l.level_id)]||null;
      const defeatedCount=Number(prog?.victories||0);
      const activeRuns=(state.data.runs||[]).filter(r=>r.background===l.background&&!['claimed','recalled','failed_transfer'].includes(r.state));
      const readyRuns=activeRuns.filter(r=>r.ready);
      const travellingRuns=activeRuns.filter(r=>!r.ready);
      const activeCrew=activeRuns.flatMap(r=>(r.crew||[]).map(m=>m.name)).slice(0,3).join(', ');
      const activeDrops=(c.loot||[]).filter(r=>r.active!==false&&Number(r.chance_pct||0)>0);
      const hasHazard=!!c.hazard_enabled && Number(c.band||c.tier||1)>=3 && (Number(c.hazard_chance_pct||0)>0 || Number(c.hazard_gear_chance_pct||0)>0);
      return `<article class="destination dest-v2 ${activeRuns.length?'active-run':''} ${defeatedCount?'cleared':''}">
        <div class="dest-banner location-mark">${missionArt(l.background, c.image_path)}${defeatedCount?`<span class="dest-defeated-stamp">🏆 DEFEATED${defeatedCount>1?` · ${defeatedCount}×`:''}</span>`:''}</div>
        <div class="dest-body">
          <p class="eyebrow">GENESIS DESTINATION · ${esc(l.background)}</p>
          <h3>${esc(c.title)}</h3>
          <div class="badges">
            <span class="badge gold">Chapter ${c.band||c.tier||1} · ${esc(c.band_name||'Expedition')}</span>
            ${hasHazard?`<span class="badge danger">⚠️ Defeat Risk: ${Number(c.hazard_chance_pct||0)}% (-${Number(c.hazard_min_loss||1)}..${Number(c.hazard_max_loss||2)} Ability/Gear Lv)</span>`:''}
            ${activeDrops.map(d=>`<span class="badge gold">🎁 Drop Active: ${esc(d.title)} (${Number(d.chance_pct)}%)</span>`).join('')}
            ${travellingRuns.length?`<span class="badge active-glow">🧭 ${travellingRuns.length} travelling${activeCrew?` (${esc(activeCrew)})`:''}</span>`:''}
            ${readyRuns.length?`<span class="badge gold">🎁 ${readyRuns.length} ready to claim</span>`:''}
            ${helpers.length?`<span class="badge gold">Home terrain +${c.background_bonus_pct}%</span>`:''}
            ${!c.active?'<span class="badge danger">Draft</span>':''}
          </div>
          <p class="muted" style="margin:0;font-size:.86rem">${esc(c.intro)}</p>
          <div class="dest-stat-grid">
            <div class="dest-stat"><small>Crew</small><strong>${c.min_mice}–${c.max_mice} mice</strong></div>
            <div class="dest-stat"><small>Duration</small><strong>${c.days.join(' / ')} days</strong></div>
            <div class="dest-stat"><small>Entry</small><strong>${number(c.entry_cost)} dSPOINC</strong></div>
            <div class="dest-stat"><small>Victory reward · base</small><strong>${number(c.reward_min)}–${number(c.reward_max)} dSPOINC</strong></div>
            <div class="dest-stat"><small>Entry crew power</small><strong>${number(c.min_crew_power||0)}</strong></div>
            <div class="dest-stat"><small>Recommended power</small><strong>${number(c.recommended_power||0)}</strong></div>
          </div>
          <details class="dest-details">
            <summary>▸ Requirements &amp; training gates</summary>
            <ul>
              <li>${c.qualified_mice_required||1} crew member(s) must meet the gates below</li>
              <li>Highest Genesis trait: Lv ${c.min_trait_level||1}+</li>
              <li>Fitness training: ${c.min_fitness||0}+ pts</li>
              <li>Weapons training: ${c.min_weapons||0}+ pts</li>
              <li>Education training: ${c.min_education||0}+ pts</li>
              <li>Matching background: +${c.background_bonus_pct||15}% crew power</li>
            </ul>
          </details>
          <button class="primary" data-select="${l.level_id}" ${c.active?'':'disabled'}>Assemble crew →</button>
        </div>
      </article>`;
    }).join('') || '<p class="empty">No active destinations yet. Configure and activate a location in the Mission Foundry.</p>';
  }
  async function loadCommunity() {
    try {
      const response=await fetch('/api/user/mouse-mission-stats.php',{credentials:'omit'}),j=await response.json();
      if(!response.ok||!j.success)throw Error('Community statistics unavailable');
      const d=j.data,s=d.stats;
      $('#communityStats').innerHTML=[['Launched',s.expeditions],['Heroes',s.participants],['Victories',s.victories],['Travelling',s.active],['dSPOINC claimed',s.earned],['Items',s.items_earned]].map(([label,n])=>`<div class="stat"><small>${esc(label)}</small><strong>${number(n)}</strong></div>`).join('');
      $('#returningHeroes').innerHTML=d.heroes.map(h=>`<div class="sidebar-feed-item"><strong>${esc(h.crew.join(' · '))}</strong><span class="muted">Returned victorious · ${esc(h.background)}</span><span style="color:#fde68a">${h.claimed?number(h.credited_dspoinc)+' dSPOINC claimed':'Returned · awaiting claim'}</span><small class="muted" style="display:block">${esc(new Date(h.returned_at*1000).toLocaleString())}</small></div>`).join('')||'<p class="empty">The next returning crew could be yours.</p>';
      $('#popularDestinations').textContent=d.destinations.length?'Most explored: '+d.destinations.map(l=>l.background+' ('+number(l.returns)+')').join(' · '):'';
    }catch{ $('#returningHeroes').textContent='The community journal is temporarily unavailable.'; }
  }
  function closeModal() {
    const modal = $('#squadModal');
    if (modal) modal.classList.add('hidden');
    document.body.style.overflow = '';
  }
  function abilityScores(m) {
    const map = {HP:1,SPEED:1,AIR:1,ATK:1,DEF:1,SPECIAL:1,SPELLS:1,CRAFTING:1,EXPANSION:1};
    (m.abilities||[]).forEach(a=>{ const k=String(a.ability_key||'').toUpperCase(); if(k in map) map[k]=Math.max(1,Number(a.current_level||1)); });
    return map;
  }
  function durationRewardText(c, days) {
    const mult = 1 + (Math.max(0, Number(days||1) - 1) * 0.06);
    const rMin = Math.round(Number(c.reward_min||0) * mult);
    const rMax = Math.round(Number(c.reward_max||0) * mult);
    const bonusPct = Math.max(0, Number(days||1) - 1) * 6;
    return `${number(rMin)}–${number(rMax)} dSPOINC${bonusPct ? ` (+${bonusPct}% duration bonus)` : ' (base 1-day payout)'}`;
  }
  function updateReadiness() {
    if (!state.level) return;
    const c = state.level.config;
    document.querySelectorAll('.mouse-card-discord').forEach(card=>{
      const cb = card.querySelector('input[name="mouse"]');
      if (cb) card.classList.toggle('selected', cb.checked);
    });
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
    const daysEl = $('#days');
    const durPreview = $('#durationLootPreview');
    if (durPreview && daysEl) durPreview.textContent = durationRewardText(c, daysEl.value);
    $('#crewPreview').innerHTML = `<div class="readiness-head"><strong>Crew Readiness · ${number(crewPower)} / ${number(recPow)} Recommended Power (${pct}%)</strong><span class="badge ${ready?'gold':'danger'}">${ready?'READY TO DEPART':'NOT READY · 0 FEE CHARGED'}</span></div><progress class="readiness-bar ${crewPower>=minPow?'':'low'}" value="${Math.min(recPow, crewPower)}" max="${Math.max(1, recPow)}"></progress><div class="readiness-checks">${checks.map(([ok,txt])=>`<span class="check-pill ${ok?'pass':'fail'}">${ok?'✓':'✕'} ${esc(txt)}</span>`).join('')}</div><p class="muted" style="margin:6px 0 0">${helpers.length?`✦ Home terrain boost +${c.background_bonus_pct}% active (${helpers.map(m=>esc(m.custom_name)).join(', ')}).`:`Select a mouse that owns this mission's Background trait on its NFT for +${c.background_bonus_pct}% Home Terrain power.`}</p>`;
  }
  async function builder(id) {
    let level;
    if (id === 'daily') {
      const dm = state.data.daily_mystery;
      if (!dm) return;
      level = { level_id: 'daily', is_daily_mystery: true, background: dm.background, version: 1, config: dm.config };
    } else {
      level = state.data.levels.find(l=>l.level_id===id);
      if (!level) return;
      const band = Number(level.config?.band || level.config?.tier || 1);
      if (band >= 2 && !state.data?.has_post_1k) {
        await mmConfirm({
          eyebrow: 'POST-1K GENESIS REQUIRED · CHAPTER 2+ UNLOCK',
          title: 'Post-1K Genesis Mouse Required (Chapter 2+)',
          details: 'Chapter 2+ expeditions require at least 1 smarter Genesis mouse minted after the Road to 1K snapshot on your account. Your First-1K mice can already play Chapter 1 expeditions, Daily Mystery Quests, and earn exclusive dSPOINC Freezer rewards!',
          confirmLabel: 'Close',
          actions: [
            { href: 'mint.html', label: '🧬 Mint Genesis →', primary: true },
            { href: 'profile.html', label: 'Verify / Sync NFT →' }
          ],
          infoOnly: true
        });
        return;
      }
    }
    if(!level)return;state.level=level;
    const c=level.config, order=['HP','SPEED','AIR','ATK','DEF','SPECIAL','SPELLS','CRAFTING','EXPANSION'];
    const miceHtml = state.data.mice.map(m=>{
      const ab=abilityScores(m), sp=m.specialty_traits||{}, isHome=m.background===level.background;
      const pill = m.busy ? 'UNAVAILABLE' : (isHome ? `HOME TERRAIN +${c.background_bonus_pct}%` : 'READY');
      const checked = !m.busy && preselectMouse && m.token_id === preselectMouse ? 'checked' : '';
      return `<label class="mouse-card-discord ${m.busy?'busy':''} ${isHome&&!m.busy?'home':''}">
        <input type="checkbox" name="mouse" value="${esc(m.token_id)}" ${m.busy?'disabled':''} ${checked}>
        <span class="card-pill-top">${esc(pill)}</span>
        <img class="card-portrait" src="${esc(image(m.image_url))}" alt="${esc(m.custom_name)}">
        <strong class="card-title">${esc(m.custom_name)}</strong>
        <span class="card-power">⚡ ${number(Math.round(m.mousepower||0))} POWER</span>
        <span class="card-meta">${esc(m.background)} · Traits wt ${number(m.weighted_trait_power||0)} · Highest Lv ${m.highest_trait}</span>
        <div class="trait-chips">
          <span class="trait-chip">${m.is_post_1k ? '🗝️ POST-1K' : '❄️ FIRST 1K'}</span>
          <span class="trait-chip">Special Lv ${sp.special||0}</span>
          <span class="trait-chip">Acc Lv ${sp.accessories||0}</span>
          <span class="trait-chip">Outfit Lv ${sp.outfit||0}</span>
          <span class="trait-chip">BG Lv ${sp.background||0}</span>
        </div>
        <span class="ability-grid-title">9 ABILITY SCORES</span>
        <div class="ability-grid-3x3">${order.map(k=>`<div class="ab-cell ${ab[k]>1?'trained':''}"><small>${k}</small><strong>Lv${ab[k]}</strong></div>`).join('')}</div>
      </label>`;
    }).join('') || '<p class="empty">No eligible named mice in this snapshot. Name a verified Genesis mouse in the Lab, then refresh the preview snapshot.</p>';

    $('#squadBuilder').innerHTML=`<div class="modal-header"><div><p class="eyebrow">ASSEMBLE YOUR EXPEDITION · ${esc(level.background)} · BAND ${c.band||c.tier||1} (${esc(c.band_name||'Expedition')})</p><h2 id="modalMissionTitle">${esc(c.title)}</h2><p class="muted">${esc(c.intro)}</p></div><button id="cancelBuilder" class="modal-close" type="button" aria-label="Close selector">✕ Close</button></div>
    <div class="encounter-strip">${(c.encounters||[]).map((en,idx)=>`<span class="enc-pill">Ch.${idx+1}: <strong>${esc(en.name)}</strong> (${esc(en.tactic)})</span>`).join('')}</div>
    <p class="muted">Choose ${c.min_mice}–${c.max_mice} mice. Genesis Specialty Traits (Special 2.2x, Accessories 2.0x, Outfit 1.8x, Background 1.6x) weigh heaviest. No entry fee is charged if eligibility fails.</p>
    <div class="discord-grid">${miceHtml}</div>
    <h3 style="margin-top:20px">Squad equipment &amp; inventory (max ${c.equipment_limit})</h3>
    <p class="muted">Select from your Genetic Items and Combat Elixirs (Green, Blue, Red).</p>
    <div class="grid">${state.data.equipment.map((g,i)=>`<label class="mouse ${g.available?'':'busy'}"><input type="checkbox" name="gear" value="${i}" ${g.available?'':'disabled'}><span>${esc(g.title)}<small>${esc(g.kind)} · ${g.level>0?'Lv '+g.level+' ('+esc(g.role||'support')+')':'0 combat power'} · ${g.available} available</small></span></label>`).join('')||'<p class="muted">No available support items.</p>'}</div>
    <div class="modal-sticky-footer">
      <div id="crewPreview" class="readiness-box" style="margin-top:0"></div>
      <div class="controls" style="margin-top:8px">${level.is_daily_mystery ? '<span class="badge gold">Duration: 1 Hour Warm-Up</span><span class="badge gold">50–150 dSPOINC + Green/Blue/Red Elixir Chance</span>' : `<label>Travel duration<select id="days">${c.days.map(n=>`<option value="${n}">${n} day${n===1?'':'s'}</option>`).join('')}</select></label><span id="durationLootPreview" class="badge gold">${durationRewardText(c, c.days[0]||1)}</span>`}<button id="depart" class="primary">${level.is_daily_mystery ? 'Launch Daily Warm-Up · FREE' : `Launch Expedition · ${number(c.entry_cost)} dSPOINC`}</button><button id="cancelBuilderFooter" type="button">Cancel</button></div>
      <p class="muted" style="margin:6px 0 0">Defeat returns ${c.defeat_reward_pct}% of rolled dSPOINC and reduced drop chances. Recall costs ${number(c.recall_cost)} dSPOINC. Recorded NFT transfers fail the run.</p>
    </div>`;
    updateReadiness();
    $('#squadBuilder').classList.remove('hidden');
    $('#squadModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
  }
  function runCardHtml(r) {
    const progress=Math.max(0,Math.min(1,(state.data.server_time-r.started_at)/Math.max(1,r.ready_at-r.started_at)));
    const closed=['claimed','recalled','failed_transfer'].includes(r.state);
    const stateLabel=r.state==='travelling'&&r.ready?(r.won?'Returned victorious':'Returned after defeat'):r.state.replaceAll('_',' ');
    return `<article class="run"><header><div><p class="eyebrow">${esc(r.background)}</p><h3>${esc(r.title)}</h3><p class="crew">${r.crew.map(m=>esc(m.name)).join(' · ')}</p></div><span class="badge ${r.state==='failed_transfer'?'danger':'gold'}">${esc(stateLabel)}</span></header>${r.background_helpers.length?`<p class="muted">✦ Home terrain guides: ${r.background_helpers.map(esc).join(', ')}</p>`:''}<progress value="${progress}" max="1" aria-label="Expedition progress"></progress><p class="muted">Return: ${esc(new Date(r.ready_at*1000).toLocaleString())} · Mission #${r.run_id.slice(0,10)}</p>${r.report.map((chapter,i)=>`<details class="report" ${r.ready&&!closed?'open':''}><summary>Chapter ${i+1} · ${esc(chapter.enemy)} · ${chapter.won?'Victory':'Retreat'}</summary><p>${esc(chapter.intro)}</p><p>${esc(chapter.crew_story||'')}</p><p>${esc(chapter.story)}</p><div class="round-log">${chapter.rounds.map(t=>`Round ${t.round}: ${esc(t.lead_mouse||'Crew')} · ${esc(t.stance)} · crew dealt ${t.crew_damage}, received ${t.enemy_damage} · crew HP ${t.crew_hp}, enemy HP ${t.enemy_hp}`).join('<br>')}</div></details>`).join('')}${r.ready&&(r.drop_events||[]).length?r.drop_events.map(ev=>`<div class="drop-event-callout"><strong>✨ SPECIAL TREASURE EVENT · ${Number(ev.quantity||1)}× ${esc(ev.title)}</strong><p>${esc(ev.story)}</p></div>`).join(''):''}${r.ready&&(r.hazard_events||[]).length?r.hazard_events.map(ev=>`<div class="hazard-event-callout"><strong>💥 BATTLE HAZARD DAMAGE · ${ev.target_type==='genetic'?esc(ev.item_title||'Genetic Item'):`${esc(ev.mouse_name||'Mouse')} (${esc(ev.ability_key||'Ability')})`} (-${Number(ev.planned_loss||1)} Lv)</strong><p>${esc(ev.story)}</p></div>`).join(''):''}${r.state==='failed_transfer'?'<p class="preview">Recorded ownership changed. Expedition failed; rewards cancelled and reservations released.</p>':''}${r.reward?`<p class="journal-reward">${number(r.reward.dspoinc||0)} dSPOINC${(r.reward.loot||[]).map(l=>' · '+l.quantity+'× '+esc(l.title)).join('')}</p>`:''}<div class="controls">${!closed?(r.ready?`<button class="primary" data-run="${r.run_id}" data-action="claim">Claim squad rewards</button>`:`<button data-run="${r.run_id}" data-action="preview_complete">Complete now · sandbox test</button><button class="danger-button" data-run="${r.run_id}" data-action="recall">Recall · ${number(r.recall_cost)} dSPOINC</button>`):''}</div></article>`;
  }
  function journal() {
    const activeRuns=(state.data.runs||[]).filter(r=>!['claimed','recalled','failed_transfer'].includes(r.state));
    const topBox=$('#activeExpeditions');
    if(topBox){
      if(activeRuns.length){
        topBox.classList.remove('hidden');
        topBox.innerHTML=`<div class="section-title" style="margin:0"><div><p class="eyebrow">ACTIVE &amp; RETURNING CREWS (${activeRuns.length})</p><h3>Track, Test Complete &amp; Claim Without Scrolling</h3></div><a href="#journal" class="badge gold">Full History ↓</a></div><div class="active-expeditions-grid">${activeRuns.map(runCardHtml).join('')}</div>`;
      }else{
        topBox.classList.add('hidden');
        topBox.innerHTML='';
      }
    }
    $('#journal').innerHTML=state.data.runs.map(runCardHtml).join('')||'<p class="empty">Your expedition journal is waiting for its first adventure.</p>';
  }
  function mmConfirm({ eyebrow, title, details, confirmLabel = 'Confirm', danger = false, infoOnly = false, actions = [] }) {
    return new Promise(resolve => {
      const box = $('#confirmModal');
      if (!box) { resolve(infoOnly ? (window.alert(`${title}\n\n${details}`), false) : window.confirm(`${title}\n\n${details}`)); return; }
      const actionHtml = (Array.isArray(actions) ? actions : []).filter(a => a && a.href && a.label).map(a => {
        const style = a.primary
          ? 'display:inline-flex;align-items:center;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:800;background:#f6c453;color:#0b1320'
          : 'display:inline-flex;align-items:center;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:700;background:rgba(246,196,83,.14);border:1px solid rgba(246,196,83,.45);color:#f6c453';
        return `<a style="${style}" href="${esc(a.href)}">${esc(a.label)}</a>`;
      }).join('');
      box.innerHTML = `<div class="confirm-shell ${danger ? 'danger' : ''}">
        <p class="eyebrow">${esc(eyebrow)}</p>
        <h3 id="confirmModalTitle">${esc(title)}</h3>
        <div class="confirm-details">${esc(details)}</div>
        <div class="controls" style="justify-content:flex-end;margin-top:14px;flex-wrap:wrap;gap:8px">
          ${infoOnly ? '' : '<button id="confirmCancel" type="button">Cancel</button>'}
          ${actionHtml}
          <button id="confirmAccept" type="button" class="${actionHtml ? '' : (danger ? 'danger-button' : 'primary')}">${esc(confirmLabel)}</button>
        </div>
      </div>`;
      box.classList.remove('hidden');
      const done = ok => { box.classList.add('hidden'); box.innerHTML = ''; resolve(ok); };
      $('#confirmAccept').onclick = () => done(true);
      if ($('#confirmCancel')) $('#confirmCancel').onclick = () => done(false);
      box.onclick = ev => { if (ev.target === box) done(false); };
    });
  }
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){if($('#confirmModal')&&!$('#confirmModal').classList.contains('hidden')){$('#confirmCancel')?.click();return;}closeModal();}});
  document.addEventListener('change',e=>{
    if(e.target.id==='backgroundFilter'||e.target.id==='bandFilter'||e.target.id==='statusFilter')destinations();
    if((e.target.name==='mouse'||e.target.name==='gear'||e.target.id==='days')&&state.level)updateReadiness();
  });
  document.addEventListener('click',async e=>{
    if(e.target.id==='squadModal'){closeModal();return;}
    const b=e.target.closest('button');if(!b)return;
    if(b.id==='launchDaily')builder('daily');
    if(b.dataset.select)builder(Number(b.dataset.select));
    if(b.id==='cancelBuilder'||b.id==='cancelBuilderFooter')closeModal();
    if(b.id==='refresh'){try{await load();}catch(err){status(err.message,true);}}
    if(b.id==='depart'){
      const c=state.level.config,tokens=[...document.querySelectorAll('[name="mouse"]:checked')].map(e=>e.value),gearItems=[...document.querySelectorAll('[name="gear"]:checked')].map(e=>state.data.equipment[Number(e.value)]).filter(Boolean),equipment=gearItems.map(g=>({kind:g.kind,id:g.id}));
      const crew=state.data.mice.filter(m=>tokens.includes(m.token_id));
      const helpers=crew.filter(m=>m.background===state.level.background);
      const traitPts=crew.reduce((s,m)=>s+Number(m.weighted_trait_power||0)*Number(c.trait_weight||5),0);
      const abilityPts=crew.reduce((s,m)=>s+Number(m.ability_power||0)*Number(c.ability_weight||3),0);
      const gearPts=gearItems.reduce((s,g)=>s+Number(g.level||0)*Number(c.equipment_weight||6),0);
      const mult=helpers.length?1+(Number(c.background_bonus_pct||0)/100):1;
      const crewPower=crew.length?Math.round((100*crew.length+traitPts+abilityPts+gearPts)*mult):0;
      const qualReq=Math.max(1,Number(c.qualified_mice_required||1));
      const qualified=crew.filter(m=>Number(m.highest_trait||0)>=Number(c.min_trait_level||1)&&Number(m.fitness_score||0)>=Number(c.min_fitness||0)&&Number(m.weapons_score||0)>=Number(c.min_weapons||0)&&Number(m.education_score||0)>=Number(c.min_education||0));
      const missing=[];
      if(crew.length<c.min_mice||crew.length>c.max_mice) missing.push(`• Crew Size: Select ${c.min_mice}–${c.max_mice} mice (currently ${crew.length}).`);
      if(crewPower<Number(c.min_crew_power||0)) missing.push(`• Crew Power: Need at least ${number(c.min_crew_power||0)} Mousepower (currently ${number(crewPower)}). Add stronger mice, Genetic Gear, or a Home Terrain match (+${c.background_bonus_pct}%).`);
      if(qualified.length<Math.min(qualReq,c.max_mice)){
        const reqs=[];
        if(c.min_trait_level>1)reqs.push(`Trait Lv ${c.min_trait_level}+`);
        if(c.min_fitness>0)reqs.push(`Fitness ${c.min_fitness}+`);
        if(c.min_weapons>0)reqs.push(`Weapons ${c.min_weapons}+`);
        if(c.min_education>0)reqs.push(`Education ${c.min_education}+`);
        missing.push(`• Qualified Mice: Need ${qualReq} mice meeting ${reqs.join(', ')} (currently ${qualified.length} qualified). Train your mice in the Genesis Lab first.`);
      }
      if(equipment.length>c.equipment_limit) missing.push(`• Gear Limit: Maximum ${c.equipment_limit} items allowed (currently ${equipment.length}).`);
      if(missing.length){
        await mmConfirm({
          eyebrow:'CREW NOT READY · 0 dSPOINC CHARGED',
          title:'Missing Requirements for This Expedition',
          details:missing.join('\n')+'\n\nAdjust your squad or close this window to train in the Genesis Lab.',
          confirmLabel:'Adjust Squad',
          danger:true,
          infoOnly:true
        });
        return;
      }
      const isDaily=!!state.level.is_daily_mystery;
      const daysVal=isDaily?1:Number($('#days').value);
      const bandNum=Number(c.band||c.tier||1);
      const isHazardZone=!isDaily && !!c.hazard_enabled && bandNum>=3 && (Number(c.hazard_chance_pct||0)>0 || Number(c.hazard_gear_chance_pct||0)>0);
      const hasElixirShield=gearItems.some(g=>g.kind==='store' && (Number(g.id)===34 || Number(g.id)===35));
      const ownsShieldElixir=(state.data.equipment||[]).some(g=>g.kind==='store' && (Number(g.id)===34 || Number(g.id)===35) && Number(g.available||0)>0);
      if(isHazardZone){
        const rawAbPct=Number(c.hazard_chance_pct||0), rawGearPct=Number(c.hazard_gear_chance_pct||0);
        const effAbPct=hasElixirShield&&rawAbPct>0?Math.max(1,Math.floor(rawAbPct/2)):rawAbPct;
        const effGearPct=hasElixirShield&&rawGearPct>0?Math.max(1,Math.floor(rawGearPct/2)):rawGearPct;
        const abTarget=c.hazard_ability&&c.hazard_ability!=='AUTO'?c.hazard_ability:'story-matched Ability (AIR, SPELLS, DEF, etc.)';
        const elixirLine=hasElixirShield
          ? `\n\n🧪 Elixir Shield ACTIVE: Your Blue/Red Elixir halved defeat hazard risk (${rawAbPct}% → ${effAbPct}% Ability${rawGearPct?`, ${rawGearPct}% → ${effGearPct}% Gear`:''}).`
          : `\n\n🧪 Elixir Shield Tip: Equipping a Blue or Red Elixir cuts this hazard chance in HALF!${ownsShieldElixir?' You have one available in your inventory — click Cancel to equip it first!':' Click Cancel if you want to prepare your loadout first.'}`;
        const okHaz=await mmConfirm({
          eyebrow:`⚠️ CAUTION · CHAPTER ${bandNum} HIGH-RISK HAZARD ZONE`,
          title:'Warning: Defeat Can Reduce Ability & Gear Levels!',
          details:`If your squad loses in ${c.title}, monsters have a ${effAbPct}% danger chance to reduce ${c.hazard_min_loss||1}–${c.hazard_max_loss||2} levels on a trained ${abTarget}${effGearPct?` (and ${effGearPct}% chance on equipped Genetic Gear)`:''}.\n• Minimum floor is Lv 1 (items are never deleted).\n• Permanent Genesis NFT Traits are 100% immune.\n• Entry fee: ${number(c.entry_cost)} dSPOINC for ${daysVal} day${daysVal===1?'':'s'}.${elixirLine}`,
          confirmLabel:`Brave Hazard & Launch · ${number(c.entry_cost)} dSPOINC`,
          danger:true
        });
        if(!okHaz) return;
      }
      const ok = isHazardZone ? true : await mmConfirm({
        eyebrow: isDaily ? 'DAILY MYSTERY QUEST · 1H WARM-UP' : `${state.level.background} · Chapter ${c.band||c.tier||1}`,
        title: isDaily ? `Launch Daily Mystery with ${tokens.length} ${tokens.length===1?'mouse':'mice'} for 1 hour?` : `Launch ${tokens.length} ${tokens.length===1?'mouse':'mice'} for ${daysVal} day${daysVal===1?'':'s'}?`,
        details: isDaily ? 'Free entry (0 dSPOINC). Drops 50–150 dSPOINC plus rare chances for Green, Blue, or Red Elixir. Selected mice stay reserved for 1 hour.' : `Entry fee: ${number(c.entry_cost)} dSPOINC from your sandbox balance. Selected mice and gear stay reserved until claim or recall.`,
        confirmLabel: isDaily ? 'Confirm Daily Launch · FREE' : `Confirm Launch · ${number(c.entry_cost)} dSPOINC`
      });
      if(ok){
        const payload = isDaily
          ? {action:'depart',daily_mystery:true,tokens,equipment}
          : {action:'depart',level_id:state.level.level_id,version:state.level.version,days:daysVal,tokens,equipment};
        const res = await write(payload);
        if(res) closeModal();
        else await mmConfirm({eyebrow:'EXPEDITION BLOCKED · 0 FEE CHARGED',title:'Could Not Launch Expedition',details:$('#status').textContent||'Please adjust your selection and try again.',confirmLabel:'Back to Squad',danger:true,infoOnly:true});
      }
    }
    if(b.dataset.run){
      if(b.dataset.action==='recall'){
        const ok = await mmConfirm({
          eyebrow: 'ABORT EXPEDITION',
          title: 'Recall expedition early?',
          details: 'You will pay the displayed recall price and return immediately with zero rewards.',
          confirmLabel: 'Confirm Recall',
          danger: true
        });
        if(!ok) return;
      }
      const res = await write({action:b.dataset.action,run_id:b.dataset.run});
      if(b.dataset.action==='claim' && res?.result?.reward){
        const rw = res.result.reward;
        const haz = res.result.hazards_applied || [];
        const lootTxt = (rw.loot||[]).length ? ' · Drops: ' + rw.loot.map(l=>`${l.quantity}× ${l.title}`).join(', ') : '';
        const hazTxt = haz.length ? '\n\n💥 Battle Damage Applied:\n' + haz.map(h=>h.target_type==='genetic'?`• ${h.item_title}: Lv ${h.from_level} → Lv ${h.to_level}`:`• ${h.mouse_name} (${h.ability_key}): Lv ${h.from_level} → Lv ${h.to_level}`).join('\n') : '';
        await mmConfirm({
          eyebrow: haz.length ? 'EXPEDITION SETTLED · BATTLE INJURIES RECORDED' : 'EXPEDITION RETURNED & CLAIMED',
          title: `+${number(rw.dspoinc||0)} dSPOINC Credited!`,
          details: `Your crew returned and all mouse & gear reservations have been released.${lootTxt}${hazTxt}`,
          confirmLabel: haz.length ? 'Understood' : 'Awesome!',
          danger: haz.length > 0
        });
      }
    }
  });
  load().catch(e=>{status(e.message.replaceAll('_',' '),true);if(e.message==='authentication_required')$('#destinations').innerHTML=`<div class="empty"><p>Sign in with Discord to load your own crew.</p><a href="/api/discord-login.php">Discord login →</a><p>Or explore the isolated <a href="?demo=1">practice crew preview</a>.</p></div>`;void loadCommunity();});
})();
