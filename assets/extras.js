'use strict';
const cvById=id=>document.getElementById(id);
const resumeInputs=['name','phone','email','city','objective','experience','education','training','skills','languages'];
function refreshResume(){
  if(!cvById('cv-name'))return;
  const name=cvById('cv-name').value.trim();
  cvById('cv-out-name').textContent=name||'Seu nome';
  const contact=['phone','email','city'].map(k=>cvById('cv-'+k).value.trim()).filter(Boolean);
  cvById('cv-out-contact').textContent=contact.join(' · ')||'Telefone · E-mail · Cidade';
  for(const key of resumeInputs.slice(4)){
     const val=cvById('cv-'+key)?.value.trim()||'';
     cvById('cv-out-'+key).textContent=val;
     const section=document.querySelector('[data-cv-section="'+key+'"]');
     section.classList.toggle('cv-empty',!val);
  }
}
if(cvById('cv-name')){
  resumeInputs.forEach(k=>cvById('cv-'+k)?.addEventListener('input',refreshResume));
  refreshResume();
  const resumeLayout=document.querySelector('.resume-layout');
  const resumePage=document.querySelector('.resume-page');
  const switchButtons=Array.from(document.querySelectorAll('.resume-switch [data-cv-view]'));
  function showResume(view,scroll=false){
    resumeLayout.dataset.resumeView=view;
    switchButtons.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.cvView===view)));
    if(view==='preview')refreshResume();
    if(scroll)resumePage.scrollIntoView({block:'start',behavior:'smooth'});
  }
  resumePage.dataset.resumeReady='1';
  showResume('edit');
  for(const button of document.querySelectorAll('[data-cv-view]'))button.addEventListener('click',()=>showResume(button.dataset.cvView,true));
  // Photo remains in memory, no POST, no storage or external requests.
  const photoInput=cvById('cv-photo-input'),photoThumb=cvById('cv-photo-thumb'),photoOutput=cvById('cv-out-photo');
  const photoRemove=cvById('cv-photo-remove'),photoStatus=cvById('cv-photo-status'),photoPlaceholder=cvById('cv-photo-placeholder');
  let photoOperation=0,photoLoading=false;
  function readPhoto(file){
    return new Promise((resolve,reject)=>{
      const reader=new FileReader();
      reader.onload=()=>resolve(reader.result);
      reader.onerror=()=>reject(Error('Não foi possível ler a imagem.'));
      reader.readAsDataURL(file);
    });
  }
  function decodePhoto(url){
    return new Promise((resolve,reject)=>{
      const img=new Image();
      img.onload=()=>resolve(img);
      img.onerror=()=>reject(Error('Imagem inválida ou incompatível.'));
      img.src=url;
    });
  }
  function showPhotoStatus(message,error=false){
    photoStatus.textContent=message;
    photoStatus.classList.toggle('photo-error',error);
  }
  function clearPhoto(){
    photoOperation++;
    photoLoading=false;
    photoInput.value='';
    photoThumb.removeAttribute('src');photoOutput.removeAttribute('src');
    photoThumb.hidden=true;photoOutput.hidden=true;photoPlaceholder.hidden=false;photoRemove.hidden=true;
    showPhotoStatus('A foto não será enviada ao servidor.');
  }
  if(photoInput){
    photoRemove.addEventListener('click',clearPhoto);
    photoInput.addEventListener('change',async()=>{
      const file=photoInput.files?.[0];
      if(!file)return;
      const operation=++photoOperation;
      photoLoading=false;
      if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size===0||file.size>5*1024*1024){
        photoInput.value='';showPhotoStatus('Selecione uma imagem PNG, JPG ou WebP de até 5 MB.',true);return;
      }
      photoLoading=true;showPhotoStatus('Preparando foto…');
      try{
        const data=await readPhoto(file);
        if(operation!==photoOperation)return;
        const img=await decodePhoto(data);
        if(operation!==photoOperation)return;
        const w=img.naturalWidth,h=img.naturalHeight;
        if(!w||!h||w*h>40000000)throw Error('A imagem é muito grande. Escolha uma foto menor.');
        const scale=Math.min(1,900/Math.max(w,h)),canvas=document.createElement('canvas');
        canvas.width=Math.max(1,Math.round(w*scale));canvas.height=Math.max(1,Math.round(h*scale));
        const ctx=canvas.getContext('2d');
        if(!ctx)throw Error('Não foi possível preparar a foto.');
        ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,0,0,canvas.width,canvas.height);
        const url=canvas.toDataURL('image/jpeg',.91);
        // Decode the resized data before changing the visible image.
        await decodePhoto(url);
        if(operation!==photoOperation)return;
        photoOutput.src=url;photoThumb.src=url;
        photoThumb.hidden=false;photoOutput.hidden=false;photoRemove.hidden=false;photoPlaceholder.hidden=true;
        showPhotoStatus('Foto incluída no currículo.');
      }catch(err){
        if(operation===photoOperation){
          clearPhoto();showPhotoStatus('Não foi possível usar esta foto. Escolha outra imagem válida.',true);
        }
      }finally{
        if(operation===photoOperation)photoLoading=false;
      }
    });
  }
  cvById('print-resume').addEventListener('click',()=>{
     if(photoLoading){showPhotoStatus('Aguarde a foto terminar de carregar.');return;}
     if(!cvById('cv-name').value.trim()){showResume('edit');cvById('cv-name').focus();return;}
     refreshResume();window.print();
  });
}
document.querySelectorAll('.copy-message').forEach(button=>button.addEventListener('click',async()=>{
  const target=cvById(button.dataset.copy);if(!target)return;
  try{await navigator.clipboard.writeText(target.value);button.textContent='Mensagem copiada!';}catch{target.select();window.prompt('Copie a mensagem de divulgação:',target.value);}
}));
document.querySelectorAll('.qr-button').forEach(button=>button.addEventListener('click',()=>{
 const area=button.parentElement.querySelector('.qr-area'),canvas=area.querySelector('canvas'),caption=area.querySelector('.qr-caption'),download=area.querySelector('.qr-download');
 try{
   const url=new URL(button.dataset.url,location.href);
   if(!['https:','http:'].includes(url.protocol))throw new Error('Endereço inválido');
   const model=new window.CroataQR.QRCode(-1,window.CroataQR.Level.M);
   model.addData(url.href);model.make();
   const n=model.getModuleCount(),scale=Math.max(4,Math.floor(400/(n+8))),px=(n+8)*scale;
   canvas.width=px;canvas.height=px;let ctx=canvas.getContext('2d');
   ctx.fillStyle='#ffffff';ctx.fillRect(0,0,px,px);ctx.fillStyle='#000000';
   for(let row=0;row<n;row++)for(let col=0;col<n;col++)if(model.isDark(row,col))ctx.fillRect((col+4)*scale,(row+4)*scale,scale,scale);
   download.href=canvas.toDataURL('image/png');download.hidden=false;canvas.hidden=false;caption.textContent=url.href;area.hidden=false;button.textContent='Atualizar QR Code';
 }catch(err){area.hidden=false;canvas.hidden=true;download.hidden=true;caption.textContent='Não foi possível gerar o QR Code. Confira a URL pública.';}
}));
let installPrompt=null;
window.addEventListener('beforeinstallprompt',event=>{event.preventDefault();installPrompt=event;});
window.addEventListener('appinstalled',()=>{installPrompt=null;const b=cvById('install-app');if(b)b.textContent='Aplicativo instalado';});

const install=cvById('install-app');
if(install)install.addEventListener('click',async()=>{
  if(installPrompt){const prompt=installPrompt;installPrompt=null;await prompt.prompt();await prompt.userChoice;}
  else if(window.matchMedia('(display-mode: standalone)').matches){window.alert('Você já está usando o Croatá+ instalado.');}
  else window.alert('Abra o menu do navegador e procure “Instalar aplicativo” ou “Adicionar à tela de início”. No iPhone, use Compartilhar → Adicionar à Tela de Início. Se a opção não aparecer, use o portal pelo navegador.');
});
