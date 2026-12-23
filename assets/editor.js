jQuery(function ($) {
  var i18n = (window.tacaData && tacaData.i18n) || {};
  function t(k, d) { return i18n[k] || d; }
  function editorData() {
    var title = $('#title').val() || '', content = '', excerpt = $('#excerpt').val() || '';
    if (window.wp && wp.data && wp.data.select('core/editor')) {
      var ed = wp.data.select('core/editor');
      title = ed.getEditedPostAttribute('title') || title;
      content = ed.getEditedPostContent() || '';
      excerpt = ed.getEditedPostAttribute('excerpt') || excerpt;
    } else if ($('#content').length) { content = $('#content').val(); }
    return { title: title, content: content, excerpt: excerpt, keyword: $('.taca-keyword').val() || '' };
  }
  function setField(task, value) {
    if (window.wp && wp.data && wp.data.dispatch('core/editor')) {
      if (task === 'titles') { wp.data.dispatch('core/editor').editPost({ title: value }); }
      if (task === 'excerpt') { wp.data.dispatch('core/editor').editPost({ excerpt: value }); }
      if (task === 'slug') { wp.data.dispatch('core/editor').editPost({ slug: value }); }
    }
    if (task === 'titles' && $('#title').length) { $('#title').val(value).trigger('input'); }
    if (task === 'excerpt' && $('#excerpt').length) { $('#excerpt').val(value).trigger('input'); }
  }
  function status($r, ok, msg) {
    $r.find('.taca-status').remove();
    $r.append($('<div class="taca-status ' + (ok ? 'taca-status--ok' : 'taca-status--err') + '" role="status"></div>').text(msg));
  }
  function applyValue(task, value, $r, extra) {
    setField(task, value);
    $.post(tacaData.ajaxUrl, { action: 'taca_apply', nonce: tacaData.nonce, post_id: tacaData.postId, task: task, value: value, extra: extra || '' })
      .done(function (res) {
        if (res && res.success) { status($r, true, res.data.message); }
        else { status($r, false, (res && res.data && res.data.message) || t('failed', 'Request failed.')); }
      })
      .fail(function () { status($r, false, t('failed', 'Request failed.')); });
  }
  function copyBtn(text) {
    var $copy = $('<button type="button" class="button taca-copy"></button>').text(t('copy', 'Copy')).on('click', function () {
      if (navigator.clipboard) { navigator.clipboard.writeText(text); }
      $copy.text(t('copied', 'Copied'));
      setTimeout(function () { $copy.text(t('copy', 'Copy')); }, 1600);
    });
    return $copy;
  }
  function scoreBadge(score) {
    var cls = score >= 80 ? 'good' : (score >= 60 ? 'mid' : 'low');
    return $('<span class="taca-score taca-score--' + cls + '"></span>').text(score);
  }
  $('.taca-schedule-btn').on('click', function () {
    var $out = $('.taca-schedule-result'), at = $('.taca-schedule-at').val();
    if (!at) { $out.html('<div class="taca-status taca-status--err">Pilih waktu terbit dulu.</div>'); return; }
    var d = editorData();
    $out.html('<div class="taca-loading"><span class="taca-spinner" aria-hidden="true"></span><span>Memeriksa standar SEO…</span></div>');
    $.post(tacaData.ajaxUrl, { action: 'taca_schedule', nonce: tacaData.nonce, post_id: tacaData.postId, at: at, title: d.title, content: d.content, keyword: d.keyword })
      .done(function (res) {
        if (res && res.success) { $out.html('<div class="taca-status taca-status--ok"></div>').find('div').text(res.data.message); }
        else {
          var msg = (res && res.data && res.data.message) || t('failed', 'Request failed.');
          var fixes = (res && res.data && res.data.fixes) || [];
          var $box = $('<div class="taca-status taca-status--err" role="alert"></div>').text(msg);
          if (fixes.length) { var $ul = $('<ul></ul>'); fixes.forEach(function (f) { $ul.append($('<li></li>').text(f)); }); $box.append($ul); }
          $out.empty().append($box);
        }
      })
      .fail(function (x) { $out.html('<div class="taca-status taca-status--err"></div>').find('div').text((x.responseJSON && x.responseJSON.data && x.responseJSON.data.message) || t('failed', 'Request failed.')); });
  });
  $('.taca-btn').on('click', function () {
    var task = $(this).data('task'), $r = $('.taca-result'), $btns = $('.taca-btn');
    var d = editorData();
    $btns.prop('disabled', true);
    $r.html('<div class="taca-loading"><span class="taca-spinner" aria-hidden="true"></span><span></span></div>');
    $r.find('.taca-loading span:last').text(t('working', 'Working…'));
    $.post(tacaData.ajaxUrl, { action: 'taca_generate', nonce: tacaData.nonce, post_id: tacaData.postId, task: task, title: d.title, content: d.content, keyword: d.keyword })
      .done(function (res) {
        $btns.prop('disabled', false);
        if (!res || !res.success) {
          $r.empty().append($('<div class="taca-status taca-status--err" role="alert"></div>').text((res && res.data && res.data.message) || t('failed', 'Request failed.')));
          return;
        }
        var result = res.data.result || '', data = res.data.data || {};
        var $card = $('<div class="taca-card"></div>');
        var label = res.data.source === 'ai' ? t('ai', 'AI suggestion') : t('local', 'Local suggestion');
        var $label = $('<div class="taca-card__label"><span></span></div>');
        $label.find('span').text(label);
        if (task === 'meta') { $label.append($('<span class="taca-card__count"></span>').text(result.length + ' / 150 ' + t('chars', 'characters'))); }
        $card.append($label);
        if (res.data.note) { $card.append($('<p class="taca-note"></p>').text(res.data.note)); }

        if (task === 'titles' && Array.isArray(data) && data.length && res.data.source !== 'ai') {
          var $list = $('<ul class="taca-title-list"></ul>');
          data.forEach(function (item) {
            var $b = $('<button type="button"></button>');
            $b.append($('<span class="taca-title-text"></span>').text(item.text));
            $b.append($('<small></small>').text(item.chars + '/50'));
            $b.append(scoreBadge(item.score));
            $b.on('click', function () { applyValue('titles', item.text, $r); });
            $list.append($('<li></li>').append($b));
          });
          $card.append($list).append($('<p class="taca-note"></p>').text(t('pickTitle', 'Click a title to use it')));
        } else if (task === 'longtail' && Array.isArray(data)) {
          var $lt = $('<ul class="taca-title-list"></ul>');
          data.forEach(function (item) {
            var $b = $('<button type="button"></button>');
            $b.append($('<span class="taca-title-text"></span>').text(item.text));
            $b.append($('<small></small>').text(item.intent));
            $b.append(scoreBadge(item.score));
            $b.on('click', function () {
              $('.taca-keyword').val(item.text);
              applyValue('keyword', item.text, $r);
            });
            $lt.append($('<li></li>').append($b));
          });
          $card.append($lt).append($('<p class="taca-note"></p>').text('Click to set as focus keyword. Scores are heuristic estimates, not search-volume data.'));
        } else if (task === 'analysis' && data.checks) {
          var $head = $('<div class="taca-analysis-head"></div>');
          $head.append(scoreBadge(data.score));
          $head.append($('<div></div>').append($('<strong></strong>').text('SEO ' + data.score + '/100'))
            .append($('<small></small>').text('Keyword: ' + (data.keyword || '—') + ' · ' + data.words + ' words · density ' + data.density + '%')));
          $card.append($head);
          var $checks = $('<ul class="taca-checks"></ul>');
          data.checks.forEach(function (c) {
            var $li = $('<li class="' + (c.ok ? 'is-ok' : 'is-fix') + '"></li>');
            $li.append($('<span aria-hidden="true"></span>').text(c.ok ? '✓' : '!'));
            var $txt = $('<div></div>').append($('<strong></strong>').text(c.label));
            if (c.fix) { $txt.append($('<small></small>').text(c.fix)); }
            $li.append($txt);
            $checks.append($li);
          });
          $card.append($checks);
          if (data.placements && data.placements.length) {
            $card.append($('<h4 class="taca-sub"></h4>').text('Natural keyword placement'));
            var $pl = $('<ul class="taca-placements"></ul>');
            data.placements.forEach(function (p) { $pl.append($('<li></li>').text(p)); });
            $card.append($pl);
          }
        } else if (task === 'toc') {
          if (!data.headings || data.headings.length < 2) {
            $card.append($('<p class="taca-note"></p>').text('Add at least two H2/H3 headings, then generate the table of contents.'));
          } else {
            var $toc = $('<ol class="taca-toc-preview"></ol>');
            data.headings.forEach(function (h) {
              $toc.append($('<li></li>').toggleClass('is-h3', h.level === 3).text(h.text));
            });
            $card.append($toc);
            var $a = $('<div class="taca-actions"></div>');
            $a.append($('<button type="button" class="button taca-apply"></button>').text('Insert at top').on('click', function () { applyValue('toc', '', $r); }));
            $card.append($a);
          }
        } else if (task === 'faq') {
          var items = (data && data.items) || [];
          if (!items.length) {
            $card.append($('<p class="taca-note"></p>').text('Belum ada heading tanya-jawab. Buat subjudul H2/H3 berbentuk pertanyaan (mis. “Bagaimana cara memilihnya?”) lalu tulis jawabannya di paragraf bawahnya.'));
          } else {
            var $faq = $('<div class="taca-faq-list"></div>');
            items.forEach(function (it) {
              var $row = $('<div class="taca-kv"></div>');
              $row.append($('<strong></strong>').text(it.question));
              $row.append($('<p></p>').text(it.answer));
              $faq.append($row);
            });
            $card.append($faq);
            var $fa = $('<div class="taca-actions"></div>');
            if (data.enabled) {
              $fa.append($('<span class="taca-status taca-status--ok"></span>').text('FAQ schema sudah aktif untuk post ini.'));
            } else {
              $fa.append($('<button type="button" class="button taca-apply"></button>').text('Aktifkan FAQ schema').on('click', function () { applyValue('faq', '1', $r); }));
            }
            $card.append($fa);
            $card.append($('<p class="taca-note"></p>').text('JSON-LD FAQPage dibuat otomatis dari heading + jawaban di atas dan tampil di head sesudah post terbit.'));
          }
        } else if (task === 'links') {
          if (!Array.isArray(data) || !data.length) {
            $card.append($('<p class="taca-note"></p>').text('Belum ada post terkait yang cocok. Terbitkan lebih banyak artikel seputar kata kunci fokus, lalu coba lagi.'));
          } else {
            var $links = $('<ul class="taca-link-list"></ul>');
            data.forEach(function (it) {
              var $li = $('<li></li>');
              var $top = $('<div class="taca-link-top"></div>');
              $top.append($('<a target="_blank" rel="noopener"></a>').attr('href', it.url).text(it.title));
              $top.append(scoreBadge(it.score));
              $li.append($top);
              if (it.reason) { $li.append($('<small></small>').text(it.reason)); }
              var $act3 = $('<div class="taca-actions"></div>');
              $act3.append($('<button type="button" class="button taca-apply"></button>').text('Sisipkan di akhir').on('click', function () { applyValue('internal_link', String(it.id), $r, it.anchor); }));
              $act3.append(copyBtn('<a href="' + it.url + '">' + it.anchor + '</a>'));
              $li.append($act3);
              $links.append($li);
            });
            $card.append($links);
            $card.append($('<p class="taca-note"></p>').text('Skor dari kecocokan kata kunci, judul, kategori, dan tag. Post yang sudah ditautkan dilewati.'));
          }
        } else if (task === 'readability' && data && data.score !== undefined) {
          var $rhead = $('<div class="taca-analysis-head"></div>');
          $rhead.append(scoreBadge(data.score));
          $rhead.append($('<div></div>').append($('<strong></strong>').text(data.score + '/100 — ' + data.label))
            .append($('<small></small>').text(data.words + ' kata · ' + data.sentences + ' kalimat · rata-rata ' + data.avg_sentence + ' kata/kalimat')));
          $card.append($rhead);
          if (data.suggestions && data.suggestions.length) {
            var $sug = $('<ul class="taca-placements"></ul>');
            data.suggestions.forEach(function (x) { $sug.append($('<li></li>').text(x)); });
            $card.append($sug);
          }
          if (data.long_sentences && data.long_sentences.length) {
            $card.append($('<h4 class="taca-sub"></h4>').text('Kalimat panjang — pecah jadi dua'));
            var $long = $('<ul class="taca-long-list"></ul>');
            data.long_sentences.forEach(function (x) {
              var $li2 = $('<li></li>');
              $li2.append(scoreBadge(x.words));
              $li2.append($('<span></span>').text(x.text));
              $long.append($li2);
            });
            $card.append($long);
          }
        } else if (task === 'alt' && data.alt) {
          [['Alt text', data.alt], ['Caption', data.caption], ['Suggested file name', data.filename]].forEach(function (row) {
            var $row = $('<div class="taca-kv"></div>');
            $row.append($('<strong></strong>').text(row[0]));
            $row.append($('<p></p>').text(row[1]));
            $card.append($row);
          });
          var $act = $('<div class="taca-actions"></div>');
          $act.append($('<button type="button" class="button taca-apply"></button>').text(t('apply', 'Apply')).on('click', function () { applyValue('alt', data.alt, $r, data.caption); }));
          $act.append(copyBtn(data.alt));
          $card.append($act);
        } else if (task === 'slug' && data.slug) {
          $card.append($('<pre></pre>').text(data.url));
          var $act2 = $('<div class="taca-actions"></div>');
          $act2.append($('<button type="button" class="button taca-apply"></button>').text(t('apply', 'Apply')).on('click', function () { applyValue('slug', data.slug, $r); }));
          $act2.append(copyBtn(data.url));
          $card.append($act2);
        } else if (task === 'titles') {
          var $list2 = $('<ul class="taca-title-list"></ul>');
          result.split('\n').map(function (s) { return s.replace(/^\s*(?:[-*\d.)]+)\s*/, '').trim(); }).filter(Boolean).forEach(function (line) {
            var $b = $('<button type="button"></button>');
            $b.append($('<span class="taca-title-text"></span>').text(line));
            $b.append($('<small></small>').text(line.length + '/50'));
            $b.on('click', function () { applyValue('titles', line, $r); });
            $list2.append($('<li></li>').append($b));
          });
          $card.append($list2);
        } else {
          var $pre = $('<pre></pre>').text(result);
          $card.append($pre);
          if (task === 'meta') {
            var $count = $('<p class="taca-note" aria-live="polite"></p>').text(result.length + ' / 150 ' + t('chars', 'characters'));
            $pre.attr('contenteditable', 'true').on('input', function () {
              result = $pre.text();
              $count.text(result.length + ' / 150 ' + t('chars', 'characters'));
            });
            $card.append($count);
          }
          var $actions = $('<div class="taca-actions"></div>');
          $actions.append($('<button type="button" class="button taca-apply"></button>').text(t('apply', 'Apply')).on('click', function () { applyValue(task, result, $r); }));
          $actions.append(copyBtn(result));
          $card.append($actions);
        }
        if (res.data.note) { $card.append($('<p class="taca-note"></p>').text(res.data.note)); }
        $r.empty().append($card);
      })
      .fail(function () {
        $btns.prop('disabled', false);
        $r.empty().append($('<div class="taca-status taca-status--err" role="alert"></div>').text(t('failed', 'Request failed.')));
      });
  });
});
