'use strict';
(() => {
  if(document.querySelector('input[name=apply_token]')&&document.querySelector('.flash.error,.alert.error')){
    const alert=document.querySelector('.flash.error,.alert.error');alert.setAttribute('tabindex','-1');alert.focus();
  }
  // Upload feedback and submit affordance. Server remains the source of validation.
  document.querySelectorAll('input[type=file][name=cv]').forEach(input => {
    const box=input.closest('[data-drop-target]')||input.closest('label'),out=box?.querySelector('.file-feedback'),remove=box?.querySelector('.remove-upload');
    if(!box)return;
    const refresh=()=>{
      const f=input.files?.[0], selected=input.form?.querySelector('[name=cv_selected]');
      if(selected)selected.value=f?'1':'0';
      if(out)out.textContent=f?f.name+' · '+(f.size/1024/1024).toFixed(2)+' MB':'Nenhum arquivo selecionado.';
      input.setCustomValidity(f&&(f.size>5*1024*1024||f.size===0||!f.name.toLowerCase().endsWith('.pdf'))?'Selecione um PDF válido de até 5 MB.':'');
      if(remove)remove.hidden=!f;
    };
    input.addEventListener('change',refresh);refresh();
    remove?.addEventListener('click',()=>{input.value='';refresh();input.focus();});
    if(box.hasAttribute('data-drop-target')){
      box.addEventListener('dragover',e=>{if(e.dataTransfer?.types.includes('Files')){e.preventDefault();box.classList.add('is-dragging');}});
      box.addEventListener('dragleave',()=>box.classList.remove('is-dragging'));
      box.addEventListener('drop',e=>{e.preventDefault();box.classList.remove('is-dragging');
        const files=e.dataTransfer?.files;if(files?.length!==1){if(out)out.textContent='Selecione um único PDF.';return;}
        try{input.files=files;refresh();input.reportValidity();}catch{if(out)out.textContent='Use o botão para selecionar o PDF.';}
      });
    }
  });
  document.querySelectorAll('form').forEach(form=>{
    if(form.querySelector('input[name=action][value=apply]')){
      let inFlight=false;
      form.addEventListener('submit',event=>{
        if(inFlight){event.preventDefault();return;}
        if(event.defaultPrevented)return;
        inFlight=true;form.setAttribute('aria-busy','true');
        const button=form.querySelector('button.btn.full');if(button){button.textContent='Enviando candidatura…';button.setAttribute('aria-disabled','true');}
      });
      window.addEventListener('pageshow',()=>{inFlight=false;form.removeAttribute('aria-busy');const b=form.querySelector('button.btn.full');if(b){b.textContent='Enviar candidatura →';b.removeAttribute('aria-disabled');}});
    }
  });
  const search=document.querySelector('form.search');
  if(search){
    // Consultas salvas apenas por opção explícita, não por padrão.
    const toggle=document.querySelector('[data-search-history]'),clear=document.querySelector('[data-clear-search]');
    const list=document.querySelector('#job-suggestions');
    try{
      if(toggle)toggle.checked=localStorage.getItem('croata-search-enabled')==='1';
      if(toggle?.checked&&list){const saved=JSON.parse(localStorage.getItem('croata-search-history')||'[]');if(Array.isArray(saved))saved.slice(0,8).forEach(v=>{if(typeof v==='string'){const opt=document.createElement('option');opt.value=v;list.appendChild(opt);}});}
      toggle?.addEventListener('change',()=>{if(toggle.checked)localStorage.setItem('croata-search-enabled','1');else{localStorage.removeItem('croata-search-enabled');localStorage.removeItem('croata-search-history');}});
      clear?.addEventListener('click',()=>{localStorage.removeItem('croata-search-history');if(toggle){toggle.checked=false;localStorage.removeItem('croata-search-enabled');}location.reload();});
      search.addEventListener('submit',()=>{if(!toggle?.checked)return;const q=search.querySelector('[name=q]')?.value.trim();if(!q)return;try{const old=JSON.parse(localStorage.getItem('croata-search-history')||'[]');localStorage.setItem('croata-search-history',JSON.stringify([q,...(Array.isArray(old)?old.filter(v=>v!==q):[])].slice(0,8)));}catch{}});
    }catch{}
  }
  document.querySelectorAll('[data-sidebar-toggle]').forEach(b=>b.addEventListener('click',()=>{const aside=b.closest('.side-nav');aside?.classList.toggle('is-collapsed');b.setAttribute('aria-expanded',aside?.classList.contains('is-collapsed')?'false':'true');}));
  document.querySelectorAll('[data-share-job]').forEach(b=>b.addEventListener('click',async()=>{const url=new URL(b.dataset.shareJob,location.href).href;try{if(navigator.share)await navigator.share({title:b.dataset.title||'Vaga Croatá+',url});else if(navigator.clipboard){await navigator.clipboard.writeText(url);b.setAttribute('aria-label','Link copiado');b.title='Link copiado';}else location.href=url;}catch{}}));
  const moduleSearch=document.querySelector('[data-module-search]');
  moduleSearch?.addEventListener('input',()=>{const q=moduleSearch.value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();document.querySelectorAll('[data-module-grid] .resource-card').forEach(card=>{card.hidden=!card.textContent.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().includes(q);});});
  // Import local favorites only after the candidate explicitly chooses to.
  const sync=document.getElementById('favorite-sync'),ids=document.getElementById('favorite-sync-ids');
  if(sync&&ids){
    try {const local=JSON.parse(localStorage.getItem('croata-plus-favorites-v1')||'[]');const list=Array.isArray(local)?local.map(Number).filter(n=>Number.isSafeInteger(n)&&n>0).slice(0,50):[];ids.value=list.join(',');sync.disabled=!list.length;}catch{}
  }
  // Accessible, progressively enhanced five-step form. Fields remain native.
  const wizard=document.querySelector('form[data-wizard]');
  if(wizard){
    const groups=[
      ['title','category','location','district','work_mode'],
      ['contract_type','salary','salary_min','salary_max','work_hours','schedule','openings'],
      ['description','requirements','education','experience_level','desired','first_job','pcd','accessibility'],
      ['benefits','questions'],
      ['expires_at','rules']
    ];
    const names=['Informações gerais','Contratação e remuneração','Atividades e requisitos','Benefícios e perguntas','Revisão e envio'];
    const blocks=groups.map(names=>Array.from(wizard.children).filter(el=>names.some(n=>el.querySelector('[name="'+n+'"]'))));
    const actions=wizard.querySelector('.form-actions');
    const top=document.createElement('div');top.className='wizard-progress full';top.setAttribute('role','status');
    const buttons=document.createElement('div');buttons.className='wizard-controls full';
    const prev=document.createElement('button'),next=document.createElement('button');
    prev.type=next.type='button';prev.className='btn secondary';next.className='btn';prev.textContent='Voltar';next.textContent='Continuar';buttons.append(prev,next);
    const toggle=document.createElement('label');toggle.className='check full';const check=document.createElement('input');check.type='checkbox';toggle.append(check,document.createTextNode('Guardar rascunho temporário nesta aba'));wizard.prepend(top,toggle);wizard.insertBefore(buttons,actions||null);
    let step=0;
    const key='croata-job-draft-'+wizard.dataset.draftKey;
    function show(i){
      step=Math.max(0,Math.min(4,i));blocks.forEach((list,n)=>list.forEach(el=>el.hidden=n!==step));top.textContent='Etapa '+(step+1)+' de 5 · '+names[step];prev.disabled=step===0;next.hidden=step===4;
      const submit=actions?.querySelector('[value=submit]');if(submit)submit.hidden=step!==4;
    }
    function persist(){
      if(!check.checked)return;
      const data={};for(const field of wizard.querySelectorAll('input,select,textarea'))if(field.name&&groups.flat().includes(field.name))data[field.name]=field.type==='checkbox'?field.checked:field.value;
      try{sessionStorage.setItem(key,JSON.stringify(data));}catch{}
    }
    check.addEventListener('change',()=>{if(check.checked)persist();else try{sessionStorage.removeItem(key);}catch{}});
    try{const saved=JSON.parse(sessionStorage.getItem(key)||'null');if(saved&&confirm('Há um rascunho temporário desta vaga nesta aba. Restaurar?')){for(const [name,value] of Object.entries(saved)){const input=wizard.elements.namedItem(name);if(input&&groups.flat().includes(name)){if(input.type==='checkbox')input.checked=Boolean(value);else input.value=String(value);}}check.checked=true;}}catch{}
    wizard.addEventListener('input',persist);
    next.addEventListener('click',()=>{for(const el of blocks[step]){const input=el.querySelector('input,textarea,select');if(input&&!input.checkValidity()){input.reportValidity();return;}}show(step+1);top.scrollIntoView({block:'nearest'});});
    prev.addEventListener('click',()=>show(step-1));
    wizard.addEventListener('invalid',event=>{const i=blocks.findIndex(list=>list.some(el=>el.contains(event.target)));if(i>=0)show(i);},true);
    // Preserve native server validation and expose all required inputs before submission.
    wizard.addEventListener('submit',()=>{try{sessionStorage.removeItem(key);}catch{}});
    show(0);
  }
  // CV content stays local unless user deliberately uploads a PDF.
  const cvFields=['name','phone','email','city','objective','experience','education','training','skills','languages'];
  const cv=id=>document.getElementById('cv-'+id);
  if(cv('name')){
    const model=cv('model'),preview=document.querySelector('.cv-document'),progress=cv('progress'),list=document.getElementById('experience-list');
    function renderExtra(){
      if(model&&preview)preview.dataset.model=model.value;
      if(progress){const filled=cvFields.filter(k=>cv(k)?.value.trim()).length;progress.textContent=filled+'/'+cvFields.length+' seções preenchidas';}
      const text=[...list?.querySelectorAll('input,textarea')||[]].map(el=>el.value.trim()).filter(Boolean).join('\n');
      if(text){const output=cv('out-experience');if(output){output.textContent=[cv('experience')?.value.trim(),text].filter(Boolean).join('\n\n');document.querySelector('[data-cv-section=experience]')?.classList.remove('cv-empty');}}
    }
    cvFields.forEach(k=>cv(k)?.addEventListener('input',renderExtra));model?.addEventListener('change',renderExtra);
    function addExperience(values=[]){
      if(!list||list.children.length>=12)return;
      const box=document.createElement('fieldset');box.className='experience-entry';
      const legend=document.createElement('legend');legend.textContent='Experiência';box.append(legend);
      ['Cargo / atividade','Empresa ou projeto','Período'].forEach((label,i)=>{const wrapper=document.createElement('label');wrapper.textContent=label;const input=document.createElement('input');input.maxLength=150;input.value=values[i]||'';wrapper.append(input);box.append(wrapper);input.addEventListener('input',renderExtra);});
      const b=document.createElement('button'),up=document.createElement('button');b.type=up.type='button';b.className=up.className='btn secondary small';b.textContent='Remover';up.textContent='Mover acima';b.addEventListener('click',()=>{box.remove();refreshResume();renderExtra();});up.addEventListener('click',()=>{if(box.previousElementSibling)list.insertBefore(box,box.previousElementSibling);refreshResume();renderExtra();});box.append(up,b);list.append(box);
    }
    document.getElementById('cv-add-experience')?.addEventListener('click',()=>addExperience());
    const key='croata-cv-draft-v2-'+(document.querySelector('.resume-page')?.dataset.owner||'guest');
    cv('save-draft')?.addEventListener('click',()=>{
      if(!confirm('Este rascunho contém dados pessoais e ficará neste navegador. Evite computadores compartilhados. Salvar?'))return;
      const data={fields:Object.fromEntries(cvFields.map(k=>[k,cv(k)?.value||''])),model:model?.value,experiences:[...list?.children||[]].map(e=>[...e.querySelectorAll('input')].map(n=>n.value))};
      try{localStorage.setItem(key,JSON.stringify(data));alert('Rascunho salvo neste navegador (sem foto).');}catch{alert('Não foi possível salvar.');}
    });
    function fill(data){for(const k of cvFields)if(cv(k)&&typeof data[k]==='string')cv(k).value=data[k];refreshResume();renderExtra();}
    cv('load-draft')?.addEventListener('click',()=>{try{const d=JSON.parse(localStorage.getItem(key)||'null');if(!d){alert('Nenhum rascunho salvo.');return;}fill(d.fields||{});if(model&&['traditional','modern','first','technical'].includes(d.model))model.value=d.model;if(list)list.replaceChildren();if(Array.isArray(d.experiences))d.experiences.slice(0,12).forEach(v=>addExperience(Array.isArray(v)?v:[]));refreshResume();renderExtra();}catch{alert('Rascunho indisponível.');}});
    cv('clear-draft')?.addEventListener('click',()=>{try{localStorage.removeItem(key);}catch{}alert('Rascunho removido deste navegador.');});
    cv('from-profile')?.addEventListener('click',e=>{try{fill(JSON.parse(e.currentTarget.dataset.fields));}catch{}});
    document.getElementById('print-resume')?.addEventListener('click',renderExtra,{capture:true});
    window.addEventListener('beforeprint',renderExtra);document.querySelectorAll('[data-cv-view]').forEach(b=>b.addEventListener('click',renderExtra));
    renderExtra();
  }
  document.querySelectorAll('.print-report').forEach(b=>b.addEventListener('click',()=>window.print()));
  // Atualização voluntária: formulário modificado ou envio em andamento bloqueia o recarregamento.
  if('serviceWorker' in navigator&&location.protocol==='https:'){
    let dirty=false,submitting=false,accepted=false,refreshing=false;
    let notice=null,button=null,message=null,version='',checking=false;
    const sync=()=>{if(button){button.disabled=dirty||submitting;message.textContent=dirty||submitting?'Salve ou conclua o formulário antes de atualizar.':'Atualização '+(version?version+' ':'')+'disponível. Recarregue quando for conveniente.';}};
    const touch=e=>{if(e.target.closest('form, .resume-editor')&&e.target.matches('input, textarea, select')&&!e.target.closest('[data-ad-slot]')){dirty=true;sync();}};
    document.addEventListener('input',touch,true);document.addEventListener('change',touch,true);
    document.addEventListener('submit',()=>{submitting=true;sync();},true);
    navigator.serviceWorker.register('sw.js').then(reg=>{
      const show=async()=>{
        if(!reg.waiting||notice||checking)return;checking=true;
        const worker=reg.waiting;
        version=await new Promise(resolve=>{const channel=new MessageChannel();const timeout=setTimeout(()=>{channel.port1.close();resolve('');},1000);channel.port1.onmessage=e=>{clearTimeout(timeout);channel.port1.close();resolve(typeof e.data?.version==='string'?e.data.version:'');};try{worker.postMessage({type:'GET_VERSION'},[channel.port2]);}catch{clearTimeout(timeout);resolve('');}});
        checking=false;if(!reg.waiting||notice)return;
        try{if(sessionStorage.getItem('croata-update-dismissed')===(version||'pending'))return;}catch{}
        notice=document.createElement('section');notice.className='container pwa-notice';notice.setAttribute('role','status');
        message=document.createElement('span');
        button=document.createElement('button');button.type='button';button.className='btn small';button.textContent='Atualizar';
        const later=document.createElement('button');later.type='button';later.className='btn secondary small';later.textContent='Agora não';
        const dismiss=()=>{try{sessionStorage.setItem('croata-update-dismissed',version||'pending');}catch{}notice.remove();};later.addEventListener('click',dismiss);
        const close=document.createElement('button');close.type='button';close.className='btn secondary small';close.textContent='×';close.setAttribute('aria-label','Fechar aviso de atualização');close.addEventListener('click',dismiss);
        button.addEventListener('click',()=>{if(dirty||submitting||!reg.waiting)return;accepted=true;button.disabled=true;reg.waiting.postMessage({type:'ACTIVATE_VERSION'});});
        notice.append(message,button,later,close);document.querySelector('.header')?.after(notice);sync();
      };
      if(reg.waiting)show();
      reg.addEventListener('updatefound',()=>{const w=reg.installing;if(w)w.addEventListener('statechange',()=>{if(w.state==='installed'&&navigator.serviceWorker.controller)show();});});
      navigator.serviceWorker.addEventListener('controllerchange',()=>{if(!accepted||refreshing||dirty||submitting)return;refreshing=true;location.reload();});
    }).catch(()=>{});
  }
})();
// Drag and drop is optional. Each card also has an accessible native select and submit.
(() => {
 let active=null;
 document.querySelectorAll('.kanban-card[draggable]').forEach(card=>{
   card.addEventListener('dragstart',event=>{if(event.target.closest?.('input,button,select')){event.preventDefault();return;}active=card;event.dataTransfer?.setData('text/plain',card.dataset.applicationId);card.classList.add('dragging');});
   card.addEventListener('dragend',()=>{card.classList.remove('dragging');active=null;document.querySelectorAll('.kanban-col').forEach(c=>c.classList.remove('drop-target'));});
 });
 document.querySelectorAll('.kanban-col[data-stage]').forEach(col=>{
   col.addEventListener('dragover',event=>{if(!active)return;event.preventDefault();col.classList.add('drop-target');});
   col.addEventListener('dragleave',()=>col.classList.remove('drop-target'));
   col.addEventListener('drop',event=>{event.preventDefault();col.classList.remove('drop-target');const form=active?.querySelector('.kanban-move');const field=form?.querySelector('select[name=status]');if(!form||!field)return;field.value=col.dataset.stage;if(field.value)form.requestSubmit();});
 });
})();
// Publicidade contextual, sem identificadores persistentes ou perfis de usuários.
(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const memory = new Map();
  function count(id) {
    try { return Number(sessionStorage.getItem('croata-ad-count-'+id)||0); }
    catch { return memory.get(id)||0; }
  }
  function bump(id) {
    const n=count(id)+1;memory.set(id,n);
    try {sessionStorage.setItem('croata-ad-count-'+id,String(n));}catch{}
  }
  const endpoint='index.php?p=commercial_event';
  function report(item,event) {
    const data=new URLSearchParams({token:item.dataset.adToken,event,device:matchMedia('(max-width: 767px)').matches?'mobile':'desktop'});
    if(event==='click'&&navigator.sendBeacon?.(endpoint,data))return;
    fetch(endpoint,{method:'POST',body:data,credentials:'same-origin',keepalive:true}).catch(()=>{});
  }
  document.querySelectorAll('[data-ad-slot]').forEach(slot => {
    const items=[...slot.querySelectorAll('.ad-creative')];
    let active=-1, visible=false, paused=false, hover=false, focus=false, timer=null;
    const valid=i=>Number(items[i].dataset.adEnd)*1000>Date.now()&&(items[i].dataset.adCounted==='1'||count(items[i].dataset.adId)<Number(items[i].dataset.adFrequency));
    const stop=()=>{clearTimeout(timer);timer=null;};
    function impression() {
      stop();
      if(active<0||!visible||document.hidden||items[active].dataset.adCounted==='1')return;
      const item=items[active];
      timer=setTimeout(()=>{
        if(items[active]!==item||!visible||document.hidden||!valid(active))return;
        item.dataset.adCounted='1';bump(item.dataset.adId);report(item,'impression');
      },1000);
    }
    const observer='IntersectionObserver' in window?new IntersectionObserver(entries=>{
      for(const entry of entries)if(entry.target===items[active]){
        visible=entry.isIntersecting&&entry.intersectionRatio>=.5;
        impression();
      }
    },{threshold:[0,.5,1]}):null;
    function show(direction=1) {
      stop();visible=false;if(active>=0)observer?.unobserve(items[active]);
      let next=-1;
      for(let i=1;i<=items.length;i++){let n=(active+direction*i+items.length*2)%items.length;if(valid(n)){next=n;break;}}
      items.forEach((item,i)=>item.hidden=i!==next);
      slot.hidden=next<0;active=next;
      if(active>=0)observer?.observe(items[active]);
    }
    slot.querySelector('[data-ad-prev]')?.addEventListener('click',()=>show(-1));
    slot.querySelector('[data-ad-next]')?.addEventListener('click',()=>show(1));
    const pause=slot.querySelector('[data-ad-pause]');
    pause?.addEventListener('click',()=>{paused=!paused;pause.textContent=paused?'▶':'Ⅱ';pause.setAttribute('aria-label',paused?'Retomar rotação':'Pausar rotação');});
    slot.addEventListener('mouseenter',()=>{hover=true;});slot.addEventListener('mouseleave',()=>{hover=false;});
    slot.addEventListener('focusin',()=>{focus=true;});slot.addEventListener('focusout',e=>{focus=slot.contains(e.relatedTarget);});
    document.addEventListener('visibilitychange',impression);
    items.forEach(item=>item.querySelector('[data-ad-link]')?.addEventListener('click',e=>{
      if(Number(item.dataset.adEnd)*1000<=Date.now()){e.preventDefault();show();return;}
      if(!item.dataset.adClicked){item.dataset.adClicked='1';report(item,'click');}
    }));
    show();
    setInterval(()=>{if(active>=0&&!valid(active))show();},1000);
    if(items.length>1)setInterval(()=>{if(!reduced.matches&&!paused&&!hover&&!focus&&visible&&!document.hidden)show();},Number(slot.dataset.rotate||12)*1000);
  });
})();
