(function(){
'use strict';
const icons=[
 ['tags','General','category item label'],['laptop','Laptop','notebook computer'],['desktop','Desktop PC','computer monitor'],['server','Server','storage rack'],['print','Printer','printing'],['copy','Photocopier','copy machine'],['qrcode','Scanner','barcode scan'],['wifi','Router / Wi-Fi','network access point'],['network-wired','Network Switch','lan ethernet'],['video','CCTV Camera','security surveillance'],['camera','Camera','photo'],['tv','TV / Display','screen smart television'],['film','Projector','video display'],['phone','Telephone / PABX','call'],['fingerprint','Attendance Device','biometric'],['keyboard','Keyboard','accessories'],['computer-mouse','Mouse','accessories'],['headphones','Headphones','audio headset'],['volume-high','Speaker','audio sound'],['microchip','Processor','cpu chip'],['memory','RAM','memory'],['hard-drive','Hard Drive / SSD','storage disk'],['plug','Power Adapter','charger electric'],['battery-full','Battery / UPS','power backup'],['shield-halved','Firewall','security network'],['satellite-dish','Satellite Device','starlink internet'],['tablet-screen-button','Tablet','ipad'],['mobile-screen-button','Mobile Phone','smartphone'],['usb','USB Device','flash pendrive'],['cubes','Accessories','hardware equipment'],['tools','Tools','repair maintenance'],['building','Office','company'],['industry','Factory','mill'],['chair','Furniture','office desk'],['recycle','Scrap','retired recycling']
];
function iconClass(key){return (key==='usb'?'fab':'fas')+' fa-'+key;}
document.querySelectorAll('.category-icon-picker').forEach(root=>{
 const input=document.getElementById(root.dataset.iconInput),preview=document.getElementById(root.dataset.iconPreview);if(!input)return;
 const initialValue=input.value||'fas fa-tags';
 const choose=document.createElement('button');choose.type='button';choose.className='category-icon-choose';choose.setAttribute('aria-expanded','false');
 const panel=document.createElement('div');panel.className='category-icon-panel';panel.hidden=true;panel.id=input.id+'-choices';choose.setAttribute('aria-controls',panel.id);
 const search=document.createElement('input');search.type='search';search.placeholder='Search icons: laptop, printer, network...';search.setAttribute('aria-label','Search category icons');search.className='category-icon-search';
 const grid=document.createElement('div');grid.className='category-icon-grid';grid.setAttribute('role','group');grid.setAttribute('aria-label','Available category icons');
 const empty=document.createElement('p');empty.className='category-icon-empty';empty.textContent='No matching icons. Try another device name.';empty.hidden=true;
 panel.append(search,grid,empty);root.append(choose,panel);
 const mode=document.createElement('input');mode.type='hidden';mode.name='icon_mode';mode.value='keep';
 const uploadBox=document.createElement('div');uploadBox.className='category-logo-upload';const uploadLabel=document.createElement('label');uploadLabel.textContent='Upload Custom Icon / Logo';
 const upload=document.createElement('input');upload.type='file';upload.name='category_logo';upload.accept='.png,.jpg,.jpeg,.svg';upload.className='category-logo-file';upload.setAttribute('aria-label','Upload custom category logo');
 const hint=document.createElement('small');hint.textContent='PNG, JPG or static SVG · up to 2 MB';
 const image=document.createElement('img');image.className='category-logo-preview';image.alt='Selected category logo';image.hidden=true;
 const remove=document.createElement('button');remove.type='button';remove.className='category-logo-remove';remove.textContent='Use built-in icon';remove.hidden=true;
 const feedback=document.createElement('small');feedback.setAttribute('role','status');
 uploadLabel.append(upload);uploadBox.append(uploadLabel,hint,image,remove,feedback);root.append(mode,uploadBox);let objectUrl='';
 function clearPreview(){if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl='';}image.hidden=true;image.removeAttribute('src');remove.hidden=true;if(preview)preview.hidden=false;}
 function existingLogo(){upload.value='';mode.value='keep';clearPreview();feedback.textContent='';const path=input.dataset.currentIconPath||'';if(/^uploads\/category_icons\/[a-f0-9]{32}\.(png|jpe?g|svg)$/.test(path)){image.src=path;image.hidden=false;remove.hidden=false;if(preview)preview.hidden=true;}}
 function builtin(){upload.value='';mode.value='builtin';clearPreview();feedback.textContent='Built-in icon selected.';}
 remove.addEventListener('click',builtin);
 upload.addEventListener('change',()=>{const file=upload.files[0];if(!file){existingLogo();return;}if(!/\.(png|jpe?g|svg)$/i.test(file.name)||!file.size||file.size>2*1024*1024){upload.value='';feedback.textContent='Choose a PNG, JPG or SVG up to 2 MB.';return;}clearPreview();objectUrl=URL.createObjectURL(file);image.src=objectUrl;image.hidden=false;remove.hidden=false;mode.value='custom';if(preview)preview.hidden=true;feedback.textContent=file.name+' — preview only; Save to apply.';});
 input.addEventListener('category-loaded',existingLogo);

 for(const [key,label,terms] of icons){const button=document.createElement('button');button.type='button';button.className='category-icon-option';button.dataset.value=iconClass(key);button.dataset.search=(label+' '+terms).toLowerCase();button.setAttribute('aria-label',label);button.title=label;const image=document.createElement('i');image.className=iconClass(key);image.setAttribute('aria-hidden','true');const text=document.createElement('span');text.textContent=label;button.append(image,text);button.addEventListener('click',()=>{builtin();input.value=button.dataset.value;input.dispatchEvent(new Event('change',{bubbles:true}));panel.hidden=true;choose.setAttribute('aria-expanded','false');choose.focus();});grid.append(button);}
 function sync(){const value=input.value||'fas fa-tags';const selected=icons.find(([key])=>iconClass(key)===value);choose.textContent=(selected?selected[1]:'Current icon')+'  ·  Change icon';if(preview)preview.className=value;for(const button of grid.children)button.setAttribute('aria-pressed',String(button.dataset.value===value));}
 choose.addEventListener('click',()=>{panel.hidden=!panel.hidden;choose.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden){search.value='';filter();search.focus();}});
 function filter(){const term=search.value.toLowerCase().trim();let count=0;for(const button of grid.children){button.hidden=!!term&&!button.dataset.search.includes(term);if(!button.hidden)count++;}empty.hidden=count>0;}
 search.addEventListener('input',filter);search.addEventListener('keydown',e=>{if(e.key==='Enter')e.preventDefault();if(e.key==='Escape'){e.preventDefault();e.stopPropagation();panel.hidden=true;choose.setAttribute('aria-expanded','false');choose.focus();}});
 input.addEventListener('change',sync);input.form?.addEventListener('reset',()=>setTimeout(()=>{input.value=initialValue;existingLogo();panel.hidden=true;choose.setAttribute('aria-expanded','false');sync();},0));sync();existingLogo();
});
})();
