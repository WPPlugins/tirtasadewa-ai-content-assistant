/* TirtaSadewa AI Content Assistant — Buat Artikel SEO bertahap */
(function ($) {
  'use strict';
  var form = document.getElementById('taca-gen-form');
  if (!form) return;
  var btn = document.getElementById('taca-gen-btn');
  var wrap = document.getElementById('taca-gen-progress');
  var fill = document.getElementById('taca-gen-bar-fill');
  var status = document.getElementById('taca-gen-status');
  var log = document.getElementById('taca-gen-log');
  var result = document.getElementById('taca-gen-result');
  var saveSel = document.getElementById('taca-gen-save');
  var whenWrap = document.getElementById('taca-gen-when-wrap');

  saveSel.addEventListener('change', function () {
    whenWrap.hidden = saveSel.value !== 'schedule';
  });

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function addLog(text) {
    var li = document.createElement('li');
    li.textContent = text;
    log.appendChild(li);
  }
  function setBar(done, total) {
    var pct = total > 0 ? Math.min(100, Math.round(done / total * 100)) : 0;
    fill.style.width = pct + '%';
    status.textContent = status.dataset.msg ? status.dataset.msg + ' (' + pct + '%)' : pct + '%';
  }
  function post(action, data) {
    data.action = action;
    data.nonce = TACA_ARTICLE.nonce;
    return $.ajax({ url: TACA_ARTICLE.ajax, method: 'POST', data: data, timeout: 180000 });
  }
  function fail(msg, retryFn) {
    status.dataset.msg = '';
    var html = '<div class="taca-status taca-status--err">' + esc(msg) + '</div>';
    if (retryFn) html += '<p><button type="button" class="button" id="taca-gen-retry">Coba lagi tahap ini</button></p>';
    result.innerHTML = html;
    btn.disabled = false;
    if (retryFn) document.getElementById('taca-gen-retry').addEventListener('click', function () {
      result.innerHTML = '';
      btn.disabled = true;
      retryFn();
    });
  }
  function showResult(r) {
    var checks = (r.checks || []).map(function (c) {
      return '<li>' + (c.ok ? '✅' : '⚠️') + ' ' + esc(c.label) + (c.ok ? '' : ' — ' + esc(c.fix)) + '</li>';
    }).join('');
    result.innerHTML =
      '<div class="taca-card"><div class="taca-card__label"><span>Artikel jadi</span>' +
      '<span class="taca-card__count">Skor SEO ' + esc(r.score) + '/100</span></div>' +
      '<h3 style="margin:4px 0 8px">' + esc(r.title) + '</h3>' +
      '<p class="taca-note" style="margin-top:0">' +
      esc(r.words) + ' kata (target ±' + esc(r.target) + ') · ' +
      esc(r.faq) + ' FAQ schema · ' + esc(r.internal_links) + ' internal link · slug /' + esc(r.slug) + '/ · ' +
      (r.status === 'future' ? 'terjadwal terbit' : 'draft') + '</p>' +
      '<p class="taca-note"><strong>Meta:</strong> ' + esc(r.meta) + '<br><strong>Alt gambar:</strong> ' + esc(r.alt) + '</p>' +
      (r.thumb_note ? '<p class="taca-note">' + esc(r.thumb_note) + '</p>' : '') +
      (r.schedule_note ? '<p class="taca-note">' + esc(r.schedule_note) + '</p>' : '') +
      '<ul class="taca-gen-checks">' + checks + '</ul>' +
      '<div class="taca-actions">' +
      '<a class="button button-primary taca-apply" href="' + esc(r.edit_url) + '">Edit artikel</a>' +
      '<a class="button taca-copy" href="' + esc(r.view_url) + '" target="_blank" rel="noopener">Pratinjau</a>' +
      '</div></div>';
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var kw = document.getElementById('taca-gen-kw').value.trim();
    if (kw.length < 3) { fail('Isi kata kunci/topik minimal 3 karakter.'); return; }
    btn.disabled = true;
    result.innerHTML = '';
    log.innerHTML = '';
    wrap.hidden = false;
    status.dataset.msg = 'Mulai…';
    setBar(0, 10);

    post('taca_article_start', {
      keyword: kw,
      length: document.getElementById('taca-gen-len').value,
      lang: document.getElementById('taca-gen-lang').value,
      tone: document.getElementById('taca-gen-tone').value,
      cat: document.getElementById('taca-gen-cat').value,
      save: saveSel.value,
      when: document.getElementById('taca-gen-when').value,
      img: document.getElementById('taca-gen-img').value
    }).done(function (res) {
      if (!res.success) { fail(res.data && res.data.message || 'Gagal memulai.'); return; }
      var job = res.data.job;
      status.dataset.msg = res.data.message;
      setBar(0, 10);
      (function step() {
        post('taca_article_step', { job: job }).done(function (r) {
          if (!r.success) {
            fail((r.data && r.data.message) || 'Tahap gagal.', r.data && r.data.retry ? step : null);
            return;
          }
          var d = r.data;
          if (d.log) addLog(d.log);
          status.dataset.msg = d.stage === 'done' ? 'Selesai.' : (d.message || '');
          setBar(d.done, d.total);
          if (d.stage === 'done') {
            btn.disabled = false;
            showResult(d.result);
          } else {
            step();
          }
        }).fail(function () {
          fail('Koneksi ke server terputus di tengah tahap. Tahap yang sama bisa dicoba lagi.', step);
        });
      })();
    }).fail(function (xhr) {
      var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
      fail(msg || 'Gagal memulai pembuatan artikel.');
    });
  });
})(jQuery);
