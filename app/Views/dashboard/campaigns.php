<h1 class="h3 fw-bold">Email campaigns <span class="badge text-bg-primary">GROWTH+</span></h1>
<div class="row g-3">
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">New campaign</h2>
  <form method="post" action="/dashboard/campaigns">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Campaign name</label><input name="name" class="form-control" placeholder="Spring comeback offer" required aria-label="Campaign name"></div>
    <div class="mb-2"><label class="form-label small">Email subject</label><input name="subject" class="form-control" placeholder="We miss you — here's a treat 🎁" required aria-label="Email subject"></div>
    <div class="mb-2"><label class="form-label small">Audience segment</label>
      <select name="segment" class="form-select" aria-label="Audience segment">
        <?php foreach ($segments as $key => $label): ?>
        <option value="<?= e($key) ?>"><?= e($label) ?> (<?= (int)$segmentCounts[$key] ?> customers)</option>
        <?php endforeach; ?>
      </select></div>
    <div class="mb-2">
      <label class="form-label small">Email body (HTML — placeholders: <code>{{name}}</code>, <code>{{business}}</code>, <code>{{unsubscribe_url}}</code>)</label>
      <div class="btn-group btn-group-sm mb-1" role="group">
        <button type="button" class="btn btn-outline-secondary" onclick="wrapTag('strong')">Bold</button>
        <button type="button" class="btn btn-outline-secondary" onclick="wrapTag('em')">Italic</button>
        <button type="button" class="btn btn-outline-secondary" onclick="insertHtml('<h2>Headline</h2>')">Heading</button>
        <button type="button" class="btn btn-outline-secondary" onclick="insertHtml('<p><a href=\'' + location.origin + '/wallet\'>Open my card</a></p>')">Button link</button>
        <button type="button" class="btn btn-outline-secondary" onclick="togglePreview()">Preview</button>
      </div>
      <textarea name="body_html" id="campaign-body" rows="8" class="form-control" aria-label="Body html"><p>Hi {{name}},</p>
<p>We have a little treat waiting for you at {{business}}. Pop in this week and collect your next stamp!</p>
<p><a href="<?= e(app_url('wallet')) ?>">Open my loyalty card</a></p>
<p class="small">Don't want these emails? <a href="{{unsubscribe_url}}">Unsubscribe</a></p></textarea>
      <div id="campaign-preview" class="border rounded p-3 mt-2 d-none bg-white"></div>
    </div>
    <div class="form-check mb-2">
      <input class="form-check-input" type="checkbox" name="is_seasonal" value="1" id="campaign-seasonal">
      <label class="form-check-label small" for="campaign-seasonal">Seasonal campaign
        <span class="text-muted">(may also reach lapsed customers, max 1 per 30 days; other campaigns skip lapsed customers)</span></label>
    </div>
    <div class="row g-2 align-items-end">
      <div class="col-md-5"><label class="form-label small">Schedule for (optional)</label><input name="scheduled_at" type="datetime-local" class="form-control" aria-label="Schedule for (optional)"></div>
      <div class="col-md-7 d-flex gap-2">
        <button name="action" value="draft" class="btn btn-outline-secondary">Save draft</button>
        <button name="action" value="schedule" class="btn btn-outline-primary">Schedule</button>
        <button name="action" value="send_now" class="btn btn-primary" onclick="return confirm('Send to the selected segment now?')">Send now</button>
      </div>
    </div>
    <div class="form-text mt-2">Sending queues emails for the cron worker; opens and clicks are tracked automatically.</div>
  </form>
</div></div></div>
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Past campaigns</h2>
  <?php foreach ($campaigns as $c): ?>
  <div class="border-bottom py-2">
    <div class="d-flex justify-content-between">
      <strong><?= e($c['name']) ?></strong>
      <span class="badge text-bg-<?= $c['status'] === 'sent' ? 'success' : ($c['status'] === 'scheduled' ? 'warning' : 'secondary') ?>"><?= e($c['status']) ?></span>
      <?php if (!empty($c['is_seasonal'])): ?><span class="badge text-bg-info">seasonal</span><?php endif; ?>
    </div>
    <div class="small text-muted"><?= e($c['subject']) ?> · segment: <?= e($c['segment']) ?>
      <?php if ($c['scheduled_at']): ?>· scheduled <?= e($c['scheduled_at']) ?><?php endif; ?>
      <?php if ($c['sent_at']): ?>· sent <?= e($c['sent_at']) ?><?php endif; ?></div>
    <div class="small"><?= (int)$c['recipients'] ?> recipients · <?= (int)$c['opens'] ?> opens · <?= (int)$c['clicks'] ?> clicks
      <?php if ($c['recipients'] > 0): ?>(<?= round(100 * $c['opens'] / $c['recipients']) ?>% open rate)<?php endif; ?></div>
    <?php if ($c['status'] === 'draft' || $c['status'] === 'scheduled'): ?>
    <form method="post" action="/dashboard/campaigns/<?= (int)$c['id'] ?>/send" class="mt-1"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Send now</button></form>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if (!$campaigns): ?><p class="text-muted">No campaigns yet. Try the “near a reward” segment — it converts beautifully.</p><?php endif; ?>
</div></div></div>
</div>
<script>
function wrapTag(tag){var t=document.getElementById('campaign-body');var s=t.selectionStart,e=t.selectionEnd;
  t.value=t.value.slice(0,s)+'<'+tag+'>'+t.value.slice(s,e)+'</'+tag+'>'+t.value.slice(e);t.focus();}
function insertHtml(html){var t=document.getElementById('campaign-body');t.value+=html;t.focus();}
function togglePreview(){var p=document.getElementById('campaign-preview');p.classList.toggle('d-none');
  p.innerHTML=document.getElementById('campaign-body').value.replaceAll('{{name}}','Alex').replaceAll('{{business}}','<?= e($business['name']) ?>');}
</script>
