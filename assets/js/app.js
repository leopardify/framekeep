'use strict';
const $ = id => document.getElementById(id);
const {csrf, dict} = JSON.parse($('settings').textContent);
let lang = document.documentElement.lang;
let mode = 'video';
let response = null;
let source = '';
let noticeKey = '';
let pending = null;
const tr = key => dict[lang][key] || dict[lang].upstream;

function message(key, error = false) {
    noticeKey = key;
    $('notice').textContent = key ? tr(key) : '';
    $('notice').dataset.error = String(error);
}
function hint() {
    const special = mode === 'story' || mode === 'profile';
    $('hint').textContent = tr(mode === 'story' ? 'sHint' : mode === 'profile' ? 'pHint' : 'vHint');
    $('platformList').textContent = special ? 'Instagram' : 'Instagram · TikTok · Facebook · X · Pinterest';
}
function busy(on) {
    $('loader').hidden = !on;
    $('submit').disabled = on;
}
function reset() {
    if (pending) pending.abort();
    pending = null;
    busy(false);
    response = null;
    $('result').hidden = true;
    $('grid').replaceChildren();
    message('');
}
function language(next) {
    lang = next;
    document.documentElement.lang = next;
    document.title = tr('title') + ' | Framekeep';
    document.querySelector('meta[name=description]').content = tr('intro');
    document.querySelectorAll('[data-i]').forEach(node => node.textContent = tr(node.dataset.i));
    document.querySelector('[data-aria]').setAttribute('aria-label', tr('formats'));
    document.querySelector('.brand').href = '?lang=' + lang;
    message(noticeKey, $('notice').dataset.error === 'true');
    hint();
    render();
}
document.querySelectorAll('.langs a').forEach(a => a.onclick = event => {
    event.preventDefault();
    history.replaceState(null, '', a.href);
    language(a.hreflang);
});
document.querySelectorAll('[data-mode]').forEach(button => button.onclick = () => {
    reset();
    mode = button.dataset.mode;
    document.querySelectorAll('[data-mode]').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
    hint();
});
$('url').oninput = reset;
$('clear').onclick = () => { reset(); $('url').value = ''; $('url').focus(); };
$('paste').onclick = async () => {
    try {
        const text = await navigator.clipboard.readText();
        reset(); $('url').value = text.trim(); $('url').focus();
    } catch { message('clip', true); $('url').focus(); }
};
$('copy').onclick = async () => {
    try { await navigator.clipboard.writeText(source); message('copied'); }
    catch { $('url').select(); message('clip', true); }
};
async function getError(res) {
    try { return (await res.json()).error || 'upstream'; } catch { return 'upstream'; }
}
async function save(file, button) {
    button.disabled = true;
    message('working');
    try {
        const res = await fetch('download.php?id=' + encodeURIComponent(file.id), {credentials:'same-origin'});
        if (!res.ok) throw new Error(await getError(res));
        const disposition = res.headers.get('Content-Disposition') || '';
        const name = disposition.match(/filename="([A-Za-z0-9.-]+)"/);
        if (!name) throw new Error('format');
        const blob = URL.createObjectURL(await res.blob());
        const link = document.createElement('a');
        link.href = blob; link.download = name[1];
        document.body.appendChild(link); link.click(); link.remove();
        setTimeout(() => URL.revokeObjectURL(blob), 60000);
        message('ready');
    } catch (err) { message(err.message in dict[lang] ? err.message : 'upstream', true); }
    finally { button.disabled = false; }
}
function render() {
    if (!response) return;
    $('result').hidden = false;
    $('author').textContent = response.author;
    $('caption').textContent = response.caption;
    $('grid').replaceChildren();
    response.items.forEach((item, index) => {
        const card = document.createElement('article');
        card.className = 'media';
        if (item.thumb) {
            const img = new Image();
            img.loading = 'lazy'; img.referrerPolicy = 'no-referrer'; img.alt = '';
            img.onerror = () => img.remove(); img.src = item.thumb; card.append(img);
        }
        const title = document.createElement('h3');
        title.textContent = tr('item') + ' ' + (index + 1);
        card.append(title);
        for (const file of item.choices) {
            const button = document.createElement('button');
            const ext = /^(JPG|JPEG|WEBP|PNG|MP4|MOV|AVIF|WEBM)$/.test(file.ext) ? file.ext : '';
            button.textContent = [tr('save'), file.quality || tr('original'), ext].filter(Boolean).join(' · ');
            button.onclick = () => save(file, button);
            card.append(button);
        }
        $('grid').append(card);
    });
}
$('lookup').onsubmit = async event => {
    event.preventDefault();
    reset();
    const url = $('url').value.trim();
    if (!url.startsWith('https://')) { message('invalid', true); return; }
    const active = new AbortController();
    pending = active; busy(true);
    try {
        const res = await fetch('api.php', {
            method:'POST', credentials:'same-origin', headers:{'X-CSRF-Token':csrf},
            body:new URLSearchParams({url, mode}), signal:active.signal
        });
        if (!res.ok) throw new Error(await getError(res));
        const data = await res.json();
        if (pending !== active) return;
        if (!Array.isArray(data.items) || !data.items.length) throw new Error('empty');
        response = data; source = url; render();
        if (data.partial) message('partial');
    } catch (err) {
        if (pending === active) message(err.message in dict[lang] ? err.message : 'upstream', true);
    } finally {
        if (pending === active) { pending = null; busy(false); }
    }
};
hint();
