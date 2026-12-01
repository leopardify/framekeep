<?php
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const RAPIDAPI_KEY = 'SET_RAPIDAPI_KEY'; // Paste your RapidAPI application key here or set RAPIDAPI_KEY in the environment.
const MEDIA_API = 'instagram-tiktok-youtube-downloader.p.rapidapi.com';
const PROFILE_API = 'instagram-profile-scraper-api2.p.rapidapi.com';
const USER_AGENT = 'Framekeep/1.0';
const LOOKUPS_PER_MINUTE = 15;
const MAX_BYTES = 67108864;
const CDN = ['cdninstagram.com','fbcdn.net','tiktokcdn.com','tiktokcdn-us.com','tiktokcdn-eu.com','tiktokv.com','twimg.com','pinimg.com'];
const SOCIAL = ['instagram.com','www.instagram.com','facebook.com','www.facebook.com','m.facebook.com','fb.watch','tiktok.com','www.tiktok.com','vm.tiktok.com','vt.tiktok.com','x.com','www.x.com','twitter.com','www.twitter.com','pinterest.com','www.pinterest.com','pin.it'];
const MODES = ['video','photo','reel','story','profile'];
function start_session(): void {
    session_name('FRAMEKEEP');
    session_start(['use_strict_mode'=>1,'cookie_httponly'=>true,'cookie_samesite'=>'Lax',
        'cookie_secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/']);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
}
function url_host($url): string {
    if (!is_string($url) || strlen($url)>8192 || strpbrk($url,"\\\r\n\t ")!==false || !filter_var($url,FILTER_VALIDATE_URL)) return '';
    $p=parse_url($url);
    if (!$p || ($p['scheme']??'')!=='https' || isset($p['user']) || isset($p['pass']) || isset($p['fragment']) || ($p['port']??443)!==443) return '';
    return strtolower($p['host']??'');
}
function cdn_ok($url): bool {
    $host=url_host($url);
    foreach(CDN as $domain) if ($host===$domain || substr($host,-strlen($domain)-1)==='.'.$domain) return true;
    return false;
}
function api_key(): string { return trim(getenv('RAPIDAPI_KEY') ?: RAPIDAPI_KEY); }
function fail_request(string $code, int $status): void {
    throw new RuntimeException($code,$status);
}
// Shard the sliding window into a fixed number of locked files. Expire inactive IPs on each access.
function limit_ip(string $bucket, int $max): void {
    $dir=sys_get_temp_dir().'/fk-'.substr(hash('sha256',__DIR__.api_key()),0,24);
    if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) fail_request('setup',503);
    $key=hash('sha256',($_SERVER['REMOTE_ADDR']??'unknown').$bucket);
    $f=@fopen($dir.'/'.substr($key,0,2),'c+');
    if (!$f) fail_request('setup',503);
    try {
        if (!flock($f,LOCK_EX)) fail_request('setup',503);
        $raw=stream_get_contents($f);
        $rows=$raw==='' ? [] : json_decode($raw,true);
        if (!is_array($rows)) fail_request('setup',503);
        $now=time();
        foreach($rows as $id=>$times) {
            $rows[$id]=array_values(array_filter($times,static function($v) use($now){return $v>$now-60;}));
            if (!$rows[$id]) unset($rows[$id]);
        }
        if (count($rows[$key]??[]) >= $max) {header('Retry-After: 60'); fail_request('limit',429);}
        $rows[$key][]=$now;
        $json=json_encode($rows);
        rewind($f);
        if (!ftruncate($f,0) || fwrite($f,$json)!==strlen($json) || !fflush($f)) fail_request('setup',503);
    } finally {fclose($f);}
}

function translations():array {
    $pairs=[
        'title'=>['ดาวน์โหลดสื่อจากโซเชียล','Social media downloader'],
        'intro'=>['บันทึกรูป วิดีโอ และสตอรี่จากลิงก์สาธารณะ เลือกไฟล์ที่ต้องการได้ในที่เดียว','Save photos, videos and stories from public social links. Choose the files you want to keep.'],
        'video'=>['วิดีโอ','Video'],'photo'=>['รูป / อัลบั้ม','Photo / Carousel'],'reel'=>['Reels / คลิปสั้น','Reels / Shorts'],
        'story'=>['สตอรี่ / ไฮไลต์','Story / Highlight'],'profile'=>['รูปโปรไฟล์ HD','Profile picture HD'],
        'vHint'=>['ลิงก์โพสต์หรือวิดีโอสาธารณะ','Public post or video link'],'sHint'=>['ลิงก์ Instagram Story หรือ Highlight','Instagram story or highlight link'],
        'pHint'=>['ลิงก์โปรไฟล์ Instagram สาธารณะ','Public Instagram profile link'],
        'paste'=>['วางลิงก์','Paste'],'clear'=>['ล้าง','Clear'],'find'=>['ค้นหาไฟล์','Find media'],'busy'=>['กำลังค้นหาไฟล์…','Finding media…'],
        'how'=>['วิธีใช้งาน','How it works'],'faq'=>['คำถามที่พบบ่อย','Frequently asked questions'],
        'step1'=>['คัดลอกลิงก์','Copy the link'],'desc1'=>['เปิดโพสต์สาธารณะ แล้วเลือกแชร์และคัดลอกลิงก์','Open a public post and choose Share, then Copy link.'],
        'step2'=>['เลือกประเภทและวางลิงก์','Choose a tool and paste'],'desc2'=>['เลือกแท็บให้ตรงกับสื่อ วางลิงก์ แล้วกดค้นหาไฟล์','Select a media type, paste the link and choose Find media.'],
        'step3'=>['เลือกไฟล์ที่จะบันทึก','Save your file'],'desc3'=>['ดูภาพตัวอย่างและกดดาวน์โหลด อัลบั้มเลือกบันทึกได้ทีละรายการ','Check the preview and choose a download. Save album items individually.'],
        'q1'=>['ใช้กับแพลตฟอร์มใดได้บ้าง?','Which platforms can I use?'],'a1'=>['ใช้ลิงก์โพสต์ Instagram, TikTok, Facebook, X และ Pinterest ได้ ส่วนสตอรี่ ไฮไลต์ และรูปโปรไฟล์ใช้ลิงก์ Instagram','Use Instagram, TikTok, Facebook, X and Pinterest posts. Stories, highlights and profile pictures use Instagram links.'],
        'q2'=>['ทำไมบางลิงก์จึงโหลดไม่ได้?','Why might a link be unavailable?'],'a2'=>['บัญชีส่วนตัว โพสต์ที่ลบ และสตอรี่ที่หมดอายุอาจดึงไม่ได้ หากลิงก์ดาวน์โหลดหมดอายุ ให้ค้นหาโพสต์อีกครั้ง','Private accounts, deleted posts and expired stories may be unavailable. Search again to renew an expired download link.'],
        'q3'=>['เลือกความละเอียดได้ไหม?','Can I choose a resolution?'],'a3'=>['ปุ่มดาวน์โหลดจะแสดงคุณภาพที่ต้นทางส่งมา หากมีไฟล์เดียวจะมีตัวเลือกเดียว','Each item shows the qualities supplied by the source. Some items have a single version.'],
        'results'=>['ไฟล์ที่พบ','Available media'],'save'=>['ดาวน์โหลด','Download'],'copy'=>['คัดลอกลิงก์โพสต์','Copy post link'],'copied'=>['คัดลอกแล้ว','Link copied'],
        'clip'=>['เบราว์เซอร์เข้าถึงคลิปบอร์ดไม่ได้ กรุณาใช้คำสั่งคัดลอกหรือวางบนเครื่อง','Clipboard access is unavailable. Use your device’s copy or paste command.'],
        'invalid'=>['กรุณาใส่ลิงก์ HTTPS จากแพลตฟอร์มที่รองรับ','Enter an HTTPS link from a supported platform.'],
        'storyUrl'=>['ใช้ลิงก์ Instagram ที่มี /stories/ชื่อผู้ใช้/เลขสตอรี่/ หรือ /stories/highlights/เลขไฮไลต์/','Use an Instagram /stories/username/story-id/ or /stories/highlights/highlight-id/ link.'],
        'profileUrl'=>['กรุณาใส่ลิงก์โปรไฟล์ เช่น https://www.instagram.com/nasa/','Enter a profile link such as https://www.instagram.com/nasa/.'],
        'limit'=>['ใช้งานถี่เกินไป กรุณารอ 1 นาที','Too many requests. Try again in one minute.'],'quota'=>['โควตาหรืออัตราการเรียกผู้ให้บริการถึงขีดจำกัดแล้ว','The provider’s quota or request limit has been reached.'],
        'unavailable'=>['เข้าถึงสื่อไม่ได้ โพสต์อาจเป็นส่วนตัว ถูกลบ หรือหมดอายุแล้ว','Media is unavailable. The post may be private, deleted or expired.'],
        'empty'=>['ไม่พบไฟล์ประเภทนี้ในผลลัพธ์ ลองเลือกแท็บที่ตรงกับโพสต์','No matching files found. Choose the tab that matches the post.'],
        'cdn'=>['ที่อยู่ไฟล์สื่อไม่อยู่ในรายชื่อ CDN ที่อนุญาต','The media address is outside the approved CDN list.'],
        'partial'=>['บางไฟล์ใช้ CDN ที่ยังไม่รองรับ จึงแสดงเฉพาะไฟล์ที่ดาวน์โหลดได้','Some files use an unsupported CDN. Only approved links are shown.'],
        'csrf'=>['เซสชันหมดอายุ กรุณารีเฟรชหน้า','Session expired. Refresh this page.'],'expired'=>['ลิงก์ดาวน์โหลดหมดอายุ กรุณาค้นหาอีกครั้ง','Download link expired. Search again.'],
        'setup'=>['กรุณาให้ผู้ดูแลตรวจ API Key, PHP extensions และสิทธิ์เขียนโฟลเดอร์ชั่วคราว','Ask the administrator to check the API key, PHP extensions and temporary storage.'],
        'access'=>['ผู้ให้บริการปฏิเสธคีย์ กรุณาตรวจคีย์และการสมัคร API ของแท็บนี้','Provider access denied. Check the key and subscription for this tool.'],
        'upstream'=>['เชื่อมต่อบริการหรือไฟล์ต้นทางไม่ได้ กรุณาลองอีกครั้ง','Could not reach the provider or media file. Please try again.'],
        'size'=>['ไฟล์ใหญ่เกินขนาดที่เว็บกำหนด','File exceeds the site download limit.'],'format'=>['ชนิดไฟล์ที่ได้รับไม่ตรงกับสื่อที่รองรับ','The file content does not match a supported media format.'],
        'working'=>['กำลังเตรียมไฟล์…','Preparing file…'],'item'=>['รายการ','Item'],'ready'=>['ส่งไฟล์ให้เบราว์เซอร์แล้ว','File sent to your browser.'],
        'formats'=>['ประเภทสื่อ','Media type'],'original'=>['ต้นฉบับ','Original'],'platforms'=>['แพลตฟอร์มที่รองรับ','Supported platforms']
    ];
    $out=['en'=>[],'th'=>[]];
    foreach($pairs as $key=>$pair){$out['th'][$key]=$pair[0];$out['en'][$key]=$pair[1];}
    return $out;
}
