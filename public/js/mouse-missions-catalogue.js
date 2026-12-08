/* Public catalogue is static and read-only. Gameplay APIs are never called. */
(()=>{
  'use strict';
  const search=document.getElementById('destinationSearch'),filter=document.getElementById('backgroundFilter');
  const count=document.getElementById('catalogueCount'),empty=document.getElementById('catalogueEmpty');
  const cards=[...document.querySelectorAll('#destinations .destination')];
  if(!search||!filter||!count||!empty)return;
  /** Filter existing cards without touching mission configuration or player data. */
  function update(){
    const query=search.value.trim().toLocaleLowerCase(),selected=filter.value;let visible=0;
    for(const card of cards){const matches=(!selected||card.dataset.background===selected)&&(!query||card.textContent.toLocaleLowerCase().includes(query));card.hidden=!matches;if(matches)visible++;}
    count.textContent=visible===cards.length?`${visible} destinations to explore`:`${visible} of ${cards.length} destinations`;
    empty.hidden=visible!==0;
  }
  search.addEventListener('input',update);filter.addEventListener('change',update);update();
})();
