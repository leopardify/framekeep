<?php
declare(strict_types=1);
require __DIR__.'/config.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
function provider(string $host,string $path,array $query): array {
    if (!api_key() || !function_exists('curl_init')) fail_request('setup',503);
    $body='';
    $c=curl_init('https://'.$host.$path.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986));
    curl_setopt_array($c,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>$host===PROFILE_API?180:40,CURLOPT_USERAGENT=>USER_AGENT,
        CURLOPT_HTTPHEADER=>['Accept: application/json','X-RapidAPI-Key: '.api_key(),'X-RapidAPI-Host: '.$host],
        CURLOPT_WRITEFUNCTION=>static function($c,$part) use(&$body){
            if(strlen($body)+strlen($part)>2097152) return 0;
            $body.=$part; return strlen($part);
        }]);
    $ok=curl_exec($c); $status=curl_getinfo($c,CURLINFO_HTTP_CODE); unset($c);
    if (!$ok) fail_request('upstream',502);
    if ($status===429) fail_request('quota',429);
    if ($status===401 || $status===403) fail_request('access',503);
    if ($status>=500 || $status<200 || ($status>=300 && $status<400)) fail_request('upstream',502);
    $data=json_decode($body,true,512,JSON_BIGINT_AS_STRING);
    if ($status>=400 || !is_array($data) || ($data['ok']??true)===false) fail_request('unavailable',422);
    return $data;
}
function short_text($v): string { return is_string($v) ? substr($v,0,600) : ''; }
function prepare_media(array $data,string $mode):array {
    $groups=[]; $tickets=[]; $blocked=false;
    $rows=!empty($data['items']) && is_array($data['items']) ? $data['items'] : [$data];
    foreach(array_slice($rows,0,100) as $row) {
        if (!is_array($row)) continue;
        $kind=$row['type']??'';
        if(in_array($kind,['photo','picture'],true)) $kind='image';
        if(!in_array($kind,['video','image'],true) || (in_array($mode,['video','reel'],true) && $kind!=='video')) continue;
        if ($mode==='photo' && $kind==='video' && ($data['type']??'')!=='album') continue;
        $thumb=$row['thumbnail']??($row['thumbnail_url']??($kind==='image'?($row['download_url']??''):($data['thumbnail_url']??$data['thumbnail']??'')));
        $choices=[]; $seen=[];
        $formats=is_array($row['formats']??null)?$row['formats']:[];
        $quality=short_text($row['quality']??'');
        if (!$quality && !empty($row['width']) && !empty($row['height'])) $quality=(int)$row['width'].' × '.(int)$row['height'];
        foreach(['hd_url'=>'HD','sd_url'=>'SD','download_url'=>$quality] as $field=>$quality)
            if(!empty($row[$field])) $formats[]=['url'=>$row[$field],'quality'=>$quality];
        foreach(array_slice($formats,0,12) as $fmt) {
            if(!is_array($fmt)) continue;
            $url=$fmt['url']??$fmt['download_url']??'';
            if (!cdn_ok($url)) {if($url) $blocked=true; continue;}
            if(isset($seen[$url])) continue;
            $seen[$url]=true;
            $id=bin2hex(random_bytes(16));
            $tickets[$id]=['url'=>$url,'kind'=>$kind,'expires'=>time()+600];
            $choices[]=['id'=>$id,'quality'=>short_text($fmt['quality']??''),'ext'=>strtoupper(preg_replace('/[^a-z0-9]/i','',substr(pathinfo(parse_url($url,PHP_URL_PATH)?:'',PATHINFO_EXTENSION),0,5)))];
        }
        if($choices) $groups[]=['kind'=>$kind,'thumb'=>cdn_ok($thumb)?$thumb:'','choices'=>$choices];
    }
    if(!$groups) fail_request($blocked?'cdn':'empty',422);
    start_session();
    $old=array_filter($_SESSION['files']??[],static function($v){return $v['expires']>=time();});
    $_SESSION['files']=array_slice($old+$tickets,-1500,null,true);
    session_write_close();
    return ['author'=>short_text($data['author']['username']??$data['username']??$data['author']??''),'caption'=>short_text($data['caption']??$data['title']??''),'items'=>$groups,'partial'=>$blocked];
}
try {
    if ($_SERVER['REQUEST_METHOD']!=='POST') {header('Allow: POST'); fail_request('method',405);}
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??'')) fail_request('csrf',403);
    session_write_close();
    $url=$_POST['url']??null; $mode=$_POST['mode']??null; $host=url_host($url);
    if (!in_array($host,SOCIAL,true) || !in_array($mode,MODES,true) || strlen($url)>2048) fail_request('invalid',422);
    $path=parse_url($url,PHP_URL_PATH)?:'';
    $ig=in_array($host,['www.instagram.com','instagram.com'],true);
    if ($mode==='profile' && (!$ig || !preg_match('~^/([a-zA-Z0-9._]{1,30})/?$~D',$path,$user))) fail_request('profileUrl',422);
    if ($mode==='story' && (!$ig || !preg_match('~^/stories/(?:highlights/[0-9]+|[a-zA-Z0-9._]{1,30}/[0-9]+)/?$~D',$path))) fail_request('storyUrl',422);
    limit_ip('lookup',LOOKUPS_PER_MINUTE);
    if ($mode==='profile') {
        $result=provider(PROFILE_API,'/v1/instagram-profile',['username'=>$user[1]]);
        $p=$result['items'][0]??[];
        if (($p['status']??'')!=='ok' || !empty($p['isPrivate'])) fail_request('unavailable',422);
        $hd=$p['profilePicUrlHD']??'';
        $result=['type'=>'image','username'=>$p['username']??'','caption'=>$p['fullName']??'','download_url'=>$hd?:($p['profilePicUrl']??''),'quality'=>$hd?'HD':''];
    } else $result=provider(MEDIA_API,'/fetch',['url'=>$url]);
    echo json_encode(prepare_media($result,$mode),JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) {
    $known=$e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<=599;
    http_response_code($known?$e->getCode():500);
    echo json_encode(['error'=>$known?$e->getMessage():'upstream']);
}
