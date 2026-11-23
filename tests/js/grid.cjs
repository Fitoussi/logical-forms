const fs=require('node:fs'),assert=require('node:assert/strict'),path=require('node:path');
const { writeTestResult } = require( '../support/js-fixtures.cjs' );
(async()=>{
 const uri=file=>'data:text/javascript;base64,'+Buffer.from(fs.readFileSync(file,'utf8')).toString('base64');
 const model=fs.readFileSync(path.join(__dirname,'../../assets/js/_builder-grid.js'),'utf8').replace("'./_builder-state.js'",JSON.stringify(uri(path.join(__dirname,'../../assets/js/_builder-state.js'))));
 const {resizeField,resizeBounds,rowSpans,placeGrid,removeGridField}=await import('data:text/javascript;base64,'+Buffer.from(model).toString('base64'));
 const checks=[];const check=(c,l)=>{assert.ok(c,l);checks.push(l)};
 const types={text:{settings:{label:'Text'}}};let count=3;const id=prefix=>prefix==='f'?String(++count):'r_'+(++count);
 const initial={fields:{1:{type:'text'},2:{type:'text'},3:{type:'text'}},layout:{rows:[{id:'r',fields:['1','2','3']} ]}};
 check(JSON.stringify(rowSpans(initial.layout.rows[0]))===JSON.stringify({1:4,2:4,3:4}),'Legacy rows resolve equal widths');
 let next=resizeField(initial,'1',5);
 check(JSON.stringify(next.layout.rows[0].spans)===JSON.stringify({1:5,2:3,3:4}),'Shared boundary creates 5+3+4');
 check(resizeField(next,'1',10)===next,'Neighbor minimum blocks cascading into third field');
 next=resizeField(next,'1',3);
 check(JSON.stringify(next.layout.rows[0].spans)===JSON.stringify({1:3,2:5,3:4}),'Shrinking grows immediate neighbor toward the left');
 check(resizeField(next,'1',1)===next,'Own minimum is three');
 check(!initial.layout.rows[0].spans,'Resize retains immutable legacy source');
 next=resizeField(initial,'2',5);
 check(JSON.stringify(next.layout.rows[0].spans)===JSON.stringify({1:4,2:5,3:3}),'Second edge affects only second/third pair');
 next=resizeField(initial,'3',3);
 check(Object.values(next.layout.rows[0].spans).reduce((a,b)=>a+b,0)===11,'Last field shrink leaves unused space');
 const single={fields:{1:{type:'text'}},layout:{rows:[{id:'single',fields:['1']} ]}};
 next=resizeField(single,'1',5);
 check(next.layout.rows[0].spans[1]===5,'Single partial field retains spare columns');
 check(resizeBounds(next,'1').maximum===12,'Last field may expand across spare space');
 let inserted=placeGrid(next,{type:'text'},{kind:'beside',field:'1',side:'right'},types,id);
 check(inserted.document.layout.rows[0].spans[1]===5&&inserted.document.layout.rows[0].spans[inserted.key]===3,'Insertion consumes spare space before shrinking fields');
 inserted=placeGrid(single,{type:'text'},{kind:'beside',field:'1',side:'right'},types,id);
 check(inserted.document.layout.rows[0].spans[1]===9,'Insertion shrinks only as much as needed');
 const reordered=placeGrid(resizeField(initial,'1',5),{field:'1'},{kind:'beside',field:'3',side:'right'},types,id);
 check(reordered.document.layout.rows[0].spans[1]===5&&reordered.document.layout.rows[0].fields.at(-1)==='1','Same-row movement keeps widths with identities');
 const split=placeGrid(reordered.document,{field:'1'},{kind:'row',before:null},types,id);
 check(split.document.layout.rows.at(-1).spans[1]===5,'Moving into a new row retains partial width');
 const removed=removeGridField(resizeField(initial,'1',5),'2');
 check(removed.layout.rows[0].spans[1]===5&&removed.layout.rows[0].spans[3]===4&&!removed.layout.rows[0].spans[2],'Deletion retains remaining widths and clears removed reference');
 check(resizeField(initial,'1',4.5)===initial,'Programmatic resize rejects fractional columns');
 check(resizeField(initial,'absent',6)===initial,'Unknown field resize is inert');
	writeTestResult(
		'artifacts/grid/model.json',
		JSON.stringify( { passed: checks.length, checks }, null, 2 )
	);
	console.log( JSON.stringify( { passed: checks.length } ) );
})().catch(e=>{console.error(e);process.exitCode=1});
