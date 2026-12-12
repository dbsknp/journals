(function () {
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  var st = $('#sideToggle'), side = $('#side');
  if (st && side) st.addEventListener('click', function () { side.classList.toggle('open'); });

  // Confirm dialogs (forms with data-confirm)
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  // Current-issue picker: put selected issue id into the form action
  var scf = $('#setCurrentForm'), pick = $('#issuePicker');
  if (scf && pick) scf.addEventListener('submit', function () { scf.action = scf.action.replace(/id=\d+/, 'id=' + pick.value); });

  // Repeaters (authors / references)
  function repeater(addBtn, listId, tplId) {
    var btn = $(addBtn), list = $(listId), tpl = $(tplId);
    if (!btn || !list || !tpl) return;
    btn.addEventListener('click', function () {
      var n = parseInt(list.getAttribute('data-next'), 10) || 1000;
      list.setAttribute('data-next', n + 1);
      var d = document.createElement('div');
      d.innerHTML = tpl.innerHTML.replace(/__i__/g, n);
      var row = d.firstElementChild;
      list.appendChild(row);
      var inp = row.querySelector('input[type=text],textarea'); if (inp) inp.focus();
      renumber(list);
    });
  }
  function renumber(list) {
    $$('.rep-row', list).forEach(function (r, i) { var s = $('.rep-num', r); if (s) s.textContent = (list.id === 'authors' ? 'Author ' : 'Reference ') + (i + 1); });
  }
  repeater('#addAuthor', '#authors', '#author-tpl');
  repeater('#addRef', '#refs', '#ref-tpl');
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t.closest) return;
    var rm = t.closest('[data-remove]'), mv = t.closest('[data-move]');
    if (rm) {
      var row = rm.closest('.rep-row'), list = row.parentNode;
      if (list.id === 'authors' && $$('.rep-row', list).length <= 1) { $$('input[type=text],input[type=email]', row).forEach(function (i) { i.value = ''; }); return; }
      list.removeChild(row); renumber(list);
    } else if (mv) {
      var r = mv.closest('.rep-row'), l = r.parentNode;
      if (mv.getAttribute('data-move') === 'up' && r.previousElementSibling) l.insertBefore(r, r.previousElementSibling);
      else if (mv.getAttribute('data-move') === 'down' && r.nextElementSibling) l.insertBefore(r.nextElementSibling, r);
      renumber(l);
    }
  });
  ['#authors', '#refs'].forEach(function (id) { var l = $(id); if (l) renumber(l); });

  // Menu link-type toggler
  var lt = $('select[name=link_type]');
  if (lt) {
    var upd = function () { $$('[data-lt]').forEach(function (d) { d.style.display = d.getAttribute('data-lt') === lt.value ? '' : 'none'; }); };
    lt.addEventListener('change', upd); upd();
  }

  // Minimal WYSIWYG
  var cmds = [['B', 'bold'], ['I', 'italic'], ['U', 'underline'], ['H2', 'formatBlock:h2'], ['H3', 'formatBlock:h3'], ['¶', 'formatBlock:p'], ['• List', 'insertUnorderedList'], ['1. List', 'insertOrderedList'], ['Quote', 'formatBlock:blockquote'], ['Link', 'link'], ['Unlink', 'unlink'], ['Clear', 'removeFormat'], ['Undo', 'undo'], ['Redo', 'redo'], ['HTML', 'source']];
  $$('textarea.wys-src').forEach(function (ta) {
    var wrap = document.createElement('div'); wrap.className = 'wys';
    var bar = document.createElement('div'); bar.className = 'wys-bar';
    var area = document.createElement('div'); area.className = 'wys-area'; area.contentEditable = 'true'; area.innerHTML = ta.value;
    var src = document.createElement('textarea'); src.className = 'wys-src-view'; src.style.display = 'none';
    var mode = 'wysiwyg';
    cmds.forEach(function (c) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = c[0];
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', function () {
        if (c[1] === 'source') {
          if (mode === 'wysiwyg') { src.value = area.innerHTML; area.style.display = 'none'; src.style.display = ''; mode = 'source'; }
          else { area.innerHTML = src.value; src.style.display = 'none'; area.style.display = ''; mode = 'wysiwyg'; }
          return;
        }
        if (mode !== 'wysiwyg') return;
        area.focus();
        if (c[1] === 'link') { var u = window.prompt('Link URL (https://…)'); if (u && /^(https?:\/\/|mailto:|\/)/i.test(u)) document.execCommand('createLink', false, u); }
        else if (c[1].indexOf('formatBlock:') === 0) document.execCommand('formatBlock', false, c[1].split(':')[1]);
        else document.execCommand(c[1], false, null);
      });
      bar.appendChild(b);
    });
    wrap.appendChild(bar); wrap.appendChild(area); wrap.appendChild(src);
    ta.style.display = 'none'; ta.parentNode.insertBefore(wrap, ta);
    var form = ta.form;
    if (form) form.addEventListener('submit', function () { ta.value = mode === 'source' ? src.value : area.innerHTML; });
  });

  // ROR finder: searches api.ror.org from the admin's browser and fills the ROR field
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.ror-find'); if (!b) return;
    var row = b.closest('.rep-row'); if (!row) return;
    var inst = row.querySelector('input[name$="[institution]"]'), ror = row.querySelector('input[name$="[ror]"]'), out = row.querySelector('.ror-results');
    var q = (inst.value || '').trim(); if (!q) { out.textContent = 'Type the institution name first.'; return; }
    out.textContent = 'Searching ROR…';
    fetch('https://api.ror.org/v2/organizations?query=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (j) {
      out.innerHTML = ''; var items = (j.items || []).slice(0, 6);
      if (!items.length) { out.textContent = 'No match found. You can paste a ROR link manually.'; return; }
      items.forEach(function (it) {
        var name = ''; (it.names || []).forEach(function (n) { if ((n.types || []).indexOf('ror_display') > -1) name = n.value; });
        if (!name && it.names && it.names[0]) name = it.names[0].value;
        var loc = ''; if (it.locations && it.locations[0] && it.locations[0].geonames_details) { var g = it.locations[0].geonames_details; loc = [g.name, g.country_name].filter(Boolean).join(', '); }
        var a = document.createElement('button'); a.type = 'button'; a.className = 'btn btn-sm btn-light'; a.style.cssText = 'display:block;margin:3px 0;text-align:left;white-space:normal';
        a.textContent = name + (loc ? ' — ' + loc : '') + '  (' + String(it.id).replace('https://ror.org/', '') + ')';
        a.addEventListener('click', function () { ror.value = it.id; out.textContent = 'Selected: ' + name + ' ✔'; });
        out.appendChild(a);
      });
    }).catch(function () { out.textContent = 'ROR search is not available right now. Paste the ROR link manually (https://ror.org/…).'; });
  });

  // Colour fields: picker <-> hex code box
  $$('[data-color-pick]').forEach(function (pick) {
    var txt = pick.parentNode.querySelector('[data-color-text]');
    pick.addEventListener('input', function () { txt.value = pick.value; });
    txt.addEventListener('input', function () { var v = txt.value.trim(); if (/^#[0-9a-fA-F]{6}$/.test(v)) pick.value = v; });
  });
})();
