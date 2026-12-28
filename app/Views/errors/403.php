<section class="container py-5 text-center" style="max-width:640px">
  <p class="text-muted fw-bold text-uppercase small mb-2">403 — no access</p>
  <h1 class="fw-bold"><?= e($heading ?? 'You do not have access to this area') ?></h1>
  <p class="lead text-muted"><?= e($message ?? 'You are signed in with an account that cannot open this page.') ?></p>
  <div class="d-flex gap-2 justify-content-center flex-wrap mt-4">
    <?php foreach (($links ?? [['/', 'Go home']]) as [$href, $label]): ?>
    <a class="btn btn-primary" href="<?= e($href) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</section>
