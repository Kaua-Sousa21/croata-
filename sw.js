'use strict';
const CACHE='croata-plus-static-220';
const STATIC=['offline.html','assets/style.css?v=2.2.0','assets/app.js?v=2.2.0','assets/extras.js?v=2.2.0','assets/push.js?v=2.2.0','assets/qr-engine.js','assets/platform.js?v=2.2.0','assets/logo-croata-plus.webp','assets/app-icon-192.png','assets/app-icon-512.png','assets/notification-icon-192.png','assets/badge-96.png','manifest.webmanifest?v=2.2.0'];
const BASE=new URL('./',self.location.href);
const urls=STATIC.map(x=>new URL(x,BASE).href);
self.addEventListener('install',event=>event.waitUntil(caches.open(CACHE).then(cache=>cache.addAll(urls))));
self.addEventListener('message',event=>{if(event.data?.type==='ACTIVATE_VERSION')self.skipWaiting();if(event.data?.type==='GET_VERSION')event.ports[0]?.postMessage({version:'2.2.0'});});
self.addEventListener('activate',event=>event.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith('croata-plus-static-')&&k!==CACHE&&k!=='croata-plus-static-210').map(k=>caches.delete(k)))).then(()=>self.clients.claim())));
self.addEventListener('fetch',event=>{
 const req=event.request;
 if(req.method!=='GET')return;
 if(req.mode==='navigate'){
   event.respondWith(fetch(req).catch(()=>caches.match(new URL('offline.html',BASE).href)));
 }else if(urls.includes(req.url)){
   event.respondWith(caches.match(req).then(cached=>cached||fetch(req)));
 }
 // No caching of dynamic pages, logos from database, CVs, credentials or API data.
});

self.addEventListener('push',event=>{
 let data={};
 try{data=event.data?event.data.json():{};}catch{}
 const jobId=Number(data.jobId);
 const valid=Number.isSafeInteger(jobId)&&jobId>0;
 const body=valid&&typeof data.body==='string'?data.body.slice(0,240):'Confira as novas oportunidades disponíveis no portal.';
 event.waitUntil(self.registration.showNotification('Nova vaga no Croatá+',{
   body,
   icon:new URL('assets/notification-icon-192.png',BASE).href,
   badge:new URL('assets/badge-96.png',BASE).href,
   tag:valid?'croata-vaga-'+jobId:'croata-vagas',
   renotify:false,
   data:{jobId:valid?jobId:0}
 }));
});
self.addEventListener('notificationclick',event=>{
 event.notification.close();
 const id=Number(event.notification.data?.jobId);
 const target=new URL(Number.isSafeInteger(id)&&id>0?'index.php?p=job&id='+id:'index.php?p=home',BASE);
 event.waitUntil((async()=>{
   const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});
   const same=windows.find(c=>c.url===target.href);
   if(same){await same.focus();return;}
   if(self.clients.openWindow)await self.clients.openWindow(target.href);
 })());
});
