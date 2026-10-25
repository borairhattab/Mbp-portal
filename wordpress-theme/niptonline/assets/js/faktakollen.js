(function () {
  var sidebar = document.getElementById('fkl-glossary');
  var toggle = document.getElementById('fkl-glossary-toggle');
  if (!sidebar || !toggle) return;

  toggle.addEventListener('click', function () {
    var willOpen = !sidebar.classList.contains('open');
    sidebar.classList.toggle('open', willOpen);
    toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
  });

  sidebar.querySelectorAll('.fkl-gterm').forEach(function (item) {
    var q = item.querySelector('.fkl-gterm-q');
    if (!q) return;
    q.addEventListener('click', function () {
      var isOpen = item.classList.contains('open');
      sidebar.querySelectorAll('.fkl-gterm.open').forEach(function (o) {
        if (o !== item) o.classList.remove('open');
      });
      item.classList.toggle('open', !isOpen);
      if (!isOpen && typeof gtag === 'function') {
        gtag('event', 'glossary_term_open', { term: (q.textContent || '').trim() });
      }
    });
  });
})();
