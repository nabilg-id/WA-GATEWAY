/* =============================================================================
   Halaman: WA Blast (1000+ Kontak) & Live Feedback Filter
   Split View:
     - Kiri  : Buat Kampanye Blast, Input Kontak (Manual/CSV/Excel), Jeda Anti-Ban (e.g. 1 Jam/kontak)
     - Kanan : Filter Kontak yang Balas / Feedback Masuk, Forward ke WA Pemilik Bot
   ========================================================================== */

const PageBlast = {
  title: 'WA Blast & Feedback Prospek',
  sub: 'Broadcast massal 1000+ kontak dan filter siapa saja yang membalas untuk diteruskan ke WA pemilik',

  currentCampaignId: null,

  async render() {
    const [devices, settings, campaignsRes, feedbacksRes] = await Promise.all([
      loadDevices(true),
      Api.settings().catch(function () { return {}; }),
      Api.blastCampaigns({ limit: 10 }).catch(function () { return { items: [] }; }),
      Api.blastFeedbacks({ limit: 50 }).catch(function () { return { items: [] }; })
    ]);

    const connected = connectedDevices();
    const ownerPhone = settings.OWNER_PHONE || '';
    const autoForward = (settings.FORWARD_FEEDBACK_ENABLED !== '0');

    // ----------------------------------------------------------- Container
    const container = el('div', { class: 'blast-page-wrap' });

    // Header Ringkasan Pengaturan Pemilik
    const ownerCard = el('div', { class: 'card', style: 'margin-bottom: 20px; border-left: 4px solid var(--accent);' }, [
      el('div', { style: 'display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;' }, [
        el('div', {}, [
          el('h4', { style: 'margin: 0 0 4px 0;', text: 'Nomor WA Pemilik (Admin / Closing Marketing)' }),
          el('div', { class: 'sub', text: 'Setiap kontak yang membalas broadcast akan otomatis diforward ke nomor ini agar marketing bisa langsung closing.' })
        ]),
        el('div', { style: 'display: flex; gap: 8px; align-items: center;' }, [
          el('input', {
            type: 'text',
            id: 'blastOwnerInput',
            value: ownerPhone,
            placeholder: '081234567890',
            style: 'width: 180px; padding: 6px 10px; font-size: 13px;'
          }),
          el('button', {
            class: 'btn btn-primary btn-sm',
            type: 'button',
            onclick: async function () {
              const val = $id('blastOwnerInput').value.trim();
              try {
                await Api.updateSettings({ OWNER_PHONE: val, FORWARD_FEEDBACK_ENABLED: '1' });
                Toast.ok('Nomor WA Pemilik berhasil disimpan!');
              } catch (e) {
                Toast.apiError(e);
              }
            }
          }, [icon('check', 13), 'Simpan Nomor'])
        ])
      ])
    ]);
    container.appendChild(ownerCard);

    // Split Layout Grid 2 Kolom
    const splitGrid = el('div', {
      style: 'display: grid; grid-template-columns: minmax(360px, 1.2fr) minmax(340px, 1.1fr); gap: 20px; align-items: start;'
    });

    // =========================================================================
    // KOLOM KIRI: FORM BROADCAST / BLAST & DAFTAR KAMPANYE
    // =========================================================================
    const leftCol = el('div', { class: 'blast-col-left' });

    // Device Select
    const devSelect = el('select', { id: 'blastDevice' });
    if (!connected.length) {
      devSelect.appendChild(el('option', { value: '', text: 'Tidak ada device terhubung' }));
    } else {
      connected.forEach(function (d) {
        devSelect.appendChild(el('option', {
          value: d.device_code,
          text: d.name + ' (' + (d.pretty_phone || d.device_code) + ')'
        }));
      });
    }

    // Jeda Preset Select
    const delaySelect = el('select', { id: 'blastDelayPreset' }, [
      el('option', { value: '3600-3600', text: 'Sangat Aman: 1 Jam per kontak (Rekomendasi Blast Besar)' }),
      el('option', { value: '1800-2400', text: 'Aman: 30 - 40 Menit per kontak' }),
      el('option', { value: '600-900',   text: 'Moderat: 10 - 15 Menit per kontak' }),
      el('option', { value: '120-300',   text: 'Cepat: 2 - 5 Menit per kontak' }),
      el('option', { value: '30-90',     text: 'Super Cepat: 30 - 90 Detik (Hati-hati ban)' })
    ]);

    // Template Dropdown
    const tplSelect = el('select', { id: 'blastTplSelect' }, [
      el('option', { value: '', text: '-- Pilih Template (Opsional) --' })
    ]);
    Api.templatePicker().then(function (res) {
      const items = res.items || res;
      if (Array.isArray(items)) {
        items.forEach(function (t) {
          tplSelect.appendChild(el('option', { value: t.id, text: t.name }));
        });
      }
    }).catch(function () {});

    tplSelect.addEventListener('change', async function () {
      if (!tplSelect.value) return;
      try {
        const t = await Api.template(tplSelect.value);
        if (t && t.content) {
          $id('blastMsgText').value = t.content;
        }
      } catch (e) {}
    });

    // Form Blast
    const blastForm = el('form', {
      id: 'formCreateBlast',
      onsubmit: function (e) {
        e.preventDefault();
        PageBlast.handleStartBlast();
      }
    }, [
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Nama Kampanye Broadcast' }),
        el('input', {
          type: 'text',
          id: 'blastName',
          placeholder: 'Contoh: Promo Flash Sale 1000 Kontak',
          required: true,
          value: 'Broadcast ' + new Date().toLocaleDateString('id-ID')
        })
      ]),
      el('div', { class: 'form-grid' }, [
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Device Pengirim *' }),
          devSelect
        ]),
        el('div', { class: 'form-row' }, [
          el('label', { text: 'Jeda Waktu Antar Kontak *' }),
          delaySelect
        ])
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Template Pesan' }),
        tplSelect
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Isi Pesan Broadcast *' }),
        el('textarea', {
          id: 'blastMsgText',
          placeholder: 'Halo {nama}, kami memiliki promo menarik...',
          style: 'height: 110px;',
          required: true
        }),
        el('div', { class: 'help', text: 'Variabel dinamis: {nama} untuk nama kontak, {nomor} untuk nomor telepon.' })
      ]),
      el('div', { class: 'form-row' }, [
        el('label', { text: 'Daftar Nomor Kontak (1000+ Kontak) *' }),
        el('textarea', {
          id: 'blastContactsText',
          placeholder: "Paste nomor per baris, contoh:\n081234567890, Budi\n085712345678, Ani\n082199998888",
          style: 'height: 120px; font-family: monospace; font-size: 12px;',
          required: true
        }),
        el('div', { class: 'help', text: 'Bisa paste langsung 1000 baris atau lebih. Format: nomor atau nomor, nama.' })
      ]),
      el('div', { style: 'margin-top: 15px;' }, [
        el('button', {
          class: 'btn btn-primary',
          type: 'submit',
          id: 'btnSubmitBlast',
          disabled: !connected.length
        }, [icon('send', 15), ' Mulai Jalankan WA Blast'])
      ])
    ]);

    const formCard = el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('div', {}, [
          el('h3', { text: '🚀 Jalankan Kampanye Blast' }),
          el('div', { class: 'sub', text: 'Kirim promosi ke 1000 kontak atau lebih dengan ritme aman anti-ban.' })
        ])
      ]),
      blastForm
    ]);
    leftCol.appendChild(formCard);

    // Tabel Riwayat Kampanye Blast
    const campCard = el('div', { class: 'card', style: 'margin-top: 20px;' }, [
      el('div', { class: 'card-head' }, [
        el('h3', { text: 'Riwayat Kampanye Blast' }),
        el('div', { class: 'spacer' }),
        el('button', {
          class: 'btn btn-sm',
          type: 'button',
          onclick: function () { PageBlast.reloadCampaigns(); }
        }, [icon('refresh', 13), ' Refresh'])
      ]),
      el('div', { id: 'campaignsTableWrap' }, PageBlast.renderCampaignsTable(campaignsRes.items || []))
    ]);
    leftCol.appendChild(campCard);

    // =========================================================================
    // KOLOM KANAN: LIVE FEEDBACK FILTER (SIAPA YG BALAS DARI KIRI)
    // =========================================================================
    const rightCol = el('div', { class: 'blast-col-right' });

    const feedbackCard = el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, [
        el('div', {}, [
          el('h3', { text: '🎯 Kontak yang Membalas (Feedback Masuk)' }),
          el('div', { class: 'sub', text: 'Otomatis memfilter siapa saja yang membalas pesan WA bot dari kiriman blast.' })
        ]),
        el('div', { class: 'spacer' }),
        el('button', {
          class: 'btn btn-sm',
          type: 'button',
          onclick: function () { PageBlast.reloadFeedbacks(); }
        }, [icon('refresh', 13), ' Cek Balasan'])
      ]),
      el('div', { id: 'feedbacksListWrap' }, PageBlast.renderFeedbacksList(feedbacksRes.items || []))
    ]);
    rightCol.appendChild(feedbackCard);

    splitGrid.appendChild(leftCol);
    splitGrid.appendChild(rightCol);
    container.appendChild(splitGrid);

    return {
      node: container,
      mount: function () {
        const stop = startPolling(function () {
          if (document.hidden) throw new Error('skip');
          return PageBlast.reloadFeedbacks();
        }, 8000);
        return stop;
      }
    };
  },

  // --------------------------------------------------------------------------
  // Render Tabel Kampanye
  // --------------------------------------------------------------------------
  renderCampaignsTable(items) {
    if (!items || !items.length) {
      return emptyState('Belum ada kampanye blast', 'Buat kampanye pertama Anda melalui formulir di atas.');
    }

    const tbody = el('tbody');
    items.forEach(function (c) {
      const tr = el('tr', {}, [
        el('td', {}, [
          el('strong', { text: c.name }),
          el('div', { class: 'sub', text: c.device_code + ' · ' + (c.created_at || '').substring(0, 16) })
        ]),
        el('td', { style: 'text-align:center;' }, [
          el('span', { class: 'badge badge-info', text: (c.total_contacts || 0) + ' kontak' })
        ]),
        el('td', { style: 'text-align:center;' }, [
          el('span', { class: 'badge badge-ok', text: (c.reply_actual || c.reply_count || 0) + ' balas' })
        ]),
        el('td', { style: 'text-align:right;' }, [
          el('button', {
            class: 'btn btn-sm',
            type: 'button',
            onclick: function () { PageBlast.showRecipientsModal(c.id, c.name); }
          }, 'Detail')
        ])
      ]);
      tbody.appendChild(tr);
    });

    return el('table', { class: 'table' }, [
      el('thead', {}, [
        el('tr', {}, [
          el('th', { text: 'Kampanye' }),
          el('th', { style: 'text-align:center;', text: 'Target' }),
          el('th', { style: 'text-align:center;', text: 'Respon' }),
          el('th', { style: 'text-align:right;', text: 'Aksi' })
        ])
      ]),
      tbody
    ]);
  },

  // --------------------------------------------------------------------------
  // Render Daftar Feedback Masuk (Kolom Kanan)
  // --------------------------------------------------------------------------
  renderFeedbacksList(items) {
    if (!items || !items.length) {
      return emptyState(
        'Belum ada yang membalas',
        'Ketika kontak penerima blast membalas WA bot, mereka akan otomatis muncul di sini dan diforward ke WA pemilik.'
      );
    }

    const listWrap = el('div', { style: 'display: flex; flex-direction: column; gap: 12px; margin-top: 10px;' });

    items.forEach(function (r) {
      const phone = r.phone || '';
      const name = r.name || 'Prospek';
      const reply = r.last_reply_text || '(Pesan kosong/media)';
      const time = (r.first_reply_at || r.updated_at || '').substring(11, 16);
      const isFwd = !!r.forwarded_to_owner;

      const itemCard = el('div', {
        style: 'border: 1px solid var(--border); border-radius: 8px; padding: 12px; background: var(--bg-card); display: flex; flex-direction: column; gap: 8px;'
      }, [
        el('div', { style: 'display: flex; justify-content: space-between; align-items: flex-start;' }, [
          el('div', {}, [
            el('strong', { style: 'font-size: 14px; color: var(--text-heading);', text: name }),
            el('span', { class: 'sub', style: 'margin-left: 6px;', text: '+' + phone })
          ]),
          el('div', { style: 'display: flex; align-items: center; gap: 6px;' }, [
            el('span', { class: 'sub', text: time }),
            isFwd
              ? el('span', { class: 'badge badge-ok', style: 'font-size: 11px;', text: 'Forwarded ✓' })
              : el('span', { class: 'badge badge-warn', style: 'font-size: 11px;', text: 'Belum Forward' })
          ])
        ]),

        // Isi Chat Balasan
        el('div', {
          style: 'background: var(--bg-input); padding: 8px 12px; border-radius: 6px; font-size: 13px; color: var(--text); border-left: 3px solid #25D366;'
        }, [
          el('div', { style: 'font-style: italic;', text: '"' + reply + '"' })
        ]),

        // Aksi Marketing: Tombol Chat Langsung via wa.me & Tombol Kirim Ulang Forward
        el('div', { style: 'display: flex; justify-content: space-between; align-items: center; margin-top: 4px;' }, [
          el('span', { class: 'sub', style: 'font-size: 11px;', text: 'Kampanye: ' + (r.campaign_name || '-') }),
          el('div', { style: 'display: flex; gap: 6px;' }, [
            el('button', {
              class: 'btn btn-sm',
              type: 'button',
              title: 'Kirim ulang notifikasi ke WA Pemilik',
              onclick: async function () {
                try {
                  await Api.forwardBlastFeedback(r.id);
                  Toast.ok('Berhasil diteruskan ke WA Pemilik!');
                  PageBlast.reloadFeedbacks();
                } catch (e) {
                  Toast.apiError(e);
                }
              }
            }, [icon('send', 12), ' Fwd']),
            el('a', {
              class: 'btn btn-primary btn-sm',
              href: 'https://wa.me/' + phone,
              target: '_blank',
              style: 'text-decoration: none;'
            }, [icon('chat', 13), ' Balas Chat (wa.me)'])
          ])
        ])
      ]);

      listWrap.appendChild(itemCard);
    });

    return listWrap;
  },

  // --------------------------------------------------------------------------
  // Handle Submit Form Blast
  // --------------------------------------------------------------------------
  async handleStartBlast() {
    const name = $id('blastName').value.trim();
    const deviceCode = $id('blastDevice').value;
    const msg = $id('blastMsgText').value.trim();
    const contactsRaw = $id('blastContactsText').value.trim();
    const delayParts = ($id('blastDelayPreset').value || '60-120').split('-');
    const delayMin = parseInt(delayParts[0], 10) || 60;
    const delayMax = parseInt(delayParts[1], 10) || 120;

    if (!deviceCode) {
      Toast.warn('Pilih device pengirim yang Connected.');
      return;
    }
    if (!contactsRaw) {
      Toast.warn('Masukkan daftar nomor kontak.');
      return;
    }

    // Parsing baris kontak
    const lines = contactsRaw.split('\n');
    const recipients = [];
    lines.forEach(function (l) {
      const line = l.trim();
      if (!line) return;
      const parts = line.split(',');
      const phone = (parts[0] || '').trim();
      const contactName = (parts[1] || '').trim();
      if (phone) {
        recipients.push({ phone: phone, name: contactName });
      }
    });

    if (!recipients.length) {
      Toast.warn('Tidak ada nomor telepon valid yang ditemukan.');
      return;
    }

    const btn = $id('btnSubmitBlast');
    btn.disabled = true;
    btn.textContent = 'Memproses ' + recipients.length + ' kontak...';

    try {
      const res = await Api.createBlastCampaign({
        name: name,
        device_code: deviceCode,
        message: msg,
        delay_min_sec: delayMin,
        delay_max_sec: delayMax,
        recipients: recipients
      });

      Toast.ok('Kampanye "' + res.name + '" berhasil dimulai dengan ' + res.total_contacts + ' kontak!');
      $id('blastContactsText').value = '';
      PageBlast.reloadCampaigns();
    } catch (e) {
      Toast.apiError(e);
    } finally {
      btn.disabled = false;
      btn.innerHTML = icon('send', 15) + ' Mulai Jalankan WA Blast';
    }
  },

  async reloadCampaigns() {
    try {
      const res = await Api.blastCampaigns({ limit: 10 });
      const wrap = $id('campaignsTableWrap');
      if (wrap) {
        wrap.innerHTML = '';
        wrap.appendChild(PageBlast.renderCampaignsTable(res.items || []));
      }
    } catch (e) {}
  },

  async reloadFeedbacks() {
    try {
      const res = await Api.blastFeedbacks({ limit: 50 });
      const wrap = $id('feedbacksListWrap');
      if (wrap) {
        wrap.innerHTML = '';
        wrap.appendChild(PageBlast.renderFeedbacksList(res.items || []));
      }
      // Update badge sidebar jika ada balasan baru
      const badge = $id('blastBadge');
      if (badge && res.total > 0) {
        badge.textContent = res.total;
        badge.style.display = 'inline-flex';
      }
    } catch (e) {}
  },

  async showRecipientsModal(campaignId, campaignName) {
    try {
      const res = await Api.blastRecipients(campaignId, { limit: 100 });
      const items = res.items || [];

      const rows = items.map(function (r) {
        const statusBadge = r.has_replied
          ? '<span class="badge badge-ok">Membalas</span>'
          : (r.status === 'sent' ? '<span class="badge badge-info">Terkirim</span>' : '<span class="badge badge-warn">Menunggu</span>');

        return '<tr>' +
          '<td>' + (r.name ? '<strong>' + r.name + '</strong><br>' : '') + r.phone + '</td>' +
          '<td>' + (r.scheduled_at || '-').substring(0, 16) + '</td>' +
          '<td>' + statusBadge + '</td>' +
          '<td>' + (r.last_reply_text ? '<em style="font-size:12px;">' + r.last_reply_text + '</em>' : '-') + '</td>' +
          '</tr>';
      }).join('');

      const tableHtml = '<table class="table" style="font-size:13px;">' +
        '<thead><tr><th>Kontak</th><th>Jadwal Kirim</th><th>Status</th><th>Balasan</th></tr></thead>' +
        '<tbody>' + (rows || '<tr><td colspan="4" style="text-align:center;">Belum ada data</td></tr>') + '</tbody>' +
        '</table>';

      alertDialog({
        title: 'Target Kontak: ' + campaignName,
        body: '<div style="max-height: 400px; overflow-y: auto;">' + tableHtml + '</div>'
      });
    } catch (e) {
      Toast.apiError(e);
    }
  }
};
