# Review kits: what exists, and what Kalyani has to decide

Build 20261220g ships the whole ordering system for physical NFC/QR review
kits — public catalogue, owner order requests, admin fulfilment with a
programming sheet, and Stripe one-time checkout behind a flag. What it
doesn't ship is a business that can fulfil an order, because software can't
do that part. This file is the gap between the two, in the order it needs
closing.

## The default today: order requests

A customer picks pieces and a location, and the request lands in
`/admin/review-kits` with an email to `CONTACT_EMAIL`. Nothing is charged.
Shipping and tax stay `NULL` in the database — "nobody has worked this out
yet", which is not the same as free — until an admin enters real numbers and
confirms the total. The customer gets an email at every step: requested,
confirmed, paid, programmed, shipped (tracking required), delivered, or
cancelled.

The public page says all of this out loud. It quotes no delivery dates, no
free shipping, no money-back guarantee and no stock, and the pictures are
labelled design mockups because there's nothing to photograph yet.

## Decisions only Kalyani can make

1. **Supplier.** Who makes the cards, stands, stickers and plates, and who
   prints them? Print-on-demand NFC vendors, a local print shop plus blank
   NTAG215/216 stock, or bulk blanks programmed by hand? The answer decides
   lead time, minimums, whether shop branding can be printed per order, and
   what the pieces actually look like. The mockups deliberately show no
   materials, finishes or shop branding until this is settled.
2. **Real costs, then real prices.** The seeded prices are proposals — Card
   and Sticker $14.95, Plate $29.95, Stand $39.95, Counter + Tables Kit
   $74.95, Team Cards (5) $59.95 — set below TapFive's $19.95+ hardware
   without knowing our costs. Each one carries `price_confirmed = 0` and the
   admin shows a banner until you tick it confirmed in
   `/admin/review-kit-products`. Cost the whole thing: blank, print,
   programming time, packaging, postage, Stripe's cut, and the orders that
   go wrong.
3. **Shipping.** Carrier and rates (flat, by weight, by zone?), who packs,
   where parcels leave from, US only or Canada too (the form accepts both
   today), and what a second location's kit costs to send separately. Until
   rates are proven, confirming shipping per order by hand is the safe
   default; `REVIEW_KITS_FLAT_SHIPPING_CENTS` exists for later.
4. **Turnaround you can promise.** The site quotes nothing today. Once a
   supplier gives you a dependable lead time, the copy in
   `app/Views/marketing/review_kits.php` and the status emails can start
   saying something specific — and not before.
5. **Returns, defects and replacements.** A tag that doesn't read, a stand
   that arrives cracked, a customer who ordered for the wrong location.
   Who pays return postage, what's the window, and is a programmed piece
   resellable? (It isn't, really, unless it's reprogrammed.) The delivered
   email already says "reply and we'll sort it out", so a policy needs to
   exist behind that sentence.
6. **Sales tax.** Where do we have nexus, and who calculates it? Three
   options are wired: enter tax per order in the admin, switch on Stripe Tax
   (`REVIEW_KITS_STRIPE_AUTOMATIC_TAX`, which needs registrations set up in
   the Stripe dashboard first), or consciously charge none and own that
   decision. This is an accountant question, not a code question.
7. **Tag locking.** A locked tag can't be repointed if a shop ever needs it;
   an unlocked one can be overwritten by a stranger with a phone app. The
   programming sheet asks the question on every order until there's a house
   policy.
8. **Branding on the pieces.** Generic StampGrowth artwork, or the shop's
   name and logo printed per order? Per-order print is a different supplier
   conversation and a different price. Nothing promises it today.
9. **Who programmes and packs, and what happens on holiday.** The
   programming sheet gives the exact NFC address (`?src=kit_nfc`) and QR
   (`?src=kit_qr`) per piece, so the job is delegable — but somebody still
   has to own the queue, and requests shouldn't sit unconfirmed for a week.

## Switching on Stripe checkout

The flag is `REVIEW_KITS_STRIPE_ENABLED` in the server `.env`, and it's off.
While it's off there are no payment buttons anywhere and the server makes no
Stripe calls for kits at all — the controller refuses before the network, and
a test proves it with a fake API that would notice.

Before turning it on:

- [ ] Supplier chosen, with a lead time you'd stake a refund on
- [ ] Prices confirmed against real costs in `/admin/review-kit-products`
- [ ] Shipping decided (per-order confirmation is fine; flat rate optional)
- [ ] Tax decision made, and Stripe Tax registered if that's the route
- [ ] Returns and defect policy written, and the site copy updated to match
- [ ] A test order run end to end on a demo shop with Stripe **test** keys,
      including the webhook and a refund
- [ ] Public copy reviewed: delivery times and the PreOrder schema in
      `review_kits.php` should only change when stock is real

Even with the flag on, checkout only charges a total an admin confirmed —
unconfirmed shipping can't be charged by accident. If you later set
`REVIEW_KITS_FLAT_SHIPPING_CENTS`, the total is confirmed at order time and
the customer can pay immediately; that's the closest thing to a normal shop,
and it should wait until the flat rate has survived real parcels.

The webhook is safe by construction: kit sessions carry
`metadata.type = review_kit_order`, `ReviewKitService::handleStripeEvent()`
runs first in `StripeService::handleEvent()`, and anything without that
metadata falls through to subscription logic exactly as before. A kit
payment can't activate a plan, claim a coupon seat or earn a referral bonus,
and a kit refund can't revoke one. Charges that don't match the confirmed
total to the cent aren't marked paid — they land in the order history for a
person to look at.

## Things the code already refuses to do

- Take card details. Payment is a person, or Stripe's hosted page.
- Call a request revenue. The admin keeps the pipeline and paid money in
  separate boxes, and refunds come back out of revenue.
- Ship without a carrier and tracking number, confirm without a shipping
  figure, or move an order backwards.
- Guess a location when a shop has several.
- Ask for a particular rating, offer anything for a review, or screen
  anyone. The artwork says "How did we do?" and the page behind it is the
  same one the free QR opens.
- Block a shop whose Google listing isn't connected yet. The address never
  changes, so the button switches on later by itself — but the programming
  sheet flags it in red, because nobody should discover that at the counter.
