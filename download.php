<?php
declare(strict_types=1);
require __DIR__.'/config.php';
start_session();
$id=$_GET['id']??'';
$file=is_string($id) ? ($_SESSION['files'][$id]??null) : null;
session_write_close();
try {
    if($_SERVER['REQUEST_METHOD']!=='GET') {header('Allow: GET'); fail_request('method',405);}
    if(!$file || $file['expires']<time()) fail_request('expired',410);
    if(!cdn_ok($file['url'])) fail_request('cdn',403);
    if(!function_exists('curl_init') || !class_exists('finfo')) fail_request('setup',503);
    limit_ip('download',40);
    $host=url_host($file['url']);
    // IPv4 only. Pin the approved address to this TLS connection; reject redirects.
    $addresses=gethostbynamel($host) ?: [];
    foreach($addresses as $ip) {
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)
            || preg_match('~^(?:0\.|100\.(?:6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\.|192\.0\.|192\.88\.99\.|198\.(?:18|19|51\.100)\.|203\.0\.113\.|22[4-9]\.|23[0-9]\.)~',$ip)) fail_request('cdn',403);
    }
    if(!$addresses) fail_request('upstream',502);
    $tmp=tmpfile(); if(!$tmp) fail_request('setup',503);
    $bytes=0; $tooBig=false;
    $ch=curl_init($file['url']);
    curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_RESOLVE=>[$host.':443:'.$addresses[0]],CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>90,
        CURLOPT_USERAGENT=>USER_AGENT,CURLOPT_WRITEFUNCTION=>static function($ch,$block) use($tmp,&$bytes,&$tooBig){
            $bytes+=strlen($block);
            if($bytes>MAX_BYTES){$tooBig=true; return 0;}
            return fwrite($tmp,$block);
        }]);
    $ok=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_HTTP_CODE); unset($ch);
    if($tooBig) fail_request('size',413);
    if($status===403 || $status===404 || $status===410) fail_request('expired',410);
    if(!$ok || $status!==200 || !$bytes) fail_request('upstream',502);
    rewind($tmp); $head=fread($tmp,16384);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($head);
    $formats=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/avif'=>'avif','video/mp4'=>'mp4','video/webm'=>'webm','video/quicktime'=>'mov'];
    if(!isset($formats[$mime]) || strpos($mime,$file['kind'].'/')!==0) fail_request('format',415);
    header('Content-Type: '.$mime);
    header('Content-Disposition: attachment; filename="framekeep-'.substr($id,0,10).'.'.$formats[$mime].'"');
    header('Content-Length: '.$bytes);
    rewind($tmp); fpassthru($tmp); fclose($tmp);
} catch(Throwable $e){
    $known=$e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<=599;
    http_response_code($known?$e->getCode():500);
    header('Content-Type: application/json');
    echo json_encode(['error'=>$known?$e->getMessage():'upstream']);
}
