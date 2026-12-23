/* TirtaSadewa AI Content Assistant 2.6.0 — Kecerdasan SEO */
(function ($) {
	'use strict';
	var ajax = window.TACA_INTEL ? TACA_INTEL.ajax : '';
	var nonce = window.TACA_INTEL ? TACA_INTEL.nonce : '';

	function esc(s) {
		return $('<div>').text(s == null ? '' : String(s)).html();
	}
	function loading($el, text) {
		$el.html('<div class="taca-loading"><span class="taca-spinner"></span>' + esc(text) + '</div>');
	}
	function err($el, xhr, fallback) {
		var msg = (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || fallback || 'Gagal. Coba lagi.';
		$el.html('<div class="taca-status taca-status--err">' + esc(msg) + '</div>');
	}
	function post(action, data) {
		data = data || {};
		data.action = action;
		data.nonce = nonce;
		return $.post(ajax, data);
	}
	function badge(source) {
		return source === 'ai'
			? '<span class="taca-badge taca-badge--ai">Full AI endpoint Anda</span>'
			: '<span class="taca-badge taca-badge--local">Fallback lokal (tanpa AI)</span>';
	}

	/* ---------- 1. Klaster ---------- */
	$('#taca-cluster-btn').on('click', function () {
		var $btn = $(this), $out = $('#taca-cluster-result');
		$btn.prop('disabled', true);
		loading($out, 'Memetakan klaster, kanibalisasi, dan celah topik…');
		post('taca_cluster').done(function (r) {
			var d = r.data, html = '';
			html += '<p>' + badge(d.source) + ' <strong>' + esc(d.total) + ' artikel terbit</strong> dalam ' + esc(d.clusters.length) + ' klaster.</p>';
			d.clusters.forEach(function (c) {
				html += '<div class="taca-card taca-intel-card"><div class="taca-card__label">' + esc(c.name) +
					'<span class="taca-card__count">' + esc(c.count) + ' artikel</span></div>';
				html += '<p><strong>Pilar:</strong> <a href="' + esc(c.pillar.edit) + '">' + esc(c.pillar.title) + '</a> ' +
					'<small>(' + esc(c.pillar.words) + ' kata · kw: ' + esc(c.pillar.keyword || '-') + ')</small></p>';
				if (c.members.length) {
					html += '<ul class="taca-intel-list">';
					c.members.forEach(function (m) {
						html += '<li><a href="' + esc(m.edit) + '">' + esc(m.title) + '</a> <small>' + esc(m.words) + ' kata' +
							(m.links_pillar ? ' · menaut pilar ✓' : ' · <strong>belum menaut pilar</strong>') + '</small></li>';
					});
					html += '</ul>';
				}
				html += '</div>';
			});
			if (d.cannibal && d.cannibal.length) {
				html += '<h3>Kanibalisasi kata kunci</h3>';
				d.cannibal.forEach(function (c) {
					html += '<div class="taca-status taca-status--err">Kata kunci “' + esc(c.keyword) + '” dipakai ' +
						c.posts.map(function (p) { return esc(p.title); }).join(' · ') + '<br><small>' + esc(c.advice) + '</small></div>';
				});
			} else {
				html += '<div class="taca-status taca-status--ok">Tidak ada kanibalisasi kata kunci fokus yang sama persis.</div>';
			}
			if (d.gaps && d.gaps.length) {
				html += '<h3>Celah topik</h3><ul class="taca-intel-list">' +
					d.gaps.map(function (g) { return '<li>' + esc(g) + '</li>'; }).join('') + '</ul>';
			}
			if (d.suggestions && d.suggestions.length) {
				html += '<h3>Artikel berikutnya yang disarankan</h3>';
				d.suggestions.forEach(function (s) {
					html += '<div class="taca-card taca-intel-card"><strong>' + esc(s.title || s.keyword) + '</strong>' +
						'<p class="taca-note">Kata kunci: ' + esc(s.keyword) + (s.cluster ? ' · Klaster: ' + esc(s.cluster) : '') +
						(s.link_to ? ' · Tautkan ke: ' + esc(s.link_to) : '') + '</p>' +
						(s.why ? '<p class="taca-note">' + esc(s.why) + '</p>' : '') +
						'<div class="taca-actions"><a class="button button-primary" href="' + esc(s.create_url) + '">Buat Artikel dari Saran Ini</a></div></div>';
				});
			}
			$out.html(html);
		}).fail(function (x) { err($out, x, 'Pemetaan klaster gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});

	/* ---------- 2. Menyembuhkan diri ---------- */
	function healList(d) {
		var html = '<p><strong>' + esc(d.items.length) + ' artikel</strong> masuk antrean dari ' + esc(d.total) + ' artikel terbit yang dipindai.</p>';
		if (!d.items.length) {
			return html + '<div class="taca-status taca-status--ok">Semua artikel bersih. Tidak ada antrean perbaikan.</div>';
		}
		d.items.forEach(function (it) {
			html += '<div class="taca-card taca-intel-card" data-heal="' + esc(it.id) + '">' +
				'<div class="taca-card__label"><a href="' + esc(it.edit) + '">' + esc(it.title) + '</a>' +
				'<span class="taca-score ' + (it.score >= 80 ? 'taca-score--good' : it.score >= 60 ? 'taca-score--mid' : 'taca-score--low') + '">' + esc(it.score) + '</span></div>' +
				'<p class="taca-note">' + esc(it.words) + ' kata · ' + esc((it.issue_labels || it.issues).join(' · ')) + '</p>' +
				(it.broken && it.broken.length ? '<p class="taca-note">Tautan rusak: ' + esc(it.broken.join(', ')) + '</p>' : '') +
				'<div class="taca-actions"><button type="button" class="button taca-heal-propose" data-id="' + esc(it.id) + '">Buat Pratinjau Perbaikan AI</button></div>' +
				'<div class="taca-heal-preview"></div></div>';
		});
		return html;
	}
	$('#taca-heal-btn').on('click', function () {
		var $btn = $(this), $out = $('#taca-heal-result');
		$btn.prop('disabled', true);
		loading($out, 'Memindai artikel lama…');
		post('taca_heal_scan').done(function (r) { $out.html(healList(r.data)); })
			.fail(function (x) { err($out, x, 'Pindaian gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});
	$(document).on('click', '.taca-heal-propose', function () {
		var $btn = $(this), id = $btn.data('id');
		var $box = $btn.closest('[data-heal]').find('.taca-heal-preview');
		$btn.prop('disabled', true);
		loading($box, 'AI menyusun perbaikan…');
		post('taca_heal_propose', { post_id: id }).done(function (r) {
			var d = r.data, p = d.proposal;
			function row(field, label, oldV, newV) {
				if (!newV) { return ''; }
				return '<label class="taca-diff"><input type="checkbox" class="taca-heal-field" value="' + field + '" checked> <strong>' + label + '</strong>' +
					'<span class="taca-diff-old">Lama: ' + esc(oldV || '(kosong)') + '</span>' +
					'<span class="taca-diff-new">Baru: ' + esc(newV) + '</span></label>';
			}
			var html = '<p>' + badge(d.source) + '</p>';
			html += row('meta', 'Meta description', d.old.meta, p.meta);
			html += row('excerpt', 'Excerpt', d.old.excerpt, p.excerpt);
			html += row('alt', 'Alt gambar utama', d.old.alt, p.alt);
			if (p.addition) {
				html += row('addition', 'Bagian pendalaman baru (ditambah di akhir)', '', $(p.addition).text().slice(0, 400) + '…');
			}
			if (p.link_url) {
				html += row('link', 'Internal link “Baca juga”', '', p.link_title + ' → ' + p.link_url);
			}
			if (d.broken && d.broken.length) {
				html += row('broken', 'Perbaiki tautan rusak', d.broken.join(', '), p.link_url ? 'diarahkan ke ' + p.link_url : 'tautan dilepas, teks dipertahankan');
			}
			html += '<div class="taca-actions"><button type="button" class="button button-primary taca-heal-apply" data-id="' + esc(id) + '">Setujui & Terapkan yang Dicentang</button></div>' +
				'<div class="taca-heal-applied"></div>';
			$box.html(html);
		}).fail(function (x) { err($box, x, 'Pratinjau perbaikan gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});
	$(document).on('click', '.taca-heal-apply', function () {
		var $btn = $(this), id = $btn.data('id');
		var $card = $btn.closest('[data-heal]');
		var fields = $card.find('.taca-heal-field:checked').map(function () { return this.value; }).get();
		var $out = $card.find('.taca-heal-applied');
		if (!fields.length) { $out.html('<div class="taca-status taca-status--err">Centang minimal satu perbaikan.</div>'); return; }
		$btn.prop('disabled', true);
		post('taca_heal_apply', { post_id: id, fields: fields }).done(function (r) {
			$out.html('<div class="taca-status taca-status--ok">' + esc(r.data.message) + '</div>');
		}).fail(function (x) { err($out, x, 'Penerapan gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});

	/* ---------- 3. Penjaga fakta ---------- */
	$('#taca-fact-btn').on('click', function () {
		var $btn = $(this), $out = $('#taca-fact-result');
		$btn.prop('disabled', true);
		loading($out, 'Menandai klaim dan menilai sumbernya…');
		post('taca_fact_check', {
			post_id: $('#taca-fact-post').val(),
			sources: $('#taca-fact-sources').val()
		}).done(function (r) {
			var d = r.data;
			var html = '<p>' + badge(d.source) + ' <strong>' + esc(d.title) + '</strong></p>';
			if (!d.claims.length) {
				html += '<div class="taca-status taca-status--ok">Tidak ditemukan klaim angka/tanggal/superlatif yang perlu sumber.</div>';
			} else {
				html += '<ul class="taca-intel-list">';
				d.claims.forEach(function (c) {
					var cls = c.verdict === 'didukung' ? 'taca-status--ok' : 'taca-status--err';
					html += '<li><div class="taca-status ' + cls + '"><strong>' + esc(c.kind) + ' · risiko ' + esc(c.risk) +
						' · ' + esc(c.verdict || 'perlu_sumber') + '</strong><br>' + esc(c.text) +
						(c.note ? '<br><small>' + esc(c.note) + '</small>' : '') + '</div></li>';
				});
				html += '</ul>';
			}
			if (d.high_unresolved > 0) {
				html += '<div class="taca-status taca-status--err">' + esc(d.high_unresolved) +
					' klaim berisiko tinggi belum bersumber — penjadwalan lewat gerbang SEO akan ditahan sampai sumber ditambahkan atau klaim dilunakkan.</div>';
			}
			html += '<p class="taca-note">' + esc(d.honest) + '</p>';
			$out.html(html);
		}).fail(function (x) { err($out, x, 'Pemeriksaan fakta gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});

	/* ---------- 4. Excel ---------- */
	var excelState = { headers: [], total: 0, previews: {} };
	var mapFields = [
		['title', 'Judul / nama'], ['keyword', 'Kata kunci'], ['city', 'Kota'],
		['desc', 'Deskripsi'], ['price', 'Harga'], ['category', 'Kategori']
	];
	function mapData() {
		var data = {};
		mapFields.forEach(function (f) { data['map_' + f[0]] = $('#taca-map-' + f[0]).val(); });
		return data;
	}
	$('#taca-excel-upload-btn').on('click', function () {
		var $btn = $(this), $out = $('#taca-excel-result');
		var file = $('#taca-excel-file')[0].files[0];
		if (!file) { $out.html('<div class="taca-status taca-status--err">Pilih berkas CSV/XLSX dulu.</div>'); return; }
		var fd = new FormData();
		fd.append('action', 'taca_excel_upload');
		fd.append('nonce', nonce);
		fd.append('file', file);
		$btn.prop('disabled', true);
		loading($out, 'Membaca berkas…');
		$.ajax({ url: ajax, method: 'POST', data: fd, processData: false, contentType: false })
			.done(function (r) {
				var d = r.data;
				excelState = { headers: d.headers, total: d.total, previews: {} };
				var html = '<div class="taca-status taca-status--ok">' + esc(d.message) + '</div>';
				html += '<div class="taca-gen-grid">';
				mapFields.forEach(function (f) {
					html += '<p><label for="taca-map-' + f[0] + '"><strong>' + f[1] + '</strong></label>' +
						'<select id="taca-map-' + f[0] + '"><option value="-1">— tidak ada —</option>';
					d.headers.forEach(function (h, i) {
						html += '<option value="' + i + '"' + (d.guess[f[0]] === i ? ' selected' : '') + '>' + esc(h) + '</option>';
					});
					html += '</select></p>';
				});
				html += '</div>';
				html += '<p><label><strong>Jumlah baris pratinjau (maks 20)</strong></label> ' +
					'<input type="number" id="taca-excel-count" value="' + Math.min(10, d.total) + '" min="1" max="20"></p>';
				html += '<p><button type="button" class="button button-primary" id="taca-excel-preview-btn">Buat Pratinjau Pengantar AI</button></p>';
				html += '<div id="taca-excel-preview"></div>';
				$out.html(html);
			}).fail(function (x) { err($out, x, 'Unggahan gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});

	function previewRow(index, total, done) {
		var data = mapData();
		data.index = index;
		post('taca_excel_preview', data).done(function (r) {
			excelState.previews[index] = r.data;
			done(null, r.data);
		}).fail(function (x) {
			done((x.responseJSON && x.responseJSON.data && x.responseJSON.data.message) || 'Baris dilewati.', null);
		});
	}
	$(document).on('click', '#taca-excel-preview-btn', function () {
		var $btn = $(this), $out = $('#taca-excel-preview');
		var count = Math.max(1, Math.min(20, parseInt($('#taca-excel-count').val(), 10) || 10));
		count = Math.min(count, excelState.total);
		$btn.prop('disabled', true);
		excelState.previews = {};
		var i = 0, cards = '';
		loading($out, 'Membuat pratinjau baris 1 dari ' + count + '…');
		(function next() {
			if (i >= count) {
				$out.html(cards + '<p><button type="button" class="button button-primary" id="taca-excel-create-btn">Buat Draft Terpilih (anti-duplikat)</button></p><div id="taca-excel-created"></div>');
				$btn.prop('disabled', false);
				return;
			}
			loading($out, 'Membuat pratinjau baris ' + (i + 1) + ' dari ' + count + '…');
			previewRow(i, count, function (e, d) {
				if (e) {
					cards += '<div class="taca-status taca-status--err">Baris ' + (i + 1) + ': ' + esc(e) + '</div>';
				} else {
					cards += '<div class="taca-card taca-intel-card"><label class="taca-diff">' +
						'<input type="checkbox" class="taca-excel-pick" value="' + esc(d.index) + '"' + (d.duplicate ? ' disabled' : ' checked') + '> ' +
						'<strong>' + esc(d.title) + '</strong> ' + badge(d.source) +
						(d.duplicate ? ' <span class="taca-badge taca-badge--dup">Duplikat — dilewati</span>' : '') +
						'<span class="taca-diff-new">' + esc(d.intro_text) + '</span>' +
						'<span class="taca-diff-old">Meta: ' + esc(d.meta) + '</span></label></div>';
				}
				i++;
				next();
			});
		})();
	});
	$(document).on('click', '#taca-excel-create-btn', function () {
		var $btn = $(this), $out = $('#taca-excel-created');
		var picks = $('.taca-excel-pick:checked').map(function () { return parseInt(this.value, 10); }).get();
		if (!picks.length) { $out.html('<div class="taca-status taca-status--err">Pilih minimal satu baris.</div>'); return; }
		$btn.prop('disabled', true);
		var i = 0, lines = '';
		(function next() {
			if (i >= picks.length) {
				$out.html(lines);
				$btn.prop('disabled', false);
				return;
			}
			loading($out, 'Membuat draft ' + (i + 1) + ' dari ' + picks.length + '…');
			post('taca_excel_create', { index: picks[i] }).done(function (r) {
				lines += '<div class="taca-status taca-status--ok">Draft dibuat: <a href="' + esc(r.data.edit) + '">' + esc(r.data.title) + '</a></div>';
			}).fail(function (x) {
				lines += '<div class="taca-status taca-status--err">' +
					esc((x.responseJSON && x.responseJSON.data && x.responseJSON.data.message) || 'Gagal membuat draft.') + '</div>';
			}).always(function () { i++; next(); });
		})();
	});

	/* ---------- 5. DNA gaya ---------- */
	$('#taca-style-btn').on('click', function () {
		var $btn = $(this), $out = $('#taca-style-result');
		var ids = $('.taca-style-post:checked').map(function () { return this.value; }).get();
		if (ids.length < 2) {
			$out.html('<div class="taca-status taca-status--err">Pilih minimal 2 artikel contoh gaya.</div>');
			return;
		}
		$btn.prop('disabled', true);
		loading($out, 'Mempelajari gaya tulisan Anda…');
		post('taca_style_analyze', { post_ids: ids.slice(0, 5) }).done(function (r) {
			var d = r.data;
			$out.html('<p>' + badge(d.source) + '</p><div class="taca-card"><pre>' + esc(d.profile) + '</pre>' +
				'<p class="taca-note">Kalimat rata-rata ' + esc(d.metrics.avg_sentence) + ' kata · paragraf ' +
				esc(d.metrics.avg_paragraph) + ' kata · sapaan dominan “' + esc(d.metrics.sapaan) + '”.</p></div>' +
				'<div class="taca-status taca-status--ok">' + esc(d.message) + '</div>');
		}).fail(function (x) { err($out, x, 'Analisis gaya gagal.'); })
			.always(function () { $btn.prop('disabled', false); });
	});
	$('#taca-style-toggle').on('click', function () {
		post('taca_style_toggle', { do: 'toggle' }).done(function () { window.location.reload(); });
	});
	$('#taca-style-delete').on('click', function () {
		if (!window.confirm('Hapus profil DNA gaya?')) { return; }
		post('taca_style_toggle', { do: 'delete' }).done(function () { window.location.reload(); });
	});
})(jQuery);
