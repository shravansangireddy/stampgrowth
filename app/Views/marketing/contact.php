<section class="container py-5" style="max-width:640px">
  <h1 class="fw-bold text-center">Contact us</h1>
  <p class="text-muted text-center">Questions about plans, migration from paper cards, or the API? We usually reply within one business day.</p>
  <form method="post" action="/contact" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label">Your name</label><input name="name" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Email</label><input name="email" type="email" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Subject</label><input name="subject" class="form-control" placeholder="How can we help?"></div>
    <div class="mb-3"><label class="form-label">Message</label><textarea name="message" rows="5" class="form-control" required></textarea></div>
    <button class="btn btn-primary w-100">Send message</button>
  </form>
</section>
