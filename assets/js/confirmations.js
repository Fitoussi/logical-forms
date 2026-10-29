import {mountMergeTags} from './_merge-tags.js';

/** Native saves with a WordPress Visual/Code editor; server proofs remain authoritative. */
for (const form of document.querySelectorAll('[data-confirmation-settings]')) {
 const strings=JSON.parse(form.dataset.strings),status=form.querySelector('[data-general-save-state]');
 const button=form.querySelector('button[type=submit]'),mode=form.querySelector('[name="settings[mode]"]');
 const message=form.querySelector('[name="settings[message]"]');
 if(!mode||!message)continue;
 const editor=()=>window.tinymce?.get(message.id);
 const sync=()=>{const active=editor();if(active&&!active.isHidden())active.save();};
 const snapshot=()=>JSON.stringify(Array.from(new FormData(form).entries()));
 let baseline,submitting=false,editorStarted=false,interacted=false;
 const changed=()=>form.dataset.hasError==='true'||snapshot()!==baseline;
 const emit=(name,detail={},cancelable=false)=>form.dispatchEvent(new CustomEvent('logicalforms:settings.'+name,{bubbles:true,cancelable,detail:{formId:Number(form.dataset.formId),actionId:Number(form.dataset.actionId),area:'confirmations',element:form,...detail}}));
 const update=()=>{
  for(const [name,active] of Object.entries({format:mode.value==='message',message:mode.value==='message',page_id:mode.value==='page',url:mode.value==='redirect',query_parameters:mode.value!=='message'})){
   const field=form.querySelector(`[name="settings[${name}]"]`);
   if(field){field.disabled=!active;(field.closest('[data-confirmation-query]')||field.closest('.lforms-settings-field')).hidden=!active;}
  }
  status.textContent=changed()?strings.unsaved:strings.saved;status.dataset.state=changed()?'dirty':'saved';
 };
 update();baseline=snapshot();update();
 const change=name=>{interacted=true;sync();update();emit('change',{name,dirty:changed()});};
 for(const name of ['input','change'])form.addEventListener(name,event=>{if(event.target.name)change(event.target.name);});
 const bind=active=>{
  if(active.id!==message.id||active.logicalFormsBound)return;
  active.logicalFormsBound=true;
  const ready=()=>{if(editorStarted)return;editorStarted=true;sync();if(!interacted&&form.dataset.hasError!=='true')baseline=snapshot();update();};
  active.on('init',ready);
  if(active.initialized)ready();
  active.on('input change Undo Redo SetContent',()=>{if(editorStarted)change(message.name);});
 };
 if(editor())bind(editor());
 window.jQuery?.(document).on('tinymce-editor-init.lformsConfirmations',(_,active)=>bind(active));
 const pickers=[...form.querySelectorAll('[data-merge-tags]')].map(root=>{
  const target=document.getElementById(root.dataset.editorId),rich=target===message;
  return mountMergeTags(root,{
   capture:()=>{const active=editor();return rich&&active&&!active.isHidden()?{visual:true,bookmark:active.selection.getBookmark(2,true)}:{start:target.selectionStart,end:target.selectionEnd};},
   insert:(tag,selection)=>{
    const active=editor();
    if(selection?.visual&&active&&!active.isHidden()){active.focus();active.selection.moveToBookmark(selection.bookmark);active.insertContent(tag);active.save();}
    else{target.focus();target.setSelectionRange(selection?.start??target.value.length,selection?.end??target.value.length);target.setRangeText(tag,target.selectionStart,target.selectionEnd,'end');}
    change(target.name);
   },
  });
 });
 mode.addEventListener('change',()=>pickers.forEach(picker=>picker.close()));
 form.addEventListener('submit',event=>{
  sync();if(submitting||!emit('save.before',{},true)){event.preventDefault();return;}
  queueMicrotask(()=>{if(!event.defaultPrevented){submitting=true;button.disabled=true;status.textContent=strings.saving;}});
 });
 window.addEventListener('beforeunload',event=>{sync();if(changed()&&!submitting){event.preventDefault();event.returnValue='';}});
 window.addEventListener('pageshow',()=>{submitting=false;button.disabled=false;sync();update();});
 emit('ready');
 if(form.dataset.saved==='true')emit('saved',{version:Number(form.querySelector('[name=version]').value)});
 if(form.dataset.hasError==='true')emit('save.failed');
}
