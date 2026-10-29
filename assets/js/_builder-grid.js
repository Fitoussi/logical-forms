import {place, removeField, fieldRow} from './_drag-prototype-state.js';

const copy = value => JSON.parse(JSON.stringify(value));
export const rowSpans = row => row.spans || Object.fromEntries(row.fields.map(id=>[id,12/row.fields.length]));

/** Keep widths with identities; consume spare space before shrinking for insertion. */
export function placeGrid(document, source, target, types, identify) {
 const result = place(document,source,target,types,identify);
 if (!result.changed) return result;
 const widths = Object.assign({},...document.layout.rows.map(row=>rowSpans(row)));
 const destination = fieldRow(result.document,result.key);
 const previous = source.field ? fieldRow(document,source.field) : null;
 for (const row of result.document.layout.rows) {
  row.spans = Object.fromEntries(row.fields.map(id=>[id,widths[id] || 3]));
 }
 if (previous?.id === destination.id) return result;
 const others = destination.fields.filter(id=>id!==result.key);
 const desired = source.field ? widths[source.field] : source.span || (target.kind==='row' ? 12 : 3);
 destination.spans[result.key] = Math.min(desired,12-3*others.length);
 let need = Math.max(0,Object.values(destination.spans).reduce((a,b)=>a+b,0)-12);
 const position = destination.fields.indexOf(result.key);
 const neighbors = [...destination.fields.slice(position+1),...destination.fields.slice(0,position).reverse()];
 for (const id of neighbors) {
  const take = Math.min(need,destination.spans[id]-3);
  destination.spans[id] -= take;
  need -= take;
 }
 return result;
}

export function removeGridField(document, id) {
 const next = removeField(document,id);
 if (next===document) return next;
 for (const row of next.layout.rows) {
  const previous = rowSpans(fieldRow(document,row.fields[0]));
  row.spans = Object.fromEntries(row.fields.map(key=>[key,previous[key]]));
 }
 return next;
}

/** A right edge trades space with only its next neighbor, or trailing spare space. */
export function resizeBounds(document, id) {
 const row = fieldRow(document,id);
 if (!row) return null;
 const spans = rowSpans(row), index = row.fields.indexOf(id), neighbor = row.fields[index+1];
 const maximum = neighbor ? spans[id]+spans[neighbor]-3 : 12-Object.entries(spans).reduce((sum,[key,span])=>sum+(key===id ? 0 : span),0);
 return {minimum:3,maximum,current:spans[id],neighbor};
}

export function resizeField(document, id, requested) {
 const bounds = resizeBounds(document,id);
 if (!bounds || !Number.isInteger(requested)) return document;
 const width = Math.max(bounds.minimum,Math.min(bounds.maximum,requested));
 if (width===bounds.current) return document;
 const next = copy(document), row = fieldRow(next,id);
 row.spans = {...rowSpans(row),[id]:width};
 if (bounds.neighbor) row.spans[bounds.neighbor] += bounds.current-width;
 return next;
}
