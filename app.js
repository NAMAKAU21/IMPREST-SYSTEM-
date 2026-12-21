(function () {
  var f = document.getElementById('imprest-form');
  if (f) {
    var box = document.getElementById('items'), tpl = document.getElementById('item-tpl');
    var money = function (n) { return 'K' + n.toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var total = function () {
      var t = 0;
      box.querySelectorAll('[name="amt[]"]').forEach(function (i) { t += parseFloat(i.value) || 0; });
      document.getElementById('total').textContent = money(t);
    };
    document.getElementById('add-item').addEventListener('click', function () { box.appendChild(tpl.content.cloneNode(true)); });
    box.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.rm') : null;
      if (b && box.querySelectorAll('.item').length > 1) { b.closest('.item').remove(); total(); }
    });
    f.addEventListener('input', total);
    document.getElementById('travel_type').addEventListener('change', function () { document.getElementById('intl').hidden = this.value !== 'international'; });
    document.getElementById('pv').addEventListener('change', function () { document.getElementById('veh').hidden = !this.checked; });
    var ed = f.elements['eligible_days'], dd = f.elements['depart_date'], rd = f.elements['return_date'], rc = document.getElementById('refcalc');
    var spanDays = function () { return dd.value && rd.value ? Math.max(1, Math.round((new Date(rd.value) - new Date(dd.value)) / 864e5) + 1) : 0; };
    var refcalc = function () {
      var s = document.getElementById('span'); if (s) s.textContent = spanDays();
      var d = parseInt(ed.value, 10) || 0;
      if (document.getElementById('rd')) document.getElementById('rd').textContent = d;
      if (document.getElementById('rt')) document.getElementById('rt').textContent = money((parseFloat(rc.dataset.rate) || 0) * d);
    };
    var sync = function () { if (!ed.dataset.touched && spanDays()) ed.value = spanDays(); refcalc(); };
    ed.addEventListener('input', function () { ed.dataset.touched = '1'; refcalc(); });
    dd.addEventListener('input', sync); rd.addEventListener('input', sync);
    sync();
    total();
  }
  document.querySelectorAll('[data-total]').forEach(function (i) {
    i.addEventListener('input', function () {
      var b = document.getElementById('bal' + i.dataset.id);
      b.value = (parseFloat(i.dataset.total) - (parseFloat(i.value) || 0)).toFixed(2);
    });
  });
  var m = document.getElementById('menu'), s = document.getElementById('side');
  if (m && s) m.addEventListener('click', function () { s.classList.toggle('open'); });
  var rv = document.querySelectorAll('[data-reviewform]');
  rv.forEach(function (fm) {
    var upd = function () {
      var t = 0; fm.querySelectorAll('[data-appr]').forEach(function (i) { t += parseFloat(i.value) || 0; });
      var o = fm.querySelector('[data-apprtotal]'); if (o) o.textContent = money2(t);
    };
    fm.addEventListener('input', upd);
  });
  function money2(n) { return 'K' + n.toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
})();
