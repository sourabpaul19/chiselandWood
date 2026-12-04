/* Website admin - list rows (add / move / delete / collapse), image removal and previews, delete confirmations. */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function renumber(list) {
    $$(':scope > [data-row]', list).forEach(function (row, i) { var n = row.querySelector('[data-row-num]'); if (n) n.textContent = i + 1; });
  }

  document.addEventListener('click', function (e) {
    var t = e.target.closest('button'); if (!t) return;
    var row = t.closest('[data-row]'), list = row && row.parentElement;
    if (t.hasAttribute('data-row-del')) {
      if (confirm('Delete this item? It is removed when you save.')) { row.remove(); renumber(list); }
    } else if (t.hasAttribute('data-row-up') && row.previousElementSibling) {
      list.insertBefore(row, row.previousElementSibling); renumber(list);
    } else if (t.hasAttribute('data-row-down') && row.nextElementSibling) {
      list.insertBefore(row.nextElementSibling, row); renumber(list);
    } else if (t.hasAttribute('data-row-toggle')) {
      row.classList.toggle('collapsed');
    } else if (t.hasAttribute('data-row-add')) {
      var field = t.closest('.f'), rows = field.querySelector('[data-rows]'), tpl = field.querySelector(':scope > template[data-row-template]');
      var key = 'n' + Date.now();
      var holder = document.createElement('div'); holder.innerHTML = tpl.innerHTML.split('__KEY__').join(key);
      var fresh = holder.firstElementChild; rows.appendChild(fresh); renumber(rows);
      var first = fresh.querySelector('input[type=text], textarea'); if (first) first.focus();
    } else if (t.hasAttribute('data-img-remove')) {
      var it = t.closest('.it'), hidden = it.querySelector('input[type=hidden]');
      var gone = !it.classList.contains('gone'); it.classList.toggle('gone', gone); hidden.disabled = gone; t.textContent = gone ? '↺' : '✕';
    }
  });

  // live title of a row follows its first text field
  document.addEventListener('input', function (e) {
    var row = e.target.closest('[data-row]'); if (!row || e.target.type !== 'text') return;
    var body = row.querySelector('.row-body'), first = body && body.querySelector('input[type=text]');
    if (first === e.target) { var b = row.querySelector('[data-row-title]'); if (b) b.textContent = e.target.value || 'New item'; }
  });

  // single-image preview
  document.addEventListener('change', function (e) {
    var inp = e.target; if (!inp.matches('[data-preview-input]') || !inp.files || !inp.files[0]) return;
    var box = inp.closest('.img-field'), prev = box && box.querySelector('[data-preview]');
    if (prev) prev.style.backgroundImage = 'url(' + URL.createObjectURL(inp.files[0]) + ')';
  });

  // collapse long lists on load (more than 4 rows)
  $$('[data-rows]').forEach(function (list) {
    var rows = $$(':scope > [data-row]', list); if (rows.length > 4) rows.forEach(function (r) { r.classList.add('collapsed'); });
  });

  // confirm destructive buttons
  $$('form[data-confirm]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); }); });
})();
