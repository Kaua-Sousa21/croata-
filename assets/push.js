'use strict';
(() => {
 const panel=document.getElementById('push-preferences');
 if(!panel)return;
 const status=document.getElementById('push-status'),enable=document.getElementById('push-enable'),disable=document.getElementById('push-disable');
 const secretStore='croata-plus-push-secret-v1';
 const apiUrl=panel.dataset.api,configured=panel.dataset.ready==='1',key=panel.dataset.key;
 const supported=window.isSecureContext&&'serviceWorker' in navigator&&'PushManager' in window&&'Notification' in window;
 const readSecret=()=>{try{return localStorage.getItem(secretStore)||'';}catch{return '';}};
 const newSecret=()=>{
   const value=Array.from(crypto.getRandomValues(new Uint8Array(32)),v=>v.toString(16).padStart(2,'0')).join('');
   localStorage.setItem(secretStore,value);return value;
 };
 const keyBytes=s=>{
   const base64=s.replace(/-/g,'+').replace(/_/g,'/');
   return Uint8Array.from(atob(base64+'='.repeat((4-base64.length%4)%4)),c=>c.charCodeAt(0));
 };
 const keyText=buffer=>btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
 const message=(s)=>status.textContent=s;
 let registration=null,busy=false;
 async function api(action,subscription,secret,details={}){
   const csrf=panel.querySelector('input[name=csrf]').value;
   const params=new URLSearchParams({action,csrf,endpoint:subscription.endpoint,secret,...details});
   const response=await fetch(apiUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:params});
   let data;try{data=await response.json();}catch{throw Error('Não foi possível consultar o servidor.');}
   if(!response.ok||!data.ok)throw Error(data.message||'Não foi possível concluir.');
   return data;
 }
 async function ready(){
   await navigator.serviceWorker.register('sw.js');
   let timer;
   try{return await Promise.race([navigator.serviceWorker.ready,new Promise((_,reject)=>{timer=setTimeout(()=>reject(Error('O aplicativo demorou a iniciar. Recarregue a página.')),12000);})]);}finally{clearTimeout(timer);}
 }
 async function refresh(){
   if(!supported){message('Este navegador não oferece Web Push neste contexto. No iPhone, instale o portal na tela inicial e use uma versão compatível.');enable.disabled=true;return;}
   try{
      registration=registration||await ready();
      const sub=await registration.pushManager.getSubscription(),secret=readSecret();
      disable.hidden=!sub;
      if(!configured){message('Os alertas ainda não estão configurados no servidor.');enable.disabled=true;return;}
      if(Notification.permission==='denied'){message('As notificações foram bloqueadas. Para reativá-las, altere a permissão do site nas configurações do navegador.');enable.disabled=true;return;}
      if(sub&&secret){
         const data=await api('status',sub,secret);
         if(data.active){message('Alertas ativados neste dispositivo.');enable.disabled=true;return;}
      }
      message(sub?'Há uma inscrição local. Toque em ativar para concluir ou renovar.':'Ative para receber apenas avisos de novas vagas publicadas.');
      enable.disabled=false;
   }catch(err){message(err.message||'Falha ao consultar a inscrição.');enable.disabled=!configured;}
 }
 enable.addEventListener('click',async()=>{
   if(busy||!configured||!supported)return;
   busy=true;enable.disabled=true;disable.disabled=true;
   let sub=null,created=false,secret='';
   try{
     // Request permission directly following the user's gesture.
     const permission=Notification.permission==='granted'?'granted':await Notification.requestPermission();
     if(permission!=='granted')throw Error('Permissão não concedida. Você pode alterar nas configurações do navegador.');
     registration=registration||await ready();
     secret=readSecret();
     sub=await registration.pushManager.getSubscription();
     if(sub&&!secret){
       await sub.unsubscribe();sub=null;
     }
     if(!secret)secret=newSecret();
     if(!sub){sub=await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:keyBytes(key)});created=true;}
     const publicKey=sub.getKey('p256dh'),auth=sub.getKey('auth');
     if(!publicKey||!auth)throw Error('Chaves de inscrição indisponíveis.');
     await api('subscribe',sub,secret,{p256dh:keyText(publicKey),auth:keyText(auth),consent:'1'});
     message('Alertas ativados! Novas vagas aprovadas gerarão notificações neste dispositivo.');
     disable.hidden=false;
   }catch(err){
     if(created&&sub){try{await api('unsubscribe',sub,secret);}catch{}try{await sub.unsubscribe();}catch{}}
     message(err.message||'Não foi possível ativar.');enable.disabled=Notification.permission==='denied';disable.hidden=!(await registration?.pushManager.getSubscription().catch(()=>null));
   }finally{busy=false;disable.disabled=false;}
 });
 disable.addEventListener('click',async()=>{
   if(busy||!registration)return;
   busy=true;enable.disabled=true;disable.disabled=true;
   try{
      const sub=await registration.pushManager.getSubscription();
      if(!sub){disable.hidden=true;message('Alertas já desativados.');return;}
      const secret=readSecret();
      let serverRemoved=false,localRemoved=false;
      if(secret){try{await api('unsubscribe',sub,secret);serverRemoved=true;}catch{}}
      try{localRemoved=await sub.unsubscribe();}catch{}
      if(!serverRemoved&&!localRemoved)throw Error('Não foi possível desativar. Tente novamente.');
      if(localRemoved){try{localStorage.removeItem(secretStore);}catch{}}
      message(serverRemoved?'Alertas desativados.':'Alertas desativados no navegador. O servidor removerá o endereço quando o serviço informar que expirou.');
      disable.hidden=localRemoved;
   }catch(err){message(err.message||'Falha ao desativar.');}
   finally{busy=false;enable.disabled=!configured||Notification.permission==='denied';disable.disabled=false;}
 });
 refresh();
})();
