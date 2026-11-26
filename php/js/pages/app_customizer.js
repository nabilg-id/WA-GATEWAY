/* =============================================================================
   Halaman App Customizer (Kustomisasi Tampilan Mobile App)
   Khusus role Super Admin
   ========================================================================== */

const PageAppCustomizer = {
  title: 'Tampilan Mobile App',
  sub: 'Ubah Banner Header & Icon Menu Aplikasi Android / iOS',
  config: { banner_url: null, menus: [] },

  defaultMenus: [
    { route: '/devices', defaultTitle: 'Devices', defaultColor: '#10b981', desc: 'Menu perangkat WhatsApp' },
    { route: '/kirim', defaultTitle: 'WA Sender', defaultColor: '#0ea5e9', desc: 'Menu kirim pesan cepat' },
    { route: '/blast', defaultTitle: 'Blast & Schedule', defaultColor: '#f59e0b', desc: 'Menu kampanye pesan massal' },
    { route: '/bot', defaultTitle: 'Bot Auto Reply', defaultColor: '#8b5cf6', desc: 'Menu chatbot & AI Auto-reply' },
    { route: '/contacts', defaultTitle: 'Contacts', defaultColor: '#ec4899', desc: 'Menu buku kontak & grup' },
    { route: '/laporan', defaultTitle: 'Reports', defaultColor: '#6366f1', desc: 'Menu laporan pesan & statistik' },
  ],

  render: function () {
    setHeadActions(null);

    const container = el('div', { class: 'page-app-customizer' }, [
      // Card Informasi
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('div', { style: 'display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;' }, [
          el('div', {}, [
            el('h3', { style: 'margin:0 0 0.25rem 0; font-size:1.1rem; font-weight:700; color:var(--text);', text: 'Kustomisasi Tampilan Mobile App' }),
            el('p', {
              style: 'margin:0; font-size:0.875rem; color:var(--text-3);',
              text: 'Atur banner promosi dan icon menu pada aplikasi Flutter Mobile App secara real-time langsung dari panel Superadmin.'
            })
          ]),
          el('button', {
            class: 'btn btn-secondary',
            type: 'button',
            onclick: function () { PageAppCustomizer.loadData(); }
          }, [icon('refresh-cw', 15), ' Refresh Data'])
        ])
      ]),

      // Section 1: Home Banner Card
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('h4', { style: 'margin:0 0 0.5rem 0; font-size:1.05rem; font-weight:700; color:var(--text);', text: '1. Banner Header Mobile App (Card Atas)' }),
        el('p', {
          style: 'margin:0 0 1.25rem 0; font-size:0.85rem; color:var(--text-3);',
          text: 'Rekomendasi rasio banner 16:9 atau 2:1 (contoh: 1200x600 px). Teks ucapan salam & status gateway di mobile app akan otomatis ditampilkan sebagai overlay semi-transparan yang elegan di atas gambar banner.'
        }),

        el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1.5rem; align-items:start;' }, [
          // Preview Box
          el('div', {
            id: 'bannerPreviewWrapper',
            style: 'border:2px dashed var(--border-2); border-radius:14px; overflow:hidden; background:var(--surface-3); min-height:180px; display:flex; flex-direction:column; align-items:center; justify-content:center; position:relative;'
          }, [
            el('div', { id: 'bannerEmptyState', style: 'text-align:center; padding:1.5rem;' }, [
              el('div', { style: 'font-size:2.5rem; margin-bottom:0.5rem;', text: '🖼️' }),
              el('div', { style: 'font-weight:600; font-size:0.9rem; color:var(--text);', text: 'Menggunakan Background Default' }),
              el('div', { style: 'font-size:0.8rem; color:var(--text-3); margin-top:4px;', text: 'Gradient Hijau Standar WA-Blast' })
            ]),
            el('img', {
              id: 'bannerPreviewImg',
              src: '',
              alt: 'Preview Banner',
              style: 'width:100%; height:auto; max-height:240px; object-fit:cover; display:none; border-radius:12px;'
            })
          ]),

          // Form Upload Box
          el('div', { style: 'display:flex; flex-direction:column; gap:1rem;' }, [
            el('div', {}, [
              el('label', { class: 'label', style: 'display:block; margin-bottom:0.4rem; font-weight:600; font-size:0.85rem; color:var(--text);', text: 'Pilih File Banner (JPG, PNG, WEBP maks 5MB)' }),
              el('input', {
                type: 'file',
                id: 'inputBannerFile',
                class: 'input',
                accept: 'image/jpeg,image/png,image/webp',
                style: 'width:100%; padding:8px;'
              })
            ]),
            el('div', { style: 'display:flex; gap:0.5rem; flex-wrap:wrap;' }, [
              el('button', {
                class: 'btn btn-primary',
                id: 'btnUploadBanner',
                type: 'button',
                onclick: function () { PageAppCustomizer.handleUploadBanner(); }
              }, [icon('upload', 15), ' Upload Banner']),
              el('button', {
                class: 'btn btn-danger',
                id: 'btnResetBanner',
                type: 'button',
                onclick: function () { PageAppCustomizer.handleResetBanner(); }
              }, [icon('trash-2', 15), ' Kembalikan ke Default'])
            ])
          ])
        ])
      ]),

      // Section 2: 6 Menu Icons Grid
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('h4', { style: 'margin:0 0 0.5rem 0; font-size:1.05rem; font-weight:700; color:var(--text);', text: '2. Ikon & Label 6 Menu Mobile App' }),
        el('p', {
          style: 'margin:0 0 1.25rem 0; font-size:0.85rem; color:var(--text-3);',
          text: 'Kustomisasi ikon dan label menu aplikasi. Disarankan mengunggah gambar icon PNG transparan (contoh: 128x128 px).'
        }),

        el('div', {
          id: 'menuCustomizerGrid',
          style: 'display:grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap:1.25rem;'
        }, [
          el('div', { style: 'padding:2rem; text-align:center; color:var(--text-3);', text: 'Memuat konfigurasi menu...' })
        ])
      ]),

      // Section 3: App Version & Force/Soft Update Checker
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('div', { style: 'display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;' }, [
          el('div', {}, [
            el('h4', { style: 'margin:0 0 0.25rem 0; font-size:1.05rem; font-weight:700; color:var(--text);', text: '3. Pengaturan Update Versi Mobile App (Play Store & OTA)' }),
            el('p', {
              style: 'margin:0; font-size:0.85rem; color:var(--text-3);',
              text: 'Kendalikan Force Update (wajib update) & Soft Update (opsional) pengguna mobile app dari jarak jauh.'
            })
          ]),
          el('label', { style: 'display:inline-flex; align-items:center; gap:0.5rem; cursor:pointer; font-weight:600; font-size:0.9rem; color:var(--text); background:var(--surface-3); padding:6px 12px; border-radius:8px; border:1px solid var(--border);' }, [
            el('input', {
              type: 'checkbox',
              id: 'inputUpdateEnabled',
              style: 'width:18px; height:18px; cursor:pointer;'
            }),
            'Aktifkan Fitur Pengecekan Update'
          ])
        ]),

        // Callout Panduan Superadmin
        el('div', {
          style: 'background:var(--surface-2); border-left:4px solid var(--primary); padding:1rem; border-radius:8px; margin-bottom:1.5rem; font-size:0.85rem; color:var(--text); line-height:1.5;'
        }, [
          el('div', { style: 'font-weight:700; margin-bottom:0.4rem; color:var(--text);' }, [
            icon('info', 16), ' Panduan Singkat untuk Super Admin:'
          ]),
          el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1rem; margin-top:0.5rem;' }, [
            el('div', { style: 'background:var(--surface); padding:0.75rem; border-radius:6px; border:1px solid var(--border);' }, [
              el('span', { class: 'badge badge-ok', style: 'font-size:11px; margin-bottom:4px; display:inline-block;', text: '🟢 Soft Update (Opsional)' }),
              el('div', { style: 'font-size:0.8rem; color:var(--text-3);', text: 'Ditentukan oleh "Versi Rilis Terbaru". Jika aplikasi user di bawah versi ini (tapi masih di atas versi minimum), user melihat dialog info update tapi MASIH BISA menekan tombol "Nanti Saja". Cocok untuk rilis fitur baru minor.' })
            ]),
            el('div', { style: 'background:var(--surface); padding:0.75rem; border-radius:6px; border:1px solid var(--border);' }, [
              el('span', { class: 'badge badge-danger', style: 'font-size:11px; margin-bottom:4px; display:inline-block; background:rgba(239,68,68,0.15); color:#ef4444;', text: '🔴 Force Update (Wajib)' }),
              el('div', { style: 'font-size:0.8rem; color:var(--text-3);', text: 'Ditentukan oleh "Versi Minimum yang Didukung". Jika aplikasi user di bawah versi ini, aplikasi TERKUNCI dan TIDAK BISA DIPAKAI sampai user klik "Update Sekarang". Cocok untuk perubahan API besar atau bug krusial.' })
            ])
          ])
        ]),

        // Grid Input Versi
        el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap:1.25rem; margin-bottom:1.25rem;' }, [
          // Versi Terbaru (Soft Update)
          el('div', { style: 'background:var(--surface-3); padding:1rem; border-radius:10px; border:1px solid var(--border);' }, [
            el('div', { style: 'display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem;' }, [
              el('label', { style: 'font-size:0.85rem; font-weight:700; color:var(--text);', text: '1. Versi Rilis Terbaru (Latest Version)' }),
              el('span', { class: 'badge badge-ok', style: 'font-size:10px;', text: 'Soft Update' })
            ]),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputLatestVersion',
              placeholder: 'Contoh: 1.0.1',
              style: 'width:100%; font-weight:600; font-size:1rem;'
            }),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3); margin-top:6px; line-height:1.4;', text: '💡 Masukkan versi build terbaru aplikasi (contoh: 1.0.1). Pengguna versi lama akan ditawari update dengan tombol "Update" dan "Nanti Saja".' })
          ]),

          // Versi Minimum (Force Update)
          el('div', { style: 'background:var(--surface-3); padding:1rem; border-radius:10px; border:1px solid var(--border);' }, [
            el('div', { style: 'display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem;' }, [
              el('label', { style: 'font-size:0.85rem; font-weight:700; color:var(--text);', text: '2. Versi Minimum Didukung (Minimum Version)' }),
              el('span', { class: 'badge', style: 'font-size:10px; background:rgba(239,68,68,0.15); color:#ef4444; border:1px solid rgba(239,68,68,0.3);', text: 'Force Update' })
            ]),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputMinVersion',
              placeholder: 'Contoh: 1.0.0',
              style: 'width:100%; font-weight:600; font-size:1rem;'
            }),
            el('div', { style: 'font-size:0.75rem; color:#ef4444; margin-top:6px; line-height:1.4;', text: '⚠️ Pengguna dengan versi LEBIH RENDAH dari angka ini WAJIB UPDATE (tidak bisa masuk ke aplikasi sebelum update).' })
          ])
        ]),

        // Download URL & Dialog Details
        el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1.25rem; margin-bottom:1.25rem;' }, [
          // Download URL
          el('div', { style: 'grid-column: 1 / -1;' }, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '3. Tautan Unduhan / Update URL' }),
            el('input', {
              type: 'url',
              class: 'input',
              id: 'inputUpdateUrl',
              placeholder: 'https://wablast.mikro.co.id/app/ atau link Google Play Store resmi',
              style: 'width:100%;'
            }),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3); margin-top:4px;', text: '📌 URL yang akan dibuka di browser / Google Play Store saat user mengklik tombol "Update Sekarang" di HP.' })
          ]),

          // Judul Dialog ID & EN
          el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1rem; grid-column: 1 / -1;' }, [
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Judul Pembaruan (Indonesia)' }),
              el('input', {
                type: 'text',
                class: 'input',
                id: 'inputUpdateTitleId',
                placeholder: 'Contoh: Pembaruan Aplikasi Tersedia',
                style: 'width:100%;'
              })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Update Title (English)' }),
              el('input', {
                type: 'text',
                class: 'input',
                id: 'inputUpdateTitleEn',
                placeholder: 'Kosongkan jika ingin memakai teks bawaan bahasa Inggris',
                style: 'width:100%;'
              })
            ])
          ]),

          // Catatan Rilis ID & EN
          el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1rem; grid-column: 1 / -1;' }, [
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Catatan Rilis (Indonesia)' }),
              el('textarea', {
                class: 'input',
                id: 'inputUpdateNotesId',
                rows: '3',
                placeholder: 'Contoh:\n• Peningkatan kecepatan blast WhatsApp\n• Perbaikan stabilitas koneksi',
                style: 'width:100%; resize:vertical; font-family:inherit;'
              })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Release Notes (English)' }),
              el('textarea', {
                class: 'input',
                id: 'inputUpdateNotesEn',
                rows: '3',
                placeholder: 'Kosongkan jika ingin memakai catatan bawaan / kosong',
                style: 'width:100%; resize:vertical; font-family:inherit;'
              })
            ])
          ])
        ]),

        el('div', { style: 'display:flex; justify-content:flex-end; padding-top:0.5rem; border-top:1px solid var(--border);' }, [
          el('button', {
            class: 'btn btn-primary',
            id: 'btnSaveVersionSettings',
            type: 'button',
            onclick: function () { PageAppCustomizer.handleSaveVersionSettings(); }
          }, [icon('check', 15), ' Simpan Pengaturan Update'])
        ])
      ]),

      // Section 4: In-App Announcement & Promo Popup
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('div', { style: 'display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;' }, [
          el('div', {}, [
            el('h4', { style: 'margin:0 0 0.25rem 0; font-size:1.05rem; font-weight:700; color:var(--text);', text: '4. Pop-up Pengumuman & Promo Mobile App (In-App Broadcast)' }),
            el('p', {
              style: 'margin:0; font-size:0.85rem; color:var(--text-3);',
              text: 'Siarkan dialog pop-up promosi / pengumuman visual ke seluruh pengguna aplikasi mobile secara otomatis.'
            })
          ]),
          el('label', { style: 'display:inline-flex; align-items:center; gap:0.5rem; cursor:pointer; font-weight:600; font-size:0.9rem; color:var(--text); background:var(--surface-3); padding:6px 12px; border-radius:8px; border:1px solid var(--border);' }, [
            el('input', {
              type: 'checkbox',
              id: 'inputPopupEnabled',
              style: 'width:18px; height:18px; cursor:pointer;'
            }),
            'Aktifkan Pop-up Pengumuman'
          ])
        ]),

        // Callout Info Smart Frequency Tracking
        el('div', {
          style: 'background:var(--surface-2); border-left:4px solid #8b5cf6; padding:0.85rem 1rem; border-radius:8px; margin-bottom:1.5rem; font-size:0.825rem; color:var(--text-3); line-height:1.5;'
        }, [
          el('span', { style: 'color:var(--text); font-weight:600;', text: '💡 Fitur Smart Frequency Tracking: ' }),
          'Pengguna hanya akan melihat pop-up ini sebanyak ',
          el('strong', { style: 'color:var(--text);', text: '1 kali saja' }),
          ' per materi pengumuman agar tidak mengganggu kenyamanan. Setiap kali Anda menekan "Simpan Pengaturan Pop-up" dengan judul/gambar baru, sistem otomatis menyiarkannya kembali ke semua pengguna.'
        ]),

        el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1.5rem; align-items:start; margin-bottom:1.25rem;' }, [
          // Preview Box Poster Popup
          el('div', {
            style: 'border:2px dashed var(--border-2); border-radius:14px; overflow:hidden; background:var(--surface-3); min-height:180px; display:flex; flex-direction:column; align-items:center; justify-content:center; position:relative;'
          }, [
            el('div', { id: 'popupEmptyState', style: 'text-align:center; padding:1.5rem;' }, [
              el('div', { style: 'font-size:2.5rem; margin-bottom:0.5rem;', text: '📢' }),
              el('div', { style: 'font-weight:600; font-size:0.9rem; color:var(--text);', text: 'Tanpa Gambar Poster' }),
              el('div', { style: 'font-size:0.8rem; color:var(--text-3); margin-top:4px;', text: 'Pop-up akan tampil dalam format teks murni yang elegan' })
            ]),
            el('img', {
              id: 'popupPreviewImg',
              src: '',
              alt: 'Preview Poster Promo',
              style: 'width:100%; height:auto; max-height:220px; object-fit:cover; display:none; border-radius:12px;'
            })
          ]),

          // Form Upload Box
          el('div', { style: 'display:flex; flex-direction:column; gap:0.75rem;' }, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text);', text: 'Unggah Gambar Poster Promo (Opsional)' }),
            el('input', {
              type: 'file',
              id: 'inputPopupImage',
              class: 'input',
              accept: 'image/jpeg,image/png,image/webp',
              style: 'width:100%; padding:6px;'
            }),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3);', text: 'Format: JPG, PNG, atau WEBP maks 5MB. Rasio 16:9 disarankan.' }),
            el('div', {}, [
              el('button', {
                class: 'btn btn-ghost btn-sm',
                id: 'btnDeletePopupImage',
                type: 'button',
                style: 'display:none; color:var(--danger);',
                onclick: function () { PageAppCustomizer.handleDeletePopupImage(); }
              }, [icon('trash-2', 13), ' Hapus Gambar Poster'])
            ])
          ])
        ]),

        // Detail Teks & Tombol Aksi (Bilingual ID & EN)
        el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1.25rem; margin-bottom:1.25rem;' }, [
          // Judul Popup ID & EN
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Judul Pengumuman (Indonesia)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputPopupTitleId',
              placeholder: 'Contoh: Promo Spesial Diskon 50%!',
              style: 'width:100%;'
            })
          ]),
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Announcement Title (English)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputPopupTitleEn',
              placeholder: 'Kosongkan jika ingin memakai teks bawaan bahasa Inggris',
              style: 'width:100%;'
            })
          ]),

          // Tombol CTA ID & EN
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Teks Tombol Aksi (Indonesia)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputPopupBtnTextId',
              placeholder: 'Default: Lihat Info',
              style: 'width:100%;'
            })
          ]),
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Action Button Text (English)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputPopupBtnTextEn',
              placeholder: 'Kosongkan jika ingin memakai teks bawaan (View Info)',
              style: 'width:100%;'
            })
          ]),

          // Link URL Aksi
          el('div', { style: 'grid-column: 1 / -1;' }, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: 'Link Tujuan Tombol Aksi (URL Web / Link Chat WA)' }),
            el('input', {
              type: 'url',
              class: 'input',
              id: 'inputPopupBtnUrl',
              placeholder: 'Contoh: https://wa.me/6281234567890?text=Halo%20Admin%20saya%20mau%20promo',
              style: 'width:100%;'
            }),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3); margin-top:4px;', text: '📌 Masukkan link halaman checkout atau link WhatsApp CS. Pengguna akan langsung diarahkan ke sana saat tombol diklik.' })
          ]),

          // Pesan Lengkap ID & EN
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Isi Pesan (Indonesia)' }),
            el('textarea', {
              class: 'input',
              id: 'inputPopupMessageId',
              rows: '3',
              placeholder: 'Tuliskan deskripsi promo atau pengumuman lengkap di sini...',
              style: 'width:100%; resize:vertical; font-family:inherit;'
            })
          ]),
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Announcement Message (English)' }),
            el('textarea', {
              class: 'input',
              id: 'inputPopupMessageEn',
              rows: '3',
              placeholder: 'Kosongkan jika ingin memakai pesan bawaan bahasa Inggris',
              style: 'width:100%; resize:vertical; font-family:inherit;'
            })
          ])
        ]),

        el('div', { style: 'display:flex; justify-content:flex-end; padding-top:0.5rem; border-top:1px solid var(--border);' }, [
          el('button', {
            class: 'btn btn-primary',
            id: 'btnSavePopupSettings',
            type: 'button',
            onclick: function () { PageAppCustomizer.handleSavePopupSettings(); }
          }, [icon('check', 15), ' Simpan Pengaturan Pop-up'])
        ])
      ]),

      // Section 5: Maintenance Mode Mobile App
      el('div', { class: 'card', style: 'margin-bottom: 1.5rem;' }, [
        el('div', { style: 'display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;' }, [
          el('div', {}, [
            el('h4', { style: 'margin:0 0 0.25rem 0; font-size:1.05rem; font-weight:700; color:var(--text);', text: '5. Mode Pemeliharaan (Maintenance Mode) Mobile App' }),
            el('p', {
              style: 'margin:0; font-size:0.85rem; color:var(--text-3);',
              text: 'Kunci sementara akses aplikasi mobile untuk pengguna umum saat perbaikan server / database berlangsung.'
            })
          ]),
          el('label', { style: 'display:inline-flex; align-items:center; gap:0.5rem; cursor:pointer; font-weight:600; font-size:0.9rem; color:var(--text); background:var(--surface-3); padding:6px 12px; border-radius:8px; border:1px solid var(--border);' }, [
            el('input', {
              type: 'checkbox',
              id: 'inputMaintenanceEnabled',
              style: 'width:18px; height:18px; cursor:pointer;'
            }),
            'Aktifkan Mode Maintenance'
          ])
        ]),

        // Callout Penjelasan Whitelist Superadmin
        el('div', {
          style: 'background:var(--surface-2); border-left:4px solid #f59e0b; padding:0.85rem 1rem; border-radius:8px; margin-bottom:1.5rem; font-size:0.825rem; color:var(--text-3); line-height:1.5;'
        }, [
          el('span', { style: 'color:var(--text); font-weight:600;', text: '🛡️ Whitelist Super Admin: ' }),
          'Saat mode ini aktif, pengguna umum (Free/Pro/CS) akan melihat ',
          el('strong', { style: 'color:var(--text);', text: 'Layar Penuh Pemeliharaan' }),
          ' dan tidak bisa mengakses fitur. Namun, akun ',
          el('strong', { style: 'color:var(--text);', text: 'Super Admin' }),
          ' tetap bisa masuk dan menggunakan aplikasi seperti biasa untuk keperluan pengetesan teknis.'
        ]),

        el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1.25rem; margin-bottom:1.25rem;' }, [
          // Judul Maintenance ID
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Judul Halaman Pemeliharaan (Indonesia)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputMaintenanceTitleId',
              placeholder: 'Contoh: Server Sedang Dalam Pemeliharaan',
              style: 'width:100%;'
            })
          ]),

          // Judul Maintenance EN
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Maintenance Title (English)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputMaintenanceTitleEn',
              placeholder: 'Contoh: Server Under Maintenance (kosongkan jika pakai teks bawaan)',
              style: 'width:100%;'
            })
          ]),

          // Pesan Penjelasan ID
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇮🇩 Pesan Penjelasan (Indonesia)' }),
            el('textarea', {
              class: 'input',
              id: 'inputMaintenanceMessageId',
              rows: '3',
              placeholder: 'Contoh: Kami sedang melakukan peningkatan performa dan stabilitas server. Mohon tunggu beberapa saat.',
              style: 'width:100%; resize:vertical; font-family:inherit;'
            })
          ]),

          // Pesan Penjelasan EN
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: '🇬🇧 Maintenance Message (English)' }),
            el('textarea', {
              class: 'input',
              id: 'inputMaintenanceMessageEn',
              rows: '3',
              placeholder: 'Contoh: We are currently improving server performance and stability.',
              style: 'width:100%; resize:vertical; font-family:inherit;'
            })
          ]),

          // Estimasi Selesai (Until)
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: 'Perkiraan Waktu Selesai (Opsional)' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputMaintenanceUntil',
              placeholder: 'Contoh: Perkiraan selesai pukul 14:00 WIB',
              style: 'width:100%;'
            })
          ]),

          // Link Kontak / Bantuan Darurat
          el('div', {}, [
            el('label', { style: 'display:block; font-size:0.85rem; font-weight:700; color:var(--text); margin-bottom:0.35rem;', text: 'Tautan Bantuan Darurat (WhatsApp Admin)' }),
            el('input', {
              type: 'url',
              class: 'input',
              id: 'inputMaintenanceContactUrl',
              placeholder: 'Contoh: https://wa.me/6281234567890?text=Halo%20Admin%20terkait%20maintenance',
              style: 'width:100%;'
            }),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3); margin-top:4px;', text: 'Pengguna dapat menghubungi admin jika membutuhkan bantuan mendesak.' })
          ]),

          // Catatan Changelog Pasca-Maintenance (Otomatis Popup saat Selesai)
          el('div', { style: 'grid-column: 1 / -1; background:var(--bg-card); padding:1rem; border-radius:12px; border:1px dashed var(--border);' }, [
            el('div', { style: 'display:flex; align-items:center; gap:0.5rem; margin-bottom:0.35rem;' }, [
              el('span', { style: 'font-size:1.1rem;', text: '📢' }),
              el('label', { style: 'font-size:0.85rem; font-weight:700; color:var(--text); margin:0;', text: 'Catatan Changelog Pasca-Maintenance (Opsional)' }),
              el('span', { class: 'badge', style: 'font-size:0.7rem; background:rgba(16, 185, 129, 0.15); color:#10b981;', text: 'Auto Popup' })
            ]),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3); margin-bottom:0.6rem;', text: 'Jika diisi, begitu Anda menonaktifkan maintenance dan menyimpan, sistem akan OTOMATIS memunculkan pop-up modal di HP user: "Apa yang baru setelah maintenance ini?". Kosongkan jika tidak ingin memunculkan pop-up.' }),
            el('textarea', {
              class: 'input',
              id: 'inputMaintenanceChangelog',
              rows: '3',
              placeholder: 'Contoh:\n- Peningkatan kecepatan pengiriman blast 2x lipat\n- Perbaikan filter kategori kontak\n- Peningkatan stabilitas koneksi gateway',
              style: 'width:100%; resize:vertical; font-family:inherit;'
            })
          ])
        ]),

        el('div', { style: 'display:flex; justify-content:flex-end; padding-top:0.5rem; border-top:1px solid var(--border);' }, [
          el('button', {
            class: 'btn btn-primary',
            id: 'btnSaveMaintenanceSettings',
            type: 'button',
            onclick: function () { PageAppCustomizer.handleSaveMaintenanceSettings(); }
          }, [icon('check', 15), ' Simpan Pengaturan Maintenance'])
        ])
      ]),

      // Section 6: Kustomisasi Pendaftaran & Onboarding (Bilingual ID/EN)
      el('div', { class: 'card', style: 'padding:1.5rem; margin-bottom:1.5rem;' }, [
        el('div', { style: 'display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1.25rem;' }, [
          el('div', {}, [
            el('h4', { style: 'margin:0 0 0.25rem 0; font-size:1.05rem; font-weight:700; color:var(--text);' }, [
              icon('user', 18), ' 6. Kustomisasi Pendaftaran & Onboarding (Bilingual)'
            ]),
            el('p', { style: 'margin:0; font-size:0.85rem; color:var(--text-3);' },
              'Atur teks banner promo pendaftaran dan pesan sambutan onboarding untuk user baru dalam Bahasa Indonesia (ID) & Inggris (EN). Layar login tetap standar.'
            )
          ])
        ]),

        // Sub-section A: Banner Promo di Layar Pendaftaran
        el('div', { style: 'background:var(--bg-card); padding:1.25rem; border-radius:14px; border:1px solid var(--border); margin-bottom:1.25rem;' }, [
          el('div', { style: 'display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;' }, [
            el('div', {}, [
              el('div', { style: 'font-weight:700; font-size:0.95rem; color:var(--text);' }, 'Banner Promo Layar Pendaftaran (/register)'),
              el('div', { style: 'font-size:0.75rem; color:var(--text-3);' }, 'Menampilkan kotak informasi benefit/promo di atas formulir pendaftaran.')
            ]),
            el('label', { class: 'switch', style: 'margin:0;' }, [
              el('input', { type: 'checkbox', id: 'inputRegBannerEnabled' }),
              el('span', { class: 'slider' })
            ])
          ]),

          el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1rem;' }, [
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇮🇩 Judul Banner (Indonesia)' }),
              el('input', { type: 'text', class: 'input', id: 'inputRegTitleId', placeholder: 'Contoh: Daftar & Dapatkan Akun Free', style: 'width:100%;' })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇬🇧 Banner Title (English)' }),
              el('input', { type: 'text', class: 'input', id: 'inputRegTitleEn', placeholder: 'Kosongkan jika ingin memakai teks bawaan bahasa Inggris', style: 'width:100%;' })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇮🇩 Deskripsi / Benefit (Indonesia)' }),
              el('textarea', { class: 'input', id: 'inputRegDescId', rows: '2', placeholder: 'Contoh: 1 Device WhatsApp, kuota 10 pesan blast/hari, dan bot AI.', style: 'width:100%; resize:vertical; font-family:inherit;' })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇬🇧 Description / Benefits (English)' }),
              el('textarea', { class: 'input', id: 'inputRegDescEn', rows: '2', placeholder: 'Kosongkan jika ingin memakai teks bawaan bahasa Inggris', style: 'width:100%; resize:vertical; font-family:inherit;' })
            ])
          ])
        ]),

        // Sub-section B: Modal Sambutan Onboarding User Baru
        el('div', { style: 'background:var(--bg-card); padding:1.25rem; border-radius:14px; border:1px solid var(--border); margin-bottom:1.25rem;' }, [
          el('div', { style: 'margin-bottom:1rem;' }, [
            el('div', { style: 'font-weight:700; font-size:0.95rem; color:var(--text);' }, 'Modal Sambutan Onboarding (Welcome Modal)'),
            el('div', { style: 'font-size:0.75rem; color:var(--text-3);' }, 'Teks sambutan yang pertama kali dilihat user baru saat login ke beranda. Kosongkan untuk memakai teks bawaan.')
          ]),

          el('div', { style: 'display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:1rem;' }, [
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇮🇩 Judul Sambutan (Indonesia)' }),
              el('input', { type: 'text', class: 'input', id: 'inputOnbTitleId', placeholder: 'Default: Ruang Kerja WhatsApp Siap Digunakan', style: 'width:100%;' })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇬🇧 Welcome Title (English)' }),
              el('input', { type: 'text', class: 'input', id: 'inputOnbTitleEn', placeholder: 'Kosongkan jika ingin memakai teks bawaan bahasa Inggris', style: 'width:100%;' })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇮🇩 Deskripsi Sambutan (Indonesia)' }),
              el('textarea', { class: 'input', id: 'inputOnbDescId', rows: '2', placeholder: 'Default: Akun Anda telah aktif. Tautkan nomor WhatsApp Anda untuk memulai pengiriman pesan...', style: 'width:100%; resize:vertical; font-family:inherit;' })
            ]),
            el('div', {}, [
              el('label', { style: 'display:block; font-size:0.8rem; font-weight:700; color:var(--text); margin-bottom:0.25rem;', text: '🇬🇧 Welcome Description (English)' }),
              el('textarea', { class: 'input', id: 'inputOnbDescEn', rows: '2', placeholder: 'Kosongkan jika ingin memakai teks bawaan bahasa Inggris', style: 'width:100%; resize:vertical; font-family:inherit;' })
            ])
          ])
        ]),

        el('div', { style: 'display:flex; justify-content:flex-end; padding-top:0.5rem; border-top:1px solid var(--border);' }, [
          el('button', {
            class: 'btn btn-primary',
            id: 'btnSaveOnboardingSettings',
            type: 'button',
            onclick: function () { PageAppCustomizer.handleSaveOnboardingSettings(); }
          }, [icon('check', 15), ' Simpan Pengaturan Onboarding'])
        ])
      ])
    ]);

    return {
      node: container,
      mount: function () {
        PageAppCustomizer.loadData();
        return function () {};
      }
    };
  },

  loadData: function () {
    Api.appCustomizer().then(function (data) {
      PageAppCustomizer.config = data || { banner_url: null, menus: [], update: {}, announcement: {}, maintenance: {} };
      PageAppCustomizer.renderBannerPreview();
      PageAppCustomizer.renderMenusList();
      PageAppCustomizer.renderVersionSettings();
      PageAppCustomizer.renderPopupSettings();
      PageAppCustomizer.renderMaintenanceSettings();
      PageAppCustomizer.renderOnboardingSettings();
    }).catch(function (err) {
      Toast.error('Gagal memuat konfigurasi customizer: ' + (err.message || 'Error'));
    });
  },

  renderVersionSettings: function () {
    const upd = (PageAppCustomizer.config && PageAppCustomizer.config.update) || {};
    const chk = $id('inputUpdateEnabled');
    const lat = $id('inputLatestVersion');
    const min = $id('inputMinVersion');
    const url = $id('inputUpdateUrl');
    const ttlId = $id('inputUpdateTitleId');
    const ttlEn = $id('inputUpdateTitleEn');
    const ntsId = $id('inputUpdateNotesId');
    const ntsEn = $id('inputUpdateNotesEn');

    if (chk) chk.checked = !!upd.enabled;
    if (lat) lat.value = upd.latest_version || '1.0.0';
    if (min) min.value = upd.min_version || '1.0.0';
    if (url) url.value = upd.update_url || '';
    if (ttlId) ttlId.value = upd.title_id || upd.title || 'Pembaruan Aplikasi Tersedia';
    if (ttlEn) ttlEn.value = upd.title_en || '';
    if (ntsId) ntsId.value = upd.notes_id || upd.notes || '';
    if (ntsEn) ntsEn.value = upd.notes_en || '';
  },

  handleSaveVersionSettings: function () {
    const chk = $id('inputUpdateEnabled');
    const lat = $id('inputLatestVersion');
    const min = $id('inputMinVersion');
    const url = $id('inputUpdateUrl');
    const ttlId = $id('inputUpdateTitleId');
    const ttlEn = $id('inputUpdateTitleEn');
    const ntsId = $id('inputUpdateNotesId');
    const ntsEn = $id('inputUpdateNotesEn');
    const btn = $id('btnSaveVersionSettings');

    const payload = {
      enabled: chk ? chk.checked : false,
      latest_version: lat ? lat.value.trim() : '1.0.0',
      min_version: min ? min.value.trim() : '1.0.0',
      update_url: url ? url.value.trim() : '',
      title: ttlId ? ttlId.value.trim() : 'Pembaruan Aplikasi Tersedia',
      title_id: ttlId ? ttlId.value.trim() : 'Pembaruan Aplikasi Tersedia',
      title_en: ttlEn ? ttlEn.value.trim() : '',
      notes: ntsId ? ntsId.value.trim() : '',
      notes_id: ntsId ? ntsId.value.trim() : '',
      notes_en: ntsEn ? ntsEn.value.trim() : ''
    };

    if (btn) btn.disabled = true;

    Api.saveAppVersionSettings(payload).then(function (res) {
      Toast.ok('Pengaturan update versi mobile app berhasil disimpan.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal menyimpan update versi: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  renderPopupSettings: function () {
    const ann = (PageAppCustomizer.config && PageAppCustomizer.config.announcement) || {};
    const chk = $id('inputPopupEnabled');
    const ttlId = $id('inputPopupTitleId');
    const ttlEn = $id('inputPopupTitleEn');
    const msgId = $id('inputPopupMessageId');
    const msgEn = $id('inputPopupMessageEn');
    const btnTxtId = $id('inputPopupBtnTextId');
    const btnTxtEn = $id('inputPopupBtnTextEn');
    const btnUrl = $id('inputPopupBtnUrl');
    const img = $id('popupPreviewImg');
    const emptyState = $id('popupEmptyState');
    const btnDel = $id('btnDeletePopupImage');

    if (chk) chk.checked = !!ann.enabled;
    if (ttlId) ttlId.value = ann.title_id || ann.title || '';
    if (ttlEn) ttlEn.value = ann.title_en || '';
    if (msgId) msgId.value = ann.message_id || ann.message || '';
    if (msgEn) msgEn.value = ann.message_en || '';
    if (btnTxtId) btnTxtId.value = ann.btn_text_id || ann.btn_text || 'Lihat Info';
    if (btnTxtEn) btnTxtEn.value = ann.btn_text_en || '';
    if (btnUrl) btnUrl.value = ann.btn_url || '';

    if (img && emptyState) {
      if (ann.image_url) {
        img.src = ann.image_url;
        img.style.display = 'block';
        emptyState.style.display = 'none';
        if (btnDel) btnDel.style.display = 'inline-flex';
      } else {
        img.src = '';
        img.style.display = 'none';
        emptyState.style.display = 'block';
        if (btnDel) btnDel.style.display = 'none';
      }
    }
  },

  handleSavePopupSettings: function () {
    const chk = $id('inputPopupEnabled');
    const ttlId = $id('inputPopupTitleId');
    const ttlEn = $id('inputPopupTitleEn');
    const msgId = $id('inputPopupMessageId');
    const msgEn = $id('inputPopupMessageEn');
    const btnTxtId = $id('inputPopupBtnTextId');
    const btnTxtEn = $id('inputPopupBtnTextEn');
    const btnUrl = $id('inputPopupBtnUrl');
    const fileInput = $id('inputPopupImage');
    const btn = $id('btnSavePopupSettings');

    const payload = {
      enabled: chk ? chk.checked : false,
      title: ttlId ? ttlId.value.trim() : '',
      title_id: ttlId ? ttlId.value.trim() : '',
      title_en: ttlEn ? ttlEn.value.trim() : '',
      message: msgId ? msgId.value.trim() : '',
      message_id: msgId ? msgId.value.trim() : '',
      message_en: msgEn ? msgEn.value.trim() : '',
      btn_text: btnTxtId ? btnTxtId.value.trim() : 'Lihat Info',
      btn_text_id: btnTxtId ? btnTxtId.value.trim() : 'Lihat Info',
      btn_text_en: btnTxtEn ? btnTxtEn.value.trim() : '',
      btn_url: btnUrl ? btnUrl.value.trim() : ''
    };

    const imageFile = (fileInput && fileInput.files && fileInput.files.length > 0) ? fileInput.files[0] : null;

    if (btn) btn.disabled = true;

    Api.saveAppAnnouncement(payload, imageFile).then(function (res) {
      Toast.ok('Pop-up pengumuman mobile app berhasil disimpan & disiarkan.');
      if (fileInput) fileInput.value = '';
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal menyimpan pop-up pengumuman: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  handleDeletePopupImage: function () {
    if (!confirm('Hapus gambar poster pop-up? Pop-up akan beralih ke format teks murni.')) {
      return;
    }

    const btn = $id('btnDeletePopupImage');
    if (btn) btn.disabled = true;

    Api.deleteAppAnnouncementImage().then(function () {
      Toast.ok('Gambar poster berhasil dihapus.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal menghapus gambar poster: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  renderMaintenanceSettings: function () {
    const mnt = (PageAppCustomizer.config && PageAppCustomizer.config.maintenance) || {};
    const chk = $id('inputMaintenanceEnabled');
    const ttlId = $id('inputMaintenanceTitleId');
    const ttlEn = $id('inputMaintenanceTitleEn');
    const msgId = $id('inputMaintenanceMessageId');
    const msgEn = $id('inputMaintenanceMessageEn');
    const unt = $id('inputMaintenanceUntil');
    const url = $id('inputMaintenanceContactUrl');
    const chg = $id('inputMaintenanceChangelog');

    if (chk) chk.checked = !!mnt.enabled;
    if (ttlId) ttlId.value = mnt.title_id || mnt.title || 'Server Sedang Dalam Pemeliharaan';
    if (ttlEn) ttlEn.value = mnt.title_en || '';
    if (msgId) msgId.value = mnt.message_id || mnt.message || 'Kami sedang melakukan peningkatan performa dan stabilitas server. Mohon tunggu beberapa saat.';
    if (msgEn) msgEn.value = mnt.message_en || '';
    if (unt) unt.value = mnt.until || '';
    if (url) url.value = mnt.contact_url || '';
    if (chg) chg.value = mnt.changelog || '';
  },

  handleSaveMaintenanceSettings: function () {
    const chk = $id('inputMaintenanceEnabled');
    const ttlId = $id('inputMaintenanceTitleId');
    const ttlEn = $id('inputMaintenanceTitleEn');
    const msgId = $id('inputMaintenanceMessageId');
    const msgEn = $id('inputMaintenanceMessageEn');
    const unt = $id('inputMaintenanceUntil');
    const url = $id('inputMaintenanceContactUrl');
    const chg = $id('inputMaintenanceChangelog');
    const btn = $id('btnSaveMaintenanceSettings');

    const payload = {
      enabled: chk ? chk.checked : false,
      title: ttlId ? ttlId.value.trim() : 'Server Sedang Dalam Pemeliharaan',
      title_id: ttlId ? ttlId.value.trim() : 'Server Sedang Dalam Pemeliharaan',
      title_en: ttlEn ? ttlEn.value.trim() : '',
      message: msgId ? msgId.value.trim() : '',
      message_id: msgId ? msgId.value.trim() : '',
      message_en: msgEn ? msgEn.value.trim() : '',
      until: unt ? unt.value.trim() : '',
      contact_url: url ? url.value.trim() : '',
      changelog: chg ? chg.value.trim() : ''
    };

    if (btn) btn.disabled = true;

    Api.saveAppMaintenance(payload).then(function (res) {
      Toast.ok('Pengaturan mode maintenance mobile app berhasil disimpan.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal menyimpan mode maintenance: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  renderOnboardingSettings: function () {
    const ob = (PageAppCustomizer.config && PageAppCustomizer.config.onboarding_custom) || {};
    const reg = ob.register_banner || {};
    const onb = ob.onboarding || {};

    const chk = $id('inputRegBannerEnabled');
    const rTtlId = $id('inputRegTitleId');
    const rTtlEn = $id('inputRegTitleEn');
    const rDscId = $id('inputRegDescId');
    const rDscEn = $id('inputRegDescEn');

    const oTtlId = $id('inputOnbTitleId');
    const oTtlEn = $id('inputOnbTitleEn');
    const oDscId = $id('inputOnbDescId');
    const oDscEn = $id('inputOnbDescEn');

    if (chk) chk.checked = !!reg.enabled;
    if (rTtlId) rTtlId.value = reg.title_id || '';
    if (rTtlEn) rTtlEn.value = reg.title_en || '';
    if (rDscId) rDscId.value = reg.desc_id || '';
    if (rDscEn) rDscEn.value = reg.desc_en || '';

    if (oTtlId) oTtlId.value = onb.title_id || '';
    if (oTtlEn) oTtlEn.value = onb.title_en || '';
    if (oDscId) oDscId.value = onb.desc_id || '';
    if (oDscEn) oDscEn.value = onb.desc_en || '';
  },

  handleSaveOnboardingSettings: function () {
    const chk = $id('inputRegBannerEnabled');
    const rTtlId = $id('inputRegTitleId');
    const rTtlEn = $id('inputRegTitleEn');
    const rDscId = $id('inputRegDescId');
    const rDscEn = $id('inputRegDescEn');

    const oTtlId = $id('inputOnbTitleId');
    const oTtlEn = $id('inputOnbTitleEn');
    const oDscId = $id('inputOnbDescId');
    const oDscEn = $id('inputOnbDescEn');

    const btn = $id('btnSaveOnboardingSettings');

    const payload = {
      reg_banner_enabled: chk ? chk.checked : false,
      reg_banner_title_id: rTtlId ? rTtlId.value.trim() : '',
      reg_banner_title_en: rTtlEn ? rTtlEn.value.trim() : '',
      reg_banner_desc_id: rDscId ? rDscId.value.trim() : '',
      reg_banner_desc_en: rDscEn ? rDscEn.value.trim() : '',

      onboarding_title_id: oTtlId ? oTtlId.value.trim() : '',
      onboarding_title_en: oTtlEn ? oTtlEn.value.trim() : '',
      onboarding_desc_id: oDscId ? oDscId.value.trim() : '',
      onboarding_desc_en: oDscEn ? oDscEn.value.trim() : ''
    };

    if (btn) btn.disabled = true;

    Api.saveAppOnboarding(payload).then(function (res) {
      Toast.ok('Pengaturan pendaftaran & onboarding mobile app berhasil disimpan.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal menyimpan pengaturan onboarding: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  renderBannerPreview: function () {
    const bannerUrl = PageAppCustomizer.config.banner_url;
    const img = $id('bannerPreviewImg');
    const emptyState = $id('bannerEmptyState');
    if (!img || !emptyState) return;

    if (bannerUrl) {
      img.src = bannerUrl;
      img.style.display = 'block';
      emptyState.style.display = 'none';
    } else {
      img.src = '';
      img.style.display = 'none';
      emptyState.style.display = 'block';
    }
  },

  handleUploadBanner: function () {
    const input = $id('inputBannerFile');
    if (!input || !input.files || input.files.length === 0) {
      Toast.warn('Pilih file gambar banner terlebih dahulu.');
      return;
    }

    const file = input.files[0];
    const btn = $id('btnUploadBanner');
    if (btn) btn.disabled = true;

    Api.uploadAppBanner(file).then(function (res) {
      Toast.ok('Banner mobile app berhasil diperbarui.');
      input.value = '';
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Upload banner gagal: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  handleResetBanner: function () {
    if (!confirm('Kembalikan banner ke tampilan gradient default bawaan mobile app?')) {
      return;
    }

    const btn = $id('btnResetBanner');
    if (btn) btn.disabled = true;

    Api.resetAppBanner().then(function () {
      Toast.ok('Banner berhasil direset ke tampilan default.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal mereset banner: ' + (err.message || 'Error'));
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  },

  renderMenusList: function () {
    const container = $id('menuCustomizerGrid');
    if (!container) return;
    clear(container);

    const savedMenus = PageAppCustomizer.config.menus || [];
    const savedMap = {};
    savedMenus.forEach(function (m) {
      if (m && m.route) savedMap[m.route] = m;
    });

    PageAppCustomizer.defaultMenus.forEach(function (def) {
      const saved = savedMap[def.route] || {};
      const currentTitle = saved.title || def.defaultTitle;
      const currentColor = saved.color || def.defaultColor;
      const currentIconUrl = saved.icon_url || null;

      const card = el('div', {
        class: 'card',
        style: 'background:var(--surface); border:1px solid var(--border); border-radius:var(--r); padding:1.25rem; display:flex; flex-direction:column; justify-content:space-between; margin-bottom:0;'
      }, [
        el('div', {}, [
          // Header menu
          el('div', { style: 'display:flex; align-items:center; justify-content:space-between; margin-bottom:1rem;' }, [
            el('div', { style: 'display:flex; align-items:center; gap:0.75rem;' }, [
              el('div', {
                style: 'width:42px; height:42px; border-radius:10px; background:var(--surface-3); display:flex; align-items:center; justify-content:center; overflow:hidden; border:1px solid var(--border);'
              }, [
                currentIconUrl
                  ? el('img', { src: currentIconUrl, alt: currentTitle, style: 'width:28px; height:28px; object-fit:contain;' })
                  : el('div', { style: 'font-size:1.2rem;', text: '📱' })
              ]),
              el('div', {}, [
                el('strong', { style: 'font-size:0.95rem; color:var(--text);', text: currentTitle }),
                el('div', { style: 'font-size:0.75rem; color:var(--text-3);', text: def.route })
              ])
            ]),
            currentIconUrl ? el('span', { class: 'badge badge-ok', style: 'font-size:10px; padding:2px 6px;', text: 'Kustom' }) : null
          ]),

          // Input Label
          el('div', { style: 'margin-bottom:0.75rem;' }, [
            el('label', { style: 'display:block; font-size:0.75rem; color:var(--text-3); margin-bottom:0.25rem; font-weight:600;', text: 'Label Judul Menu' }),
            el('input', {
              type: 'text',
              class: 'input',
              id: 'inputTitle_' + def.route.replace('/', ''),
              value: currentTitle,
              style: 'width:100%; font-size:0.85rem; padding:6px 10px;'
            })
          ]),

          // Input Icon File
          el('div', { style: 'margin-bottom:1rem;' }, [
            el('label', { style: 'display:block; font-size:0.75rem; color:var(--text-3); margin-bottom:0.25rem; font-weight:600;', text: 'Unggah Icon Baru (PNG transparan)' }),
            el('input', {
              type: 'file',
              class: 'input',
              id: 'inputIcon_' + def.route.replace('/', ''),
              accept: 'image/png,image/webp,image/jpeg',
              style: 'width:100%; font-size:0.8rem; padding:4px;'
            })
          ])
        ]),

        // Tombol Aksi
        el('div', { style: 'display:flex; gap:0.5rem; justify-content:flex-end; margin-top:0.5rem;' }, [
          currentIconUrl || (saved.title && saved.title !== def.defaultTitle)
            ? el('button', {
                class: 'btn btn-ghost btn-sm',
                type: 'button',
                title: 'Reset ke default bawaan',
                onclick: function () { PageAppCustomizer.handleResetMenu(def.route); }
              }, [icon('rotate-ccw', 13), ' Reset'])
            : null,
          el('button', {
            class: 'btn btn-primary btn-sm',
            type: 'button',
            onclick: function () { PageAppCustomizer.handleSaveMenu(def.route); }
          }, [icon('check', 13), ' Simpan'])
        ])
      ]);

      container.appendChild(card);
    });
  },

  handleSaveMenu: function (route) {
    const cleanRoute = route.replace('/', '');
    const titleInput = $id('inputTitle_' + cleanRoute);
    const iconInput = $id('inputIcon_' + cleanRoute);

    const title = titleInput ? titleInput.value.trim() : '';
    const iconFile = (iconInput && iconInput.files && iconInput.files.length > 0) ? iconInput.files[0] : null;

    Api.updateAppMenu(route, title, null, iconFile).then(function (res) {
      Toast.ok('Menu ' + route + ' berhasil diperbarui.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal menyimpan menu: ' + (err.message || 'Error'));
    });
  },

  handleResetMenu: function (route) {
    if (!confirm('Kembalikan icon & nama menu ' + route + ' ke default?')) {
      return;
    }

    Api.resetAppMenu(route).then(function () {
      Toast.ok('Menu ' + route + ' berhasil direset.');
      PageAppCustomizer.loadData();
    }).catch(function (err) {
      Toast.error('Gagal mereset menu: ' + (err.message || 'Error'));
    });
  }
};
