const fs = require('node:fs');
const path = require('node:path');
const {execFile} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(fs.readFileSync(path.join(root,'.cache/submission-fixtures.json')));
const run = answer => new Promise((resolve,reject) => {
 execFile('bash',['tools/wp-local','--skip-plugins','--skip-themes','--user=1','eval','require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require WP_PLUGIN_DIR . "/logical-forms/tests/integration/submission-fixtures.php";'],{
  cwd:root,env:{...process.env,LFORMS_SUBMISSION_QA_MODE:'worker',LFORMS_QA_ANSWER:answer},timeout:30000
 },(error,out,stderr)=>{if(error)return reject(new Error(stderr||error.message));try{resolve(JSON.parse(out.trim()))}catch(e){reject(e)}});
});
(async()=>{
 const results=await Promise.all(Array.from({length:8},()=>run('Concurrent')));
 const checks=[];const assert=(v,s)=>{if(!v)throw new Error(s);checks.push(s)};
 assert(results.every(r=>r.accepted),'Eight simultaneous identical attempts return acceptance');
 assert(results.filter(r=>r.events.includes('created')).length===1,'Concurrent acceptance creates one entry event');
 assert(results.filter(r=>r.events.includes('accepted')).length===1,'Concurrent acceptance publishes one submission event');
 const conflict=await run('Changed payload');
 assert(conflict.error==='logical_forms_request_conflict','A changed payload under the accepted identity conflicts');
 fs.writeFileSync(path.join(root,'artifacts/submissions/concurrency.json'),JSON.stringify({passed:checks.length,checks},null,2));
 console.log(JSON.stringify({passed:checks.length}));
})().catch(e=>{console.error(e.message);process.exitCode=1});
