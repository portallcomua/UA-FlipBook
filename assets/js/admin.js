jQuery(function($){
 $('.uafb-filter').on('input',function(){var q=$(this).val().toLowerCase();$('.uafb-file').each(function(){$(this).toggle($(this).data('path').indexOf(q)!==-1);});});
 $('.uafb-file input[type=checkbox]').on('change',function(){$(this).closest('.uafb-file').toggleClass('is-selected',this.checked);}).trigger('change');
 (function(){
  var urls=document.querySelector('[data-external-urls]'),rows=document.querySelector('[data-external-title-rows]');
  if(!urls||!rows)return;
  var titles={};try{titles=JSON.parse(urls.dataset.existingTitles||'{}')||{};}catch(e){}
  function sync(){
   var values=Array.from(new Set(urls.value.split(/[\\r\\n]+/).map(function(v){return v.trim();}).filter(Boolean)));
   var previous={};rows.querySelectorAll('[data-external-title-url]').forEach(function(input){previous[input.dataset.externalTitleUrl]=input.value;});
   rows.replaceChildren();
   values.forEach(function(url){
    var row=document.createElement('p'),label=document.createElement('label'),input=document.createElement('input');
    row.className='uafb-external-title-row';label.textContent=((window.UAFBAdmin&&UAFBAdmin.externalTitleLabel)||'PDF title —')+' '+url.split('/').pop();
    input.type='text';input.className='widefat';input.maxLength=190;input.name='external_titles['+values.indexOf(url)+']';var urlField=document.createElement('input');urlField.type='hidden';urlField.name='external_title_urls['+values.indexOf(url)+']';urlField.value=url;input.placeholder=(window.UAFBAdmin&&UAFBAdmin.customPdfTitle)||'Custom PDF title';input.value=previous[url]||titles[url]||'';input.dataset.externalTitleUrl=url;
    label.appendChild(input);row.appendChild(label);row.appendChild(urlField);rows.appendChild(row);
   });
  }
  urls.addEventListener('input',sync);sync();
 })();
 (function(){
  var pageInput=document.querySelector('[data-cover-page]'),canvas=document.querySelector('[data-cover-canvas]'),status=document.querySelector('[data-cover-status]'),select=document.querySelector('[data-cover-file-select]');
  if(!pageInput||!canvas||!status||!select)return;
  var pdf=null,token=0,libPromise=null;
  function library(){
   if(window.pdfjsLib)return Promise.resolve(window.pdfjsLib);
   if(libPromise)return libPromise;
   libPromise=new Promise(function(resolve,reject){var script=document.createElement('script');script.src=(window.UAFBAdmin&&UAFBAdmin.pdfjsUrl)||'';script.onload=function(){if(!window.pdfjsLib){reject(new Error('PDF.js did not load'));return;}window.pdfjsLib.GlobalWorkerOptions.workerSrc=(window.UAFBAdmin&&UAFBAdmin.pdfjsWorker)||'';resolve(window.pdfjsLib);};script.onerror=function(){reject(new Error('PDF.js library is unavailable in this package'));};document.head.appendChild(script);});
   return libPromise;
  }
  function selectedUrl(){var option=select.options[select.selectedIndex];return option&&option.dataset.pdfUrl?option.dataset.pdfUrl:(select.querySelector('option[data-pdf-url]')||{}).dataset?.pdfUrl||'';}
  async function preview(){
   var current=++token,pending=document.querySelector('[data-external-urls]'),requested=Math.max(1,parseInt(pageInput.value||'1',10)||1);
   if(pending&&pending.value.trim()){status.textContent=status.dataset.importLabel||'Save catalog first to import this external PDF.';canvas.width=canvas.height=0;return;}
   var url=selectedUrl();
   if(!url){status.textContent=status.dataset.selectLabel||'Select a PDF file.';canvas.width=canvas.height=0;return;}
   try{if(new URL(url,window.location.href).origin!==window.location.origin){status.textContent=status.dataset.importLabel||'Save catalog first to import this external PDF.';canvas.width=canvas.height=0;return;}}catch(e){status.textContent=status.dataset.importLabel||'Save catalog first to import this external PDF.';return;}
   status.textContent=status.dataset.loadingLabel||'Loading PDF page…';
   try{
    var lib=await library();
    if(!pdf||pdf._uafbUrl!==url){if(pdf&&pdf.destroy)pdf.destroy();pdf=await lib.getDocument({url:url,withCredentials:false,isEvalSupported:false}).promise;pdf._uafbUrl=url;}
    if(current!==token)return;
    var n=Math.min(requested,pdf.numPages);pageInput.max=String(pdf.numPages);pageInput.value=String(n);
    var page=await pdf.getPage(n),base=page.getViewport({scale:1}),vp=page.getViewport({scale:Math.min(.8,300/base.width,390/base.height)});
    canvas.width=Math.ceil(vp.width);canvas.height=Math.ceil(vp.height);
    await page.render({canvasContext:canvas.getContext('2d',{alpha:false}),viewport:vp,background:'#fff'}).promise;
    if(current===token)status.textContent=(status.dataset.pageLabel||'Page')+' '+n+' / '+pdf.numPages;
   }catch(e){if(current===token)status.textContent=(status.dataset.errorLabel||'Could not preview PDF.')+' '+(e.message||e);}
  }
  document.querySelector('[data-cover-preview]')?.addEventListener('click',preview);
  document.querySelector('[data-cover-prev]')?.addEventListener('click',function(){pageInput.value=String(Math.max(1,parseInt(pageInput.value||'1',10)-1));preview();});
  document.querySelector('[data-cover-next]')?.addEventListener('click',function(){pageInput.value=String(Math.min(parseInt(pageInput.max||'999',10),parseInt(pageInput.value||'1',10)+1));preview();});
  pageInput.addEventListener('change',preview);select.addEventListener('change',function(){if(pdf&&pdf.destroy)pdf.destroy();pdf=null;pageInput.value='1';preview();});
  preview();
 })();
});
