/* HD Gîte Manager — Interactive 2-month calendar & real-time quote (PS 1.7 to 9.x) — par Hervé D */
(function () {
  'use strict';

  var app = document.getElementById('hdg-booking-app');
  if (!app) return;

  var lodgingId = parseInt(app.getAttribute('data-lodging-id') || '0', 10);
  var ajaxUrl = app.getAttribute('data-ajax-url');
  var unavailableSet = new Set(JSON.parse(app.getAttribute('data-unavailable') || '[]'));
  var maxGuests = parseInt(app.getAttribute('data-max-guests') || '6', 10);

  var MONTHS_FR = [
    'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
    'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
  ];
  var WEEKDAYS_FR = ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di'];

  var today = new Date();
  today.setHours(0, 0, 0, 0);

  var viewYear = today.getFullYear();
  var viewMonth = today.getMonth();
  var checkIn = null;
  var checkOut = null;
  var currentQuote = null;

  var monthsContainer = document.getElementById('hdg-cal-months');
  var prevBtn = document.getElementById('hdg-prev-month');
  var nextBtn = document.getElementById('hdg-next-month');
  var resetBtn = document.getElementById('hdg-reset-dates');
  var hintEl = document.getElementById('hdg-selection-hint');
  var checkInEl = document.getElementById('hdg-checkin-display');
  var checkOutEl = document.getElementById('hdg-checkout-display');
  var adultsEl = document.getElementById('hdg-adults');
  var childrenEl = document.getElementById('hdg-children');
  var extraCheckboxes = Array.prototype.slice.call(document.querySelectorAll('.hdg-extra-checkbox'));
  var errorEl = document.getElementById('hdg-quote-error');
  var quoteBox = document.getElementById('hdg-quote-box');
  var bookBtn = document.getElementById('hdg-book-btn');

  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function toYmd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function formatFr(ymd) {
    if (!ymd) return '—';
    var p = ymd.split('-');
    return p[2] + '/' + p[1] + '/' + p[0];
  }
  function formatEur(val) {
    return Number(val || 0).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
  }
  function rangeHasUnavailable(startYmd, endYmd) {
    var cur = new Date(startYmd + 'T00:00:00');
    var end = new Date(endYmd + 'T00:00:00');
    while (cur < end) {
      if (unavailableSet.has(toYmd(cur))) return true;
      cur.setDate(cur.getDate() + 1);
    }
    return false;
  }

  function renderCalendar() {
    monthsContainer.innerHTML = '';
    for (var offset = 0; offset < 2; offset++) {
      var mDate = new Date(viewYear, viewMonth + offset, 1);
      monthsContainer.appendChild(buildMonth(mDate.getFullYear(), mDate.getMonth()));
    }
    checkInEl.textContent = formatFr(checkIn);
    checkOutEl.textContent = formatFr(checkOut);
    resetBtn.style.display = (checkIn || checkOut) ? 'inline-block' : 'none';

    if (!checkIn) {
      hintEl.textContent = 'Cliquez sur un jour disponible pour choisir votre arrivée.';
    } else if (!checkOut) {
      hintEl.textContent = 'Choisissez maintenant votre date de départ.';
    } else {
      hintEl.textContent = 'Séjour du ' + formatFr(checkIn) + ' au ' + formatFr(checkOut) + '.';
    }
  }

  function buildMonth(year, month) {
    var wrap = document.createElement('div');
    wrap.className = 'hdg-month';

    var title = document.createElement('div');
    title.className = 'hdg-month__title';
    title.textContent = MONTHS_FR[month] + ' ' + year;
    wrap.appendChild(title);

    var wk = document.createElement('div');
    wk.className = 'hdg-month__weekdays';
    WEEKDAYS_FR.forEach(function (w) {
      var s = document.createElement('span');
      s.textContent = w;
      wk.appendChild(s);
    });
    wrap.appendChild(wk);

    var daysGrid = document.createElement('div');
    daysGrid.className = 'hdg-month__days';

    var firstDay = new Date(year, month, 1);
    var startWeekday = (firstDay.getDay() + 6) % 7;
    var daysInMonth = new Date(year, month + 1, 0).getDate();

    for (var i = 0; i < startWeekday; i++) {
      var empty = document.createElement('span');
      empty.className = 'hdg-day hdg-day--empty';
      daysGrid.appendChild(empty);
    }

    for (var d = 1; d <= daysInMonth; d++) {
      (function (dayNum) {
        var dateObj = new Date(year, month, dayNum);
        var ymd = toYmd(dateObj);
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hdg-day';
        btn.textContent = String(dayNum);

        var isPast = dateObj < today;
        var isNightBusy = unavailableSet.has(ymd);
        var canBeCheckoutOnly = Boolean(checkIn && !checkOut && ymd > checkIn && isNightBusy && !rangeHasUnavailable(checkIn, ymd));

        if (isPast || (isNightBusy && !canBeCheckoutOnly)) {
          btn.disabled = true;
          btn.classList.add(isPast ? 'hdg-day--past' : 'hdg-day--busy');
        } else {
          btn.addEventListener('click', function () { onDayClick(ymd); });
        }

        if (checkIn && ymd === checkIn) btn.classList.add('hdg-day--start');
        if (checkOut && ymd === checkOut) btn.classList.add('hdg-day--end');
        if (checkIn && checkOut && ymd > checkIn && ymd < checkOut) btn.classList.add('hdg-day--in-range');

        daysGrid.appendChild(btn);
      })(d);
    }

    wrap.appendChild(daysGrid);
    return wrap;
  }

  function onDayClick(ymd) {
    clearError();
    if (!checkIn || (checkIn && checkOut)) {
      if (unavailableSet.has(ymd)) return;
      checkIn = ymd;
      checkOut = null;
      currentQuote = null;
      quoteBox.style.display = 'none';
      bookBtn.disabled = true;
      bookBtn.textContent = 'Choisissez votre date de départ';
      renderCalendar();
      return;
    }

    if (ymd <= checkIn) {
      if (unavailableSet.has(ymd)) return;
      checkIn = ymd;
      checkOut = null;
      renderCalendar();
      return;
    }

    if (rangeHasUnavailable(checkIn, ymd)) {
      showError('Des dates indisponibles se trouvent dans cette période.');
      return;
    }

    checkOut = ymd;
    renderCalendar();
    fetchQuote();
  }

  function getSelectedExtras() {
    return extraCheckboxes.filter(function (cb) { return cb.checked; }).map(function (cb) { return parseInt(cb.value, 10); });
  }
  function showError(msg) { errorEl.textContent = msg; errorEl.style.display = 'block'; }
  function clearError() { errorEl.textContent = ''; errorEl.style.display = 'none'; }

  function fetchQuote() {
    if (!checkIn || !checkOut) return;

    var adults = parseInt(adultsEl.value, 10);
    var children = parseInt(childrenEl.value, 10);
    if (adults + children > maxGuests) {
      showError('La capacité maximale de ce gîte est de ' + maxGuests + ' personnes.');
      quoteBox.style.display = 'none';
      bookBtn.disabled = true;
      return;
    }

    clearError();
    bookBtn.disabled = true;
    bookBtn.textContent = 'Calcul du tarif…';

    var sep = ajaxUrl.indexOf('?') === -1 ? '?' : '&';
    fetch(ajaxUrl + sep + 'action=quote', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id_lodging: lodgingId,
        check_in: checkIn,
        check_out: checkOut,
        adults: adults,
        children: children,
        extras: getSelectedExtras()
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data.ok) {
          currentQuote = null;
          quoteBox.style.display = 'none';
          showError(data.error || 'Dates indisponibles.');
          bookBtn.disabled = true;
          bookBtn.textContent = 'Sélectionnez d’autres dates';
          return;
        }

        currentQuote = data;
        document.getElementById('hdg-q-nights-label').textContent = data.nights + ' nuit' + (data.nights > 1 ? 's' : '');
        document.getElementById('hdg-q-nights-val').textContent = formatEur(data.nights_total);

        var cleanRow = document.getElementById('hdg-q-cleaning-row');
        if (data.cleaning_fee > 0) {
          cleanRow.style.display = 'flex';
          document.getElementById('hdg-q-cleaning-val').textContent = formatEur(data.cleaning_fee);
        } else {
          cleanRow.style.display = 'none';
        }

        var taxRow = document.getElementById('hdg-q-tax-row');
        if (data.tourist_tax > 0) {
          taxRow.style.display = 'flex';
          document.getElementById('hdg-q-tax-label').textContent = 'Taxe de séjour (' + data.adults + ' ad. × ' + data.nights + ' nuit' + (data.nights > 1 ? 's' : '') + ')';
          document.getElementById('hdg-q-tax-val').textContent = formatEur(data.tourist_tax);
        } else {
          taxRow.style.display = 'none';
        }

        var extrasRows = document.getElementById('hdg-q-extras-rows');
        extrasRows.innerHTML = '';
        (data.extras || []).forEach(function (ex) {
          var row = document.createElement('div');
          row.className = 'hdg-quote-line';
          var sp = document.createElement('span');
          sp.textContent = ex.name;
          var st = document.createElement('strong');
          st.textContent = formatEur(ex.total);
          row.appendChild(sp);
          row.appendChild(st);
          extrasRows.appendChild(row);
        });

        document.getElementById('hdg-q-total-val').textContent = formatEur(data.total_price);
        quoteBox.style.display = 'block';
        bookBtn.disabled = false;
        bookBtn.textContent = 'Réserver ce séjour — ' + formatEur(data.total_price);
      })
      .catch(function () {
        showError('Impossible de calculer le tarif pour le moment.');
        bookBtn.disabled = true;
      });
  }

  bookBtn.addEventListener('click', function () {
    if (!currentQuote || !checkIn || !checkOut) return;
    clearError();
    bookBtn.disabled = true;
    bookBtn.textContent = 'Préparation de votre réservation…';

    var sep = ajaxUrl.indexOf('?') === -1 ? '?' : '&';
    fetch(ajaxUrl + sep + 'action=book', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id_lodging: lodgingId,
        check_in: checkIn,
        check_out: checkOut,
        adults: parseInt(adultsEl.value, 10),
        children: parseInt(childrenEl.value, 10),
        extras: getSelectedExtras()
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data.ok || !data.checkout_url) {
          showError(data.error || 'Impossible de réserver ces dates.');
          bookBtn.disabled = false;
          bookBtn.textContent = 'Réserver ce séjour';
          return;
        }
        window.location.href = data.checkout_url;
      })
      .catch(function () {
        showError('Erreur réseau lors de la réservation.');
        bookBtn.disabled = false;
        bookBtn.textContent = 'Réserver ce séjour';
      });
  });

  prevBtn.addEventListener('click', function () {
    var minMonth = today.getFullYear() * 12 + today.getMonth();
    var curMonth = viewYear * 12 + viewMonth;
    if (curMonth <= minMonth) return;
    viewMonth -= 1;
    if (viewMonth < 0) { viewMonth = 11; viewYear -= 1; }
    renderCalendar();
  });

  nextBtn.addEventListener('click', function () {
    viewMonth += 1;
    if (viewMonth > 11) { viewMonth = 0; viewYear += 1; }
    renderCalendar();
  });

  resetBtn.addEventListener('click', function () {
    checkIn = null;
    checkOut = null;
    currentQuote = null;
    clearError();
    quoteBox.style.display = 'none';
    bookBtn.disabled = true;
    bookBtn.textContent = 'Choisissez vos dates';
    renderCalendar();
  });

  adultsEl.addEventListener('change', fetchQuote);
  childrenEl.addEventListener('change', fetchQuote);
  extraCheckboxes.forEach(function (cb) { cb.addEventListener('change', fetchQuote); });

  renderCalendar();
})();
