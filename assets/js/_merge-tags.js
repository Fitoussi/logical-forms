/** Product-owned picker shared by editor and textarea contexts. */
export function mountMergeTags(root, {capture, insert}) {
 const toggle = root.querySelector('[data-merge-open]');
 const panel = root.querySelector('[data-merge-panel]');
 const search = root.querySelector('[data-merge-search]');
 const tags = [...root.querySelectorAll('[data-merge-value]')];
 let selection;
 const close = (restore = true) => {panel.hidden = true; toggle.setAttribute('aria-expanded','false'); if(restore)toggle.focus();};
 const filter = () => {
  const query = search.value.trim().toLocaleLowerCase();
  for(const tag of tags) tag.hidden = !tag.textContent.toLocaleLowerCase().includes(query);
  for(const group of root.querySelectorAll('[data-merge-group]')) group.hidden = !group.querySelector('[data-merge-value]:not([hidden])');
  root.querySelector('[data-merge-empty]').hidden = tags.some(tag=>!tag.hidden);
 };
 toggle.hidden = false;
 toggle.addEventListener('pointerdown',()=>{if(panel.hidden)selection=capture();});
 toggle.addEventListener('click',()=>{
  if(!panel.hidden){close();return;}
  if(!selection)selection=capture();
  search.value='';filter(); panel.hidden=false;toggle.setAttribute('aria-expanded','true');search.focus();
 });
 root.querySelector('[data-merge-close]').addEventListener('click',()=>{close();selection=null;});
 search.addEventListener('input',filter);
 panel.addEventListener('click',event=>{
  const tag=event.target.closest('[data-merge-value]');if(!tag)return;
  close(false);insert(tag.dataset.mergeValue,selection);selection=null;
 });
 root.addEventListener('keydown',event=>{
  if(panel.hidden)return;
  if(event.key==='Escape'){event.preventDefault();event.stopPropagation();close();selection=null;return;}
  const visible=tags.filter(tag=>!tag.hidden);
  if(['ArrowDown','ArrowUp'].includes(event.key)){
   event.preventDefault();const index=visible.indexOf(document.activeElement);
   const next=event.key==='ArrowDown' ? Math.min(index+1,visible.length-1) : Math.max(index-1,0);
   visible[next]?.focus();
  }
 });
 document.addEventListener('pointerdown',event=>{if(!panel.hidden&&!root.contains(event.target)){close(false);selection=null;}});
 root.addEventListener('focusout',event=>{if(event.relatedTarget&&!root.contains(event.relatedTarget)){close(false);selection=null;}});
 return {close:()=>{close(false);selection=null;}};
}
