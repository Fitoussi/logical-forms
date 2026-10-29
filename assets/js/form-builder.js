import Sortable from 'sortablejs';
import {emptyDocument, fieldRow, place as prototypePlace, removeField as prototypeRemove} from './_drag-prototype-state.js';

import {rowSpans, placeGrid, removeGridField, resizeField, resizeBounds} from './_builder-grid.js';

/**
 * Sortable owns activation, fallback preview, scrolling and drag cleanup. Our
 * adapter resolves four-sided row placement and commits the same pure operations
 * used by click and keyboard shortcuts. No intermediate DOM order is serialized.
 */
for (const root of document.querySelectorAll('[data-drag-prototype]')) {
 if (root.dataset.dragMounted === 'true') continue;
 const {types, strings, form, persistent, endpoint, nonce, settingsDefaults = {}, rendered = {}} = JSON.parse(root.dataset.dragConfig);
 const place = persistent ? placeGrid : prototypePlace;
 const removeField = persistent ? removeGridField : prototypeRemove;
 let resizing = null;
 const board = root.querySelector('[data-drag-board]');
 const palette = root.querySelector('[data-drag-palette]');
 const indicator = root.querySelector('[data-drag-indicator]');
 const status = root.querySelector('[data-drag-status]');
 const scroller = root.querySelector('[data-drag-scroller]');
 document.documentElement.classList.add('lforms-builder-document');
 const normalize = value => ({...value,...(persistent ? {settings:{...settingsDefaults,...value.settings}} : {}),fields:{...value.fields},layout:{rows:value.layout.rows.map(row=>({...row,fields:row.fields.map(String)}))}});
 let state = form ? normalize(form.definition) : emptyDocument();
 let version = form?.version;
 let saving = false;
 let savedFieldIds = new Set(Object.keys(form?.definition.fields || {}));
 const removalApprovals = new Map();
 let pending = 0;
 let queue = Promise.resolve();
 const renderCache = new Map(Object.entries(rendered).map(([id,value])=>[id,{...value,fingerprint:JSON.stringify(value.field)}]));
 const fieldTokens = Object.fromEntries(Object.entries(rendered).map(([id,value])=>[id,value.token]));
 const timers = new Map();
 const revisions = new Map();
 let events = [];
 let builder;
 const copy = value => JSON.parse(JSON.stringify(value));
 const wire = value => ({...copy(value),layout:{rows:value.layout.rows.map(row=>({...row,fields:row.fields.map(Number)}))}});
 const emit = (name,detail={},cancelable=false) => root.dispatchEvent(new CustomEvent('logicalforms:'+name,{bubbles:true,cancelable,detail:{builder,formId:form?.id || null,...detail}}));
 let editingControl = null;
 let errors = {};
 let settingsErrors = {};
 let selectedSubmit = false;
 const buttonKeys = ['submit_label','processing_label','button_alignment','button_class','button_span'];
 const buttonSettings = document => Object.fromEntries(buttonKeys.map(key=>[key,document.settings?.[key]]));
 const title = root.querySelector('[data-builder-title]');
 const saveButton = root.querySelector('[data-builder-save]');
 const notice = root.querySelector('[data-builder-notice]');
 const options = root.querySelector('[data-builder-options]');
 const addTab = root.querySelector('[data-builder-add-tab]');
 const optionsTab = root.querySelector('[data-builder-options-tab]');
 const snapshot = () => JSON.stringify({title:title?.value || '',definition:state});
 let savedSnapshot = snapshot();
 const dirty = () => persistent && snapshot() !== savedSnapshot;
 const updateSaveState = () => {
  if (!persistent) return;
  root.dataset.builderBusy = String(saving || !!resizing || pending > 0);
  palette.setAttribute('aria-busy',String(pending > 0));
  saveButton.disabled = saving || resizing || pending > 0 || !dirty();
  root.querySelector('[data-builder-save-state]').textContent = saving ? strings.saving : dirty() ? strings.unsaved : strings.saved;
 };
 const showPanel = name => {
  const editing = name === 'options' && (!!state.fields[selectedKey] || selectedSubmit);
  root.querySelector('[data-builder-add-panel]').hidden = editing;
  root.querySelector('[data-builder-options-panel]').hidden = !editing;
  addTab.setAttribute('aria-selected',String(!editing));
  optionsTab.setAttribute('aria-selected',String(editing));
 };
 function renderOptions() {
  editingControl = null;
  emit('options.unmount',{element:options});
  options.replaceChildren();
  const field = state.fields[selectedKey];
  optionsTab.textContent = selectedSubmit ? strings.buttonOptions : strings.fieldOptions;
  optionsTab.disabled = !field && !selectedSubmit;
  if (selectedSubmit) {
   root.querySelector('[data-builder-field-heading]').textContent = strings.submitButton;
   options.append(root.querySelector('[data-builder-submit-template]').content.cloneNode(true));
   for (const control of options.querySelectorAll('[data-button-setting]')) {
    const key = control.dataset.buttonSetting;
    control.value = state.settings[key];
    if (settingsErrors[key]) {
     const error = element('p','lforms-builder-option-error',settingsErrors[key]);
     error.id = control.id+'-error';
     control.setAttribute('aria-invalid','true');
     control.setAttribute('aria-describedby',error.id);
     control.closest('.lforms-settings-field').append(error);
    }
   }
   emit('options.rendered',{component:'submit',settings:copy(buttonSettings(state)),element:options});
   return;
  }
  if (!field) { showPanel('add'); return; }
  root.querySelector('[data-builder-field-heading]').textContent = `${types[field.type]?.label || field.type} · #${selectedKey}`;
  const template = document.createElement('template');
  if (persistent) template.innerHTML = renderCache.get(selectedKey)?.options || '';
  else template.innerHTML = [...root.querySelectorAll('[data-builder-option-template]')].find(item=>item.dataset.builderOptionTemplate === field.type)?.innerHTML || '';
  if (!template.content.childElementCount || !types[field.type]?.editable) {
   options.append(element('p','',template ? strings.editorMissing : strings.missing));
   return;
  }
  const fragment = template.content.cloneNode(true);
  for (const node of fragment.querySelectorAll('*')) {
   for (const attr of ['id','for','aria-describedby','aria-labelledby','name','data-field-key']) {
    if (node.hasAttribute(attr)) node.setAttribute(attr,node.getAttribute(attr).replaceAll('selected',selectedKey));
   }
  }
  for (const control of fragment.querySelectorAll('[data-setting-key]')) {
   const value = field.settings[control.dataset.settingKey];
   if (control.type === 'checkbox') control.checked = value === true;
   else control.value = value ?? '';
   const message = errors[selectedKey]?.settings?.[control.dataset.settingKey];
   if (message) {
    const error = element('p','lforms-builder-option-error',message);
    error.id = control.id+'-error';
    control.setAttribute('aria-invalid','true');
    control.setAttribute('aria-describedby',[(control.getAttribute('aria-describedby') || ''),error.id].join(' ').trim());
    control.closest('.lforms-settings-field').append(error);
   }
  }
  options.append(fragment);
  emit('options.rendered',{fieldId:Number(selectedKey),field:copy(field),element:options});
  if (errors[selectedKey]?.message) options.prepend(element('p','lforms-builder-option-error',errors[selectedKey].message));
 }

 let history = [];
 let rowSortables = [];
 let drag = null;
 let ignoreClickUntil = 0;
 let selectedKey = null;
 let sequence = 0;
 let nextDemoId = Math.max(0,...Object.keys(state.fields).map(Number).filter(Number.isFinite)) + 1;
 let feedbackTimer;
 const issued = new Set([...Object.keys(state.fields),...state.layout.rows.map(row=>row.id)]);
 const identify = prefix => {
  if (prefix === 'f') return String(nextDemoId++);
  let key;
  do { key = prefix + '_' + Array.from(crypto.getRandomValues(new Uint32Array(2)), n=>n.toString(36)).join('') + (++sequence).toString(36); } while (issued.has(key));
  issued.add(key);
  return key;
 };
 const announce = (text, visible=false) => {
  clearTimeout(feedbackTimer);
  status.textContent = text;
  status.classList.toggle('is-visible',visible);
  if (visible) feedbackTimer = setTimeout(()=>status.classList.remove('is-visible'),4500);
 };
 const changes = (previous,next) => {
  const output = [];
  const spanOf = (document,id) => {const row=fieldRow(document,id);return row ? rowSpans(row)[id] : null;};
  const position = (document,id) => document.layout.rows.flatMap((row,index)=>row.fields.map((key,column)=>({key,row:row.id,index,column}))).find(item=>item.key===id);
  for (const id of new Set([...Object.keys(previous.fields),...Object.keys(next.fields)])) {
   const before = previous.fields[id], after = next.fields[id];
   const data = {fieldId:Number(id),field:copy(after || before),previous:before ? copy(before) : null};
   if (!before) output.push(['added',data]);
   else if (!after) output.push(['removed',data]);
   else {
    if (spanOf(previous,id)!==spanOf(next,id)) output.push(['resized',{...data,previousSpan:spanOf(previous,id),span:spanOf(next,id)}]);
    if (JSON.stringify(before)!==JSON.stringify(after)) output.push(['updated',data]);
    if (JSON.stringify(position(previous,id))!==JSON.stringify(position(next,id))) output.push(['moved',{...data,from:position(previous,id),to:position(next,id)}]);
   }
  }
  return output;
 };
 const remember = (next,source='user',record=true) => {
  const difference = changes(state,next);
  const previousButton = buttonSettings(state), nextButton = buttonSettings(next);
  const buttonChanged = JSON.stringify(previousButton)!==JSON.stringify(nextButton);
  if (buttonChanged && !emit('submit.before_update',{previous:copy(previousButton),settings:copy(nextButton),source},true)) return false;
  for (const [action,data] of difference) {
   if (!emit('field.before_'+({added:'add',removed:'remove',updated:'update',moved:'move',resized:'resize'}[action]),{...data,source},true)) return false;
  }
  if (record) { history.push(state); if (history.length > 30) history.shift(); }
  state = next;
  for (const id of removalApprovals.keys()) if (state.fields[id]) removalApprovals.delete(id);
  if (buttonChanged) events.push(['submit.updated',{previous:copy(previousButton),settings:copy(nextButton),source}]);
  events.push(...difference.map(([action,data])=>['field.'+action,{...data,source}]));
  updateSaveState();
  return true;
 };
 const element = (tag, className, text) => {
  const node = document.createElement(tag);
  node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
 };
 const icon = name => {
  const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
  for (const [key,value] of Object.entries({viewBox:'0 0 24 24',width:'16',height:'16',fill:'none',stroke:'currentColor','stroke-width':'1.6','stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true'})) svg.setAttribute(key,value);
  const path = document.createElementNS('http://www.w3.org/2000/svg','path');
  path.setAttribute('d',name === 'duplicate' ? 'M9 9h12v12H9zM15 9V3H3v12h6' : 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7M14 10v7');
  svg.append(path);
  return svg;
 };
 const describe = key => state.fields[key].settings.label;
 const select = (key, open=true) => {
  const wasSubmit = selectedSubmit;
  selectedSubmit = false;
  selectedKey = state.fields[key] ? key : null;
  if (open || wasSubmit) renderOptions();
  if (open) showPanel(selectedKey ? 'options' : 'add');
  emit('field.selected',{fieldId:selectedKey ? Number(selectedKey) : null,field:selectedKey ? copy(state.fields[selectedKey]) : null});
  board.querySelector('[data-builder-submit]')?.classList.remove('is-selected');
  for (const card of board.querySelectorAll('[data-drag-key]')) card.classList.toggle('is-selected',card.dataset.dragKey === key);
 };
 const selectSubmit = () => {
  if (!persistent || !Object.keys(state.fields).length) return false;
  select(null,false);
  selectedSubmit = true;
  renderOptions(); showPanel('options');
  board.querySelector('[data-builder-submit]')?.classList.add('is-selected');
  emit('submit.selected',{settings:copy(buttonSettings(state))});
  return true;
 };
 const hideIndicator = () => { indicator.hidden = true; board.classList.remove('is-drop-invalid'); document.querySelector('.lforms-drag-fallback')?.classList.remove('is-invalid'); };
 const finishChange = (result, message, focus=false, source='user') => {
  if (!result.changed) {
   announce(result.error ? strings[result.error] : strings.unchanged);
   return false;
  }
  if (!remember(result.document,source)) return false;
  selectedKey = result.key || selectedKey;
  render();
  announce(message);
  if (focus && result.key) board.querySelector(`[data-drag-key="${result.key}"]`)?.focus({preventScroll:true});
  return true;
 };
 const requestField = async (path,body) => {
  const response = await fetch(endpoint+'/builder/'+path,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify({version,title:title?.value || form.title,definition:wire(state),...body})});
  const value = await response.json();
  if (!response.ok) throw new Error(value.message || strings.failed);
  return value;
 };
 const command = action => {
  pending++; updateSaveState();
  const run = queue.then(action);
  queue = run.catch(error=>{notice.textContent=error.message || strings.failed;notice.hidden=false;emit('request.failed',{message:error.message});}).finally(()=>{pending--;updateSaveState();});
  return run;
 };
 // Confirm locally before removing a field; only Save erases stored answers.
 const removeCommand = (nextDocument, source='remove', record=true) => command(async()=>{
  if (saving || resizing || drag) return false;
  const next=nextDocument();
  if(!next||next===state)return false;
  const removed=Object.keys(state.fields).filter(id=>!next.fields[id]);
  if(persistent&&removed.length&&!window.confirm(removed.length===1?strings.confirmFieldDelete:strings.confirmFieldsDelete)){
   announce(strings.removalCancelled,true);
   emit('field.remove_cancelled',{fieldIds:removed.map(Number),source,reason:'field_deletion'});
   return false;
  }
  if(!remember(next,source,record))return false;
  for(const id of removed)removalApprovals.set(id,{dataConfirmed:true});
  if(!record)history.pop();
  render();announce(source==='clear'?strings.cleared:source==='undo'?strings.undone:strings.removed);
  return true;
 });
 const placement = target => target?.kind==='beside' ? {...target,field:String(target.field)} : target;
 const createField = (type,target={kind:'row',before:null},settings=null,source='click',original=null) => command(async()=>{
  target=placement(target);
  if (saving || resizing || !types[type] || (original && !state.fields[original])) return false;
  if (!emit('field.before_create',{type,source,sourceFieldId:original ? Number(original) : null},true)) return false;
  // Validate placement before reserving an ID; recheck after the asynchronous render.
  const sourceSpan = original ? rowSpans(fieldRow(state,original))[original] : undefined;
  const trial = place(state,{type,span:sourceSpan},target,types,prefix=>prefix==='f' ? '__pending__' : identify(prefix));
  if (!trial.changed) { announce(strings[trial.error] || strings.unchanged); return false; }
  let value;
  if (persistent) value = await requestField('fields',{field:{type,settings:settings || types[type].settings,visible_when:[]}});
  else value = {field_id:Number(identify('f')),field:{type,settings:copy(settings || types[type].settings),visible_when:[]}};
  const id = String(value.field_id);
  if (persistent && (!Number.isSafeInteger(value.field_id) || value.field_id<1 || state.fields[id])) throw new Error('Invalid server field identity.');
  fieldTokens[id] = value.token;
  if (persistent) renderCache.set(id,{...value,fingerprint:JSON.stringify(value.field)});
  const result = place(state,{type,span:sourceSpan},target,types,prefix=>prefix==='f' ? id : identify(prefix));
  if (result.changed) result.document.fields[id] = value.field;
  if (!finishChange(result,original ? strings.duplicated : strings.added,true,source)) return false;
  select(id,source==='duplicate' || source==='api');
  if (original) emit('field.duplicated',{fieldId:Number(id),sourceFieldId:Number(original),field:copy(value.field),source});
  board.querySelector(`[data-drag-key="${id}"]`)?.scrollIntoView({block:'nearest'});
  return value.field_id;
 });
 const append = type => createField(type).catch(()=>{});
 const refresh = id => {
  if (!persistent || resizing || !state.fields[id]) return Promise.resolve(false);
  const field = copy(state.fields[id]);
  const fingerprint = JSON.stringify(field);
  const revision = (revisions.get(id)||0)+1;revisions.set(id,revision);
  return command(async()=>{
   if (!state.fields[id] || JSON.stringify(state.fields[id])!==fingerprint) return false;
   try {
    const value = await requestField('render',{field_id:Number(id),field,token:fieldTokens[id]});
    if (revisions.get(id)!==revision || !state.fields[id] || JSON.stringify(state.fields[id])!==fingerprint) return false;
    renderCache.set(id,{...value,fingerprint});
    const active = options.contains(document.activeElement) ? document.activeElement : null;
    const focus = active ? {key:active.dataset.settingKey,start:active.selectionStart,end:active.selectionEnd} : null;
    render(false);
    if(id===selectedKey) {
     renderOptions();
     const control=focus && [...options.querySelectorAll('[data-setting-key]')].find(node=>node.dataset.settingKey===focus.key);
     if(control){control.focus({preventScroll:true});if(typeof focus.start==='number' && control.setSelectionRange)control.setSelectionRange(focus.start,focus.end);editingControl=control;}
    }
    return true;
   } catch(error) {
    if (revisions.get(id)===revision && state.fields[id] && JSON.stringify(state.fields[id])===fingerprint) {
     notice.textContent=error.message;notice.hidden=false;emit('render.failed',{fieldId:Number(id),message:error.message});
    }
    return false;
   }
  });
 };
 const scheduleRefresh = id => {
  clearTimeout(timers.get(id));
  timers.set(id,setTimeout(()=>{timers.delete(id);if(resizing){scheduleRefresh(id);return;}refresh(id).catch(()=>{});},250));
 };
 const duplicateFieldCommand = key => {
  const field = state.fields[key], row = fieldRow(state,key);
  if (!field || !row) return Promise.resolve(false);
  const index=state.layout.rows.indexOf(row);
  const target=row.fields.length<4 ? {kind:'beside',field:key,side:'right'} : {kind:'row',before:state.layout.rows[index+1]?.id || null};
  return createField(field.type,target,copy(field.settings),'duplicate',key);
 };
 const coords = event => {
  const point = event.changedTouches?.[0] || event.touches?.[0] || event;
  return Number.isFinite(point.clientX) ? {x:point.clientX,y:point.clientY} : null;
 };

 function targetAt(point) {
  if (!point) return null;
  const rect = board.getBoundingClientRect();
  const viewport = scroller.getBoundingClientRect();
  if (point.x < Math.max(rect.left,viewport.left) || point.x > Math.min(rect.right,viewport.right) || point.y < Math.max(rect.top,viewport.top) || point.y > Math.min(rect.bottom,viewport.bottom)) return null;
  const rows = [...board.querySelectorAll('[data-drag-row]')];
  if (!rows.length) return {kind:'row',before:null};
  for (const row of rows) {
   const bounds = row.getBoundingClientRect();
   if (point.y < bounds.top + 16) return {kind:'row',before:row.dataset.dragRow};
   if (point.y > bounds.bottom - 16) continue;
   const cards = [...row.querySelectorAll('[data-drag-key]')];
   const slot = cards.findIndex(item => { const bounds = item.getBoundingClientRect(); return point.x < bounds.left+bounds.width/2; });
   return slot < 0 ? {kind:'beside',field:cards[cards.length-1].dataset.dragKey,side:'right'} : {kind:'beside',field:cards[slot].dataset.dragKey,side:'left'};
  }
  return {kind:'row',before:null};
 }

 function indicate(target) {
  hideIndicator();
  if (!target) return;
  const bounds = board.getBoundingClientRect();
  let box;
  let invalid = false;
  let vertical = false;
  if (target.kind === 'row') {
   const row = target.before ? board.querySelector(`[data-drag-row="${target.before}"]`) : null;
   const last = [...board.querySelectorAll('[data-drag-row]')].at(-1);
   const y = row ? row.getBoundingClientRect().top - 8 : last ? last.getBoundingClientRect().bottom + 8 : bounds.top+42;
   box = {x:bounds.left+12,y,width:bounds.width-24,height:3};
  } else {
   const card = board.querySelector(`[data-drag-key="${target.field}"]`);
   const rect = card.getBoundingClientRect();
   const row = fieldRow(state,target.field);
   invalid = row.fields.length - (drag?.source.field && row.fields.includes(drag.source.field) ? 1 : 0) >= 4;
   const siblings = [...card.parentElement.querySelectorAll('[data-drag-key]')];
   const slot = siblings.indexOf(card)+(target.side === 'right' ? 1 : 0);
   const left = slot > 0 ? siblings[slot-1].getBoundingClientRect().right : rect.left;
   const right = slot < siblings.length ? siblings[slot].getBoundingClientRect().left : rect.right;
   box = {x:(left+right)/2-1.5,y:rect.top,width:3,height:rect.height};
   vertical = true;
  }
  indicator.classList.toggle('is-vertical',vertical);
  indicator.classList.toggle('is-invalid',invalid);
  board.classList.toggle('is-drop-invalid',invalid);
  Object.assign(indicator.style,{left:box.x+'px',top:box.y+'px',width:box.width+'px',height:box.height+'px'});
  document.querySelector('.lforms-drag-fallback')?.classList.toggle('is-invalid',invalid);
  indicator.firstElementChild.hidden = invalid;
  indicator.firstElementChild.textContent = target.kind === 'row' ? strings.newRow : strings.inRow;
  indicator.firstElementChild.style.left = vertical && box.x > innerWidth-150 ? '-110px' : '8px';
  indicator.hidden = false;
 }

 function track(event) {
  if (drag && event.type === 'touchcancel') { drag.cancelled = true; hideIndicator(); }
  if (!drag || drag.cancelled) return;
  drag.point = coords(event) || drag.point;
  drag.target = targetAt(drag.point);
  indicate(drag.target);
 }

 const sortableOptions = source => ({
  group:{name:'logical-forms-prototype',pull:source === 'palette' ? 'clone' : true,put:false},
  sort:false,
  draggable:source === 'palette' ? '[data-drag-type]' : '[data-drag-key]',
  handle:source === 'palette' ? undefined : '[data-drag-handle]',
  forceFallback:true,
  supportPointer:false,
  fallbackOnBody:true,
  fallbackTolerance:5,
  delayOnTouchOnly:true,
  delay:180,
  touchStartThreshold:5,
  scrollSensitivity:65,
  scrollSpeed:12,
  ghostClass:'lforms-drag-source',
  chosenClass:'lforms-drag-chosen',
  fallbackClass:'lforms-drag-fallback',
  onStart(event) {
   drag = {source:source === 'palette' ? {type:event.item.dataset.dragType} : {field:event.item.dataset.dragKey},target:null,point:null,cancelled:false};
   if (source === 'field') select(event.item.dataset.dragKey,false);
   root.classList.add('is-dragging');
   root.dataset.dragActive = 'true';
   announce(strings.outside);
  },
  onEnd() {
   const finished = drag;
   drag = null;
   root.classList.remove('is-dragging');
   root.dataset.dragActive = 'false';
   hideIndicator();
   ignoreClickUntil = performance.now()+350;
   // Wait until Sortable has removed its fallback clone and reset its globals.
   requestAnimationFrame(() => {
    if (!finished || finished.cancelled) { renderOptions(); return announce(strings.cancelled); }
    if (finished.source.type) createField(finished.source.type,finished.target,null,'drag').catch(()=>{});
    else finishChange(place(state,finished.source,finished.target,types,identify),strings.moved,false,'drag');
   });
  },
 });
 const paletteSortable = new Sortable(palette,sortableOptions('palette'));
 // Register the empty canvas too, so Sortable handles drag-over/click cleanup
 // consistently before any rows exist. Placement still goes through our model.
 const boardSortable = new Sortable(board,{group:{name:'logical-forms-prototype',put:false},sort:false,draggable:'[data-drag-placeholder]'});
 root.dataset.sortableVersion = Sortable.version;

 function render(updateOptions=true) {
  for (const sortable of rowSortables) sortable.destroy();
  rowSortables = [];
  for (const card of board.querySelectorAll('[data-drag-key]')) emit('field.unmount',{fieldId:Number(card.dataset.dragKey),element:card});
  const previousSubmit = board.querySelector('[data-builder-submit]');
  if (previousSubmit) emit('submit.unmount',{element:previousSubmit});
  board.replaceChildren();
  for (const [index,row] of state.layout.rows.entries()) {
   const rowElement = element('div','lforms-drag-row');
   rowElement.dataset.dragRow = row.id;
   rowElement.style.setProperty('--lforms-drag-columns',persistent ? 12 : row.fields.length);
   rowElement.setAttribute('role','group');
   rowElement.setAttribute('aria-label',`${strings.row} ${index+1}`);
   for (const key of row.fields) {
    const field = state.fields[key];
    const card = element('div','lforms-drag-card' + (selectedKey === key ? ' is-selected' : ''));
    card.dataset.dragKey = key;
    if (persistent) card.style.gridColumn = 'span '+rowSpans(row)[key];
    card.tabIndex = 0;
    card.setAttribute('role','group');
    card.setAttribute('aria-label',`${describe(key)} ${strings.field.toLowerCase()}`);
    card.title = strings.keyboard;
    const header = element('div','lforms-drag-card-heading');
    const handle = element('span','lforms-drag-handle','⠿');
    handle.dataset.dragHandle = '';
    handle.setAttribute('aria-hidden','true');
    header.append(handle,element('strong','',field.settings.label + (field.settings.required ? ' *' : '')));
    const inputTemplate = [...root.querySelectorAll('[data-builder-input-template]')].find(item=>item.dataset.builderInputTemplate === field.type);
    const serverTemplate = document.createElement('template');
    if (persistent) serverTemplate.innerHTML = renderCache.get(String(key))?.preview || '';
    const preview = (persistent ? serverTemplate.content.firstElementChild?.cloneNode(true) : inputTemplate?.content.firstElementChild?.cloneNode(true)) || element('div','',strings.editorMissing);
    preview.className = 'lforms-drag-field-preview';
    preview.setAttribute('aria-hidden','true');
    for (const node of preview.querySelectorAll('[data-preview-label],[data-preview-help]')) node.remove();
    for (const node of preview.querySelectorAll('*')) {
     for (const attribute of ['id','for','aria-describedby','aria-labelledby']) {
      if (node.hasAttribute(attribute)) node.setAttribute(attribute,node.getAttribute(attribute).replaceAll('lforms-builder-native-preview','lforms-builder-card-'+key));
     }
    }
    for (const control of preview.querySelectorAll('input,textarea,select,button')) {
     control.classList.add('lforms-drag-input');
     control.disabled = true;
     control.tabIndex = -1;
     control.removeAttribute('name');
     control.removeAttribute('aria-describedby');
     control.removeAttribute('aria-labelledby');
     if ((!persistent || renderCache.get(String(key))?.fingerprint !== JSON.stringify(field)) && 'placeholder' in control && 'placeholder' in field.settings) control.placeholder = field.settings.placeholder;
    }
    const actions = element('div','lforms-drag-card-actions');
    const remove = element('button','');
    remove.append(icon('trash'));
    const duplicate = element('button','');
    duplicate.type = 'button';
    duplicate.dataset.dragDuplicate = key;
    duplicate.setAttribute('aria-label',`${strings.duplicate} ${describe(key)}`);
    duplicate.title = strings.duplicate;
    duplicate.append(icon('duplicate'));
    remove.type = 'button';
    remove.dataset.dragRemove = key;
    remove.setAttribute('aria-label',`${strings.remove} ${describe(key)}`);
    remove.title = strings.remove;
    if (persistent) {
     const badge = element('span','lforms-builder-field-id','#'+key);
     badge.setAttribute('aria-label',strings.fieldId+' '+key);
     actions.append(badge);
    }
    actions.append(duplicate,remove);
    card.append(header,preview,actions);
    if (persistent) card.append(resizeHandle(key,resizeBounds(state,key)));
    if (field.settings.help) card.append(element('p','lforms-builder-field-help',field.settings.help));
    if (!types[field.type]) card.append(element('p','lforms-builder-option-error',strings.missing));
    duplicate.disabled = !types[field.type];
    rowElement.append(card);
   }
   board.append(rowElement);
   rowSortables.push(new Sortable(rowElement,sortableOptions('field')));
  }
  if (persistent && Object.keys(state.fields).length) {
   const wrapper = element('div','lforms-builder-submit' + (selectedSubmit ? ' is-selected' : ''));
   wrapper.dataset.builderSubmit = '';
   wrapper.dataset.alignment = state.settings.button_alignment;
   const button = element('button','lforms-builder-submit-preview',state.settings.submit_label);
   button.type = 'button';
   button.dataset.builderSubmitSelect = '';
   button.setAttribute('aria-label',strings.editSubmit);
   const slot = element('span','lforms-builder-submit-slot');
   slot.dataset.submitSlot = '';
   if (state.settings.button_span) slot.style.width = submitWidth(state.settings.button_span);
   slot.append(button,resizeHandle('submit',{minimum:3,maximum:12,current:state.settings.button_span || 3}));
   wrapper.append(slot);
   board.append(wrapper);
   emit('submit.rendered',{settings:copy(buttonSettings(state)),element:wrapper});
  } else if (selectedSubmit) selectedSubmit = false;
  if (!state.layout.rows.length) {
   const empty = element('div','lforms-drag-empty');
   empty.append(element('h2','',strings.empty),element('p','',strings.emptyHelp));
   board.append(empty);
  }
  const fieldCount = Object.keys(state.fields).length;
  const rowCount = state.layout.rows.length;
  root.querySelector('[data-drag-count]').textContent = `${fieldCount} ${fieldCount === 1 ? strings.field.toLowerCase() : strings.fields} · ${rowCount} ${rowCount === 1 ? strings.row.toLowerCase() : strings.rows}`;
  root.querySelector('[data-drag-document]').textContent = JSON.stringify(state,null,2);
  for (const card of board.querySelectorAll('[data-drag-key]')) emit('field.rendered',{fieldId:Number(card.dataset.dragKey),field:copy(state.fields[card.dataset.dragKey]),element:card});
  const completed=events;events=[];for (const [name,data] of completed) emit(name,data);
  root.querySelector('[data-drag-undo]').disabled = !history.length;
  root.querySelector('[data-drag-clear]').disabled = !Object.keys(state.fields).length;
  if (!state.fields[selectedKey]) selectedKey = null;
  if (updateOptions) renderOptions();
  updateSaveState();
 }

 // Resizing previews geometry only; one committed transition enters history.
 const resizeHandle = (id,bounds) => {
  const handle = element('span','lforms-builder-resize');
  handle.dataset.resize = id;
  handle.tabIndex = 0;
  handle.setAttribute('role','slider');
  handle.setAttribute('aria-label',id==='submit' ? strings.resizeSubmit : strings.resizeField+' '+describe(id));
  handle.setAttribute('aria-orientation','horizontal');
  handle.setAttribute('aria-valuemin',bounds.minimum);
  handle.setAttribute('aria-valuemax',bounds.maximum);
  handle.setAttribute('aria-valuenow',bounds.current);
  if(id==='submit' && !state.settings.button_span)handle.setAttribute('aria-valuetext',strings.automaticWidth);
  handle.title = strings.resizeHelp;
  handle.addEventListener('lostpointercapture',()=>finishResize(true));
  return handle;
 };
 const resizedDocument = (original,id,span) => {
  if (id!=='submit') return resizeField(original,id,span);
  if (!Number.isInteger(span) || (span!==0 && (span<3 || span>12)) || !Object.keys(original.fields).length) return original;
  return {...original,settings:{...original.settings,button_span:span}};
 };
 const commitResize = (id,span,source) => {
  if (!persistent || saving || resizing || pending) return false;
  const next = resizedDocument(state,id,span);
  if (JSON.stringify(next)===JSON.stringify(state) || !remember(next,source)) return false;
  render();
  announce(strings.resized);
  return true;
 };
 const submitWidth = span => `calc((100% + var(--lforms-grid-gap) + var(--lforms-grid-inset)) * ${span} / 12 - var(--lforms-grid-gap) - var(--lforms-grid-inset))`;
 const previewWidths = document => {
  for (const row of document.layout.rows) {
   for (const id of row.fields) board.querySelector(`[data-drag-key="${id}"]`).style.gridColumn='span '+rowSpans(row)[id];
  }
  const slot=board.querySelector('[data-submit-slot]');
  if(slot) slot.style.width=document.settings.button_span ? submitWidth(document.settings.button_span) : '';
 };
 const finishResize = cancelled => {
  if (!resizing) return;
  const finished=resizing;
  resizing=null;
  options.inert=false;palette.inert=false;title.disabled=false;
  root.classList.remove('is-resizing');
  if (!cancelled && finished.moved) commitResize(finished.id,finished.span,'resize');
  previewWidths(state);
  const handle=[...board.querySelectorAll('[data-resize]')].find(node=>node.dataset.resize===finished.id);
  handle?.focus({preventScroll:true});
  updateSaveState();
 };
 board.addEventListener('pointerdown',event=>{
  const handle=event.target.closest('[data-resize]');
  if (!handle || event.button!==0 || saving || resizing || pending || drag) return;
  event.preventDefault();event.stopPropagation();
  const id=handle.dataset.resize;
  const row=handle.closest('[data-drag-row]') || handle.closest('[data-builder-submit]');
  const rect=row.getBoundingClientRect();
  const computed=getComputedStyle(row);
  const gap=id==='submit' ? parseFloat(computed.getPropertyValue('--lforms-grid-gap')) : parseFloat(computed.columnGap);
  const direction=id==='submit' ? (state.settings.button_alignment==='right' ? -1 : state.settings.button_alignment==='center' ? 2 : 1) : computed.direction==='rtl' ? -1 : 1;
  const width=rect.width;
  const current=id==='submit' ? state.settings.button_span || Math.max(3,Math.round(handle.parentElement.getBoundingClientRect().width/((width+14)/12))) : resizeBounds(state,id).current;
  resizing={id,start:event.clientX,current,span:id==='submit' ? state.settings.button_span : current,moved:false,direction,pitch:(width+gap)/12,original:state,pointer:event.pointerId};
  handle.setPointerCapture(event.pointerId);
  options.inert=true;palette.inert=true;title.disabled=true;
  root.classList.add('is-resizing');updateSaveState();
 });
 document.addEventListener('pointermove',event=>{
  if (!resizing || event.pointerId!==resizing.pointer) return;
  if(Math.abs(event.clientX-resizing.start)>2)resizing.moved=true;
  const requested=resizing.current+Math.round((event.clientX-resizing.start)*resizing.direction/resizing.pitch);
  const next=resizedDocument(resizing.original,resizing.id,resizing.id==='submit' ? Math.max(3,Math.min(12,requested)) : requested);
  resizing.span=resizing.id==='submit' ? next.settings.button_span : resizeBounds(next,resizing.id).current;
  previewWidths(next);
 });
 document.addEventListener('pointerup',event=>{if(resizing && event.pointerId===resizing.pointer)finishResize(false);});
 document.addEventListener('pointercancel',()=>finishResize(true));
 window.addEventListener('blur',()=>finishResize(true));
 board.addEventListener('keydown',event=>{
  const handle=event.target.closest('[data-resize]');
  if (!handle) return;
  const id=handle.dataset.resize;
  const bounds=id==='submit' ? {minimum:3,maximum:12,current:state.settings.button_span || 3} : resizeBounds(state,id);
  const span=event.key==='ArrowRight' ? bounds.current+1 : event.key==='ArrowLeft' ? bounds.current-1 : event.key==='Home' ? bounds.minimum : event.key==='End' ? bounds.maximum : id==='submit' && ['Backspace','Delete'].includes(event.key) ? 0 : null;
  if(span===null)return;
  event.preventDefault();event.stopPropagation();
  commitResize(id,span,'keyboard');
  [...board.querySelectorAll('[data-resize]')].find(node=>node.dataset.resize===id)?.focus({preventScroll:true});
 });
 document.addEventListener('keydown',event=>{if(event.key==='Escape' && resizing){event.preventDefault();finishResize(true);}},true);

 // A fresh activation is deliberate; suppress only the click left over from a drag.
 for (const eventName of ['mousedown','touchstart','keydown']) root.addEventListener(eventName,()=> {
  if (!drag) ignoreClickUntil = 0;
 },true);

 palette.addEventListener('click',event => {
  const button = event.target.closest('[data-drag-type]');
  if (button && performance.now() >= ignoreClickUntil && !drag) append(button.dataset.dragType);
 });
 board.addEventListener('click',event => {
  if (drag || resizing || performance.now() < ignoreClickUntil) return;
  if (event.target.closest('[data-resize]')) return;
  if (event.target.closest('[data-builder-submit]')) { selectSubmit(); return; }
  const duplicate = event.target.closest('[data-drag-duplicate]');
  if (duplicate) {
   duplicateFieldCommand(duplicate.dataset.dragDuplicate).catch(()=>{});
   return;
  }
  const remove = event.target.closest('[data-drag-remove]');
  if (remove) {
   const id = remove.dataset.dragRemove;
   removeCommand(()=>removeField(state,id)).then(changed=>{if(changed)palette.querySelector('button')?.focus({preventScroll:true});}).catch(()=>{});
  }
  if (!remove) select(event.target.closest('[data-drag-key]')?.dataset.dragKey || null);
 });
 board.addEventListener('keydown',event => {
  const card = event.target.closest('[data-drag-key]');
  if (card && event.target === card && ['Enter',' '].includes(event.key) && !drag) { event.preventDefault(); select(card.dataset.dragKey); options.querySelector('[data-setting-key]')?.focus(); return; }
  if (!card || event.target !== card || !event.altKey || !event.key.startsWith('Arrow') || drag) return;
  event.preventDefault();
  const key = card.dataset.dragKey;
  const row = fieldRow(state,key);
  const index = row.fields.indexOf(key);
  const rowIndex = state.layout.rows.indexOf(row);
  let target = null;
  if (event.key === 'ArrowLeft' && index > 0) target = {kind:'beside',field:row.fields[index-1],side:'left'};
  if (event.key === 'ArrowRight' && index < row.fields.length-1) target = {kind:'beside',field:row.fields[index+1],side:'right'};
  if (event.key === 'ArrowLeft' && index === 0 && rowIndex > 0) target = {kind:'beside',field:state.layout.rows[rowIndex-1].fields[state.layout.rows[rowIndex-1].fields.length-1],side:'right'};
  if (event.key === 'ArrowRight' && index === row.fields.length-1 && rowIndex < state.layout.rows.length-1) target = {kind:'beside',field:state.layout.rows[rowIndex+1].fields[0],side:'left'};
  if (event.key === 'ArrowUp') target = {kind:'row',before:state.layout.rows[Math.max(0,rowIndex-1)].id};
  if (event.key === 'ArrowDown') target = {kind:'row',before:state.layout.rows[rowIndex+2]?.id || null};
  if (target) finishChange(place(state,{field:key},target,types,identify),strings.moved,true);
 });
 root.querySelector('[data-drag-search]').addEventListener('input',event => {
  const query = event.target.value.trim().toLocaleLowerCase();
  let count = 0;
  for (const button of palette.querySelectorAll('[data-drag-type]')) {
   button.hidden = !types[button.dataset.dragType].label.toLocaleLowerCase().includes(query);
   if (!button.hidden) count++;
  }
  root.querySelector('[data-drag-no-results]').hidden = count > 0;
 });
 root.querySelector('[data-drag-undo]').addEventListener('click',()=> {
  if (drag || resizing || saving || !history.length) return;
  removeCommand(()=>history.at(-1),'undo',false).catch(()=>{});
 });
 root.querySelector('[data-drag-clear]').addEventListener('click',()=> {
  if (drag || resizing || saving || !Object.keys(state.fields).length) return;
  removeCommand(()=>({...state,...emptyDocument()}),'clear').catch(()=>{});
 });
 addTab.addEventListener('click',()=>showPanel('add'));
 optionsTab.addEventListener('click',()=>showPanel('options'));
 for (const tab of [addTab,optionsTab]) tab.addEventListener('keydown',event=>{
  if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key) || optionsTab.disabled) return;
  event.preventDefault();
  const next = event.key === 'Home' ? addTab : event.key === 'End' ? optionsTab : tab === addTab ? optionsTab : addTab;
  next.click(); next.focus();
 });
 options.addEventListener('focusin',event=>{ if (editingControl !== event.target) editingControl = null; });
 options.addEventListener('input',event=>{
  const buttonControl = event.target.closest('[data-button-setting]');
  if (buttonControl) {
   if (saving || resizing || !selectedSubmit) return;
   const key = buttonControl.dataset.buttonSetting;
   const next = {...state,settings:{...state.settings,[key]:buttonControl.value}};
   if (!remember(next,'settings',buttonControl.tagName === 'SELECT' || editingControl !== buttonControl)) { renderOptions(); return; }
   settingsErrors = {};
   notice.hidden = true;
   for (const node of options.querySelectorAll('.lforms-builder-option-error')) node.remove();
   for (const node of options.querySelectorAll('[aria-invalid]')) { node.removeAttribute('aria-invalid'); node.removeAttribute('aria-describedby'); }
   editingControl = buttonControl;
   render(false);
   return;
  }
  const control = event.target.closest('[data-setting-key]');
  if (!control || saving || resizing || !state.fields[selectedKey]) return;
  delete errors[selectedKey];
  notice.hidden = true;
  for (const node of options.querySelectorAll('.lforms-builder-option-error')) node.remove();
  for (const node of options.querySelectorAll('[aria-invalid]')) {
   node.removeAttribute('aria-invalid');
   node.setAttribute('aria-describedby',(node.getAttribute('aria-describedby') || '').split(' ').filter(id=>!id.endsWith('-error')).join(' '));
  }
  const next = normalize(state);
  next.fields[selectedKey] = {...state.fields[selectedKey],settings:{...state.fields[selectedKey].settings,[control.dataset.settingKey]:control.type === 'checkbox' ? control.checked : control.value}};
  if (!remember(next,'settings',editingControl !== control)) { renderOptions(); return; }
  editingControl = control;
  // Only redraw the canvas: the active option and caret remain untouched.
  render(false);
  scheduleRefresh(selectedKey);
  updateSaveState();
 });
 title?.addEventListener('input',updateSaveState);
 saveButton?.addEventListener('click',async()=>{
  if (saving || resizing || pending || !dirty()) return;
  for (const timer of timers.values()) clearTimeout(timer);timers.clear();
  if (!emit('form.before_save',{definition:wire(state)},true)) return;
  emit('form.saving');
  saving = true;
  errors = {};
  settingsErrors = {};
  notice.hidden = true;
  updateSaveState();
  root.querySelector('.lforms-drag-workspace').inert = true;
  title.disabled = true;
  for (const button of root.querySelectorAll('[data-drag-undo],[data-drag-clear]')) button.disabled = true;
  try {
   const removed = [...savedFieldIds].filter(id=>!state.fields[id]);
   const approved = removed.every(id=>removalApprovals.has(id));
   const payload = {version,title:title.value,status:form.status,definition:wire(state),field_tokens:fieldTokens,
    ...(approved && removed.length ? {confirm_delete_fields:removed.filter(id=>removalApprovals.get(id).dataConfirmed).map(Number)} : {})};
   const send = () => fetch(endpoint,{method:'PUT',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':nonce},body:JSON.stringify(payload)});
   let response = await send();
   let body = await response.json();
   if (!response.ok && body.code === 'logical_forms_field_deletion_confirmation') {
    if (!window.confirm((body.data?.confirm_delete_fields || []).length===1?strings.confirmFieldDelete:strings.confirmFieldsDelete)) {
     announce(strings.deletionCancelled);
     emit('form.save_cancelled',{reason:'field_deletion'});
     return;
    }
    payload.confirm_delete_fields = body.data.confirm_delete_fields;
    response = await send();
    body = await response.json();
   }
   if (!response.ok) {
    errors = body.data?.fields || {};
    settingsErrors = body.data?.settings || {};
    throw new Error(body.message || strings.failed);
   }
   state = normalize(body.definition);
   version = body.version;
   savedFieldIds = new Set(Object.keys(state.fields));
   removalApprovals.clear();
   Object.assign(fieldTokens,body.field_tokens || {});
   title.value = body.title;
   savedSnapshot = snapshot();
   render();
   announce(strings.saved);
   emit('form.saved',{version,definition:wire(state)});
  } catch (error) {
   emit('form.save_failed',{message:error.message});
   notice.textContent = error.message || strings.failed;
   notice.hidden = false;
   const invalid = Object.keys(errors)[0];
   if (Object.keys(settingsErrors).some(key=>buttonKeys.includes(key))) selectSubmit();
   if (invalid) { select(invalid); options.querySelector('[aria-invalid=true]')?.focus(); }
  } finally {
   saving = false;
   root.querySelector('.lforms-drag-workspace').inert = false;
   title.disabled = false;
   root.querySelector('[data-drag-undo]').disabled = !history.length;
   root.querySelector('[data-drag-clear]').disabled = !Object.keys(state.fields).length;
   updateSaveState();
   if (Object.keys(errors).length || Object.keys(settingsErrors).length) options.querySelector('[aria-invalid=true]')?.focus();
  }
 });
 window.addEventListener('beforeunload',event=>{ if (dirty()) { event.preventDefault(); event.returnValue = ''; } });
 for (const name of ['mousemove','touchmove','mouseup','touchend','touchcancel']) document.addEventListener(name,track,{capture:true,passive:true});
 document.addEventListener('scroll',()=> { if (drag && !drag.cancelled) { drag.target = targetAt(drag.point); indicate(drag.target); } },true);
 document.addEventListener('keydown',event => {
  if (event.key !== 'Escape' || !drag) return;
  event.preventDefault(); drag.cancelled = true; hideIndicator();
  document.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));
 },true);
 window.addEventListener('blur',()=> {
  if (!drag) return;
  drag.cancelled = true;
  document.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));
 });
 window.addEventListener('pagehide',event=> {
  if (event.persisted) return;
  document.documentElement.classList.remove('lforms-builder-document');
  paletteSortable.destroy();
  boardSortable.destroy();
  for (const sortable of rowSortables) sortable.destroy();
 });
 builder = Object.freeze({
  root,
  getForm:()=>({id:form?.id || null,version,definition:wire(state)}),
  getField:id=>state.fields[String(id)] ? copy(state.fields[String(id)]) : null,
  on:(name,callback)=>{const listener=event=>{if(callback(event.detail,event)===false)event.preventDefault();};root.addEventListener('logicalforms:'+name,listener);return ()=>root.removeEventListener('logicalforms:'+name,listener);},
  addField:(type,target={kind:'row',before:null},settings=null)=>createField(type,target,settings,'api'),
  duplicateField:id=>duplicateFieldCommand(String(id)),
  removeField:id=>removeCommand(()=>state.fields[String(id)] ? removeField(state,String(id)) : state,'api'),
  updateField:(id,settings)=>{if(saving || resizing)return false;id=String(id);if(!state.fields[id])return false;const next=normalize(state);next.fields[id]={...next.fields[id],settings:{...next.fields[id].settings,...settings}};if(!remember(next,'api'))return false;render();scheduleRefresh(id);return true;},
  moveField:(id,target)=>!saving && !resizing && finishChange(place(state,{field:String(id)},placement(target),types,identify),strings.moved,false,'api'),
  selectField:id=>select(String(id)),
  selectSubmit,
  resizeField:(id,span)=>commitResize(String(id),span,'api'),
  resizeSubmit:span=>commitResize('submit',span,'api'),
  getSubmitSettings:()=>copy(buttonSettings(state)),
  refreshField:id=>refresh(String(id)),
  whenIdle:()=>{if(resizing)return queue;for(const [id,timer] of timers){clearTimeout(timer);refresh(id).catch(()=>{});}timers.clear();return queue;},
 });
 root.logicalFormsBuilder = builder;
 render();
 root.dataset.dragMounted = 'true';
 emit('builder.ready');
}
