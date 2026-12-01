"""Isolated fixtures, private storage, database and mock gateway. Never sends WhatsApp."""
from pathlib import Path
import os
import subprocess
from PIL import Image, ImageDraw

root = Path(__file__).resolve().parents[1]
qa = root / '.codex-backups/whatsapp-media-20261009'
fixtures = qa / 'fixtures'
fixtures.mkdir(parents=True, exist_ok=True)
image = Image.new('RGB', (1600, 1200), '#e9e5de')
draw = ImageDraw.Draw(image)
draw.rounded_rectangle((260, 220, 1320, 960), radius=40, fill='#afc5c1')
for y in range(250, 930, 12): draw.line((280, y, 1300, y), fill='#bcd1cc', width=3)
image.save(fixtures/'photo.jpg', quality=98)
avatar = Image.new('RGB', (800,800), '#24594a')
draw = ImageDraw.Draw(avatar)
draw.ellipse((220,200,580,560), fill='#edf2e9')
draw.ellipse((295,275,505,485), fill='#24594a')
avatar.save(fixtures/'avatar.jpg',quality=98)
ffmpeg = root/'backend-whatsapp/node_modules/ffmpeg-static/ffmpeg.exe'
for filename, args in [
    ('voice.ogg', ['-f','lavfi','-i','sine=frequency=440:duration=2','-c:a','libopus']),
    ('video.mp4', ['-f','lavfi','-i','color=c=0xacc5bf:s=1280x720:d=2','-c:v','libx264','-pix_fmt','yuv420p']),
]: subprocess.run([str(ffmpeg),'-y','-loglevel','error',*args,str(fixtures/filename)],check=True)
(fixtures/'nota.pdf').write_bytes(b'%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\n%%EOF\n')
storage = qa/'storage'
for folder in ['framework/views','framework/cache/data','framework/sessions','app/private','logs']:
    (storage/folder).mkdir(parents=True,exist_ok=True)
database = root/'.codex-backups/whatsapp-inbox-20261007/qa-media.sqlite'
database.touch(exist_ok=True)
env=dict(os.environ,APP_ENV='local',APP_DEBUG='true',APP_URL='http://127.0.0.1:8015',DB_CONNECTION='sqlite',DB_DATABASE=database.as_posix(),
    APP_ROUTES_CACHE=(storage/'framework/cache/qa-routes.php').as_posix(),
    APP_CONFIG_CACHE=(storage/'framework/cache/qa-config.php').as_posix(),
    DB_URL='',CACHE_STORE='file',SESSION_DRIVER='file',LARAVEL_STORAGE_PATH=storage.as_posix(),LAUNDRYAKU_BRIDGE_TOKEN='qa-local-token',
    LAUNDRYAKU_WHATSAPP_OUTBOUND_URL='http://127.0.0.1:3015/send-message',LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN='qa-local-token',
    LAUNDRYAKU_WHATSAPP_INBOX_ENABLED='true',LAUNDRYAKU_WHATSAPP_AUTOSTART='false')
backend=root/'backend-laravel'
for command in [['php','artisan','migrate','--force'], ['php',str(root/'scripts/whatsapp_media_qa_seed.php')]]:
    subprocess.run(command,cwd=backend,env=env,check=True)
router=backend/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
pids={}
for name,command,cwd in [
    ('panel',['php','-d','upload_max_filesize=64M','-d','post_max_size=72M','-S','127.0.0.1:8015',str(router)],backend/'public'),
    ('gateway',['node',str(root/'scripts/whatsapp_media_mock_gateway.cjs')],root),
]:
    with (qa/(name+'.log')).open('w') as log:
        process=subprocess.Popen(command,cwd=cwd,env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
        pids[name]=process.pid
import json
(qa/'processes.json').write_text(json.dumps(pids))
print('Media QA started: '+json.dumps(pids))
