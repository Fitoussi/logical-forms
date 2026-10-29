import {mountMergeTags} from './_merge-tags.js';

/** Enhance native forms; all commands retain server authorization and versions. */
for(const form of document.querySelectorAll('[data-notification-settings]')){
 const strings=JSON.parse(form.dataset.strings),state=form.querySelector('[data-general-save-state]'),message=form.querySelector('[name="settings[message]"]');
 const emit=(name,detail={},cancelable=false)=>form.dispatchEvent(new CustomEvent('logicalforms:settings.'+name,{bubbles:true,cancelable,detail:{formId:Number(form.dataset.formId),actionId:Number(form.dataset.actionId),area:'notifications',...detail}}));
 const editor=()=>window.tinymce?.get(message.id);
 const sync=()=>{if(editor()&&!editor().isHidden())editor().save();};
 const snapshot=()=>JSON.stringify([...new FormData(form).entries()]);
 let baseline=snapshot(),submitting=false,interacted=false,initialized=false;
 const changed=()=>form.dataset.hasError==='true'||snapshot()!==baseline;
 const update=()=>{for(const [key,source] of [['to_emails','to_source'],['to_field_id','to_source'],['reply_email','reply_source'],['reply_field_id','reply_source']]){const field=form.querySelector(`[name="settings[${key}]"]`);if(field)field.closest('.lforms-settings-field').hidden=form.querySelector(`[name="settings[${source}]"]`).value!==(key.endsWith('_id')?'field':'static');}state.textContent=changed()?strings.unsaved:strings.saved;state.dataset.state=changed()?'dirty':'saved';};
 const change=name=>{interacted=true;sync();update();emit('change',{name,dirty:changed()});};
 for(const event of ['input','change'])form.addEventListener(event,e=>{if(e.target.name)change(e.target.name);});
 const bind=active=>{if(active.id!==message.id||active.logicalFormsNotifications)return;active.logicalFormsNotifications=true;
  const ready=()=>{if(initialized)return;initialized=true;sync();if(!interacted&&form.dataset.hasError!=='true')baseline=snapshot();update();};
  active.on('init',ready);if(active.initialized)ready();active.on('input change Undo Redo SetContent',()=>{if(initialized)change(message.name);});
 };
 if(editor())bind(editor());window.jQuery?.(document).on('tinymce-editor-init.lformsNotifications',(_,active)=>bind(active));
 for(const picker of form.querySelectorAll('[data-merge-tags]')){
  const target=document.getElementById(picker.dataset.editorId),rich=target===message;
  mountMergeTags(picker,{capture:()=>rich&&editor()&&!editor().isHidden()?{visual:true,bookmark:editor().selection.getBookmark(2,true)}:{start:target.selectionStart,end:target.selectionEnd},insert:(tag,selection)=>{
   if(selection?.visual&&editor()&&!editor().isHidden()){editor().focus();editor().selection.moveToBookmark(selection.bookmark);editor().insertContent(tag);editor().save();}
   else{target.focus();target.setSelectionRange(selection?.start??target.value.length,selection?.end??target.value.length);target.setRangeText(tag,target.selectionStart,target.selectionEnd,'end');}
   change(target.name);
  }});
 }
 form.addEventListener('submit',event=>{sync();if(submitting||!emit('save.before',{},true)||(Number(form.dataset.actionId)===0&&!emit('action.before_add',{},true))){event.preventDefault();return;}queueMicrotask(()=>{if(!event.defaultPrevented)submitting=true;});});
 window.addEventListener('beforeunload',event=>{sync();if(changed()&&!submitting){event.preventDefault();event.returnValue='';}});
 update();emit('ready');if(form.dataset.hasError==='true')emit('save.failed');
}
for(const form of document.querySelectorAll('[data-notification-operation]')){
 form.addEventListener('submit',event=>{const operation=form.dataset.notificationOperation,detail={formId:Number(form.dataset.formId),actionId:Number(form.dataset.actionId),area:'notifications'};
  if(operation==='delete'&&!form.dispatchEvent(new CustomEvent('logicalforms:settings.action.before_remove',{bubbles:true,cancelable:true,detail})))event.preventDefault();
 });
}

for(const root of document.querySelectorAll('[data-notification-receipt]')){
 const result=JSON.parse(root.dataset.notificationReceipt);if(!result.operation)continue;
 root.dispatchEvent(new CustomEvent('logicalforms:settings.saved',{bubbles:true,detail:result}));
 const after={add:'after_add',delete:'after_remove'}[result.operation];if(after)root.dispatchEvent(new CustomEvent('logicalforms:settings.action.'+after,{bubbles:true,detail:result}));
}

for(const form of document.querySelectorAll('[data-email-delivery]')){
 const emit=(name,cancelable=false)=>form.dispatchEvent(new CustomEvent('logicalforms:settings.'+name,{bubbles:true,cancelable,detail:{area:'email-delivery',element:form}}));
 form.addEventListener('change',()=>emit('change'));
 form.addEventListener('submit',event=>{if(!emit('save.before',true))event.preventDefault();});
 emit('ready');if(form.dataset.saved==='true')emit('saved');if(form.dataset.hasError==='true')emit('save.failed');
}
