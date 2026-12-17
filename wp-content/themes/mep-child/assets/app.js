import {filterUtilities,validateForm,buildContactLinks,describeLayers,resolveFormEndpoint,validateReceipt} from './core.mjs';

const config=window.MEP_CONFIG||{mode:'preview',apiBase:null};
const reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const all=(selector,root=document)=>[...root.querySelectorAll(selector)];
const one=(selector,root=document)=>root.querySelector(selector);

const menu=one('[data-navigation]');
const menuButton=one('[data-menu-toggle]');
function closeMenu(){menu?.removeAttribute('data-open');menuButton?.setAttribute('aria-expanded','false');}
menuButton?.addEventListener('click',()=>{
  const open=menuButton.getAttribute('aria-expanded')!=='true';
  menuButton.setAttribute('aria-expanded',String(open));menu?.toggleAttribute('data-open',open);
});
all('a',menu||document.createElement('nav')).forEach(link=>link.addEventListener('click',closeMenu));

const contactToggle=one('[data-contact-toggle]');
const contactPanel=one('[data-contact-panel]');
function closeContact(){if(contactPanel)contactPanel.hidden=true;contactToggle?.setAttribute('aria-expanded','false');}
contactToggle?.addEventListener('click',()=>{
  const open=contactToggle.getAttribute('aria-expanded')!=='true';
  contactToggle.setAttribute('aria-expanded',String(open));
  if(contactPanel)contactPanel.hidden=!open;
});
all('a',contactPanel||document.createElement('div')).forEach(link=>link.addEventListener('click',closeContact));
document.addEventListener('click',event=>{if(contactPanel&&!event.target.closest('.contact-launcher'))closeContact();});
document.addEventListener('keydown',event=>{
  if(event.key==='Escape'){
    if(contactToggle?.getAttribute('aria-expanded')==='true'){closeContact();contactToggle.focus();}
    if(menuButton?.getAttribute('aria-expanded')==='true'){closeMenu();menuButton.focus();}
  }
});
const contactLinks=buildContactLinks(config);
for(const type of ['whatsapp','phone']){
  const target=one(`[data-contact-${type}]`);
  if(target&&contactLinks[type]){target.href=contactLinks[type];target.hidden=false;}
}

const layers=all('[data-layer]');
function updateLayers(){
  const active=layers.filter(button=>button.getAttribute('aria-pressed')==='true').map(button=>button.dataset.layer);
  all('[data-plan-layer]').forEach(layer=>layer.toggleAttribute('data-inactive',!active.includes(layer.dataset.planLayer)));
  const status=one('[data-layer-status]');if(status)status.textContent=describeLayers(active);
}
layers.forEach(button=>button.addEventListener('click',()=>{button.setAttribute('aria-pressed',String(button.getAttribute('aria-pressed')!=='true'));updateLayers();}));
one('[data-layer-reset]')?.addEventListener('click',()=>{layers.forEach(button=>button.setAttribute('aria-pressed','true'));updateLayers();});
if(layers.length)updateLayers();

all('[data-utility-catalog]').forEach(catalog=>{
  const search=one('[data-utility-search]',catalog),filter=one('[data-utility-filter]',catalog);
  const cards=all('[data-utility-card]',catalog);
  const items=cards.map((card,id)=>({id,title:card.dataset.title||'',description:card.dataset.description||'',compatibility:card.dataset.compatibility||'',discipline:card.dataset.discipline||''}));
  function update(){
    const matches=new Set(filterUtilities(items,{query:search?.value||'',discipline:filter?.value||'all'}).map(item=>item.id));
    cards.forEach((card,id)=>{card.hidden=!matches.has(id);});
    const count=one('[data-utility-count]',catalog);if(count)count.textContent=`${matches.size} ${matches.size===1?'recurso disponible':'recursos disponibles'}`;
    const empty=one('[data-utility-empty]',catalog);if(empty)empty.hidden=matches.size!==0;
  }
  search?.addEventListener('input',update);filter?.addEventListener('change',update);
  one('[data-filter-reset]',catalog)?.addEventListener('click',event=>{
    const params=new URLSearchParams(window.location.search);
    if(params.has('q')||params.has('discipline'))return; // server-filtered list: follow the link to the full catalog
    event.preventDefault();if(search)search.value='';if(filter)filter.selectedIndex=0;update();search?.focus();
  });
  update();
});

const dialog=one('[data-project-dialog]');
let dialogTrigger;
all('[data-project-open]').forEach(button=>button.addEventListener('click',()=>{
  if(!dialog)return;
  let data;try{data=JSON.parse(button.dataset.projectOpen);}catch{return;}
  const title=one('[data-dialog-title]',dialog),description=one('[data-dialog-description]',dialog),image=one('[data-dialog-image]',dialog);
  if(title)title.textContent=data.title||'Caso conceptual';if(description)description.textContent=data.description||'';
  if(image){let url;try{url=new URL(data.image,window.location.href);}catch{}if(url&&['http:','https:'].includes(url.protocol)){image.src=url.href;image.hidden=false;}else image.hidden=true;}
  dialogTrigger=button;dialog.showModal();
}));
one('[data-dialog-close]',dialog||document.createElement('div'))?.addEventListener('click',()=>dialog?.close());
dialog?.addEventListener('click',event=>{if(event.target===dialog){const r=dialog.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)dialog.close();}});
dialog?.addEventListener('close',()=>dialogTrigger?.focus());

function status(form,message,state){const target=one('[data-form-status]',form);if(target){target.textContent=message;target.dataset.state=state;}}
function clearErrors(form){
  all('[data-error-for]',form).forEach(target=>{target.textContent='';});
  all('[aria-invalid]',form).forEach(target=>target.removeAttribute('aria-invalid'));
}
function showErrors(form,errors){
  const messages=[];
  for(const [name,message] of Object.entries(errors||{})){
    const field=form.elements.namedItem(name);
    const target=all('[data-error-for]',form).find(node=>node.dataset.errorFor===name);
    const text=typeof message==='string'?message:'Revisa este campo.';
    if(target)target.textContent=text;
    if(field&&typeof field.setAttribute==='function')field.setAttribute('aria-invalid','true');
    messages.push(text);
  }
  const first=one('[aria-invalid="true"]',form);first?.focus();
  return messages;
}

const uuid=()=>typeof crypto.randomUUID==='function'?crypto.randomUUID():'10000000-1000-4000-8000-100000000000'.replace(/[018]/g,c=>(c^crypto.getRandomValues(new Uint8Array(1))[0]&15>>c/4).toString(16));

all('[data-mep-form]').forEach(form=>{
  let requestId=null,busy=false;
  const button=one('[data-submit]',form)||one('button[type="submit"]',form);
  const label=button?.innerHTML||'';
  const forget=()=>{requestId=null;if(form.dataset.retry!==undefined){delete form.dataset.retry;if(button)button.innerHTML=label;}};
  form.addEventListener('input',forget);
  form.addEventListener('change',forget);
  form.addEventListener('submit',async event=>{
    event.preventDefault();if(busy)return;
    clearErrors(form);
    requestId||=uuid();
    const values=Object.fromEntries(new FormData(form));
    values.request_id=requestId;
    for(const name of ['privacy_consent','marketing_consent'])values[name]=form.elements.namedItem(name)?.checked===true;
    const kind=form.dataset.mepForm,mode=form.dataset.mode||config.mode;
    const errors=validateForm(kind,values);
    if(Object.keys(errors).length){showErrors(form,errors);status(form,'Revisa los campos indicados antes de continuar.','error');return;}
    if(config.mode==='preview'||!config.apiBase){status(form,'Los campos son válidos. Esta vista previa no guarda ni envía datos: falta integrar WordPress local.','pending');return;}
    if(!['local','brevo'].includes(mode)){status(form,'El modo de conexión no está configurado. No se enviaron datos.','error');return;}
    let endpoint;
    try{endpoint=resolveFormEndpoint({kind,apiBase:config.apiBase,action:form.getAttribute('action'),origin:window.location.origin});}
    catch{status(form,'La conexión local no está configurada correctamente. No se enviaron datos.','error');return;}
    if(!values.form_token){status(form,'Falta el token del formulario. Recarga la página; si continúa, revisa la integración local.','error');return;}
    let retry=false,done=false;
    busy=true;form.setAttribute('aria-busy','true');if(button){button.disabled=true;button.textContent='Enviando…';}
    status(form,'Enviando. Esperando confirmación del servidor…','pending');
    const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),20000);
    try{
      const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(values),signal:controller.signal});
      let body;try{body=await response.json();}catch{throw new Error('invalid_response');}
      const serverMessage=typeof body?.message==='string'&&body.message.trim()?body.message.trim():'';
      if(response.ok&&body?.ok===true){
        const receipt=validateReceipt(body.data,mode);
        let message=serverMessage||(kind==='contact'?'Tu consulta quedó guardada.':'Tu suscripción quedó registrada.');
        if(receipt.outcome==='failed')message=(kind==='contact'?'Tu consulta quedó guardada':'Tu suscripción quedó registrada')+', pero la notificación no se pudo enviar: falta configurar el proveedor de correo.';
        if(receipt.outcome==='pending'&&!/pendiente/i.test(message))message+=' La notificación por correo quedó pendiente.';
        if(mode==='local'&&receipt.outcome==='captured')message+=' Prueba local: no se envió nada a plataformas externas.';
        status(form,message,receipt.outcome==='pending'||receipt.outcome==='failed'?'pending':'success');
        done=true;
      }else if(body?.data?.persistence_status==='saved'&&Number.isSafeInteger(body.data.id)&&body.data.id>0){
        // 503 brevo_not_configured: the record exists; only the provider notification failed. Retrying cannot fix it.
        status(form,serverMessage||'Tu registro quedó guardado, pero la notificación no se pudo enviar.','pending');
        done=true;
      }else if(response.status===422){
        const messages=showErrors(form,body?.field_errors||{});
        if(body?.field_errors?.request_id)requestId=null;
        status(form,serverMessage||messages[0]||'Revisa los campos indicados antes de continuar.','error');
      }else if(response.status===409){
        requestId=null;retry=true;
        status(form,'Detectamos un envío anterior con datos distintos. Pulsa «Reintentar envío» para registrar esta versión como una solicitud nueva.','error');
      }else if(response.status===403){
        status(form,serverMessage||'El formulario caducó. Recarga la página e inténtalo de nuevo.','error');
      }else if(response.status===429){
        retry=true;status(form,serverMessage||'Espera un momento antes de volver a intentar.','error');
      }else if(response.status>=500||response.status===408){
        retry=true;status(form,'No se pudo confirmar el registro por un error del servidor. Vuelve a intentar sin cambiar los datos: el reintento no duplica la solicitud.','error');
      }else{
        status(form,serverMessage||'No se pudo confirmar el registro. Revisa los datos e inténtalo de nuevo.','error');
      }
    }catch(error){
      retry=true;
      status(form,error.name==='AbortError'?'La respuesta está tardando. No podemos confirmar el resultado; vuelve a intentar sin cambiar los datos para evitar duplicados.':'No recibimos una confirmación válida. Comprueba la conexión y vuelve a intentar sin cambiar los datos.','error');
    }finally{
      clearTimeout(timer);busy=false;form.removeAttribute('aria-busy');
      if(done){form.reset();requestId=null;}
      if(button){button.disabled=false;if(retry){form.dataset.retry='';button.textContent='Reintentar envío';}else button.innerHTML=label;}
    }
  });
});

if(!reduced&&'IntersectionObserver'in window){
  const observer=new IntersectionObserver(entries=>{
    entries.forEach(entry=>{
      if(!entry.isIntersecting)return;
      entry.target.animate([{opacity:.3,transform:'translateY(20px)'},{opacity:1,transform:'translateY(0)'}],{duration:650,easing:'cubic-bezier(.23,1,.32,1)',fill:'none'});
      observer.unobserve(entry.target);
    });
  },{threshold:.08});
  all('.reveal').forEach(target=>observer.observe(target));
  all('.hero h1 span').forEach((line,index)=>line.animate([{opacity:.2,transform:'translateY(24px)'},{opacity:1,transform:'translateY(0)'}],{duration:800,delay:index*90,easing:'cubic-bezier(.23,1,.32,1)'}));
  one('.hero-main img')?.animate([{transform:'scale(1.05)'},{transform:'scale(1)'}],{duration:14000,easing:'linear'});
  const counterObserver=new IntersectionObserver(entries=>{
    entries.forEach(entry=>{
      if(!entry.isIntersecting)return;
      const target=entry.target,final=Number(target.dataset.count);
      counterObserver.unobserve(target);
      if(!Number.isFinite(final)||final<0||final>99999)return;
      target.setAttribute('aria-label',String(final));
      const start=performance.now();
      const tick=now=>{const progress=Math.min(1,(now-start)/650);target.textContent=String(Math.round(final*(1-Math.pow(1-progress,3))));if(progress<1)requestAnimationFrame(tick);};
      requestAnimationFrame(tick);
    });
  },{threshold:.7});
  all('[data-count]').forEach(target=>counterObserver.observe(target));
}
