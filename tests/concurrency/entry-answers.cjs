const fs=require('node:fs');
const path=require('node:path');
const {spawn}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const checks=[];
const assert=(v,s)=>{if(!v)throw new Error(s);checks.push(s)};
const run=(mode,purpose,extra={})=>new Promise((resolve,reject)=>{
 const child=spawn('bash',['tools/wp-local','--skip-plugins','--skip-themes','--user=1','eval','require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; try {require WP_PLUGIN_DIR . "/logical-forms/tests/integration/entry-answer-fixtures.php";} catch(Throwable $e) {WP_CLI::error($e->getMessage());}'],{cwd:root,env:{...process.env,LFORMS_ANSWER_QA_MODE:mode,LFORMS_ANSWER_QA_PURPOSE:purpose,...extra}});
 let out='',err='';child.stdout.on('data',x=>out+=x);child.stderr.on('data',x=>err+=x);
 child.on('error',reject);child.on('exit',code=>code?reject(new Error(err||out)):resolve(JSON.parse(out)));
});
const signal=(kind,purpose)=>path.join(root,'.cache/answer-'+kind+'-'+purpose);
const release=purpose=>fs.writeFileSync(signal('release',purpose),'go');
const ready=async purpose=>{const end=Date.now()+12000;while(!fs.existsSync(signal('ready',purpose))){if(Date.now()>end)throw new Error('No concurrency signal: '+purpose);await new Promise(r=>setTimeout(r,25))}};
(async()=>{
 const results=await Promise.all([run('edit','contended',{LFORMS_ANSWER_QA_WORKER:'0'}),run('edit','contended',{LFORMS_ANSWER_QA_WORKER:'1'})]);
 assert(results.filter(x=>x.result).length===1&&results.filter(x=>x.error==='logical_forms_entry_conflict').length===1,'Concurrent editors holding one entry version produce one winner and one conflict');
 const state=await run('inspect','contended');
 const winner=results.find(x=>x.result).result;
 assert(state.entry.version===2&&JSON.stringify(state.entry.field_values)===JSON.stringify(winner.field_values),'The final entry contains exactly the winning patch');
 assert(state.index.every(r=>r.value_text===state.entry.field_values[r.field_id]),'The winning entry and index values agree');
 const races=[];
 for(const [purpose,operation,expected] of [['form_race','change_form','logical_forms_form_conflict'],['deletion_race','delete_field','logical_forms_form_conflict'],['erasure_race','erase_entry','logical_forms_entry_not_found']]){
  const editor=run('paused_edit',purpose);await ready(purpose);
  try{const other=await run(operation,purpose);assert(other.result,'Competing operation commits: '+purpose)}finally{release(purpose)}
  const result=await editor;assert(result.error===expected,'The paused value edit fails safely after '+purpose);
  races.push({purpose,result,state:await run('inspect',purpose)});
 }
 assert(races[0].state.entry.field_values[2]==='original@example.test'&&races[0].state.entry.version===1,'Changed form validation cannot silently apply an old prepared value');
 assert(!Object.hasOwn(races[1].state.entry.field_values,2)&&!races[1].state.index.some(r=>Number(r.field_id)===2),'Field cleanup wins without erased values being resurrected');
 assert(races[2].state.entry===null&&races[2].state.index.length===0,'A permanently erased entry stays erased after the old editor resumes');
 const editor=run('locked_edit','edit_first');await ready('edit_first');
 const cleanup=run('delete_field','edit_first');
 await new Promise(r=>setTimeout(r,700));release('edit_first');
 const first=await editor,second=await cleanup;
 assert(first.result&&second.result,'An already locked value edit and following field deletion both commit in order');
 const final=await run('inspect','edit_first');
 assert(final.entry.version===3&&!Object.hasOwn(final.entry.field_values,2)&&!final.index.some(r=>Number(r.field_id)===2),'Field cleanup includes the just-edited value and retains a consistent entry version');
 const out=path.join(root,'artifacts/entry-answers');fs.mkdirSync(out,{recursive:true});
 fs.writeFileSync(path.join(out,'concurrency.json'),JSON.stringify({checks,contended:results,races,editFirst:{edit:first,cleanup:second,final}},null,2));
 console.log('Answer concurrency: '+checks.length+' checks passed.');
})().catch(e=>{console.error(e);process.exitCode=1});
