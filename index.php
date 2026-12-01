<?php
declare(strict_types=1);
require __DIR__.'/config.php';
start_session();
if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['csrf']; session_write_close();
$lang=($_GET['lang']??'th')==='en'?'en':'th';
$dict=translations(); $t=$dict[$lang];
function e($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function label($k){global $t; echo '<span data-i="'.e($k).'">'.e($t[$k]).'</span>';}
?>
<!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=e($t['title'])?> | Framekeep</title><meta name="description" content="<?=e($t['intro'])?>">
<link rel="alternate" hreflang="th" href="?lang=th"><link rel="alternate" hreflang="en" href="?lang=en">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Kanit:wght@400;500;600&display=swap">
<script defer src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="assets/style.css">
</head><body><header><div class="bar wrap"><a href="?lang=<?=$lang?>" class="brand"><b aria-hidden="true">↧</b>Framekeep</a><nav><a href="#how"><?php label('how')?></a><a href="#faq">FAQ</a></nav><div class="langs"><a href="?lang=th" hreflang="th">TH</a><a href="?lang=en" hreflang="en">EN</a></div></div></header>
<main class="wrap"><section class="hero"><div class="orb" aria-hidden="true"></div><h1><?php label('title')?></h1><p><?php label('intro')?></p></section>
<section class="panel"><div class="tabs" role="group" aria-label="<?=e($t['formats'])?>" data-aria="formats"><?php foreach(MODES as $i=>$mode):?><button type="button" data-mode="<?=$mode?>" aria-pressed="<?=$i===0?'true':'false'?>"><?php label($mode)?></button><?php endforeach;?></div>
<form id="lookup"><label id="hint" for="url"><?=e($t['vHint'])?></label><div class="inputbox"><input id="url" required type="url" maxlength="2048" autocomplete="off" inputmode="url" placeholder="https://…" spellcheck="false"><button id="paste" type="button"><?php label('paste')?></button><button id="clear" type="button"><?php label('clear')?></button></div>
<button id="submit" type="submit" class="primary"><?php label('find')?> <span aria-hidden="true">↗</span></button></form>
<div class="platforms"><span><?php label('platforms')?></span><strong id="platformList">Instagram · TikTok · Facebook · X · Pinterest</strong></div></section>
<p id="notice" role="status" aria-live="polite"></p><div id="loader" hidden aria-busy="true"><i></i><?php label('busy')?></div>
<section id="result" hidden><div class="resultHead"><h2><?php label('results')?></h2><button id="copy"><?php label('copy')?></button></div><p id="author"></p><p id="caption"></p><div id="grid"></div></section>
<section id="how" class="info"><h2><?php label('how')?></h2><div class="steps"><?php foreach([1,2,3] as $i):?><article><small>0<?=$i?></small><h3><?php label('step'.$i)?></h3><p><?php label('desc'.$i)?></p></article><?php endforeach;?></div></section>
<section id="faq" class="info"><h2><?php label('faq')?></h2><?php foreach([1,2,3] as $i):?><details><summary><?php label('q'.$i)?></summary><p><?php label('a'.$i)?></p></details><?php endforeach;?></section></main><footer class="wrap">Framekeep</footer>
<script id="settings" type="application/json"><?=json_encode(['csrf'=>$csrf,'dict'=>$dict],JSON_HEX_TAG|JSON_UNESCAPED_UNICODE)?></script><script src="assets/js/app.js" defer></script></body></html>
