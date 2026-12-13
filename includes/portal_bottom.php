<?php /* Shared bottom of every donor / operator page. $scripts = page scripts in assets/js. */ ?>
</main>

<div class="modal" id="modal" hidden><div class="dialog" role="dialog" aria-modal="true" aria-labelledby="modalTitle" id="dialog"></div></div>

<div class="modal" id="logoutModal" hidden>
  <div class="dialog center" role="alertdialog" aria-modal="true" aria-labelledby="logoutTitle">
    <span class="dialog-icon is-danger"><svg class="ic"><use href="#i-logout"/></svg></span>
    <h2 id="logoutTitle">Log out of BioLoop?</h2>
    <p class="muted">You will need to sign in again to continue.</p>
    <form method="post" action="../logout.php" class="actions">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button type="button" class="btn soft" id="logoutCancel">Cancel</button>
      <button type="submit" class="btn danger">Log out</button>
    </form>
  </div>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="../assets/js/portal.js"></script>
<?php foreach ($scripts ?? [] as $file): ?>
<script src="../assets/js/<?= h($file) ?>"></script>
<?php endforeach; ?>
</body>
</html>
