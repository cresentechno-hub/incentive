  </div><!-- .page-content -->
</div><!-- #main -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
// Mobile menu: open with the hamburger; close with X, the dark backdrop, Esc, or a menu link
(function () {
  var sidebar  = document.getElementById('sidebar');
  var toggle   = document.getElementById('sidebarToggle');
  var backdrop = document.getElementById('sidebarBackdrop');
  var closeBtn = document.getElementById('sidebarClose');
  if (!sidebar || !toggle) { return; }

  function setOpen(open) {
    sidebar.classList.toggle('show', open);
    if (backdrop) { backdrop.classList.toggle('show', open); }
    document.body.classList.toggle('menu-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  toggle.addEventListener('click', function () { setOpen(!sidebar.classList.contains('show')); });
  if (backdrop) { backdrop.addEventListener('click', function () { setOpen(false); }); }
  if (closeBtn) { closeBtn.addEventListener('click', function () { setOpen(false); }); }
  sidebar.querySelectorAll('a.nav-link').forEach(function (a) {
    a.addEventListener('click', function () { setOpen(false); });
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setOpen(false); } });
  window.addEventListener('resize', function () { if (window.innerWidth >= 768) { setOpen(false); } });
})();
</script>
<?php if (isset($extraJs)) echo $extraJs; ?>
</body>
</html>
