/* Éditeur visuel du site public (JavaScript natif, sans dépendance).
 * Le texte reste stocké dans le format sobre du site (## titre, - liste, **gras**, *italique*, [texte](/site/…), ![description](/site/media/…){petite|moyenne}) :
 * l'éditeur n'envoie jamais de HTML, le serveur ne fait confiance qu'à ce format. */
(function () {
  'use strict';
  var dataEl = document.getElementById('editor-data');
  var areas = document.querySelectorAll('textarea[data-wysiwyg]');
  if (!dataEl || !areas.length || !('contentEditable' in document.body)) { return; }
  var links = [], media = [];
  try { links = JSON.parse(dataEl.getAttribute('data-links') || '[]'); media = JSON.parse(dataEl.getAttribute('data-media') || '[]'); } catch (e) { return; }
  var HREF = /^\/site(\/[a-z0-9_-]{1,60}){0,4}$/;
  var UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
  var INLINE = /\[([^\]\n]{1,100})\]\((\/site(?:\/[a-z0-9_-]{1,60}){0,4})\)|\*\*(\S(?:[^\n]*?\S)?)\*\*|\*([^\s*](?:[^*\n]*?[^\s*])?)\*/;

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }

  // ---- texte (format du site) → DOM ----
  function inline(text, parent) {
    var m;
    while ((m = INLINE.exec(text)) !== null) {
      if (m.index > 0) { parent.appendChild(document.createTextNode(text.slice(0, m.index))); }
      if (m[2] !== undefined) { var a = el('a'); a.setAttribute('href', m[2]); inline(m[1], a); parent.appendChild(a); }
      else if (m[3] !== undefined) { var b = el('strong'); inline(m[3], b); parent.appendChild(b); }
      else { var i = el('em'); inline(m[4], i); parent.appendChild(i); }
      text = text.slice(m.index + m[0].length);
    }
    if (text !== '') { parent.appendChild(document.createTextNode(text)); }
  }
  function figure(uuid, alt, size) {
    var f = el('figure', 'rich-figure' + (size ? ' rich-' + size : '')); f.setAttribute('data-size', size || ''); f.setAttribute('contenteditable', 'false'); f.setAttribute('data-uuid', uuid); f.setAttribute('data-alt', alt);
    var img = el('img'); img.setAttribute('src', '/site-admin/media/' + uuid + '/file'); img.setAttribute('alt', alt);
    f.appendChild(img); f.appendChild(el('figcaption', '', alt)); return f;
  }
  function toDom(md, root) {
    var para = [], list = null, kind = '';
    function flush() {
      if (para.length) { var p = el('p'); para.forEach(function (l, i) { if (i) { p.appendChild(el('br')); } inline(l, p); }); root.appendChild(p); }
      if (list) { root.appendChild(list); }
      para = []; list = null; kind = '';
    }
    md.replace(/\r\n/g, '\n').split('\n').forEach(function (raw) {
      var line = raw.replace(/\s+$/, ''), m;
      if (line === '') { flush(); }
      else if ((m = /^!\[([^\]\n]{3,150})\]\(\/site\/media\/([0-9a-f-]{36})\)(?:\{(petite|moyenne)\})?$/.exec(line)) && UUID.test(m[2])) { flush(); root.appendChild(figure(m[2], m[1], m[3])); }
      else if ((m = /^(#{2,3}) (.+)$/.exec(line))) { flush(); var h = el(m[1] === '##' ? 'h2' : 'h3'); inline(m[2], h); root.appendChild(h); }
      else if ((m = /^- (.+)$/.exec(line)) || (m = /^\d+\. (.+)$/.exec(line))) {
        var want = line.indexOf('- ') === 0 ? 'ul' : 'ol';
        if (kind !== want) { flush(); kind = want; list = el(want); }
        var li = el('li'); inline(m[1], li); list.appendChild(li);
      } else { if (list) { flush(); } para.push(line); }
    });
    flush();
    if (!root.firstChild) { root.appendChild(el('p', '')).appendChild(el('br')); }
  }

  // ---- DOM → texte (format du site) ----
  function clean(t) { return t.replace(/\u00a0/g, ' ').replace(/[\r\n\t]+/g, ' ').replace(/\*/g, '\u2217'); }
  function ser(node) {
    var out = '';
    node.childNodes.forEach(function (c) {
      if (c.nodeType === 3) { out += clean(c.nodeValue); return; }
      if (c.nodeType !== 1) { return; }
      var t = c.nodeName;
      if (t === 'BR') { out += '\n'; }
      else if (t === 'STRONG' || t === 'B') { var s = ser(c); out += s.trim() ? '**' + s.trim() + '**' : s; }
      else if (t === 'EM' || t === 'I') { var s2 = ser(c); out += s2.trim() ? '*' + s2.trim() + '*' : s2; }
      else if (t === 'A') {
        var href = c.getAttribute('href') || '', s3 = ser(c).replace(/[\[\]\n]/g, ' ').replace(/\*/g, '');
        out += HREF.test(href) && s3.trim() ? '[' + s3.trim().slice(0, 100) + '](' + href + ')' : ser(c);
      } else { out += ser(c); }
    });
    return out;
  }
  function guard(line) { return /^(#{2,3} |- |\d+\. |!\[)/.test(line) ? '\u200b' + line : line; }
  function toMd(root) {
    var blocks = [], loose = '';
    function endLoose() { if (loose.trim()) { blocks.push(loose.split('\n').map(function (l) { return guard(l.trim()); }).filter(Boolean).join('\n')); } loose = ''; }
    function hasBlock(n) { return !!n.querySelector('ul,ol,div,p,h1,h2,h3,h4,h5,h6,figure,blockquote'); }
    function walk(parent) { parent.childNodes.forEach(visit); }
    function visit(c) {
      if (c.nodeType === 3) { loose += clean(c.nodeValue); return; }
      if (c.nodeType !== 1) { return; }
      var t = c.nodeName, text;
      if (t === 'FIGURE') { endLoose(); var u = c.getAttribute('data-uuid'), a = c.getAttribute('data-alt') || ''; if (UUID.test(u || '') && a.length >= 3) { var z = c.getAttribute('data-size'); blocks.push('![' + a.replace(/[\[\]\n]/g, ' ') + '](/site/media/' + u + ')' + (z === 'petite' || z === 'moyenne' ? '{' + z + '}' : '')); } }
      else if (/^H[1-6]$/.test(t)) { endLoose(); text = ser(c).replace(/\n/g, ' ').trim(); if (text) { blocks.push((t === 'H1' || t === 'H2' ? '## ' : '### ') + text); } }
      else if (t === 'UL' || t === 'OL') {
        endLoose(); var n = 0, lines = [];
        c.childNodes.forEach(function (li) { if (li.nodeName === 'LI') { var x = ser(li).replace(/\n/g, ' ').trim(); if (x) { n++; lines.push((t === 'UL' ? '- ' : n + '. ') + x); } } });
        if (lines.length) { blocks.push(lines.join('\n')); }
      } else if ((t === 'P' || t === 'DIV' || t === 'BLOCKQUOTE') && hasBlock(c)) { endLoose(); walk(c); endLoose(); }
      else if (t === 'P' || t === 'DIV' || t === 'BLOCKQUOTE') { endLoose(); text = ser(c); var ls = text.split('\n').map(function (l) { return guard(l.trim()); }).filter(Boolean); if (ls.length) { blocks.push(ls.join('\n')); } }
      else { loose += ser({ childNodes: [c] }); }
    }
    walk(root);
    endLoose();
    return blocks.join('\n\n');
  }

  // ---- interface ----
  function build(ta) {
    var wrap = el('div', 'wys'), bar = el('div', 'wys-bar no-print'), area = el('div', 'wys-area rich-text');
    area.setAttribute('contenteditable', 'true'); area.setAttribute('role', 'textbox'); area.setAttribute('aria-multiline', 'true');
    area.setAttribute('aria-label', ta.getAttribute('aria-label') || 'Texte');
    function blockOf(n) { while (n && n !== area && !/^(P|DIV|LI|H[1-6])$/.test(n.nodeName)) { n = n.parentNode; } return n; }
    function atEnd() {
      var sel = window.getSelection(); if (!sel.rangeCount || !sel.isCollapsed || !area.contains(sel.anchorNode)) { return false; }
      var b = blockOf(sel.anchorNode); if (!b || b === area) { return false; }
      var r = document.createRange(); r.selectNodeContents(b); r.setStart(sel.anchorNode, sel.anchorOffset);
      return r.toString() === '';
    }
    function cmd(name, val) {
      area.focus();
      var keepEnd = /^insert(Un)?orderedList$/.test(name) && atEnd();
      document.execCommand(name, false, val || null);
      if (keepEnd) { // certains navigateurs replacent le curseur au début après la création d'une liste
        var sel = window.getSelection(), li = sel.rangeCount ? blockOf(sel.anchorNode) : null;
        if (li && li !== area) { var r = document.createRange(); r.selectNodeContents(li); r.collapse(false); sel.removeAllRanges(); sel.addRange(r); }
      }
      sync();
    }
    function btn(label, title, fn, cls) {
      var b = el('button', 'btn btn-sm btn-outline-secondary ' + (cls || ''), label); b.type = 'button'; b.title = title; b.setAttribute('aria-label', title);
      b.addEventListener('mousedown', function (ev) { ev.preventDefault(); }); b.addEventListener('click', fn); bar.appendChild(b); return b;
    }
    function select(first, items, fn) {
      var s = el('select', 'form-select form-select-sm wys-select'); s.setAttribute('aria-label', first);
      s.appendChild(el('option', '', first)).value = '';
      items.forEach(function (it, i) { var o = el('option', '', it.label || it.title); o.value = String(i); s.appendChild(o); });
      s.addEventListener('change', function () { if (s.value !== '') { fn(items[Number(s.value)]); s.value = ''; } });
      bar.appendChild(s); return s;
    }
    var saved = null;
    function remember() { var sel = window.getSelection(); if (sel.rangeCount && area.contains(sel.anchorNode)) { saved = sel.getRangeAt(0).cloneRange(); } }
    function restore() { area.focus(); if (saved) { var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(saved); } }
    ['keyup', 'mouseup', 'input', 'focus'].forEach(function (ev) { area.addEventListener(ev, remember); });

    btn('¶', 'Paragraphe', function () { cmd('formatBlock', '<p>'); });
    btn('Titre', 'Intertitre', function () { cmd('formatBlock', '<h2>'); });
    btn('Sous-titre', 'Sous-titre', function () { cmd('formatBlock', '<h3>'); });
    btn('G', 'Gras', function () { cmd('bold'); }, 'fw-bold');
    btn('I', 'Italique', function () { cmd('italic'); }, 'fst-italic');
    btn('• Liste', 'Liste à puces', function () { cmd('insertUnorderedList'); });
    btn('1. Liste', 'Liste numérotée', function () { cmd('insertOrderedList'); });
    select('Lien vers…', links, function (it) {
      restore();
      var sel = window.getSelection();
      if (sel.isCollapsed) { var a = el('a', '', it.label); a.setAttribute('href', it.href); var r = sel.getRangeAt(0); r.insertNode(a); r.setStartAfter(a); r.collapse(true); sel.removeAllRanges(); sel.addRange(r); sync(); }
      else { cmd('createLink', it.href); }
    });
    btn('Retirer le lien', 'Retirer le lien', function () { restore(); cmd('unlink'); });
    function insertImage(it) {
      restore();
      var f = figure(it.uuid, it.title.length >= 3 ? it.title : it.title + '…'), top = area.lastChild, sel = window.getSelection();
      if (sel.rangeCount && area.contains(sel.anchorNode) && sel.anchorNode !== area) { top = sel.anchorNode; while (top.parentNode !== area) { top = top.parentNode; } }
      if (top && top.parentNode === area) { area.insertBefore(f, top.nextSibling); } else { area.appendChild(f); }
      if (!f.nextSibling || f.nextSibling.nodeName === 'FIGURE') { var p = el('p'); p.appendChild(el('br')); area.insertBefore(p, f.nextSibling); }
      sync();
      panel.hidden = true;
    }
    var panel = el('div', 'wys-images border-bottom p-2 no-print'), grid = el('div', 'photo-grid');
    panel.hidden = true;
    function thumb(it) {
      var b = el('button', 'photo-choice btn p-0'); b.type = 'button';
      var img = el('img'); img.setAttribute('src', '/site-admin/media/' + it.uuid + '/file'); img.setAttribute('alt', ''); img.setAttribute('loading', 'lazy');
      b.appendChild(img); b.appendChild(el('span', 'photo-name', it.title));
      b.addEventListener('click', function () { insertImage(it); });
      grid.insertBefore(b, grid.firstChild);
    }
    media.slice().reverse().forEach(thumb);
    panel.appendChild(grid);
    function field(type, label) { var i = el('input', type === 'checkbox' ? 'form-check-input' : 'form-control form-control-sm my-1'); i.type = type; i.setAttribute('aria-label', label); return i; }
    var up = el('div', 'mt-2'); up.appendChild(el('div', 'small fw-semibold', 'Ajouter une image depuis mon ordinateur'));
    var file = field('file', 'Image sur mon ordinateur'); file.setAttribute('accept', 'image/jpeg,image/png,image/webp');
    var alt = field('text', 'Description de l\'image'); alt.placeholder = 'Description de l\'image'; alt.maxLength = 150;
    var rights = field('checkbox', 'Droit de publier'), rl = el('label', 'form-check small d-block'), msg = el('div', 'small text-danger');
    rl.appendChild(rights); rl.appendChild(document.createTextNode(' J\'ai le droit de publier cette image et aucun enfant n\'y est identifiable sans autorisation écrite.'));
    var send = el('button', 'btn btn-sm btn-ec mt-1', 'Ajouter et insérer'); send.type = 'button';
    send.addEventListener('click', function () {
      var token = ta.form && ta.form.querySelector('[name=_token]');
      if (!token || !file.files.length) { msg.textContent = 'Choisissez un fichier.'; return; }
      var data = new FormData(), title = alt.value.trim().length >= 3 ? alt.value.trim() : 'Image du CESPSY';
      data.append('_token', token.value); data.append('file', file.files[0]); data.append('title', title.slice(0, 120)); data.append('alt', title); data.append('rights', rights.checked ? '1' : '0');
      send.disabled = true; msg.textContent = '';
      fetch('/site-admin/media', { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (res) { return res.json(); })
        .then(function (j) {
          if (!j.uuid) { msg.textContent = j.error || 'Envoi impossible.'; return; }
          var it = { uuid: j.uuid, title: title }; thumb(it); insertImage(it); file.value = ''; alt.value = ''; rights.checked = false;
        })
        .catch(function () { msg.textContent = 'Envoi impossible : vérifiez la taille du fichier (5 Mo au plus) et rechargez la page.'; })
        .then(function () { send.disabled = false; });
    });
    [file, alt, rl, send, msg].forEach(function (n) { up.appendChild(n); });
    panel.appendChild(up);
    panel.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); } });
    btn('Image…', 'Insérer une image', function () { panel.hidden = !panel.hidden; });
    // taille d'une image : un clic sur l'image fait apparaître les trois choix
    var sizes = el('span', 'wys-sizes'), chosen = null;
    sizes.hidden = true; sizes.appendChild(el('span', 'small mx-1', 'Taille :'));
    function pick(f) {
      if (chosen) { chosen.classList.remove('is-chosen'); }
      chosen = f; sizes.hidden = !f;
      if (!f) { return; }
      f.classList.add('is-chosen');
      sizes.querySelectorAll('button').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-size') === (f.getAttribute('data-size') || '')); });
    }
    [['petite', 'Petite'], ['moyenne', 'Moyenne'], ['', 'Grande']].forEach(function (s) {
      var b = el('button', 'btn btn-sm btn-outline-secondary ms-1', s[1]); b.type = 'button'; b.setAttribute('data-size', s[0]);
      b.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
      b.addEventListener('click', function () {
        if (!chosen) { return; }
        chosen.classList.remove('rich-petite', 'rich-moyenne'); if (s[0]) { chosen.classList.add('rich-' + s[0]); }
        chosen.setAttribute('data-size', s[0]); pick(chosen); sync();
      });
      sizes.appendChild(b);
    });
    bar.appendChild(sizes);
    area.addEventListener('click', function (ev) { pick(ev.target.closest('figure')); });
    area.addEventListener('input', function () { if (chosen && !area.contains(chosen)) { pick(null); } });
    btn('↶', 'Annuler', function () { cmd('undo'); });
    btn('↷', 'Rétablir', function () { cmd('redo'); });

    toDom(ta.value, area);
    function sync() { ta.value = toMd(area); }
    area.addEventListener('input', sync);
    area.addEventListener('paste', function (ev) { ev.preventDefault(); var t = (ev.clipboardData || window.clipboardData).getData('text/plain'); document.execCommand('insertText', false, t); });
    area.addEventListener('drop', function (ev) { ev.preventDefault(); });

    ta.hidden = true; ta.removeAttribute('required');
    ta.parentNode.insertBefore(wrap, ta); wrap.appendChild(bar); wrap.appendChild(panel); wrap.appendChild(area); wrap.appendChild(ta);
    if (ta.form) { ta.form.addEventListener('submit', sync); }
  }
  Array.prototype.forEach.call(areas, build);
})();
