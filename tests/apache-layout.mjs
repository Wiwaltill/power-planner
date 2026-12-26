// Validate the shipped Apache configuration with real PHP and both URL layouts.
import {mkdtemp,mkdir,copyFile,writeFile,chmod,rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';import {join} from 'node:path';import {execFile} from 'node:child_process';import {promisify} from 'node:util';import assert from 'node:assert/strict';
const exec=promisify(execFile),root=await mkdtemp(join(tmpdir(),'power-apache-layout-'));let container;
try{
 await chmod(root,0o755);await mkdir(join(root,'config'));await writeFile(join(root,'config/config.php'),'PRIVATE-FIXTURE');
 await copyFile(new URL('../.htaccess',import.meta.url),join(root,'.htaccess'));
 for(const prefix of ['public','public/planner']){
  const dir=join(root,prefix);await mkdir(join(dir,'api'),{recursive:true});await copyFile(new URL('../public/.htaccess',import.meta.url),join(dir,'.htaccess'));
  const script="<?php header('Content-Type: application/json');echo json_encode(['script'=>$_SERVER['SCRIPT_NAME'],'query'=>$_GET,'post'=>$_POST]);";
  for(const name of ['index.php','portal-login.php','projects.php','api/plan-state.php'])await writeFile(join(dir,name),script);
 }
 const command='a2enmod rewrite >/dev/null; sed -i "s/AllowOverride None/AllowOverride All/g" /etc/apache2/apache2.conf; sed -i "s|/var/www/html|/var/www/project/public|g" /etc/apache2/sites-available/000-default.conf; printf "Alias /private-root /var/www/project\\n" > /etc/apache2/conf-enabled/layout.conf; exec apache2-foreground';
 container=(await exec('docker',['run','--rm','-d','-p','127.0.0.1::80','-v',root+':/var/www/project:ro','php:8.2-apache','sh','-ec',command])).stdout.trim();
 const base='http://'+(await exec('docker',['port',container,'80/tcp'])).stdout.trim();
 let ready=false;for(let i=0;i<100;i++){try{if((await fetch(base+'/')).ok){ready=true;break}}catch{}await new Promise(r=>setTimeout(r,200))}assert(ready,'Apache did not start');
 for(const prefix of ['', '/planner']){
  for(const name of ['/','/projects','/api/plan-state'])assert.equal((await fetch(base+prefix+name,{redirect:'manual'})).status,200);
  for(const suffix of ['', '/']){
   const response=await fetch(base+prefix+'/portal-login'+suffix+'?code=fixture&state=state',{redirect:'manual'});assert.equal(response.status,200);assert.deepEqual((await response.json()).query,{code:'fixture',state:'state'});assert.equal(response.headers.get('location'),null);
  }
  const response=await fetch(base+prefix+'/portal-login',{method:'POST',body:new URLSearchParams({SAMLResponse:'synthetic-response',RelayState:'fixture-state'}),redirect:'manual'});
  assert.equal(response.status,200);assert.deepEqual((await response.json()).post,{SAMLResponse:'synthetic-response',RelayState:'fixture-state'});
 }
 assert.equal((await fetch(base+'/private-root/config/config.php',{redirect:'manual'})).status,403);
 for(const route of ['/config/config.php','/app/auth.php','/database/install.sql'])assert([403,404].includes((await fetch(base+route)).status));
 console.log('PASS actual Apache public root, private parent guard, unchanged root/subpath/API URLs and SAML POST without redirect');
}finally{if(container)await exec('docker',['rm','--force',container]).catch(()=>{});await rm(root,{recursive:true,force:true})}
