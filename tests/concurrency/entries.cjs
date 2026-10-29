const fs=require('node:fs');
const path=require('node:path');
const {spawn}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const checks=[];
const assert=(v,s)=>{if(!v)throw new Error(s);checks.push(s)};
const run=(mode,extra={})=>new Promise((resolve,reject)=>{
 const child=spawn('bash',['tools/wp-local','--skip-plugins','--skip-themes','--user=1','eval','require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/entries-fixtures.php";'],{cwd:root,env:{...process.env,LFORMS_QA_MODE:mode,...extra}});
 let out='',err='';child.stdout.on('data',x=>out+=x);child.stderr.on('data',x=>err+=x);
 child.on('error',reject);child.on('exit',code=>code?reject(new Error(err||out)):resolve(JSON.parse(out)));
});
(async()=>{
 const same=await Promise.all(Array.from({length:8},(_,i)=>run('worker',{LFORMS_QA_WORKER:String(i)})));
 assert(same.every(x=>x.id)&&new Set(same.map(x=>x.id)).size===1,'Eight concurrent identical attempts return one entry ID');
 const different=await Promise.all(Array.from({length:8},(_,i)=>run('worker',{LFORMS_QA_WORKER:String(i),LFORMS_QA_CONFLICT:'1'})));
 assert(different.filter(x=>x.id).length===1&&different.filter(x=>x.error==='logical_forms_request_conflict').length===7,'Concurrent different payloads under one key have one winner and seven conflicts');
 const ready=path.join(root,'.cache/entries-race-ready');if(fs.existsSync(ready))fs.unlinkSync(ready);
 const cleanup=run('race_cleanup');
 const start=Date.now();while(!fs.existsSync(ready)){if(Date.now()-start>10000)throw new Error('Race fixture did not lock');await new Promise(r=>setTimeout(r,30))}
 const creation=run('race_create');
 const results=await Promise.all([cleanup,creation]);
 assert(results[0].saved&&results[1].error==='logical_forms_form_conflict','An entry racing confirmed field cleanup cannot save against the removed field');
 fs.mkdirSync(path.join(root,'artifacts/entries'),{recursive:true});
 fs.writeFileSync(path.join(root,'artifacts/entries/concurrency.json'),JSON.stringify({checks,same,different,race:results},null,2));
 console.log('Entry concurrency: '+checks.length+' checks passed.');
})().catch(e=>{console.error(e);process.exitCode=1});
