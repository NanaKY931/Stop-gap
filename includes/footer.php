<?php // includes/footer.php ?>
    </div><!-- /.page-body -->
  </div><!-- /.main-content -->
</div><!-- /.app-shell -->

<!-- Command Palette -->
<div class="cp-overlay" id="cp-overlay">
  <div class="cp-modal">
    <div class="cp-input-wrap">
      <i class="fa-solid fa-magnifying-glass"></i>
      <input type="text" class="cp-input" id="cp-input" placeholder="Search patients, records, invoices... (Ctrl+K)" autocomplete="off" spellcheck="false">
    </div>
    <div class="cp-results" id="cp-results">
      <!-- Results populated by JS -->
    </div>
  </div>
</div>

<!-- Toast Container -->
<div id="toast-container" role="alert" aria-live="polite"></div>

<!-- Scripts -->
<script src="<?= BASE_URL ?>/assets/js/main.js?v=<?= time() ?>"></script>
<?php if (isset($extra_scripts)) foreach ($extra_scripts as $s): ?>
<script src="<?= BASE_URL ?>/assets/js/<?= $s ?>"></script>
<?php endforeach; ?>
</body>
</html>
