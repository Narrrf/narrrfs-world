<?php
declare(strict_types=1);

// This page is a gated owner workspace. Every read, save and upload repeats
// server-side authorization; browser controls never confer authority.
define('NARRRFS_SESSION_READ_ONLY', true);
require_once __DIR__ . '/../../api/config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.partner_management.ui.v1');

$writeEnabled = getenv('NARRRFS_OWNER_PARTNER_MANAGEMENT_WRITE_ENABLED') === '1';
$uploadEnabled = getenv('NARRRFS_OWNER_PARTNER_MANAGEMENT_UPLOAD_ENABLED') === '1';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'HEAD') { exit; }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Owner Control — Partner Management</title>
<style>
:root{color-scheme:dark;font-family:system-ui,sans-serif}body{margin:0;background:#111820;color:#f4f7fb;padding:24px;line-height:1.45}main{max-width:1180px;margin:auto}a{color:#f6cc65}.lede,.meta{color:#b8c6d2}.nav{margin-bottom:14px}.summary,.cards,.form-grid{display:grid;gap:12px}.summary{grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin:16px 0}.cards{grid-template-columns:repeat(auto-fit,minmax(260px,1fr));margin-top:18px}.stat,.panel,.card{background:#18232e;border:1px solid #33404c;border-radius:10px;padding:13px}.stat strong{display:block;font-size:1.35rem;color:#f6cc65}.toolbar,.actions,.upload-row{display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin:16px 0}.toolbar label,.form-grid label{display:flex;flex-direction:column;gap:4px;color:#b8c6d2;font-size:.9rem}.form-grid{grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}.full{grid-column:1/-1}input,select,textarea,button{font:inherit;padding:8px 10px;border-radius:8px;border:1px solid #3c4d5d;background:#0e151d;color:#f4f7fb}button{cursor:pointer;background:#223242;border-color:#496075}button.primary{background:#f6cc65;color:#111820;border-color:#f6cc65;font-weight:650}button:disabled{opacity:.55;cursor:not-allowed}#status{min-height:1.4em;padding:11px 14px;border-left:3px solid #f6cc65;background:#18232e;border-radius:6px}.card{padding:0;overflow:hidden}.media,.fallback{display:grid;place-items:center;width:100%;height:145px;background:#0d141c;color:#8da0b2;object-fit:contain}.copy{padding:14px;display:flex;flex-direction:column;gap:7px;flex:1}.copy h2{margin:0;font-size:1.05rem}.badge{display:inline-block;width:fit-content;padding:2px 8px;border-radius:999px;font-size:.78rem;font-weight:650}.active{background:#194d33;color:#9cf2bf}.inactive{background:#4a2328;color:#f8b4bc}.featured{background:#5b4720;color:#fde29a}.asset-list{margin:0;padding-left:18px}.asset-list button{padding:3px 7px;margin-left:4px;font-size:.8rem}
</style>
</head>
<body><main>
<p class="nav"><a href="/owner-control/v1/index.php">← Owner Control</a> · <a href="/owner-control/v1/player-adjustments.php">Player Adjustments &amp; Gifts</a></p>
<h1>Partner Management</h1>
<p class="lede">Owner-only presentation workspace for <code>tbl_partners</code>. Create or edit partner records, set live visibility, and attach reviewed logo, banner, gallery image, MP4 or WebM media. It never changes rewards, balances or partner credentials.</p>
<section class="summary" aria-label="Partner catalog summary"><div class="stat">Total<strong id="statTotal">—</strong></div><div class="stat">Active<strong id="statActive">—</strong></div><div class="stat">Inactive<strong id="statInactive">—</strong></div><div class="stat">Featured<strong id="statFeatured">—</strong></div></section>
<div class="toolbar"><label>Search<input id="search" type="search" maxlength="120" placeholder="Name, slug or type"></label><label>Status<select id="filter"><option value="all">All partners</option><option value="active">Active only</option><option value="inactive">Inactive only</option></select></label><button id="reload" type="button">Reload</button><?php if ($writeEnabled): ?><button id="newPartner" class="primary" type="button">+ New Partner</button><?php endif; ?></div>
<p id="status" role="status" aria-live="polite">Loading Partner catalog…</p>
<?php if ($writeEnabled): ?>
<section id="editor" class="panel" hidden><h2 id="editorTitle">Create Partner</h2><form id="partnerForm"><div class="form-grid">
<label>Partner ID<input id="partnerId" readonly value="New (Auto)"></label><label>Name *<input id="partnerName" maxlength="160" required></label><label>Slug *<input id="partnerSlug" maxlength="160" required></label><label>Type *<input id="partnerType" maxlength="80" placeholder="Game, community, brand…" required></label><label>Display order<input id="displayOrder" type="number" min="0" max="100000" value="0" required></label><label>Visibility<select id="isActive"><option value="1">Active (public)</option><option value="0">Inactive (hidden)</option></select></label><label>Featured<select id="isFeatured"><option value="0">No</option><option value="1">Yes</option></select></label>
<label class="full">Short description *<textarea id="shortDescription" rows="2" maxlength="600" required></textarea></label><label class="full">Long description<textarea id="longDescription" rows="12" maxlength="5000"></textarea></label><label>Website URL (HTTPS)<input id="websiteUrl" type="url" maxlength="500" placeholder="https://…"></label><label>Discord URL (HTTPS)<input id="discordUrl" type="url" maxlength="500" placeholder="https://…"></label><label>Twitter/X URL (HTTPS)<input id="twitterUrl" type="url" maxlength="500" placeholder="https://…"></label><label>YouTube URL (HTTPS)<input id="youtubeUrl" type="url" maxlength="500" placeholder="https://…"></label><label class="full">Additional information<textarea id="additionalInfo" rows="2" maxlength="2000"></textarea></label>
</div><div class="actions"><button class="primary" type="submit">Save Partner</button><button id="cancelEdit" type="button">Cancel</button></div></form>
<?php if ($uploadEnabled): ?><div id="mediaControls" class="panel" hidden><h3>Attach media to this revision</h3><p class="meta">Save the partner first. Logo and banner accept images; gallery accepts image, MP4 or WebM. Each upload writes a new audited partner revision.</p><div class="upload-row"><label>Logo<input id="logoFile" type="file" accept="image/png,image/jpeg,image/gif,image/webp"></label><button data-slot="logo" type="button" class="upload">Upload Logo</button><label>Banner<input id="bannerFile" type="file" accept="image/png,image/jpeg,image/gif,image/webp"></label><button data-slot="banner" type="button" class="upload">Upload Banner</button><label>Gallery<input id="galleryFile" type="file" accept="image/png,image/jpeg,image/gif,image/webp,video/mp4,video/webm"></label><button data-slot="gallery" type="button" class="upload">Upload Gallery Asset</button></div></div><?php endif; ?>
</section><?php endif; ?>
<section id="intakePanel" class="panel">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
    <div>
      <h2 style="margin:0 0 4px">📩 2027 Partner Intake Form</h2>
      <p class="meta" style="margin:0">Invite-only public form at <code>/partner-apply.html</code>. Keep disabled when not actively collecting updates.</p>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <span id="intakeBadge" class="badge inactive">🔒 CLOSED</span>
      <?php if ($writeEnabled): ?><button id="toggleIntakeBtn" type="button" class="primary">Enable Form</button><?php endif; ?>
      <button id="copyIntakeLinkBtn" type="button">📋 Copy Form Link</button>
    </div>
  </div>
  <div id="submissionsWrap" style="margin-top:14px"></div>
</section>
<section id="cards" class="cards" aria-label="Partners"></section>
</main><script>
'use strict';
const writeEnabled=<?= $writeEnabled?'true':'false' ?>, uploadEnabled=<?= $uploadEnabled?'true':'false' ?>;
const $=id=>document.getElementById(id), statusEl=$('status'), cardsEl=$('cards');
let records=[], submissions=[], intakeEnabled=false, editing=null, importingSubmission=null, saveKey=null, preserveLegacyAdditionalInfo=false;
const randomKey=()=>{const b=new Uint8Array(18);crypto.getRandomValues(b);return Array.from(b,x=>x.toString(16).padStart(2,'0')).join('')};
const text=(v)=>String(v??'');
function partnerImage(filename){return filename?'/img/partners/'+encodeURIComponent(filename):''}
function add(el,tag,value){const n=document.createElement(tag);n.textContent=value;el.append(n);return n}
function setStatus(value){statusEl.textContent=value}
async function load(){setStatus('Loading Partner catalog…');const p=new URLSearchParams({search:$('search').value.trim(),status:$('filter').value,include_intake:'1'});const r=await fetch('/api/owner-control/v1/partners.php?'+p,{credentials:'same-origin'});const b=await r.json();if(!r.ok||b.success!==true)throw new Error(b.error||'partner_list_unavailable');records=b.partners;intakeEnabled=b.intake_enabled===true;submissions=Array.isArray(b.submissions)?b.submissions:[];for(const k of ['total','active','inactive','featured'])$('stat'+k[0].toUpperCase()+k.slice(1)).textContent=String(b.summary[k]??0);renderIntake();render();setStatus(`Loaded ${records.length} Partner record(s) · Intake ${intakeEnabled?'OPEN':'CLOSED'}.`)}
function renderIntake(){
  const badge=$('intakeBadge'), toggleBtn=$('toggleIntakeBtn'), wrap=$('submissionsWrap');
  if(badge){badge.textContent=intakeEnabled?'🟢 OPEN (Partners can submit)':'🔒 CLOSED (Form disabled)';badge.className='badge '+(intakeEnabled?'active':'inactive');}
  if(toggleBtn){toggleBtn.textContent=intakeEnabled?'Disable Form':'Enable Form';}
  if(!wrap)return;
  wrap.replaceChildren();
  const pending=submissions.filter(s=>s.status==='pending');
  if(!pending.length){add(wrap,'p','No pending 2027 partner submissions right now.').className='meta';return;}
  add(wrap,'p',`${pending.length} pending 2027 submission(s) waiting for review:`).className='meta';
  for(const s of pending){
    const box=document.createElement('div');
    box.style.cssText='margin-top:10px;padding:12px 14px;border:1px solid rgba(56,189,248,.35);border-radius:10px;background:rgba(2,6,23,.55);display:flex;flex-wrap:wrap;justify-content:space-between;gap:12px;align-items:center';
    const info=document.createElement('div');
    add(info,'strong',`#${s.submission_id} · ${s.partner_name} (${s.partner_type})`);
    add(info,'p',`${s.short_description}${s.contact_handle?' · Contact: '+s.contact_handle:''}`).className='meta';
    const mediaBits=[];
    if(s.logo_filename)mediaBits.push('Logo ✓');
    if(s.banner_filename)mediaBits.push('Banner ✓');
    if(Array.isArray(s.gallery_images)&&s.gallery_images.length)mediaBits.push(`Gallery (${s.gallery_images.length})`);
    if(mediaBits.length)add(info,'p','Media: '+mediaBits.join(' · ')).className='meta';
    box.append(info);
    if(writeEnabled){
      const btns=document.createElement('div');btns.style.cssText='display:flex;gap:8px;flex-wrap:wrap';
      const imp=add(btns,'button','📥 Load into Editor');imp.type='button';imp.className='primary';
      imp.addEventListener('click',()=>openSubmissionInEditor(s));
      const arch=add(btns,'button','🗑️ Archive');arch.type='button';
      arch.addEventListener('click',()=>updateSubmissionStatus(s.submission_id,'archived'));
      box.append(btns);
    }
    wrap.append(box);
  }
}
function openSubmissionInEditor(s){
  importingSubmission=s;
  openEditor({
    id:null, edit_fingerprint:null, partner_name:s.partner_name, partner_slug:s.partner_slug,
    partner_type:s.partner_type, display_order:0, is_active:true, is_featured:false,
    short_description:s.short_description, long_description:s.long_description,
    website_url:s.website_url, discord_url:s.discord_url, twitter_url:s.twitter_url, youtube_url:s.youtube_url,
    additional_info:s.additional_info, logo_filename:s.logo_filename, banner_filename:s.banner_filename,
    gallery_images:Array.isArray(s.gallery_images)?s.gallery_images:[]
  }, true);
}
async function updateSubmissionStatus(submissionId, status, approvedPartnerId=null){
  const token=await csrf('save');
  const r=await fetch('/api/owner-control/v1/partner-save.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({action:'update_submission_status',submission_id:submissionId,status,approved_partner_id:approvedPartnerId})});
  const b=await r.json();
  if(!r.ok||b.success!==true)throw new Error(b.error||'submission_update_failed');
  await load();
}
function render(){cardsEl.replaceChildren();for(const p of records){const card=document.createElement('article');card.className='card';const image=partnerImage(p.logo_filename||p.banner_filename);if(image){const img=document.createElement('img');img.className='media';img.src=image;img.alt='';img.addEventListener('error',()=>img.replaceWith(Object.assign(document.createElement('p'),{className:'fallback',textContent:'Media unavailable'})),{once:true});card.append(img)}else add(card,'p','No logo or banner').className='fallback';const copy=document.createElement('div');copy.className='copy';add(copy,'h2','#'+p.id+' · '+p.partner_name);const badges=document.createElement('div');for(const pair of [[p.is_active,'active','ACTIVE','INACTIVE'],[p.is_featured,'featured','FEATURED','']]){if(pair[3]&&!pair[0])continue;const s=add(badges,'span',pair[0]?pair[2]:pair[3]);s.className='badge '+(pair[0]?pair[1]:'inactive')}copy.append(badges);add(copy,'p',p.partner_type+' · '+p.partner_slug).className='meta';add(copy,'p',p.short_description).className='meta';const assets=Array.isArray(p.gallery_images)?p.gallery_images:[];if(assets.length){const ul=document.createElement('ul');ul.className='asset-list';for(const a of assets)add(ul,'li',a.type==='youtube'?'YouTube '+a.video_id:'Gallery '+a.filename);copy.append(ul)}if(writeEnabled){const actions=document.createElement('div');actions.className='actions';const edit=add(actions,'button','Edit');edit.type='button';edit.addEventListener('click',()=>openEditor(p));copy.append(actions)}card.append(copy);cardsEl.append(card)}}
function field(id){return id==='additionalInfo'&&preserveLegacyAdditionalInfo?text(editing?.additional_info):$(id).value.trim()} function setField(id,v){const value=text(v),el=$(id);if(id==='additionalInfo'){preserveLegacyAdditionalInfo=value.length>2000;if(preserveLegacyAdditionalInfo)el.removeAttribute('maxlength');else el.maxLength=2000}el.value=value}
function openEditor(p, isImport=false){if(!isImport)importingSubmission=null;const existingId=p?.id||null;editing=existingId?p:null;saveKey=null;$('editor').hidden=false;$('editorTitle').textContent=existingId?'Edit Partner':(isImport?`Import Submission #${importingSubmission.submission_id}`:'Create Partner');$('partnerId').value=existingId?String(existingId):'New (Auto)';setField('partnerName',p?.partner_name);setField('partnerSlug',p?.partner_slug);setField('partnerType',p?.partner_type);setField('displayOrder',p?.display_order??0);setField('isActive',p?.is_active?'1':'0');setField('isFeatured',p?.is_featured?'1':'0');setField('shortDescription',p?.short_description);setField('longDescription',p?.long_description);setField('websiteUrl',p?.website_url);setField('discordUrl',p?.discord_url);setField('twitterUrl',p?.twitter_url);setField('youtubeUrl',p?.youtube_url);setField('additionalInfo',p?.additional_info);if($('mediaControls'))$('mediaControls').hidden=!existingId;window.scrollTo({top:$('editor').offsetTop,behavior:'smooth'})}
function payload(){const src=editing||importingSubmission;return {id:editing?.id,expected_fingerprint:editing?.edit_fingerprint,idempotency_key:saveKey||(saveKey=randomKey()),partner_name:field('partnerName'),partner_slug:field('partnerSlug'),partner_type:field('partnerType'),display_order:Number($('displayOrder').value),is_active:$('isActive').value==='1',is_featured:$('isFeatured').value==='1',short_description:field('shortDescription'),long_description:field('longDescription'),website_url:field('websiteUrl'),discord_url:field('discordUrl'),twitter_url:field('twitterUrl'),youtube_url:field('youtubeUrl'),additional_info:field('additionalInfo'),logo_filename:src?.logo_filename||'',banner_filename:src?.banner_filename||'',gallery_items:src?.gallery_images||[]}}
async function csrf(action){const r=await fetch('/api/owner-control/v1/partner-csrf.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({action})});const b=await r.json();if(!r.ok||b.success!==true)throw new Error(b.error||'csrf_unavailable');return b.csrf_token}
if($('copyIntakeLinkBtn')){$('copyIntakeLinkBtn').addEventListener('click',async()=>{const isLocal=/^(localhost|127\.0\.0\.1)$/.test(location.hostname);const url=location.origin+(isLocal?'/public/partner-apply.html':'/partner-apply.html');try{await navigator.clipboard.writeText(url);setStatus('Copied partner form link: '+url);}catch{setStatus('Partner form link: '+url);}})}
if(writeEnabled&&$('toggleIntakeBtn')){$('toggleIntakeBtn').addEventListener('click',async()=>{const next=!intakeEnabled;$('toggleIntakeBtn').disabled=true;setStatus((next?'Opening':'Closing')+' 2027 partner intake form…');try{const token=await csrf('save');const r=await fetch('/api/owner-control/v1/partner-save.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify({action:'set_intake_enabled',enabled:next})});const b=await r.json();if(!r.ok||b.success!==true)throw new Error(b.error||'intake_toggle_failed');await load();}catch(err){setStatus('Toggle failed: '+err.message)}finally{$('toggleIntakeBtn').disabled=false}})}
if(writeEnabled){$('newPartner').addEventListener('click',()=>openEditor(null));$('cancelEdit').addEventListener('click',()=>{$('editor').hidden=true;editing=null;importingSubmission=null;saveKey=null});$('partnerForm').addEventListener('submit',async e=>{e.preventDefault();const creating=editing===null;const activeImport=importingSubmission;setStatus('Saving Partner…');try{const token=await csrf('save');const r=await fetch('/api/owner-control/v1/partner-save.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':token},body:JSON.stringify(payload())});const b=await r.json();if(!r.ok||b.success!==true)throw new Error(b.error||'partner_save_failed');if(activeImport?.submission_id){await updateSubmissionStatus(activeImport.submission_id,'approved',b.partner.id).catch(()=>{});importingSubmission=null;}editing=b.partner;saveKey=null;if(creating&&$('filter').value!=='all')$('filter').value='all';setStatus(`Saved ${b.partner.partner_name}; audit ${b.audit_id}${b.replayed?' (replayed)':''}.`);await load();openEditor(records.find(x=>x.id===b.partner.id)||b.partner)}catch(err){setStatus(err.message==='partner_conflict'?'Not saved: a Partner already uses this name or slug. Reload or edit that record instead.':'Not saved: '+err.message)}});for(const button of document.querySelectorAll('.upload'))button.addEventListener('click',async()=>{const slot=button.dataset.slot;const input=$(slot+'File');if(!editing||!input.files?.[0]){setStatus('Choose a file after saving the Partner first.');return}button.disabled=true;setStatus('Uploading '+slot+' media…');try{const token=await csrf('media_upload'), fd=new FormData();fd.append('partner_id',String(editing.id));fd.append('expected_fingerprint',editing.edit_fingerprint);fd.append('idempotency_key',randomKey());fd.append('slot',slot);fd.append('media',input.files[0]);const r=await fetch('/api/owner-control/v1/partner-media-upload.php',{method:'POST',credentials:'same-origin',headers:{'X-CSRF-Token':token},body:fd});const b=await r.json();if(!r.ok||b.success!==true)throw new Error(b.error||'partner_media_upload_failed');editing=b.partner;input.value='';setStatus('Uploaded and attached '+b.filename+'; audit '+b.audit_id+'.');await load();openEditor(records.find(x=>x.id===b.partner.id)||b.partner)}catch(err){setStatus('Not uploaded: '+err.message)}finally{button.disabled=false}})}
if(writeEnabled){$('additionalInfo').addEventListener('input',()=>{preserveLegacyAdditionalInfo=false})}
$('reload').addEventListener('click',()=>load().catch(e=>setStatus('Unavailable: '+e.message)));let searchTimer; $('search').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>$('reload').click(),250)});$('filter').addEventListener('change',()=>$('reload').click());load().catch(e=>setStatus('Unavailable: '+e.message));
</script></body></html>
