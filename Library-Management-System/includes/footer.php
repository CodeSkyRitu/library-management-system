<?php
/**
 * Shared Page Footer & Local Scripts
 */

declare(strict_types=1);
?>
  </div>
</main>

<footer class="bg-white border-top py-3 mt-auto">
  <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-muted">
    <div>
      <strong><?= e(APP_NAME) ?></strong> — <?= e($libraryDisplayName ?? 'BookShelf College Library') ?>
    </div>
    <div>
      Single-Library Circulation &amp; Catalogue System
    </div>
  </div>
</footer>

<script src="<?= e(url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
