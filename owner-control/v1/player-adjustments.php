<?php
declare(strict_types=1);
define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__.'/../../api/config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.player_adjustment.ui.v1');
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') exit;
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Player adjustments &amp; Gifts</title>
<style>body{font:16px system-ui;background:#111820;color:#fff;margin:2rem}main{max-width:44rem;margin:auto}label{display:block;margin:.9rem 0}input,select,button{font:inherit;padding:.5rem;background:#0e151d;color:#fff;border:1px solid #3c4d5d;border-radius:6px}button{background:#223242;cursor:pointer}button.primary{background:#f6cc65;color:#111820;font-weight:600;border-color:#f6cc65}a{color:#f6cc65}#status{min-height:3rem;padding:.75rem;border-left:3px solid #f6cc65;background:#18232e}.hint{color:#b8c6d2;font-size:.9rem}.picker-row{display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;margin:.5rem 0}</style></head><body><main>
<p><a href="/owner-control/v1/player-profiles.php">← Player Profiles</a> · <a href="/owner-control/v1/index.php">Owner Control</a></p>
<h1>Player adjustments &amp; Gifts</h1><p class="hint">Owner-only player adjustments: dSPOINC, Lab elixirs, general Store items, and Genetic Items (1 copy per gift, max 2 copies owned).</p>
<div class="picker-row"><button id="loadCatalogsBtn" type="button">Load Store &amp; Genetic Catalog Pickers</button><span id="pickerStatus" class="hint"></span></div>
<form id="adjust"><label>Discord user ID <input name="user_id" inputmode="numeric" required pattern="[0-9]{17,20}"></label>
<label>Type <select name="kind"><option value="points">dSPOINC</option><option value="inventory">Elixir inventory (Green/Blue/Red)</option><option value="store_gift">Store Item Gift / Remove (All Catalog Items)</option><option value="genetic_gift">Genetic Item Gift (1 Copy · Max 2 Owned)</option></select></label>
<label>Action (not used for Genetic Item gift) <select name="action"><option value="add">Add</option><option value="remove">Remove</option></select></label>
<label>Elixir (Elixir inventory only) <select name="item_id"><option value="33">Green Elixir (#33)</option><option value="34">Blue Elixir (#34)</option><option value="35">Red Elixir (#35)</option></select></label>
<label>Store Item ID (Store Item Gift only) <input id="storeItemIdInput" name="store_item_id" type="number" min="1" step="1" placeholder="e.g. 59"> <select id="storePicker" hidden></select></label>
<label>Genetic Catalog ID (Genetic Item Gift only) <input id="geneticCatalogIdInput" name="catalog_id" type="number" min="1" step="1" placeholder="e.g. 49"> <select id="geneticPicker" hidden></select></label>
<label>Amount (always 1 for Genetic Item gift) <input name="amount" type="number" min="1" max="1000000000" step="1" required></label>
<label>Reason <input name="reason" minlength="4" maxlength="256" required></label><button type="submit" class="primary">Review and apply</button></form>
<p id="status" role="status" aria-live="polite"></p></main>
<script>
const form=document.getElementById('adjust'), status=document.getElementById('status'), button=form.querySelector('button');let pending=null;
form.addEventListener('input',()=>{pending=null;});form.addEventListener('change',()=>{pending=null;});
form.addEventListener('submit',async event=>{
  event.preventDefault();
  const f=new FormData(form),kind=String(f.get('kind'));
  const userId=String(f.get('user_id')).trim(),reason=String(f.get('reason')).trim();
  let payload, confirmLabel, url;
  if(kind==='points'){
    payload={user_id:userId,action:String(f.get('action')),amount:Number(f.get('amount')),reason};
    confirmLabel=`${payload.action} ${payload.amount} dSPOINC`;
    url='/api/owner-control/v1/player-points-adjust.php';
  }else if(kind==='inventory'){
    payload={user_id:userId,action:String(f.get('action')),item_id:Number(f.get('item_id')),amount:Number(f.get('amount')),reason};
    confirmLabel=`${payload.action} ${payload.amount} elixir item ${payload.item_id}`;
    url='/api/owner-control/v1/player-inventory-adjust.php';
  }else if(kind==='store_gift'){
    payload={user_id:userId,action:String(f.get('action')),item_id:Number(f.get('store_item_id')||f.get('item_id')),amount:Number(f.get('amount')),reason};
    if(!Number.isSafeInteger(payload.item_id)||payload.item_id<1){status.textContent='Enter a valid Store Item ID.';return;}
    confirmLabel=`${payload.action} ${payload.amount} Store item #${payload.item_id}`;
    url='/api/owner-control/v1/player-store-gift.php';
  }else if(kind==='genetic_gift'){
    payload={user_id:userId,catalog_id:Number(f.get('catalog_id')),reason};
    if(!Number.isSafeInteger(payload.catalog_id)||payload.catalog_id<1){status.textContent='Enter a valid Genetic Catalog ID.';return;}
    confirmLabel=`gift 1 Genetic item (catalog #${payload.catalog_id})`;
    url='/api/owner-control/v1/player-genetic-gift.php';
  }else{
    status.textContent='Unsupported adjustment type.';return;
  }
  const fingerprint=JSON.stringify([kind,payload]);
  if(!pending||pending.fingerprint!==fingerprint)pending={fingerprint,key:crypto.randomUUID()};
  if(!confirm(`Apply ${confirmLabel} for ${payload.user_id}?`)){pending=null;return;}
  const requestKey=pending.key;
  const controls=[...form.querySelectorAll('input,select,button')];controls.forEach(control=>control.disabled=true);
  status.textContent='Submitting…';
  try{
    const csrf=await fetch('/api/owner-control/v1/player-adjustment-csrf.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:kind})});
    const c=await csrf.json();
    if(!csrf.ok||!c.success)throw Error('Authorization unavailable');
    const response=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':c.csrf_token},body:JSON.stringify({...payload,idempotency_key:requestKey})});
    const data=await response.json();
    if(!response.ok||!data.success)throw Error(data.error||'Adjustment failed');
    const extra=data.result.genetic_item_id?`; genetic_item_id: ${data.result.genetic_item_id}`:'';
    status.textContent=`Saved. Before: ${data.result.before}; after: ${data.result.after}; audit: ${data.result.audit_id}${extra}.`;
    pending=null;
  }catch(e){
    status.textContent='Not confirmed: '+e.message+'. Retry unchanged to reuse the request key.';
  }finally{
    controls.forEach(control=>control.disabled=false);
  }
});
const loadCatalogsBtn=document.getElementById('loadCatalogsBtn'),pickerStatus=document.getElementById('pickerStatus'),storePicker=document.getElementById('storePicker'),geneticPicker=document.getElementById('geneticPicker'),storeItemIdInput=document.getElementById('storeItemIdInput'),geneticCatalogIdInput=document.getElementById('geneticCatalogIdInput');
if(loadCatalogsBtn&&loadCatalogsBtn!==status&&typeof loadCatalogsBtn.addEventListener==='function'){
  loadCatalogsBtn.addEventListener('click',async()=>{
    loadCatalogsBtn.disabled=true;
    if(pickerStatus&&pickerStatus!==status)pickerStatus.textContent='Loading Store & Genetic catalogs…';
    try{
      const [sr,gr]=await Promise.all([
        fetch('/api/owner-control/v1/store/items.php?status=active&limit=200',{credentials:'same-origin',cache:'no-store'}),
        fetch('/api/owner-control/v1/genetic/items.php?limit=200',{credentials:'same-origin',cache:'no-store'})
      ]);
      const sb=await sr.json().catch(()=>null),gb=await gr.json().catch(()=>null);
      let loaded=[];
      if(sr.ok&&sb&&sb.success&&Array.isArray(sb.items)&&storePicker&&storePicker!==status){
        const opts=[new Option('Select Store item…','')];
        sb.items.forEach(it=>opts.push(new Option(`#${it.item_id} · ${it.item_name} (${Number(it.price).toLocaleString('en-US')} dSPOINC)`,String(it.item_id))));
        storePicker.replaceChildren(...opts);storePicker.hidden=false;loaded.push(`${sb.items.length} Store items`);
      }
      if(gr.ok&&gb&&gb.success&&Array.isArray(gb.items)&&geneticPicker&&geneticPicker!==status){
        const activeGenetic=gb.items.filter(it=>it.is_active);
        const opts=[new Option('Select active Genetic item…','')];
        activeGenetic.forEach(it=>opts.push(new Option(`#${it.catalog_id} · ${it.display_title} (${it.trait_type})`,String(it.catalog_id))));
        geneticPicker.replaceChildren(...opts);geneticPicker.hidden=false;loaded.push(`${activeGenetic.length} active Genetic items`);
      }
      if(pickerStatus&&pickerStatus!==status)pickerStatus.textContent=loaded.length?`Loaded ${loaded.join(' + ')}.`:'Catalog read gates are disabled; type numeric IDs directly.';
    }catch(err){
      if(pickerStatus&&pickerStatus!==status)pickerStatus.textContent='Catalog picker load failed.';
    }finally{
      loadCatalogsBtn.disabled=false;
    }
  });
  if(storePicker&&storePicker!==status&&typeof storePicker.addEventListener==='function'){
    storePicker.addEventListener('change',()=>{if(storePicker.value&&storeItemIdInput&&storeItemIdInput!==status){storeItemIdInput.value=storePicker.value;pending=null;}});
  }
  if(geneticPicker&&geneticPicker!==status&&typeof geneticPicker.addEventListener==='function'){
    geneticPicker.addEventListener('change',()=>{if(geneticPicker.value&&geneticCatalogIdInput&&geneticCatalogIdInput!==status){geneticCatalogIdInput.value=geneticPicker.value;pending=null;}});
  }
}
</script></body></html>
