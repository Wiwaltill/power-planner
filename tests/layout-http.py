"""Disposable public-root HTTP checks; optional MariaDB installation exercises real pages."""
from pathlib import Path
from http.cookies import SimpleCookie
import http.client,json,os,re,shutil,socket,subprocess,tempfile,time,urllib.parse
ROOT=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='power-layout-') as name:
 root=Path(name)
 for folder in ['app','public','database']:shutil.copytree(ROOT/folder,root/folder)
 for file in ['.htaccess','portal-version.json']:shutil.copyfile(ROOT/file,root/file)
 (root/'config').mkdir();shutil.copyfile(ROOT/'config/config.example.php',root/'config/config.example.php')
 (root/'uploads').mkdir();(root/'uploads/keep.txt').write_text('private fixture upload')
 (root/'router.php').write_text('''<?php
 $_SERVER['HTTPS']='on';$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
 if(str_contains($path,'..')||str_contains($path,'\\\\')){http_response_code(404);exit;}
 $file=__DIR__.'/public'.($path==='/'?'/index.php':$path);
 if(is_file($file)&&pathinfo($file,PATHINFO_EXTENSION)!=='php')return false;
 if(!is_file($file))$file.='.php';
 if(!is_file($file)){http_response_code(404);exit;}
 $_SERVER['SCRIPT_NAME']=substr($file,strlen(__DIR__.'/public'));require $file;
 ''')
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 cookies={}
 def request(path,form=None):
  conn=http.client.HTTPConnection('127.0.0.1',port,timeout=20)
  headers={'Cookie':'; '.join(f'{k}={v}' for k,v in cookies.items())}
  if form is not None:headers['Content-Type']='application/x-www-form-urlencoded'
  conn.request('POST' if form is not None else 'GET',path,urllib.parse.urlencode(form) if form is not None else None,headers)
  response=conn.getresponse();data=response.read()
  for key,value in response.getheaders():
   if key.lower()=='set-cookie':
    jar=SimpleCookie();jar.load(value)
    for key,morsel in jar.items():cookies[key]=morsel.value
  result=response.status,data.decode('utf8',errors='replace'),dict(response.getheaders());conn.close();return result
 def csrf(body):return re.search(r'name="csrf_token" value="([a-f0-9]+)"',body)[1]
 with (root/'server.log').open('w') as log:
  server=subprocess.Popen([os.environ.get('PHP','php'),'-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'router.php')],stdout=log,stderr=log)
  try:
   for _ in range(100):
    try:request('/install');break
    except OSError:time.sleep(.1)
   status,body,_=request('/install');assert status==200 and 'Stromplaner installieren' in body
   for path in ['/app/auth.php','/config/config.example.php','/database/install.sql','/uploads/keep.txt','/tests/local-login.php','/../config/config.example.php']:
    assert request(path)[0]==404,path
   assert request('/assets/stromplaner.svg')[0]==200
   assert json.loads(request('/portal-setup')[1])['application']=='power-planner'
   assert request('/projects')[0]==302
   if os.environ.get('POWER_TEST_MYSQL'):
    form={'csrf_token':csrf(body),'db_host':'127.0.0.1','db_name':'planner_fixture','db_user':'root','db_pass':os.environ['POWER_TEST_MYSQL_PASSWORD'],'app_name':'Stromplaner','admin_name':'Fixture','admin_email':'fixture@example.org','admin_password':'synthetic-test-password'}
    status,body,_=request('/install',form);assert status==200 and 'Installation abgeschlossen' in body,body[-1500:]
    assert (root/'config/config.php').is_file() and (root/'config/installed.lock').is_file()
    status,body,_=request('/login');assert status==200
    assert request('/login',{'csrf_token':csrf(body),'email':'fixture@example.org','password':'synthetic-test-password'})[0]==302
    for path in ['/projects','/devices','/users','/profile','/settings','/system-check','/updater']:
     status,body,_=request(path);assert status==200 and 'Fatal error' not in body,(path,status,body[-1000:])
    assert request('/api/devices')[0]==200
    status,body,_=request('/profile');assert request('/logout',{'csrf_token':csrf(body)})[0]==302
    assert request('/projects')[0]==302
   assert (root/'uploads/keep.txt').read_text()=='private fixture upload'
   print('PASS public-root installer, assets, discovery, private paths and runtime-data preservation'+(' with real MariaDB login, pages, API and logout' if os.environ.get('POWER_TEST_MYSQL') else ' (MariaDB flow runs in CI)'))
  finally:server.terminate();server.wait(timeout=10)
