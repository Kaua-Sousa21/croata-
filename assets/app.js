'use strict';
// One accessible menu for the desktop header and the mobile bottom bar.
const drawer=document.getElementById('portal-menu');
const menuButtons=Array.from(document.querySelectorAll('[data-menu-open]'));
let menuOpener=null;
function setMenuOpen(open){
  if(!drawer)return;
  menuButtons.forEach(button=>button.setAttribute('aria-expanded',String(open)));
  document.body.classList.toggle('menu-open',open);
}
if(drawer){
  for(const button of menuButtons)button.addEventListener('click',()=>{
    menuOpener=button;
    if(!drawer.open){drawer.showModal();setMenuOpen(true);drawer.querySelector('[data-menu-close]')?.focus();}
  });
  drawer.querySelector('[data-menu-close]')?.addEventListener('click',()=>drawer.close());
  drawer.addEventListener('click',event=>{if(event.target===drawer)drawer.close();});
  drawer.addEventListener('close',()=>{setMenuOpen(false);menuOpener?.focus();menuOpener=null;});
}
// Mobile filter disclosure. Without JS the form remains available.
const filterPanel=document.querySelector('[data-filter-panel]');
if(filterPanel){
  const toggle=filterPanel.querySelector('.filter-toggle');
  const form=filterPanel.querySelector('.filter-form');
  const mobile=window.matchMedia('(max-width:900px)');
  function showFilters(open){
    filterPanel.toggleAttribute('data-collapsed',!open);
    toggle.setAttribute('aria-expanded',String(open));
  }
  filterPanel.setAttribute('data-filter-ready','');
  const reset=()=>showFilters(!mobile.matches||form.dataset.filterActive==='1');
  reset();
  toggle.addEventListener('click',()=>showFilters(filterPanel.hasAttribute('data-collapsed')));
  mobile.addEventListener('change',reset);
}
document.querySelectorAll('form[data-confirm]').forEach(form => {
  form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  });
});
document.querySelectorAll('.share-button').forEach(button => {
  button.addEventListener('click', async () => {
    const url = location.href;
    try {
      if (navigator.share) await navigator.share({ title: document.title, url });
      else if (navigator.clipboard) { await navigator.clipboard.writeText(url); button.textContent = 'Link copiado!'; }
      else window.prompt('Copie o link da vaga:', url);
    } catch (error) {
      if (error.name !== 'AbortError') window.prompt('Copie o link da vaga:', url);
    }
  });
});


// Password visibility controls, generated only when JavaScript is available.
// Password values are never stored, printed or transmitted by this feature.
document.querySelectorAll('input[type="password"]').forEach((input,index)=>{
  if(input.closest('.password-control'))return;
  if(!input.id)input.id='password-field-'+(index+1);
  const wrapper=document.createElement('span');
  wrapper.className='password-control';
  const label=input.closest('label');
  if(label){
    // Keep the toggle outside the label, with an explicit label association.
    const field=document.createElement('div');
    field.className='password-field'+(label.classList.contains('full')?' full':'');
    label.before(field);field.append(label);label.htmlFor=input.id;
    const help=Array.from(label.querySelectorAll('small'));
    field.append(wrapper);wrapper.append(input);
    help.forEach((item,i)=>{
      field.append(item);
      if(item.textContent.trim()){
        if(!item.id)item.id=input.id+'-help-'+i;
        const prior=input.getAttribute('aria-describedby');
        input.setAttribute('aria-describedby',prior?prior+' '+item.id:item.id);
      }
    });
  }else{
    input.before(wrapper);wrapper.append(input);
  }
  const button=document.createElement('button');
  button.type='button';button.className='password-toggle';
  button.setAttribute('aria-controls',input.id);
  const eye='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
  const eyeOff='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10 10a3 3 0 0 0 4 4M6.4 6.4C3.8 8.2 2 12 2 12s3.6 7 10 7c1.8 0 3.4-.5 4.8-1.2M10 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a18 18 0 0 1-2.5 3.5"/></svg>';
  function setVisible(visible){
    input.type=visible?'text':'password';
    button.setAttribute('aria-pressed',String(visible));
    button.setAttribute('aria-label',visible?'Ocultar senha':'Mostrar senha');
    button.title=visible?'Ocultar senha':'Mostrar senha';
    button.innerHTML=visible?eyeOff:eye;
  }
  setVisible(false);
  wrapper.append(button);
  button.addEventListener('click',event=>{event.preventDefault();setVisible(input.type==='password');});
  input.form?.addEventListener('submit',()=>setVisible(false));
  document.addEventListener('visibilitychange',()=>{if(document.hidden)setVisible(false);});
});

// Apenas IDs de vagas, não dados pessoais, são armazenados neste dispositivo.
const favoritesKey='croata-plus-favorites-v1';
function getFavorites(){
  try{
    const raw=JSON.parse(localStorage.getItem(favoritesKey)||'[]');
    return Array.isArray(raw)?[...new Set(raw.map(Number).filter(id=>Number.isSafeInteger(id)&&id>0))].slice(0,50):[];
  }catch{return [];}
}
function updateFavoriteUI(){
  const ids=getFavorites();
  document.querySelectorAll('[data-favorite]').forEach(button=>{
    const active=ids.includes(Number(button.dataset.favorite));
    button.setAttribute('aria-pressed',String(active));
    button.setAttribute('aria-label',active?'Remover vaga salva':'Salvar vaga');
    button.title=active?'Remover vaga salva':'Salvar vaga';
  });
  document.querySelectorAll('[data-favorites-link]').forEach(link=>{
    const url=new URL(link.getAttribute('href'),location.href);
    if(ids.length)url.searchParams.set('ids',ids.join(','));
    else url.searchParams.delete('ids');
    link.href=url.href;
  });
}
document.querySelectorAll('[data-favorite]').forEach(button=>button.addEventListener('click',()=>{
  const id=Number(button.dataset.favorite);
  if(!Number.isSafeInteger(id)||id<1)return;
  let ids=getFavorites();
  if(ids.includes(id))ids=ids.filter(x=>x!==id);
  else{
    if(ids.length>=50){window.alert('Você pode salvar até 50 vagas neste navegador.');return;}
    ids.push(id);
  }
  try{localStorage.setItem(favoritesKey,JSON.stringify(ids));updateFavoriteUI();}
  catch{window.alert('Não foi possível salvar neste navegador.');}
}));
updateFavoriteUI();
window.addEventListener('storage',event=>{if(event.key===favoritesKey)updateFavoriteUI();});
document.querySelector('[data-copy-receipt]')?.addEventListener('click',async event=>{
  const code=document.getElementById('receipt-code')?.textContent;
  try{await navigator.clipboard.writeText(code);event.target.textContent='Código copiado';}
  catch{window.alert('Selecione e copie manualmente o código do comprovante.');}
});
document.querySelectorAll('input[type=tel]').forEach(input=>{
  input.setAttribute('inputmode','tel');input.setAttribute('autocomplete','tel');
  input.addEventListener('blur',()=>{
    let value=input.value.replace(/\D/g,'');
    if(value.length>=12&&value.startsWith('55'))value=value.slice(2);
    if(value.length===10||value.length===11)input.value='('+value.slice(0,2)+') '+value.slice(2,-4)+'-'+value.slice(-4);
  });
});
