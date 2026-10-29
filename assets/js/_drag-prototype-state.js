/**
 * Pure row placement for the experiment. No DOM, storage or drag-library objects.
 */
export const emptyDocument = () => ({fields:{}, layout:{rows:[]}});
const copy = value => JSON.parse(JSON.stringify(value));
export const fieldRow = (document, key) => document.layout.rows.find(row => row.fields.includes(key));

/**
 * A source is a new type or an existing field key. A target is a row insertion
 * before an existing row (null means append), or a side of an existing field.
 * Only a valid completed operation allocates identities and changes the document.
 */
export function place(document, source, target, types, identify) {
 const fail = error => ({document, changed:false, error});
 const rows = document.layout.rows;
 const moving = source.field ? document.fields[source.field] : null;
 if (!target || (!moving && (!source.type || !types[source.type]))) return fail('outside');
 const originalRow = moving ? fieldRow(document, source.field) : null;
 let targetRow;
 let beforeIndex;
 if (target.kind === 'beside') {
  targetRow = fieldRow(document, target.field);
  if (!targetRow || !['left','right'].includes(target.side)) return fail('outside');
  if (source.field === target.field) return fail(null);
  if (targetRow.fields.length - (targetRow === originalRow ? 1 : 0) >= 4) return fail('full');
 } else if (target.kind === 'row') {
  beforeIndex = target.before === null ? rows.length : rows.findIndex(row => row.id === target.before);
  if (beforeIndex < 0) return fail('outside');
  const oldIndex = rows.indexOf(originalRow);
  if (originalRow?.fields.length === 1 && [oldIndex,oldIndex+1].includes(beforeIndex)) return fail(null);
 } else return fail('outside');
 const next = copy(document);
 if (moving) {
  for (const row of next.layout.rows) row.fields = row.fields.filter(key => key !== source.field);
  next.layout.rows = next.layout.rows.filter(row => row.fields.length);
 }
 const key = moving ? source.field : identify('f');
 if (!moving) next.fields[key] = {type:source.type, settings:copy(types[source.type].settings), visible_when:[]};
 if (target.kind === 'beside') {
  const row = next.layout.rows.find(item => item.id === targetRow.id);
  row.fields.splice(row.fields.indexOf(target.field) + (target.side === 'right' ? 1 : 0), 0, key);
 } else {
  const preceding = new Set(rows.slice(0,beforeIndex).map(row => row.id));
  const position = next.layout.rows.filter(row => preceding.has(row.id)).length;
  next.layout.rows.splice(position,0,{id:identify('r'),fields:[key]});
 }
 // Keep row identities and avoid history entries for an unchanged same-row move.
 if (JSON.stringify(next) === JSON.stringify(document)) return fail(null);
 return {document:next, changed:true, error:null, key};
}

export function removeField(document, key) {
 if (!document.fields[key]) return document;
 const next = copy(document);
 delete next.fields[key];
 for (const row of next.layout.rows) row.fields = row.fields.filter(field => field !== key);
 next.layout.rows = next.layout.rows.filter(row => row.fields.length);
 return next;
}

/**
 * Duplicate a field's configuration with a fresh identity and valid placement.
 */
export function duplicateField(document, key, types, identify) {
 const field = document.fields[key];
 const row = fieldRow(document,key);
 if (!field || !row || !types[field.type]) return {document,changed:false,error:'outside'};
 const rowIndex = document.layout.rows.indexOf(row);
 const target = row.fields.length < 4 ? {kind:'beside',field:key,side:'right'} : {kind:'row',before:document.layout.rows[rowIndex+1]?.id || null};
 const result = place(document,{type:field.type},target,types,identify);
 if (result.changed) result.document.fields[result.key] = copy(field);
 return result;
}
