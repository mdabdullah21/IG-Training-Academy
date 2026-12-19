/**
 * I&G Training Academy - Frontend Interactions, Native Dialog, Filters & Safe DOM Helpers
 */
(function () {
  var activeBooking = null;

  function addLine(parent, label, value) {
    var row = document.createElement('div');
    var strong = document.createElement('strong');
    strong.textContent = label + ' ';
    row.appendChild(strong);
    row.appendChild(document.createTextNode(String(value || '')));
    parent.appendChild(row);
  }

  function safeHttpUrl(url) {
    try {
      var parsed = new URL(url, window.location.origin);
      if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
        return parsed.href;
      }
    } catch (err) {}
    return '#';
  }

  // Sticky Header scroll state & mobile drawer
  var header = document.getElementById('mdv-site-header');
  if (header) {
    var onScroll = function () {
      header.classList.toggle('is-scrolled', window.scrollY > 12);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  var mobileBtn = document.getElementById('mdv-mobile-menu-btn');
  var mobileDrawer = document.getElementById('mdv-mobile-drawer');
  if (mobileBtn && mobileDrawer) {
    var setMenu = function (open) {
      mobileDrawer.hidden = false;
      requestAnimationFrame(function () { mobileDrawer.classList.toggle('is-open', open); });
      if (!open) setTimeout(function () { if (!mobileDrawer.classList.contains('is-open')) mobileDrawer.hidden = true; }, 260);
      mobileBtn.classList.toggle('is-open', open);
      mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      mobileBtn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
      var lbl = mobileBtn.querySelector('.mdv-burger-label');
      if (lbl) lbl.textContent = open ? 'Close' : 'Menu';
    };
    mobileBtn.addEventListener('click', function () { setMenu(!mobileDrawer.classList.contains('is-open')); });
    mobileDrawer.addEventListener('click', function (e) { if (e.target.closest('a')) setMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && mobileDrawer.classList.contains('is-open')) { setMenu(false); mobileBtn.focus(); } });
    document.addEventListener('click', function (e) { if (mobileDrawer.classList.contains('is-open') && !mobileDrawer.contains(e.target) && !mobileBtn.contains(e.target)) setMenu(false); });
  }

  // Native <dialog> light-dismiss fallback for browsers without closedby="any"
  if (!('closedBy' in HTMLDialogElement.prototype)) {
    var outside = function (e, dialog) {
      var r = dialog.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    document.querySelectorAll('dialog[closedby="any"]').forEach(function (dialog) {
      var pressedOutside = false;
      dialog.addEventListener('pointerdown', function (e) { pressedOutside = outside(e, dialog); });
      dialog.addEventListener('pointerup', function (e) {
        if (pressedOutside && outside(e, dialog)) dialog.close();
      });
    });
  }

  // Booking Modal (native <dialog>.showModal())
  window.mdvOpenBookingModal = function (course) {
    activeBooking = course;
    var modal = document.getElementById('mdv-booking-modal');
    if (!modal) return;
    document.getElementById('mdv-booking-form-wrap').hidden = false;
    document.getElementById('mdv-receipt-view').hidden = true;
    var errEl = document.getElementById('mdv-booking-error');
    if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
    resetStripe();
    var payBtn = document.getElementById('mdv-pay-btn');
    if (payBtn && payBtn.dataset.label) payBtn.textContent = payBtn.dataset.label;

    var qty = Math.max(1, Number(course.participants || 1));
    var vatRate = (window.MDV_CONFIG && window.MDV_CONFIG.vatRate) || 18;
    var subtotal = Number(course.price || 95) * qty;
    var vat = subtotal * (vatRate / 100);
    var total = subtotal + vat;

    document.getElementById('mdv-summary-course').textContent = course.title + (qty > 1 ? ' × ' + qty : '');
    document.getElementById('mdv-summary-session').textContent = course.session || 'Standard Session';

    var totalsEl = document.getElementById('mdv-summary-totals');
    totalsEl.textContent = '';
    totalsEl.appendChild(document.createTextNode('Subtotal: ' + money(subtotal) + ' + VAT (' + vatRate + '%): ' + money(vat) + ' — '));
    var totalStrong = document.createElement('strong');
    totalStrong.textContent = 'Total: ' + money(total);
    totalsEl.appendChild(totalStrong);

    if (typeof modal.showModal === 'function') {
      modal.showModal();
    } else {
      modal.setAttribute('open', '');
    }
  };

  window.mdvCloseBookingModal = function () {
    var modal = document.getElementById('mdv-booking-modal');
    if (!modal) return;
    if (typeof modal.close === 'function') modal.close();
    else modal.removeAttribute('open');
  };

  // Two-step Stripe checkout:
  //  1st submit -> create PaymentIntent (server prices it) and mount the Stripe Payment Element
  //  2nd submit -> stripe.confirmPayment(), then the server verifies with Stripe and issues the receipt.
  var stripeCtx = null; // { stripe, elements, intentId, mode }

  function money(v) {
    var sym = (window.MDV_CONFIG && window.MDV_CONFIG.currencySymbol) || '€';
    return sym + Number(v || 0).toFixed(2);
  }

  function resetStripe() {
    stripeCtx = null;
    var mount = document.getElementById('mdv-stripe-card-element');
    if (mount && mount.dataset.placeholder) {
      mount.textContent = mount.dataset.placeholder;
    }
    ['mdv-bk-name', 'mdv-bk-email', 'mdv-bk-method'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.disabled = false;
    });
  }

  function showReceipt(receipt) {
    document.getElementById('mdv-booking-form-wrap').hidden = true;
    document.getElementById('mdv-receipt-view').hidden = false;
    document.getElementById('mdv-rc-number').textContent = receipt.receipt_number;

    var details = document.getElementById('mdv-rc-details');
    details.textContent = '';
    addLine(details, 'Issuer:', receipt.company_name + (receipt.company_vat ? ' (' + receipt.company_vat + ')' : ''));
    addLine(details, 'Course:', receipt.course_title + ' × ' + (receipt.participants || 1));
    if (receipt.session_label) addLine(details, 'Session:', receipt.session_label);
    addLine(details, 'Date:', receipt.date);
    addLine(details, 'Subtotal:', money(receipt.subtotal));
    addLine(details, 'VAT:', money(receipt.vat));
    addLine(details, 'Total Paid (incl. VAT):', money(receipt.total));

    document.getElementById('mdv-rc-access-link').href = safeHttpUrl(receipt.access_link);
    resetStripe();
  }

  async function confirmOnServer(intentId) {
    var res = await fetch(window.MDV_CONFIG.restUrl + 'booking/confirm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.MDV_CONFIG.nonce },
      body: JSON.stringify({
        course_id: activeBooking.id,
        participants: Math.max(1, Number(activeBooking.participants || 1)),
        session_label: activeBooking.session,
        customer_name: document.getElementById('mdv-bk-name').value,
        customer_email: document.getElementById('mdv-bk-email').value,
        payment_method: document.getElementById('mdv-bk-method').value,
        intent_id: intentId
      })
    });
    var receipt = await res.json();
    if (!res.ok || !receipt.success) {
      throw new Error(receipt.error || 'Booking confirmation failed.');
    }
    return receipt;
  }

  window.mdvSubmitBooking = async function (e) {
    e.preventDefault();
    if (!activeBooking) return false;
    var btn = document.getElementById('mdv-pay-btn');
    var errEl = document.getElementById('mdv-booking-error');
    var idleLabel = btn.dataset.label || btn.textContent;
    btn.dataset.label = idleLabel;
    btn.disabled = true;
    btn.textContent = 'Processing Payment...';
    if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }

    try {
      // Step 1: create the PaymentIntent.
      if (!stripeCtx) {
        var intentRes = await fetch(window.MDV_CONFIG.restUrl + 'booking/intent', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.MDV_CONFIG.nonce },
          body: JSON.stringify({
            course_id: activeBooking.id,
            participants: Math.max(1, Number(activeBooking.participants || 1)),
            session_label: activeBooking.session,
            customer_name: document.getElementById('mdv-bk-name').value,
            customer_email: document.getElementById('mdv-bk-email').value,
            payment_method: document.getElementById('mdv-bk-method').value
          })
        });
        var intentData = await intentRes.json();
        if (!intentRes.ok || intentData.error) {
          throw new Error(intentData.error || 'Unable to initialize payment.');
        }

        if (intentData.mode === 'sandbox') {
          // Admin / WP_DEBUG test mode only: no card collected.
          showReceipt(await confirmOnServer(intentData.intent_id));
          return false;
        }

        if (typeof window.Stripe !== 'function' || !window.MDV_CONFIG.stripeKey) {
          throw new Error('Payment form could not load. Please refresh the page and try again.');
        }
        var stripe = window.Stripe(window.MDV_CONFIG.stripeKey);
        var elements = stripe.elements({
          clientSecret: intentData.client_secret,
          appearance: { theme: 'stripe', variables: { borderRadius: '10px', fontFamily: 'Inter, system-ui, sans-serif' } }
        });
        var mount = document.getElementById('mdv-stripe-card-element');
        if (!mount.dataset.placeholder) mount.dataset.placeholder = mount.textContent.trim();
        mount.textContent = '';
        elements.create('payment', { layout: 'tabs' }).mount(mount);
        stripeCtx = { stripe: stripe, elements: elements, intentId: intentData.intent_id };

        ['mdv-bk-name', 'mdv-bk-email', 'mdv-bk-method'].forEach(function (id) {
          var el = document.getElementById(id);
          if (el) el.disabled = true;
        });
        btn.dataset.payLabel = 'Pay ' + money(intentData.total) + ' & Issue Fiscal Receipt';
        return false;
      }

      // Step 2: confirm the card / Google Pay payment with Stripe.
      var result = await stripeCtx.stripe.confirmPayment({
        elements: stripeCtx.elements,
        redirect: 'if_required',
        confirmParams: {
          return_url: window.location.href.split('#')[0],
          payment_method_data: {
            billing_details: {
              name: document.getElementById('mdv-bk-name').value,
              email: document.getElementById('mdv-bk-email').value
            }
          }
        }
      });
      if (result.error) {
        throw new Error(result.error.message || 'Payment was declined.');
      }
      if (!result.paymentIntent || result.paymentIntent.status !== 'succeeded') {
        throw new Error('Payment is still processing. Your receipt will be emailed as soon as it completes.');
      }
      showReceipt(await confirmOnServer(stripeCtx.intentId));
    } catch (err) {
      if (errEl) {
        errEl.textContent = err.message || 'Payment error.';
        errEl.style.display = 'block';
      }
    } finally {
      btn.disabled = false;
      btn.textContent = (stripeCtx && btn.dataset.payLabel) ? btn.dataset.payLabel : idleLabel;
    }
    return false;
  };

  // Returning from a redirect-based payment method (3-D Secure etc.).
  (function () {
    var params = new URLSearchParams(window.location.search);
    var piId = params.get('payment_intent');
    if (!piId || params.get('redirect_status') !== 'succeeded') return;
    var widgetBtn = document.getElementById('ig-book-now-btn');
    var modal = document.getElementById('mdv-booking-modal');
    if (!widgetBtn || !modal) return;
    activeBooking = { id: Number(widgetBtn.getAttribute('data-course-id')), participants: 1, session: '' };
    fetch(window.MDV_CONFIG.restUrl + 'booking/confirm', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.MDV_CONFIG.nonce },
      body: JSON.stringify({ course_id: activeBooking.id, intent_id: piId })
    }).then(function (r) { return r.json(); }).then(function (receipt) {
      if (receipt && receipt.success) {
        if (typeof modal.showModal === 'function') modal.showModal(); else modal.setAttribute('open', '');
        showReceipt(receipt);
      }
      if (window.history && window.history.replaceState) {
        window.history.replaceState({}, '', window.location.pathname);
      }
    }).catch(function () {});
  })();

  // Single Course Session Radios & Participant Multiplier
  var bookingWidget = document.getElementById('ig-single-booking-widget');
  if (bookingWidget) {
    var unitPrice = Number(bookingWidget.getAttribute('data-unit-price') || 95);
    var qtyInput = document.getElementById('ig-participants-qty');
    var bookBtn = document.getElementById('ig-book-now-btn');

    bookingWidget.querySelectorAll('input[name="ig_session_radio"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        bookingWidget.querySelectorAll('.ig-session-option').forEach(function (lbl) {
          lbl.classList.remove('is-selected');
        });
        radio.closest('.ig-session-option').classList.add('is-selected');
      });
    });

    if (qtyInput && bookBtn) {
      qtyInput.addEventListener('input', function () {
        var q = Math.max(1, Math.min(50, Number(qtyInput.value || 1)));
        bookBtn.textContent = 'Book now · ' + ((window.MDV_CONFIG && window.MDV_CONFIG.currencySymbol) || '€') + Math.round(unitPrice * q);
      });
    }

    if (bookBtn) {
      bookBtn.addEventListener('click', function () {
        var checkedRadio = bookingWidget.querySelector('input[name="ig_session_radio"]:checked');
        var q = qtyInput ? Math.max(1, Math.min(50, Number(qtyInput.value || 1))) : 1;
        window.mdvOpenBookingModal({
          id: Number(bookBtn.getAttribute('data-course-id')),
          title: bookBtn.getAttribute('data-course-title'),
          price: Number(bookBtn.getAttribute('data-course-price')),
          format: bookBtn.getAttribute('data-course-format'),
          participants: q,
          session: checkedRadio ? checkedRadio.value : 'Instant On-Demand Access'
        });
      });
    }
  }

  // Home Popular Courses Format Tabs
  var homeTabs = document.getElementById('ig-home-filter-tabs');
  var homeGrid = document.getElementById('ig-home-course-grid');
  if (homeTabs && homeGrid) {
    homeTabs.querySelectorAll('.mdv-filter-tab').forEach(function (tab) {
      tab.addEventListener('click', function () {
        homeTabs.querySelectorAll('.mdv-filter-tab').forEach(function (t) { t.classList.remove('is-active'); });
        tab.classList.add('is-active');
        var fmt = tab.getAttribute('data-format');
        homeGrid.querySelectorAll('.mdv-course-card').forEach(function (card) {
          card.style.display = (fmt === 'all' || card.getAttribute('data-format') === fmt) ? '' : 'none';
        });
      });
    });
  }

  // Testimonials 3-dot Carousel
  document.querySelectorAll('[data-ig-testimonials]').forEach(function (wrap) {
    var slides = wrap.querySelectorAll('.ig-testimonial-slide');
    var dots = wrap.querySelectorAll('.ig-quote-dot');
    dots.forEach(function (dot) {
      dot.addEventListener('click', function () {
        var target = Number(dot.getAttribute('data-slide'));
        slides.forEach(function (s, idx) { s.hidden = idx !== target; });
        dots.forEach(function (d, idx) { d.classList.toggle('is-active', idx === target); });
      });
    });
  });

  // Archive Page (/courses) Live Search, Sidebar Filters & Sort
  var archiveGrid = document.getElementById('ig-archive-grid');
  if (archiveGrid) {
    var searchEl = document.getElementById('ig-cat-search');
    var sortEl = document.getElementById('ig-cat-sort');
    var priceSlider = document.getElementById('ig-filter-price');
    var priceVal = document.getElementById('ig-price-val');
    var countEl = document.getElementById('ig-course-count');
    var emptyEl = document.getElementById('ig-archive-empty');
    var pillWrap = document.getElementById('ig-cat-format-pills');
    var cards = Array.prototype.slice.call(archiveGrid.querySelectorAll('.mdv-course-card'));

    var applyArchiveFilters = function () {
      var kw = (searchEl ? searchEl.value : '').trim().toLowerCase();
      var maxPrice = priceSlider ? Number(priceSlider.value) : 999;
      if (priceVal) priceVal.textContent = String(maxPrice);

      var checkedFmts = Array.prototype.slice.call(document.querySelectorAll('.ig-filter-fmt:checked')).map(function (c) { return c.value; });
      var checkedCats = Array.prototype.slice.call(document.querySelectorAll('.ig-filter-cat:checked')).map(function (c) { return c.value; });
      var durRadio = document.querySelector('input[name="ig_dur"]:checked');
      var dur = durRadio ? durRadio.value : 'any';
      var lvlRadio = document.querySelector('input[name="ig_lvl"]:checked');
      var lvl = lvlRadio ? lvlRadio.value : 'any';

      var sortMode = sortEl ? sortEl.value : 'popular';
      var sorted = cards.slice().sort(function (a, b) {
        if (sortMode === 'price_asc') return Number(a.getAttribute('data-price')) - Number(b.getAttribute('data-price'));
        if (sortMode === 'price_desc') return Number(b.getAttribute('data-price')) - Number(a.getAttribute('data-price'));
        if (sortMode === 'az') return (a.getAttribute('data-name') || '').localeCompare(b.getAttribute('data-name') || '');
        return 0;
      });

      var visible = 0;
      sorted.forEach(function (card) {
        archiveGrid.appendChild(card);
        var fmt = card.getAttribute('data-format');
        var cat = card.getAttribute('data-category');
        var pr = Number(card.getAttribute('data-price'));
        var db = card.getAttribute('data-duration-bucket');
        var lv = card.getAttribute('data-level');
        var txt = card.getAttribute('data-title') || '';

        var match = (!kw || txt.indexOf(kw) !== -1)
          && (checkedFmts.length === 0 || checkedFmts.indexOf(fmt) !== -1)
          && (checkedCats.length === 0 || checkedCats.indexOf(cat) !== -1)
          && (dur === 'any' || db === dur)
          && (lvl === 'any' || lv === lvl)
          && (pr <= maxPrice);

        card.style.display = match ? '' : 'none';
        if (match) visible++;
      });

      if (countEl) countEl.textContent = visible + (visible === 1 ? ' course found' : ' courses found');
      if (emptyEl) emptyEl.style.display = visible === 0 ? 'block' : 'none';
    };

    if (pillWrap) {
      pillWrap.querySelectorAll('.mdv-filter-tab').forEach(function (pill) {
        pill.addEventListener('click', function () {
          pillWrap.querySelectorAll('.mdv-filter-tab').forEach(function (p) { p.classList.remove('is-active'); });
          pill.classList.add('is-active');
          var targetFmt = pill.getAttribute('data-format');
          document.querySelectorAll('.ig-filter-fmt').forEach(function (cb) {
            cb.checked = (targetFmt !== 'all' && cb.value === targetFmt);
          });
          applyArchiveFilters();
        });
      });
    }

    if (searchEl) searchEl.addEventListener('input', applyArchiveFilters);
    if (sortEl) sortEl.addEventListener('change', applyArchiveFilters);
    if (priceSlider) priceSlider.addEventListener('input', applyArchiveFilters);
    document.querySelectorAll('.ig-filter-fmt, .ig-filter-cat, input[name="ig_dur"], input[name="ig_lvl"]').forEach(function (el) {
      el.addEventListener('change', applyArchiveFilters);
    });

    var resetBtn = document.getElementById('ig-reset-filters');
    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        if (searchEl) searchEl.value = '';
        if (priceSlider) priceSlider.value = '200';
        document.querySelectorAll('.ig-filter-fmt, .ig-filter-cat').forEach(function (c) { c.checked = false; });
        var anyDur = document.querySelector('input[name="ig_dur"][value="any"]');
        var anyLvl = document.querySelector('input[name="ig_lvl"][value="any"]');
        if (anyDur) anyDur.checked = true;
        if (anyLvl) anyLvl.checked = true;
        if (pillWrap) {
          pillWrap.querySelectorAll('.mdv-filter-tab').forEach(function (p) {
            p.classList.toggle('is-active', p.getAttribute('data-format') === 'all');
          });
        }
        applyArchiveFilters();
      });
    }

    applyArchiveFilters();
  }

  // Auth Tabs on /login (Login | Register | Business)
  var authTabs = document.getElementById('ig-auth-tabs');
  if (authTabs) {
    authTabs.querySelectorAll('.mdv-filter-tab').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var mode = btn.getAttribute('data-tab');
        authTabs.querySelectorAll('.mdv-filter-tab').forEach(function (b) {
          var active = b === btn;
          b.classList.toggle('is-active', active);
          b.style.background = active ? '' : 'transparent';
        });
        var loginEl = document.getElementById('ig-auth-login');
        var regEl = document.getElementById('ig-auth-register');
        var bizEl = document.getElementById('ig-auth-business');
        if (loginEl) loginEl.hidden = mode !== 'login';
        if (regEl) regEl.hidden = mode !== 'register';
        if (bizEl) bizEl.hidden = mode !== 'business';
      });
    });
    var wantTab = new URLSearchParams(window.location.search).get('tab');
    var tabBtn = wantTab && authTabs.querySelector('[data-tab="' + wantTab.replace(/[^a-z]/g, '') + '"]');
    if (tabBtn) tabBtn.click();
  }

  window.mdvRegisterStudent = async function (e, form) {
    e.preventDefault();
    var fd = new FormData(form);
    var res = await fetch(window.MDV_CONFIG.restUrl + 'auth/register', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(Object.fromEntries(fd))
    });
    var data = await res.json();
    if (data.success) window.location.href = window.MDV_CONFIG.accountUrl || window.location.href;
    else alert(data.error || 'Registration failed');
    return false;
  };

  // Newsletter Subscribe (XSS-safe DOM update)
  window.mdvHandleSubscribe = async function (e, form) {
    e.preventDefault();
    var email = form.querySelector('input[name="email"]').value;
    var res = await fetch(window.MDV_CONFIG.restUrl + 'subscribe', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: email })
    });
    var data = await res.json();
    var p = document.createElement('p');
    p.style.fontSize = '0.85rem';
    p.style.color = '#34d399';
    p.style.margin = '0';
    p.textContent = data.message || 'Subscribed!';
    form.textContent = '';
    form.appendChild(p);
    return false;
  };

  // Contact Enquiry Form
  window.mdvSubmitContact = async function (e, form) {
    e.preventDefault();
    var statusEl = document.getElementById('ig-contact-status');
    var fd = new FormData(form);
    var res = await fetch(window.MDV_CONFIG.restUrl + 'contact', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(Object.fromEntries(fd))
    });
    var data = await res.json();
    if (statusEl) {
      statusEl.style.color = res.ok && data.success ? 'var(--ig-success)' : '#dc2626';
      statusEl.textContent = data.message || data.error || 'Submitted.';
    }
    if (res.ok && data.success) form.reset();
    return false;
  };

  window.mdvRegisterCompany = async function (e, form) {
    e.preventDefault();
    var fd = new FormData(form);
    var res = await fetch(window.MDV_CONFIG.restUrl + 'business/register', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(Object.fromEntries(fd))
    });
    var data = await res.json();
    if (data.success) window.location.href = window.MDV_CONFIG.accountUrl || window.location.href;
    else alert(data.error || 'Registration failed');
    return false;
  };

  window.mdvAddEmployee = async function (e, form) {
    e.preventDefault();
    var fd = new FormData(form);
    var res = await fetch(window.MDV_CONFIG.restUrl + 'business/employee', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.MDV_CONFIG.nonce },
      body: JSON.stringify(Object.fromEntries(fd))
    });
    var data = await res.json();
    if (data.success) window.location.href = window.MDV_CONFIG.accountUrl || window.location.href;
    else alert(data.error || 'Failed to add employee');
    return false;
  };

  window.mdvAssignCourse = async function (e, form) {
    e.preventDefault();
    var fd = new FormData(form);
    var res = await fetch(window.MDV_CONFIG.restUrl + 'business/assign', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.MDV_CONFIG.nonce },
      body: JSON.stringify(Object.fromEntries(fd))
    });
    var data = await res.json();
    if (data.success) window.location.href = window.MDV_CONFIG.accountUrl || window.location.href;
    else alert(data.error || 'Failed to assign course');
    return false;
  };

  window.mdvQuickAsk = function (text) {
    var input = document.getElementById('mdv-ai-input');
    if (!input) return;
    input.value = text;
    window.mdvSendAiMessage(new Event('submit'));
  };

  window.mdvSendAiMessage = async function (e) {
    if (e && e.preventDefault) e.preventDefault();
    var input = document.getElementById('mdv-ai-input');
    var box = document.getElementById('mdv-ai-messages');
    var prompts = document.getElementById('mdv-ai-prompts');
    var msg = input.value.trim();
    if (!msg) return false;
    input.value = '';
    if (prompts) prompts.style.display = 'none';

    var u = document.createElement('div');
    u.className = 'mdv-ai-msg is-user';
    u.textContent = msg;
    box.appendChild(u);
    box.scrollTop = box.scrollHeight;

    var typing = document.createElement('div');
    typing.className = 'mdv-ai-msg is-bot is-typing';
    typing.innerHTML = '<span></span><span></span><span></span>';
    box.appendChild(typing);
    box.scrollTop = box.scrollHeight;

    var data = {};
    try {
      var res = await fetch(window.MDV_CONFIG.restUrl + 'ai-chat', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message: msg })
      });
      data = await res.json();
    } catch (err) { data = {}; }
    typing.remove();

    var b = document.createElement('div');
    b.className = 'mdv-ai-msg is-bot';
    b.textContent = data.reply || 'Sorry, something went wrong. Please reach us on WhatsApp.';
    box.appendChild(b);
    if (data.actions && data.actions.length) {
      var row = document.createElement('div');
      row.className = 'ig-ai-actions';
      data.actions.forEach(function (a) {
        var l = document.createElement('a');
        l.href = a.url;
        l.textContent = a.label;
        l.className = 'ig-ai-action is-' + (a.kind || 'link');
        if (/^https?:/.test(a.url) && a.url.indexOf(location.host) === -1) { l.target = '_blank'; l.rel = 'noopener'; }
        row.appendChild(l);
      });
      box.appendChild(row);
    }
    box.scrollTop = box.scrollHeight;
    return false;
  };

  // ---------------------------------------------------------------
  // Account dashboards: sidebar tabs, employee search, add / assign / remove
  // ---------------------------------------------------------------
  document.querySelectorAll('[data-dash]').forEach(function (dash) {
    var tabs = dash.querySelectorAll('[data-dash-tab]');
    var panels = dash.querySelectorAll('[data-dash-panel]');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var swapTimer = null;
    function swap(key) {
      panels.forEach(function (p) { p.classList.remove('is-leaving'); p.hidden = p.getAttribute('data-dash-panel') !== key; });
    }
    function show(key, instant) {
      tabs.forEach(function (t) { t.classList.toggle('is-active', t.getAttribute('data-dash-tab') === key); });
      var current = dash.querySelector('[data-dash-panel]:not([hidden])');
      if (instant || reduce || !current || current.getAttribute('data-dash-panel') === key) { swap(key); return; }
      // Hold the current height, fade the old panel out, then fade the new one in.
      var main = dash.querySelector('.ig-dash-main');
      if (main) main.style.minHeight = main.offsetHeight + 'px';
      current.classList.add('is-leaving');
      clearTimeout(swapTimer);
      swapTimer = setTimeout(function () {
        swap(key);
        if (main) setTimeout(function () { main.style.minHeight = ''; }, 30);
      }, 140);
    }
    tabs.forEach(function (t) {
      t.addEventListener('click', function () {
        var key = t.getAttribute('data-dash-tab');
        show(key);
        if (window.history && window.history.replaceState) window.history.replaceState({}, '', '#' + key);
        // On small screens bring the newly opened panel into view smoothly.
        var main = dash.querySelector('.ig-dash-main');
        if (main && main.getBoundingClientRect().top < 0) main.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
    var hash = (window.location.hash || '').replace('#', '');
    if (hash && dash.querySelector('[data-dash-panel="' + hash + '"]')) show(hash, true);

    dash.querySelectorAll('[data-dash-search]').forEach(function (input) {
      input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        var panel = input.closest('.ig-dash-panel');
        panel.querySelectorAll('[data-dash-row]').forEach(function (row) {
          row.hidden = q && row.getAttribute('data-dash-row').indexOf(q) === -1;
        });
      });
    });

    dash.querySelectorAll('[data-dash-add-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var form = btn.closest('.ig-dash-panel').querySelector('[data-dash-add-form]');
        if (form) { form.hidden = !form.hidden; if (!form.hidden) { var f = form.querySelector('input'); if (f) f.focus(); } }
      });
    });

    dash.querySelectorAll('[data-dash-remove]').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        var name = btn.closest('tr').querySelector('b').textContent;
        if (!window.confirm('Remove ' + name + ' from your company? Their training history is kept.')) return;
        var data = await dashPost('business/remove', { employee_id: Number(btn.getAttribute('data-dash-remove')) });
        if (data.ok) window.location.reload();
        else window.alert(data.body.error || 'Could not remove employee.');
      });
    });
  });

  async function dashPost(route, payload) {
    var res = await fetch(window.MDV_CONFIG.restUrl + route, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.MDV_CONFIG.nonce },
      body: JSON.stringify(payload)
    });
    var body = {};
    try { body = await res.json(); } catch (e) {}
    return { ok: res.ok && body.success, body: body };
  }

  function dashMessage(form, text, ok) {
    var msg = form.closest('.ig-dash-panel').querySelector('[data-dash-msg]');
    if (!msg) return;
    msg.hidden = false;
    msg.style.color = ok ? 'var(--ig-success)' : '#dc2626';
    msg.textContent = text;
  }

  window.mdvDashAddEmployee = function (e, form) {
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    dashPost('business/employee', Object.fromEntries(new FormData(form))).then(function (r) {
      btn.disabled = false;
      if (r.ok) { dashMessage(form, 'Employee added — an email has been sent to set their password.', true); setTimeout(function () { window.location.reload(); }, 900); }
      else dashMessage(form, r.body.error || 'Could not add employee.', false);
    });
    return false;
  };

  window.mdvDashAssign = function (e, form) {
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    var fd = Object.fromEntries(new FormData(form));
    fd.employee_id = Number(fd.employee_id);
    fd.course_id = Number(fd.course_id);
    dashPost('business/assign', fd).then(function (r) {
      btn.disabled = false;
      if (r.ok) dashMessage(form, 'Course assigned and the employee has been notified by email.', true);
      else dashMessage(form, r.body.error || 'Could not assign course.', false);
    });
    return false;
  };
})();

// ---------------------------------------------------------------
// Responsive helpers: collapsible course filters, sticky "Book now" bar
// ---------------------------------------------------------------
(function () {
  var side = document.querySelector('.ig-filter-sidebar');
  if (side) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'mdv-btn mdv-btn-outline ig-filter-toggle';
    btn.setAttribute('aria-expanded', 'false');
    btn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M7 12h10M10 18h4"/></svg><span>Filters</span>';
    side.parentNode.insertBefore(btn, side);
    side.classList.add('is-collapsed');
    btn.addEventListener('click', function () {
      var open = side.classList.toggle('is-collapsed') === false;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      btn.querySelector('span').textContent = open ? 'Hide filters' : 'Filters';
    });
  }
  var bar = document.getElementById('ig-mobile-book');
  var widget = document.getElementById('ig-single-booking-widget');
  if (bar && widget && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (entries) {
      bar.classList.toggle('is-hidden', entries[0].isIntersecting);
    }, { threshold: 0.15 }).observe(widget);
    bar.querySelector('a').addEventListener('click', function (e) {
      e.preventDefault();
      widget.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }
})();

// Label every dashboard table cell with its column name (used by the phone card layout).
document.querySelectorAll('.ig-dash-table').forEach(function (t) {
  var heads = Array.prototype.map.call(t.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
  t.querySelectorAll('tbody tr').forEach(function (tr) {
    Array.prototype.forEach.call(tr.children, function (td, i) { if (!td.hasAttribute('data-label')) td.setAttribute('data-label', heads[i] || ''); });
  });
});

// Quantity steppers ( − 2 + ): buttons change the number, keep it within min/max, and tell the page it changed.
document.querySelectorAll('.ig-stepper').forEach(function (st) {
  var input = st.querySelector('input');
  if (!input) return;
  var min = Number(input.min || 1), max = Number(input.max || 99);
  var btns = st.querySelectorAll('.ig-stepper-btn');
  function update() {
    var v = Math.round(Number(input.value) || min);
    btns[0].disabled = v <= min;
    btns[1].disabled = v >= max;
  }
  btns.forEach(function (b) {
    b.addEventListener('click', function () {
      var v = Math.max(min, Math.min(max, Math.round(Number(input.value) || min) + Number(b.dataset.step)));
      input.value = v;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      st.classList.remove('is-bump'); void st.offsetWidth; st.classList.add('is-bump');
      update();
    });
  });
  input.addEventListener('input', update);
  input.addEventListener('blur', function () {
    input.value = Math.max(min, Math.min(max, Math.round(Number(input.value) || min)));
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });
  update();
});
