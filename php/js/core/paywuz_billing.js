/* =============================================================================
   Modul Billing & Pembayaran Paywuz (Frontend)
   ========================================================================== */

const PaywuzBilling = {
  activeOrderId: null,
  pollTimer: null,

  init() {
    const btnMonth = $id('btnOrderMonthly');
    const btnYear = $id('btnOrderYearly');
    const btnCheck = $id('btnCheckPaywuzManual');
    const btnCopyVa = $id('btnCopyVa');

    if (btnMonth) {
      btnMonth.addEventListener('click', function (e) {
        e.preventDefault();
        window.location.href = 'checkout.php?plan=monthly';
      });
    }

    if (btnYear) {
      btnYear.addEventListener('click', function (e) {
        e.preventDefault();
        window.location.href = 'checkout.php?plan=yearly';
      });
    }

    if (btnCheck) {
      btnCheck.addEventListener('click', function () {
        if (PaywuzBilling.activeOrderId) {
          PaywuzBilling.checkStatus(PaywuzBilling.activeOrderId, true);
        }
      });
    }

    if (btnCopyVa) {
      btnCopyVa.addEventListener('click', function () {
        const va = $id('paywuzVaNumber').textContent;
        if (va && va !== '-') {
          navigator.clipboard.writeText(va).then(function () {
            Toast.success('Nomor Virtual Account disalin!');
          });
        }
      });
    }

    // Tombol Navigasi Cepat di Layar Onboarding Sukses
    const bindNav = function (btnId, hash) {
      const el = $id(btnId);
      if (el) {
        el.addEventListener('click', function () {
          Modal.close('modalPaywuzPayment');
          window.location.hash = hash;
          setTimeout(function () {
            window.location.reload();
          }, 100);
        });
      }
    };

    bindNav('btnNavDevices', '#devices');
    bindNav('btnNavBot', '#bot');
    bindNav('btnNavBlast', '#blast');
    bindNav('btnNavContacts', '#contacts');

    const btnFinish = $id('btnFinishPaywuzSuccess');
    if (btnFinish) {
      btnFinish.addEventListener('click', function () {
        Modal.close('modalPaywuzPayment');
        window.location.reload();
      });
    }
  },

  async checkout(plan, planName, priceFormatted) {
    Modal.close('modalUpgrade');
    Modal.open('modalPaywuzPayment');

    // Reset view modal ke state awal
    if ($id('paywuzSuccessView')) $id('paywuzSuccessView').style.display = 'none';
    if ($id('paywuzSuccessFoot')) $id('paywuzSuccessFoot').style.display = 'none';
    if ($id('paywuzNormalFoot')) $id('paywuzNormalFoot').style.display = 'flex';
    $id('paywuzModalTitle').textContent = 'Pembayaran Langganan';

    $id('paywuzLoading').style.display = 'block';
    $id('paywuzContent').style.display = 'none';
    $id('paywuzPlanName').textContent = planName;
    $id('paywuzAmount').textContent = 'Rp ' + priceFormatted;
    $id('paywuzStatusText').textContent = 'Menghubungkan ke Paywuz...';

    try {
      // 1. Ambil konfigurasi billing
      const cfg = await Api.billingConfig();
      const method = cfg.default_method || 'QRIS';

      // 2. Buat invoice transaksi
      const inv = await Api.createInvoice(plan, method);
      PaywuzBilling.activeOrderId = inv.order_id;

      $id('paywuzOrderId').textContent = inv.order_id;
      $id('paywuzLoading').style.display = 'none';
      $id('paywuzContent').style.display = 'block';

      // Tampilkan QRIS jika tersedia
      if (inv.qr_string) {
        $id('paywuzQrisBox').style.display = 'block';
        const qrImgUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' + encodeURIComponent(inv.qr_string);
        $id('paywuzQrImg').src = qrImgUrl;
      } else {
        $id('paywuzQrisBox').style.display = 'none';
      }

      // Tampilkan Virtual Account jika ada
      if (inv.va_number) {
        $id('paywuzVaBox').style.display = 'block';
        $id('paywuzVaNumber').textContent = inv.va_number;
      } else {
        $id('paywuzVaBox').style.display = 'none';
      }

      // Tampilkan Checkout Link jika ada
      if (inv.checkout_url) {
        $id('paywuzCheckoutLinkBox').style.display = 'block';
        $id('paywuzCheckoutLink').href = inv.checkout_url;
      } else {
        $id('paywuzCheckoutLinkBox').style.display = 'none';
      }

      $id('paywuzStatusText').textContent = 'Menunggu pembayaran via ' + (inv.payment_method || 'QRIS') + '...';

      // 3. Mulai polling status otomatis setiap 3 detik
      PaywuzBilling.startPolling(inv.order_id);

    } catch (err) {
      $id('paywuzLoading').style.display = 'none';
      Modal.close('modalPaywuzPayment');
      Toast.error('Gagal memproses pembayaran: ' + (err.message || 'Error server'));
    }
  },

  startPolling(orderId) {
    if (this.pollTimer) clearInterval(this.pollTimer);
    this.pollTimer = setInterval(function () {
      const modal = $id('modalPaywuzPayment');
      if (!modal || !modal.classList.contains('open')) {
        clearInterval(PaywuzBilling.pollTimer);
        return;
      }
      PaywuzBilling.checkStatus(orderId, false);
    }, 3000);
  },

  showSuccessOnboarding(res) {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }

    // Sembunyikan form pembayaran, tampilkan onboarding sukses
    if ($id('paywuzContent')) $id('paywuzContent').style.display = 'none';
    if ($id('paywuzLoading')) $id('paywuzLoading').style.display = 'none';
    if ($id('paywuzNormalFoot')) $id('paywuzNormalFoot').style.display = 'none';

    if ($id('paywuzSuccessView')) $id('paywuzSuccessView').style.display = 'block';
    if ($id('paywuzSuccessFoot')) $id('paywuzSuccessFoot').style.display = 'flex';
    if ($id('paywuzModalTitle')) $id('paywuzModalTitle').textContent = 'Aktivasi Berhasil';

    Toast.success('Pembayaran sukses terverifikasi! Selamat datang di Paket PRO.');

    // Update local session user
    if (res && res.user && typeof WagwStore !== 'undefined') {
      Object.assign(WagwStore.user, res.user);
      if (window.renderUser) window.renderUser(WagwStore.user);
    }
  },

  async checkStatus(orderId, isManual) {
    try {
      const res = await Api.invoiceStatus(orderId);
      if (res && res.status === 'paid') {
        PaywuzBilling.showSuccessOnboarding(res);
      } else if (isManual) {
        Toast.info('Status pembayaran saat ini: ' + (res.status || 'Belum dibayar'));
      }
    } catch (e) {
      if (isManual) Toast.warn('Belum ada pembayaran yang terverifikasi.');
    }
  }
};

document.addEventListener('DOMContentLoaded', function () {
  PaywuzBilling.init();
});
