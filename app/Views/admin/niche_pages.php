<h1 class="h3 fw-bold"><span aria-hidden="true">🎯</span> Niche landing pages</h1>
<p class="text-muted">DB-driven pages at <code>/for/{slug}</code> (ice-cream, coffee, salons…), linked from the footer and features page.</p>
<div class="row g-3">
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Page</th><th>Headline</th><th>Active</th><th></th></tr></thead><tbody>
    <?php foreach ($pages as $page): ?><tr>
      <td><a href="/for/<?= e($page['slug']) ?>" target="_blank">/for/<?= e($page['slug']) ?></a><br>
          <span class="text-muted small"><?= e($page['title']) ?></span></td>
      <td><?= e($page['headline']) ?></td>
      <td><?= $page['is_active'] ? '✅' : '—' ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-outline-primary" href="/admin/niche-pages?edit=<?= (int)$page['id'] ?>">Edit</a>
        <form method="post" action="/admin/niche-pages/<?= (int)$page['id'] ?>/delete" class="d-inline"
              onsubmit="return confirm('Delete this niche page?')"><?= csrf_field() ?>
          <button class="btn btn-sm btn-outline-danger">Delete</button></form>
      </td></tr><?php endforeach; ?>
    <?php if (!$pages): ?><tr><td colspan="4" class="text-muted">No niche pages yet — run the growth seed or create one.</td></tr><?php endif; ?>
    </tbody></table></div>
</div></div></div>
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5"><?= $edit ? 'Edit page' : 'New niche page' ?></h2>
  <form method="post" action="/admin/niche-pages">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="mb-2"><label class="form-label small">Slug</label>
      <input name="slug" class="form-control" value="<?= e($edit['slug'] ?? '') ?>" placeholder="ice-cream" aria-label="Slug"></div>
    <div class="mb-2"><label class="form-label small">Title (SEO)</label>
      <input name="title" class="form-control" value="<?= e($edit['title'] ?? '') ?>" required aria-label="Title (SEO)"></div>
    <div class="mb-2"><label class="form-label small">Headline</label>
      <input name="headline" class="form-control" value="<?= e($edit['headline'] ?? '') ?>" required aria-label="Headline"></div>
    <div class="mb-2"><label class="form-label small">Subheadline</label>
      <textarea name="subheadline" class="form-control" rows="2" aria-label="Subheadline"><?= e($edit['subheadline'] ?? '') ?></textarea></div>
    <div class="mb-2"><label class="form-label small">Copy (HTML allowed)</label>
      <textarea name="copy_html" class="form-control" rows="5" aria-label="Copy (HTML allowed)"><?= e($edit['copy_html'] ?? '') ?></textarea></div>
    <div class="mb-2"><label class="form-label small">Image URL</label>
      <input name="image_url" class="form-control" value="<?= e($edit['image_url'] ?? '') ?>" aria-label="Image URL"></div>
    <div class="row g-2">
      <div class="col-6"><label class="form-label small">Testimonial name</label>
        <input name="testimonial_name" class="form-control" value="<?= e($edit['testimonial_name'] ?? '') ?>" aria-label="Testimonial name"></div>
      <div class="col-6"><label class="form-label small">Testimonial business</label>
        <input name="testimonial_business" class="form-control" value="<?= e($edit['testimonial_business'] ?? '') ?>" aria-label="Testimonial business"></div>
    </div>
    <div class="mb-2 mt-2"><label class="form-label small">Testimonial quote</label>
      <textarea name="testimonial_quote" class="form-control" rows="2" aria-label="Testimonial quote"><?= e($edit['testimonial_quote'] ?? '') ?></textarea></div>
    <div class="row g-2">
      <div class="col-6"><label class="form-label small">CTA text</label>
        <input name="cta_text" class="form-control" value="<?= e($edit['cta_text'] ?? 'Start your free trial') ?>" aria-label="CTA text"></div>
      <div class="col-3"><label class="form-label small">Sort</label>
        <input name="sort_order" type="number" class="form-control" value="<?= (int)($edit['sort_order'] ?? 0) ?>" aria-label="Sort"></div>
      <div class="col-3 form-check align-self-end pb-2">
        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="niche-active" <?= !isset($edit['is_active']) || $edit['is_active'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="niche-active">Active</label></div>
    </div>
    <button class="btn btn-primary mt-3"><?= $edit ? 'Save changes' : 'Create page' ?></button>
    <?php if ($edit): ?><a class="btn btn-outline-secondary mt-3" href="/admin/niche-pages">Cancel</a><?php endif; ?>
  </form>
</div></div></div>
</div>
