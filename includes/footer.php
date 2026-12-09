</main>
<footer class="footer">
  <span>Find your court. Play your game.</span>
  <?php if (!logged_in()): ?>
    <a class="staff-login" href="admin_login.php" data-auth-modal="admin">Staff sign in ↗</a>
  <?php endif; ?>
</footer>
<?php require __DIR__ . '/auth_modal.php'; ?>
<script src="assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<script>
  (function() {
    document.querySelectorAll('.topbar nav a, .admin-topbar nav a').forEach(function(link) {
      link.addEventListener('click', function(e) {
        if (
          e.defaultPrevented ||
          e.metaKey ||
          e.ctrlKey ||
          e.shiftKey ||
          link.classList.contains('active')
        ) {
          return;
        }
        e.preventDefault();
        document.body.classList.add('is-leaving');
        setTimeout(function() {
          window.location.href = link.href;
        }, 150);
      });
    });
  })();
</script>
</body>

</html>